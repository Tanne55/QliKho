<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = Supplier::orderByDesc('Id');

        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('Code', 'like', "%$search%")
                ->orWhere('Name', 'like', "%$search%")
                ->orWhere('Phone', 'like', "%$search%"));
        }

        return view('suppliers.index', ['suppliers' => $query->paginate(10)->withQueryString()]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('suppliers.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        Supplier::create($request->validate($this->rules()));
        return redirect()->route('suppliers.index')->with('success', 'Thêm nhà cung cấp thành công');
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Supplier  $supplier
     * @return \Illuminate\Http\Response
     */
    public function show(Supplier $supplier)
    {
        $receipts = $supplier->importReceipts()->orderByDesc('ReceiptDate')->orderByDesc('Id')->paginate(10);
        return view('suppliers.show', compact('supplier', 'receipts'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Supplier  $supplier
     * @return \Illuminate\Http\Response
     */
    public function edit(Supplier $supplier)
    {
        return view('suppliers.edit', compact('supplier'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Supplier  $supplier
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($request->validate($this->rules($supplier->Id)));
        return redirect()->route('suppliers.index')->with('success', 'Cập nhật nhà cung cấp thành công');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Supplier  $supplier
     * @return \Illuminate\Http\Response
     */
    public function destroy(Supplier $supplier)
    {
        if ($supplier->importReceipts()->exists()) {
            return redirect()->route('suppliers.index')->with('error', 'Nhà cung cấp đã có phiếu nhập, không thể xóa');
        }

        $supplier->delete();
        return redirect()->route('suppliers.index')->with('success', 'Xóa nhà cung cấp thành công');
    }

    private function rules($ignoreId = null) : array
    {
        return [
            'Code' => ['required', 'string', 'max:20', Rule::unique('Suppliers', 'Code')->ignore($ignoreId, 'Id')],
            'Name' => 'required|string|max:150',
            'Phone' => 'nullable|string|max:20',
            'Email' => 'nullable|email|max:100',
            'Address' => 'nullable|string|max:255',
        ];
    }
}
