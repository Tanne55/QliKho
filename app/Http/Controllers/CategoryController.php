<?php

namespace App\Http\Controllers;

use App\Database\Procedure;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = Category::withCount('products')->orderByDesc('Id');

        if ($search = $request->input('search')) {
            $query->where('Name', 'like', "%$search%");
        }

        return view('categories.index', ['categories' => $query->paginate(10)->withQueryString()]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('categories.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'Name' => 'required|string|max:100|unique:Categories,Name',
            'Description' => 'nullable|string|max:255',
        ]);

        Category::create($validated);
        return redirect()->route('categories.index')->with('success', 'Thêm danh mục thành công');
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Category  $category
     * @return \Illuminate\Http\Response
     */
    public function show(Category $category)
    {
        $products = $category->products()->orderBy('Code')->paginate(10);
        $targets = Category::where('Id', '<>', $category->Id)->orderBy('Name')->get();
        return view('categories.show', compact('category', 'products', 'targets'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Category  $category
     * @return \Illuminate\Http\Response
     */
    public function edit(Category $category)
    {
        return view('categories.edit', compact('category'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Category  $category
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Category $category)
    {
        $validated = $request->validate([
            'Name' => ['required', 'string', 'max:100', Rule::unique('Categories', 'Name')->ignore($category->Id, 'Id')],
            'Description' => 'nullable|string|max:255',
        ]);

        $category->update($validated);
        return redirect()->route('categories.index')->with('success', 'Cập nhật danh mục thành công');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Category  $category
     * @return \Illuminate\Http\Response
     */
    public function destroy(Category $category)
    {
        $count = $category->products()->count();
        if ($count > 0) {
            return redirect()->route('categories.index')->with('error', "Danh mục đang có $count sản phẩm, không thể xóa");
        }

        $category->delete();
        return redirect()->route('categories.index')->with('success', 'Xóa danh mục thành công');
    }

    /**
     * Gộp danh mục: chuyển mọi sản phẩm sang danh mục đích rồi xóa danh mục này.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Category  $category
     * @return \Illuminate\Http\Response
     */
    public function merge(Request $request, Category $category)
    {
        $validated = $request->validate(['target_id' => 'required|exists:Categories,Id']);

        $moved = Procedure::call('tx_category_merge', [$category->Id, $validated['target_id']], ['moved' => 'int'])['moved'];
        $target = Category::findOrFail($validated['target_id']);

        return redirect()->route('categories.show', $target->Id)->with('success', "Đã chuyển $moved sản phẩm sang danh mục {$target->Name}");
    }
}
