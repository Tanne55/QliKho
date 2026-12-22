<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\ImportReceipt;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Tests\TestCase;
use Tests\TruncatesDatabase;

/**
 * Luồng chính qua giao diện web: đăng nhập, phân quyền, phiếu nhập/xuất làm thay đổi tồn kho.
 */
class WebFlowTest extends TestCase
{
    use TruncatesDatabase;

    private User $admin;
    private User $manager;
    private User $staff;

    protected function setUp() : void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->role(Role::ADMIN)->create();
        $this->manager = User::factory()->role(Role::MANAGER)->create();
        $this->staff = User::factory()->role(Role::STAFF)->create();
    }

    public function test_guest_is_redirected_to_login_and_can_log_in() : void
    {
        $this->get('/')->assertRedirect('/login');

        $this->post('/login', ['email' => $this->staff->email, 'password' => 'password'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($this->staff);
    }

    public function test_locked_account_cannot_log_in() : void
    {
        $this->staff->update(['IsActive' => false]);

        $this->post('/login', ['email' => $this->staff->email, 'password' => 'password'])
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_locking_ends_open_session() : void
    {
        $this->post('/login', ['email' => $this->staff->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/stocks')->assertOk();

        $this->staff->update(['IsActive' => false]);

        $this->get('/stocks')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Tài khoản đã bị khóa, vui lòng liên hệ quản trị viên');
        $this->assertGuest();
    }

    public function test_role_middleware_limits_pages() : void
    {
        $this->actingAs($this->staff)->get('/categories')->assertOk();
        $this->actingAs($this->staff)->get('/categories/create')->assertForbidden();
        $this->actingAs($this->staff)->get('/reports')->assertForbidden();
        $this->actingAs($this->manager)->get('/reports')->assertOk();
        $this->actingAs($this->manager)->get('/users')->assertForbidden();
        $this->actingAs($this->admin)->get('/users')->assertOk();
    }

    public function test_import_then_export_changes_stock() : void
    {
        $product = Product::factory()->create(['ImportPrice' => 100000, 'SalePrice' => 150000]);
        $supplier = Supplier::factory()->create();
        $customer = Customer::factory()->create();

        // Nhân viên tạo phiếu nhập: 1 dòng có sản phẩm, đơn giá bỏ trống, các dòng còn lại trống
        $this->actingAs($this->staff)->post('/imports', [
            'FK_Supplier' => $supplier->Id,
            'ReceiptDate' => now()->toDateString(),
            'details' => [
                ['FK_Product' => $product->Id, 'Quantity' => 10, 'Price' => null],
                ['FK_Product' => null, 'Quantity' => null, 'Price' => null],
            ],
        ])->assertSessionHas('success');

        $receipt = ImportReceipt::firstOrFail();
        $this->assertSame('draft', $receipt->Status);
        $this->assertEquals(1000000, $receipt->TotalAmount);

        // Nhân viên không được duyệt, quản lý duyệt thì cộng tồn
        $this->actingAs($this->staff)->post("/imports/{$receipt->Id}/approve")->assertForbidden();
        $this->actingAs($this->manager)->post("/imports/{$receipt->Id}/approve")->assertSessionHas('success');
        $this->assertSame(10, $product->fresh()->Quantity);
        $this->assertSame(1, StockMovement::where('FK_Product', $product->Id)->count());

        // Xuất quá tồn: duyệt bị từ chối, tồn giữ nguyên
        $this->actingAs($this->staff)->post('/exports', [
            'FK_Customer' => $customer->Id,
            'ReceiptDate' => now()->toDateString(),
            'details' => [['FK_Product' => $product->Id, 'Quantity' => 15]],
        ]);
        $export = \App\Models\ExportReceipt::firstOrFail();
        $this->actingAs($this->manager)->from("/exports/{$export->Id}")->post("/exports/{$export->Id}/approve")
            ->assertRedirect("/exports/{$export->Id}")
            ->assertSessionHas('error');
        $this->assertSame(10, $product->fresh()->Quantity);
    }

    public function test_staff_cannot_edit_other_users_draft() : void
    {
        $product = Product::factory()->create();
        $supplier = Supplier::factory()->create();
        $other = User::factory()->role(Role::STAFF)->create();

        $this->actingAs($other)->post('/imports', [
            'FK_Supplier' => $supplier->Id,
            'ReceiptDate' => now()->toDateString(),
            'details' => [['FK_Product' => $product->Id, 'Quantity' => 1, 'Price' => 1000]],
        ]);
        $receipt = ImportReceipt::firstOrFail();

        $this->actingAs($this->staff)->get("/imports/{$receipt->Id}/edit")->assertSessionHas('error');
        $this->actingAs($this->staff)->delete("/imports/{$receipt->Id}")->assertSessionHas('error');
        $this->assertNotNull($receipt->fresh());

        $this->actingAs($this->manager)->delete("/imports/{$receipt->Id}")->assertRedirect('/imports');
        $this->assertNull($receipt->fresh());
    }

    public function test_category_with_products_cannot_be_deleted() : void
    {
        $category = Category::factory()->create();
        Product::factory()->create(['FK_Category' => $category->Id]);

        $this->actingAs($this->manager)->delete("/categories/{$category->Id}")->assertSessionHas('error');
        $this->assertNotNull($category->fresh());
    }

    public function test_all_pages_render() : void
    {
        $product = Product::factory()->create();
        $supplier = Supplier::factory()->create();
        $customer = Customer::factory()->create();
        $this->actingAs($this->staff)->post('/imports', [
            'FK_Supplier' => $supplier->Id,
            'ReceiptDate' => now()->toDateString(),
            'details' => [['FK_Product' => $product->Id, 'Quantity' => 5]],
        ]);
        $import = ImportReceipt::firstOrFail();
        $this->actingAs($this->manager)->post("/imports/{$import->Id}/approve");
        $this->actingAs($this->staff)->post('/exports', [
            'FK_Customer' => $customer->Id,
            'ReceiptDate' => now()->toDateString(),
            'details' => [['FK_Product' => $product->Id, 'Quantity' => 1]],
        ]);
        $export = \App\Models\ExportReceipt::firstOrFail();

        $pages = [
            '/', '/change-password', '/stocks', "/stocks/{$product->Id}", '/stocks?low=1',
            '/imports', '/imports/create', "/imports/{$import->Id}",
            '/exports', '/exports/create', "/exports/{$export->Id}", "/exports/{$export->Id}/edit",
            '/products', '/products/create', "/products/{$product->Id}", "/products/{$product->Id}/edit",
            '/categories', '/categories/create', "/categories/{$product->FK_Category}", "/categories/{$product->FK_Category}/edit",
            '/suppliers', '/suppliers/create', "/suppliers/{$supplier->Id}", "/suppliers/{$supplier->Id}/edit",
            '/customers', '/customers/create', "/customers/{$customer->Id}", "/customers/{$customer->Id}/edit",
            '/reports', '/reports/import-export', '/reports/stock-card', "/reports/stock-card?product_id={$product->Id}", '/reports/top-products',
            '/users', '/users/create', "/users/{$this->staff->id}", "/users/{$this->staff->id}/edit",
        ];
        foreach ($pages as $page) {
            $this->actingAs($this->admin)->get($page)->assertOk();
        }

        Product::factory()->count(15)->create();
        $this->get('/stocks')->assertSeeTextInOrder(['Hiển thị', '1', 'đến', '15', 'trong tổng số', '16', 'kết quả']);

        $this->post('/logout');
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
    }

    public function test_report_csv_download() : void
    {
        Product::factory()->create();

        $response = $this->actingAs($this->manager)->get('/reports?export=csv');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Tên sản phẩm', $response->streamedContent());
    }
}
