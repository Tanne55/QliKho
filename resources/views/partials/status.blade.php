@php($colors = ['draft' => 'secondary', 'approved' => 'success', 'cancelled' => 'danger'])
<span class="badge bg-{{ $colors[$status] ?? 'secondary' }}">{{ \App\Services\StockService::STATUS_LABELS[$status] ?? $status }}</span>
