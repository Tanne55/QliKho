<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = Customer::orderByDesc('Id');

        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('Code', 'like', "%$search%")
                ->orWhere('Name', 'like', "%$search%")
                ->orWhere('Phone', 'like', "%$search%"));
        }

        return view('customers.index', ['customers' => $query->paginate(10)->withQueryString()]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('customers.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        Customer::create($request->validate($this->rules()));
        return redirect()->route('customers.index')->with('success', 'Thêm khách hàng thành công');
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Customer  $customer
     * @return \Illuminate\Http\Response
     */
    public function show(Customer $customer)
    {
        $receipts = $customer->exportReceipts()->orderByDesc('ReceiptDate')->orderByDesc('Id')->paginate(10);
        return view('customers.show', compact('customer', 'receipts'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Customer  $customer
     * @return \Illuminate\Http\Response
     */
    public function edit(Customer $customer)
    {
        return view('customers.edit', compact('customer'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Customer  $customer
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Customer $customer)
    {
        $customer->update($request->validate($this->rules($customer->Id)));
        return redirect()->route('customers.index')->with('success', 'Cập nhật khách hàng thành công');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Customer  $customer
     * @return \Illuminate\Http\Response
     */
    public function destroy(Customer $customer)
    {
        if ($customer->exportReceipts()->exists()) {
            return redirect()->route('customers.index')->with('error', 'Khách hàng đã có phiếu xuất, không thể xóa');
        }

        $customer->delete();
        return redirect()->route('customers.index')->with('success', 'Xóa khách hàng thành công');
    }

    private function rules($ignoreId = null) : array
    {
        return [
            'Code' => ['required', 'string', 'max:20', Rule::unique('Customers', 'Code')->ignore($ignoreId, 'Id')],
            'Name' => 'required|string|max:150',
            'Phone' => 'nullable|string|max:20',
            'Email' => 'nullable|email|max:100',
            'Address' => 'nullable|string|max:255',
        ];
    }
}
