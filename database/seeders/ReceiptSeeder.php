<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StockService;
use Carbon\Carbon;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;

class ReceiptSeeder extends Seeder
{
    /**
     * Mô phỏng 6 tháng hoạt động kho: phiếu nhập/xuất được tạo và duyệt qua StockService
     * theo đúng thứ tự thời gian, nên Products.Quantity và thẻ kho (StockMovements) luôn khớp nhau.
     *
     * @return void
     */
    public function run(StockService $service)
    {
        $faker = Faker::create("vi_VN");

        $supplierIds = Supplier::pluck("Id")->all();
        $customerIds = Customer::pluck("Id")->all();
        $products = Product::all()->keyBy("Id");
        $staff = User::whereHas("role", fn ($q) => $q->where("Code", Role::STAFF))->get();
        $approver = User::whereHas("role", fn ($q) => $q->where("Code", Role::MANAGER))->first();

        $start = Carbon::today()->subDays(180);

        // Nhập hàng tồn đầu kỳ
        foreach ($products->keys()->chunk(12) as $chunk) {
            $receipt = $service->saveImport([
                "FK_Supplier" => $faker->randomElement($supplierIds),
                "ReceiptDate" => $start->toDateString(),
                "Note" => "Nhập hàng tồn đầu kỳ",
                "details" => $chunk->map(fn ($id) => [
                    "FK_Product" => $id,
                    "Quantity" => $faker->numberBetween(40, 100),
                    "Price" => $products[$id]->ImportPrice,
                ])->values()->all(),
            ], $staff->random());
            $service->approveImport($receipt, $approver, $start->copy()->setTime(9, 0));
        }

        for ($date = $start->copy()->addDay(); $date->lt(Carbon::today()); $date->addDay()) {
            $approvedAt = $date->copy()->setTime($faker->numberBetween(8, 17), $faker->numberBetween(0, 59));

            if ($faker->boolean(25)) {
                $receipt = $service->saveImport([
                    "FK_Supplier" => $faker->randomElement($supplierIds),
                    "ReceiptDate" => $date->toDateString(),
                    "Note" => $faker->randomElement([null, "Nhập bổ sung hàng", "Nhập hàng theo đơn đặt"]),
                    "details" => collect($faker->randomElements($products->keys()->all(), $faker->numberBetween(2, 5)))
                        ->map(fn ($id) => [
                            "FK_Product" => $id,
                            "Quantity" => $faker->numberBetween(10, 40),
                            "Price" => $products[$id]->ImportPrice,
                        ])->all(),
                ], $staff->random());
                $service->approveImport($receipt, $approver, $approvedAt);
            }

            for ($i = 0, $n = $faker->numberBetween(0, 3); $i < $n; $i++) {
                $available = Product::where("Quantity", ">=", 5)->get();
                if ($available->isEmpty()) {
                    continue;
                }

                $receipt = $service->saveExport([
                    "FK_Customer" => $faker->randomElement($customerIds),
                    "ReceiptDate" => $date->toDateString(),
                    "Note" => $faker->randomElement([null, "Xuất bán lẻ", "Xuất theo đơn hàng online"]),
                    "details" => $available->random(min($available->count(), $faker->numberBetween(1, 4)))
                        ->map(fn ($product) => [
                            "FK_Product" => $product->Id,
                            "Quantity" => $faker->numberBetween(1, min(12, intdiv($product->Quantity, 2))),
                            "Price" => $product->SalePrice,
                        ])->values()->all(),
                ], $staff->random());
                $service->approveExport($receipt, $approver, $approvedAt);
            }
        }

        $this->seedPendingReceipts($service, $faker, $supplierIds, $customerIds, $products, $staff, $approver);
    }

    /**
     * Vài phiếu nháp (chờ duyệt) và một phiếu đã hủy để Dashboard có dữ liệu.
     */
    private function seedPendingReceipts(StockService $service, $faker, array $supplierIds, array $customerIds, $products, $staff, User $approver) : void
    {
        $today = Carbon::today()->toDateString();

        for ($i = 0; $i < 3; $i++) {
            $receipt = $service->saveImport([
                "FK_Supplier" => $faker->randomElement($supplierIds),
                "ReceiptDate" => $today,
                "Note" => "Chờ quản lý kho duyệt",
                "details" => collect($faker->randomElements($products->keys()->all(), 3))->map(fn ($id) => [
                    "FK_Product" => $id,
                    "Quantity" => $faker->numberBetween(10, 30),
                    "Price" => $products[$id]->ImportPrice,
                ])->all(),
            ], $staff->random());

            if ($i === 2) {
                $service->cancel($receipt, $approver);
            }
        }

        for ($i = 0; $i < 2; $i++) {
            $product = Product::where("Quantity", ">=", 5)->inRandomOrder()->first();
            if (!$product) {
                continue;
            }

            $service->saveExport([
                "FK_Customer" => $faker->randomElement($customerIds),
                "ReceiptDate" => $today,
                "Note" => "Chờ quản lý kho duyệt",
                "details" => [[
                    "FK_Product" => $product->Id,
                    "Quantity" => $faker->numberBetween(1, 4),
                    "Price" => $product->SalePrice,
                ]],
            ], $staff->random());
        }
    }
}
