<h1 class="text-primary mb-3 text-center">Báo cáo kho</h1>
<ul class="nav nav-tabs mb-3 no-print">
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('reports.inventory') ? 'active' : '' }}" href="{{ route('reports.inventory') }}">Tồn kho</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('reports.import-export') ? 'active' : '' }}" href="{{ route('reports.import-export') }}">Nhập - Xuất - Tồn</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('reports.stock-card') ? 'active' : '' }}" href="{{ route('reports.stock-card') }}">Thẻ kho</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('reports.top-products') ? 'active' : '' }}" href="{{ route('reports.top-products') }}">Top sản phẩm</a></li>
</ul>
