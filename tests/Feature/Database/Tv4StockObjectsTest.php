<?php

namespace Tests\Feature\Database;

use App\Database\Procedure;
use App\Exceptions\BusinessException;
use App\Models\Category;
use App\Models\Customer;
use App\Models\ExportReceipt;
use App\Models\ImportReceipt;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StockService;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\TruncatesDatabase;

/**
 * TV4 - Tồn kho & Báo cáo.
 */
class Tv4StockObjectsTest extends TestCase
{
    use TruncatesDatabase;

    private User $manager;
    private User $staff;
    private Product $product;
    private StockService $service;

    protected function setUp() : void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->manager = User::factory()->role(Role::MANAGER)->create();
        $this->staff = User::factory()->role(Role::STAFF)->create();
        $this->product = Product::factory()->create(['Quantity' => 0, 'ImportPrice' => 2000, 'MinStock' => 5]);
        $this->service = app(StockService::class);
    }

    public function test_fn_opening_stock() : void
    {
        $this->seedMovements();

        $this->assertEquals(0, $this->opening('2026-12-01'));
        $this->assertEquals(10, $this->opening('2026-12-05'));
        $this->assertEquals(7, $this->opening('2026-12-06'));
    }

    public function test_report_matches() : void
    {
        $this->seedMovements();
        $idle = Product::factory()->create();

        $rows = Procedure::select('sp_report_import_export', ['2026-12-03', '2026-12-31', null]);
        $this->assertCount(1, $rows);
        $this->assertSame(
            ['ProductCode', 'ProductName', 'Unit', 'CategoryName', 'Opening', 'QtyIn', 'QtyOut', 'Closing', 'ClosingValue'],
            array_keys((array) $rows[0])
        );
        $this->assertSame($this->product->Code, $rows[0]->ProductCode);
        $this->assertReportRow([10, 0, 3, 7, 14000], $rows[0]);

        // Đúng ngày biên: from và to đều nằm trong kỳ
        $this->assertReportRow([0, 10, 3, 7, 14000], Procedure::select('sp_report_import_export', ['2026-12-01', '2026-12-05', null])[0]);
        // from sau to (chỉ truyền to trên web): tồn đầu = tồn cuối tại to
        $this->assertReportRow([10, 0, 0, 10, 20000], Procedure::select('sp_report_import_export', ['2026-12-20', '2026-12-04', null])[0]);
        // Ngày lớn nhất của kiểu DATE
        $this->assertReportRow([10, 0, 3, 7, 14000], Procedure::select('sp_report_import_export', ['2026-12-03', '9999-12-31', null])[0]);
        // Chưa phát sinh đến to thì không có dòng
        $this->assertSame([], Procedure::select('sp_report_import_export', ['2026-11-01', '2026-11-30', null]));

        // Lọc danh mục
        $this->assertCount(1, Procedure::select('sp_report_import_export', ['2026-12-03', '2026-12-31', $this->product->FK_Category]));
        $this->assertSame([], Procedure::select('sp_report_import_export', ['2026-12-03', '2026-12-31', $idle->FK_Category]));

        $url = '/reports/import-export?from=2026-12-03&to=2026-12-31';
        $response = $this->actingAs($this->manager)->get($url)->assertOk()->assertSee($this->product->Code);
        $this->assertReportRow([10, 0, 3, 7, 14000], $response->viewData('rows')[0]);
        $this->assertEquals(7, $response->viewData('totals')['Closing']);

        $this->get("{$url}&category_id={$idle->FK_Category}")->assertOk()->assertDontSee($this->product->Code);

        $csv = $this->get("{$url}&export=csv")->assertOk()->streamedContent();
        $this->assertStringContainsString(",10,0,3,7,14000", $csv);
    }

    public function test_report_and_stock_card_with_adjustments() : void
    {
        $this->receive(10, now()->subDays(10)->toDateString());
        $this->ship(3, now()->subDays(5)->toDateString());
        $this->adjust(5);
        $this->adjust(9);
        [$from, $to] = [now()->subDays(7)->toDateString(), now()->toDateString()];

        // Kiểm kê âm tính vào xuất, dương tính vào nhập
        $this->assertReportRow([10, 4, 5, 9, 18000], Procedure::select('sp_report_import_export', [$from, $to, null])[0]);

        $response = $this->actingAs($this->manager)
            ->get("/reports/stock-card?product_id={$this->product->Id}&from={$from}&to={$to}")->assertOk()->assertSee('Kiểm kê');
        $rows = $response->viewData('rows');

        $this->assertEquals(10, $response->viewData('opening'));
        $this->assertSame(['Xuất', 'Kiểm kê', 'Kiểm kê'], $rows->pluck('Type')->all());
        $this->assertSame([7, 5, 9], $rows->pluck('Balance')->all());
        $this->assertEquals(9, $response->viewData('totals')['Closing']);
        $this->assertSame(9, $this->product->fresh()->Quantity);
    }

    public function test_date_range_with_only_to() : void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');
        $this->receive(10, '2026-10-05');
        $this->receive(5, '2026-11-10');
        $this->ship(3, '2026-11-20');
        $this->actingAs($this->manager);

        // from mặc định là đầu tháng của to, không phải đầu tháng này
        $response = $this->get("/reports/stock-card?product_id={$this->product->Id}&to=2026-11-15")->assertOk()->assertSessionHasNoErrors();
        $this->assertSame(['2026-11-01', '2026-11-15'], [$response->viewData('from'), $response->viewData('to')]);
        $this->assertSame(10, $response->viewData('opening'));
        $this->assertEquals(15, $response->viewData('totals')['Closing']);

        $response = $this->get('/reports/import-export?to=2026-11-15')->assertOk();
        $this->assertReportRow([10, 5, 0, 15, 30000], $response->viewData('rows')[0]);

        $response = $this->get('/reports/import-export')->assertOk();
        $this->assertSame(['2026-12-01', '2026-12-22'], [$response->viewData('from'), $response->viewData('to')]);
    }

    public function test_view_monthly() : void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');
        $this->seedMovements();
        $this->receive(4, '2026-10-31');
        // Phiếu nháp không tính
        $this->service->saveImport($this->importData(100, '2026-12-02'), $this->staff);
        // Kiểm kê không tính vào số lượng nhập/xuất. Procedure ghi ngày thật của SQL Server, đưa về tháng đang xét
        $this->adjust(1);
        StockMovement::where('Type', StockMovement::ADJUST)->update(['MovementDate' => '2026-12-10']);

        $row = DB::table('vw_monthly_import_export')->where('Month', '2026-12')->sole();
        $this->assertEquals(10, $row->ImportQuantity);
        $this->assertEquals(3, $row->ExportQuantity);
        $this->assertEquals(20000, $row->ImportValue);
        $this->assertEquals(ExportReceipt::where('Status', 'approved')->sum('TotalAmount'), $row->ExportValue);
        $this->assertSame(0, DB::table('vw_monthly_import_export')->where('Month', '2026-11')->count());
        $this->assertEquals(14, DB::table('vw_monthly_import_export')->sum('ImportQuantity'));
        $this->assertEquals(3, DB::table('vw_monthly_import_export')->sum('ExportQuantity'));

        $monthly = $this->actingAs($this->manager)->get('/')->assertOk()->viewData('monthly');
        $this->assertSame(['07/2026', '08/2026', '09/2026', '10/2026', '11/2026', '12/2026'], array_column($monthly, 'Month'));
        $this->assertSame([0, 0, 0, 4, 0, 10], array_column($monthly, 'ImportQuantity'));
        $this->assertSame([0, 0, 0, 0, 0, 3], array_column($monthly, 'ExportQuantity'));
        $this->assertSame([0.0, 0.0, 0.0, 8000.0, 0.0, 20000.0], array_column($monthly, 'ImportValue'));
        $this->assertSame([0.0, 0.0, 0.0, 0.0, 0.0, (float) $row->ExportValue], array_column($monthly, 'ExportValue'));
    }

    public function test_trigger_blocks_negative_stock_multi_row() : void
    {
        $this->product->update(['Quantity' => 10]);
        $b = Product::factory()->create(['Quantity' => 10]);
        $c = Product::factory()->create(['Quantity' => 2]);

        try {
            DB::update('UPDATE Products SET Quantity = Quantity - 5');
            $this->fail('Trigger không chặn tồn âm');
        } catch (QueryException $e) {
            $this->assertSame('Tồn kho không được âm', Procedure::businessMessage($e->getPrevious()));
        }

        $this->assertSame([10, 10, 2], [$this->product->fresh()->Quantity, $b->fresh()->Quantity, $c->fresh()->Quantity]);

        // Về đúng 0 thì được
        DB::update('UPDATE Products SET Quantity = Quantity - 2');
        $this->assertSame([8, 8, 0], [$this->product->fresh()->Quantity, $b->fresh()->Quantity, $c->fresh()->Quantity]);
    }

    public function test_tx_stock_adjust() : void
    {
        $this->seedMovements();
        $url = "/stocks/{$this->product->Id}/adjust";

        $this->actingAs($this->manager)->post($url, ['Quantity' => 5, 'Reason' => 'Hàng vỡ'])
            ->assertRedirect("/stocks/{$this->product->Id}")
            ->assertSessionHas('success', "Đã kiểm kê {$this->product->Code}: 7 → 5");

        $this->assertSame(5, $this->product->fresh()->Quantity);
        $adjustment = StockAdjustment::sole();
        $this->assertSame('KK00001', $adjustment->Code);
        $this->assertSame([7, 5], [$adjustment->OldQuantity, $adjustment->NewQuantity]);
        $this->assertSame('Hàng vỡ', $adjustment->Reason);
        $this->assertEquals($this->manager->id, $adjustment->FK_CreatedBy);
        $this->assertNotNull($adjustment->CreatedAt);

        $movement = StockMovement::where('Type', StockMovement::ADJUST)->sole();
        $this->assertSame('StockAdjustment', $movement->RefType);
        $this->assertEquals($adjustment->Id, $movement->RefId);
        $this->assertSame('KK00001', $movement->RefCode);
        $this->assertSame(-2, $movement->Quantity);
        $this->assertSame(5, $movement->BalanceAfter);
        $this->assertSame(now()->toDateString(), $movement->MovementDate->toDateString());

        $this->assertBusinessError('Số lượng thực tế trùng với tồn hiện tại', fn () => $this->adjust(5));

        $this->from("/stocks/{$this->product->Id}")->post($url, ['Quantity' => -1, 'Reason' => 'Sai'])
            ->assertRedirect("/stocks/{$this->product->Id}")
            ->assertSessionHas('error', 'Tồn kho không được âm');
        $this->assertSame(1, StockAdjustment::count());
        $this->assertSame(3, StockMovement::count());
        $this->assertSame(5, $this->product->fresh()->Quantity);

        $this->post($url, ['Quantity' => '', 'Reason' => str_repeat('a', 256)])->assertSessionHasErrors(['Quantity', 'Reason']);
        // Ngoài phạm vi INT của SQL Server
        foreach (['2147483648', '-2147483649'] as $quantity) {
            $this->post($url, ['Quantity' => $quantity, 'Reason' => 'Gõ nhầm'])->assertSessionHasErrors('Quantity');
        }
        $this->post($url, ['Quantity' => '-2147483648', 'Reason' => 'Sai'])->assertSessionHas('error', 'Tồn kho không được âm');

        $this->actingAs($this->staff)->post($url, ['Quantity' => 9, 'Reason' => 'x'])->assertForbidden();
        $this->assertBusinessError('Bạn không có quyền kiểm kê', fn () => $this->adjust(9, $this->staff));
        $this->assertBusinessError('Sản phẩm không tồn tại', fn () => Procedure::call(
            'tx_stock_adjust', [999999, 1, 'x', $this->manager->id], ['adjustment_id' => 'BIGINT']
        ));
        $this->assertSame(1, StockAdjustment::count());

        $id = $this->adjust(9);
        $this->assertSame('KK00002', StockAdjustment::findOrFail($id)->Code);
    }

    public function test_stock_pages_show_adjust_label() : void
    {
        $this->seedMovements();
        $this->adjust(5);
        $action = route('stocks.adjust', $this->product->Id);

        $this->actingAs($this->manager)->get("/stocks/{$this->product->Id}")->assertOk()
            ->assertSee('bg-info', false)->assertSee('Kiểm kê')->assertSee('KK00001')->assertSee($action, false);
        $this->get("/products/{$this->product->Id}")->assertOk()->assertSee('KK00001');

        // Nhân viên xem được thẻ kho nhưng không có form kiểm kê
        $this->actingAs($this->staff)->get("/stocks/{$this->product->Id}")->assertOk()
            ->assertSee('KK00001')->assertDontSee($action, false);
    }

    public function test_low_stock_means_the_same_everywhere() : void
    {
        $this->product->update(['Quantity' => 0, 'MinStock' => 0]);
        $low = Product::factory()->create(['Quantity' => 3, 'MinStock' => 5]);
        $ok = Product::factory()->create(['Quantity' => 5, 'MinStock' => 5]);

        $this->assertTrue($this->product->fresh()->isLowStock());
        $this->assertTrue($low->isLowStock());
        $this->assertFalse($ok->isLowStock());

        $lowStock = $this->actingAs($this->staff)->get('/')->assertOk()->assertSee('Sản phẩm hết hoặc sắp hết hàng')->viewData('lowStock');
        $this->assertSame([$this->product->Code, $low->Code], $lowStock->pluck('Code')->all());

        $this->get("/products/{$this->product->Id}")->assertOk()->assertSee('Sắp hết hàng');
        $this->get("/products/{$ok->Id}")->assertOk()->assertDontSee('Sắp hết hàng');
    }

    /** Nhập 10 ngày 2026-12-01, xuất 3 ngày 2026-12-05. */
    private function seedMovements() : void
    {
        $this->receive(10, '2026-12-01');
        $this->ship(3, '2026-12-05');
    }

    private function importData(int $quantity, string $date) : array
    {
        return [
            'FK_Supplier' => Supplier::factory()->create()->Id,
            'ReceiptDate' => $date,
            'details' => [['FK_Product' => $this->product->Id, 'Quantity' => $quantity, 'Price' => 2000]],
        ];
    }

    private function receive(int $quantity, string $date) : ImportReceipt
    {
        $receipt = $this->service->saveImport($this->importData($quantity, $date), $this->staff);

        return $this->service->approveImport($receipt, $this->manager);
    }

    private function ship(int $quantity, string $date) : ExportReceipt
    {
        $receipt = $this->service->saveExport([
            'FK_Customer' => Customer::factory()->create()->Id,
            'ReceiptDate' => $date,
            'details' => [['FK_Product' => $this->product->Id, 'Quantity' => $quantity, 'Price' => 3000]],
        ], $this->staff);

        return $this->service->approveExport($receipt, $this->manager);
    }

    private function adjust(int $quantity, ?User $user = null) : int
    {
        $out = Procedure::call(
            'tx_stock_adjust',
            [$this->product->Id, $quantity, 'Kiểm đếm', ($user ?? $this->manager)->id],
            ['adjustment_id' => 'BIGINT']
        );

        return (int) $out['adjustment_id'];
    }

    private function opening(string $date)
    {
        return Procedure::scalar('fn_opening_stock', [$this->product->Id, $date]);
    }

    /** @param array $expected [Opening, QtyIn, QtyOut, Closing, ClosingValue] */
    private function assertReportRow(array $expected, object $row) : void
    {
        $this->assertEquals($expected, [$row->Opening, $row->QtyIn, $row->QtyOut, $row->Closing, $row->ClosingValue]);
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
