<?php

namespace App\Http\Controllers;

use App\Database\Procedure;
use App\Models\Role;
use App\Models\User;
use App\Models\Views\UserAccount;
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
        $query = UserAccount::orderByDesc('id');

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

        $this->save(null, $validated, $request);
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

        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        }

        $this->save($user->id, $validated, $request);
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
        $action = Procedure::call('tx_user_remove', [$user->id, $request->user()->id], ['action' => 'nvarchar(10)'])['action'];

        return redirect()->route('users.index')->with('success', $action === 'locked'
            ? 'Tài khoản có phiếu kho nên đã được khóa thay vì xóa'
            : 'Xóa người dùng thành công');
    }

    /**
     * Thêm ($id = null) hoặc sửa người dùng; quy tắc nghiệp vụ nằm trong sp_user_save.
     */
    private function save(?int $id, array $data, Request $request) : void
    {
        Procedure::call('sp_user_save', [
            $id,
            $data['name'],
            $data['email'],
            $data['Phone'] ?? null,
            $data['password'] ?? null,
            $data['FK_Role'],
            $data['IsActive'],
            $request->user()->id,
        ], ['user_id' => 'bigint']);
    }
}
