<?php

namespace App\Services;

use App\Database\Procedure;
use App\Models\ExportReceipt;
use App\Models\ImportReceipt;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Thao tác trên phiếu nhập / xuất. Tồn kho (Products.Quantity) và thẻ kho (StockMovements) do
 * procedure của SQL Server cập nhật trong một transaction; PHP chỉ truyền tham số.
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

    /**
     * Như saveImport, với FK_Customer thay FK_Supplier.
     */
    public function saveExport(array $data, User $user, ?ExportReceipt $receipt = null) : ExportReceipt
    {
        $out = Procedure::call("sp_export_save", [
            $receipt?->Id,
            $data["FK_Customer"],
            Carbon::parse($data["ReceiptDate"])->toDateString(),
            $data["Note"] ?? null,
            $user->id,
            json_encode(array_values($data["details"])),
        ], ["receipt_id" => "BIGINT"]);

        return ExportReceipt::findOrFail($out["receipt_id"]);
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
        Procedure::call("tx_export_approve", [$receipt->Id, $approver->id, $at?->format("Y-m-d H:i:s")]);

        return $receipt->fresh();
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
     * Procedure dùng chung cho phiếu nhập và phiếu xuất: (@type, @receipt_id, @actor_id).
     */
    private function callReceiptProcedure(string $procedure, Model $receipt, ?User $actor) : void
    {
        $type = $receipt instanceof ImportReceipt ? "import" : "export";

        Procedure::call($procedure, [$type, $receipt->Id, ($actor ?? auth()->user())?->id]);
    }
}
