<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = Product::with('category')->orderByDesc('Id');

        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('Code', 'like', "%$search%")->orWhere('Name', 'like', "%$search%"));
        }
        if ($categoryId = $request->input('category_id')) {
            $query->where('FK_Category', $categoryId);
        }

        return view('products.index', [
            'products' => $query->paginate(10)->withQueryString(),
            'categories' => Category::orderBy('Name')->get(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $categories = Category::orderBy('Name')->get();
        return view('products.create', compact('categories'));
    }

    /**
     * Store a newly created resource in storage. Tồn kho ban đầu = 0, chỉ thay đổi qua phiếu nhập/xuất.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        Product::create($request->validate($this->rules()));
        return redirect()->route('products.index')->with('success', 'Thêm sản phẩm thành công');
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Product  $product
     * @return \Illuminate\Http\Response
     */
    public function show(Product $product)
    {
        $movements = $product->movements()->orderByDesc('MovementDate')->orderByDesc('Id')->limit(10)->get();
        return view('products.show', compact('product', 'movements'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Product  $product
     * @return \Illuminate\Http\Response
     */
    public function edit(Product $product)
    {
        $categories = Category::orderBy('Name')->get();
        return view('products.edit', compact('product', 'categories'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Product  $product
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Product $product)
    {
        $product->update($request->validate($this->rules($product->Id)));
        return redirect()->route('products.index')->with('success', 'Cập nhật sản phẩm thành công');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Product  $product
     * @return \Illuminate\Http\Response
     */
    public function destroy(Product $product)
    {
        if (StockMovement::where('FK_Product', $product->Id)->exists()) {
            return redirect()->route('products.index')->with('error', 'Sản phẩm đã phát sinh nhập/xuất kho, không thể xóa');
        }

        $product->delete();
        return redirect()->route('products.index')->with('success', 'Xóa sản phẩm thành công');
    }

    private function rules($ignoreId = null) : array
    {
        return [
            'Code' => ['required', 'string', 'max:30', Rule::unique('Products', 'Code')->ignore($ignoreId, 'Id')],
            'Name' => 'required|string|max:200',
            'Unit' => 'required|string|max:30',
            'ImportPrice' => 'required|numeric|min:0',
            'SalePrice' => 'required|numeric|min:0',
            'MinStock' => 'required|integer|min:0',
            'Description' => 'nullable|string',
            'FK_Category' => 'required|exists:Categories,Id',
        ];
    }
}
