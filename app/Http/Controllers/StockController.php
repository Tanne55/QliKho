<?php

namespace App\Http\Controllers;

use App\Database\Procedure;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockAdjustment;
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
     * Thẻ kho (lịch sử nhập/xuất/kiểm kê) của 1 sản phẩm.
     *
     * @param  \App\Models\Product  $product
     * @return \Illuminate\Http\Response
     */
    public function show(Product $product)
    {
        $movements = $product->movements()->orderByDesc('MovementDate')->orderByDesc('Id')->paginate(15);
        return view('stocks.show', compact('product', 'movements'));
    }

    /**
     * Kiểm kê: đặt tồn theo số đếm thực tế. Không chặn số âm ở đây, trg_products_update chặn.
     */
    public function adjust(Request $request, Product $product)
    {
        $data = $request->validate([
            'Quantity' => 'required|integer|min:-2147483648|max:2147483647', // phạm vi INT của SQL Server
            'Reason' => 'required|string|max:255',
        ]);

        $out = Procedure::call('tx_stock_adjust', [
            $product->Id,
            $data['Quantity'],
            $data['Reason'],
            $request->user()->id,
        ], ['adjustment_id' => 'BIGINT']);

        // Tồn cũ lấy từ phiếu kiểm kê: $product có thể đã cũ so với lúc procedure khóa dòng
        $adjustment = StockAdjustment::findOrFail($out['adjustment_id']);

        return redirect()->route('stocks.show', $product->Id)
            ->with('success', "Đã kiểm kê {$product->Code}: {$adjustment->OldQuantity} → {$adjustment->NewQuantity}");
    }
}
