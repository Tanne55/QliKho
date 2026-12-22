{{-- $rows dòng cố định; dòng không chọn sản phẩm sẽ bị bỏ qua khi lưu. Bỏ trống đơn giá = giá bán của sản phẩm. --}}
<table class="table table-bordered">
    <tr>
        <th style="width: 50px">#</th>
        <th>Sản phẩm</th>
        <th style="width: 150px">Số lượng</th>
        <th style="width: 200px">Đơn giá (trống = giá bán)</th>
    </tr>
    @for ($i = 0; $i < $rows; $i++)
    @php($detail = isset($receipt) ? $receipt->details->get($i) : null)
    <tr>
        <td>{{ $i + 1 }}</td>
        <td>
            <select name="details[{{ $i }}][FK_Product]" class="form-select form-select-sm">
                <option value="">-- Chọn sản phẩm --</option>
                @foreach ($products as $product)
                <option value="{{ $product->Id }}" @selected(old("details.$i.FK_Product", $detail?->FK_Product) == $product->Id)>
                    {{ $product->Code }} - {{ $product->Name }} (tồn {{ $product->Quantity }}, giá bán {{ number_format($product->SalePrice, 0, ',', '.') }})
                </option>
                @endforeach
            </select>
        </td>
        <td>
            <input type="number" name="details[{{ $i }}][Quantity]" class="form-control form-control-sm" min="1" value="{{ old("details.$i.Quantity", $detail?->Quantity) }}" />
        </td>
        <td>
            <input type="number" name="details[{{ $i }}][Price]" class="form-control form-control-sm" min="0" value="{{ old("details.$i.Price", $detail?->Price) }}" />
        </td>
    </tr>
    @endfor
</table>
