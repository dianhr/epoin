/**
 * Shared JS Controller untuk Modul Kotak Saran Multi-Unit (BP/BK, Kesiswaan, Hubin, Kurikulum).
 * Bekerja baik pada halaman SSR maupun SPA lazy-load tab (innerHTML).
 */
(function () {
    if (window.__ksUnitSaranInitialized) return;
    window.__ksUnitSaranInitialized = true;

    const UNITS = [
        { key: 'bk',        label: 'BP / BK',   desc: 'Masalah siswa, konseling, & kenyamanan kelas' },
        { key: 'kesiswaan', label: 'Kesiswaan', desc: 'Kegiatan kesiswaan, OSIS/MPK, ekstra, & tata tertib' },
        { key: 'hubin',     label: 'Hubin',     desc: 'PKL, perusahaan/DUDI, BKK, & hubungan industri' },
        { key: 'kurikulum', label: 'Kurikulum', desc: 'Kegiatan pembelajaran, jadwal, mapel, ujian, & rapor' },
    ];

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function ensureModals() {
        if (!document.getElementById('ksUnitReplyModal')) {
            const replyHtml = `
<div class="modal fade" id="ksUnitReplyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <form id="ksUnitReplyForm">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                    <h5 class="modal-title"><i class="bi bi-chat-heart-fill me-2"></i>Obrolan &amp; Respon Kotak Saran (<span id="ksRepUnitLbl">Unit</span>)</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id_saran" id="ksRepId">
                    <input type="hidden" id="ksRepApiUrl">
                    <input type="hidden" id="ksRepRefreshFn">
                    <div class="p-3 rounded-3 mb-3" style="background:#f6faf8; border:1px solid #d9ebe4;">
                        <div class="small text-muted mb-1">Dari: <strong id="ksRepPengirim" class="text-dark">-</strong></div>
                        <div class="small text-success fw-semibold mb-1" id="ksRepMapelWrap" style="display:none;"><i class="bi bi-tag me-1"></i><span id="ksRepMapel"></span></div>
                        <div class="small text-dark" id="ksRepSaran" style="white-space:pre-line;">-</div>
                    </div>
                    <div class="mb-3">
                        <div class="small fw-bold text-muted mb-1"><i class="bi bi-chat-dots me-1"></i>Riwayat Percakapan 2 Arah</div>
                        <div id="ksRepThreadBox" class="border rounded-3 p-2 bg-light" style="max-height:240px; overflow-y:auto;">
                            <div class="text-center text-muted small py-2">Memuat riwayat obrolan...</div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="ksRepStatus" class="form-label fw-semibold">Status Tindak Lanjut</label>
                        <select class="form-select form-select-sm" name="status_tindak_lanjut" id="ksRepStatus" required>
                            <option value="ditindaklanjuti">Ditindaklanjuti</option>
                            <option value="dibaca">Sudah Dibaca</option>
                            <option value="baru">Baru</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label for="ksRepCatatan" class="form-label fw-semibold">Kirim Balasan / Jawaban untuk Siswa</label>
                        <textarea class="form-control" name="catatan_bk" id="ksRepCatatan" rows="3" required placeholder="Tuliskan jawaban, informasi, atau pertanyaan lanjutan untuk siswa..."></textarea>
                        <div class="form-text">Pesan akan langsung masuk ke percakapan di akun siswa terkait (tetap aman meskipun siswa mengirim sebagai anonim).</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-success" id="ksRepSubmitBtn"><i class="bi bi-send-fill me-1"></i>Kirim ke Siswa</button>
                </div>
            </form>
        </div>
    </div>
</div>`;
            document.body.insertAdjacentHTML('beforeend', replyHtml);

            document.getElementById('ksUnitReplyForm').addEventListener('submit', function (e) {
                e.preventDefault();
                const apiUrl = document.getElementById('ksRepApiUrl').value;
                const refreshFn = document.getElementById('ksRepRefreshFn').value;
                const btn = document.getElementById('ksRepSubmitBtn');
                const fd = new FormData(this);
                fd.append('action', 'reply');
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengirim...';

                fetch(apiUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(r => r.json())
                    .then(res => {
                        alert(res.message || 'Selesai.');
                        if (res.status === 'success') {
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('ksUnitReplyModal')).hide();
                            triggerRefresh(refreshFn);
                        }
                    })
                    .catch(() => alert('Gagal mengirim balasan.'))
                    .finally(() => {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="bi bi-send-fill me-1"></i>Kirim ke Siswa';
                    });
            });
        }

        if (!document.getElementById('ksUnitTransferModal')) {
            const transferHtml = `
<div class="modal fade" id="ksUnitTransferModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form id="ksUnitTransferForm">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#1e3a8a,#2563eb);">
                    <h5 class="modal-title"><i class="bi bi-arrow-left-right me-2"></i>Alihkan Kotak Saran ke Unit Lain</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id_saran" id="ksTrId">
                    <input type="hidden" id="ksTrApiUrl">
                    <input type="hidden" id="ksTrRefreshFn">
                    <div class="p-3 rounded-3 mb-3 small" style="background:#f8fafc; border:1px solid #e2e8f0;">
                        <div class="text-muted mb-1">Dari: <strong id="ksTrPengirim" class="text-dark">-</strong></div>
                        <div id="ksTrSaran" class="text-dark" style="white-space:pre-line;">-</div>
                    </div>
                    <div class="mb-3">
                        <label for="ksTrTarget" class="form-label fw-semibold">Pilih Unit Tujuan Baru <span class="text-danger">*</span></label>
                        <select class="form-select" name="target_unit" id="ksTrTarget" required></select>
                        <div class="form-text">Kotak saran akan dipindahkan ke dashboard unit tujuan dengan status <strong>Baru</strong>.</div>
                    </div>
                    <div class="mb-2">
                        <label for="ksTrCatatan" class="form-label fw-semibold">Catatan Pengalihan (Opsional)</label>
                        <textarea class="form-control" name="catatan_alihkan" id="ksTrCatatan" rows="2" placeholder="Contoh: Pertanyaan terkait penempatan PKL, diteruskan ke Hubin."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="ksTrSubmitBtn"><i class="bi bi-send-arrow-up-fill me-1"></i>Alihkan Sekarang</button>
                </div>
            </form>
        </div>
    </div>
</div>`;
            document.body.insertAdjacentHTML('beforeend', transferHtml);

            document.getElementById('ksUnitTransferForm').addEventListener('submit', function (e) {
                e.preventDefault();
                const apiUrl = document.getElementById('ksTrApiUrl').value;
                const refreshFn = document.getElementById('ksTrRefreshFn').value;
                const btn = document.getElementById('ksTrSubmitBtn');
                const fd = new FormData(this);
                fd.append('action', 'transfer_unit');
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengalihkan...';

                fetch(apiUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(r => r.json())
                    .then(res => {
                        alert(res.message || 'Selesai.');
                        if (res.status === 'success') {
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('ksUnitTransferModal')).hide();
                            triggerRefresh(refreshFn);
                        }
                    })
                    .catch(() => alert('Gagal mengalihkan kotak saran.'))
                    .finally(() => {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="bi bi-send-arrow-up-fill me-1"></i>Alihkan Sekarang';
                    });
            });
        }
    }

    function triggerRefresh(refreshFn) {
        if (refreshFn === 'bk' && typeof window.loadBkTab === 'function') {
            window.loadBkTab('saran', true);
        } else if (refreshFn === 'kesiswaan' && typeof window.refreshActiveKsTab === 'function') {
            window.refreshActiveKsTab();
        } else if (refreshFn === 'kurikulum' && typeof window.loadKrTab === 'function') {
            window.loadKrTab('kotak_saran', true);
        } else {
            window.location.reload();
        }
    }

    window.ksUnitOpenReply = function (btn) {
        ensureModals();
        try {
            const d = JSON.parse(btn.getAttribute('data-saran') || '{}');
            const apiUrl = btn.getAttribute('data-api') || '../../ajax/kotak_saran_unit.php';
            const refreshFn = btn.getAttribute('data-refresh') || 'reload';

            document.getElementById('ksRepId').value = d.id_saran || '';
            document.getElementById('ksRepApiUrl').value = apiUrl;
            document.getElementById('ksRepRefreshFn').value = refreshFn;
            document.getElementById('ksRepUnitLbl').textContent = d.unit_label || 'Unit';
            document.getElementById('ksRepPengirim').textContent = d.pengirim || '-';

            const mapelWrap = document.getElementById('ksRepMapelWrap');
            if (d.mapel) {
                document.getElementById('ksRepMapel').textContent = d.mapel;
                mapelWrap.style.display = 'block';
            } else {
                mapelWrap.style.display = 'none';
            }
            document.getElementById('ksRepSaran').textContent = d.saran ? d.saran : '(Siswa hanya mengirimkan skor survei tanpa pesan teks)';
            document.getElementById('ksRepStatus').value = d.status === 'baru' ? 'ditindaklanjuti' : (d.status || 'ditindaklanjuti');
            document.getElementById('ksRepCatatan').value = '';

            const threadBox = document.getElementById('ksRepThreadBox');
            threadBox.innerHTML = '<div class="text-center text-muted small py-2"><span class="spinner-border spinner-border-sm text-success me-1"></span>Memuat percakapan...</div>';

            fetch(apiUrl + '?action=get_thread&id_saran=' + encodeURIComponent(d.id_saran || 0), { credentials: 'same-origin' })
                .then(r => r.json())
                .then(res => {
                    const msgs = (res && Array.isArray(res.messages)) ? res.messages : [];
                    if (!msgs.length) {
                        threadBox.innerHTML = '<div class="text-center text-muted small py-2 fst-italic">Belum ada riwayat percakapan.</div>';
                        return;
                    }
                    threadBox.innerHTML = msgs.map(m => {
                        const isSiswa = m.pengirim === 'siswa';
                        const isSis = m.pengirim === 'sistem';
                        const cls = isSiswa ? 'bg-primary-subtle text-primary-emphasis border-primary-subtle'
                            : (isSis ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle'
                                : 'bg-success-subtle text-success-emphasis border-success-subtle');
                        const ico = isSiswa ? 'bi-person-fill' : (isSis ? 'bi-robot' : 'bi-reply-fill');
                        return '<div class="p-2 rounded-3 border mb-2 small ' + cls + '">' +
                            '<div class="d-flex justify-content-between align-items-center mb-1" style="font-size:0.74rem;">' +
                                '<strong><i class="bi ' + ico + ' me-1"></i>' + esc(m.nama_pengirim || m.pengirim) + '</strong>' +
                                '<span class="opacity-75">' + esc(m.created_at || '') + '</span>' +
                            '</div>' +
                            '<div style="white-space:pre-line;">' + esc(m.pesan || '') + '</div>' +
                        '</div>';
                    }).join('');
                    threadBox.scrollTop = threadBox.scrollHeight;
                })
                .catch(() => {
                    threadBox.innerHTML = '<div class="text-center text-danger small py-2">Gagal memuat riwayat percakapan.</div>';
                });

            bootstrap.Modal.getOrCreateInstance(document.getElementById('ksUnitReplyModal')).show();
        } catch (err) {
            alert('Gagal membuka obrolan kotak saran.');
        }
    };

    window.ksUnitOpenTransfer = function (btn) {
        ensureModals();
        try {
            const d = JSON.parse(btn.getAttribute('data-saran') || '{}');
            const apiUrl = btn.getAttribute('data-api') || '../../ajax/kotak_saran_unit.php';
            const refreshFn = btn.getAttribute('data-refresh') || 'reload';
            const currentUnit = d.unit_key || 'bk';

            document.getElementById('ksTrId').value = d.id_saran || '';
            document.getElementById('ksTrApiUrl').value = apiUrl;
            document.getElementById('ksTrRefreshFn').value = refreshFn;
            document.getElementById('ksTrPengirim').textContent = d.pengirim || '-';
            document.getElementById('ksTrSaran').textContent = d.saran ? d.saran : '(Hanya skor survei)';
            document.getElementById('ksTrCatatan').value = '';

            const sel = document.getElementById('ksTrTarget');
            sel.innerHTML = UNITS
                .filter(u => u.key !== currentUnit)
                .map(u => '<option value="' + esc(u.key) + '">' + esc(u.label) + ' — ' + esc(u.desc) + '</option>')
                .join('');

            bootstrap.Modal.getOrCreateInstance(document.getElementById('ksUnitTransferModal')).show();
        } catch (err) {
            alert('Gagal membuka form alihkan unit.');
        }
    };

    window.ksUnitFilterTable = function (wrapId) {
        const wrap = document.getElementById(wrapId);
        if (!wrap) return;
        const st  = (wrap.querySelector('.ks-unit-filter-status')?.value || '').trim();
        const urg = (wrap.querySelector('.ks-unit-filter-urgensi')?.value || '').trim();
        const q   = (wrap.querySelector('.ks-unit-filter-cari')?.value || '').trim().toLowerCase();
        const tbl = wrap.querySelector('.ks-unit-table');
        if (!tbl) return;
        tbl.querySelectorAll('tbody tr').forEach(tr => {
            const okSt  = !st  || tr.dataset.status === st;
            const okUrg = !urg || tr.dataset.urgensi === urg;
            const okQ   = !q   || tr.textContent.toLowerCase().includes(q);
            tr.classList.toggle('d-none', !(okSt && okUrg && okQ));
        });
    };
})();
