<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ExportReceipt;
use App\Models\ImportReceipt;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $totals = [
            'Products' => Product::count(),
            'Suppliers' => Supplier::count(),
            'Customers' => Customer::count(),
            'TotalQuantity' => (int) Product::sum('Quantity'),
            'InventoryValue' => (float) Product::sum(DB::raw('Quantity * ImportPrice')),
        ];

        $pending = [
            'Imports' => ImportReceipt::where('Status', StockService::DRAFT)->count(),
            'Exports' => ExportReceipt::where('Status', StockService::DRAFT)->count(),
        ];

        $lowStock = Product::whereColumn('MinStock', '>', 'Quantity')->orderBy('Quantity')->limit(10)->get();

        $stockByCategory = DB::table('Categories')
            ->join('Products', 'Products.FK_Category', '=', 'Categories.Id')
            ->groupBy('Categories.Id', 'Categories.Name')
            ->selectRaw('Categories.Name, SUM(Products.Quantity) as Quantity, SUM(Products.Quantity * Products.ImportPrice) as Value')
            ->orderByDesc('Value')
            ->get();

        $topExport = DB::table('ExportReceiptDetails as d')
            ->join('ExportReceipts as r', 'r.Id', '=', 'd.FK_ExportReceipt')
            ->join('Products as p', 'p.Id', '=', 'd.FK_Product')
            ->where('r.Status', StockService::APPROVED)
            ->where('r.ReceiptDate', '>=', now()->subDays(30)->toDateString())
            ->groupBy('p.Id', 'p.Code', 'p.Name')
            ->selectRaw('p.Code, p.Name, SUM(d.Quantity) as Quantity, SUM(d.Amount) as Amount')
            ->orderByDesc('Quantity')
            ->limit(5)
            ->get();

        return view('dashboard', [
            'totals' => $totals,
            'pending' => $pending,
            'monthly' => $this->monthly(),
            'stockByCategory' => $stockByCategory,
            'topExport' => $topExport,
            'lowStock' => $lowStock,
            'recentImports' => ImportReceipt::with('supplier')->orderByDesc('Id')->limit(5)->get(),
            'recentExports' => ExportReceipt::with('customer')->orderByDesc('Id')->limit(5)->get(),
        ]);
    }

    /**
     * Giá trị và số lượng nhập/xuất (phiếu đã duyệt) theo 6 tháng gần nhất.
     */
    private function monthly() : array
    {
        $from = now()->startOfMonth()->subMonths(5)->toDateString();

        // SQL Server: CONVERT(char(7), date, 126) = 'yyyy-mm'; GROUP BY không dùng được alias nên lặp lại biểu thức
        $month = fn (string $column) => "CONVERT(char(7), $column, 126)";

        $importValue = ImportReceipt::where('Status', StockService::APPROVED)->where('ReceiptDate', '>=', $from)
            ->selectRaw("{$month('ReceiptDate')} as Month, SUM(TotalAmount) as Total")
            ->groupByRaw($month('ReceiptDate'))->pluck('Total', 'Month');
        $exportValue = ExportReceipt::where('Status', StockService::APPROVED)->where('ReceiptDate', '>=', $from)
            ->selectRaw("{$month('ReceiptDate')} as Month, SUM(TotalAmount) as Total")
            ->groupByRaw($month('ReceiptDate'))->pluck('Total', 'Month');
        $quantity = StockMovement::where('MovementDate', '>=', $from)
            ->selectRaw("{$month('MovementDate')} as Month, Type, SUM(ABS(Quantity)) as Total")
            ->groupByRaw("{$month('MovementDate')}, Type")->get();

        $result = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->startOfMonth()->subMonths($i);
            $key = $month->format('Y-m');
            $result[] = [
                'Month' => $month->format('m/Y'),
                'ImportValue' => (float) ($importValue[$key] ?? 0),
                'ExportValue' => (float) ($exportValue[$key] ?? 0),
                'ImportQuantity' => (int) $quantity->where('Month', $key)->where('Type', StockMovement::IMPORT)->sum('Total'),
                'ExportQuantity' => (int) $quantity->where('Month', $key)->where('Type', StockMovement::EXPORT)->sum('Total'),
            ];
        }

        return $result;
    }
}
