<?php

namespace App\Exceptions;

use App\Database\Procedure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        BusinessException::class,
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        // Lỗi nghiệp vụ (không đủ tồn, phiếu đã duyệt...) quay lại trang trước kèm thông báo.
        $this->renderable(function (BusinessException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        });

        // Lưới an toàn: THROW 50000 lọt ra ngoài Procedure (vd. trigger chặn câu lệnh Eloquent)
        $this->renderable(function (QueryException $e) {
            if ($message = Procedure::businessMessage($e)) {
                return redirect()->back()->withInput()->with('error', $message);
            }
        });

        // 23000 = vi phạm ràng buộc khóa ngoại / unique
        $this->renderable(function (QueryException $e) {
            if ($e->getCode() == 23000) {
                return redirect()->back()->withInput()->with('error', 'Không thể thực hiện vì dữ liệu đang được sử dụng ở nơi khác');
            }
        });

        // 22003 = tràn số: thành tiền vượt DECIMAL(15,2) hoặc số lượng vượt INT.
        // Chỉ xử lý request ghi: trang GET mà back() có thể chuyển hướng về chính nó mãi.
        $this->renderable(function (QueryException $e, $request) {
            if ($e->getCode() == '22003' && ! $request->isMethod('GET')) {
                return redirect()->back()->withInput()->with('error', 'Số lượng hoặc đơn giá quá lớn');
            }
        });
    }
}
