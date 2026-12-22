<?php

namespace App\Http\Controllers;

use App\Models\ImportReceipt;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Views\ImportReceiptListItem;
use App\Services\StockService;
use Illuminate\Http\Request;

class ImportReceiptController extends Controller
{
    // Số dòng sản phẩm cố định trên form tạo/sửa phiếu
    const DETAIL_ROWS = 5;

    public function __construct(private StockService $stockService)
    {
    }

    /**
     * Danh sách phiếu nhập. ?search=&status=&from=&to=
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = ImportReceiptListItem::query()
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

        return view('imports.index', ['receipts' => $query->paginate(10)->withQueryString()]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('imports.create', $this->formData() + ['rows' => self::DETAIL_ROWS]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $receipt = $this->stockService->saveImport($this->validated($request), $request->user());
        return redirect()->route('imports.show', $receipt->Id)->with('success', "Tạo phiếu nhập {$receipt->Code} thành công");
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\ImportReceipt  $import
     * @return \Illuminate\Http\Response
     */
    public function show(ImportReceipt $import)
    {
        $import->load(['supplier', 'creator', 'approver', 'details.product']);
        return view('imports.show', ['receipt' => $import, 'canEdit' => $this->canEdit(request(), $import)]);
    }

    /**
     * Show the form for editing the specified resource. Chỉ sửa được phiếu nháp.
     *
     * @param  \App\Models\ImportReceipt  $import
     * @return \Illuminate\Http\Response
     */
    public function edit(Request $request, ImportReceipt $import)
    {
        if (!$this->canEdit($request, $import)) {
            return redirect()->route('imports.show', $import->Id)->with('error', 'Bạn chỉ được sửa phiếu nháp do mình tạo');
        }

        $import->load('details');
        return view('imports.edit', $this->formData() + [
            'receipt' => $import,
            'rows' => max(self::DETAIL_ROWS, $import->details->count() + 1),
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\ImportReceipt  $import
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, ImportReceipt $import)
    {
        if (!$this->canEdit($request, $import)) {
            return redirect()->route('imports.show', $import->Id)->with('error', 'Bạn chỉ được sửa phiếu nháp do mình tạo');
        }

        $this->stockService->saveImport($this->validated($request), $request->user(), $import);
        return redirect()->route('imports.show', $import->Id)->with('success', 'Cập nhật phiếu nhập thành công');
    }

    /**
     * Remove the specified resource from storage. Chỉ xóa được phiếu nháp.
     *
     * @param  \App\Models\ImportReceipt  $import
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request, ImportReceipt $import)
    {
        if (!$this->canEdit($request, $import)) {
            return redirect()->route('imports.show', $import->Id)->with('error', 'Bạn chỉ được xóa phiếu nháp do mình tạo');
        }

        $this->stockService->deleteDraft($import);
        return redirect()->route('imports.index')->with('success', "Xóa phiếu nhập {$import->Code} thành công");
    }

    /**
     * Duyệt phiếu: cộng tồn kho.
     */
    public function approve(Request $request, ImportReceipt $import)
    {
        $this->stockService->approveImport($import, $request->user());
        return redirect()->route('imports.show', $import->Id)->with('success', 'Duyệt phiếu nhập thành công, đã cộng tồn kho');
    }

    public function cancel(ImportReceipt $import)
    {
        $this->stockService->cancel($import);
        return redirect()->route('imports.show', $import->Id)->with('success', 'Hủy phiếu nhập thành công');
    }

    /**
     * Bỏ các dòng chưa chọn sản phẩm rồi mới validate.
     */
    private function validated(Request $request) : array
    {
        $details = array_values(array_filter($request->input('details', []), fn ($d) => !empty($d['FK_Product'])));
        $request->merge(['details' => $details]);

        $validated = $request->validate([
            'FK_Supplier' => 'required|exists:Suppliers,Id',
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
        $prices = Product::whereIn('Id', array_column($validated['details'], 'FK_Product'))->pluck('ImportPrice', 'Id');
        foreach ($validated['details'] as $i => $detail) {
            $validated['details'][$i]['Price'] = $detail['Price'] ?? $prices[$detail['FK_Product']];
        }

        return $validated;
    }

    /**
     * Admin / Quản lý sửa được mọi phiếu nháp, Nhân viên chỉ sửa phiếu nháp của mình.
     */
    private function canEdit(Request $request, ImportReceipt $receipt) : bool
    {
        $user = $request->user();
        return $receipt->Status === StockService::DRAFT
            && ($user->hasRole(Role::ADMIN, Role::MANAGER) || (int) $receipt->FK_CreatedBy === (int) $user->id);
    }

    private function formData() : array
    {
        return [
            'suppliers' => Supplier::orderBy('Name')->get(),
            'products' => Product::orderBy('Code')->get(),
        ];
    }
}
