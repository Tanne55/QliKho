<table class="table table-bordered">
    <tr>
        <th>Ngày</th>
        <th>Số phiếu</th>
        <th>Loại</th>
        <th class="text-end">Nhập</th>
        <th class="text-end">Xuất</th>
        <th class="text-end">Tồn sau</th>
    </tr>
    @forelse ($movements as $row)
    <tr>
        <td>{{ $row->MovementDate->format('d/m/Y') }}</td>
        <td>
            <a href="{{ $row->RefType === 'ImportReceipt' ? route('imports.show', $row->RefId) : route('exports.show', $row->RefId) }}">{{ $row->RefCode }}</a>
        </td>
        <td>
            @if ($row->Type === 'import')
            <span class="badge bg-success">Nhập</span>
            @else
            <span class="badge bg-warning text-dark">Xuất</span>
            @endif
        </td>
        <td class="text-end">{{ $row->Quantity > 0 ? $row->Quantity : '' }}</td>
        <td class="text-end">{{ $row->Quantity < 0 ? -$row->Quantity : '' }}</td>
        <td class="text-end">{{ $row->BalanceAfter }}</td>
    </tr>
    @empty
    <tr>
        <td colspan="6" class="text-center">Chưa phát sinh nhập/xuất</td>
    </tr>
    @endforelse
</table>
