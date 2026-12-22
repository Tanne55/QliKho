<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Tài khoản mẫu (mật khẩu đều là "password"), xem README.md.
     *
     * @return void
     */
    public function run()
    {
        $accounts = [
            ["name" => "Quản trị viên", "email" => "admin@qlkho.test", "role" => Role::ADMIN],
            ["name" => "Trần Quản Lý", "email" => "manager@qlkho.test", "role" => Role::MANAGER],
            ["name" => "Nguyễn Nhân Viên", "email" => "staff@qlkho.test", "role" => Role::STAFF],
        ];

        foreach ($accounts as $account) {
            User::factory()->role($account["role"])->create([
                "name" => $account["name"],
                "email" => $account["email"],
                "password" => Hash::make("password"),
            ]);
        }

        User::factory(2)->role(Role::MANAGER)->create();
        User::factory(5)->role(Role::STAFF)->create();
    }
}
