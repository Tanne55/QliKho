<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $roles = [
            ["Code" => Role::ADMIN, "Name" => "Quản trị viên"],
            ["Code" => Role::MANAGER, "Name" => "Quản lý kho"],
            ["Code" => Role::STAFF, "Name" => "Nhân viên kho"],
        ];

        foreach ($roles as $role) {
            Role::create($role);
        }
    }
}
