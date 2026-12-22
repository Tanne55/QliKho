<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Các báo cáo trả về view dạng bảng; thêm ?export=csv để tải file CSV (mở bằng Excel), in PDF bằng nút In của trình duyệt.
 */
class ReportController extends Controller
{
    /**
     * Báo cáo tồn kho hiện tại. ?category_id=&low=1
     */
    public function inventory(Request $request)
    {
        $request->validate(['category_id' => 'nullable|exists:Categories,Id']);

        $rows = DB::table('Products as p')
            ->join('Categories as c', 'c.Id', '=', 'p.FK_Category')
            ->when($request->input('category_id'), fn ($q, $id) => $q->where('p.FK_Category', $id))
            ->when($request->boolean('low'), fn ($q) => $q->whereColumn('p.MinStock', '>', 'p.Quantity'))
            ->orderBy('p.Code')
            ->selectRaw('p.Code as ProductCode, p.Name as ProductName, c.Name as CategoryName, p.Unit,
                p.Quantity, p.MinStock, p.ImportPrice, p.Quantity * p.ImportPrice as Value')
            ->get();

        $totals = ['Quantity' => (int) $rows->sum('Quantity'), 'Value' => (float) $rows->sum('Value')];

        if ($request->input('export') === 'csv') {
            return $this->csv('ton-kho.csv',
                ['Mã SP', 'Tên sản phẩm', 'Danh mục', 'ĐVT', 'Tồn', 'Tồn tối thiểu', 'Giá nhập', 'Giá trị'],
                $rows->map(fn ($r) => [$r->ProductCode, $r->ProductName, $r->CategoryName, $r->Unit, $r->Quantity, $r->MinStock, $r->ImportPrice, $r->Value]),
                ['', 'Tổng cộng', '', '', $totals['Quantity'], '', '', $totals['Value']]);
        }

        return view('reports.inventory', [
            'rows' => $rows,
            'totals' => $totals,
            'categories' => Category::orderBy('Name')->get(),
        ]);
    }

    /**
     * Báo cáo Nhập - Xuất - Tồn theo khoảng ngày, tính từ thẻ kho.
     */
    public function importExport(Request $request)
    {
        [$from, $to] = $this->dateRange($request);

        $rows = DB::table('StockMovements as m')
            ->join('Products as p', 'p.Id', '=', 'm.FK_Product')
            ->join('Categories as c', 'c.Id', '=', 'p.FK_Category')
            ->where('m.MovementDate', '<=', $to)
            ->when($request->input('category_id'), fn ($q, $id) => $q->where('p.FK_Category', $id))
            ->groupBy('p.Id', 'p.Code', 'p.Name', 'p.Unit', 'p.ImportPrice', 'c.Name')
            ->orderBy('p.Code')
            ->selectRaw('p.Code as ProductCode, p.Name as ProductName, p.Unit, c.Name as CategoryName,
                SUM(CASE WHEN m.MovementDate < ? THEN m.Quantity ELSE 0 END) as Opening,
                SUM(CASE WHEN m.MovementDate >= ? AND m.Quantity > 0 THEN m.Quantity ELSE 0 END) as QtyIn,
                SUM(CASE WHEN m.MovementDate >= ? AND m.Quantity < 0 THEN -m.Quantity ELSE 0 END) as QtyOut,
                SUM(m.Quantity) as Closing,
                SUM(m.Quantity) * p.ImportPrice as ClosingValue', [$from, $from, $from])
            ->get();

        $totals = [];
        foreach (['Opening', 'QtyIn', 'QtyOut', 'Closing', 'ClosingValue'] as $col) {
            $totals[$col] = $rows->sum($col);
        }

        if ($request->input('export') === 'csv') {
            return $this->csv("nhap-xuat-ton_{$from}_{$to}.csv",
                ['Mã SP', 'Tên sản phẩm', 'Danh mục', 'ĐVT', 'Tồn đầu', 'Nhập', 'Xuất', 'Tồn cuối', 'Giá trị tồn cuối'],
                $rows->map(fn ($r) => [$r->ProductCode, $r->ProductName, $r->CategoryName, $r->Unit, $r->Opening, $r->QtyIn, $r->QtyOut, $r->Closing, $r->ClosingValue]),
                ['', 'Tổng cộng', '', '', $totals['Opening'], $totals['QtyIn'], $totals['QtyOut'], $totals['Closing'], $totals['ClosingValue']]);
        }

        return view('reports.import-export', [
            'rows' => $rows,
            'totals' => $totals,
            'from' => $from,
            'to' => $to,
            'categories' => Category::orderBy('Name')->get(),
        ]);
    }

    /**
     * Thẻ kho của 1 sản phẩm: tồn đầu kỳ, từng lần nhập/xuất và số dư sau mỗi lần.
     */
    public function stockCard(Request $request)
    {
        $request->validate(['product_id' => 'nullable|exists:Products,Id']);
        [$from, $to] = $this->dateRange($request);
        $product = Product::with('category')->find($request->input('product_id'));
        $opening = 0;
        $rows = collect();

        if ($product) {
            $base = StockMovement::where('FK_Product', $product->Id);
            $opening = (int) (clone $base)->where('MovementDate', '<', $from)->sum('Quantity');
            $balance = $opening;

            $rows = (clone $base)->whereBetween('MovementDate', [$from, $to])
                ->orderBy('MovementDate')
                ->orderBy('Id')
                ->get()
                ->map(function ($m) use (&$balance) {
                    $balance += $m->Quantity;
                    return (object) [
                        'MovementDate' => $m->MovementDate->format('Y-m-d'),
                        'RefCode' => $m->RefCode,
                        'Type' => $m->Type === StockMovement::IMPORT ? 'Nhập' : 'Xuất',
                        'QtyIn' => max($m->Quantity, 0),
                        'QtyOut' => max(-$m->Quantity, 0),
                        'Balance' => $balance,
                    ];
                });
        }

        $totals = ['QtyIn' => $rows->sum('QtyIn'), 'QtyOut' => $rows->sum('QtyOut'), 'Closing' => $opening + $rows->sum('QtyIn') - $rows->sum('QtyOut')];

        if ($product && $request->input('export') === 'csv') {
            return $this->csv("the-kho_{$product->Code}_{$from}_{$to}.csv",
                ['Ngày', 'Số phiếu', 'Loại', 'Nhập', 'Xuất', 'Tồn'],
                collect([['', '', 'Tồn đầu kỳ', '', '', $opening]])
                    ->concat($rows->map(fn ($r) => [$r->MovementDate, $r->RefCode, $r->Type, $r->QtyIn, $r->QtyOut, $r->Balance])),
                ['', '', 'Cộng phát sinh', $totals['QtyIn'], $totals['QtyOut'], $totals['Closing']]);
        }

        return view('reports.stock-card', [
            'product' => $product,
            'opening' => $opening,
            'rows' => $rows,
            'totals' => $totals,
            'from' => $from,
            'to' => $to,
            'products' => Product::orderBy('Code')->get(),
        ]);
    }

    /**
     * Top sản phẩm nhập / xuất nhiều nhất trong khoảng ngày. ?type=export|import&limit=10
     */
    public function topProducts(Request $request)
    {
        $request->validate([
            'type' => 'nullable|in:import,export',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);
        [$from, $to] = $this->dateRange($request);
        $type = $request->input('type', 'export');
        $limit = (int) $request->input('limit', 10);
        [$detailTable, $receiptTable, $fk] = $type === 'import'
            ? ['ImportReceiptDetails', 'ImportReceipts', 'FK_ImportReceipt']
            : ['ExportReceiptDetails', 'ExportReceipts', 'FK_ExportReceipt'];

        $rows = DB::table("$detailTable as d")
            ->join("$receiptTable as r", 'r.Id', '=', "d.$fk")
            ->join('Products as p', 'p.Id', '=', 'd.FK_Product')
            ->join('Categories as c', 'c.Id', '=', 'p.FK_Category')
            ->where('r.Status', StockService::APPROVED)
            ->whereBetween('r.ReceiptDate', [$from, $to])
            ->groupBy('p.Id', 'p.Code', 'p.Name', 'p.Unit', 'c.Name')
            ->selectRaw('p.Code as ProductCode, p.Name as ProductName, p.Unit, c.Name as CategoryName,
                SUM(d.Quantity) as Quantity, SUM(d.Amount) as Amount, COUNT(DISTINCT r.Id) as ReceiptCount')
            ->orderByDesc('Quantity')
            ->limit($limit)
            ->get();

        $totals = ['Quantity' => $rows->sum('Quantity'), 'Amount' => $rows->sum('Amount')];

        if ($request->input('export') === 'csv') {
            return $this->csv("top-{$type}_{$from}_{$to}.csv",
                ['#', 'Mã SP', 'Tên sản phẩm', 'Danh mục', 'ĐVT', 'Số phiếu', 'Số lượng', 'Thành tiền'],
                $rows->values()->map(fn ($r, $i) => [$i + 1, $r->ProductCode, $r->ProductName, $r->CategoryName, $r->Unit, $r->ReceiptCount, $r->Quantity, $r->Amount]),
                ['', '', 'Tổng cộng', '', '', '', $totals['Quantity'], $totals['Amount']]);
        }

        return view('reports.top-products', compact('rows', 'totals', 'from', 'to', 'type', 'limit'));
    }

    /**
     * ?from=&to= mặc định là từ đầu tháng đến hôm nay.
     */
    private function dateRange(Request $request) : array
    {
        $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'category_id' => 'nullable|exists:Categories,Id',
        ]);

        return [
            $request->input('from') ?: now()->startOfMonth()->toDateString(),
            $request->input('to') ?: now()->toDateString(),
        ];
    }

    /**
     * Tải CSV có BOM UTF-8 để Excel hiển thị đúng tiếng Việt.
     */
    private function csv(string $filename, array $header, $rows, array $footer)
    {
        return response()->streamDownload(function () use ($header, $rows, $footer) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fputcsv($out, $footer);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
