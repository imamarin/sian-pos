@extends('layouts.app')

@section('title', 'Input Stok Opname Baru')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Input Stok Opname Baru</h4>
            <p class="text-muted small mb-0">Hitung fisik persediaan barang dan sesuaikan selisih secara otomatis</p>
        </div>
        <a href="{{ route('stock-opnames.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    <form action="{{ route('stock-opnames.store') }}" method="POST">
        @csrf

        <div class="card card-custom p-4 mb-4">
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Tanggal Pemeriksaan Fisik <span class="text-danger">*</span></label>
                    <input type="date" name="opname_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="col-12 col-md-8">
                    <label class="form-label small fw-semibold">Catatan / Alasan Opname</label>
                    <input type="text" name="notes" class="form-control" placeholder="Contoh: Stok opname berkala akhir bulan...">
                </div>
            </div>
        </div>

        @php
            $opnameCategories = $products->pluck('category')->filter()->unique('id')->sortBy('name')->values();
        @endphp

        <div class="card card-custom p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-list-check text-primary me-2"></i> Daftar Produk &amp; Hasil Perhitungan Fisik</h6>
                    <small class="text-muted">
                        Seluruh produk aktif di cabang ini otomatis ditampilkan (<strong id="opnameTotalCount">{{ $products->count() }}</strong> produk &bull;
                        <strong class="text-danger" id="opnameDiffCount">0</strong> berselisih)
                    </small>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill" data-bs-toggle="modal" data-bs-target="#manageReasonsModal" onclick="renderManageReasonsList()">
                        <i class="bi bi-tags me-1"></i> Kelola Pilihan Alasan
                    </button>
                </div>
            </div>

            <!-- Bar Pencarian & Filter Cepat Produk -->
            <div class="row g-2 align-items-center mb-3 bg-light p-2 rounded-3 border">
                <div class="col-12 col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                        <input type="text" id="opnameProductSearch" class="form-control border-start-0" placeholder="Cari nama produk atau SKU..." oninput="filterOpnameRows()">
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <select id="opnameCategoryFilter" class="form-select form-select-sm" onchange="filterOpnameRows()">
                        <option value="">Semua Kategori</option>
                        @foreach($opnameCategories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="opnameOnlyDiffToggle" onchange="filterOpnameRows()">
                        <label class="form-check-label small fw-semibold" for="opnameOnlyDiffToggle">Hanya yang berselisih</label>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle" id="opnameTable">
                    <thead class="table-light small">
                        <tr>
                            <th style="width: 45px;" class="text-center">#</th>
                            <th style="min-width: 240px;">Produk</th>
                            <th style="width: 110px;" class="text-center">Stok Sistem</th>
                            <th style="width: 145px;" class="text-center">Stok Fisik Nyata <span class="text-danger">*</span></th>
                            <th style="width: 100px;" class="text-center">Selisih</th>
                            <th style="width: 110px;" class="text-center">% Selisih</th>
                            <th style="min-width: 245px;">Keterangan / Alasan Selisih</th>
                            <th style="width: 55px;" class="text-center">Reset</th>
                        </tr>
                    </thead>
                    <tbody id="opnameBody">
                        @forelse($products as $idx => $p)
                            @php
                                $stockRaw = rtrim(rtrim(number_format((float) $p->stock, 3, '.', ''), '0'), '.');
                                if ($stockRaw === '' || $stockRaw === '-0') {
                                    $stockRaw = '0';
                                }
                                $stockFmt = rtrim(rtrim(number_format((float) $p->stock, 3, ',', '.'), '0'), ',');
                                if ($stockFmt === '' || $stockFmt === '-0') {
                                    $stockFmt = '0';
                                }
                                $oldPhys = old("items.{$idx}.physical_stock", $stockRaw);
                                $oldNote = old("items.{$idx}.notes", '');
                                $unitShort = $p->unit?->short_name ?? 'pcs';
                            @endphp
                            <tr class="opname-row"
                                data-search="{{ strtolower($p->name . ' ' . $p->sku . ' ' . ($p->category?->name ?? '')) }}"
                                data-category-id="{{ $p->category_id ?? '' }}"
                                data-has-diff="0">
                                <td class="text-center text-muted small">{{ $idx + 1 }}</td>
                                <td>
                                    <input type="hidden" name="items[{{ $idx }}][product_id]" value="{{ $p->id }}">
                                    <div class="fw-semibold text-dark small">{{ $p->name }}</div>
                                    <div class="text-muted" style="font-size: 0.72rem;">
                                        <span class="font-monospace">{{ $p->sku }}</span>
                                        @if($p->category)
                                            &bull; {{ $p->category->name }}
                                        @endif
                                    </div>
                                </td>
                                <td class="text-center">
                                    <span class="fw-bold system-stock-text" data-stock="{{ $stockRaw }}">{{ $stockFmt }}</span>
                                    <div class="text-muted" style="font-size: 0.7rem;">{{ $unitShort }}</div>
                                </td>
                                <td>
                                    <div class="input-group input-group-sm">
                                        <input type="number"
                                               name="items[{{ $idx }}][physical_stock]"
                                               class="form-control text-center fw-bold physical-input"
                                               value="{{ $oldPhys }}"
                                               min="0"
                                               step="any"
                                               inputmode="decimal"
                                               required
                                               oninput="calcRowDiff(this.closest('tr'))">
                                        <span class="input-group-text bg-light" style="font-size: 0.72rem;">{{ $unitShort }}</span>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <span class="fw-bold diff-badge badge bg-secondary">0</span>
                                </td>
                                <td class="text-center">
                                    <span class="fw-bold diff-pct-badge badge bg-secondary-subtle text-secondary border border-secondary-subtle">0%</span>
                                </td>
                                <td>
                                    <div class="input-group input-group-sm">
                                        <select name="items[{{ $idx }}][notes]" class="form-select form-select-sm reason-select" data-prev-value="{{ $oldNote }}" onchange="handleReasonChange(this)">
                                            <option value="">-- Pilih Alasan (Opsional) --</option>
                                            @foreach($reasons as $r)
                                                <option value="{{ $r->name }}" {{ $oldNote === $r->name ? 'selected' : '' }}>{{ $r->name }}</option>
                                            @endforeach
                                            <option value="__add_new__">+ Tambah Pilihan Baru...</option>
                                        </select>
                                        <button type="button" class="btn btn-outline-primary" title="Tambah pilihan alasan baru" onclick="openAddReasonModal(this.previousElementSibling)">
                                            <i class="bi bi-plus-lg"></i>
                                        </button>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-light btn-sm text-secondary border" title="Samakan kembali dengan stok sistem" onclick="resetRowToSystem(this)">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    Belum ada data produk di cabang ini untuk dilakukan stok opname.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <a href="{{ route('stock-opnames.index') }}" class="btn btn-light rounded-pill px-4">Batal</a>
                <button type="submit" class="btn btn-primary-custom px-4 shadow-sm" {{ $products->isEmpty() ? 'disabled' : '' }} onclick="return confirm('Apakah Anda yakin data fisik sudah benar? Sistem akan menyesuaikan stok produk secara otomatis.')">
                    <i class="bi bi-check2-all me-1"></i> Simpan &amp; Sesuaikan Stok Sistem
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Modal: Tambah Pilihan Alasan Baru -->
<div class="modal fade" id="addReasonModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold"><i class="bi bi-plus-circle text-primary me-1"></i> Tambah Alasan Opname</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label for="newReasonNameInput" class="form-label small fw-semibold">Nama Keterangan / Alasan <span class="text-danger">*</span></label>
                <input type="text" id="newReasonNameInput" class="form-control" maxlength="150" placeholder="Contoh: Pecah saat bongkar muat" onkeydown="if(event.key==='Enter'){event.preventDefault();saveNewReason();}">
                <div id="addReasonError" class="text-danger small mt-1 d-none"></div>
                <div class="form-text small">Pilihan baru akan tersimpan permanen dan langsung tersedia di semua baris.</div>
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-sm btn-primary-custom rounded-pill px-3" id="btnSaveNewReason" onclick="saveNewReason()">
                    <i class="bi bi-check2 me-1"></i> Simpan Pilihan
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Kelola Daftar Pilihan Alasan -->
<div class="modal fade" id="manageReasonsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <h6 class="modal-title fw-bold"><i class="bi bi-tags text-primary me-1"></i> Kelola Pilihan Alasan Stok Opname</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="input-group input-group-sm mb-3">
                    <input type="text" id="manageNewReasonInput" class="form-control" maxlength="150" placeholder="Ketik pilihan alasan baru..." onkeydown="if(event.key==='Enter'){event.preventDefault();addReasonFromManager();}">
                    <button type="button" class="btn btn-primary" id="btnManageAddReason" onclick="addReasonFromManager()">
                        <i class="bi bi-plus-lg me-1"></i> Tambah
                    </button>
                </div>
                <div id="manageReasonAlert" class="alert py-2 px-3 small d-none mb-2"></div>
                <ul class="list-group list-group-flush border rounded-3" id="manageReasonsList" style="max-height: 300px; overflow-y: auto;">
                    <!-- Diisi via JS -->
                </ul>
            </div>
            <div class="modal-footer border-top py-2">
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    let opnameReasons = @json($reasonsData);
    let activeReasonSelect = null;
    let reasonSavedInModal = false;

    const reasonStoreUrl = @json(route('stock-opname-reasons.store', [], false));
    const reasonDeleteBaseUrl = '/stock-opname-reasons';
    const opnameIndexUrl = @json(route('stock-opnames.index', [], false));
    const csrfToken = @json(csrf_token());

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text ?? '';
        return div.innerHTML;
    }

    function buildReasonOptionsHtml(selectedValue = '') {
        let html = '<option value="">-- Pilih Alasan (Opsional) --</option>';
        opnameReasons.forEach(r => {
            const safeName = escapeHtml(r.name);
            const isSelected = selectedValue === r.name ? ' selected' : '';
            html += `<option value="${safeName}"${isSelected}>${safeName}</option>`;
        });
        html += '<option value="__add_new__">+ Tambah Pilihan Baru...</option>';
        return html;
    }

    let editingReasonId = null;

    function syncAllReasonSelects(targetSelect = null, newValueForTarget = null, renamedFrom = null, renamedTo = null) {
        document.querySelectorAll('.reason-select').forEach(select => {
            let currentVal = select.value;
            if (targetSelect && select === targetSelect && newValueForTarget !== null) {
                currentVal = newValueForTarget;
            } else if (renamedFrom !== null && renamedTo !== null && currentVal === renamedFrom) {
                currentVal = renamedTo;
            } else if (currentVal === '__add_new__') {
                currentVal = select.dataset.prevValue || '';
            }
            const existsInList = opnameReasons.some(r => r.name === currentVal);
            const finalVal = existsInList ? currentVal : '';
            select.innerHTML = buildReasonOptionsHtml(finalVal);
            select.value = finalVal;
            select.dataset.prevValue = finalVal;
        });
    }

    function handleReasonChange(select) {
        if (select.value === '__add_new__') {
            openAddReasonModal(select);
        } else {
            select.dataset.prevValue = select.value;
        }
    }

    function openAddReasonModal(selectEl) {
        activeReasonSelect = selectEl;
        reasonSavedInModal = false;
        const input = document.getElementById('newReasonNameInput');
        const errBox = document.getElementById('addReasonError');
        input.value = '';
        errBox.classList.add('d-none');
        errBox.textContent = '';

        const modalEl = document.getElementById('addReasonModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        setTimeout(() => input.focus(), 200);
    }

    document.addEventListener('DOMContentLoaded', function () {
        const addModalEl = document.getElementById('addReasonModal');
        if (addModalEl) {
            addModalEl.addEventListener('hidden.bs.modal', function () {
                if (!reasonSavedInModal && activeReasonSelect && activeReasonSelect.value === '__add_new__') {
                    activeReasonSelect.value = activeReasonSelect.dataset.prevValue || '';
                }
                activeReasonSelect = null;
            });
        }
    });

    async function persistReason(name) {
        const response = await fetch(reasonStoreUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({ name })
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
            const firstErr = data.errors?.name?.[0] || data.message || 'Gagal menyimpan pilihan alasan.';
            throw new Error(firstErr);
        }
        if (!opnameReasons.some(r => r.id === data.data.id)) {
            opnameReasons.push(data.data);
            opnameReasons.sort((a, b) => a.name.localeCompare(b.name, 'id'));
        }
        return data;
    }

    async function saveNewReason() {
        const input = document.getElementById('newReasonNameInput');
        const errBox = document.getElementById('addReasonError');
        const btn = document.getElementById('btnSaveNewReason');
        const name = input.value.trim();

        errBox.classList.add('d-none');
        if (!name) {
            errBox.textContent = 'Nama keterangan/alasan wajib diisi.';
            errBox.classList.remove('d-none');
            input.focus();
            return;
        }

        btn.disabled = true;
        try {
            const res = await persistReason(name);
            reasonSavedInModal = true;
            syncAllReasonSelects(activeReasonSelect, res.data.name);
            renderManageReasonsList();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('addReasonModal')).hide();
        } catch (err) {
            errBox.textContent = err.message;
            errBox.classList.remove('d-none');
        } finally {
            btn.disabled = false;
        }
    }

    function showManageAlert(message, type = 'success') {
        const box = document.getElementById('manageReasonAlert');
        box.className = `alert alert-${type} py-2 px-3 small mb-2`;
        box.textContent = message;
        box.classList.remove('d-none');
    }

    function renderManageReasonsList() {
        const list = document.getElementById('manageReasonsList');
        if (!list) return;

        if (opnameReasons.length === 0) {
            list.innerHTML = '<li class="list-group-item text-center text-muted small py-3">Belum ada pilihan alasan tersimpan.</li>';
            return;
        }

        list.innerHTML = opnameReasons.map(r => {
            const count = Number(r.products_count || 0);
            const reasonUrl = `${opnameIndexUrl}?reason=${encodeURIComponent(r.name)}#filtered-opname-history`;
            const badgeClass = count > 0
                ? 'bg-primary-subtle text-primary border border-primary-subtle'
                : 'bg-light text-secondary border';

            if (editingReasonId === r.id) {
                return `
                    <li class="list-group-item py-2">
                        <div class="input-group input-group-sm">
                            <input type="text" id="inlineEditReasonInput-${r.id}" class="form-control" maxlength="150" value="${escapeHtml(r.name)}" onkeydown="if(event.key==='Enter'){event.preventDefault();saveInlineEditReason(${r.id}, this);}">
                            <button type="button" class="btn btn-success" title="Simpan perubahan" onclick="saveInlineEditReason(${r.id}, this)">
                                <i class="bi bi-check-lg"></i>
                            </button>
                            <button type="button" class="btn btn-light border" title="Batal" onclick="cancelInlineEditReason()">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </li>
                `;
            }

            return `
                <li class="list-group-item d-flex justify-content-between align-items-center gap-2 py-2">
                    <span class="small fw-medium text-dark">${escapeHtml(r.name)}</span>
                    <div class="d-flex align-items-center gap-1">
                        <a href="${reasonUrl}" class="badge ${badgeClass} text-decoration-none rounded-pill px-2 py-1 me-1" title="Lihat riwayat stok opname produk dengan alasan ini">
                            ${count} Produk
                        </a>
                        <button type="button" class="btn btn-sm btn-light border text-primary py-0 px-2" title="Edit pilihan" onclick="startInlineEditReason(${r.id})">
                            <i class="bi bi-pencil-square"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-light border text-danger py-0 px-2" title="Hapus pilihan" onclick="deleteReasonFromManager(${r.id}, this)">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </li>
            `;
        }).join('');
    }

    function startInlineEditReason(id) {
        editingReasonId = id;
        renderManageReasonsList();
        const inp = document.getElementById(`inlineEditReasonInput-${id}`);
        if (inp) {
            inp.focus();
            inp.select();
        }
    }

    function cancelInlineEditReason() {
        editingReasonId = null;
        renderManageReasonsList();
    }

    async function saveInlineEditReason(id, triggerEl) {
        const inp = document.getElementById(`inlineEditReasonInput-${id}`);
        const newName = inp ? inp.value.trim() : '';
        if (!newName) {
            showManageAlert('Nama pilihan alasan wajib diisi.', 'warning');
            if (inp) inp.focus();
            return;
        }

        if (triggerEl && triggerEl.tagName === 'BUTTON') triggerEl.disabled = true;
        try {
            const response = await fetch(`${reasonDeleteBaseUrl}/${id}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ name: newName })
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                const firstErr = data.errors?.name?.[0] || data.message || 'Gagal memperbarui pilihan alasan.';
                throw new Error(firstErr);
            }

            const idx = opnameReasons.findIndex(r => r.id === id);
            if (idx !== -1) {
                opnameReasons[idx].name = data.data.name;
                opnameReasons.sort((a, b) => a.name.localeCompare(b.name, 'id'));
            }
            editingReasonId = null;
            syncAllReasonSelects(null, null, data.old_name, data.data.name);
            renderManageReasonsList();
            showManageAlert(data.message, 'success');
        } catch (err) {
            showManageAlert(err.message, 'danger');
            if (triggerEl && triggerEl.tagName === 'BUTTON') triggerEl.disabled = false;
        }
    }

    async function addReasonFromManager() {
        const input = document.getElementById('manageNewReasonInput');
        const btn = document.getElementById('btnManageAddReason');
        const name = input.value.trim();

        if (!name) {
            showManageAlert('Masukkan nama pilihan alasan terlebih dahulu.', 'warning');
            input.focus();
            return;
        }

        btn.disabled = true;
        try {
            const res = await persistReason(name);
            input.value = '';
            syncAllReasonSelects();
            renderManageReasonsList();
            showManageAlert(res.message, 'success');
        } catch (err) {
            showManageAlert(err.message, 'danger');
        } finally {
            btn.disabled = false;
        }
    }

    async function deleteReasonFromManager(id, btn) {
        if (!confirm('Hapus pilihan alasan ini dari daftar dropdown?')) return;
        btn.disabled = true;
        try {
            const response = await fetch(`${reasonDeleteBaseUrl}/${id}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Gagal menghapus pilihan alasan.');
            }
            opnameReasons = opnameReasons.filter(r => r.id !== id);
            syncAllReasonSelects();
            renderManageReasonsList();
            showManageAlert(data.message, 'success');
        } catch (err) {
            showManageAlert(err.message, 'danger');
            btn.disabled = false;
        }
    }

    function formatQtyDecimal(val) {
        const rounded = Math.round((Number(val) || 0) * 1000) / 1000;
        return rounded.toString();
    }

    function resetRowToSystem(btn) {
        const row = btn.closest('tr');
        const sysEl = row.querySelector('.system-stock-text');
        const physicalInput = row.querySelector('.physical-input');
        if (sysEl && physicalInput) {
            physicalInput.value = sysEl.dataset.stock || '0';
            calcRowDiff(row);
        }
    }

    function updateDiffSummaryCount() {
        const diffEl = document.getElementById('opnameDiffCount');
        if (!diffEl) return;
        let diffCount = 0;
        document.querySelectorAll('.opname-row').forEach(r => {
            if (r.dataset.hasDiff === '1') diffCount++;
        });
        diffEl.textContent = diffCount;
    }

    function filterOpnameRows() {
        const q = (document.getElementById('opnameProductSearch')?.value || '').trim().toLowerCase();
        const catId = (document.getElementById('opnameCategoryFilter')?.value || '').trim();
        const onlyDiff = Boolean(document.getElementById('opnameOnlyDiffToggle')?.checked);

        document.querySelectorAll('.opname-row').forEach(row => {
            const hay = row.getAttribute('data-search') || '';
            const rowCat = row.getAttribute('data-category-id') || '';
            const hasDiff = row.dataset.hasDiff === '1';

            const matchSearch = !q || hay.includes(q);
            const matchCat = !catId || rowCat === catId;
            const matchDiff = !onlyDiff || hasDiff;

            row.classList.toggle('d-none', !(matchSearch && matchCat && matchDiff));
        });
    }

    function calcRowDiff(row) {
        const sysEl = row.querySelector('.system-stock-text');
        const systemStock = parseFloat(sysEl.dataset.stock ?? (sysEl.innerText || '0').replace(',', '.')) || 0;
        const physicalRaw = (row.querySelector('.physical-input').value || '0').toString().replace(',', '.');
        const physicalStock = parseFloat(physicalRaw) || 0;
        const diff = Math.round((physicalStock - systemStock) * 1000) / 1000;
        const diffFormatted = formatQtyDecimal(Math.abs(diff)).replace('.', ',');

        row.dataset.hasDiff = diff !== 0 ? '1' : '0';

        const badge = row.querySelector('.diff-badge');
        badge.innerText = diff === 0 ? '0' : ((diff > 0 ? '+' : '-') + diffFormatted);

        let pct = 0;
        if (systemStock > 0) {
            pct = (diff / systemStock) * 100;
        } else if (physicalStock > 0) {
            pct = 100;
        }

        const pctFormatted = Number(Math.abs(pct).toFixed(2)).toString().replace('.', ',');
        const pctBadge = row.querySelector('.diff-pct-badge');

        if (diff > 0) {
            badge.className = 'fw-bold diff-badge badge bg-success';
            if (pctBadge) {
                pctBadge.innerText = '+' + pctFormatted + '%';
                pctBadge.className = 'fw-bold diff-pct-badge badge bg-success-subtle text-success border border-success-subtle';
            }
        } else if (diff < 0) {
            badge.className = 'fw-bold diff-badge badge bg-danger';
            if (pctBadge) {
                pctBadge.innerText = '-' + pctFormatted + '%';
                pctBadge.className = 'fw-bold diff-pct-badge badge bg-danger-subtle text-danger border border-danger-subtle';
            }
        } else {
            badge.className = 'fw-bold diff-badge badge bg-secondary';
            if (pctBadge) {
                pctBadge.innerText = '0%';
                pctBadge.className = 'fw-bold diff-pct-badge badge bg-secondary-subtle text-secondary border border-secondary-subtle';
            }
        }

        updateDiffSummaryCount();
        if (document.getElementById('opnameOnlyDiffToggle')?.checked) {
            filterOpnameRows();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.opname-row').forEach(r => calcRowDiff(r));
    });
</script>
@endpush
@endsection
