<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Views\ProductListItem;
use Illuminate\Http\Request;

class StockController extends Controller
{
    /**
     * Tồn kho hiện tại theo sản phẩm. ?search=&category_id=&low=1
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = ProductListItem::query()->orderBy('Code');

        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('Code', 'like', "%$search%")->orWhere('Name', 'like', "%$search%"));
        }
        if ($categoryId = $request->input('category_id')) {
            $query->where('FK_Category', $categoryId);
        }
        if ($request->boolean('low')) {
            $query->where('StockStatus', '<>', 'ok');
        }

        $totals = (clone $query)->reorder()->toBase()->selectRaw('SUM(Quantity) as Quantity, SUM(StockValue) as Value')->first();

        return view('stocks.index', [
            'products' => $query->paginate(15)->withQueryString(),
            'categories' => Category::orderBy('Name')->get(),
            'totals' => $totals,
        ]);
    }

    /**
     * Thẻ kho (lịch sử nhập/xuất) của 1 sản phẩm.
     *
     * @param  \App\Models\Product  $product
     * @return \Illuminate\Http\Response
     */
    public function show(Product $product)
    {
        $movements = $product->movements()->orderByDesc('MovementDate')->orderByDesc('Id')->paginate(15);
        return view('stocks.show', compact('product', 'movements'));
    }
}
