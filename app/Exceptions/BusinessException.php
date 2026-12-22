<?php

namespace App\Exceptions;

use Exception;

/**
 * Lỗi nghiệp vụ (không đủ tồn kho, phiếu đã duyệt...). Handler quay lại trang trước kèm session("error").
 */
class BusinessException extends Exception
{
    public function __construct(string $message, private int $status = 422)
    {
        parent::__construct($message);
    }

    public function getStatus() : int
    {
        return $this->status;
    }
}
