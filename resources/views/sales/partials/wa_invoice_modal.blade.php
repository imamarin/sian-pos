<!-- Modal Kirim Invoice PDF ke WhatsApp (wa.me) -->
<div class="modal fade d-print-none" id="waInvoiceModal" tabindex="-1" aria-labelledby="waInvoiceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <h6 class="modal-title fw-bold text-success mb-0" id="waInvoiceModalLabel">
                        <i class="bi bi-whatsapp me-1"></i> Kirim Invoice PDF ke WhatsApp
                    </h6>
                    <small class="text-muted" id="waInvoiceSubtitle">Invoice akan dikirim berupa tautan PDF melalui wa.me</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="waPhoneInput" class="form-label small fw-semibold">Nomor WhatsApp Tujuan</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light text-success fw-bold"><i class="bi bi-whatsapp"></i></span>
                        <input type="text" id="waPhoneInput" class="form-control" placeholder="Contoh: 081234567890 atau 6281234567890" oninput="refreshWaPreviewLink()">
                    </div>
                    <div class="form-text" style="font-size: 0.74rem;">
                        Otomatis terformat ke kode negara <code>62</code>. Kosongkan jika ingin memilih kontak langsung di WhatsApp.
                    </div>
                </div>

                <div class="mb-3">
                    <label for="waMessageInput" class="form-label small fw-semibold">Pesan &amp; Tautan Invoice PDF</label>
                    <textarea id="waMessageInput" class="form-control form-control-sm font-monospace" rows="9" oninput="refreshWaPreviewLink()"></textarea>
                    <div class="form-text" style="font-size: 0.74rem;">
                        Pelanggan dapat langsung membuka/mengunduh file PDF invoice dari link bertanda tangan di atas tanpa perlu login.
                    </div>
                </div>

                <div class="alert alert-light border py-2 px-3 small mb-0 d-flex justify-content-between align-items-center gap-2">
                    <span class="text-muted"><i class="bi bi-file-earmark-pdf text-danger me-1"></i> Ingin lampirkan file PDF manual?</span>
                    <a href="#" id="waDownloadPdfBtn" class="btn btn-outline-danger btn-sm rounded-pill px-3 py-0 flex-shrink-0">
                        <i class="bi bi-download me-1"></i> Download PDF
                    </a>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-light btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                <a href="#" id="waSendButton" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm rounded-pill px-4 fw-semibold shadow-sm">
                    <i class="bi bi-whatsapp me-1"></i> Kirim via WhatsApp (wa.me)
                </a>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    function normalizeWaPhone(raw) {
        let digits = (raw || '').toString().replace(/[^0-9]/g, '');
        if (!digits) return '';
        if (digits.startsWith('0')) {
            digits = '62' + digits.substring(1);
        } else if (!digits.startsWith('62')) {
            digits = '62' + digits;
        }
        return digits;
    }

    function refreshWaPreviewLink() {
        const phoneInput = document.getElementById('waPhoneInput');
        const msgInput = document.getElementById('waMessageInput');
        const sendBtn = document.getElementById('waSendButton');
        if (!sendBtn) return;

        const phone = normalizeWaPhone(phoneInput ? phoneInput.value : '');
        const text = msgInput ? msgInput.value : '';
        const base = phone ? `https://wa.me/${phone}` : 'https://wa.me/';
        sendBtn.href = `${base}?text=${encodeURIComponent(text)}`;
    }

    function openWhatsappInvoiceModal(btn) {
        const invoiceNo = btn.getAttribute('data-invoice') || '';
        const customerName = btn.getAttribute('data-customer') || 'Pelanggan';
        const phone = btn.getAttribute('data-phone') || '';
        const message = btn.getAttribute('data-message') || '';
        const downloadUrl = btn.getAttribute('data-download-url') || '#';

        document.getElementById('waInvoiceSubtitle').textContent = `${invoiceNo} • ${customerName}`;
        document.getElementById('waPhoneInput').value = phone;
        document.getElementById('waMessageInput').value = message;
        document.getElementById('waDownloadPdfBtn').href = downloadUrl;

        refreshWaPreviewLink();

        const modalEl = document.getElementById('waInvoiceModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
</script>
@endpush
