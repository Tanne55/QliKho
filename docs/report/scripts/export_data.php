<?php
// Xuất số liệu thật từ CSDL qlkho2 ra JSON cho charts.py và build_report.py.
// Usage: php export_data.php <project_dir> <out.json>

use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;

[$_, $project, $out] = $argv;
require $project . '/vendor/autoload.php';
$app = require $project . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$approved = StockService::APPROVED;

$monthly = [];
$first = DB::table('ImportReceipts')->min('ReceiptDate');
for ($m = now()->parse($first)->startOfMonth(); $m->lte(now()); $m->addMonth()) {
    $from = $m->toDateString();
    $to = $m->copy()->endOfMonth()->toDateString();
    $monthly[] = [
        'Month' => $m->format('m/Y'),
        'ImportValue' => (float) DB::table('ImportReceipts')->where('Status', $approved)->whereBetween('ReceiptDate', [$from, $to])->sum('TotalAmount'),
        'ExportValue' => (float) DB::table('ExportReceipts')->where('Status', $approved)->whereBetween('ReceiptDate', [$from, $to])->sum('TotalAmount'),
        'ImportQuantity' => (int) DB::table('StockMovements')->where('Type', StockMovement::IMPORT)->whereBetween('MovementDate', [$from, $to])->sum('Quantity'),
        'ExportQuantity' => (int) -DB::table('StockMovements')->where('Type', StockMovement::EXPORT)->whereBetween('MovementDate', [$from, $to])->sum('Quantity'),
    ];
}

$status = [];
foreach (['Phiếu nhập' => 'ImportReceipts', 'Phiếu xuất' => 'ExportReceipts'] as $label => $table) {
    $status[$label] = DB::table($table)->groupBy('Status')->pluck(DB::raw('COUNT(*)'), 'Status');
}

$counts = [];
foreach (['Roles', 'users', 'Categories', 'Products', 'Suppliers', 'Customers', 'ImportReceipts', 'ImportReceiptDetails',
          'ExportReceipts', 'ExportReceiptDetails', 'StockMovements'] as $table) {
    $counts[$table] = DB::table($table)->count();
}

$mismatch = DB::select('SELECT COUNT(*) c FROM Products p LEFT JOIN (SELECT FK_Product, SUM(Quantity) q FROM StockMovements GROUP BY FK_Product) m
    ON m.FK_Product = p.Id WHERE COALESCE(m.q, 0) <> p.Quantity')[0]->c;

$data = [
    'dash' => [
        'Totals' => [
            'Products' => $counts['Products'],
            'Suppliers' => $counts['Suppliers'],
            'Customers' => $counts['Customers'],
            'TotalQuantity' => (int) DB::table('Products')->sum('Quantity'),
            'InventoryValue' => (float) DB::table('Products')->sum(DB::raw('Quantity * ImportPrice')),
            'LowStock' => DB::table('Products')->whereColumn('MinStock', '>', 'Quantity')->count(),
        ],
        'Pending' => [
            'Imports' => DB::table('ImportReceipts')->where('Status', StockService::DRAFT)->count(),
            'Exports' => DB::table('ExportReceipts')->where('Status', StockService::DRAFT)->count(),
        ],
        'Monthly' => $monthly,
        'StockByCategory' => DB::table('Categories as c')->join('Products as p', 'p.FK_Category', '=', 'c.Id')
            ->groupBy('c.Id', 'c.Name')->selectRaw('c.Name, SUM(p.Quantity) as Quantity, SUM(p.Quantity * p.ImportPrice) as Value')->get(),
        'TopExport' => DB::table('ExportReceiptDetails as d')->join('ExportReceipts as r', 'r.Id', '=', 'd.FK_ExportReceipt')
            ->join('Products as p', 'p.Id', '=', 'd.FK_Product')->where('r.Status', $approved)
            ->where('r.ReceiptDate', '>=', now()->subDays(30)->toDateString())
            ->groupBy('p.Id', 'p.Code', 'p.Name')->selectRaw('p.Code, p.Name, SUM(d.Quantity) as Quantity, SUM(d.Amount) as Amount')
            ->orderByDesc('Quantity')->limit(5)->get(),
    ],
    'status' => $status,
    'counts' => $counts,
    'stockMismatch' => (int) $mismatch,
    // chỉ đếm route của ứng dụng, bỏ route của package (_ignition/*, sanctum/csrf-cookie)
    'routes' => collect(app('router')->getRoutes()->getRoutes())
        ->reject(fn ($r) => str_starts_with($r->uri(), '_ignition') || str_starts_with($r->uri(), 'sanctum'))->count(),
];

file_put_contents($out, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "saved $out\n";
