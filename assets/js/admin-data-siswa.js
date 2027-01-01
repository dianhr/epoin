/**
 * SPA Modular Controller — Manajemen Data Siswa (Admin)
 * - Filter live, debounce search, pagination tanpa reload halaman
 * - Optimasi foto 3 lapis: thumbnail cache 96x96, toggle Tampilkan/Sembunyikan Foto (avatar inisial), lightbox full-res
 * - Aksi Generate User, Reset Siswa, Bulk Generate, & Bulk Hapus via AJAX
 */
(function () {
    'use strict';

    const cfg = window.DS_SPA_CONFIG || {};
    const state = {
        page: Number(cfg.initialPage || 1),
        limit: Number(cfg.initialLimit || 25),
        filter_tingkat: String(cfg.initialTingkat || ''),
        filter_jurusan: Number(cfg.initialJurusan || 0),
        filter_kelas: Number(cfg.initialKelas || 0),
        filter_akun: String(cfg.initialAkun || ''),
        q: String(cfg.initialQ || ''),
        showPhotos: true,
        selectedIds: new Set(),
        rows: [],
    };

    try {
        const savedPhotoPref = localStorage.getItem('ds_show_photos');
        if (savedPhotoPref === '0') state.showPhotos = false;
    } catch (e) {}

    let activeAbort = null;
    let searchTimer = null;

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getInitials(name) {
        const parts = String(name || 'S').trim().split(/\s+/).filter(Boolean);
        if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
        return String(name || 'S').trim().slice(0, 2).toUpperCase();
    }

    const avatarPalette = ['#059669', '#0284c7', '#7c3aed', '#d97706', '#dc2626', '#0f766e', '#2563eb'];
    function avatarColor(id) {
        return avatarPalette[Math.abs(Number(id || 0)) % avatarPalette.length];
    }

    function showToast(type, msg) {
        const host = document.getElementById('dsAlertHost');
        if (!host) return;
        const cls = type === 'success' ? 'alert-success' : (type === 'danger' ? 'alert-danger' : (type === 'warning' ? 'alert-warning' : 'alert-info'));
        host.innerHTML =
            '<div class="alert ' + cls + ' alert-dismissible fade show rounded-4 py-2 px-3 small mb-3" role="alert">' +
                '<div>' + esc(msg) + '</div>' +
                '<button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>' +
            '</div>';
    }

    function syncUrl() {
        try {
            const u = new URL(window.location.href);
            u.searchParams.set('limit', String(state.limit));
            if (state.page > 1) u.searchParams.set('page', String(state.page)); else u.searchParams.delete('page');
            if (state.filter_tingkat) u.searchParams.set('filter_tingkat', state.filter_tingkat); else u.searchParams.delete('filter_tingkat');
            if (state.filter_jurusan > 0) u.searchParams.set('filter_jurusan', String(state.filter_jurusan)); else u.searchParams.delete('filter_jurusan');
            if (state.filter_kelas > 0) u.searchParams.set('filter_kelas', String(state.filter_kelas)); else u.searchParams.delete('filter_kelas');
            if (state.filter_akun) u.searchParams.set('filter_akun', state.filter_akun); else u.searchParams.delete('filter_akun');
            if (state.q) u.searchParams.set('q', state.q); else u.searchParams.delete('q');
            window.history.replaceState(null, '', u.toString());
        } catch (e) {}
    }

    function updateSelectedCount() {
        const cntEl = document.getElementById('dsSelectedCount');
        const btnGen = document.getElementById('dsBtnBulkGen');
        const btnDel = document.getElementById('dsBtnBulkDel');
        const n = state.selectedIds.size;
        if (cntEl) cntEl.textContent = n > 0 ? (n + ' dipilih') : '';
        if (btnGen) btnGen.disabled = (n === 0);
        if (btnDel) btnDel.disabled = (n === 0);
    }

    function renderSkeleton() {
        const tbody = document.getElementById('dsTableBody');
        if (!tbody) return;
        let h = '';
        for (let i = 0; i < 6; i++) {
            h += '<tr><td colspan="10" class="py-3"><div class="ds-skel"></div></td></tr>';
        }
        tbody.innerHTML = h;
    }

    function renderPhotoCell(row) {
        if (!state.showPhotos || !row.has_foto) {
            const bg = avatarColor(row.id_siswa);
            const ini = esc(getInitials(row.nama_siswa));
            if (row.has_foto) {
                return '<button type="button" class="ds-avatar-btn" style="background:' + bg + ';" title="Klik untuk melihat foto asli" onclick="dsOpenPhoto(' + row.id_siswa + ')">' + ini + '</button>';
            }
            return '<span class="ds-avatar" style="background:' + bg + '; opacity:0.65;" title="Belum ada foto">' + ini + '</span>';
        }
        return '<img src="' + esc(row.thumb_url) + '" alt="' + esc(row.nama_siswa) + '" class="ds-thumb" loading="lazy" decoding="async" onclick="dsOpenPhoto(' + row.id_siswa + ')" onerror="this.onerror=null;this.src=\'../assets/img/default-user.png\';">';
    }

    function renderRows(rows, offset) {
        const tbody = document.getElementById('dsTableBody');
        if (!tbody) return;
        const selAll = document.getElementById('dsSelectAll');
        if (selAll) selAll.checked = false;

        if (!rows || rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted py-5">Tidak ada data siswa yang cocok dengan filter.</td></tr>';
            updateSelectedCount();
            return;
        }

        let html = '';
        rows.forEach(function (r, idx) {
            const no = offset + idx + 1;
            const checked = state.selectedIds.has(r.id_siswa) ? ' checked' : '';

            let akunHtml = '<span class="badge bg-secondary-subtle text-secondary rounded-pill">Belum Punya</span>';
            if (r.username && r.level) {
                if (r.level === 'km') {
                    akunHtml = '<span class="badge bg-primary rounded-pill me-1">KM</span><code class="text-dark">' + esc(r.username) + '</code>';
                } else {
                    akunHtml = '<span class="badge bg-success-subtle text-success rounded-pill me-1">Siswa</span><code class="text-dark">' + esc(r.username) + '</code>';
                }
            }

            const kmBadge = r.is_km
                ? '<span class="badge bg-primary-subtle text-primary rounded-pill">KM</span>'
                : '<span class="text-muted">-</span>';

            const fkParam = state.filter_kelas > 0 ? ('&filter_kelas=' + state.filter_kelas) : '';
            const resetBtn = (r.username || r.level)
                ? '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="dsResetSiswa(' + r.id_siswa + ')" title="Reset Akun User"><i class="bi bi-arrow-counterclockwise"></i></button>'
                : '';

            html +=
                '<tr>' +
                    '<td class="text-center"><input type="checkbox" class="form-check-input ds-row-cb" value="' + r.id_siswa + '"' + checked + '></td>' +
                    '<td class="text-center text-muted">' + no + '</td>' +
                    '<td class="text-center">' + renderPhotoCell(r) + '</td>' +
                    '<td>' +
                        '<div class="fw-bold text-dark">' + esc(r.nama_siswa) + '</div>' +
                        '<div class="text-muted" style="font-size:0.74rem;">NIS: ' + esc(r.nis || '-') + ' &bull; NISN: ' + esc(r.nisn || '-') + '</div>' +
                    '</td>' +
                    '<td class="fw-semibold text-success">' + esc(r.nama_kelas) + '</td>' +
                    '<td class="text-center">' + esc(r.agama) + '</td>' +
                    '<td class="text-center">' + kmBadge + '</td>' +
                    '<td>' + akunHtml + '</td>' +
                    '<td class="text-center text-nowrap">' +
                        '<div class="d-inline-flex gap-1">' +
                            '<a href="edit_siswa.php?id=' + r.id_siswa + fkParam + '" class="btn btn-sm btn-primary py-0 px-2" title="Edit Siswa"><i class="bi bi-pencil"></i></a>' +
                            '<a href="../dashboard/detail_siswa.php?id=' + r.id_siswa + fkParam + '" class="btn btn-sm btn-info text-white py-0 px-2" title="Detail Siswa"><i class="bi bi-eye"></i></a>' +
                            '<a href="upload_foto_siswa.php?id=' + r.id_siswa + '" class="btn btn-sm btn-success py-0 px-2" title="Upload Foto"><i class="bi bi-camera"></i></a>' +
                            '<button type="button" class="btn btn-sm btn-warning text-dark py-0 px-2" onclick="dsGenerateUser(' + r.id_siswa + ')" title="Generate Akun User"><i class="bi bi-person-plus"></i></button>' +
                            resetBtn +
                            '<button type="button" class="btn btn-sm btn-danger py-0 px-2" onclick="dsDeleteSingle(' + r.id_siswa + ')" title="Hapus Siswa"><i class="bi bi-trash"></i></button>' +
                        '</div>' +
                    '</td>' +
                '</tr>';
        });

        tbody.innerHTML = html;

        tbody.querySelectorAll('.ds-row-cb').forEach(function (cb) {
            cb.addEventListener('change', function () {
                const sid = Number(this.value);
                if (this.checked) state.selectedIds.add(sid);
                else state.selectedIds.delete(sid);
                updateSelectedCount();
            });
        });
        updateSelectedCount();
    }

    function renderPagination(pg) {
        const infoEl = document.getElementById('dsPageInfo');
        const ulEl   = document.getElementById('dsPagination');
        const total = Number(pg.total || 0);
        const start = total > 0 ? (Number(pg.offset || 0) + 1) : 0;
        const end   = Math.min(total, Number(pg.offset || 0) + Number(pg.limit || 25));

        if (infoEl) {
            infoEl.textContent = 'Menampilkan ' + start.toLocaleString('id-ID') + '–' + end.toLocaleString('id-ID') + ' dari ' + total.toLocaleString('id-ID') + ' siswa';
        }
        if (!ulEl) return;

        const tp = Number(pg.total_pages || 1);
        const cp = Number(pg.page || 1);
        if (tp <= 1) {
            ulEl.innerHTML = '';
            return;
        }

        let h = '<li class="page-item ' + (cp <= 1 ? 'disabled' : '') + '"><button type="button" class="page-link" onclick="dsGoPage(' + (cp - 1) + ')">&laquo;</button></li>';
        const s = Math.max(1, cp - 2);
        const e = Math.min(tp, cp + 2);
        if (s > 1) {
            h += '<li class="page-item"><button type="button" class="page-link" onclick="dsGoPage(1)">1</button></li>';
            if (s > 2) h += '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
        for (let i = s; i <= e; i++) {
            h += '<li class="page-item ' + (i === cp ? 'active' : '') + '"><button type="button" class="page-link" onclick="dsGoPage(' + i + ')">' + i + '</button></li>';
        }
        if (e < tp) {
            if (e < tp - 1) h += '<li class="page-item disabled"><span class="page-link">...</span></li>';
            h += '<li class="page-item"><button type="button" class="page-link" onclick="dsGoPage(' + tp + ')">' + tp + '</button></li>';
        }
        h += '<li class="page-item ' + (cp >= tp ? 'disabled' : '') + '"><button type="button" class="page-link" onclick="dsGoPage(' + (cp + 1) + ')">&raquo;</button></li>';
        ulEl.innerHTML = h;
    }

    function updateKpi(kpi) {
        if (!kpi) return;
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = Number(v || 0).toLocaleString('id-ID'); };
        set('kpiTotalSiswa', kpi.total_siswa);
        set('kpiPunyaAkun', kpi.punya_akun);
        set('kpiPunyaFoto', kpi.punya_foto);
        set('kpiTotalKm', kpi.total_km);
    }

    window.dsLoadData = function (resetPage) {
        if (resetPage) state.page = 1;
        syncUrl();

        if (activeAbort) {
            try { activeAbort.abort(); } catch (e) {}
        }
        activeAbort = new AbortController();
        renderSkeleton();

        const qs = new URLSearchParams({
            action: 'list',
            page: String(state.page),
            limit: String(state.limit),
            filter_tingkat: state.filter_tingkat,
            filter_jurusan: String(state.filter_jurusan),
            filter_kelas: String(state.filter_kelas),
            filter_akun: state.filter_akun,
            q: state.q,
        });

        fetch('api/data_siswa_api.php?' + qs.toString(), {
            credentials: 'same-origin',
            signal: activeAbort.signal,
        })
            .then(r => {
                if (r.status === 401) { window.location.href = '../login.php'; return null; }
                return r.json();
            })
            .then(res => {
                if (!res || res.status !== 'success') {
                    showToast('danger', (res && res.message) || 'Gagal memuat data siswa.');
                    return;
                }
                state.rows = Array.isArray(res.rows) ? res.rows : [];
                updateKpi(res.kpi);
                renderRows(state.rows, res.pagination ? res.pagination.offset : 0);
                renderPagination(res.pagination || {});
            })
            .catch(err => {
                if (err && err.name === 'AbortError') return;
                showToast('danger', 'Kesalahan jaringan saat memuat data siswa.');
            });
    };

    window.dsGoPage = function (p) {
        if (p < 1) return;
        state.page = p;
        window.dsLoadData(false);
    };

    function postAction(action, payloadObj) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('csrf_token', cfg.csrfToken || '');
        Object.keys(payloadObj || {}).forEach(k => {
            const v = payloadObj[k];
            if (Array.isArray(v)) {
                v.forEach(item => fd.append(k + '[]', String(item)));
            } else {
                fd.append(k, String(v));
            }
        });
        return fetch('api/data_siswa_api.php', {
            method: 'POST',
            credentials: 'same-origin',
            body: fd,
        }).then(r => r.json());
    }

    window.dsGenerateUser = function (idSiswa) {
        if (!confirm('Buatkan akun login untuk siswa ini?\nUsername = NIS, Password = siswa + 3 digit terakhir NIS')) return;
        postAction('generate_user', { id_siswa: idSiswa })
            .then(res => {
                showToast(res.status || 'info', res.message || 'Selesai.');
                window.dsLoadData(false);
            })
            .catch(() => showToast('danger', 'Gagal menghubungi server.'));
    };

    window.dsResetSiswa = function (idSiswa) {
        const row = state.rows.find(r => r.id_siswa === idSiswa);
        const nm = row ? row.nama_siswa : ('ID ' + idSiswa);
        if (!confirm('Reset status akun & hapus username milik ' + nm + '?')) return;
        postAction('reset_siswa', { id_siswa: idSiswa })
            .then(res => {
                showToast(res.status || 'info', res.message || 'Selesai.');
                window.dsLoadData(false);
            })
            .catch(() => showToast('danger', 'Gagal menghubungi server.'));
    };

    window.dsDeleteSingle = function (idSiswa) {
        const row = state.rows.find(r => r.id_siswa === idSiswa);
        const nm = row ? row.nama_siswa : ('ID ' + idSiswa);
        if (!confirm('Yakin ingin menghapus data siswa "' + nm + '" beserta akun loginnya?')) return;
        postAction('bulk_delete', { ids: [idSiswa] })
            .then(res => {
                state.selectedIds.delete(idSiswa);
                showToast(res.status || 'info', res.message || 'Selesai.');
                window.dsLoadData(false);
            })
            .catch(() => showToast('danger', 'Gagal menghubungi server.'));
    };

    window.dsBulkGenerate = function () {
        const ids = Array.from(state.selectedIds);
        if (!ids.length) { alert('Pilih minimal 1 siswa terlebih dahulu.'); return; }
        if (!confirm('Buatkan akun login untuk ' + ids.length + ' siswa terpilih?\nFormat: Username = NIS, Password = siswa + 3 digit terakhir NIS')) return;
        postAction('bulk_generate', { ids: ids })
            .then(res => {
                state.selectedIds.clear();
                showToast(res.status || 'info', res.message || 'Selesai.');
                window.dsLoadData(false);
            })
            .catch(() => showToast('danger', 'Gagal menghubungi server.'));
    };

    window.dsBulkDelete = function () {
        const ids = Array.from(state.selectedIds);
        if (!ids.length) { alert('Pilih minimal 1 siswa terlebih dahulu.'); return; }
        if (!confirm('Yakin ingin menghapus ' + ids.length + ' siswa terpilih beserta akun loginnya?')) return;
        postAction('bulk_delete', { ids: ids })
            .then(res => {
                state.selectedIds.clear();
                showToast(res.status || 'info', res.message || 'Selesai.');
                window.dsLoadData(false);
            })
            .catch(() => showToast('danger', 'Gagal menghubungi server.'));
    };

    window.dsOpenPhoto = function (idSiswa) {
        const row = state.rows.find(r => r.id_siswa === idSiswa);
        if (!row || !row.foto_url) return;
        const img = document.getElementById('dsPhotoModalImg');
        const title = document.getElementById('dsPhotoModalTitle');
        const sub = document.getElementById('dsPhotoModalSub');
        const upLink = document.getElementById('dsPhotoModalUpload');
        if (img) img.src = row.foto_url;
        if (title) title.textContent = row.nama_siswa;
        if (sub) sub.textContent = row.nama_kelas + ' • NIS: ' + (row.nis || '-') + ' • NISN: ' + (row.nisn || '-');
        if (upLink) upLink.href = 'upload_foto_siswa.php?id=' + row.id_siswa;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('dsPhotoModal')).show();
    };

    window.dsResetFilters = function () {
        state.filter_tingkat = '';
        state.filter_jurusan = 0;
        state.filter_kelas = 0;
        state.filter_akun = '';
        state.q = '';
        state.page = 1;
        const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
        setVal('dsSearchQ', '');
        setVal('dsFilterTingkat', '');
        setVal('dsFilterJurusan', '0');
        setVal('dsFilterKelas', '0');
        setVal('dsFilterAkun', '');
        window.dsLoadData(true);
    };

    document.addEventListener('DOMContentLoaded', function () {
        const togPhoto = document.getElementById('dsTogglePhotos');
        if (togPhoto) {
            togPhoto.checked = state.showPhotos;
            togPhoto.addEventListener('change', function () {
                state.showPhotos = this.checked;
                try { localStorage.setItem('ds_show_photos', state.showPhotos ? '1' : '0'); } catch (e) {}
                renderRows(state.rows, (state.page - 1) * state.limit);
            });
        }

        const selAll = document.getElementById('dsSelectAll');
        if (selAll) {
            selAll.addEventListener('change', function () {
                const checked = this.checked;
                document.querySelectorAll('.ds-row-cb').forEach(cb => {
                    cb.checked = checked;
                    const sid = Number(cb.value);
                    if (checked) state.selectedIds.add(sid);
                    else state.selectedIds.delete(sid);
                });
                updateSelectedCount();
            });
        }

        const bindSel = (id, key, isInt) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', function () {
                state[key] = isInt ? Number(this.value || 0) : String(this.value || '');
                window.dsLoadData(true);
            });
        };
        bindSel('dsFilterTingkat', 'filter_tingkat', false);
        bindSel('dsFilterJurusan', 'filter_jurusan', true);
        bindSel('dsFilterKelas', 'filter_kelas', true);
        bindSel('dsFilterAkun', 'filter_akun', false);
        bindSel('dsLimit', 'limit', true);

        const qEl = document.getElementById('dsSearchQ');
        if (qEl) {
            qEl.addEventListener('input', function () {
                state.q = this.value.trim();
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => window.dsLoadData(true), 280);
            });
        }

        window.dsLoadData(false);
    });
})();
