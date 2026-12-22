<?php

namespace Tests\Feature\Database;

use App\Database\Procedure;
use App\Exceptions\BusinessException;
use App\Models\Customer;
use App\Models\ExportReceipt;
use App\Models\ExportReceiptDetail;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Views\ExportReceiptListItem;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use LogicException;
use Tests\TestCase;
use Tests\TruncatesDatabase;

/**
 * TV3 - Phiếu xuất.
 */
class Tv3ExportObjectsTest extends TestCase
{
    use TruncatesDatabase;

    private User $manager;
    private User $staff;
    private Customer $customer;
    private Product $a;
    private Product $b;
    private StockService $service;

    protected function setUp() : void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->manager = User::factory()->role(Role::MANAGER)->create();
        $this->staff = User::factory()->role(Role::STAFF)->create();
        $this->customer = Customer::factory()->create(['Name' => 'Cửa hàng Ánh Dương']);
        [$this->a, $this->b] = Product::factory()->count(2)->create(['Quantity' => 5]);
        $this->service = app(StockService::class);
    }

    public function test_fn_export_shortage_count() : void
    {
        $receipt = $this->draft([[$this->a->Id, 3], [$this->b->Id, 8]]);
        $this->assertEquals(1, $this->shortage($receipt));

        // Bằng đúng tồn thì không thiếu
        $this->assertEquals(0, $this->shortage($this->draft([[$this->a->Id, 5]])));

        // Một sản phẩm hai dòng: từng dòng đủ nhưng tổng thiếu -> cả hai dòng bị đếm
        $this->assertEquals(2, $this->shortage($this->draft([[$this->a->Id, 3], [$this->b->Id, 1], [$this->a->Id, 3]])));
    }

    public function test_sp_export_save_creates_and_updates() : void
    {
        $receipt = $this->service->saveExport($this->data([[$this->a->Id, 10, 1000], [$this->b->Id, 2, 500]], 'Giao đợt một'), $this->staff);

        $this->assertSame('PX00001', $receipt->Code);
        $this->assertSame('draft', $receipt->Status);
        $this->assertSame('Giao đợt một', $receipt->Note);
        $this->assertEquals($this->customer->Id, $receipt->FK_Customer);
        $this->assertEquals($this->staff->id, $receipt->FK_CreatedBy);
        $this->assertEquals(11000, $receipt->TotalAmount);
        $this->assertNotNull($receipt->CreatedAt);
        $this->assertEquals([10000, 1000], $receipt->details()->orderBy('Id')->pluck('Amount')->all());
        $this->assertSame('PX00002', $this->draft([[$this->a->Id, 1]])->Code);

        // Sửa: thay toàn bộ chi tiết, giữ mã và người lập
        $updated = $this->service->saveExport($this->data([[$this->b->Id, 3, '700.50']]), $this->manager, $receipt);

        $this->assertSame($receipt->Id, $updated->Id);
        $this->assertSame('PX00001', $updated->Code);
        $this->assertNull($updated->Note);
        $this->assertEquals($this->staff->id, $updated->FK_CreatedBy);
        $this->assertEquals(2101.5, $updated->TotalAmount);
        $this->assertSame(1, $updated->details()->count());
        $this->assertSame(2, ExportReceiptDetail::count());
    }

    public function test_sp_export_save_rejects_missing_or_approved() : void
    {
        $receipt = $this->service->approveExport($this->draft([[$this->a->Id, 1]]), $this->manager);
        $this->assertBusinessError('Phiếu PX00001 không còn ở trạng thái nháp', fn () => $this->service->saveExport($this->data([[$this->b->Id, 1, 1]]), $this->staff, $receipt));
        $this->assertEquals($this->a->Id, $receipt->details()->sole()->FK_Product);

        $gone = $this->draft([[$this->a->Id, 1]]);
        ExportReceipt::whereKey($gone->Id)->delete();
        $this->assertBusinessError('Phiếu không tồn tại', fn () => $this->service->saveExport($this->data([[$this->b->Id, 1, 1]]), $this->staff, $gone));
    }

    public function test_sp_export_save_checks_creator_and_role() : void
    {
        $receipt = $this->service->saveExport($this->data([[$this->a->Id, 10, 1000]], 'Bản gốc'), $this->staff);
        $other = User::factory()->role(Role::STAFF)->create();
        $change = $this->data([[$this->b->Id, 1, 1]], 'Bị sửa');

        $this->assertBusinessError('Bạn chỉ được sửa phiếu nháp do mình tạo', fn () => $this->service->saveExport($change, $other, $receipt));
        $this->assertBusinessError('Bạn chỉ được sửa phiếu nháp do mình tạo', fn () => $this->service->saveExport($change, new User, $receipt));
        $this->assertSame('Bản gốc', $receipt->fresh()->Note);
        $this->assertEquals([$this->a->Id], $receipt->details()->pluck('FK_Product')->all());

        // Quản lý sửa được phiếu của người khác, người lập sửa được phiếu của mình
        $this->assertSame('Bị sửa', $this->service->saveExport($change, $this->manager, $receipt)->Note);
        $this->assertSame('Bị sửa', $this->service->saveExport($change, $this->staff, $receipt)->Note);

        // Tạo mới: tài khoản phải còn hoạt động và có vai trò
        $other->update(['IsActive' => false]);
        $noRole = User::factory()->create();
        foreach ([$other, $noRole, new User] as $user) {
            $this->assertBusinessError('Bạn không có quyền lập phiếu', fn () => $this->service->saveExport($change, $user));
        }
        $this->assertSame(1, ExportReceipt::count());
    }

    public function test_sp_export_save_checks_lines() : void
    {
        $receipt = $this->service->saveExport($this->data([[$this->a->Id, 10, 1000]]), $this->staff);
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
            $this->assertBusinessError($message, fn () => $this->service->saveExport($this->data($lines), $this->staff));
            $this->assertBusinessError($message, fn () => $this->service->saveExport($this->data($lines), $this->staff, $receipt));
        }

        $this->assertSame(1, ExportReceipt::count());
        $this->assertSame([10], $receipt->details()->pluck('Quantity')->map(fn ($q) => (int) $q)->all());
        $this->assertEquals(10000, $receipt->fresh()->TotalAmount);

        // Đơn giá 0 (hàng tặng) hợp lệ
        $this->assertEquals(0, $this->service->saveExport($this->data([[$this->a->Id, 1, 0]]), $this->staff)->TotalAmount);
    }

    public function test_web_validates_lines_before_procedure() : void
    {
        $post = fn (array $details) => $this->actingAs($this->staff)->post('/exports', [
            'FK_Customer' => $this->customer->Id, 'ReceiptDate' => now()->toDateString(), 'details' => $details,
        ])->assertSessionMissing('error');

        $post([])->assertSessionHasErrors(['details' => 'Phiếu phải có ít nhất 1 sản phẩm']);
        $post([['FK_Product' => $this->a->Id, 'Quantity' => 0, 'Price' => -1]])
            ->assertSessionHasErrors(['details.0.Quantity', 'details.0.Price']);
        $this->assertSame(0, ExportReceipt::count());
    }

    public function test_trigger_blocks_editing_approved() : void
    {
        $receipt = $this->service->approveExport($this->draft([[$this->a->Id, 1]]), $this->manager);

        $this->assertTriggerError('Phiếu PX00001 không còn ở trạng thái nháp', fn () => ExportReceipt::whereKey($receipt->Id)->update(['Note' => 'x']));
        $this->assertNull($receipt->fresh()->Note);

        // Một câu lệnh đụng nhiều dòng: một phiếu đã duyệt là chặn cả câu lệnh
        $draft = $this->draft([[$this->a->Id, 1]]);
        $this->assertTriggerError('Phiếu PX00001 không còn ở trạng thái nháp', fn () => ExportReceipt::query()->update(['Note' => 'x']));
        $this->assertNull($draft->fresh()->Note);
    }

    public function test_trigger_checks_new_status() : void
    {
        $receipt = $this->draft([[$this->a->Id, 1]]);
        $query = fn () => ExportReceipt::whereKey($receipt->Id);

        $this->assertTriggerError('Trạng thái phiếu không hợp lệ: done', fn () => $query()->update(['Status' => 'done']));
        $this->assertTriggerError('Trạng thái phiếu không hợp lệ: (50%)', fn () => $query()->update(['Status' => '(50%)']));
        $this->assertTriggerError('Phiếu đã duyệt phải có người duyệt', fn () => $query()->update(['Status' => 'approved']));
        $this->assertSame('draft', $receipt->fresh()->Status);
    }

    public function test_tx_export_approve_ok() : void
    {
        $this->a->update(['Quantity' => 10]);
        $receipt = $this->draft([[$this->a->Id, 4]]);

        $approved = $this->service->approveExport($receipt, $this->manager, Carbon::parse('2026-01-02 09:30:00'));

        $this->assertSame('approved', $approved->Status);
        $this->assertEquals($this->manager->id, $approved->FK_ApprovedBy);
        $this->assertSame('2026-01-02 09:30', $approved->ApprovedAt->format('Y-m-d H:i'));
        $this->assertSame(6, $this->a->fresh()->Quantity);

        $movement = StockMovement::sole();
        $this->assertSame('export', $movement->Type);
        $this->assertSame('ExportReceipt', $movement->RefType);
        $this->assertEquals($receipt->Id, $movement->RefId);
        $this->assertSame('PX00001', $movement->RefCode);
        $this->assertSame(-4, $movement->Quantity);
        $this->assertSame(6, $movement->BalanceAfter);
        $this->assertSame($receipt->ReceiptDate->toDateString(), $movement->MovementDate->toDateString());
        $this->assertNotNull($movement->CreatedAt);

        $this->assertBusinessError('Phiếu PX00001 không còn ở trạng thái nháp', fn () => $this->service->approveExport($receipt, $this->manager));
        $this->assertSame(6, $this->a->fresh()->Quantity);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_tx_export_approve_repeated_product_lines() : void
    {
        $this->a->update(['Quantity' => 20]);
        $receipt = $this->draft([[$this->a->Id, 10], [$this->b->Id, 5], [$this->a->Id, 7]]);

        $approved = $this->service->approveExport($receipt, $this->manager);

        $this->assertNotNull($approved->ApprovedAt);
        $this->assertSame(3, $this->a->fresh()->Quantity);
        $this->assertSame(0, $this->b->fresh()->Quantity);
        $this->assertSame([10, 0, 3], StockMovement::orderBy('Id')->pluck('BalanceAfter')->all());
    }

    public function test_tx_export_approve_shortage_rolls_back() : void
    {
        $receipt = $this->draft([[$this->a->Id, 3], [$this->b->Id, 8]]);

        $this->assertBusinessError(
            "Sản phẩm {$this->b->Code} - {$this->b->Name} không đủ tồn (còn 5, cần 8)",
            fn () => $this->service->approveExport($receipt, $this->manager)
        );
        $this->assertNothingChanged($receipt);
    }

    public function test_tx_export_approve_shortage_on_product_total() : void
    {
        $receipt = $this->draft([[$this->a->Id, 3], [$this->b->Id, 1], [$this->a->Id, 4]]);

        $this->assertBusinessError(
            "Sản phẩm {$this->a->Code} - {$this->a->Name} không đủ tồn (còn 5, cần 7)",
            fn () => $this->service->approveExport($receipt, $this->manager)
        );
        $this->assertNothingChanged($receipt);
    }

    public function test_tx_export_approve_rejects_staff_and_missing() : void
    {
        $receipt = $this->draft([[$this->a->Id, 1]]);

        $this->assertBusinessError('Bạn không có quyền duyệt phiếu', fn () => $this->service->approveExport($receipt, $this->staff));
        $this->assertNothingChanged($receipt);

        ExportReceipt::whereKey($receipt->Id)->delete();
        $this->assertBusinessError('Phiếu không tồn tại', fn () => $this->service->approveExport($receipt, $this->manager));
    }

    public function test_web_shortage_message() : void
    {
        $name = mb_substr(str_repeat('Bàn phím cơ không dây ', 10), 0, 199) . 'ẵ';
        $this->assertSame(200, mb_strlen($name));
        $this->a->update(['Name' => $name]);
        $receipt = $this->draft([[$this->a->Id, 8]]);

        $this->actingAs($this->manager)->from("/exports/{$receipt->Id}")->post("/exports/{$receipt->Id}/approve")
            ->assertRedirect("/exports/{$receipt->Id}")
            ->assertSessionHas('error', "Sản phẩm {$this->a->Code} - {$name} không đủ tồn (còn 5, cần 8)");
        $this->assertNothingChanged($receipt);
    }

    public function test_shortage_message_keeps_percent_signs() : void
    {
        $this->a->update(['Name' => 'Áo (cotton 100%)']);
        $receipt = $this->draft([[$this->a->Id, 8]]);

        $this->assertBusinessError(
            "Sản phẩm {$this->a->Code} - Áo (cotton 100%) không đủ tồn (còn 5, cần 8)",
            fn () => $this->service->approveExport($receipt, $this->manager)
        );
        $this->assertNothingChanged($receipt);
    }

    public function test_export_show_warns_shortage() : void
    {
        $short = $this->draft([[$this->a->Id, 3], [$this->b->Id, 8]]);
        $enough = $this->draft([[$this->a->Id, 3]]);

        $this->actingAs($this->staff)->get("/exports/{$short->Id}")->assertOk()->assertSee('1 dòng không đủ tồn, chưa thể duyệt');
        $this->get("/exports/{$enough->Id}")->assertOk()->assertDontSee('không đủ tồn');

        // Phiếu không còn nháp thì không cảnh báo
        $this->service->cancel($short, $this->manager);
        $this->get("/exports/{$short->Id}")->assertOk()->assertDontSee('không đủ tồn');
    }

    public function test_view_export_receipts() : void
    {
        $receipt = $this->service->saveExport($this->data([[$this->a->Id, 2, 1000], [$this->b->Id, 1, 500]]), $this->staff);

        $row = ExportReceiptListItem::findOrFail($receipt->Id);
        $this->assertSame('PX00001', $row->Code);
        $this->assertSame('Cửa hàng Ánh Dương', $row->CustomerName);
        $this->assertSame($this->staff->name, $row->CreatorName);
        $this->assertNull($row->ApproverName);
        $this->assertSame(2, $row->ItemCount);
        $this->assertSame(2500.0, $row->TotalAmount);
        $this->assertSame($receipt->ReceiptDate->toDateString(), $row->ReceiptDate->toDateString());

        $this->service->approveExport($receipt, $this->manager);
        $this->assertSame($this->manager->name, ExportReceiptListItem::findOrFail($receipt->Id)->ApproverName);

        $this->actingAs($this->staff)->get('/exports?search=PX00001&status=approved')
            ->assertOk()->assertSee('PX00001')->assertSee('Cửa hàng Ánh Dương')->assertSee($this->staff->name);
        $this->get('/exports?status=draft')->assertOk()->assertDontSee('PX00001');

        $this->expectException(LogicException::class);
        $row->delete();
    }

    /**
     * @param array<int, array> $lines [sản phẩm, số lượng, đơn giá]
     */
    private function data(array $lines, ?string $note = null) : array
    {
        return [
            'FK_Customer' => $this->customer->Id,
            'ReceiptDate' => now()->toDateString(),
            'Note' => $note,
            'details' => array_map(fn ($l) => ['FK_Product' => $l[0], 'Quantity' => $l[1], 'Price' => $l[2] ?? 1000], $lines),
        ];
    }

    private function draft(array $lines) : ExportReceipt
    {
        return $this->service->saveExport($this->data($lines), $this->staff);
    }

    private function shortage(ExportReceipt $receipt)
    {
        return Procedure::scalar('fn_export_shortage_count', [$receipt->Id]);
    }

    private function assertNothingChanged(ExportReceipt $receipt) : void
    {
        $this->assertSame(5, $this->a->fresh()->Quantity);
        $this->assertSame(5, $this->b->fresh()->Quantity);
        $this->assertSame(0, StockMovement::count());
        $this->assertSame('draft', $receipt->fresh()->Status);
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
