<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = User::with('role')->orderByDesc('id');

        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%"));
        }
        if ($roleId = $request->input('role_id')) {
            $query->where('FK_Role', $roleId);
        }

        return view('users.index', [
            'users' => $query->paginate(10)->withQueryString(),
            'roles' => Role::all(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('users.create', ['roles' => Role::all()]);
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
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'Phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:6',
            'FK_Role' => 'required|exists:Roles,Id',
        ]);
        $validated['password'] = Hash::make($validated['password']);
        $validated['IsActive'] = $request->boolean('IsActive');

        User::create($validated);
        return redirect()->route('users.index')->with('success', 'Thêm người dùng thành công');
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\User  $user
     * @return \Illuminate\Http\Response
     */
    public function show(User $user)
    {
        $user->load('role');
        return view('users.show', compact('user'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\User  $user
     * @return \Illuminate\Http\Response
     */
    public function edit(User $user)
    {
        return view('users.edit', ['user' => $user, 'roles' => Role::all()]);
    }

    /**
     * Update the specified resource in storage. Để trống mật khẩu thì giữ mật khẩu cũ.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\User  $user
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'Phone' => 'nullable|string|max:20',
            'password' => 'nullable|string|min:6',
            'FK_Role' => 'required|exists:Roles,Id',
        ]);
        $validated['IsActive'] = $request->boolean('IsActive');

        if ((int) $user->id === (int) $request->user()->id && (!$validated['IsActive'] || $validated['FK_Role'] != $user->FK_Role)) {
            return back()->withInput()->with('error', 'Không thể tự khóa hoặc đổi quyền của chính mình');
        }

        if (empty($validated['password'])) {
            unset($validated['password']);
        } else {
            $validated['password'] = Hash::make($validated['password']);
        }

        $user->update($validated);
        return redirect()->route('users.index')->with('success', 'Cập nhật người dùng thành công');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\User  $user
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request, User $user)
    {
        if ((int) $user->id === (int) $request->user()->id) {
            return redirect()->route('users.index')->with('error', 'Không thể xóa chính mình');
        }

        $user->delete();
        return redirect()->route('users.index')->with('success', 'Xóa người dùng thành công');
    }
}
