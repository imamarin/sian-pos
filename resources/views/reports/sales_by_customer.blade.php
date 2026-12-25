@extends('layouts.app')

@section('title', 'Laporan Penjualan per Customer')

@section('content')
<div class="container-fluid px-0">
    @include('reports.partials.nav')

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4 d-print-none">
        <div>
            <h4 class="fw-bold mb-1">Laporan Penjualan per Customer</h4>
            <p class="text-muted small mb-0">Statistik loyalitas pelanggan, frekuensi transaksi, dan kontribusi omset belanja member vs umum</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('reports.sales-by-customer.excel', request()->all()) }}" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
            <a href="{{ route('reports.sales-by-customer.pdf', request()->all()) }}" class="btn btn-outline-danger btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-file-earmark-pdf"></i> Ekspor PDF
            </a>
            <button onclick="window.print()" class="btn btn-light border btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-1">
                <i class="bi bi-printer me-1"></i> Print Laporan
            </button>
        </div>
    </div>

    <!-- Kop Header Toko (Khusus Tampilan Cetak / Print) -->
    <div class="d-none d-print-block mb-3 border-bottom pb-2">
        <table style="width: 100%; border: none; margin-bottom: 5px;">
            <tr style="border: none;">
                <td style="border: none; padding: 0;">
                    <h3 style="margin: 0; font-weight: bold; text-transform: uppercase;">{{ \App\Models\Setting::get('store_name', 'Kasir POS') }}</h3>
                    <div style="font-size: 9pt; color: #555;">{{ \App\Models\Setting::get('store_address', 'Jl. Toko') }} &bull; Telp: {{ \App\Models\Setting::get('store_phone', '-') }}</div>
                </td>
                <td style="border: none; padding: 0; text-align: right; font-size: 8.5pt; color: #555;">
                    Dicetak: {{ now()->format('d/m/Y H:i') }}<br>
                    Petugas: {{ auth()->user()->name }}
                </td>
            </tr>
        </table>
        <div style="text-align: center; margin-top: 8px;">
            <h4 style="margin: 0; font-weight: bold; text-decoration: underline; text-transform: uppercase;">LAPORAN PENJUALAN PER CUSTOMER</h4>
            <div style="font-size: 9pt; color: #555; margin-top: 3px;">
                Periode: <strong>{{ $start->format('d/m/Y') }}</strong> s/d <strong>{{ $end->format('d/m/Y') }}</strong>
            </div>
        </div>
    </div>

    <!-- Filter Card (Hanya di Layar Web) -->
    <div class="card card-custom p-3 mb-4 d-print-none">
        <form method="GET" action="{{ route('reports.sales-by-customer') }}" class="row g-2 align-items-end" id="filterCustomerForm">
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted">Preset Periode</label>
                <select name="period" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="today" {{ $period === 'today' ? 'selected' : '' }}>Hari Ini</option>
                    <option value="yesterday" {{ $period === 'yesterday' ? 'selected' : '' }}>Kemarin</option>
                    <option value="this_week" {{ $period === 'this_week' ? 'selected' : '' }}>Minggu Ini</option>
                    <option value="this_month" {{ $period === 'this_month' ? 'selected' : '' }}>Bulan Ini</option>
                    <option value="this_year" {{ $period === 'this_year' ? 'selected' : '' }}>Tahun Ini</option>
                    <option value="custom" {{ $period === 'custom' ? 'selected' : '' }}>Kustom</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted">Mulai</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="{{ $start->format('Y-m-d') }}">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted">Sampai</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="{{ $end->format('Y-m-d') }}">
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted">Customer / Level Member (Searchable)</label>
                <div class="dropdown custom-searchable-dropdown" id="customerSearchableDropdown">
                    <input type="hidden" name="customer_id" id="filterCustomerId" value="{{ $customerId }}">
                    <input type="hidden" name="member_level" id="filterMemberLevel" value="{{ $memberLevel ?? '' }}">
                    <input type="hidden" name="search" id="filterSearchInput" value="{{ $search }}">
                    @php
                        $reportLevelsList = $memberLevels ?? \App\Models\MemberLevel::allOrdered();
                        $reportLevelsMap = $reportLevelsList->keyBy('slug');
                        $activeLvlObj = !empty($memberLevel) ? $reportLevelsMap->get($memberLevel) : null;
                    @endphp

                    <button class="btn btn-white bg-white border form-control form-control-sm text-start d-flex justify-content-between align-items-center py-1 px-2" 
                            type="button" 
                            id="customerDropdownToggle" 
                            data-bs-toggle="dropdown" 
                            data-bs-auto-close="outside"
                            aria-expanded="false">
                        <span class="text-truncate d-flex align-items-center gap-1 me-1">
                            <i class="bi {{ !empty($memberLevel) ? 'bi-award-fill text-info-emphasis' : 'bi-person-circle text-primary' }}"></i>
                            <span id="customerDropdownSelectedLabel" class="fw-medium text-dark text-truncate">
                                @if(!empty($memberLevel))
                                    @if($memberLevel === 'all_members')
                                        Semua Member Terdaftar
                                    @elseif($memberLevel === 'umum' || $memberLevel === 'non-member')
                                        Pelanggan Umum (Non-Member)
                                    @else
                                        Level: {{ $activeLvlObj ? $activeLvlObj->name : ucfirst($memberLevel) }}
                                    @endif
                                @elseif($customerId === 'umum' || $customerId === 'non-member')
                                    Pelanggan Umum (Walk-in)
                                @elseif($customerId && ($cur = $allCustomers->firstWhere('id', $customerId)))
                                    {{ $cur->name }} ({{ $cur->code }})
                                @elseif($search)
                                    Cari: "{{ $search }}"
                                @else
                                    Semua Customer
                                @endif
                            </span>
                        </span>
                        <span class="d-flex align-items-center gap-1 flex-shrink-0">
                            @if($customerId || $search || !empty($memberLevel))
                                <span role="button" class="text-muted p-0 border-0 bg-transparent" title="Reset pilihan customer / level" onclick="event.stopPropagation(); resetCustomerSelection();">
                                    <i class="bi bi-x-circle-fill text-secondary"></i>
                                </span>
                            @endif
                            <i class="bi bi-chevron-down text-muted" style="font-size: 0.7rem;"></i>
                        </span>
                    </button>

                    <div class="dropdown-menu p-2 shadow-lg border-0 rounded-3 mt-1" style="width: 340px; max-width: 92vw;">
                        <!-- Live Search Input -->
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" 
                                   id="customerSearchLiveInput" 
                                   class="form-control bg-light border-start-0" 
                                   placeholder="Cari nama, HP, kode, atau level member..." 
                                   autocomplete="off">
                        </div>

                        <!-- List items -->
                        <div class="overflow-y-auto" style="max-height: 290px;" id="customerListItems">
                            <a href="javascript:void(0)" 
                               class="dropdown-item rounded-2 py-1 px-2 d-flex align-items-center justify-content-between customer-item-option {{ !$customerId && !$search && empty($memberLevel) ? 'active bg-primary-subtle text-primary fw-semibold' : '' }}" 
                               data-id="" 
                               data-level=""
                               data-search-text=""
                               data-label="Semua Customer"
                               data-keywords="semua all customer pelanggan">
                                <div><i class="bi bi-people me-1"></i> Semua Customer</div>
                                @if(!$customerId && !$search && empty($memberLevel)) <i class="bi bi-check2 text-primary"></i> @endif
                            </a>

                            <a href="javascript:void(0)" 
                               class="dropdown-item rounded-2 py-1 px-2 d-flex align-items-center justify-content-between customer-item-option {{ ($memberLevel ?? '') === 'all_members' ? 'active bg-primary-subtle text-primary fw-semibold' : '' }}" 
                               data-id="" 
                               data-level="all_members"
                               data-search-text=""
                               data-label="Semua Member Terdaftar"
                               data-keywords="semua member terdaftar all members">
                                <div>
                                    <i class="bi bi-person-badge me-1 text-primary"></i> Semua Member Terdaftar
                                </div>
                                @if(($memberLevel ?? '') === 'all_members') <i class="bi bi-check2 text-primary"></i> @endif
                            </a>

                            <a href="javascript:void(0)" 
                               class="dropdown-item rounded-2 py-1 px-2 d-flex align-items-center justify-content-between customer-item-option {{ ($customerId === 'umum' || $customerId === 'non-member' || ($memberLevel ?? '') === 'umum') ? 'active bg-primary-subtle text-primary fw-semibold' : '' }}" 
                               data-id="umum" 
                               data-level=""
                               data-search-text=""
                               data-label="Pelanggan Umum (Walk-in)"
                               data-keywords="umum non member walk-in walkin non-member">
                                <div>
                                    <i class="bi bi-person me-1"></i> Pelanggan Umum
                                    <span class="badge bg-secondary-subtle text-secondary ms-1" style="font-size: 0.68rem;">Non-Member</span>
                                </div>
                                @if($customerId === 'umum' || $customerId === 'non-member' || ($memberLevel ?? '') === 'umum') <i class="bi bi-check2 text-primary"></i> @endif
                            </a>

                            <div class="px-2 pt-2 pb-1 text-uppercase text-muted fw-bold dropdown-section-header" style="font-size: 0.65rem; letter-spacing: 0.04em;">
                                <i class="bi bi-award-fill me-1"></i> Filter Level Member
                            </div>

                            @foreach($reportLevelsList as $lvl)
                                <a href="javascript:void(0)"
                                   class="dropdown-item rounded-2 py-1 px-2 d-flex align-items-center justify-content-between customer-item-option {{ ($memberLevel ?? '') === $lvl->slug ? 'active bg-primary-subtle text-primary fw-semibold' : '' }}"
                                   data-id=""
                                   data-level="{{ $lvl->slug }}"
                                   data-search-text=""
                                   data-label="Level: {{ $lvl->name }}"
                                   data-keywords="{{ strtolower('level member ' . $lvl->name . ' ' . $lvl->slug) }}">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="bi bi-award text-primary"></i>
                                        <span>Level: <strong>{{ $lvl->name }}</strong></span>
                                    </div>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="badge {{ $lvl->badge_class }}" style="font-size: 0.65rem;">{{ $lvl->name }}</span>
                                        @if(($memberLevel ?? '') === $lvl->slug) <i class="bi bi-check2 text-primary"></i> @endif
                                    </div>
                                </a>
                            @endforeach

                            <hr class="dropdown-divider my-1">
                            <div class="px-2 pt-1 pb-1 text-uppercase text-muted fw-bold dropdown-section-header" style="font-size: 0.65rem; letter-spacing: 0.04em;">
                                <i class="bi bi-person-lines-fill me-1"></i> Pelanggan Spesifik
                            </div>

                            @foreach($allCustomers as $c)
                                <a href="javascript:void(0)" 
                                   class="dropdown-item rounded-2 py-1 px-2 d-flex align-items-center justify-content-between customer-item-option {{ (string)$customerId === (string)$c->id ? 'active bg-primary-subtle text-primary fw-semibold' : '' }}" 
                                   data-id="{{ $c->id }}" 
                                   data-level=""
                                   data-search-text=""
                                   data-label="{{ $c->name }} ({{ $c->code }})"
                                   data-keywords="{{ strtolower($c->name . ' ' . $c->code . ' ' . ($c->phone ?? '') . ' ' . $c->member_level) }}">
                                    <div class="overflow-hidden me-2">
                                        <div class="fw-semibold text-truncate" style="font-size: 0.825rem;">{{ $c->name }}</div>
                                        <div class="text-muted d-flex align-items-center gap-1 font-monospace" style="font-size: 0.72rem;">
                                            <span>{{ $c->code }}</span>
                                            @if($c->phone)
                                                <span>&bull; {{ $c->phone }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    @php
                                        $cLvlObj = $reportLevelsMap->get(strtolower((string) $c->member_level));
                                    @endphp
                                    <span class="badge {{ $cLvlObj ? $cLvlObj->badge_class : (in_array($c->member_level, ['dapur', 'gold']) ? 'bg-warning-subtle text-warning' : ($c->member_level === 'reseller' ? 'bg-info-subtle text-info' : 'bg-primary-subtle text-primary')) }}" style="font-size: 0.65rem; text-transform: capitalize;">
                                        {{ $cLvlObj ? $cLvlObj->name : $c->member_level }}
                                    </span>
                                </a>
                            @endforeach

                            <div class="text-center py-3 text-muted small d-none" id="customerEmptyNotice">
                                <i class="bi bi-search d-block mb-1"></i>
                                Customer / Level tidak ditemukan
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted">Urutkan</label>
                <select name="sort_by" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="total_desc" {{ request('sort_by') == 'total_desc' ? 'selected' : '' }}>Total Belanja Terbanyak</option>
                    <option value="tx_desc" {{ request('sort_by') == 'tx_desc' ? 'selected' : '' }}>Transaksi Terbanyak</option>
                </select>
            </div>
            <div class="col-6 col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary-custom btn-sm w-100" title="Terapkan Filter"><i class="bi bi-filter"></i></button>
                <a href="{{ route('reports.sales-by-customer') }}" class="btn btn-light border btn-sm" title="Reset Filter"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>

    @if($customerId || $search || !empty($memberLevel))
        <div class="mb-3 d-flex flex-wrap align-items-center gap-2 d-print-none">
            <span class="small text-muted">Filter Aktif:</span>
            @if(!empty($memberLevel))
                @php
                    $activeLevelObj = ($memberLevels ?? collect())->firstWhere('slug', $memberLevel);
                    $activeLevelLabel = $memberLevel === 'umum'
                        ? 'Pelanggan Umum (Non-Member)'
                        : ($memberLevel === 'all_members' ? 'Semua Member Terdaftar' : ($activeLevelObj ? $activeLevelObj->name : ucfirst($memberLevel)));
                @endphp
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle d-inline-flex align-items-center gap-1 py-1 px-2">
                    <i class="bi bi-award-fill"></i>
                    Level: {{ $activeLevelLabel }}
                    <a href="{{ route('reports.sales-by-customer', request()->except(['member_level'])) }}" class="text-info-emphasis ms-1 text-decoration-none" title="Hapus filter level member">
                        <i class="bi bi-x-circle-fill"></i>
                    </a>
                </span>
            @endif
            @if($customerId || $search)
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle d-inline-flex align-items-center gap-1 py-1 px-2">
                    <i class="bi bi-person-check-fill"></i>
                    @if($customerId === 'umum' || $customerId === 'non-member')
                        Pelanggan Umum (Walk-in)
                    @elseif($customerId && ($cur = $allCustomers->firstWhere('id', $customerId)))
                        {{ $cur->name }} ({{ $cur->code }})
                    @elseif($search)
                        Pencarian: "{{ $search }}"
                    @endif
                    <a href="{{ route('reports.sales-by-customer', array_merge(request()->except(['customer_id', 'search']))) }}" class="text-primary ms-1 text-decoration-none" title="Hapus filter customer">
                        <i class="bi bi-x-circle-fill"></i>
                    </a>
                </span>
            @endif
        </div>
    @endif

    <!-- Summary KPI Cards (Hanya di Layar Web) -->
    <div class="row g-3 mb-4 d-print-none">
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Total Pelanggan Transaksi</small>
                <h4 class="fw-bold text-dark mb-0">{{ $summary['total_customers_count'] }} Pelanggan</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Total {{ $summary['total_transactions'] }} transaksi nota</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white border-primary">
                <small class="text-primary fw-semibold d-block">Omset Member Terdaftar</small>
                <h4 class="fw-bold text-primary mb-0">Rp {{ number_format($summary['member_spent'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Kontribusi: {{ number_format($summary['member_contribution_percentage'], 1) }}% ({{ $summary['member_transactions'] }} nota)</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Omset Pelanggan Umum</small>
                <h4 class="fw-bold text-dark mb-0">Rp {{ number_format($summary['general_spent'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Dari {{ $summary['general_transactions'] }} nota non-member</small>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card card-custom p-3 bg-white">
                <small class="text-muted d-block">Total Belanja Pelanggan</small>
                <h4 class="fw-bold text-success mb-0">Rp {{ number_format($summary['total_spent'], 0, ',', '.') }}</h4>
                <small class="text-muted" style="font-size: 0.75rem;">Gabungan member dan umum</small>
            </div>
        </div>
    </div>

    <!-- Ringkasan Format Tabel Cetak (Khusus Print) -->
    <div class="d-none d-print-block mb-2">
        <table>
            <thead>
                <tr>
                    <th style="width: 25%;">Total Pelanggan Belanja</th>
                    <th style="width: 25%;">Omset Member Terdaftar</th>
                    <th style="width: 25%;">Omset Pelanggan Umum</th>
                    <th style="width: 25%;">Total Belanja Keseluruhan</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="fw-bold">{{ $summary['total_customers_count'] }} Pelanggan</td>
                    <td class="fw-bold text-primary">Rp {{ number_format($summary['member_spent'], 0, ',', '.') }} ({{ number_format($summary['member_contribution_percentage'], 1) }}%)</td>
                    <td class="fw-bold">Rp {{ number_format($summary['general_spent'], 0, ',', '.') }}</td>
                    <td class="fw-bold text-success">Rp {{ number_format($summary['total_spent'], 0, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Customers Sales Table -->
    <div class="card card-custom">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 5%;" class="text-center">#</th>
                        <th style="width: 22%;">Nama Pelanggan</th>
                        <th style="width: 14%;">Kontak / HP</th>
                        <th style="width: 12%;" class="text-center">Level Member</th>
                        <th style="width: 11%;" class="text-center">Frekuensi</th>
                        <th style="width: 12%;" class="text-end">Retur (-)</th>
                        <th style="width: 14%;" class="text-end">Total Belanja Bersih</th>
                        <th style="width: 12%;" class="text-end">Rata-rata / Nota</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($customers as $idx => $c)
                        @php
                            $custKey = $c->customer_id ? (string) $c->customer_id : 'umum';
                        @endphp
                        <tr>
                            <td class="text-center">{{ $idx + 1 }}</td>
                            <td>
                                <button
                                    type="button"
                                    class="btn btn-link p-0 text-start text-decoration-none fw-bold text-primary d-print-none"
                                    data-customer-key="{{ $custKey }}"
                                    data-customer-name="{{ $c->customer_name }}"
                                    data-customer-code="{{ $c->is_member ? $c->customer_code : '' }}"
                                    data-customer-phone="{{ $c->customer_phone !== '-' ? $c->customer_phone : '' }}"
                                    data-customer-level="{{ $c->member_level_name ?? ($c->is_member ? 'Member' : 'Umum') }}"
                                    onclick="openCustomerSalesModal(this)"
                                    title="Klik untuk melihat detail penjualan {{ $c->customer_name }}"
                                >
                                    <span class="text-decoration-underline">{{ $c->customer_name }}</span>
                                    <i class="bi bi-box-arrow-up-right ms-1" style="font-size: 0.72rem;"></i>
                                    @if($c->is_member)
                                        <div class="small text-muted font-monospace fw-normal">ID: {{ $c->customer_code }}</div>
                                    @endif
                                </button>
                                <div class="d-none d-print-block">
                                    <div class="fw-bold text-dark">{{ $c->customer_name }}</div>
                                    @if($c->is_member)
                                        <small class="text-muted font-monospace">ID: {{ $c->customer_code }}</small>
                                    @endif
                                </div>
                            </td>
                            <td>{{ $c->customer_phone }}</td>
                            <td class="text-center">
                                <span class="badge {{ $c->member_level_badge ?? ($c->is_member ? 'bg-primary-subtle text-primary' : 'bg-secondary-subtle text-secondary') }} fw-semibold">
                                    {{ $c->member_level_name ?? ($c->is_member ? 'Member' : 'Umum') }}
                                </span>
                            </td>
                            <td class="text-center fw-semibold">{{ $c->total_transactions }} Kali</td>
                            <td class="text-end text-danger">{{ ($c->total_returns ?? 0) > 0 ? '-Rp ' . number_format($c->total_returns, 0, ',', '.') : '-' }}</td>
                            <td class="text-end fw-bold text-dark">Rp {{ number_format($c->total_spent, 0, ',', '.') }}</td>
                            <td class="text-end text-muted">Rp {{ number_format($c->avg_per_transaction, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">Belum ada riwayat transaksi pelanggan pada rentang periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="4" class="text-end">TOTAL KESELURUHAN OMSET PELANGGAN:</td>
                        <td class="text-center">{{ number_format($summary['total_transactions'], 0, ',', '.') }} Transaksi</td>
                        <td class="text-end text-danger">-Rp {{ number_format($summary['total_returns'] ?? 0, 0, ',', '.') }}</td>
                        <td class="text-end text-primary">Rp {{ number_format($summary['total_spent'], 0, ',', '.') }}</td>
                        <td class="text-end">-</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Signature Block (Khusus Print) -->
    <div class="d-none d-print-block mt-4">
        <table style="width: 100%; border: none;">
            <tr style="border: none;">
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Disiapkan Oleh,</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">{{ auth()->user()->name }}</p>
                    <small style="color: #666;">Bagian Kasir / Pelayanan</small>
                </td>
                <td style="width: 50%; border: none; text-align: center; padding-top: 20px;">
                    <p style="margin-bottom: 50px;">Mengetahui & Menyetujui,</p>
                    <p class="fw-bold mb-0" style="text-decoration: underline;">( .................................................. )</p>
                    <small style="color: #666;">Owner / Manajer Toko</small>
                </td>
            </tr>
        </table>
    </div>
</div>

<!-- Modal Detail Penjualan per Customer -->
<div class="modal fade d-print-none" id="customerSalesModal" tabindex="-1" aria-labelledby="customerSalesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom flex-wrap gap-2">
                <div class="me-auto">
                    <h6 class="modal-title fw-bold mb-0" id="customerSalesModalLabel">
                        <i class="bi bi-person-lines-fill text-primary me-1"></i> Detail Penjualan Pelanggan
                    </h6>
                    <small class="text-muted" id="customerSalesModalSub">Rincian transaksi penjualan pelanggan pada periode terpilih</small>
                </div>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <a href="#" id="btnExportCustomerDetailExcel" class="btn btn-sm btn-outline-success rounded-pill px-3 text-nowrap">
                        <i class="bi bi-file-earmark-excel me-1"></i> Excel
                    </a>
                    <a href="#" id="btnExportCustomerDetailPdf" class="btn btn-sm btn-outline-danger rounded-pill px-3 text-nowrap">
                        <i class="bi bi-file-earmark-pdf me-1"></i> PDF
                    </a>
                    <button type="button" class="btn-close m-0 ms-1" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-top mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 40px;" class="text-center">#</th>
                                <th style="width: 190px;">Tanggal &amp; No. Nota</th>
                                <th>Barang yang Dibeli</th>
                                <th style="width: 130px;" class="text-center">Metode / Status</th>
                                <th style="width: 145px;" class="text-end">Nominal</th>
                            </tr>
                        </thead>
                        <tbody id="customerSalesModalBody">
                            <!-- Diisi via JS -->
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="4" class="text-end">TOTAL BELANJA BERSIH PELANGGAN:</td>
                                <td class="text-end text-primary" id="customerSalesModalTotal">Rp0</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

@php
    $canViewSalesCustomer = auth()->user()->hasPermission('sales.view') || auth()->user()->hasPermission('pos.access');
    $salesByCustomerPayload = [];

    foreach (($salesByCustomer ?? []) as $cKey => $saleList) {
        $salesByCustomerPayload[(string) $cKey] = collect($saleList)->map(function ($sale) use ($canViewSalesCustomer) {
            $returnedAmount = (float) $sale->returns->where('refund_method', '!=', 'none')->sum('total_refund');
            $grossTotal = (float) $sale->grand_total;
            $netTotal = max(0.0, $grossTotal - $returnedAmount);

            $items = $sale->details->map(function ($d) {
                $unit = $d->product?->unit?->short_name ?? $d->product?->unit?->name ?? 'pcs';
                return [
                    'name' => $d->product_name,
                    'qty' => (float) $d->qty,
                    'unit' => $unit,
                    'price' => (float) $d->selling_price,
                    'discount' => (float) $d->discount_amount,
                    'subtotal' => (float) $d->subtotal,
                ];
            })->values()->all();

            return [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'date_label' => $sale->transaction_date ? $sale->transaction_date->translatedFormat('d M Y, H:i') : '-',
                'sale_url' => $canViewSalesCustomer ? route('sales.show', ['sale' => $sale->id], false) : null,
                'cashier_name' => $sale->user?->name ?? 'Admin',
                'payment_method' => strtoupper((string) ($sale->payment_method ?? 'cash')),
                'payment_status' => strtolower((string) ($sale->payment_status ?? 'paid')),
                'discount_amount' => (float) $sale->discount_amount,
                'voucher_code' => $sale->voucher_code ?? '',
                'voucher_discount' => (float) $sale->voucher_discount,
                'shipping_cost' => (float) $sale->shipping_cost,
                'tax_amount' => (float) $sale->tax_amount,
                'gross_total' => $grossTotal,
                'returned_amount' => $returnedAmount,
                'net_total' => $netTotal,
                'items' => $items,
            ];
        })->values()->all();
    }
@endphp
@endsection

@push('scripts')
<script>
const customerSalesMap = @json($salesByCustomerPayload);

function escapeCustReportHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

function formatCustReportRupiah(val) {
    return 'Rp' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
}

function formatCustReportQty(val) {
    const num = Number(val) || 0;
    if (Number.isInteger(num)) {
        return new Intl.NumberFormat('id-ID').format(num);
    }
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 3 }).format(num);
}

function getCustReportPaymentStatusBadge(status) {
    if (status === 'paid') {
        return '<span class="badge bg-success-subtle text-success border border-success-subtle">Lunas</span>';
    }
    if (status === 'partial') {
        return '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Sebagian</span>';
    }
    return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Belum Lunas</span>';
}

function openCustomerSalesModal(btn) {
    const custKey = btn.getAttribute('data-customer-key');
    const custName = btn.getAttribute('data-customer-name') || 'Pelanggan';
    const custCode = btn.getAttribute('data-customer-code') || '';
    const custPhone = btn.getAttribute('data-customer-phone') || '';
    const custLevel = btn.getAttribute('data-customer-level') || '';
    const rows = customerSalesMap[custKey] || [];

    document.getElementById('customerSalesModalLabel').innerHTML =
        `<i class="bi bi-person-lines-fill text-primary me-1"></i> Detail Penjualan — ${escapeCustReportHtml(custName)}`;

    const subParts = [`${rows.length} transaksi selesai`];
    if (custLevel) subParts.push(`Level: ${custLevel}`);
    if (custCode) subParts.push(`ID: ${custCode}`);
    if (custPhone) subParts.push(`HP: ${custPhone}`);
    document.getElementById('customerSalesModalSub').textContent = subParts.join(' • ');

    const tbody = document.getElementById('customerSalesModalBody');
    const totalEl = document.getElementById('customerSalesModalTotal');

    if (rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Tidak ada detail transaksi untuk pelanggan ini pada periode terpilih.</td></tr>';
        totalEl.textContent = 'Rp0';
    } else {
        let grandTotal = 0;
        tbody.innerHTML = rows.map((sale, idx) => {
            grandTotal += Number(sale.net_total) || 0;

            const invoiceHtml = sale.sale_url
                ? `<a href="${escapeCustReportHtml(sale.sale_url)}" class="fw-semibold font-monospace text-decoration-none">${escapeCustReportHtml(sale.invoice_number)}</a>`
                : `<span class="fw-semibold font-monospace text-dark">${escapeCustReportHtml(sale.invoice_number)}</span>`;

            const itemsListHtml = (sale.items || []).map(item => {
                const discText = item.discount > 0
                    ? ` <span class="text-danger">(diskon -${formatCustReportRupiah(item.discount)})</span>`
                    : '';
                return `
                    <li class="mb-1">
                        <span class="fw-semibold text-dark">${escapeCustReportHtml(item.name)}</span>
                        <span class="text-muted">(${formatCustReportQty(item.qty)} ${escapeCustReportHtml(item.unit)} &times; ${formatCustReportRupiah(item.price)})</span>${discText}
                        <span class="fw-semibold text-nowrap float-end ms-2">${formatCustReportRupiah(item.subtotal)}</span>
                    </li>
                `;
            }).join('');

            const extras = [];
            if (sale.discount_amount > 0) {
                extras.push(`<span class="text-danger">Diskon Nota: -${formatCustReportRupiah(sale.discount_amount)}</span>`);
            }
            if (sale.voucher_discount > 0) {
                const vCode = sale.voucher_code ? ` (${escapeCustReportHtml(sale.voucher_code)})` : '';
                extras.push(`<span class="text-success">Voucher${vCode}: -${formatCustReportRupiah(sale.voucher_discount)}</span>`);
            }
            if (sale.shipping_cost > 0) {
                extras.push(`<span class="text-info">Ongkir: +${formatCustReportRupiah(sale.shipping_cost)}</span>`);
            }
            if (sale.tax_amount > 0) {
                extras.push(`<span class="text-muted">PPN: ${formatCustReportRupiah(sale.tax_amount)}</span>`);
            }
            const extrasHtml = extras.length > 0
                ? `<div class="mt-1 pt-1 border-top d-flex flex-wrap gap-2" style="font-size: 0.72rem;">${extras.join(' &bull; ')}</div>`
                : '';

            const nominalHtml = sale.returned_amount > 0
                ? `
                    <div class="fw-bold text-primary text-nowrap">${formatCustReportRupiah(sale.net_total)}</div>
                    <div class="text-muted text-decoration-line-through text-nowrap" style="font-size: 0.72rem;">${formatCustReportRupiah(sale.gross_total)}</div>
                    <div class="text-danger text-nowrap" style="font-size: 0.72rem;">Retur -${formatCustReportRupiah(sale.returned_amount)}</div>
                `
                : `<div class="fw-bold text-primary text-nowrap">${formatCustReportRupiah(sale.net_total)}</div>`;

            return `
                <tr>
                    <td class="text-center text-muted">${idx + 1}</td>
                    <td>
                        <div>${invoiceHtml}</div>
                        <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-calendar3 me-1"></i>${escapeCustReportHtml(sale.date_label)}</div>
                        <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-person me-1"></i>${escapeCustReportHtml(sale.cashier_name)}</div>
                    </td>
                    <td>
                        ${itemsListHtml ? `<ul class="list-unstyled mb-0 pe-1">${itemsListHtml}</ul>` : '<span class="text-muted">-</span>'}
                        ${extrasHtml}
                    </td>
                    <td class="text-center">
                        <div><span class="badge bg-light text-dark border">${escapeCustReportHtml(sale.payment_method)}</span></div>
                        <div class="mt-1">${getCustReportPaymentStatusBadge(sale.payment_status)}</div>
                    </td>
                    <td class="text-end">${nominalHtml}</td>
                </tr>
            `;
        }).join('');

        totalEl.textContent = formatCustReportRupiah(grandTotal);
    }

    const baseExportUrl = @json(route('reports.sales-by-customer.detail.export', [], false));
    const exportStart = @json($start->format('Y-m-d'));
    const exportEnd = @json($end->format('Y-m-d'));
    const excelBtn = document.getElementById('btnExportCustomerDetailExcel');
    const pdfBtn = document.getElementById('btnExportCustomerDetailPdf');
    if (excelBtn && pdfBtn) {
        const qs = new URLSearchParams({
            customer_key: custKey,
            period: 'custom',
            start_date: exportStart,
            end_date: exportEnd,
        });
        excelBtn.href = `${baseExportUrl}?${qs.toString()}&format=excel`;
        pdfBtn.href = `${baseExportUrl}?${qs.toString()}&format=pdf`;
        excelBtn.classList.toggle('disabled', rows.length === 0);
        pdfBtn.classList.toggle('disabled', rows.length === 0);
    }

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('customerSalesModal'));
    modal.show();
}

document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('customerSearchLiveInput');
    const optionsList = document.getElementById('customerListItems');
    const options = optionsList ? optionsList.querySelectorAll('.customer-item-option') : [];
    const emptyNotice = document.getElementById('customerEmptyNotice');
    const hiddenCustomerId = document.getElementById('filterCustomerId');
    const hiddenMemberLevel = document.getElementById('filterMemberLevel');
    const hiddenSearchInput = document.getElementById('filterSearchInput');
    const labelSpan = document.getElementById('customerDropdownSelectedLabel');
    const filterForm = document.getElementById('filterCustomerForm');
    const dropdownEl = document.getElementById('customerSearchableDropdown');

    // Auto-focus search input when dropdown opens
    if (dropdownEl && searchInput) {
        dropdownEl.addEventListener('shown.bs.dropdown', function () {
            searchInput.focus();
            searchInput.value = '';
            filterCustomerOptions('');
        });
    }

    // Live search filter inside dropdown
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            filterCustomerOptions(this.value.toLowerCase().trim());
        });

        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const visibleOptions = Array.from(options).filter(opt => !opt.classList.contains('d-none'));
                if (visibleOptions.length > 0) {
                    visibleOptions[0].click();
                } else if (searchInput.value.trim() !== '') {
                    // Search by custom keyword
                    if (hiddenCustomerId) hiddenCustomerId.value = '';
                    if (hiddenMemberLevel) hiddenMemberLevel.value = '';
                    if (hiddenSearchInput) hiddenSearchInput.value = searchInput.value.trim();
                    filterForm.submit();
                }
            }
        });
    }

    function filterCustomerOptions(keyword) {
        let visibleCount = 0;
        options.forEach(function (opt) {
            const match = !keyword || (opt.getAttribute('data-keywords') || '').toLowerCase().includes(keyword);
            if (match) {
                opt.classList.remove('d-none');
                visibleCount++;
            } else {
                opt.classList.add('d-none');
            }
        });
        if (emptyNotice) {
            if (visibleCount === 0) {
                emptyNotice.classList.remove('d-none');
            } else {
                emptyNotice.classList.add('d-none');
            }
        }
    }

    // Option click handler
    options.forEach(function (opt) {
        opt.addEventListener('click', function () {
            const id = this.getAttribute('data-id') || '';
            const level = this.getAttribute('data-level') || '';
            const label = this.getAttribute('data-label') || 'Semua Customer';
            if (hiddenCustomerId) hiddenCustomerId.value = id;
            if (hiddenMemberLevel) hiddenMemberLevel.value = level;
            if (hiddenSearchInput) hiddenSearchInput.value = '';
            if (labelSpan) labelSpan.textContent = label;

            if (filterForm) {
                filterForm.submit();
            }
        });
    });

    window.resetCustomerSelection = function () {
        if (hiddenCustomerId) hiddenCustomerId.value = '';
        if (hiddenMemberLevel) hiddenMemberLevel.value = '';
        if (hiddenSearchInput) hiddenSearchInput.value = '';
        if (filterForm) filterForm.submit();
    };
});
</script>
@endpush
