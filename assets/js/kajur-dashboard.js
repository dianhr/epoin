/**
 * SPA Modular Controller untuk Dashboard Kepala Program Keahlian (Kajur)
 */
(function () {
    const cfg = window.KAJUR_SPA_CONFIG || {};

    const HASH_TO_MODUL = {
        '#beranda-top':     'beranda',
        '#beranda':         'beranda',
        '#nilai-terbaik':   'nilai-terbaik',
        '#kiriman-absen':   'kiriman-absen',
        '#rekap':           'rekap',
        '#kehadiran-guru':  'kehadiran-guru',
        '#peringatan-dini': 'peringatan-dini',
        '#progres-nilai':   'progres-nilai',
        '#sebaran-dudi':    'sebaran-dudi',
        '#nilai-pkl':       'nilai-pkl',
    };

    const MODUL_TO_HASH = {
        'beranda':         '#beranda-top',
        'nilai-terbaik':   '#nilai-terbaik',
        'kiriman-absen':   '#kiriman-absen',
        'rekap':           '#rekap',
        'kehadiran-guru':  '#kehadiran-guru',
        'peringatan-dini': '#peringatan-dini',
        'progres-nilai':   '#progres-nilai',
        'sebaran-dudi':    '#sebaran-dudi',
        'nilai-pkl':       '#nilai-pkl',
    };

    const state = {
        idJurusan: Number(cfg.idJurusan || 0),
        namaJurusan: String(cfg.namaJurusan || ''),
        tglMulai: String(cfg.tglMulai || ''),
        tglSelesai: String(cfg.tglSelesai || ''),
        absRange: String(cfg.absRange || '30d'),
        activeModul: 'beranda',
    };

    const moduleCache = new Map();
    let activeAbortCtrl = null;
    let absChartInstance = null;

    // ===== SIDEBAR CONTROLS =====
    window.toggleKjSidebar = function (force) {
        const sb = document.getElementById('kjSidebar');
        const ov = document.getElementById('kjSbOverlay');
        if (!sb) return;
        const willOpen = typeof force === 'boolean' ? force : !sb.classList.contains('open');
        sb.classList.toggle('open', willOpen);
        if (ov) ov.classList.toggle('show', willOpen);
    };

    window.toggleKjDesktopSidebar = function (forceCollapsed) {
        const willCollapse = typeof forceCollapsed === 'boolean'
            ? forceCollapsed
            : !document.body.classList.contains('kj-sb-collapsed');
        document.body.classList.toggle('kj-sb-collapsed', willCollapse);
        try { localStorage.setItem('kj_sb_collapsed', willCollapse ? '1' : '0'); } catch (e) {}
    };

    window.handleKjSidebarToggle = function () {
        if (window.innerWidth >= 992) {
            window.toggleKjDesktopSidebar();
        } else {
            window.toggleKjSidebar();
        }
    };

    try {
        if (window.innerWidth >= 992 && localStorage.getItem('kj_sb_collapsed') === '1') {
            document.body.classList.add('kj-sb-collapsed');
        }
    } catch (e) {}

    // ===== HELPERS =====
    function getCacheKey(modul) {
        return [modul, state.idJurusan, state.tglMulai, state.tglSelesai, state.absRange].join('|');
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function updateExternalLinks() {
        const linkUkk = document.getElementById('kjLinkUkk');
        const linkEv  = document.getElementById('kjLinkEvaluasi');
        if (linkUkk) linkUkk.href = 'uji_kompetensi.php?pilih_jurusan=' + encodeURIComponent(state.idJurusan);
        if (linkEv)  linkEv.href  = 'monitoring_evaluasi.php?id_jurusan=' + encodeURIComponent(state.idJurusan);
    }

    function updateJurusanLabels() {
        const label = state.namaJurusan || '-';
        const heroEl = document.getElementById('kjHeroJurusan');
        const topEl  = document.getElementById('kjTopbarJurusan');
        const badgeEl = document.getElementById('kjSingleJurusanBadge');
        if (heroEl) heroEl.textContent = label;
        if (topEl)  topEl.textContent  = state.namaJurusan || 'Semua Jurusan';
        if (badgeEl) badgeEl.textContent = label;
        document.title = 'Dashboard Kajur - ' + (state.namaJurusan || 'Portal Kajur');
    }

    function updateSidebarBadges(badges) {
        if (!badges || typeof badges !== 'object') return;
        const map = {
            alert:   'kjBadgeAlert',
            progres: 'kjBadgeProgres',
            dudi:    'kjBadgeDudi',
            pkl:     'kjBadgePkl',
        };
        Object.keys(map).forEach(function (key) {
            if (typeof badges[key] === 'undefined') return;
            const el = document.getElementById(map[key]);
            if (!el) return;
            const val = Number(badges[key] || 0);
            el.textContent = String(val);
            if (key === 'alert' || key === 'progres') {
                el.classList.toggle('d-none', val <= 0);
            }
        });
    }

    function setActiveSidebar(modul) {
        const targetHash = MODUL_TO_HASH[modul] || '#beranda-top';
        const titleEl = document.getElementById('kjActiveTitle');
        document.querySelectorAll('.kj-sb-link[data-modul]').forEach(function (link) {
            const isAct = link.getAttribute('data-modul') === modul;
            link.classList.toggle('active', isAct);
            if (isAct && titleEl && link.dataset.title) {
                titleEl.textContent = link.dataset.title;
            }
        });
        if (window.location.hash !== targetHash) {
            try {
                history.replaceState(null, '', targetHash);
            } catch (e) {
                window.location.hash = targetHash;
            }
        }
    }

    function renderLoadingSkeleton(title) {
        const stage = document.getElementById('kjSpaStage');
        if (!stage) return;
        stage.innerHTML =
            '<div class="kj-spa-loading">' +
                '<div class="spinner-border text-success mb-3" role="status"></div>' +
                '<div class="fw-semibold text-dark">Memuat ' + escapeHtml(title || 'modul') + '...</div>' +
                '<div class="small mt-1">Mengambil data terbaru jurusan ' + escapeHtml(state.namaJurusan || '-') + '</div>' +
            '</div>';
    }

    // ===== MODULE-SPECIFIC BINDINGS =====
    function initKirimanAbsenChart(payload) {
        if (absChartInstance) {
            absChartInstance.destroy();
            absChartInstance = null;
        }
        const elAbsKj = document.getElementById('chartKjAbsensiKelas');
        if (!elAbsKj || typeof Chart === 'undefined' || !payload || !Array.isArray(payload.items) || payload.items.length === 0) {
            return;
        }
        const absItems = payload.items;
        const maxHari  = Math.max(1, payload.max_hari || 0);
        const labels   = absItems.map(function (i) { return i.kelas; });
        const vals     = absItems.map(function (i) { return i.hari; });
        const colors   = vals.map(function (v) {
            if (v <= 0) return '#ef4444';
            const ratio = v / maxHari;
            return ratio >= 0.75 ? '#10b981' : (ratio >= 0.4 ? '#f59e0b' : '#ef4444');
        });
        absChartInstance = new Chart(elAbsKj, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Jumlah Hari Kirim Absen',
                    data: vals,
                    backgroundColor: colors,
                    borderRadius: 6,
                    maxBarThickness: 32
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const it = absItems[ctx.dataIndex];
                                return ' ' + it.hari + ' hari kirim \u2022 ' + it.record + ' data absen \u2022 Terakhir: ' + it.terakhir;
                            }
                        }
                    }
                },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: 'Jumlah Hari Kirim' } },
                    x: { ticks: { autoSkip: false, maxRotation: 45, minRotation: 0, font: { size: 11 } } }
                }
            }
        });
    }

    function bindModuleInteractions(modul, meta) {
        const stage = document.getElementById('kjSpaStage');
        if (!stage) return;

        // Quick navigation buttons di Beranda
        stage.querySelectorAll('[data-kj-nav]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const targetHash = this.getAttribute('data-kj-nav');
                const targetMod  = HASH_TO_MODUL[targetHash] || 'beranda';
                loadModul(targetMod);
            });
        });

        // Date range form (Rekap Kehadiran, Kehadiran Guru, Peringatan Dini)
        const dateForm = stage.querySelector('#kjDateRangeForm');
        if (dateForm) {
            dateForm.addEventListener('submit', function (e) {
                e.preventDefault();
                const mInput = dateForm.querySelector('input[name="tgl_mulai"]');
                const sInput = dateForm.querySelector('input[name="tgl_selesai"]');
                if (mInput && mInput.value) state.tglMulai = mInput.value;
                if (sInput && sInput.value) state.tglSelesai = sInput.value;
                moduleCache.clear();
                loadModul(state.activeModul, true);
            });
        }

        // Kiriman Absen: range select + Chart.js
        if (modul === 'kiriman-absen') {
            const absSel = stage.querySelector('#kjAbsRangeSelect');
            if (absSel) {
                absSel.addEventListener('change', function () {
                    state.absRange = this.value;
                    loadModul('kiriman-absen', true);
                });
            }
            if (meta && meta.abs_payload) {
                initKirimanAbsenChart(meta.abs_payload);
            }
        }

        // Filter Kehadiran Guru
        if (modul === 'kehadiran-guru') {
            const filterKatGuru = stage.querySelector('#filter-kategori-guru');
            const filterKlsGuru = stage.querySelector('#filter-kelas-guru');
            const barisGuru     = stage.querySelectorAll('#tabel-kehadiran-guru tbody tr[data-kategori]');
            const kosongGuru    = stage.querySelector('#tidak-ada-hasil-guru');

            function applyGuruFilter() {
                const kat = filterKatGuru ? filterKatGuru.value : '';
                const kls = filterKlsGuru ? filterKlsGuru.value : '';
                let visible = 0;
                barisGuru.forEach(function (tr) {
                    const ok = (!kat || tr.dataset.kategori === kat) && (!kls || tr.dataset.kelas === kls);
                    tr.classList.toggle('d-none', !ok);
                    if (ok) visible++;
                });
                if (kosongGuru) kosongGuru.classList.toggle('d-none', visible > 0);
            }
            if (filterKatGuru) filterKatGuru.addEventListener('change', applyGuruFilter);
            if (filterKlsGuru) filterKlsGuru.addEventListener('change', applyGuruFilter);
        }

        // Filter Progres Keterisian Nilai per Kelas
        if (modul === 'progres-nilai') {
            const filterProgresKls = stage.querySelector('#filter-status-progres-kelas');
            if (filterProgresKls) {
                const rowsProgres = stage.querySelectorAll('#tabel-progres-kelas tbody tr.progres-kelas-row');
                filterProgresKls.addEventListener('change', function () {
                    const val = this.value;
                    rowsProgres.forEach(function (tr) {
                        const show = (val === 'all' || tr.dataset.status === val);
                        tr.classList.toggle('d-none', !show);
                        const det = document.getElementById(tr.dataset.detailId);
                        if (det && !show) {
                            det.classList.remove('show');
                        }
                    });
                });
            }
        }

        // Input Nilai PKL: search, filter kelas, dan simpan AJAX
        if (modul === 'nilai-pkl') {
            const filterKelasPkl     = stage.querySelector('#filter-kelas-pkl');
            const searchSiswaPkl     = stage.querySelector('#search-siswa-pkl');
            const btnCetakMassal     = stage.querySelector('#btn-cetak-massal-pkl');
            const barisPkl           = stage.querySelectorAll('#nilai-pkl tbody tr[data-kelas]');
            const pesanTidakAdaHasil = stage.querySelector('#tidak-ada-hasil-filter');

            function applyPklFilter() {
                const kelasVal = filterKelasPkl ? filterKelasPkl.value : '';
                const q        = (searchSiswaPkl ? searchSiswaPkl.value : '').trim().toLowerCase();
                if (btnCetakMassal) {
                    const baseHref = btnCetakMassal.getAttribute('data-base-href') || ('cetak_rapor_pkl.php?id_jurusan=' + state.idJurusan);
                    btnCetakMassal.href = kelasVal ? (baseHref + '&kelas=' + encodeURIComponent(kelasVal)) : baseHref;
                }
                let visible = 0;
                barisPkl.forEach(function (baris) {
                    const matchKelas  = !kelasVal || baris.dataset.kelas === kelasVal;
                    const matchSearch = !q || (baris.dataset.search || '').includes(q);
                    const cocok = matchKelas && matchSearch;
                    baris.classList.toggle('d-none', !cocok);
                    if (cocok) visible++;
                });
                if (pesanTidakAdaHasil) pesanTidakAdaHasil.classList.toggle('d-none', visible > 0);
            }
            if (filterKelasPkl) filterKelasPkl.addEventListener('change', applyPklFilter);
            if (searchSiswaPkl) searchSiswaPkl.addEventListener('input', applyPklFilter);

            // AJAX submit simpan nilai PKL tanpa reload halaman
            stage.querySelectorAll('.kj-pkl-save-form').forEach(function (form) {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    const btn = form.querySelector('button[type="submit"]');
                    const origHtml = btn ? btn.innerHTML : '';
                    if (btn) {
                        btn.disabled = true;
                        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                    }

                    const fd = new FormData(form);
                    fd.set('action', 'simpan_nilai_pkl');
                    fd.set('pilih_jurusan', String(state.idJurusan));

                    fetch('ajax_kajur.php', { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (res) {
                            const host = document.getElementById('kjPklAlertHost');
                            const ok = res && res.status === 'success';
                            if (host) {
                                host.innerHTML =
                                    '<div class="alert alert-' + (ok ? 'success' : 'danger') + ' alert-dismissible fade show py-2 small" role="alert">' +
                                        '<i class="bi bi-' + (ok ? 'check-circle-fill' : 'exclamation-triangle-fill') + ' me-1"></i>' +
                                        escapeHtml((res && res.message) || 'Terjadi kesalahan.') +
                                        '<button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>' +
                                    '</div>';
                            }
                            if (ok) {
                                const idPkl = form.getAttribute('data-id-pkl');
                                const cell = document.getElementById('pklNilaiCell_' + idPkl);
                                if (cell && res.nilai) {
                                    cell.innerHTML = '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 fs-6">' + escapeHtml(res.nilai) + '</span>';
                                }
                                const mNilai = document.getElementById('pklModalNilai_' + idPkl);
                                if (mNilai && res.nilai_2) mNilai.textContent = res.nilai_2;
                                const mCat = document.getElementById('pklModalCatatan_' + idPkl);
                                if (mCat) mCat.textContent = res.catatan || '-';

                                // Invalidasi cache modul yang bergantung pada nilai PKL
                                moduleCache.delete(getCacheKey('beranda'));
                                moduleCache.delete(getCacheKey('sebaran-dudi'));
                                moduleCache.delete(getCacheKey('nilai-pkl'));
                            }
                        })
                        .catch(function () {
                            const host = document.getElementById('kjPklAlertHost');
                            if (host) {
                                host.innerHTML = '<div class="alert alert-danger py-2 small">Gagal terhubung ke server saat menyimpan nilai PKL.</div>';
                            }
                        })
                        .finally(function () {
                            if (btn) {
                                btn.disabled = false;
                                btn.innerHTML = origHtml;
                            }
                        });
                });
            });
        }
    }

    // ===== CORE SPA LOADER =====
    function renderModulePayload(modul, data) {
        const stage = document.getElementById('kjSpaStage');
        if (!stage) return;

        if (data.nama_jurusan) {
            state.namaJurusan = data.nama_jurusan;
            updateJurusanLabels();
        }
        if (data.meta && data.meta.badges) {
            updateSidebarBadges(data.meta.badges);
        }

        stage.innerHTML = '<div class="kj-spa-fade">' + (data.html || '') + '</div>';
        bindModuleInteractions(modul, data.meta || {});
    }

    function loadModul(modul, forceRefresh) {
        if (!MODUL_TO_HASH[modul]) modul = 'beranda';
        state.activeModul = modul;
        setActiveSidebar(modul);

        const cacheKey = getCacheKey(modul);
        if (!forceRefresh && moduleCache.has(cacheKey)) {
            renderModulePayload(modul, moduleCache.get(cacheKey));
            return;
        }

        if (activeAbortCtrl) {
            try { activeAbortCtrl.abort(); } catch (e) {}
        }
        activeAbortCtrl = new AbortController();

        const activeLink = document.querySelector('.kj-sb-link[data-modul="' + modul + '"]');
        renderLoadingSkeleton(activeLink ? activeLink.dataset.title : modul);

        const params = new URLSearchParams({
            modul: modul,
            pilih_jurusan: String(state.idJurusan),
            tgl_mulai: state.tglMulai,
            tgl_selesai: state.tglSelesai,
            abs_range: state.absRange,
        });

        fetch('ajax_kajur.php?' + params.toString(), { signal: activeAbortCtrl.signal })
            .then(function (r) {
                if (r.status === 401) {
                    window.location.href = '../../login.php';
                    return null;
                }
                return r.json();
            })
            .then(function (data) {
                if (!data) return;
                if (data.status !== 'success') {
                    const stage = document.getElementById('kjSpaStage');
                    if (stage) {
                        stage.innerHTML = '<div class="alert alert-danger rounded-4"><i class="bi bi-exclamation-triangle-fill me-2"></i>' + escapeHtml(data.message || 'Gagal memuat modul.') + '</div>';
                    }
                    return;
                }
                moduleCache.set(cacheKey, data);
                renderModulePayload(modul, data);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                const stage = document.getElementById('kjSpaStage');
                if (stage) {
                    stage.innerHTML = '<div class="alert alert-danger rounded-4"><i class="bi bi-wifi-off me-2"></i>Terjadi kesalahan jaringan saat memuat modul. <button type="button" class="btn btn-sm btn-outline-danger ms-2 rounded-pill" onclick="window.reloadKjActiveModul()">Coba Lagi</button></div>';
                }
            });
    }

    window.reloadKjActiveModul = function () {
        loadModul(state.activeModul, true);
    };

    // ===== INIT EVENTS =====
    document.querySelectorAll('.kj-sb-link[data-modul]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            const modul = this.getAttribute('data-modul');
            loadModul(modul);
            window.toggleKjSidebar(false);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    });

    const selJurusan = document.getElementById('pilih_jurusan');
    if (selJurusan) {
        selJurusan.addEventListener('change', function () {
            state.idJurusan = Number(this.value || 0);
            const opt = this.options[this.selectedIndex];
            state.namaJurusan = opt ? opt.text.trim() : '';
            updateJurusanLabels();
            updateExternalLinks();
            moduleCache.clear();
            loadModul(state.activeModul, true);
        });
    }

    const btnRefresh = document.getElementById('btnKjRefresh');
    if (btnRefresh) {
        btnRefresh.addEventListener('click', function () {
            loadModul(state.activeModul, true);
        });
    }

    window.addEventListener('hashchange', function () {
        const mod = HASH_TO_MODUL[window.location.hash] || 'beranda';
        if (mod !== state.activeModul) {
            loadModul(mod);
        }
    });

    // Muat modul awal sesuai URL hash (default: beranda)
    const initialModul = HASH_TO_MODUL[window.location.hash] || 'beranda';
    updateExternalLinks();
    loadModul(initialModul);
})();
