<?php

namespace Tests\Feature\Database;

use App\Database\DbSecurity;
use App\Database\Procedure;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\ExportReceipt;
use App\Models\ImportReceipt;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use PDOException;
use RuntimeException;
use Tests\TestCase;
use Tests\TruncatesDatabase;

/**
 * Phân quyền tầng CSDL: SQL Server tự chặn thao tác trái quyền của từng vai trò.
 */
class DbRoleSecurityTest extends TestCase
{
    use TruncatesDatabase;

    const PERMISSION_DENIED = 229;

    private User $admin;
    private User $manager;
    private User $staff;

    protected function setUp() : void
    {
        parent::setUp();
        config(['qlkho.db_role_switch' => true]);
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->role(Role::ADMIN)->create();
        $this->manager = User::factory()->role(Role::MANAGER)->create();
        $this->staff = User::factory()->role(Role::STAFF)->create();
    }

    public function test_staff_denied_direct_write() : void
    {
        $product = Product::factory()->create();

        $this->asDbUser('qlkho_staff', function () use ($product) {
            $this->assertDenied(fn () => DB::update('UPDATE Products SET Quantity = 999'));
            $this->assertDenied(fn () => DB::insert(
                "INSERT INTO StockMovements (FK_Product, Type, RefType, RefId, RefCode, Quantity, BalanceAfter, MovementDate)
                VALUES (?, 'import', 'ImportReceipt', 1, 'PN00001', 1, 1, '2026-12-01')",
                [$product->Id]
            ));
        });

        $this->assertSame(0, $product->fresh()->Quantity);
    }

    public function test_deny_reaches_admin_through_nested_roles() : void
    {
        $this->asDbUser('qlkho_admin', function () {
            $this->assertDenied(fn () => DB::delete('DELETE FROM AuditLogs'));
            $this->assertDenied(fn () => DB::update("UPDATE ImportReceipts SET Status = 'approved'"));
            $this->assertDenied(fn () => DB::update('UPDATE Products SET Quantity = 999'));
        });
    }

    public function test_staff_can_call_allowed_procedure() : void
    {
        $product = Product::factory()->create();
        $supplier = Supplier::factory()->create();

        $this->asDbUser('qlkho_staff', function () use ($product, $supplier) {
            $id = Procedure::call('sp_import_save', [
                null, $supplier->Id, '2026-12-01', null, $this->staff->id,
                json_encode([['FK_Product' => $product->Id, 'Quantity' => 3, 'Price' => 1000]]),
            ], ['receipt_id' => 'BIGINT'])['receipt_id'];

            $this->assertEquals(3000, ImportReceipt::findOrFail($id)->TotalAmount);
            $this->assertDenied(fn () => Procedure::call('tx_import_approve', [$id, $this->manager->id, null]));
        });

        $this->assertSame('draft', ImportReceipt::firstOrFail()->Status);
    }

    public function test_manager_cannot_read_user_view() : void
    {
        $this->asDbUser('qlkho_manager', fn () => $this->assertDenied(fn () => DB::select('SELECT * FROM vw_user_accounts')));
        $this->asDbUser('qlkho_admin', fn () => $this->assertCount(3, DB::select('SELECT * FROM vw_user_accounts')));
    }

    public function test_apply_is_repeatable_and_drop_removes_principals() : void
    {
        $principals = "SELECT COUNT(*) AS n FROM sys.database_principals WHERE name LIKE '%qlkho[_]%'";

        try {
            DbSecurity::apply();
            $this->assertEquals(8, DB::selectOne($principals)->n);

            DbSecurity::drop();
            $this->assertEquals(0, DB::selectOne($principals)->n);
            DbSecurity::drop();
        } finally {
            DbSecurity::apply();
        }
        $this->assertEquals(8, DB::selectOne($principals)->n);
    }

    public function test_middleware_impersonates() : void
    {
        Route::middleware(['web', 'auth'])->get('/_test/db-user', fn () => $this->dbUser());
        Route::middleware('web')->get('/_test/db-guest', fn () => $this->dbUser());

        $this->get('/_test/db-guest')->assertOk()->assertSee('qlkho_guest');
        $this->assertSame('dbo', $this->dbUser());

        foreach (['staff', 'manager', 'admin'] as $role) {
            $this->actingAs($this->$role)->get('/_test/db-user')->assertOk()->assertSee("qlkho_{$role}");
            $this->assertSame('dbo', $this->dbUser());
        }

        $product = $this->makeProductInStock(10);
        $this->assertSame(10, $product->Quantity);
    }

    public function test_switch_off_keeps_dbo() : void
    {
        config(['qlkho.db_role_switch' => false]);
        Route::middleware(['web', 'auth'])->get('/_test/db-user', fn () => $this->dbUser());

        $this->actingAs($this->staff)->get('/_test/db-user')->assertOk()->assertSee('dbo');
    }

    public function test_reverts_after_exception() : void
    {
        Route::middleware(['web', 'auth'])->get('/_test/boom', fn () => throw new RuntimeException('lỗi gốc'));

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->staff)->get('/_test/boom');
            $this->fail('Không ném lỗi');
        } catch (RuntimeException $e) {
            $this->assertSame('lỗi gốc', $e->getMessage());
        }
        $this->assertSame('dbo', $this->dbUser());
    }

    public function test_failed_revert_drops_connection_and_keeps_original_exception() : void
    {
        // NO REVERT: câu REVERT của middleware sẽ báo lỗi
        Route::middleware(['web', 'auth'])->get('/_test/no-revert', function () {
            DB::unprepared("REVERT; EXECUTE AS USER = N'qlkho_staff' WITH NO REVERT;");
            throw new RuntimeException('lỗi gốc');
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->staff)->get('/_test/no-revert');
            $this->fail('Không ném lỗi');
        } catch (RuntimeException $e) {
            $this->assertSame('lỗi gốc', $e->getMessage());
        }
        $this->assertSame('dbo', $this->dbUser());
    }

    public function test_reconnect_after_unreverted_impersonation() : void
    {
        DB::unprepared("EXECUTE AS USER = N'qlkho_staff'");
        DB::disconnect();

        $this->assertSame('dbo', $this->dbUser());
    }

    public function test_user_without_role_is_logged_out() : void
    {
        $this->post('/login', ['email' => $this->staff->email, 'password' => 'password'])->assertRedirect('/');
        $token = csrf_token();
        $this->staff->update(['FK_Role' => null]);

        // Bỏ user đã nạp ở request trước, request sau đọc lại từ session
        Auth::forgetGuards();
        $this->get('/stocks')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Tài khoản chưa được phân quyền');
        $this->assertNotSame($token, csrf_token());
        $this->assertSame('dbo', $this->dbUser());

        Auth::forgetGuards();
        $this->assertGuest();
        $this->get('/stocks')->assertRedirect('/login')->assertSessionMissing('error');
    }

    public function test_locked_user_is_logged_out() : void
    {
        $this->post('/login', ['email' => $this->staff->email, 'password' => 'password', 'remember' => '1'])->assertRedirect('/');
        $token = csrf_token();
        $this->staff->update(['IsActive' => false]);

        // Guard còn giữ user nạp trước khi bị khóa: trạng thái phải đọc lại từ CSDL
        $this->get('/stocks')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Tài khoản đã bị khóa, vui lòng liên hệ quản trị viên');
        $this->assertNotSame($token, csrf_token());
        $this->assertSame('dbo', $this->dbUser());

        Auth::forgetGuards();
        $this->assertGuest();
        $this->get('/stocks')->assertRedirect('/login')->assertSessionMissing('error');
    }

    public function test_locked_user_cannot_return_with_remember_cookie() : void
    {
        $response = $this->post('/login', ['email' => $this->manager->email, 'password' => 'password', 'remember' => '1']);
        $cookie = $response->getCookie(Auth::guard()->getRecallerName());
        $this->manager->update(['IsActive' => false]);

        // Phiên hết hạn, chỉ còn cookie "Ghi nhớ đăng nhập"
        session()->flush();
        Auth::forgetGuards();
        $this->withCookie($cookie->getName(), $cookie->getValue())->post('/categories', ['Name' => 'Linh kiện'])
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Tài khoản đã bị khóa, vui lòng liên hệ quản trị viên');
        $this->assertSame(0, Category::count());

        Auth::forgetGuards();
        $this->get('/stocks')->assertRedirect('/login')->assertSessionMissing('error');
    }

    public function test_lost_connection_fails_instead_of_running_as_dbo() : void
    {
        $losses = [
            'mất kết nối' => fn () => DB::disconnect(),
            'lỗi khi chạy truy vấn' => fn () => DB::connection()->setPdo(fn () => throw new PDOException('Communication link failure')),
            'trong transaction' => fn () => DB::transaction(function () {
                DB::disconnect();
                DB::select('SELECT 1 AS n');
            }),
        ];
        $lose = null;
        Route::middleware(['web', 'auth'])->get('/_test/lost', function () use (&$lose) {
            $lose();
            return $this->dbUser();
        });
        Route::middleware(['web', 'auth'])->get('/_test/db-user', fn () => DB::transaction(fn () => $this->dbUser()));

        foreach ($losses as $name => $lose) {
            $response = $this->actingAs($this->staff)->get('/_test/lost');
            $this->assertSame(500, $response->getStatusCode(), "{$name}: chạy tiếp dưới {$response->getContent()}");
            $this->assertInstanceOf(LostConnectionException::class, $response->exception, $name);

            // Request sau trong cùng tiến trình kết nối lại bình thường
            $this->assertSame(0, DB::transactionLevel(), $name);
            $this->assertSame('dbo', $this->dbUser(), $name);
            $this->get('/_test/db-user')->assertOk()->assertSee('qlkho_staff');
        }
    }

    public function test_connection_reconnects_normally_after_request() : void
    {
        Route::middleware('web')->get('/_test/ok', fn () => 'ok');
        Route::middleware(['web', 'auth'])->get('/_test/boom', fn () => throw new RuntimeException('lỗi gốc'));

        $this->get('/_test/ok')->assertOk();
        DB::disconnect();
        $this->assertSame('dbo', $this->dbUser());

        $this->actingAs($this->staff)->get('/_test/boom')->assertStatus(500);
        DB::disconnect();
        $this->assertSame('dbo', $this->dbUser());
    }

    public function test_audit_actor_survives_failed_first_revert() : void
    {
        // Lần đọc vai trò đầu tiên (dưới qlkho_guest) làm câu REVERT báo lỗi, middleware phải bỏ kết nối
        $done = false;
        Role::retrieved(function () use (&$done) {
            if (!$done) {
                $done = true;
                DB::unprepared("REVERT; EXECUTE AS USER = N'qlkho_guest' WITH NO REVERT;");
            }
        });

        $this->actingAs($this->admin->fresh())->put("/users/{$this->staff->id}", [
            'name' => $this->staff->name,
            'email' => $this->staff->email,
            'FK_Role' => $this->staff->FK_Role,
        ])->assertSessionHas('success');

        $this->assertTrue($done);
        $this->assertEquals($this->admin->id, AuditLog::where('Action', 'locked')->firstOrFail()->FK_Actor);
    }

    public function test_unknown_role_code_is_never_executed() : void
    {
        $role = Role::create(['Code' => "x'; REVERT; --", 'Name' => 'Lạ']);
        $this->staff->update(['FK_Role' => $role->Id]);

        $this->actingAs($this->staff->fresh())->get('/stocks')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Tài khoản chưa được phân quyền');
        $this->assertGuest();
    }

    public function test_audit_actor_is_web_user() : void
    {
        $this->actingAs($this->admin)->put("/users/{$this->staff->id}", [
            'name' => $this->staff->name,
            'email' => $this->staff->email,
            'FK_Role' => $this->staff->FK_Role,
        ])->assertSessionHas('success');

        $log = AuditLog::where('Action', 'locked')->firstOrFail();
        $this->assertEquals($this->admin->id, $log->FK_Actor);
        $this->assertEquals($this->staff->id, $log->RecordId);
    }

    public function test_account_flows_with_db_roles() : void
    {
        $this->post('/register', [
            'name' => 'Lê Văn Đức', 'email' => 'duc@example.com', 'password' => 'secret1', 'password_confirmation' => 'secret1',
        ])->assertRedirect('/')->assertSessionHas('success');
        $this->put('/change-password', [
            'current_password' => 'secret1', 'password' => 'secret2', 'password_confirmation' => 'secret2',
        ])->assertRedirect('/')->assertSessionHas('success');
        $this->post('/logout')->assertRedirect('/login');

        // "Ghi nhớ" ghi remember_token khi đăng nhập và đổi token khi đăng xuất
        $this->post('/login', ['email' => 'duc@example.com', 'password' => 'secret2', 'remember' => '1'])->assertRedirect('/');
        $token = User::where('email', 'duc@example.com')->value('remember_token');
        $this->assertNotNull($token);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertNotSame($token, User::where('email', 'duc@example.com')->value('remember_token'));
        $this->assertSame('dbo', $this->dbUser());
    }

    public function test_manager_writes_catalog_with_db_roles() : void
    {
        $this->actingAs($this->manager);

        $this->post('/categories', ['Name' => 'Linh kiện'])->assertSessionHas('success');
        $category = Category::firstOrFail();
        $this->put("/categories/{$category->Id}", ['Name' => 'Phụ kiện'])->assertSessionHas('success');

        $this->post('/products', [
            'Code' => 'SP-01', 'Name' => 'Bàn phím', 'Unit' => 'cái', 'ImportPrice' => 1, 'SalePrice' => 2, 'MinStock' => 0,
            'FK_Category' => $category->Id,
        ])->assertSessionHas('success');
        $product = Product::firstOrFail();
        $this->delete("/products/{$product->Id}")->assertSessionHas('success');
        $this->delete("/categories/{$category->Id}")->assertSessionHas('success');

        $this->assertSame(0, Product::count() + Category::count());
    }

    /**
     * Mỗi procedure chạy dưới đúng vai trò dùng nó trên web: cấp nhầm role sẽ ra lỗi 229 (trang 500).
     */
    public function test_procedure_flows_with_db_roles() : void
    {
        $product = $this->makeProductInStock(50);
        $supplier = Supplier::firstOrFail();
        $customer = Customer::factory()->create();
        $draft = function (string $type) use ($product, $supplier, $customer) {
            $partner = $type === 'imports' ? ['FK_Supplier' => $supplier->Id] : ['FK_Customer' => $customer->Id];
            $data = $partner + ['ReceiptDate' => now()->toDateString(), 'details' => [['FK_Product' => $product->Id, 'Quantity' => 1]]];

            $this->actingAs($this->staff)->post("/{$type}", $data)->assertSessionHas('success');
            $id = ($type === 'imports' ? ImportReceipt::query() : ExportReceipt::query())->max('Id');
            $this->put("/{$type}/{$id}", $data)->assertSessionHas('success');

            return "/{$type}/{$id}";
        };

        // Nhân viên: sp_import_save, sp_export_save, sp_receipt_delete_draft
        foreach (['imports', 'exports'] as $type) {
            $this->delete($draft($type))->assertSessionHas('success');
        }

        foreach (['manager' => $this->manager, 'admin' => $this->admin] as $role => $user) {
            // tx_import_approve, tx_export_approve, sp_receipt_cancel, sp_receipt_delete_draft
            foreach (['imports', 'exports'] as $type) {
                [$approve, $cancel, $delete] = [$draft($type), $draft($type), $draft($type)];
                $this->actingAs($user);
                $this->post("{$approve}/approve")->assertSessionHas('success');
                $this->post("{$cancel}/cancel")->assertSessionHas('success');
                $this->delete($delete)->assertSessionHas('success');
            }
            $this->assertSame(50, $product->fresh()->Quantity);

            $this->post("/stocks/{$product->Id}/adjust", ['Quantity' => 40, 'Reason' => 'Kiểm kê'])->assertSessionHas('success');
            $this->post("/stocks/{$product->Id}/adjust", ['Quantity' => 50, 'Reason' => 'Kiểm kê'])->assertSessionHas('success');

            $target = Category::factory()->create();
            $this->post('/categories/' . $product->fresh()->FK_Category . '/merge', ['target_id' => $target->Id])
                ->assertSessionHas('success', "Đã chuyển 1 sản phẩm sang danh mục {$target->Name}");
        }

        // Quản trị viên: sp_user_save, tx_user_remove (có phiếu thì khóa, chưa có thì xóa)
        $this->post('/users', [
            'name' => 'Người mới', 'email' => 'moi@example.com', 'password' => 'secret1', 'FK_Role' => $this->staff->FK_Role, 'IsActive' => '1',
        ])->assertSessionHas('success');
        $new = User::where('email', 'moi@example.com')->firstOrFail();
        $this->delete("/users/{$new->id}")->assertSessionHas('success');
        $this->delete("/users/{$this->staff->id}")->assertSessionHas('success');
        $this->assertNull($new->fresh());
        $this->assertFalse($this->staff->fresh()->IsActive);
    }

    public function test_all_pages_render_with_db_roles() : void
    {
        $product = $this->makeProductInStock(5);
        $supplier = Supplier::firstOrFail();
        $customer = Customer::factory()->create();
        $import = ImportReceipt::firstOrFail();
        $this->actingAs($this->staff)->post('/exports', [
            'FK_Customer' => $customer->Id,
            'ReceiptDate' => now()->toDateString(),
            'details' => [['FK_Product' => $product->Id, 'Quantity' => 1]],
        ])->assertSessionHas('success');
        $export = ExportReceipt::firstOrFail();

        $staffPages = [
            '/', '/change-password', '/stocks', "/stocks/{$product->Id}", '/stocks?low=1',
            '/imports', '/imports/create', "/imports/{$import->Id}",
            '/exports', '/exports/create', "/exports/{$export->Id}", "/exports/{$export->Id}/edit",
            '/products', "/products/{$product->Id}",
            '/categories', "/categories/{$product->FK_Category}",
            '/suppliers', "/suppliers/{$supplier->Id}",
            '/customers', "/customers/{$customer->Id}",
        ];
        $managerPages = [
            '/products/create', "/products/{$product->Id}/edit",
            '/categories/create', "/categories/{$product->FK_Category}/edit",
            '/suppliers/create', "/suppliers/{$supplier->Id}/edit",
            '/customers/create', "/customers/{$customer->Id}/edit",
            '/reports', '/reports/import-export', '/reports/stock-card', "/reports/stock-card?product_id={$product->Id}", '/reports/top-products',
        ];
        $adminPages = ['/users', '/users/create', "/users/{$this->staff->id}", "/users/{$this->staff->id}/edit", '/audit-logs'];

        $this->assertPagesOk($this->staff, $staffPages);
        $this->assertPagesOk($this->manager, array_merge($staffPages, $managerPages));
        $this->assertPagesOk($this->admin, array_merge($staffPages, $managerPages, $adminPages));
        $this->actingAs($this->staff)->get('/reports')->assertForbidden();
        $this->actingAs($this->manager)->get('/audit-logs')->assertForbidden();

        $this->post('/logout');
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
    }

    public function test_csv_stream_runs_no_query_after_revert() : void
    {
        $product = $this->makeProductInStock(5);
        $this->actingAs($this->manager);

        foreach (['/reports?', '/reports/import-export?', "/reports/stock-card?product_id={$product->Id}&", '/reports/top-products?type=import&'] as $url) {
            $response = $this->get("{$url}export=csv")->assertOk();

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertNotSame('', $response->streamedContent());
            $this->assertSame([], DB::getQueryLog(), $url);
            DB::disableQueryLog();
        }
    }

    private function asDbUser(string $user, callable $fn) : void
    {
        DB::unprepared("EXECUTE AS USER = N'{$user}'");
        try {
            $fn();
        } finally {
            DB::unprepared('REVERT');
        }
    }

    private function dbUser() : string
    {
        return DB::selectOne('SELECT USER_NAME() AS u')->u;
    }

    private function assertDenied(callable $action) : void
    {
        try {
            $action();
            $this->fail('SQL Server không chặn thao tác');
        } catch (QueryException $e) {
            $this->assertEquals(self::PERMISSION_DENIED, $e->errorInfo[1], $e->getMessage());
        }
    }

    private function assertPagesOk(User $user, array $pages) : void
    {
        foreach ($pages as $page) {
            $status = $this->actingAs($user->fresh())->get($page)->getStatusCode();
            $this->assertSame(200, $status, "{$user->role->Code} {$page}");
        }
    }

    /**
     * Nhân viên lập phiếu nhập, quản lý duyệt, đều qua web.
     */
    private function makeProductInStock(int $quantity) : Product
    {
        $product = Product::factory()->create(['Quantity' => 0]);

        $this->actingAs($this->staff)->post('/imports', [
            'FK_Supplier' => Supplier::factory()->create()->Id,
            'ReceiptDate' => now()->toDateString(),
            'details' => [['FK_Product' => $product->Id, 'Quantity' => $quantity]],
        ])->assertSessionHas('success');
        $this->actingAs($this->manager)->post('/imports/' . ImportReceipt::latest('Id')->firstOrFail()->Id . '/approve')
            ->assertSessionHas('success');

        return $product->fresh();
    }
}
