<?php

namespace Tests\Feature\Database;

use App\Database\Procedure;
use App\Exceptions\BusinessException;
use App\Models\Customer;
use App\Models\ExportReceipt;
use App\Models\ImportReceipt;
use App\Models\ImportReceiptDetail;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Views\ImportReceiptListItem;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;
use Tests\TruncatesDatabase;

/**
 * TV2 - Phiếu nhập (+ procedure phụ trợ phiếu).
 */
class Tv2ImportObjectsTest extends TestCase
{
    use TruncatesDatabase;

    private User $manager;
    private User $staff;
    private Supplier $supplier;
    private Product $a;
    private Product $b;
    private StockService $service;

    protected function setUp() : void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->manager = User::factory()->role(Role::MANAGER)->create();
        $this->staff = User::factory()->role(Role::STAFF)->create();
        $this->supplier = Supplier::factory()->create(['Name' => 'Công ty Ánh Dương']);
        [$this->a, $this->b] = Product::factory()->count(2)->create(['Quantity' => 0]);
        $this->service = app(StockService::class);
    }

    public function test_fn_next_receipt_code() : void
    {
        foreach (['PN', 'PX', 'KK'] as $prefix) {
            $this->assertSame("{$prefix}00001", Procedure::scalar('fn_next_receipt_code', [$prefix]));
        }

        $first = $this->draft();
        $this->assertSame('PN00002', Procedure::scalar('fn_next_receipt_code', ['PN']));
        $this->assertNull(Procedure::scalar('fn_next_receipt_code', ['XX']));

        // Theo số lớn nhất trong Code, không theo Id (DELETE không reset identity)
        $this->service->deleteDraft($first, $this->staff);
        $this->assertSame('PN00001', $this->draft()->Code);
    }

    public function test_fn_next_receipt_code_after_99999() : void
    {
        $receipt = $this->draft();
        $next = function (string $code) use ($receipt) {
            ImportReceipt::whereKey($receipt->Id)->update(['Code' => $code]);
            return Procedure::scalar('fn_next_receipt_code', ['PN']);
        };

        $this->assertSame('PN99999', $next('PN99998'));
        $this->assertSame('PN100000', $next('PN99999'));
        $this->assertSame('PN100001', $next('PN100000'));
    }

    public function test_receipt_details_are_indexed_by_receipt() : void
    {
        // Thiếu index, WHERE FK_…Receipt = … quét cả bảng và chờ khóa của phiếu khác (deadlock)
        foreach (['Import', 'Export'] as $type) {
            $columns = DB::select(
                'SELECT c.name, ic.key_ordinal, ic.is_included_column
                FROM sys.indexes i
                JOIN sys.index_columns ic ON ic.object_id = i.object_id AND ic.index_id = i.index_id
                JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
                WHERE i.object_id = OBJECT_ID(?) AND i.type_desc = N\'NONCLUSTERED\'
                ORDER BY ic.is_included_column, c.name',
                ["dbo.{$type}ReceiptDetails"]
            );

            $this->assertSame(
                ["FK_{$type}Receipt:1", 'Amount:0', 'FK_Product:0', 'Quantity:0'],
                array_map(fn ($c) => "{$c->name}:{$c->key_ordinal}", $columns)
            );
        }
    }

    public function test_sp_import_save_creates_and_updates() : void
    {
        $receipt = $this->service->saveImport($this->data([[$this->a->Id, 10, 1000], [$this->b->Id, 2, 500]], 'Hàng đợt một'), $this->staff);

        $this->assertSame('PN00001', $receipt->Code);
        $this->assertSame('draft', $receipt->Status);
        $this->assertSame('Hàng đợt một', $receipt->Note);
        $this->assertEquals($this->staff->id, $receipt->FK_CreatedBy);
        $this->assertEquals(11000, $receipt->TotalAmount);
        $this->assertNotNull($receipt->CreatedAt);
        $this->assertEquals([10000, 1000], $receipt->details()->orderBy('Id')->pluck('Amount')->all());

        // Sửa: thay toàn bộ chi tiết, giữ mã và người lập
        $updated = $this->service->saveImport($this->data([[$this->b->Id, 3, '700.50']]), $this->manager, $receipt);

        $this->assertSame($receipt->Id, $updated->Id);
        $this->assertSame('PN00001', $updated->Code);
        $this->assertNull($updated->Note);
        $this->assertEquals($this->staff->id, $updated->FK_CreatedBy);
        $this->assertEquals(2101.5, $updated->TotalAmount);
        $this->assertSame(1, $updated->details()->count());
        $this->assertSame(1, ImportReceiptDetail::count());
    }

    public function test_sp_import_save_rejects_missing_or_approved() : void
    {
        $receipt = $this->approved();
        $this->assertBusinessError('Phiếu PN00001 không còn ở trạng thái nháp', fn () => $this->service->saveImport($this->data([[$this->b->Id, 1, 1]]), $this->staff, $receipt));
        $this->assertSame(1, $receipt->details()->count());
        $this->assertEquals($this->a->Id, $receipt->details()->first()->FK_Product);

        $gone = $this->draft();
        ImportReceipt::whereKey($gone->Id)->delete();
        $this->assertBusinessError('Phiếu không tồn tại', fn () => $this->service->saveImport($this->data([[$this->b->Id, 1, 1]]), $this->staff, $gone));
    }

    public function test_sp_import_save_checks_creator_and_role() : void
    {
        $receipt = $this->service->saveImport($this->data([[$this->a->Id, 10, 1000]], 'Bản gốc'), $this->staff);
        $other = User::factory()->role(Role::STAFF)->create();
        $change = $this->data([[$this->b->Id, 1, 1]], 'Bị sửa');

        $this->assertBusinessError('Bạn chỉ được sửa phiếu nháp do mình tạo', fn () => $this->service->saveImport($change, $other, $receipt));
        $this->assertBusinessError('Bạn chỉ được sửa phiếu nháp do mình tạo', fn () => $this->service->saveImport($change, new User, $receipt));
        $this->assertSame('Bản gốc', $receipt->fresh()->Note);
        $this->assertEquals([$this->a->Id], $receipt->details()->pluck('FK_Product')->all());

        // Quản lý sửa được phiếu của người khác, người lập sửa được phiếu của mình
        $this->assertSame('Bị sửa', $this->service->saveImport($change, $this->manager, $receipt)->Note);
        $this->assertSame('Bị sửa', $this->service->saveImport($change, $this->staff, $receipt)->Note);

        // Tạo mới: tài khoản phải còn hoạt động và có vai trò
        $other->update(['IsActive' => false]);
        $noRole = User::factory()->create();
        foreach ([$other, $noRole, new User] as $user) {
            $this->assertBusinessError('Bạn không có quyền lập phiếu', fn () => $this->service->saveImport($change, $user));
        }
        $this->assertSame(1, ImportReceipt::count());
    }

    public function test_sp_import_save_checks_lines() : void
    {
        $receipt = $this->service->saveImport($this->data([[$this->a->Id, 10, 1000]]), $this->staff);
        $invalid = 'Số lượng phải lớn hơn 0 và đơn giá không được âm';
        $cases = [
            [$invalid, [[$this->a->Id, -100, 1000]]],
            [$invalid, [[$this->a->Id, 0, 1000]]],
            [$invalid, [[$this->a->Id, 1, '-0.01']]],
            // Một dòng sai là hủy cả phiếu
            [$invalid, [[$this->a->Id, 1, 1000], [$this->b->Id, -1, -1000]]],
            ['Phiếu phải có ít nhất 1 sản phẩm', []],
        ];

        foreach ($cases as [$message, $lines]) {
            $this->assertBusinessError($message, fn () => $this->service->saveImport($this->data($lines), $this->staff));
            $this->assertBusinessError($message, fn () => $this->service->saveImport($this->data($lines), $this->staff, $receipt));
        }

        $this->assertSame(1, ImportReceipt::count());
        $this->assertSame([10], $receipt->details()->pluck('Quantity')->map(fn ($q) => (int) $q)->all());
        $this->assertEquals(10000, $receipt->fresh()->TotalAmount);

        // Đơn giá 0 (hàng tặng) hợp lệ
        $this->assertEquals(0, $this->service->saveImport($this->data([[$this->a->Id, 1, 0]]), $this->staff)->TotalAmount);
    }

    public function test_web_validates_lines_before_procedure() : void
    {
        $post = fn (array $details) => $this->actingAs($this->staff)->post('/imports', [
            'FK_Supplier' => $this->supplier->Id, 'ReceiptDate' => now()->toDateString(), 'details' => $details,
        ])->assertSessionMissing('error');

        $post([])->assertSessionHasErrors(['details' => 'Phiếu phải có ít nhất 1 sản phẩm']);
        $post([['FK_Product' => $this->a->Id, 'Quantity' => 0, 'Price' => -1]])
            ->assertSessionHasErrors(['details.0.Quantity', 'details.0.Price']);
        $this->assertSame(0, ImportReceipt::count());
    }

    public function test_trigger_blocks_editing_approved() : void
    {
        $receipt = $this->approved();

        $this->assertTriggerError('Phiếu PN00001 không còn ở trạng thái nháp', fn () => ImportReceipt::whereKey($receipt->Id)->update(['Note' => 'x']));
        $this->assertNull($receipt->fresh()->Note);

        // Một câu lệnh đụng nhiều dòng: một phiếu đã duyệt là chặn cả câu lệnh
        $draft = $this->draft();
        $this->assertTriggerError('Phiếu PN00001 không còn ở trạng thái nháp', fn () => ImportReceipt::query()->update(['Note' => 'x']));
        $this->assertNull($draft->fresh()->Note);
    }

    public function test_trigger_checks_new_status() : void
    {
        $receipt = $this->draft();
        $query = fn () => ImportReceipt::whereKey($receipt->Id);

        $this->assertTriggerError('Trạng thái phiếu không hợp lệ: done', fn () => $query()->update(['Status' => 'done']));
        $this->assertTriggerError('Trạng thái phiếu không hợp lệ: (50%)', fn () => $query()->update(['Status' => '(50%)']));
        $this->assertTriggerError('Phiếu đã duyệt phải có người duyệt', fn () => $query()->update(['Status' => 'approved']));
        $this->assertSame('draft', $receipt->fresh()->Status);
    }

    public function test_tx_import_approve_updates_stock_once() : void
    {
        $receipt = $this->draft();
        $approved = $this->service->approveImport($receipt, $this->manager, Carbon::parse('2026-01-02 09:30:00'));

        $this->assertSame('approved', $approved->Status);
        $this->assertEquals($this->manager->id, $approved->FK_ApprovedBy);
        $this->assertSame('2026-01-02 09:30', $approved->ApprovedAt->format('Y-m-d H:i'));
        $this->assertSame(10, $this->a->fresh()->Quantity);

        $movement = StockMovement::sole();
        $this->assertSame('import', $movement->Type);
        $this->assertSame('ImportReceipt', $movement->RefType);
        $this->assertEquals($receipt->Id, $movement->RefId);
        $this->assertSame('PN00001', $movement->RefCode);
        $this->assertSame(10, $movement->Quantity);
        $this->assertSame(10, $movement->BalanceAfter);
        $this->assertSame($receipt->ReceiptDate->toDateString(), $movement->MovementDate->toDateString());
        $this->assertNotNull($movement->CreatedAt);

        $this->assertBusinessError('Phiếu PN00001 không còn ở trạng thái nháp', fn () => $this->service->approveImport($receipt, $this->manager));
        $this->assertSame(10, $this->a->fresh()->Quantity);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_tx_import_approve_repeated_product_lines() : void
    {
        $this->a->update(['Quantity' => 1]);
        $receipt = $this->service->saveImport($this->data([[$this->a->Id, 10, 1], [$this->b->Id, 4, 1], [$this->a->Id, 5, 1]]), $this->staff);

        $approved = $this->service->approveImport($receipt, $this->manager);

        $this->assertNotNull($approved->ApprovedAt);
        $this->assertSame(16, $this->a->fresh()->Quantity);
        $this->assertSame(4, $this->b->fresh()->Quantity);
        $this->assertSame([11, 4, 16], StockMovement::orderBy('Id')->pluck('BalanceAfter')->all());
    }

    public function test_tx_import_approve_rejects_staff_and_missing() : void
    {
        $receipt = $this->draft();

        $this->assertBusinessError('Bạn không có quyền duyệt phiếu', fn () => $this->service->approveImport($receipt, $this->staff));
        $this->assertSame('draft', $receipt->fresh()->Status);
        $this->assertSame(0, $this->a->fresh()->Quantity);

        ImportReceipt::whereKey($receipt->Id)->delete();
        $this->assertBusinessError('Phiếu không tồn tại', fn () => $this->service->approveImport($receipt, $this->manager));
    }

    public function test_cancel_receipts() : void
    {
        $receipt = $this->draft();

        $this->assertBusinessError('Bạn không có quyền hủy phiếu', fn () => $this->service->cancel($receipt, $this->staff));
        // Không truyền actor và chưa đăng nhập (CLI)
        $this->assertBusinessError('Bạn không có quyền hủy phiếu', fn () => $this->service->cancel($receipt));
        $this->assertSame('draft', $receipt->fresh()->Status);

        $this->assertSame('cancelled', $this->service->cancel($receipt, $this->manager)->Status);
        $this->assertBusinessError('Phiếu PN00001 không còn ở trạng thái nháp', fn () => $this->service->cancel($receipt, $this->manager));

        $this->actingAs($this->manager);
        $this->assertSame('cancelled', $this->service->cancel($this->draft())->Status);

        // Phiếu xuất dùng chung procedure; chưa có trigger nên procedure phải tự chặn
        $export = $this->export('approved');
        $this->assertBusinessError('Phiếu PX00001 không còn ở trạng thái nháp', fn () => $this->service->cancel($export, $this->manager));
        $this->assertSame('approved', $export->fresh()->Status);

        $draft = $this->export('draft', 'PX00002');
        $this->assertSame('cancelled', $this->service->cancel($draft, $this->manager)->Status);

        ExportReceipt::whereKey($draft->Id)->delete();
        $this->assertBusinessError('Phiếu không tồn tại', fn () => $this->service->cancel($draft, $this->manager));
    }

    public function test_delete_draft_ownership() : void
    {
        $receipt = $this->draft();
        $other = User::factory()->role(Role::STAFF)->create();

        $this->assertBusinessError('Bạn chỉ được xóa phiếu nháp do mình tạo', fn () => $this->service->deleteDraft($receipt, $other));
        $this->assertBusinessError('Bạn chỉ được xóa phiếu nháp do mình tạo', fn () => $this->service->deleteDraft($receipt));
        $this->assertNotNull($receipt->fresh());

        $this->service->deleteDraft($receipt, $this->staff);
        $this->assertNull($receipt->fresh());
        $this->assertSame(0, ImportReceiptDetail::count());
        $this->assertBusinessError('Phiếu không tồn tại', fn () => $this->service->deleteDraft($receipt, $this->staff));

        // Quản lý xóa được phiếu của người khác, nhưng không xóa được phiếu đã duyệt
        $this->actingAs($this->manager);
        $mine = $this->draft();
        $this->service->deleteDraft($mine);
        $this->assertNull($mine->fresh());

        $approved = $this->approved();
        $this->assertBusinessError("Phiếu {$approved->Code} không còn ở trạng thái nháp", fn () => $this->service->deleteDraft($approved));
        $this->assertNotNull($approved->fresh());

        $export = $this->export('draft');
        $this->service->deleteDraft($export);
        $this->assertNull($export->fresh());
    }

    public function test_view_import_receipts() : void
    {
        $receipt = $this->service->saveImport($this->data([[$this->a->Id, 10, 1000], [$this->b->Id, 2, 500]]), $this->staff);

        $row = ImportReceiptListItem::findOrFail($receipt->Id);
        $this->assertSame('PN00001', $row->Code);
        $this->assertSame('Công ty Ánh Dương', $row->SupplierName);
        $this->assertSame($this->staff->name, $row->CreatorName);
        $this->assertNull($row->ApproverName);
        $this->assertSame(2, $row->ItemCount);
        $this->assertSame(11000.0, $row->TotalAmount);
        $this->assertSame($receipt->ReceiptDate->toDateString(), $row->ReceiptDate->toDateString());

        $this->service->approveImport($receipt, $this->manager);
        $this->assertSame($this->manager->name, ImportReceiptListItem::findOrFail($receipt->Id)->ApproverName);

        $this->actingAs($this->staff)->get('/imports?search=PN00001&status=approved')
            ->assertOk()->assertSee('PN00001')->assertSee('Công ty Ánh Dương')->assertSee($this->staff->name);
        $this->get('/imports?status=draft')->assertOk()->assertDontSee('PN00001');

        $this->expectException(LogicException::class);
        $row->delete();
    }

    private function data(array $lines, ?string $note = null) : array
    {
        return [
            'FK_Supplier' => $this->supplier->Id,
            'ReceiptDate' => now()->toDateString(),
            'Note' => $note,
            'details' => array_map(fn ($l) => ['FK_Product' => $l[0], 'Quantity' => $l[1], 'Price' => $l[2]], $lines),
        ];
    }

    private function draft() : ImportReceipt
    {
        return $this->service->saveImport($this->data([[$this->a->Id, 10, 1000]]), $this->staff);
    }

    private function approved() : ImportReceipt
    {
        return $this->service->approveImport($this->draft(), $this->manager);
    }

    private function export(string $status, string $code = 'PX00001') : ExportReceipt
    {
        return ExportReceipt::create([
            'Code' => $code,
            'FK_Customer' => Customer::factory()->create()->Id,
            'FK_CreatedBy' => $this->staff->id,
            'FK_ApprovedBy' => $status === 'approved' ? $this->manager->id : null,
            'Status' => $status,
            'ReceiptDate' => now()->toDateString(),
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

    private function assertTriggerError(string $message, callable $action) : void
    {
        try {
            $action();
            $this->fail("Trigger không chặn: {$message}");
        } catch (QueryException $e) {
            $this->assertSame($message, Procedure::businessMessage($e->getPrevious()));
        }
    }
}
