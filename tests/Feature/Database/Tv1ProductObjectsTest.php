<?php

namespace Tests\Feature\Database;

use App\Database\Procedure;
use App\Exceptions\BusinessException;
use App\Models\Category;
use App\Models\ImportReceipt;
use App\Models\ImportReceiptDetail;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Views\ProductListItem;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use LogicException;
use Tests\TestCase;
use Tests\TruncatesDatabase;

/**
 * TV1 - Danh mục & Sản phẩm.
 */
class Tv1ProductObjectsTest extends TestCase
{
    use TruncatesDatabase;

    private User $manager;
    private User $staff;

    protected function setUp() : void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->manager = User::factory()->role(Role::MANAGER)->create();
        $this->staff = User::factory()->role(Role::STAFF)->create();
    }

    public function test_fn_stock_status() : void
    {
        $this->assertSame('out', Procedure::scalar('fn_stock_status', [0, 5]));
        $this->assertSame('out', Procedure::scalar('fn_stock_status', [0, 0]));
        $this->assertSame('low', Procedure::scalar('fn_stock_status', [3, 5]));
        $this->assertSame('ok', Procedure::scalar('fn_stock_status', [5, 5]));
    }

    public function test_view_columns_and_value() : void
    {
        $category = Category::factory()->create(['Name' => 'Phụ kiện']);
        $product = Product::factory()->create(['FK_Category' => $category->Id, 'Quantity' => 4, 'ImportPrice' => 2500, 'MinStock' => 5]);

        $row = ProductListItem::findOrFail($product->Id);
        $this->assertEquals(10000, $row->StockValue);
        $this->assertSame('Phụ kiện', $row->CategoryName);
        $this->assertSame('low', $row->StockStatus);
        $this->assertTrue($row->isLowStock());

        $this->expectException(LogicException::class);
        $row->save();
    }

    public function test_sp_product_save_vietnamese_and_duplicate() : void
    {
        $category = Category::factory()->create();

        $id = $this->save(null, ['category_id' => $category->Id]);
        $product = Product::findOrFail($id);
        $this->assertSame('SP-Á1', $product->Code);
        $this->assertSame('Bàn phím cơ', $product->Name);
        $this->assertSame(0, $product->Quantity);
        $this->assertNotNull($product->CreatedAt);

        $this->assertBusinessError('Mã sản phẩm SP-Á1 đã tồn tại', fn () => $this->save(null, ['category_id' => $category->Id]));

        // Sửa chính nó giữ mã; không đụng tới tồn kho
        $product->update(['Quantity' => 7]);
        $this->assertSame($id, $this->save($id, ['name' => 'Bàn phím mới', 'category_id' => $category->Id]));
        $this->assertSame('Bàn phím mới', $product->fresh()->Name);
        $this->assertSame(7, $product->fresh()->Quantity);
        $this->assertSame(1, Product::count());
    }

    public function test_sp_product_save_percent_in_message() : void
    {
        $category = Category::factory()->create();
        $changes = ['code' => 'SP (50%) %s', 'category_id' => $category->Id];
        $this->save(null, $changes);

        $this->assertBusinessError('Mã sản phẩm SP (50%) %s đã tồn tại', fn () => $this->save(null, $changes));
    }

    public function test_sp_product_save_rules() : void
    {
        $category = Category::factory()->create();

        $this->assertBusinessError('Giá không được âm', fn () => $this->save(null, ['import_price' => -1, 'category_id' => $category->Id]));
        $this->assertBusinessError('Giá không được âm', fn () => $this->save(null, ['sale_price' => -1, 'category_id' => $category->Id]));
        $this->assertBusinessError('Danh mục không tồn tại', fn () => $this->save(null, ['category_id' => $category->Id + 1]));
        $this->assertBusinessError('Sản phẩm không tồn tại', fn () => $this->save(999999, ['category_id' => $category->Id]));
        $this->assertSame(0, Product::count());
    }

    public function test_trigger_blocks_delete_with_movement() : void
    {
        $used = Product::factory()->create();
        $this->addMovement($used);
        $free = Product::factory()->create();

        try {
            Product::find($used->Id)->delete();
            $this->fail('Trigger không chặn');
        } catch (QueryException $e) {
            $this->assertEquals(50000, $e->errorInfo[1]);
        }

        // Một câu lệnh đụng nhiều dòng: chặn cả câu lệnh
        try {
            Product::query()->delete();
            $this->fail('Trigger không chặn');
        } catch (QueryException $e) {
            $this->assertEquals(50000, $e->errorInfo[1]);
        }
        $this->assertSame(2, Product::count());

        $this->actingAs($this->manager)->from('/products')->delete("/products/{$used->Id}")
            ->assertRedirect('/products')
            ->assertSessionHas('error', 'Sản phẩm đã phát sinh nhập/xuất kho, không thể xóa');

        $this->delete("/products/{$free->Id}")->assertSessionHas('success', 'Xóa sản phẩm thành công');
        $this->assertNull($free->fresh());
        $this->assertNotNull($used->fresh());
    }

    public function test_trigger_blocks_delete_with_receipt_detail() : void
    {
        $product = Product::factory()->create();
        $receipt = ImportReceipt::create([
            'Code' => 'PN00001',
            'FK_Supplier' => Supplier::factory()->create()->Id,
            'Status' => 'draft',
            'ReceiptDate' => now()->toDateString(),
            'FK_CreatedBy' => $this->staff->id,
        ]);
        ImportReceiptDetail::create(['FK_ImportReceipt' => $receipt->Id, 'FK_Product' => $product->Id, 'Quantity' => 1, 'Price' => 1, 'Amount' => 1]);

        $this->actingAs($this->manager)->delete("/products/{$product->Id}")
            ->assertSessionHas('error', 'Sản phẩm đã phát sinh nhập/xuất kho, không thể xóa');
        $this->assertNotNull($product->fresh());
    }

    public function test_tx_category_merge() : void
    {
        [$a, $b] = Category::factory()->count(2)->create();
        $products = Product::factory()->count(2)->create(['FK_Category' => $a->Id]);

        $this->assertBusinessError('Không thể gộp danh mục vào chính nó', fn () => $this->merge($a->Id, $a->Id));
        $this->assertBusinessError('Danh mục không tồn tại', fn () => $this->merge($a->Id, $b->Id + 100));
        $this->assertBusinessError('Danh mục không tồn tại', fn () => $this->merge($b->Id + 100, $b->Id));
        $this->assertSame(2, $a->products()->count());

        $this->assertSame(2, $this->merge($a->Id, $b->Id));
        $this->assertNull($a->fresh());
        foreach ($products as $product) {
            $this->assertEquals($b->Id, $product->fresh()->FK_Category);
        }
    }

    public function test_web_category_merge() : void
    {
        $a = Category::factory()->create();
        $b = Category::factory()->create(['Name' => 'Thiết bị mạng']);
        Product::factory()->count(2)->create(['FK_Category' => $a->Id]);

        $this->actingAs($this->staff)->post("/categories/{$a->Id}/merge", ['target_id' => $b->Id])->assertForbidden();
        $this->get("/categories/{$a->Id}")->assertOk()->assertDontSee('Gộp danh mục');

        $this->actingAs($this->manager)->get("/categories/{$a->Id}")->assertOk()->assertSee('Gộp danh mục')->assertSee('Thiết bị mạng');
        $this->post("/categories/{$a->Id}/merge", [])->assertSessionHasErrors('target_id');
        $this->from("/categories/{$a->Id}")->post("/categories/{$a->Id}/merge", ['target_id' => $a->Id])
            ->assertRedirect("/categories/{$a->Id}")
            ->assertSessionHas('error', 'Không thể gộp danh mục vào chính nó');

        $this->post("/categories/{$a->Id}/merge", ['target_id' => $b->Id])
            ->assertRedirect("/categories/{$b->Id}")
            ->assertSessionHas('success', 'Đã chuyển 2 sản phẩm sang danh mục Thiết bị mạng');
        $this->assertNull($a->fresh());
    }

    public function test_web_product_store_and_update() : void
    {
        $category = Category::factory()->create();
        $data = ['Code' => 'SP-Á1', 'Name' => 'Bàn phím cơ', 'Unit' => 'Cái', 'ImportPrice' => '2500', 'SalePrice' => '3000', 'MinStock' => '5', 'Description' => '', 'FK_Category' => $category->Id];

        $this->actingAs($this->manager)->post('/products', $data)->assertSessionHas('success', 'Thêm sản phẩm thành công');
        $product = Product::where('Code', 'SP-Á1')->firstOrFail();
        $this->assertSame('Bàn phím cơ', $product->Name);
        $this->assertNull($product->Description);

        $this->put("/products/{$product->Id}", array_merge($data, ['Name' => 'Bàn phím mới', 'Description' => 'Mô tả dài']))
            ->assertSessionHas('success', 'Cập nhật sản phẩm thành công');
        $this->assertSame('Bàn phím mới', $product->fresh()->Name);
        $this->assertSame('Mô tả dài', $product->fresh()->Description);
    }

    public function test_web_lists_read_view() : void
    {
        $category = Category::factory()->create(['Name' => 'Phụ kiện']);
        Product::factory()->create(['Code' => 'SP-HET', 'FK_Category' => $category->Id, 'Quantity' => 0, 'MinStock' => 0, 'ImportPrice' => 1000]);
        Product::factory()->create(['Code' => 'SP-DU', 'FK_Category' => $category->Id, 'Quantity' => 4, 'MinStock' => 1, 'ImportPrice' => 2500]);

        $this->actingAs($this->manager)->get('/products?search=SP-DU')->assertOk()->assertSee('Phụ kiện')->assertSee('SP-DU')->assertDontSee('SP-HET');

        $response = $this->get('/stocks?category_id=' . $category->Id)->assertOk()->assertSee('Phụ kiện');
        $this->assertEquals(4, $response->viewData('totals')->Quantity);
        $this->assertEquals(10000, $response->viewData('totals')->Value);

        // low=1 lấy mọi hàng có StockStatus <> 'ok', kể cả hàng hết khi tồn tối thiểu = 0
        $this->get('/stocks?low=1')->assertOk()->assertSee('SP-HET')->assertDontSee('SP-DU');
        $this->get('/reports?low=1')->assertOk()->assertSee('SP-HET')->assertDontSee('SP-DU')->assertSee('table-danger');

        $response = $this->get('/reports')->assertOk()->assertSee('Phụ kiện');
        $this->assertSame(['Quantity' => 4, 'Value' => 10000.0], $response->viewData('totals'));
        $this->get('/reports?export=csv')->assertOk();
    }

    private function save(?int $id, array $changes = []) : int
    {
        $data = array_merge([
            'code' => 'SP-Á1',
            'name' => 'Bàn phím cơ',
            'unit' => 'Cái',
            'import_price' => 2500,
            'sale_price' => 3000,
            'min_stock' => 5,
            'description' => null,
            'category_id' => null,
        ], $changes);

        return (int) Procedure::call('sp_product_save', [$id, ...array_values($data)], ['product_id' => 'bigint'])['product_id'];
    }

    private function merge(int $from, int $to) : int
    {
        return (int) Procedure::call('tx_category_merge', [$from, $to], ['moved' => 'int'])['moved'];
    }

    private function addMovement(Product $product) : void
    {
        StockMovement::create([
            'FK_Product' => $product->Id,
            'Type' => StockMovement::IMPORT,
            'RefType' => 'import',
            'RefId' => 1,
            'RefCode' => 'PN00001',
            'Quantity' => 1,
            'BalanceAfter' => 1,
            'MovementDate' => now()->toDateString(),
        ]);
    }

    private function assertBusinessError(string $message, callable $action) : void
    {
        try {
            $action();
            $this->fail("Không có lỗi: {$message}");
        } catch (BusinessException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }
}
