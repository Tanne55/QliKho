<?php

namespace App\Services;

use App\Database\Procedure;
use App\Exceptions\BusinessException;
use App\Models\ExportReceipt;
use App\Models\ImportReceipt;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Mọi thay đổi tồn kho đều đi qua service này: cập nhật Products.Quantity và ghi thẻ kho (StockMovements)
 * trong cùng một transaction, khóa dòng sản phẩm để tránh 2 phiếu duyệt cùng lúc làm sai số.
 * Phiếu nhập, hủy và xóa phiếu do procedure của SQL Server thực hiện; lưu/duyệt phiếu xuất còn làm ở PHP.
 */
class StockService
{
    const DRAFT = "draft";
    const APPROVED = "approved";
    const CANCELLED = "cancelled";

    const STATUS_LABELS = [
        self::DRAFT => "Nháp",
        self::APPROVED => "Đã duyệt",
        self::CANCELLED => "Đã hủy",
    ];

    /**
     * Sinh mã phiếu: PN00001 (nhập), PX00001 (xuất).
     */
    public function nextCode(string $modelClass, string $prefix) : string
    {
        $next = ((int) $modelClass::max("Id")) + 1;
        return $prefix . str_pad($next, 5, "0", STR_PAD_LEFT);
    }

    /**
     * Tạo mới / cập nhật phiếu nhập nháp kèm chi tiết.
     * $data = [FK_Supplier, ReceiptDate, Note, details => [[FK_Product, Quantity, Price], ...]]
     */
    public function saveImport(array $data, User $user, ?ImportReceipt $receipt = null) : ImportReceipt
    {
        $out = Procedure::call("sp_import_save", [
            $receipt?->Id,
            $data["FK_Supplier"],
            Carbon::parse($data["ReceiptDate"])->toDateString(),
            $data["Note"] ?? null,
            $user->id,
            json_encode(array_values($data["details"])),
        ], ["receipt_id" => "BIGINT"]);

        return ImportReceipt::findOrFail($out["receipt_id"]);
    }

    public function saveExport(array $data, User $user, ?ExportReceipt $receipt = null) : ExportReceipt
    {
        return DB::transaction(function () use ($data, $user, $receipt) {
            $header = [
                "FK_Customer" => $data["FK_Customer"],
                "ReceiptDate" => $data["ReceiptDate"],
                "Note" => $data["Note"] ?? null,
                "TotalAmount" => $this->sumAmount($data["details"]),
            ];

            if ($receipt) {
                $receipt = $this->lockDraft($receipt);
                $receipt->update($header);
                $receipt->details()->delete();
            } else {
                $receipt = ExportReceipt::create($header + [
                    "Code" => $this->nextCode(ExportReceipt::class, "PX"),
                    "FK_CreatedBy" => $user->id,
                    "Status" => self::DRAFT,
                ]);
            }

            $receipt->details()->createMany($this->buildDetails($data["details"]));
            return $receipt;
        });
    }

    /**
     * Xóa phiếu nháp (phiếu đã duyệt/hủy giữ lại làm lịch sử).
     * $actor mặc định là người đang đăng nhập.
     */
    public function deleteDraft(Model $receipt, ?User $actor = null) : void
    {
        $this->callReceiptProcedure("sp_receipt_delete_draft", $receipt, $actor);
    }

    public function approveImport(ImportReceipt $receipt, User $approver, ?Carbon $at = null) : ImportReceipt
    {
        Procedure::call("tx_import_approve", [$receipt->Id, $approver->id, $at?->format("Y-m-d H:i:s")]);

        return $receipt->fresh();
    }

    public function approveExport(ExportReceipt $receipt, User $approver, ?Carbon $at = null) : ExportReceipt
    {
        return DB::transaction(function () use ($receipt, $approver, $at) {
            $receipt = $this->lockDraft($receipt);

            foreach ($receipt->details as $detail) {
                $this->changeStock($detail->FK_Product, -$detail->Quantity, StockMovement::EXPORT, $receipt, $receipt->ReceiptDate);
            }

            return $this->markApproved($receipt, $approver, $at);
        });
    }

    /**
     * Chỉ hủy được phiếu nháp; phiếu đã duyệt đã tác động tồn kho nên không cho hủy.
     * $actor mặc định là người đang đăng nhập.
     */
    public function cancel(Model $receipt, ?User $actor = null) : Model
    {
        $this->callReceiptProcedure("sp_receipt_cancel", $receipt, $actor);

        return $receipt->fresh();
    }

    /**
     * Cộng/trừ tồn của 1 sản phẩm và ghi 1 dòng thẻ kho.
     */
    public function changeStock(int $productId, int $delta, string $type, Model $ref, $date) : Product
    {
        $product = Product::lockForUpdate()->findOrFail($productId);

        $newQuantity = $product->Quantity + $delta;
        if ($newQuantity < 0) {
            throw new BusinessException("Sản phẩm {$product->Code} - {$product->Name} không đủ tồn (còn {$product->Quantity}, cần " . abs($delta) . ")");
        }

        $product->update(["Quantity" => $newQuantity]);

        StockMovement::create([
            "FK_Product" => $productId,
            "Type" => $type,
            "RefType" => class_basename($ref),
            "RefId" => $ref->Id,
            "RefCode" => $ref->Code,
            "Quantity" => $delta,
            "BalanceAfter" => $newQuantity,
            "MovementDate" => $date,
        ]);

        return $product;
    }

    /**
     * Procedure dùng chung cho phiếu nhập và phiếu xuất: (@type, @receipt_id, @actor_id).
     */
    private function callReceiptProcedure(string $procedure, Model $receipt, ?User $actor) : void
    {
        $type = $receipt instanceof ImportReceipt ? "import" : "export";

        Procedure::call($procedure, [$type, $receipt->Id, ($actor ?? auth()->user())?->id]);
    }

    private function buildDetails(array $details) : array
    {
        return array_map(fn ($d) => [
            "FK_Product" => $d["FK_Product"],
            "Quantity" => $d["Quantity"],
            "Price" => $d["Price"],
            "Amount" => $d["Quantity"] * $d["Price"],
        ], $details);
    }

    private function sumAmount(array $details) : float
    {
        return array_sum(array_map(fn ($d) => $d["Quantity"] * $d["Price"], $details));
    }

    private function lockDraft(Model $receipt) : Model
    {
        $locked = $receipt->newQuery()->lockForUpdate()->with("details")->findOrFail($receipt->Id);

        if ($locked->Status !== self::DRAFT) {
            throw new BusinessException("Phiếu {$locked->Code} không còn ở trạng thái nháp");
        }

        return $locked;
    }

    private function markApproved(Model $receipt, User $approver, ?Carbon $at) : Model
    {
        $receipt->update([
            "Status" => self::APPROVED,
            "FK_ApprovedBy" => $approver->id,
            "ApprovedAt" => $at ?? now(),
        ]);

        return $receipt;
    }
}
