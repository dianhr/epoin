/**
 * Satgas Kedisiplinan — SPA Modular Controller
 */
(function () {
    'use strict';

    const container = document.getElementById('sgTabContainer');
    const sidebar   = document.getElementById('sgSidebar');
    const backdrop  = document.getElementById('sgBackdrop');
    const topTitle  = document.getElementById('sgTopTitle');
    const toastWrap = document.getElementById('sgToastWrap');

    const TAB_TITLES = {
        catat: 'Catat Pelanggaran Siswa',
        riwayat: 'Riwayat Pencatatan Satgas',
        anggota: 'Kelola Anggota Satgas'
    };

    let currentTab = window.SG_INIT_TAB || 'catat';
    const isManager = !!window.SG_IS_MANAGER;
    const csrfToken = window.SG_CSRF_TOKEN || '';
    let masterPoin = [];
    let pCamStream = null;
    let pCamFacing = 'environment';

    function esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function showToast(msg, ok = true) {
        if (!toastWrap) return;
        const el = document.createElement('div');
        el.className = 'sg-toast ' + (ok ? 'ok' : 'err');
        el.innerHTML = '<i class="bi ' + (ok ? 'bi-check-circle-fill text-success' : 'bi-exclamation-triangle-fill text-danger') + '"></i><span></span>';
        el.querySelector('span').textContent = msg;
        toastWrap.appendChild(el);
        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transition = 'opacity 0.25s';
            setTimeout(() => el.remove(), 260);
        }, 3200);
    }

    function toggleDrawer(open) {
        if (!sidebar || !backdrop) return;
        const isOpen = typeof open === 'boolean' ? open : !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', isOpen);
        backdrop.classList.toggle('show', isOpen);
    }

    function syncBadgesFromDOM() {
        const view = container ? container.querySelector('.sg-tab-view') : null;
        if (!view) return;
        const bMenunggu = document.getElementById('sgBadgeMenunggu');
        const bAnggota  = document.getElementById('sgBadgeAnggota');
        if (bMenunggu && typeof view.dataset.menunggu !== 'undefined') {
            const n = parseInt(view.dataset.menunggu, 10) || 0;
            bMenunggu.textContent = n;
            bMenunggu.classList.toggle('d-none', n <= 0);
        }
        if (bAnggota && typeof view.dataset.anggota !== 'undefined') {
            bAnggota.textContent = parseInt(view.dataset.anggota, 10) || 0;
        }
    }

    function stopCam() {
        if (pCamStream) {
            pCamStream.getTracks().forEach(t => t.stop());
            pCamStream = null;
        }
        const v = document.getElementById('pCamVideo');
        if (v) { v.srcObject = null; v.classList.add('d-none'); }
        document.getElementById('pBtnSnapCam')?.classList.add('d-none');
        document.getElementById('pBtnSwitchCam')?.classList.add('d-none');
        const bOpen = document.getElementById('pBtnOpenCam');
        if (bOpen) bOpen.innerHTML = '<i class="bi bi-camera-video me-1"></i>Buka Kamera HP';
    }

    async function startCam() {
        stopCam();
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showToast('Kamera langsung membutuhkan koneksi HTTPS atau localhost.', false);
            return;
        }
        try {
            let stream;
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: pCamFacing }, width: { ideal: 960 }, height: { ideal: 720 } },
                    audio: false
                });
            } catch (e) {
                stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            }
            pCamStream = stream;
            const v = document.getElementById('pCamVideo');
            if (v) { v.srcObject = stream; v.classList.remove('d-none'); }
            document.getElementById('pBtnSnapCam')?.classList.remove('d-none');
            document.getElementById('pBtnSwitchCam')?.classList.remove('d-none');
            const bOpen = document.getElementById('pBtnOpenCam');
            if (bOpen) bOpen.innerHTML = '<i class="bi bi-x-circle me-1"></i>Tutup Kamera';
        } catch (err) {
            showToast('Gagal membuka kamera HP: ' + err.message, false);
        }
    }

    function toggleCam() {
        if (pCamStream) stopCam();
        else startCam();
    }

    function switchCam() {
        pCamFacing = pCamFacing === 'environment' ? 'user' : 'environment';
        startCam();
    }

    function snapCam() {
        const v = document.getElementById('pCamVideo');
        const c = document.getElementById('pCamCanvas');
        if (!v || !v.videoWidth || !c) return;

        const maxDim = 640;
        let w = v.videoWidth, h = v.videoHeight;
        if (w > maxDim || h > maxDim) {
            if (w >= h) { h = Math.round((h * maxDim) / w); w = maxDim; }
            else { w = Math.round((w * maxDim) / h); h = maxDim; }
        }
        c.width = w; c.height = h;
        c.getContext('2d').drawImage(v, 0, 0, w, h);

        const qualities = [0.65, 0.55, 0.45, 0.35];
        let dataUrl = '', sizeKb = 0;
        for (let i = 0; i < qualities.length; i++) {
            dataUrl = c.toDataURL('image/jpeg', qualities[i]);
            sizeKb = Math.round((dataUrl.length * 0.75) / 1024);
            if (sizeKb <= 100) break;
        }
        document.getElementById('foto_bukti_base64').value = dataUrl;
        const prev = document.getElementById('pCamPreview');
        if (prev) { prev.src = dataUrl; prev.classList.remove('d-none'); }
        document.getElementById('pBtnRetakeCam')?.classList.remove('d-none');
        const hint = document.getElementById('pCamHint');
        if (hint) hint.textContent = 'Foto kamera siap dikirim (' + sizeKb + ' KB, ' + w + 'x' + h + ' px).';
        stopCam();
    }

    function retakeCam() {
        const f = document.getElementById('foto_bukti_base64');
        if (f) f.value = '';
        startCam();
    }

    function hitungTotal() {
        let total = 0;
        document.querySelectorAll('#portalItemsContainer .p-inp-poin').forEach(inp => {
            total += Math.max(0, parseInt(inp.value, 10) || 0);
        });
        const lbl = document.getElementById('portalTotalBobot');
        if (lbl) lbl.textContent = 'Total Bobot: ' + total + ' Poin';
    }

    function tambahItem() {
        const cont = document.getElementById('portalItemsContainer');
        if (!cont) return;
        const row = document.createElement('div');
        row.className = 'row g-2 align-items-start p-2 rounded-3 bg-light border portal-item-row';
        let opts = '<option value="">-- Pilih Jenis Pelanggaran (Pedoman Kesiswaan) --</option>';
        masterPoin.forEach(mp => {
            const kat = mp.kategori ? '[' + esc(mp.kategori) + '] ' : '';
            opts += `<option value="${esc(mp.keterangan)}" data-poin="${parseInt(mp.poin, 10) || 0}">${kat}${esc(mp.keterangan)} (${mp.poin} poin)</option>`;
        });
        if (isManager || masterPoin.length === 0) {
            opts += '<option value="__custom__">+ Lainnya (Ketik Manual)</option>';
        }
        const roAttr = (!isManager && masterPoin.length > 0) ? 'readonly style="background:#f1f5f9;"' : '';
        const ketRo  = (!isManager && masterPoin.length > 0) ? 'readonly style="background:#f8fafc;"' : '';

        row.innerHTML = `
            <div class="col-12 col-md-8">
                <select class="form-select form-select-sm mb-1 p-sel-master" required>${opts}</select>
                <input type="text" name="keterangan_item[]" class="form-control form-control-sm p-inp-ket" ${ketRo} required placeholder="Pilih jenis pelanggaran di atas...">
            </div>
            <div class="col-8 col-md-3">
                <div class="input-group input-group-sm">
                    <span class="input-group-text">Bobot</span>
                    <input type="number" name="poin_item[]" class="form-control p-inp-poin fw-bold text-center text-danger" min="0" max="500" value="0" ${roAttr} required>
                </div>
            </div>
            <div class="col-4 col-md-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-danger w-100 p-btn-del" title="Hapus item"><i class="bi bi-trash"></i></button>
            </div>
        `;
        row.querySelector('.p-sel-master').addEventListener('change', function () {
            const ket = row.querySelector('.p-inp-ket');
            const poin = row.querySelector('.p-inp-poin');
            const opt = this.options[this.selectedIndex];
            if (this.value === '__custom__') {
                ket.value = ''; ket.focus();
            } else if (this.value !== '') {
                ket.value = this.value;
                poin.value = opt.getAttribute('data-poin') || 5;
            } else {
                ket.value = '';
                poin.value = 0;
            }
            hitungTotal();
        });
        row.querySelector('.p-inp-poin').addEventListener('input', hitungTotal);
        row.querySelector('.p-btn-del').addEventListener('click', () => {
            if (cont.children.length <= 1) { showToast('Minimal harus ada 1 item pelanggaran.', false); return; }
            row.remove();
            hitungTotal();
        });
        cont.appendChild(row);
        hitungTotal();
    }

    function cariSiswa(target) {
        const isPel = target === 'pelanggar';
        const q = (document.getElementById(isPel ? 'cariPelanggarInput' : 'cariAnggotaInput')?.value || '').trim();
        const idKelas = document.getElementById(isPel ? 'filterKelasPelanggar' : 'filterKelasAnggota')?.value || '0';
        const box = document.getElementById(isPel ? 'hasilPelanggarBox' : 'hasilAnggotaBox');
        if (!box) return;
        box.classList.remove('d-none');
        box.innerHTML = '<div class="p-3 text-center text-muted small">Mencari siswa...</div>';

        fetch('ajax_satgas.php?action=cari_siswa&q=' + encodeURIComponent(q) + '&id_kelas=' + encodeURIComponent(idKelas))
            .then(r => r.json())
            .then(res => {
                const list = (res && res.data) ? res.data : [];
                if (list.length === 0) {
                    box.innerHTML = '<div class="p-3 text-center text-muted small">Siswa tidak ditemukan.</div>';
                    return;
                }
                window['_sgCache_' + target] = list;
                box.innerHTML = list.map((s, idx) => `
                    <div class="sg-pick-item" onclick="sgApp.pilihSiswa('${target}', ${idx})">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            ${s.foto_rel
                                ? `<img src="../../${esc(s.foto_rel)}" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid #cbd5e1;flex-shrink:0;">`
                                : `<span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success-subtle text-success flex-shrink-0" style="width:32px;height:32px;"><i class="bi bi-person-fill"></i></span>`}
                            <div class="min-w-0">
                                <div class="fw-semibold text-truncate small">${esc(s.nama_siswa)}</div>
                                <div class="text-muted" style="font-size:0.72rem;">${esc(s.nama_kelas || '-')} &bull; NIS ${esc(s.nis || '-')}</div>
                            </div>
                        </div>
                        <i class="bi bi-chevron-right text-muted small flex-shrink-0"></i>
                    </div>
                `).join('');
            })
            .catch(() => {
                box.innerHTML = '<div class="p-3 text-center text-danger small">Gagal memuat data siswa.</div>';
            });
    }

    function pilihSiswa(target, idx) {
        const s = (window['_sgCache_' + target] || [])[idx];
        if (!s) return;
        if (target === 'pelanggar') {
            document.getElementById('id_siswa_pelanggar').value = s.id_siswa;
            document.getElementById('portalNamaSiswa').textContent = s.nama_siswa || '-';
            document.getElementById('portalMetaSiswa').textContent = (s.nama_kelas || '-') + (s.nama_jurusan ? ' • ' + s.nama_jurusan : '') + ' • NIS: ' + (s.nis || '-');
            const fw = document.getElementById('portalFotoSiswaWrap');
            fw.innerHTML = s.foto_rel
                ? `<img src="../../${esc(s.foto_rel)}" alt="Foto Siswa" class="rounded-4 border border-2 border-success shadow-sm" style="width:88px;height:106px;object-fit:cover;">`
                : `<div class="rounded-4 border bg-success-subtle text-success d-flex flex-column align-items-center justify-content-center shadow-sm" style="width:88px;height:106px;"><i class="bi bi-person-fill" style="font-size:2.2rem;"></i><span style="font-size:0.66rem;font-weight:600;">Tanpa Foto</span></div>`;
            document.getElementById('hasilPelanggarBox').classList.add('d-none');
            document.getElementById('formCatatPelanggaran').classList.remove('d-none');
            const cont = document.getElementById('portalItemsContainer');
            if (cont && cont.children.length === 0) tambahItem();
        } else {
            document.getElementById('id_siswa_satgas').value = s.id_siswa;
            const badge = document.getElementById('selectedAnggotaBadge');
            if (badge) {
                badge.classList.remove('d-none');
                badge.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>Dipilih: <strong>${esc(s.nama_siswa)}</strong> (${esc(s.nama_kelas || '-')})`;
            }
            document.getElementById('hasilAnggotaBox').classList.add('d-none');
        }
    }

    function resetPelanggar() {
        stopCam();
        const form = document.getElementById('formCatatPelanggaran');
        if (form) {
            form.reset();
            form.classList.add('d-none');
        }
        const idEl = document.getElementById('id_siswa_pelanggar');
        if (idEl) idEl.value = '';
        const fotoEl = document.getElementById('foto_bukti_base64');
        if (fotoEl) fotoEl.value = '';
        const prev = document.getElementById('pCamPreview');
        if (prev) { prev.src = ''; prev.classList.add('d-none'); }
        document.getElementById('pBtnRetakeCam')?.classList.add('d-none');
        const hint = document.getElementById('pCamHint');
        if (hint) hint.textContent = 'Kamera langsung saja (tanpa galeri). Otomatis di-resize & kompres kecil (\u2264 100 KB).';
        const cont = document.getElementById('portalItemsContainer');
        if (cont) cont.innerHTML = '';
        hitungTotal();
        document.getElementById('cariPelanggarInput')?.focus();
    }

    function previewBukti(src, caption) {
        const img = document.getElementById('buktiImg');
        const cap = document.getElementById('buktiCaption');
        if (img) img.src = src;
        if (cap) cap.textContent = caption || 'Foto Bukti';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('buktiModal')).show();
    }

    async function verifikasiLog(idLog, statusBaru) {
        const msg = statusBaru === 'dibatalkan'
            ? 'Batalkan laporan ini? Poin pelanggaran siswa akan otomatis dikembalikan.'
            : 'Verifikasi laporan pelanggaran Satgas ini?';
        if (!confirm(msg)) return;
        const fd = new FormData();
        fd.append('action', 'verifikasi_log');
        fd.append('csrf_token', csrfToken);
        fd.append('id_log', idLog);
        fd.append('status_verifikasi', statusBaru);
        const r = await fetch('ajax_satgas.php', { method: 'POST', body: fd });
        const d = await r.json();
        showToast(d.message || 'Selesai.', d.status === 'success');
        if (d.status === 'success') loadTab('riwayat', false);
    }

    async function toggleAnggota(idSat, newStatus) {
        const fd = new FormData();
        fd.append('action', 'toggle_anggota');
        fd.append('csrf_token', csrfToken);
        fd.append('id_satgas', idSat);
        fd.append('new_status', newStatus);
        const r = await fetch('ajax_satgas.php', { method: 'POST', body: fd });
        const d = await r.json();
        showToast(d.message || 'Selesai.', d.status === 'success');
        if (d.status === 'success') loadTab('anggota', false);
    }

    async function hapusAnggota(idSat, nama) {
        if (!confirm('Hapus "' + nama + '" dari daftar anggota Satgas?')) return;
        const fd = new FormData();
        fd.append('action', 'hapus_anggota');
        fd.append('csrf_token', csrfToken);
        fd.append('id_satgas', idSat);
        const r = await fetch('ajax_satgas.php', { method: 'POST', body: fd });
        const d = await r.json();
        showToast(d.message || 'Selesai.', d.status === 'success');
        if (d.status === 'success') loadTab('anggota', false);
    }

    function bindTabEvents() {
        // Parse master poin JSON jika ada di tab catat
        const mpScript = document.getElementById('sgMasterPoinData');
        if (mpScript) {
            try { masterPoin = JSON.parse(mpScript.textContent || '[]'); } catch (_) { masterPoin = []; }
        }

        // Pencarian siswa Enter & filter kelas
        ['cariPelanggarInput', 'cariAnggotaInput'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        cariSiswa(id === 'cariPelanggarInput' ? 'pelanggar' : 'anggota');
                    }
                });
            }
        });
        document.getElementById('filterKelasPelanggar')?.addEventListener('change', () => cariSiswa('pelanggar'));
        document.getElementById('filterKelasAnggota')?.addEventListener('change', () => cariSiswa('anggota'));

        // Submit Form Catat Pelanggaran (AJAX)
        const formCatat = document.getElementById('formCatatPelanggaran');
        if (formCatat) {
            formCatat.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!document.getElementById('id_siswa_pelanggar').value) {
                    showToast('Pilih siswa pelanggar terlebih dahulu.', false);
                    return;
                }
                if (!isManager && !(document.getElementById('foto_bukti_base64').value || '').trim()) {
                    showToast('Foto bukti wajib diambil langsung melalui kamera HP.', false);
                    return;
                }
                const btn = document.getElementById('btnSubmitCatat');
                if (btn) btn.disabled = true;
                try {
                    const r = await fetch('ajax_satgas.php', { method: 'POST', body: new FormData(formCatat) });
                    const d = await r.json();
                    showToast(d.message || 'Selesai.', d.status === 'success');
                    if (d.status === 'success') {
                        stopCam();
                        loadTab('riwayat', true);
                    }
                } catch (_) {
                    showToast('Gagal mengirim laporan.', false);
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }

        // Submit Form Tambah Anggota (AJAX)
        const formAg = document.getElementById('formTambahAnggota');
        if (formAg) {
            formAg.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!document.getElementById('id_siswa_satgas').value) {
                    showToast('Pilih siswa terlebih dahulu dari hasil pencarian.', false);
                    return;
                }
                const btn = document.getElementById('btnSubmitAnggota');
                if (btn) btn.disabled = true;
                try {
                    const r = await fetch('ajax_satgas.php', { method: 'POST', body: new FormData(formAg) });
                    const d = await r.json();
                    showToast(d.message || 'Selesai.', d.status === 'success');
                    if (d.status === 'success') loadTab('anggota', false);
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }

        // Filter Riwayat (Desktop Table + Mobile Cards)
        const fTgl = document.getElementById('filterLogTgl');
        const fSt  = document.getElementById('filterLogStatus');
        const fQ   = document.getElementById('filterLogCari');
        const applyLogFilter = () => {
            const t = (fTgl ? fTgl.value : '').trim();
            const s = fSt ? fSt.value : '';
            const q = (fQ ? fQ.value : '').trim().toLowerCase();
            document.querySelectorAll('.sg-log-item').forEach(el => {
                const okT = !t || (el.dataset.tgl || '') === t;
                const okS = !s || (el.dataset.status || '') === s;
                const okQ = !q || (el.dataset.search || '').includes(q);
                el.style.display = (okT && okS && okQ) ? '' : 'none';
            });
        };
        if (fTgl) fTgl.addEventListener('change', applyLogFilter);
        if (fSt)  fSt.addEventListener('change', applyLogFilter);
        if (fQ)   fQ.addEventListener('input', applyLogFilter);

        // Filter Anggota (Desktop + Mobile)
        const fAg = document.getElementById('filterAnggotaCari');
        if (fAg) {
            fAg.addEventListener('input', () => {
                const q = fAg.value.trim().toLowerCase();
                document.querySelectorAll('.sg-ag-item').forEach(el => {
                    el.style.display = (!q || (el.dataset.search || '').includes(q)) ? '' : 'none';
                });
            });
        }
    }

    async function loadTab(tab, pushHistory = true) {
        if (!container) return;
        stopCam();
        currentTab = tab;
        toggleDrawer(false);

        document.querySelectorAll('.sg-nav-link[data-tab]').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
        if (topTitle) topTitle.textContent = TAB_TITLES[tab] || 'Satgas Kedisiplinan';

        container.innerHTML = '<div class="sg-loading"><div class="spinner-border text-success mb-2"></div><div class="small">Memuat modul ' + esc(tab) + '...</div></div>';
        try {
            const r = await fetch('ajax_satgas.php?action=load_tab&tab=' + encodeURIComponent(tab));
            if (r.status === 401) { window.location.href = '../../login.php'; return; }
            const html = await r.text();
            container.innerHTML = html;
            bindTabEvents();
            syncBadgesFromDOM();
            if (pushHistory) {
                history.pushState({ tab }, '', 'index.php?tab=' + encodeURIComponent(tab));
            }
        } catch (_) {
            container.innerHTML = '<div class="alert alert-danger rounded-4">Gagal memuat modul Satgas.</div>';
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindTabEvents();
        syncBadgesFromDOM();

        document.querySelectorAll('.sg-nav-link[data-tab]').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                loadTab(btn.dataset.tab, true);
            });
        });

        document.getElementById('sgBtnMenu')?.addEventListener('click', () => toggleDrawer());
        if (backdrop) backdrop.addEventListener('click', () => toggleDrawer(false));

        const btnCol = document.getElementById('sgBtnCollapse');
        const syncColTitle = () => {
            if (!btnCol) return;
            btnCol.title = document.body.classList.contains('sg-sb-collapsed') ? 'Perlebar Sidebar' : 'Kecilkan Sidebar';
        };
        if (localStorage.getItem('sg_sb_collapsed') === '1') document.body.classList.add('sg-sb-collapsed');
        syncColTitle();
        btnCol?.addEventListener('click', () => {
            const c = document.body.classList.toggle('sg-sb-collapsed');
            localStorage.setItem('sg_sb_collapsed', c ? '1' : '0');
            syncColTitle();
        });

        window.addEventListener('popstate', (e) => {
            const tab = (e.state && e.state.tab) || new URLSearchParams(window.location.search).get('tab') || 'catat';
            loadTab(tab, false);
        });
        window.addEventListener('beforeunload', stopCam);
    });

    window.sgApp = {
        switchTab: (tab) => loadTab(tab, true),
        refreshCurrent: () => loadTab(currentTab, false),
        cariSiswa,
        pilihSiswa,
        resetPelanggar,
        tambahItem,
        toggleCam,
        switchCam,
        snapCam,
        retakeCam,
        previewBukti,
        verifikasiLog,
        toggleAnggota,
        hapusAnggota
    };
})();
