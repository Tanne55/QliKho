<?php

namespace App\Http\Controllers;

use App\Database\Procedure;
use App\Models\ExportReceipt;
use App\Models\Product;
use App\Models\Role;
use App\Models\Customer;
use App\Models\Views\ExportReceiptListItem;
use App\Services\StockService;
use Illuminate\Http\Request;

class ExportReceiptController extends Controller
{
    // Số dòng sản phẩm cố định trên form tạo/sửa phiếu
    const DETAIL_ROWS = 5;

    public function __construct(private StockService $stockService)
    {
    }

    /**
     * Danh sách phiếu xuất. ?search=&status=&from=&to=
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = ExportReceiptListItem::query()
            ->orderByDesc('ReceiptDate')
            ->orderByDesc('Id');

        if ($search = $request->input('search')) {
            $query->where('Code', 'like', "%$search%");
        }
        if ($status = $request->input('status')) {
            $query->where('Status', $status);
        }
        if ($from = $request->input('from')) {
            $query->whereDate('ReceiptDate', '>=', $from);
        }
        if ($to = $request->input('to')) {
            $query->whereDate('ReceiptDate', '<=', $to);
        }

        return view('exports.index', ['receipts' => $query->paginate(10)->withQueryString()]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('exports.create', $this->formData() + ['rows' => self::DETAIL_ROWS]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $receipt = $this->stockService->saveExport($this->validated($request), $request->user());
        return redirect()->route('exports.show', $receipt->Id)->with('success', "Tạo phiếu xuất {$receipt->Code} thành công");
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\ExportReceipt  $export
     * @return \Illuminate\Http\Response
     */
    public function show(ExportReceipt $export)
    {
        $export->load(['customer', 'creator', 'approver', 'details.product']);
        return view('exports.show', [
            'receipt' => $export,
            'canEdit' => $this->canEdit(request(), $export),
            'shortage' => Procedure::scalar('fn_export_shortage_count', [$export->Id]),
        ]);
    }

    /**
     * Show the form for editing the specified resource. Chỉ sửa được phiếu nháp.
     *
     * @param  \App\Models\ExportReceipt  $export
     * @return \Illuminate\Http\Response
     */
    public function edit(Request $request, ExportReceipt $export)
    {
        if (!$this->canEdit($request, $export)) {
            return redirect()->route('exports.show', $export->Id)->with('error', 'Bạn chỉ được sửa phiếu nháp do mình tạo');
        }

        $export->load('details');
        return view('exports.edit', $this->formData() + [
            'receipt' => $export,
            'rows' => max(self::DETAIL_ROWS, $export->details->count() + 1),
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\ExportReceipt  $export
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, ExportReceipt $export)
    {
        if (!$this->canEdit($request, $export)) {
            return redirect()->route('exports.show', $export->Id)->with('error', 'Bạn chỉ được sửa phiếu nháp do mình tạo');
        }

        $this->stockService->saveExport($this->validated($request), $request->user(), $export);
        return redirect()->route('exports.show', $export->Id)->with('success', 'Cập nhật phiếu xuất thành công');
    }

    /**
     * Remove the specified resource from storage. Chỉ xóa được phiếu nháp.
     *
     * @param  \App\Models\ExportReceipt  $export
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request, ExportReceipt $export)
    {
        if (!$this->canEdit($request, $export)) {
            return redirect()->route('exports.show', $export->Id)->with('error', 'Bạn chỉ được xóa phiếu nháp do mình tạo');
        }

        $this->stockService->deleteDraft($export);
        return redirect()->route('exports.index')->with('success', "Xóa phiếu xuất {$export->Code} thành công");
    }

    /**
     * Duyệt phiếu: trừ tồn kho.
     */
    public function approve(Request $request, ExportReceipt $export)
    {
        $this->stockService->approveExport($export, $request->user());
        return redirect()->route('exports.show', $export->Id)->with('success', 'Duyệt phiếu xuất thành công, đã trừ tồn kho');
    }

    public function cancel(ExportReceipt $export)
    {
        $this->stockService->cancel($export);
        return redirect()->route('exports.show', $export->Id)->with('success', 'Hủy phiếu xuất thành công');
    }

    /**
     * Bỏ các dòng chưa chọn sản phẩm rồi mới validate.
     */
    private function validated(Request $request) : array
    {
        $details = array_values(array_filter($request->input('details', []), fn ($d) => !empty($d['FK_Product'])));
        $request->merge(['details' => $details]);

        $validated = $request->validate([
            'FK_Customer' => 'required|exists:Customers,Id',
            'ReceiptDate' => 'required|date',
            'Note' => 'nullable|string|max:255',
            'details' => 'required|array|min:1',
            'details.*.FK_Product' => 'required|distinct|exists:Products,Id',
            'details.*.Quantity' => 'required|integer|min:1',
            'details.*.Price' => 'nullable|numeric|min:0',
        ], [
            'details.required' => 'Phiếu phải có ít nhất 1 sản phẩm',
            'details.*.FK_Product.distinct' => 'Một sản phẩm chỉ được chọn 1 lần trong phiếu',
        ]);

        // Bỏ trống đơn giá thì lấy giá mặc định của sản phẩm
        $prices = Product::whereIn('Id', array_column($validated['details'], 'FK_Product'))->pluck('SalePrice', 'Id');
        foreach ($validated['details'] as $i => $detail) {
            $validated['details'][$i]['Price'] = $detail['Price'] ?? $prices[$detail['FK_Product']];
        }

        return $validated;
    }

    /**
     * Admin / Quản lý sửa được mọi phiếu nháp, Nhân viên chỉ sửa phiếu nháp của mình.
     */
    private function canEdit(Request $request, ExportReceipt $receipt) : bool
    {
        $user = $request->user();
        return $receipt->Status === StockService::DRAFT
            && ($user->hasRole(Role::ADMIN, Role::MANAGER) || (int) $receipt->FK_CreatedBy === (int) $user->id);
    }

    private function formData() : array
    {
        return [
            'customers' => Customer::orderBy('Name')->get(),
            'products' => Product::orderBy('Code')->get(),
        ];
    }
}
