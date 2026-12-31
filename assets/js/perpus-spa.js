/**
 * Perpustakaan Digital — SPA Modular Controller
 */
(function () {
    'use strict';

    const container = document.getElementById('prpTabContainer');
    const sidebar   = document.getElementById('prpSidebar');
    const backdrop  = document.getElementById('prpBackdrop');
    const topTitle  = document.getElementById('prpTopbarTitle');
    const badgeAkt  = document.getElementById('prpBadgeAktif');
    const badgeFlip = document.getElementById('prpBadgeFlipPending');
    const toastWrap = document.getElementById('prpToastWrap');

    const TAB_TITLES = {
        beranda: 'Beranda — Portal Perpustakaan Digital',
        buku: 'Katalog Buku Perpustakaan',
        flipbook: 'e-Book & Flipbook Digital',
        peminjaman: 'Data Peminjaman Buku',
        pengembalian: 'Pengembalian Cepat (1-Klik)',
        laporan: 'Laporan Sirkulasi Perpustakaan',
        pustakawan: 'Manajemen Petugas Pustakawan'
    };

    let currentTab = (window.PRP_INIT_TAB || 'beranda');
    let siswaTimer = null;

    function showToast(msg, isOk = true) {
        if (!toastWrap) return;
        const el = document.createElement('div');
        el.className = 'prp-toast ' + (isOk ? 'ok' : 'err');
        el.innerHTML = '<i class="bi ' + (isOk ? 'bi-check-circle-fill text-success' : 'bi-exclamation-triangle-fill text-danger') + '"></i><span></span>';
        el.querySelector('span').textContent = msg;
        toastWrap.appendChild(el);
        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transition = 'opacity 0.25s';
            setTimeout(() => el.remove(), 260);
        }, 3200);
    }

    function toggleDrawer(forceOpen) {
        if (!sidebar || !backdrop) return;
        const open = typeof forceOpen === 'boolean' ? forceOpen : !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', open);
        backdrop.classList.toggle('show', open);
    }

    function syncNavState(tab) {
        document.querySelectorAll('.prp-nav-link[data-tab]').forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.tab === tab);
        });
        if (topTitle) topTitle.textContent = TAB_TITLES[tab] || 'Perpustakaan Digital';
    }

    function syncStatsFromDOM() {
        const view = container ? container.querySelector('.prp-tab-view') : null;
        if (!view) return;
        if (badgeAkt && typeof view.dataset.aktif !== 'undefined') {
            const n = parseInt(view.dataset.aktif, 10) || 0;
            badgeAkt.textContent = n;
            badgeAkt.classList.toggle('d-none', n <= 0);
        }
        if (badgeFlip && typeof view.dataset.flipPending !== 'undefined') {
            const p = parseInt(view.dataset.flipPending, 10) || 0;
            badgeFlip.textContent = p;
            badgeFlip.classList.toggle('d-none', p <= 0);
        }
    }

    function bindTabEvents() {
        // 1. Tab Buku search & status filter
        const sBuku = document.getElementById('prpSearchBuku');
        const fBuku = document.getElementById('prpFilterBukuStatus');
        const applyBukuFilter = () => {
            const q = (sBuku ? sBuku.value : '').trim().toLowerCase();
            const st = fBuku ? fBuku.value : '';
            document.querySelectorAll('.prp-buku-item').forEach((el) => {
                const matchQ = !q || (el.dataset.search || '').includes(q);
                const matchS = !st || (el.dataset.status || '') === st;
                el.style.display = (matchQ && matchS) ? '' : 'none';
            });
        };
        if (sBuku) sBuku.addEventListener('input', applyBukuFilter);
        if (fBuku) fBuku.addEventListener('change', applyBukuFilter);

        // 2. Tab Peminjaman search & status filter
        const sPnj = document.getElementById('prpSearchPinjam');
        const fPnj = document.getElementById('prpFilterPinjamStatus');
        const applyPnjFilter = () => {
            const q = (sPnj ? sPnj.value : '').trim().toLowerCase();
            const st = fPnj ? fPnj.value : '';
            document.querySelectorAll('.prp-pinjam-item').forEach((el) => {
                const matchQ = !q || (el.dataset.search || '').includes(q);
                const matchS = !st || (el.dataset.status || '') === st;
                el.style.display = (matchQ && matchS) ? '' : 'none';
            });
        };
        if (sPnj) sPnj.addEventListener('input', applyPnjFilter);
        if (fPnj) fPnj.addEventListener('change', applyPnjFilter);

        // 3. Tab Pengembalian search
        const sKmb = document.getElementById('prpSearchKembali');
        if (sKmb) {
            sKmb.addEventListener('input', () => {
                const q = sKmb.value.trim().toLowerCase();
                document.querySelectorAll('.prp-kembali-item').forEach((el) => {
                    el.style.display = (!q || (el.dataset.search || '').includes(q)) ? '' : 'none';
                });
            });
        }

        // 4. Tab Laporan filter form
        const fLap = document.getElementById('prpFormLaporan');
        if (fLap) {
            fLap.addEventListener('submit', (e) => {
                e.preventDefault();
                const fd = new FormData(fLap);
                loadTab('laporan', true, {
                    dari: fd.get('dari') || '',
                    sampai: fd.get('sampai') || '',
                    status: fd.get('status') || 'semua'
                });
            });
        }

        // 5. Tab Flipbook search & status filter
        const sFlip = document.getElementById('prpSearchFlip');
        const fFlip = document.getElementById('prpFilterFlipStatus');
        const applyFlipFilter = () => {
            const q = (sFlip ? sFlip.value : '').trim().toLowerCase();
            const st = fFlip ? fFlip.value : '';
            document.querySelectorAll('.prp-flip-item').forEach((el) => {
                const matchQ = !q || (el.dataset.search || '').includes(q);
                const matchS = !st || (el.dataset.status || '') === st;
                el.style.display = (matchQ && matchS) ? '' : 'none';
            });
        };
        if (sFlip) sFlip.addEventListener('input', applyFlipFilter);
        if (fFlip) fFlip.addEventListener('change', applyFlipFilter);
    }

    async function loadTab(tab, pushHistory = true, extraParams = {}) {
        if (!container) return;
        currentTab = tab;
        syncNavState(tab);
        toggleDrawer(false);

        container.innerHTML = '<div class="prp-loading-box"><div class="spinner-border text-success mb-2" role="status"></div><div class="small">Memuat modul ' + tab + '...</div></div>';

        const qs = new URLSearchParams(Object.assign({ tab }, extraParams));
        try {
            const res = await fetch('ajax_perpus.php?' + qs.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (res.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const html = await res.text();
            container.innerHTML = html;
            bindTabEvents();
            syncStatsFromDOM();
            if (pushHistory) {
                const urlQs = new URLSearchParams(Object.assign({ tab }, extraParams));
                history.pushState({ tab, extraParams }, '', 'index.php?' + urlQs.toString());
            }
        } catch (err) {
            container.innerHTML = '<div class="alert alert-danger rounded-4">Gagal memuat halaman. Periksa koneksi server.</div>';
        }
    }

    async function postApi(act, formData) {
        const res = await fetch('index.php?api=1&act=' + encodeURIComponent(act), {
            method: 'POST',
            body: formData
        });
        if (res.status === 401) {
            window.location.href = 'login.php';
            return { ok: false, error: 'Sesi berakhir.' };
        }
        return await res.json();
    }

    async function refreshBukuDropdown() {
        const sel = document.getElementById('pinjam_id_buku');
        if (!sel) return;
        try {
            const res = await fetch('index.php?api=1&act=buku_tersedia');
            const data = await res.json();
            if (data.ok && Array.isArray(data.items)) {
                sel.innerHTML = '<option value="">-- Pilih Buku --</option>';
                data.items.forEach((b) => {
                    const opt = document.createElement('option');
                    opt.value = b.id;
                    opt.textContent = '[' + b.kode + '] ' + b.judul + ' (Sisa ' + b.tersedia + ')';
                    sel.appendChild(opt);
                });
            }
        } catch (_) {}
    }

    // --- Modal Buku ---
    function openModalBuku(data = null) {
        const modalEl = document.getElementById('modalBuku');
        const form    = document.getElementById('formBuku');
        if (!modalEl || !form) return;
        form.reset();

        const title = document.getElementById('modalBukuTitle');
        if (data && data.id_buku) {
            if (title) title.innerHTML = '<i class="bi bi-pencil-square text-primary me-2"></i>Edit Data Buku';
            document.getElementById('buku_id').value        = data.id_buku;
            document.getElementById('buku_kode').value      = data.kode_buku || '';
            document.getElementById('buku_judul').value     = data.judul || '';
            document.getElementById('buku_pengarang').value = data.pengarang || '';
            document.getElementById('buku_penerbit').value  = data.penerbit || '';
            document.getElementById('buku_tahun').value     = data.tahun_terbit || '';
            document.getElementById('buku_rak').value       = data.lokasi_rak || '';
            document.getElementById('buku_stok').value      = data.stok ?? 1;
            document.getElementById('buku_tersedia').value  = data.tersedia ?? 1;
            document.getElementById('buku_status').value    = data.status || 'tersedia';
        } else {
            if (title) title.innerHTML = '<i class="bi bi-journal-plus text-emerald me-2"></i>Tambah Buku Baru';
            document.getElementById('buku_id').value       = '0';
            document.getElementById('buku_stok').value     = '1';
            document.getElementById('buku_tersedia').value = '1';
            document.getElementById('buku_status').value   = 'tersedia';
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    // --- Modal Pinjam ---
    function openModalPinjam() {
        const modalEl = document.getElementById('modalPinjam');
        const form    = document.getElementById('formPinjam');
        if (!modalEl || !form) return;
        form.reset();
        document.getElementById('pinjam_id_siswa').value = '';
        const selInfo = document.getElementById('pinjamSiswaSelected');
        if (selInfo) { selInfo.textContent = ''; selInfo.classList.add('d-none'); }
        const resBox = document.getElementById('pinjamSiswaResults');
        if (resBox) { resBox.innerHTML = ''; resBox.classList.add('d-none'); }
        refreshBukuDropdown();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    // --- Modal Pustakawan ---
    function openModalPustakawan(data = null) {
        const modalEl = document.getElementById('modalPustakawan');
        const form    = document.getElementById('formPustakawan');
        if (!modalEl || !form) return;
        form.reset();
        const title = document.getElementById('modalPustakawanTitle');
        const pwHint = document.getElementById('pst_pw_hint');
        if (data && data.id_pustakawan) {
            if (title) title.innerHTML = '<i class="bi bi-pencil-square text-primary me-2"></i>Edit Petugas';
            if (pwHint) pwHint.textContent = '(kosongkan jika tidak diubah)';
            document.getElementById('pst_id').value       = data.id_pustakawan;
            document.getElementById('pst_nama').value     = data.nama || '';
            document.getElementById('pst_username').value = data.username || '';
            document.getElementById('pst_level').value    = data.level || 'pustakawan';
        } else {
            if (title) title.innerHTML = '<i class="bi bi-person-plus-fill text-indigo me-2"></i>Tambah Petugas';
            if (pwHint) pwHint.textContent = '(minimal 4 karakter)';
            document.getElementById('pst_id').value = '0';
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    // --- Actions ---
    async function deleteBuku(id, judul) {
        if (!confirm('Hapus buku "' + judul + '" dari katalog?')) return;
        const fd = new FormData();
        fd.append('id_buku', id);
        const res = await postApi('delete_buku', fd);
        if (res.ok) {
            showToast(res.message || 'Buku dihapus.');
            loadTab(currentTab, false);
        } else {
            showToast(res.error || 'Gagal menghapus buku.', false);
        }
    }

    async function kembalikanBuku(idPinjam, judul) {
        if (!confirm('Konfirmasi pengembalian buku "' + judul + '"?')) return;
        const fd = new FormData();
        fd.append('id_pinjam', idPinjam);
        const res = await postApi('kembalikan_buku', fd);
        if (res.ok) {
            showToast(res.message || 'Buku berhasil dikembalikan.');
            loadTab(currentTab, false);
        } else {
            showToast(res.error || 'Gagal memproses pengembalian.', false);
        }
    }

    async function deletePinjam(idPinjam) {
        if (!confirm('Hapus transaksi peminjaman #' + idPinjam + '? Stok buku akan disesuaikan otomatis.')) return;
        const fd = new FormData();
        fd.append('id_pinjam', idPinjam);
        const res = await postApi('delete_pinjam', fd);
        if (res.ok) {
            showToast(res.message || 'Transaksi dihapus.');
            loadTab(currentTab, false);
        } else {
            showToast(res.error || 'Gagal menghapus transaksi.', false);
        }
    }

    async function deletePustakawan(id, nama) {
        if (!confirm('Hapus akun petugas "' + nama + '"?')) return;
        const fd = new FormData();
        fd.append('id_pustakawan', id);
        const res = await postApi('delete_pustakawan', fd);
        if (res.ok) {
            showToast(res.message || 'Petugas dihapus.');
            loadTab(currentTab, false);
        } else {
            showToast(res.error || 'Gagal menghapus petugas.', false);
        }
    }

    // --- Flipbook Actions ---
    function openModalFlipbook() {
        const modalEl = document.getElementById('modalFlipbook');
        const form    = document.getElementById('formFlipbook');
        if (!modalEl || !form) return;
        form.reset();
        document.getElementById('fb_cover_data').value = '';
        document.getElementById('fb_jml_hal').value = '0';
        const prev = document.getElementById('fbCoverPreviewBox');
        if (prev) prev.innerHTML = '<span class="small text-muted text-center px-2"><i class="bi bi-file-earmark-pdf fs-2 d-block mb-1 opacity-50"></i>Pilih PDF</span>';
        const info = document.getElementById('fbPdfMetaInfo');
        if (info) info.textContent = 'Cover halaman 1 & jumlah halaman akan dideteksi otomatis.';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    async function approveFlipbook(id, judul) {
        if (!confirm('Setujui & tayangkan Flipbook "' + judul + '" di ePerpus siswa?')) return;
        const fd = new FormData();
        fd.append('id', id);
        const res = await postApi('approve_flipbook', fd);
        if (res.ok) {
            showToast(res.message || 'Flipbook disetujui.');
            loadTab('flipbook', false);
        } else {
            showToast(res.error || 'Gagal menyetujui flipbook.', false);
        }
    }

    async function rejectFlipbook(id, judul) {
        const catatan = prompt('Masukkan alasan / catatan revisi untuk guru ("' + judul + '"):', 'Mohon lengkapi judul/halaman PDF.');
        if (catatan === null) return;
        const fd = new FormData();
        fd.append('id', id);
        fd.append('catatan', catatan.trim() || 'Perlu revisi oleh guru.');
        const res = await postApi('reject_flipbook', fd);
        if (res.ok) {
            showToast(res.message || 'Flipbook ditolak.');
            loadTab('flipbook', false);
        } else {
            showToast(res.error || 'Gagal menolak flipbook.', false);
        }
    }

    async function deleteFlipbook(id, judul) {
        if (!confirm('Hapus permanen Flipbook "' + judul + '"?')) return;
        const fd = new FormData();
        fd.append('id', id);
        const res = await postApi('delete_flipbook', fd);
        if (res.ok) {
            showToast(res.message || 'Flipbook dihapus.');
            loadTab('flipbook', false);
        } else {
            showToast(res.error || 'Gagal menghapus flipbook.', false);
        }
    }

    // --- Init Global Listeners ---
    document.addEventListener('DOMContentLoaded', () => {
        bindTabEvents();
        syncStatsFromDOM();

        // Sidebar navigation clicks
        document.querySelectorAll('.prp-nav-link[data-tab]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                loadTab(btn.dataset.tab, true);
            });
        });

        // Mobile drawer toggle & Desktop collapse toggle
        const btnMenu = document.getElementById('prpBtnMenu');
        if (btnMenu) btnMenu.addEventListener('click', () => toggleDrawer());
        if (backdrop) backdrop.addEventListener('click', () => toggleDrawer(false));

        const btnCollapse = document.getElementById('prpBtnCollapse');
        if (localStorage.getItem('prp_sb_collapsed') === '1') {
            document.body.classList.add('prp-sb-collapsed');
        }
        if (btnCollapse) {
            btnCollapse.addEventListener('click', () => {
                const collapsed = document.body.classList.toggle('prp-sb-collapsed');
                localStorage.setItem('prp_sb_collapsed', collapsed ? '1' : '0');
            });
        }

        // Browser back/forward
        window.addEventListener('popstate', (e) => {
            const st = e.state || {};
            const tab = st.tab || new URLSearchParams(window.location.search).get('tab') || 'beranda';
            loadTab(tab, false, st.extraParams || {});
        });

        // Form Buku submit
        const formBuku = document.getElementById('formBuku');
        if (formBuku) {
            formBuku.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = document.getElementById('btnSaveBuku');
                if (btn) btn.disabled = true;
                try {
                    const res = await postApi('save_buku', new FormData(formBuku));
                    if (res.ok) {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalBuku')).hide();
                        showToast(res.message || 'Buku disimpan.');
                        loadTab(currentTab, false);
                    } else {
                        showToast(res.error || 'Gagal menyimpan buku.', false);
                    }
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }

        // Autocomplete Siswa di Modal Pinjam
        const inpSiswa = document.getElementById('pinjam_search_siswa');
        const boxSiswa = document.getElementById('pinjamSiswaResults');
        const hidSiswa = document.getElementById('pinjam_id_siswa');
        const selSiswa = document.getElementById('pinjamSiswaSelected');
        if (inpSiswa && boxSiswa) {
            inpSiswa.addEventListener('input', () => {
                const q = inpSiswa.value.trim();
                hidSiswa.value = '';
                if (selSiswa) selSiswa.classList.add('d-none');
                clearTimeout(siswaTimer);
                if (q.length < 2) {
                    boxSiswa.classList.add('d-none');
                    boxSiswa.innerHTML = '';
                    return;
                }
                siswaTimer = setTimeout(async () => {
                    try {
                        const r = await fetch('index.php?api=1&act=search_siswa&q=' + encodeURIComponent(q));
                        const d = await r.json();
                        boxSiswa.innerHTML = '';
                        if (!d.ok || !d.items || d.items.length === 0) {
                            boxSiswa.innerHTML = '<div class="p-2 small text-muted text-center">Siswa tidak ditemukan</div>';
                        } else {
                            d.items.forEach((s) => {
                                const row = document.createElement('div');
                                row.className = 'prp-autocomplete-item';
                                row.innerHTML = '<div class="fw-semibold text-dark"></div><div class="small text-muted"></div>';
                                row.children[0].textContent = s.nama;
                                row.children[1].textContent = (s.kelas || '-') + (s.nis ? ' • NIS ' + s.nis : '');
                                row.addEventListener('click', () => {
                                    hidSiswa.value = s.id;
                                    inpSiswa.value = s.nama + ' (' + (s.kelas || '-') + ')';
                                    if (selSiswa) {
                                        selSiswa.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Terpilih: ' + s.nama + ' — ' + (s.kelas || '-');
                                        selSiswa.classList.remove('d-none');
                                    }
                                    boxSiswa.classList.add('d-none');
                                });
                                boxSiswa.appendChild(row);
                            });
                        }
                        boxSiswa.classList.remove('d-none');
                    } catch (_) {}
                }, 220);
            });
            document.addEventListener('click', (e) => {
                if (!boxSiswa.contains(e.target) && e.target !== inpSiswa) {
                    boxSiswa.classList.add('d-none');
                }
            });
        }

        // Form Pinjam submit
        const formPinjam = document.getElementById('formPinjam');
        if (formPinjam) {
            formPinjam.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!document.getElementById('pinjam_id_siswa').value) {
                    showToast('Silakan pilih siswa dari daftar pencarian terlebih dahulu.', false);
                    return;
                }
                const btn = document.getElementById('btnSavePinjam');
                if (btn) btn.disabled = true;
                try {
                    const res = await postApi('save_pinjam', new FormData(formPinjam));
                    if (res.ok) {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalPinjam')).hide();
                        showToast(res.message || 'Peminjaman berhasil dicatat.');
                        loadTab(currentTab, false);
                    } else {
                        showToast(res.error || 'Gagal mencatat peminjaman.', false);
                    }
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }

        // Form Pustakawan submit
        const formPst = document.getElementById('formPustakawan');
        if (formPst) {
            formPst.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = document.getElementById('btnSavePst');
                if (btn) btn.disabled = true;
                try {
                    const res = await postApi('save_pustakawan', new FormData(formPst));
                    if (res.ok) {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalPustakawan')).hide();
                        showToast(res.message || 'Data petugas disimpan.');
                        loadTab(currentTab, false);
                    } else {
                        showToast(res.error || 'Gagal menyimpan petugas.', false);
                    }
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }
        // Form Flipbook: auto-cover halaman 1 PDF via PDF.js + submit
        const inpPdf = document.getElementById('fb_file_pdf');
        if (inpPdf) {
            inpPdf.addEventListener('change', async () => {
                const file = inpPdf.files && inpPdf.files[0];
                if (!file || typeof pdfjsLib === 'undefined') return;
                const info = document.getElementById('fbPdfMetaInfo');
                const prev = document.getElementById('fbCoverPreviewBox');
                if (info) info.textContent = 'Membaca halaman 1 PDF untuk cover otomatis...';
                try {
                    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                    const arrBuf = await file.arrayBuffer();
                    const pdf = await pdfjsLib.getDocument({ data: arrBuf }).promise;
                    document.getElementById('fb_jml_hal').value = pdf.numPages;
                    const page = await pdf.getPage(1);
                    const vp = page.getViewport({ scale: 0.6 });
                    const canvas = document.createElement('canvas');
                    canvas.width = vp.width;
                    canvas.height = vp.height;
                    await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
                    const dataUrl = canvas.toDataURL('image/jpeg', 0.82);
                    document.getElementById('fb_cover_data').value = dataUrl;
                    if (prev) prev.innerHTML = '<img src="' + dataUrl + '" style="width:100%;height:100%;object-fit:cover;">';
                    if (info) info.textContent = 'Terdeteksi ' + pdf.numPages + ' halaman • Cover otomatis siap!';
                } catch (e) {
                    if (info) info.textContent = 'PDF siap diupload (cover otomatis tidak tersedia).';
                }
            });
        }

        const formFlip = document.getElementById('formFlipbook');
        if (formFlip) {
            formFlip.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = document.getElementById('btnSaveFlipbook');
                if (btn) btn.disabled = true;
                try {
                    const res = await postApi('save_flipbook', new FormData(formFlip));
                    if (res.ok) {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFlipbook')).hide();
                        showToast(res.message || 'Flipbook dipublikasikan.');
                        loadTab('flipbook', false);
                    } else {
                        showToast(res.error || 'Gagal mengunggah flipbook.', false);
                    }
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }
    });

    window.prpApp = {
        switchTab: (tab) => loadTab(tab, true),
        refreshCurrent: () => loadTab(currentTab, false),
        openModalBuku,
        openModalPinjam,
        openModalPustakawan,
        openModalFlipbook,
        deleteBuku,
        kembalikanBuku,
        deletePinjam,
        deletePustakawan,
        approveFlipbook,
        rejectFlipbook,
        deleteFlipbook
    };
})();
