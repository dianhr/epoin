/**
 * SPA Modular Controller & Sidebar Dinamis — Dashboard Wakasek Kesiswaan
 */
const KS_TAB_TITLES = {
    ews: 'Beranda — Deteksi Dini Presensi (EWS)',
    guru: 'Kehadiran Mengajar Guru',
    siswa: 'Kehadiran Siswa',
    osis: 'Kelola Pengurus OSIS',
    mpk: 'Kelola Pengurus MPK',
    satgas: 'Kelola Satgas Kedisiplinan',
    pelanggaran: 'Jenis & Bobot Pelanggaran',
    kegiatan: 'Kegiatan Kesiswaan',
    ekstra: 'Manajemen Ekstrakurikuler',
    saran: 'Kotak Saran Siswa',
    pantun: 'Manajemen Pantun Semangat SMK',
};

let ksCurrentTab = (window.KS_INITIAL_TAB || 'ews');
let ksActiveAbort = null;
const ksLoadedCache = {};

function escapeHtml(s) {
    return String(s == null ? '' : s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// =========================================================================
// SIDEBAR DESKTOP COLLAPSE & MOBILE DRAWER
// =========================================================================
function toggleKsSidebar(forceOpen) {
    const open = (typeof forceOpen === 'boolean') ? forceOpen : !document.body.classList.contains('ks-sb-open');
    document.body.classList.toggle('ks-sb-open', open);
}

function toggleKsDesktopSidebar() {
    const collapsed = document.body.classList.toggle('ks-sb-collapsed');
    try { localStorage.setItem('ks_sidebar_collapsed', collapsed ? '1' : '0'); } catch (e) {}
}

// =========================================================================
// SPA MODULAR TAB ENGINE
// =========================================================================
function updateKsSidebarActive(tabName) {
    document.querySelectorAll('.ks-sb-link[data-ks-tab]').forEach(btn => {
        btn.classList.toggle('active', btn.getAttribute('data-ks-tab') === tabName);
    });
    const titleEl = document.getElementById('ksTopbarTitle');
    if (titleEl && KS_TAB_TITLES[tabName]) {
        titleEl.textContent = KS_TAB_TITLES[tabName];
    }
}

function activateKsTab(tabName, extraParams, forceRefresh) {
    if (tabName === 'beranda') tabName = 'ews';
    if (!tabName || !KS_TAB_TITLES[tabName]) tabName = 'ews';
    ksCurrentTab = tabName;
    updateKsSidebarActive(tabName);
    toggleKsSidebar(false);

    // Sinkronkan URL (?tab=...) tanpa reload halaman
    try {
        const u = new URL(window.location.href);
        u.searchParams.set('tab', tabName);
        if (extraParams && typeof extraParams === 'object') {
            Object.keys(extraParams).forEach(k => {
                if (extraParams[k] !== undefined && extraParams[k] !== null) {
                    u.searchParams.set(k, String(extraParams[k]));
                }
            });
        }
        window.history.replaceState({ tab: tabName }, '', u.toString());
    } catch (e) {}

    const host = document.getElementById('ksTabHost');
    if (!host) return;

    const hasParams = extraParams && Object.keys(extraParams).length > 0;
    if (!forceRefresh && !hasParams && ksLoadedCache[tabName]) {
        host.innerHTML = ksLoadedCache[tabName];
        bindKsModuleEvents(tabName);
        return;
    }

    if (ksActiveAbort) {
        try { ksActiveAbort.abort(); } catch (e) {}
    }
    ksActiveAbort = new AbortController();

    host.innerHTML =
        '<div class="ks-spa-loading">' +
            '<div class="spinner-border text-success mb-2" role="status"></div>' +
            '<div class="fw-semibold small">Memuat modul ' + escapeHtml(KS_TAB_TITLES[tabName]) + '...</div>' +
        '</div>';

    const params = new URLSearchParams(Object.assign({ action: 'load_tab', tab: tabName }, extraParams || {}));
    fetch('ajax_kesiswaan.php?' + params.toString(), {
        credentials: 'same-origin',
        signal: ksActiveAbort.signal
    })
        .then(r => r.json())
        .then(res => {
            if (!res || res.status !== 'success') {
                host.innerHTML = '<div class="alert alert-danger rounded-4 small">' + escapeHtml((res && res.message) || 'Gagal memuat modul.') + '</div>';
                return;
            }
            const html = res.html || '';
            host.innerHTML = html;
            if (!hasParams) {
                ksLoadedCache[tabName] = html;
            }
            bindKsModuleEvents(tabName);
        })
        .catch(err => {
            if (err && err.name === 'AbortError') return;
            host.innerHTML =
                '<div class="alert alert-danger rounded-4 small">Terjadi kesalahan jaringan saat memuat modul. ' +
                '<button type="button" class="btn btn-sm btn-outline-danger rounded-pill ms-2" onclick="activateKsTab(\'' + tabName + '\', null, true)">Coba Lagi</button></div>';
        });
}

function trainKsEwsModel(btn) {
    if (!confirm('Latih ulang model ML EWS menggunakan data historis absensi, poin, dan konseling sekolah saat ini?')) return;
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Melatih Model...';
    }
    fetch('ajax_kesiswaan.php?action=train_ews_model', { method: 'POST', credentials: 'same-origin' })
        .then(r => r.json())
        .then(res => {
            alert((res && res.message) || 'Training selesai.');
            if (res && res.status === 'success') {
                loadKsEwsTab(true);
            }
        })
        .catch(() => alert('Terjadi kesalahan jaringan saat melatih model ML.'))
        .finally(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        });
}

// Alias kompatibilitas dengan tombol Analisis Ulang ML di tab_ews.php
function loadKsEwsTab(forceRefresh) {
    activateKsTab('ews', null, Boolean(forceRefresh));
}

function refreshActiveKsTab() {
    activateKsTab(ksCurrentTab, null, true);
}

// =========================================================================
// PER-MODULE EVENT BINDINGS
// =========================================================================
function bindKsModuleEvents(tabName) {
    if (tabName === 'guru') {
        const cariGuru = document.getElementById('cariGuruTbl');
        if (cariGuru && !cariGuru.dataset.ksBound) {
            cariGuru.dataset.ksBound = '1';
            cariGuru.addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                document.querySelectorAll('#tabelKehadiranGuru tbody tr').forEach(tr => {
                    tr.classList.toggle('d-none', q !== '' && !tr.textContent.toLowerCase().includes(q));
                });
            });
        }
    }

    if (['osis', 'mpk', 'satgas', 'ekstra'].includes(tabName)) {
        const el = document.getElementById('cari_' + tabName);
        if (el && !el.dataset.ksBound) {
            el.dataset.ksBound = '1';
            el.addEventListener('keydown', e => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    cariSiswaKs(tabName);
                }
            });
        }
    }

    if (tabName === 'kegiatan') {
        const fKat = document.getElementById('filterKegKat');
        const fSt  = document.getElementById('filterKegSt');
        if (fKat && !fKat.dataset.ksBound) { fKat.dataset.ksBound = '1'; fKat.addEventListener('change', filterKegiatanKs); }
        if (fSt && !fSt.dataset.ksBound)   { fSt.dataset.ksBound = '1';  fSt.addEventListener('change', filterKegiatanKs); }
    }

    if (tabName === 'pelanggaran') {
        const fKat = document.getElementById('filterJpKat');
        const fQ   = document.getElementById('cariJpInput');
        if (fKat && !fKat.dataset.ksBound) { fKat.dataset.ksBound = '1'; fKat.addEventListener('change', filterJenisPelanggaran); }
        if (fQ && !fQ.dataset.ksBound)     { fQ.dataset.ksBound = '1';   fQ.addEventListener('input', filterJenisPelanggaran); }
    }

    if (tabName === 'ews') {
        renderKsEwsWeeklyChart();
        ['ksEwsFilterLevel', 'ksEwsFilterFokus', 'ksEwsFilterKelas', 'ksEwsPerPage'].forEach(id => {
            const el = document.getElementById(id);
            if (el && !el.dataset.ksBound) {
                el.dataset.ksBound = '1';
                el.addEventListener('change', () => filterKsEws(1));
            }
        });
        const fQ = document.getElementById('ksEwsSearchInput');
        if (fQ && !fQ.dataset.ksBound) {
            fQ.dataset.ksBound = '1';
            fQ.addEventListener('input', () => filterKsEws(1));
        }
        filterKsEws(1);
    }
}

// =========================================================================
// EXISTING CRUD & FILTER HELPERS (100% PRESERVED)
// =========================================================================
function cariSiswaKs(target) {
    const q = (document.getElementById('cari_' + target)?.value || '').trim();
    const box = document.getElementById('hasil_' + target);
    if (!box) return;
    box.classList.remove('d-none');
    box.innerHTML = '<div class="p-2 text-center text-muted small">Mencari siswa...</div>';

    fetch('ajax_kesiswaan.php?action=cari_siswa&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(r => r.json())
        .then(res => {
            const list = (res && res.data) ? res.data : [];
            if (list.length === 0) {
                box.innerHTML = '<div class="p-2 text-center text-muted small">Siswa tidak ditemukan.</div>';
                return;
            }
            box.innerHTML = list.map(s =>
                '<div class="siswa-pick-item" onclick="pilihSiswaKs(\'' + target + '\', ' + Number(s.id_siswa) + ', \'' + escapeHtml(s.nama_siswa).replace(/'/g, "\\'") + '\', \'' + escapeHtml(s.nama_kelas || '-').replace(/'/g, "\\'") + '\')">' +
                    '<span><strong>' + escapeHtml(s.nama_siswa) + '</strong> <span class="text-muted">(' + escapeHtml(s.nama_kelas || '-') + ')</span></span>' +
                    '<span class="badge bg-light text-dark border">' + escapeHtml(s.nis || '-') + '</span>' +
                '</div>'
            ).join('');
        })
        .catch(() => {
            box.innerHTML = '<div class="p-2 text-center text-danger small">Gagal memuat data siswa.</div>';
        });
}

function pilihSiswaKs(target, id, nama, kelas) {
    const inp = document.getElementById('id_siswa_' + target);
    if (inp) inp.value = id;
    const badge = document.getElementById('badge_' + target);
    if (badge) {
        badge.classList.remove('d-none');
        badge.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i><strong>' + escapeHtml(nama) + '</strong> (' + escapeHtml(kelas) + ')';
    }
    const hasil = document.getElementById('hasil_' + target);
    if (hasil) hasil.classList.add('d-none');
}

function openModalKegiatan() {
    const today = window.KS_TODAY || '';
    document.getElementById('modalKegTitle').innerHTML = '<i class="bi bi-calendar-plus-fill me-2"></i>Tambah Kegiatan Kesiswaan';
    document.getElementById('keg_id').value = '0';
    document.getElementById('keg_nama').value = '';
    document.getElementById('keg_kat').value = 'OSIS';
    document.getElementById('keg_mulai').value = today;
    document.getElementById('keg_selesai').value = today;
    document.getElementById('keg_status').value = 'direncanakan';
    document.getElementById('keg_lokasi').value = '';
    document.getElementById('keg_pj').value = '';
    document.getElementById('keg_target').value = '';
    document.getElementById('keg_desk').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalKegiatanKs')).show();
}

function editKegiatan(btn) {
    const d = JSON.parse(btn.getAttribute('data-keg') || '{}');
    document.getElementById('modalKegTitle').innerHTML = '<i class="bi bi-pencil-square me-2"></i>Edit Kegiatan Kesiswaan';
    document.getElementById('keg_id').value = d.id_kegiatan || 0;
    document.getElementById('keg_nama').value = d.nama_kegiatan || '';
    document.getElementById('keg_kat').value = d.kategori || 'OSIS';
    document.getElementById('keg_mulai').value = d.tanggal_mulai || '';
    document.getElementById('keg_selesai').value = d.tanggal_selesai || d.tanggal_mulai || '';
    document.getElementById('keg_status').value = d.status || 'direncanakan';
    document.getElementById('keg_lokasi').value = d.lokasi || '';
    document.getElementById('keg_pj').value = d.penanggung_jawab || '';
    document.getElementById('keg_target').value = d.target_peserta || '';
    document.getElementById('keg_desk').value = d.deskripsi || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalKegiatanKs')).show();
}

function filterKegiatanKs() {
    const kat = document.getElementById('filterKegKat')?.value || '';
    const st = document.getElementById('filterKegSt')?.value || '';
    document.querySelectorAll('#tabelKegiatanKs tbody tr[data-kat]').forEach(tr => {
        const ok = (!kat || tr.dataset.kat === kat) && (!st || tr.dataset.st === st);
        tr.classList.toggle('d-none', !ok);
    });
}

function openEditJp(btn) {
    const d = JSON.parse(btn.getAttribute('data-jp') || '{}');
    document.getElementById('edit_jp_id').value = d.id_jenis || 0;
    document.getElementById('edit_jp_kat').value = d.kategori || 'Kedisiplinan';
    document.getElementById('edit_jp_kode').value = d.kode || '';
    document.getElementById('edit_jp_nama').value = d.nama_pelanggaran || '';
    document.getElementById('edit_jp_bobot').value = d.bobot ?? 5;
    document.getElementById('edit_jp_status').value = d.status || 'aktif';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditJp')).show();
}

function filterJenisPelanggaran() {
    const kat = document.getElementById('filterJpKat')?.value || '';
    const q = (document.getElementById('cariJpInput')?.value || '').trim().toLowerCase();
    document.querySelectorAll('#tabelJenisPelanggaran tbody tr[data-kat]').forEach(tr => {
        const okKat = !kat || tr.dataset.kat === kat;
        const okQ = !q || tr.textContent.toLowerCase().includes(q);
        tr.classList.toggle('d-none', !(okKat && okQ));
    });
}

function openEditEkstra(btn) {
    const d = JSON.parse(btn.getAttribute('data-ek') || '{}');
    document.getElementById('edit_ek_id').value = d.id || 0;
    document.getElementById('edit_ek_nama').value = d.nama_ekstra || '';
    document.getElementById('edit_ek_pembina').value = d.pembina || '';
    document.getElementById('edit_ek_jadwal').value = d.jadwal || '';
    document.getElementById('edit_ek_desk').value = d.deskripsi || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditEkstra')).show();
}

let ksEwsCurrentPage = 1;

function filterKsEws(page) {
    if (typeof page === 'number' && page >= 1) {
        ksEwsCurrentPage = page;
    } else if (page && typeof page === 'object') {
        ksEwsCurrentPage = 1;
    }

    const lvl     = (document.getElementById('ksEwsFilterLevel')?.value || '').trim();
    const fokus   = (document.getElementById('ksEwsFilterFokus')?.value || '').trim();
    const kelas   = (document.getElementById('ksEwsFilterKelas')?.value || '').trim();
    const q       = (document.getElementById('ksEwsSearchInput')?.value || '').trim().toLowerCase();
    const perPage = parseInt(document.getElementById('ksEwsPerPage')?.value || '10', 10) || 0;
    const tbl     = document.getElementById('tabelKsEws');
    if (!tbl) return;

    const allRows = Array.from(tbl.querySelectorAll('tbody tr[data-level]'));
    const matched = [];
    allRows.forEach(tr => {
        const okLvl   = !lvl   || tr.dataset.level === lvl;
        const okFokus = !fokus || tr.dataset.fokus === fokus;
        const okKelas = !kelas || tr.dataset.kelas === kelas;
        const okQ     = !q     || tr.textContent.toLowerCase().includes(q);
        if (okLvl && okFokus && okKelas && okQ) {
            matched.push(tr);
        } else {
            tr.classList.add('d-none');
        }
    });

    const total = matched.length;
    const totalPages = (perPage > 0) ? Math.max(1, Math.ceil(total / perPage)) : 1;
    if (ksEwsCurrentPage > totalPages) ksEwsCurrentPage = totalPages;
    if (ksEwsCurrentPage < 1) ksEwsCurrentPage = 1;

    const startIdx = (perPage > 0) ? (ksEwsCurrentPage - 1) * perPage : 0;
    const endIdx   = (perPage > 0) ? Math.min(total, startIdx + perPage) : total;

    matched.forEach((tr, idx) => {
        tr.classList.toggle('d-none', !(idx >= startIdx && idx < endIdx));
    });

    const cntEl  = document.getElementById('ksEwsVisibleCount');
    const infoEl = document.getElementById('ksEwsPageInfo');
    const btnsEl = document.getElementById('ksEwsPageBtns');
    const barEl  = document.getElementById('ksEwsPaginationBar');

    if (cntEl) cntEl.textContent = total.toLocaleString('id-ID') + ' siswa cocok';
    if (infoEl) {
        infoEl.textContent = total > 0
            ? ('Menampilkan ' + (startIdx + 1) + '–' + endIdx + ' dari ' + total.toLocaleString('id-ID') + ' siswa')
            : 'Tidak ada siswa yang cocok dengan filter.';
    }
    if (barEl) barEl.classList.toggle('d-none', allRows.length === 0);

    if (btnsEl) {
        if (totalPages <= 1) {
            btnsEl.innerHTML = '';
        } else {
            let html = '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" ' + (ksEwsCurrentPage <= 1 ? 'disabled' : '') + ' onclick="filterKsEws(' + (ksEwsCurrentPage - 1) + ')">&laquo; Prev</button>';
            const maxVisible = 5;
            let pStart = Math.max(1, ksEwsCurrentPage - 2);
            let pEnd   = Math.min(totalPages, pStart + maxVisible - 1);
            if (pEnd - pStart + 1 < maxVisible) pStart = Math.max(1, pEnd - maxVisible + 1);

            if (pStart > 1) {
                html += '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" onclick="filterKsEws(1)">1</button>';
                if (pStart > 2) html += '<span class="px-1 text-muted small">&hellip;</span>';
            }
            for (let p = pStart; p <= pEnd; p++) {
                const act = (p === ksEwsCurrentPage) ? 'btn-success text-white fw-bold' : 'btn-outline-secondary';
                html += '<button type="button" class="btn btn-sm ' + act + ' rounded-pill px-2" onclick="filterKsEws(' + p + ')">' + p + '</button>';
            }
            if (pEnd < totalPages) {
                if (pEnd < totalPages - 1) html += '<span class="px-1 text-muted small">&hellip;</span>';
                html += '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" onclick="filterKsEws(' + totalPages + ')">' + totalPages + '</button>';
            }
            html += '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" ' + (ksEwsCurrentPage >= totalPages ? 'disabled' : '') + ' onclick="filterKsEws(' + (ksEwsCurrentPage + 1) + ')">Next &raquo;</button>';
            btnsEl.innerHTML = html;
        }
    }
}

let ksEwsWeeklyChartInst = null;

function renderKsEwsWeeklyChart() {
    const canvas = document.getElementById('ksEwsWeeklyChart');
    const payloadEl = document.getElementById('ksEwsWeeklyPayload');
    if (!canvas || !payloadEl || typeof Chart === 'undefined') return;

    let rows = [];
    try { rows = JSON.parse(payloadEl.textContent || '[]'); } catch (e) { return; }
    if (!Array.isArray(rows) || rows.length === 0) return;

    if (ksEwsWeeklyChartInst) {
        try { ksEwsWeeklyChartInst.destroy(); } catch (e) {}
        ksEwsWeeklyChartInst = null;
    }

    const labels = rows.map(r => r.label || r.short_label || r.week_key);
    const dataTinggi = rows.map(r => Number(r.risiko_tinggi || 0));
    const dataSedang = rows.map(r => Number(r.risiko_sedang || 0));
    const dataAnomali = rows.map(r => Number(r.anomali_count || 0));

    ksEwsWeeklyChartInst = new Chart(canvas, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Risiko Tinggi (Kritis ≥70%)',
                    data: dataTinggi,
                    borderColor: '#dc2626',
                    backgroundColor: 'rgba(220, 38, 38, 0.12)',
                    borderWidth: 3,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#dc2626',
                    tension: 0.28,
                    fill: true,
                },
                {
                    label: 'Waspada (EWS 40%–69%)',
                    data: dataSedang,
                    borderColor: '#d97706',
                    backgroundColor: 'rgba(217, 119, 6, 0.10)',
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#d97706',
                    tension: 0.28,
                    fill: true,
                },
                {
                    label: 'Anomali Statistik (Z ≥ +1.5σ)',
                    data: dataAnomali,
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37, 99, 235, 0.08)',
                    borderWidth: 2.5,
                    borderDash: [6, 4],
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#2563eb',
                    tension: 0.28,
                    fill: false,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { boxWidth: 14, padding: 14, font: { size: 12, weight: '600' } }
                },
                tooltip: {
                    callbacks: {
                        label: function (ctx) {
                            return ' ' + ctx.dataset.label + ': ' + Number(ctx.parsed.y || 0).toLocaleString('id-ID') + ' siswa';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0 },
                    title: { display: true, text: 'Jumlah Siswa', font: { size: 11, weight: 'bold' } }
                },
                x: {
                    grid: { display: false },
                    ticks: { font: { size: 11 } }
                }
            }
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    // Restore preferensi collapse sidebar desktop
    try {
        if (localStorage.getItem('ks_sidebar_collapsed') === '1') {
            document.body.classList.add('ks-sb-collapsed');
        }
    } catch (e) {}

    // Simpan cache HTML SSR tab awal & bind event-nya
    const host = document.getElementById('ksTabHost');
    if (host && host.innerHTML.trim() !== '') {
        ksLoadedCache[ksCurrentTab] = host.innerHTML;
        bindKsModuleEvents(ksCurrentTab);
    }

    // Dukung hash #ews jika dibuka langsung
    if (window.location.hash === '#ews' && ksCurrentTab !== 'ews') {
        activateKsTab('ews');
    }
});

// Shared helpers untuk modul Pantun Penyemangat SMK (agar selalu aktif saat lazy-load SPA)
window.filterPantunTable = function () {
    const q = (document.getElementById('pantunFilterQ')?.value || '').trim().toLowerCase();
    const hari = (document.getElementById('pantunFilterHari')?.value || '').trim().toLowerCase();
    const tema = (document.getElementById('pantunFilterTema')?.value || '').trim().toLowerCase();
    document.querySelectorAll('#tblPantunSmk tbody tr.pantun-row').forEach(function (tr) {
        const okQ = !q || (tr.dataset.q || '').indexOf(q) !== -1;
        const okH = !hari || (tr.dataset.hari || '') === hari;
        const okT = !tema || (tr.dataset.tema || '') === tema;
        tr.style.display = (okQ && okH && okT) ? '' : 'none';
    });
};

window.openEditPantunModal = function (data) {
    const idEl = document.getElementById('editPantunId');
    if (!idEl) return;
    idEl.value = data.id || '';
    document.getElementById('editPantunIsi').value = data.isi || '';
    document.getElementById('editPantunHari').value = data.hari || 'semua';
    document.getElementById('editPantunTema').value = data.tema || 'Umum';
    document.getElementById('editPantunAktif').checked = !!data.aktif;
    const modalEl = document.getElementById('modalEditPantunSmk');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
};
