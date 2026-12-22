<?php

/*
|--------------------------------------------------------------------------
| Thông báo validate tiếng Việt (chỉ các rule dùng trong project, còn lại lấy từ lang/en)
|--------------------------------------------------------------------------
*/

return [
    'after_or_equal' => ':attribute phải là ngày sau hoặc bằng :date.',
    'array' => ':attribute phải là danh sách.',
    'boolean' => ':attribute phải là đúng hoặc sai.',
    'confirmed' => ':attribute nhập lại không khớp.',
    'date' => ':attribute không phải ngày hợp lệ.',
    'distinct' => ':attribute bị trùng.',
    'email' => ':attribute phải là email hợp lệ.',
    'exists' => ':attribute không tồn tại.',
    'in' => ':attribute không hợp lệ.',
    'integer' => ':attribute phải là số nguyên.',
    'max' => [
        'numeric' => ':attribute không được lớn hơn :max.',
        'string' => ':attribute không được dài quá :max ký tự.',
    ],
    'min' => [
        'array' => ':attribute phải có ít nhất :min dòng.',
        'numeric' => ':attribute phải lớn hơn hoặc bằng :min.',
        'string' => ':attribute phải có ít nhất :min ký tự.',
    ],
    'numeric' => ':attribute phải là số.',
    'required' => 'Vui lòng nhập :attribute.',
    'string' => ':attribute phải là chuỗi.',
    'unique' => ':attribute đã tồn tại.',

    'attributes' => [
        'name' => 'họ tên',
        'email' => 'email',
        'password' => 'mật khẩu',
        'current_password' => 'mật khẩu hiện tại',
        'Code' => 'mã',
        'Name' => 'tên',
        'Description' => 'mô tả',
        'Phone' => 'số điện thoại',
        'Email' => 'email',
        'Address' => 'địa chỉ',
        'Unit' => 'đơn vị tính',
        'ImportPrice' => 'giá nhập',
        'SalePrice' => 'giá bán',
        'MinStock' => 'tồn tối thiểu',
        'FK_Category' => 'danh mục',
        'FK_Role' => 'quyền',
        'FK_Supplier' => 'nhà cung cấp',
        'FK_Customer' => 'khách hàng',
        'ReceiptDate' => 'ngày phiếu',
        'Note' => 'ghi chú',
        'details' => 'chi tiết phiếu',
        'details.*.FK_Product' => 'sản phẩm',
        'details.*.Quantity' => 'số lượng',
        'details.*.Price' => 'đơn giá',
        'from' => 'từ ngày',
        'to' => 'đến ngày',
        'product_id' => 'sản phẩm',
        'category_id' => 'danh mục',
    ],
];
