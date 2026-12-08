@extends('layouts.app')

@section('title', 'Buat Transfer Stok Antar Cabang')

@section('content')
<div class="container-fluid px-0" style="max-width: 1000px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Buat Transfer Stok Antar Cabang</h4>
            <p class="text-muted small mb-0">Stok di cabang asal akan otomatis dikurangi dan ditambahkan ke produk di cabang tujuan</p>
        </div>
        <a href="{{ route('stock-transfers.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    @if($branches->count() < 2)
        <div class="alert alert-warning border-0 shadow-sm rounded-3">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            Anda membutuhkan minimal <strong>2 cabang aktif</strong> untuk melakukan transfer stok antar cabang.
            @if(auth()->user()->hasPermission('branches.manage'))
                <a href="{{ route('branches.index') }}" class="fw-bold ms-1">Tambah Cabang di sini</a>.
            @endif
        </div>
    @else
        <form action="{{ route('stock-transfers.store') }}" method="POST">
            @csrf

            <div class="card card-custom p-4 mb-4">
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">Dari Cabang Asal <span class="text-danger">*</span></label>
                        @if($canSelectFromBranch)
                            <select name="from_branch_id" id="fromBranchSelect" class="form-select" required onchange="loadSourceBranchProducts(this.value)">
                                @foreach($branches as $br)
                                    <option value="{{ $br->id }}" {{ old('from_branch_id', $defaultFromBranchId) == $br->id ? 'selected' : '' }}>
                                        {{ $br->code }} - {{ $br->name }}
                                    </option>
                                @endforeach
                            </select>
                        @else
                            <input type="hidden" name="from_branch_id" value="{{ $defaultFromBranchId }}">
                            @php $myBranch = $branches->firstWhere('id', $defaultFromBranchId); @endphp
                            <input type="text" class="form-control bg-light fw-semibold" value="{{ $myBranch?->code }} - {{ $myBranch?->name }}" readonly>
                        @endif
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">Ke Cabang Tujuan <span class="text-danger">*</span></label>
                        <select name="to_branch_id" id="toBranchSelect" class="form-select" required>
                            <option value="">-- Pilih Cabang Tujuan --</option>
                            @foreach($branches as $br)
                                <option value="{{ $br->id }}" {{ old('to_branch_id') == $br->id ? 'selected' : '' }}>
                                    {{ $br->code }} - {{ $br->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small fw-semibold">Tanggal Transfer <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="transfer_date" class="form-control" value="{{ old('transfer_date', now()->format('Y-m-d\TH:i')) }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Catatan / No. Surat Jalan</label>
                        <input type="text" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="Contoh: Kirim stok tambahan untuk akhir pekan...">
                    </div>
                </div>
            </div>

            <div class="card card-custom p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h6 class="fw-bold mb-0"><i class="bi bi-boxes text-primary me-2"></i> Daftar Produk yang Ditransfer</h6>
                        <small class="text-muted">Jika produk belum terdaftar di cabang tujuan, sistem otomatis membuatnya di cabang tujuan</small>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3" onclick="addTransferRow()">
                        <i class="bi bi-plus-circle me-1"></i> Tambah Baris
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light small">
                            <tr>
                                <th>Produk (Dari Cabang Asal)</th>
                                <th class="text-center" style="width: 120px;">Stok Tersedia</th>
                                <th class="text-center" style="width: 130px;">Qty Transfer</th>
                                <th style="width: 220px;">Catatan Item</th>
                                <th class="text-center" style="width: 55px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="transferItemsBody">
                            <!-- Diisi via JS -->
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                    <a href="{{ route('stock-transfers.index') }}" class="btn btn-light rounded-pill px-4">Batal</a>
                    <button type="submit" class="btn btn-primary-custom px-4 shadow-sm" onclick="return confirm('Konfirmasi transfer stok antar cabang ini?')">
                        <i class="bi bi-check2-circle me-1"></i> Proses Transfer Stok
                    </button>
                </div>
            </div>
        </form>

        @push('scripts')
        <script>
            let transferProducts = @json($sourceProductsData);
            let transferRowIdx = 0;

            function buildProductOptionsHtml() {
                let html = '<option value="">Pilih Produk...</option>';
                transferProducts.forEach(p => {
                    html += `<option value="${p.id}" data-stock="${p.stock}" data-unit="${p.unit}">${p.name} (SKU: ${p.sku}) - Stok: ${p.stock} ${p.unit}</option>`;
                });
                return html;
            }

            function addTransferRow() {
                const tbody = document.getElementById('transferItemsBody');
                const idx = transferRowIdx++;
                const tr = document.createElement('tr');
                tr.className = 'transfer-row';
                tr.innerHTML = `
                    <td>
                        <select name="items[${idx}][product_id]" class="form-select form-select-sm trf-prod-select" required onchange="onTrfProductChange(this)">
                            ${buildProductOptionsHtml()}
                        </select>
                    </td>
                    <td class="text-center">
                        <span class="badge bg-light text-dark border trf-stock-badge">0</span>
                    </td>
                    <td>
                        <input type="number" name="items[${idx}][qty]" class="form-control form-control-sm text-center fw-bold trf-qty-input" min="0.001" step="any" value="1" required>
                    </td>
                    <td>
                        <input type="text" name="items[${idx}][notes]" class="form-control form-control-sm" placeholder="Opsional...">
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-light btn-sm text-danger border" onclick="removeTransferRow(this)">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                `;
                tbody.appendChild(tr);
            }

            function removeTransferRow(btn) {
                const rows = document.querySelectorAll('.transfer-row');
                if (rows.length > 1) {
                    btn.closest('tr').remove();
                } else {
                    alert('Minimal harus ada 1 baris produk.');
                }
            }

            function onTrfProductChange(select) {
                const tr = select.closest('tr');
                const opt = select.options[select.selectedIndex];
                const stock = opt && opt.value ? parseFloat(opt.getAttribute('data-stock') || '0') : 0;
                const unit = opt && opt.value ? (opt.getAttribute('data-unit') || 'pcs') : 'pcs';

                tr.querySelector('.trf-stock-badge').innerText = stock + ' ' + unit;
                const qtyInp = tr.querySelector('.trf-qty-input');
                qtyInp.max = stock;
                if (parseFloat(qtyInp.value) > stock) {
                    qtyInp.value = stock;
                }
            }

            function loadSourceBranchProducts(branchId) {
                if (!branchId) return;
                fetch(`{{ url('/stock-transfers/branch-products') }}/${branchId}`, {
                    headers: { 'Accept': 'application/json' }
                })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        transferProducts = res.data || [];
                        document.getElementById('transferItemsBody').innerHTML = '';
                        addTransferRow();
                    }
                });
            }

            document.addEventListener('DOMContentLoaded', function () {
                addTransferRow();
            });
        </script>
        @endpush
    @endif
</div>
@endsection

