<?php

namespace App\Http\Controllers;

use App\Database\Procedure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withInput($request->only('email'))->with('error', 'Email hoặc mật khẩu không đúng');
        }

        if (!Auth::user()->IsActive) {
            Auth::logout();
            return back()->withInput($request->only('email'))->with('error', 'Tài khoản đã bị khóa, vui lòng liên hệ quản trị viên');
        }

        $request->session()->regenerate();
        return redirect()->intended(route('dashboard'))->with('success', 'Đăng nhập thành công');
    }

    /**
     * Đăng ký tài khoản mới, mặc định role Nhân viên kho.
     */
    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'Phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $userId = Procedure::call('sp_user_register', [
            $validated['name'],
            $validated['email'],
            $validated['Phone'] ?? null,
            Hash::make($validated['password']),
        ], ['user_id' => 'bigint'])['user_id'];

        Auth::loginUsingId($userId);
        $request->session()->regenerate();
        return redirect()->route('dashboard')->with('success', 'Đăng ký thành công');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login')->with('success', 'Đăng xuất thành công');
    }

    public function editPassword()
    {
        return view('auth.password');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $user = $request->user();
        if (!Hash::check($request->input('current_password'), $user->password)) {
            return back()->with('error', 'Mật khẩu hiện tại không đúng');
        }

        $user->update(['password' => Hash::make($request->input('password'))]);
        return redirect()->route('dashboard')->with('success', 'Đổi mật khẩu thành công');
    }
}
