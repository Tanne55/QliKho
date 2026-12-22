<?php

namespace Tests\Feature\Database;

use App\Database\Procedure;
use App\Exceptions\BusinessException;
use App\Models\AuditLog;
use App\Models\ExportReceipt;
use App\Models\Customer;
use App\Models\ImportReceipt;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Views\UserAccount;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;
use Tests\TruncatesDatabase;

/**
 * TV5 - Người dùng & Bảo mật.
 */
class Tv5UserObjectsTest extends TestCase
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

    public function test_fn_user_has_role() : void
    {
        $this->assertEquals(1, Procedure::scalar('fn_user_has_role', [$this->admin->id, 'admin,manager']));
        $this->assertEquals(0, Procedure::scalar('fn_user_has_role', [$this->staff->id, 'admin,manager']));
        $this->assertEquals(1, Procedure::scalar('fn_user_has_role', [$this->staff->id, 'staff']));
        $this->assertEquals(0, Procedure::scalar('fn_user_has_role', [null, 'admin']));

        $this->staff->update(['IsActive' => false]);
        $this->assertEquals(0, Procedure::scalar('fn_user_has_role', [$this->staff->id, 'staff']));
    }

    public function test_view_hides_password() : void
    {
        $columns = Schema::getColumnListing('vw_user_accounts');
        $this->assertContains('RoleCode', $columns);
        $this->assertNotContains('password', $columns);
        $this->assertNotContains('remember_token', $columns);

        $this->makeImport($this->staff);
        $row = UserAccount::findOrFail($this->staff->id);
        $this->assertSame('staff', $row->RoleCode);
        $this->assertEquals(1, $row->ImportCount);
        $this->assertEquals(0, $row->ExportCount);

        $this->expectException(LogicException::class);
        $row->save();
    }

    public function test_sp_user_save_rules() : void
    {
        $this->assertBusinessError('Không thể tự khóa hoặc đổi quyền của chính mình', fn () => $this->save($this->admin, $this->admin, ['is_active' => false]));
        $this->assertBusinessError('Không thể tự khóa hoặc đổi quyền của chính mình', fn () => $this->save($this->admin, $this->admin, ['role_id' => $this->staff->FK_Role]));
        $this->assertBusinessError('Bạn không có quyền quản lý người dùng', fn () => $this->save($this->manager, $this->staff));
        $this->assertBusinessError("Email {$this->manager->email} đã được sử dụng", fn () => $this->save($this->admin, $this->staff, ['email' => $this->manager->email]));

        $gone = User::factory()->role(Role::STAFF)->create();
        User::whereKey($gone->id)->delete();
        $this->assertBusinessError('Tài khoản không tồn tại', fn () => $this->save($this->admin, $gone));

        $id = $this->save($this->admin, null, ['name' => 'Nguyễn Văn Ánh', 'email' => 'anh@example.com', 'password' => 'hash-moi']);
        $this->assertGreaterThan(0, $id);
        $user = User::findOrFail($id);
        $this->assertSame('Nguyễn Văn Ánh', $user->name);
        $this->assertSame('hash-moi', $user->password);
        $this->assertNotNull($user->created_at);

        // Mật khẩu NULL khi sửa: giữ nguyên
        $this->save($this->admin, $user, ['name' => 'Tên mới']);
        $this->assertSame('hash-moi', $user->fresh()->password);
        $this->assertSame('Tên mới', $user->fresh()->name);
    }

    public function test_duplicate_email_with_percent_in_message() : void
    {
        $email = 'a%b(100%)@example.com';
        $this->staff->update(['email' => $email]);
        $message = "Email {$email} đã được sử dụng";

        $this->assertBusinessError($message, fn () => $this->save($this->admin, null, ['email' => $email]));
        $this->assertBusinessError($message, fn () => Procedure::call(
            'sp_user_register',
            ['B', $email, null, 'hash'],
            ['user_id' => 'bigint']
        ));
    }

    public function test_trigger_logs_role_change_and_lock() : void
    {
        DB::statement("EXEC sp_set_session_context N'app_user_id', " . (int) $this->admin->id);

        $this->save($this->admin, $this->staff, ['role_id' => $this->manager->FK_Role, 'is_active' => false]);

        $logs = AuditLog::orderBy('Action')->get();
        $this->assertSame(['locked', 'role_changed'], $logs->pluck('Action')->all());
        foreach ($logs as $log) {
            $this->assertEquals($this->admin->id, $log->FK_Actor);
            $this->assertEquals($this->staff->id, $log->RecordId);
            $this->assertSame('users', $log->TableName);
        }
        $this->assertSame(['FK_Role' => (int) $this->staff->FK_Role], json_decode($logs[1]->OldValue, true));
        $this->assertSame(['FK_Role' => (int) $this->manager->FK_Role], json_decode($logs[1]->NewValue, true));
    }

    public function test_trigger_logs_unlock_and_password_without_hash() : void
    {
        $this->staff->update(['IsActive' => false]);
        AuditLog::query()->delete();

        $this->staff->update(['IsActive' => true, 'password' => 'hash-moi']);

        $logs = AuditLog::orderBy('Action')->get();
        $this->assertSame(['password_changed', 'unlocked'], $logs->pluck('Action')->all());
        $this->assertNull($logs[0]->OldValue);
        $this->assertNull($logs[0]->NewValue);
    }

    public function test_trigger_handles_multi_row_update() : void
    {
        User::query()->update(['IsActive' => false]);

        $this->assertSame(3, AuditLog::where('Action', 'locked')->count());
        $this->assertSame(3, AuditLog::count());
    }

    public function test_tx_user_remove_locks_when_has_receipts() : void
    {
        $this->makeImport($this->staff);

        $this->assertSame('locked', $this->remove($this->staff, $this->admin));
        $this->assertFalse($this->staff->fresh()->IsActive);

        $this->assertSame('deleted', $this->remove($this->manager, $this->admin));
        $this->assertNull($this->manager->fresh());

        $log = AuditLog::where('Action', 'deleted')->firstOrFail();
        $this->assertEquals($this->manager->id, $log->RecordId);
        $this->assertEquals($this->admin->id, $log->FK_Actor);
        $this->assertSame(['email' => $this->manager->email, 'name' => $this->manager->name], json_decode($log->OldValue, true));
    }

    public function test_tx_user_remove_counts_approved_export() : void
    {
        ExportReceipt::create([
            'Code' => 'PX00001',
            'FK_Customer' => Customer::factory()->create()->Id,
            'Status' => 'approved',
            'ReceiptDate' => now()->toDateString(),
            'FK_CreatedBy' => $this->staff->id,
            'FK_ApprovedBy' => $this->manager->id,
        ]);

        $this->assertSame('locked', $this->remove($this->manager, $this->admin));
        $this->assertNotNull($this->manager->fresh());
    }

    public function test_tx_user_remove_locks_when_has_stock_adjustment() : void
    {
        DB::table('StockAdjustments')->insert([
            'Code' => 'DC00001',
            'FK_Product' => Product::factory()->create()->Id,
            'OldQuantity' => 0,
            'NewQuantity' => 1,
            'Reason' => 'Kiểm kê',
            'FK_CreatedBy' => $this->staff->id,
        ]);

        $this->assertSame('locked', $this->remove($this->staff, $this->admin));
        $this->assertNotNull($this->staff->fresh());
    }

    public function test_tx_user_remove_rules() : void
    {
        $this->assertBusinessError('Bạn không có quyền quản lý người dùng', fn () => $this->remove($this->staff, $this->manager));
        $this->assertBusinessError('Không thể xóa chính mình', fn () => $this->remove($this->admin, $this->admin));
        $this->assertSame(3, User::count());

        // Tài khoản vừa bị admin khác xóa
        $this->remove($this->staff, $this->admin);
        $this->assertBusinessError('Tài khoản không tồn tại', fn () => $this->remove($this->staff, $this->admin));
        $this->assertSame(1, AuditLog::where('Action', 'deleted')->count());
    }

    public function test_web_user_store_and_update() : void
    {
        $data = ['name' => 'Trần Thị Bích', 'email' => 'bich@example.com', 'Phone' => '', 'password' => 'secret1', 'FK_Role' => $this->staff->FK_Role, 'IsActive' => '1'];

        $this->actingAs($this->admin)->post('/users', $data)->assertSessionHas('success');
        $user = User::where('email', 'bich@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret1', $user->password));
        $this->assertNull($user->Phone);
        $this->assertTrue($user->IsActive);

        $this->put("/users/{$user->id}", array_merge($data, ['name' => 'Tên mới', 'password' => '', 'IsActive' => null]))
            ->assertSessionHas('success');
        $this->assertSame('Tên mới', $user->fresh()->name);
        $this->assertTrue(Hash::check('secret1', $user->fresh()->password));
        $this->assertFalse($user->fresh()->IsActive);

        $this->from("/users/{$this->admin->id}/edit")
            ->put("/users/{$this->admin->id}", ['name' => 'A', 'email' => $this->admin->email, 'FK_Role' => $this->admin->FK_Role])
            ->assertRedirect("/users/{$this->admin->id}/edit")
            ->assertSessionHas('error', 'Không thể tự khóa hoặc đổi quyền của chính mình');

        $this->get('/users?search=bich&role_id=' . $this->staff->FK_Role)->assertOk()->assertSee('bich@example.com')->assertSee('Nhân viên kho');
    }

    public function test_web_user_destroy_with_receipts_locks() : void
    {
        $this->makeImport($this->staff);

        $this->actingAs($this->admin)->delete("/users/{$this->staff->id}")
            ->assertSessionHas('success', 'Tài khoản có phiếu kho nên đã được khóa thay vì xóa');
        $this->assertFalse($this->staff->fresh()->IsActive);

        $this->delete("/users/{$this->manager->id}")->assertSessionHas('success', 'Xóa người dùng thành công');
        $this->delete("/users/{$this->admin->id}")->assertSessionHas('error', 'Không thể xóa chính mình');
    }

    public function test_register_creates_staff() : void
    {
        $this->post('/register', [
            'name' => 'Lê Văn Đức',
            'email' => 'duc@example.com',
            'password' => 'secret1',
            'password_confirmation' => 'secret1',
        ])->assertRedirect('/')->assertSessionHas('success');

        $row = UserAccount::where('email', 'duc@example.com')->firstOrFail();
        $this->assertSame('staff', $row->RoleCode);
        $this->assertSame('Lê Văn Đức', $row->name);
        $this->assertTrue($row->IsActive);
        $this->assertAuthenticatedAs(User::find($row->id));

        $this->assertBusinessError('Email duc@example.com đã được sử dụng', fn () => Procedure::call(
            'sp_user_register',
            ['B', 'duc@example.com', null, 'hash'],
            ['user_id' => 'bigint']
        ));
    }

    public function test_audit_log_page_is_admin_only() : void
    {
        $this->actingAs($this->manager)->get('/audit-logs')->assertForbidden();

        DB::statement("EXEC sp_set_session_context N'app_user_id', " . (int) $this->admin->id);
        $this->staff->update(['IsActive' => false]);

        $this->actingAs($this->admin)->get('/audit-logs')->assertOk()->assertSee('locked')->assertSee($this->admin->name);

        // Người thực hiện đã bị xóa: còn hiện được mã
        AuditLog::query()->update(['FK_Actor' => 987654]);
        $this->get('/audit-logs')->assertOk()->assertSee('#987654');
        // Không rõ người thực hiện (sửa thẳng trong SSMS)
        AuditLog::query()->update(['FK_Actor' => null]);
        $this->get('/audit-logs')->assertOk()->assertDontSee('<td>#', false);
    }

    private function save(User $actor, ?User $target, array $changes = []) : int
    {
        $data = array_merge([
            'name' => $target?->name ?? 'Người mới',
            'email' => $target?->email ?? 'moi@example.com',
            'phone' => $target?->Phone,
            'password' => null,
            'role_id' => $target?->FK_Role ?? $this->staff->FK_Role,
            'is_active' => true,
        ], $changes);

        return (int) Procedure::call(
            'sp_user_save',
            [$target?->id, $data['name'], $data['email'], $data['phone'], $data['password'], $data['role_id'], $data['is_active'], $actor->id],
            ['user_id' => 'bigint']
        )['user_id'];
    }

    private function remove(User $target, User $actor) : string
    {
        return Procedure::call('tx_user_remove', [$target->id, $actor->id], ['action' => 'nvarchar(10)'])['action'];
    }

    private function makeImport(User $creator) : ImportReceipt
    {
        return ImportReceipt::create([
            'Code' => 'PN00001',
            'FK_Supplier' => Supplier::factory()->create()->Id,
            'Status' => 'draft',
            'ReceiptDate' => now()->toDateString(),
            'FK_CreatedBy' => $creator->id,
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
