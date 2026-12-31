/**
 * SPA Controller — Deteksi Presensi & Poin Siswa (EWS / ML) Khusus Wali Kelas
 * Mendukung filter instan (Risiko, Fokus, Pencarian) dan pagination dinamis.
 */
(function () {
    let allItems = [];
    let currentPage = 1;

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function renderTable(page) {
        if (typeof page === 'number' && page >= 1) currentPage = page;

        const lvl     = (document.getElementById('wEwsFilterLevel')?.value || '').trim();
        const fokus   = (document.getElementById('wEwsFilterFokus')?.value || '').trim();
        const q       = (document.getElementById('wEwsSearch')?.value || '').trim().toLowerCase();
        const perPage = parseInt(document.getElementById('wEwsPerPage')?.value || '0', 10) || 0;

        const tbody      = document.getElementById('wEwsTbody');
        const mobileWrap = document.getElementById('wEwsMobileCards');
        const cntEl      = document.getElementById('wEwsVisibleCount');
        const barEl      = document.getElementById('wEwsPaginationBar');
        const infoEl     = document.getElementById('wEwsPageInfo');
        const btnsEl     = document.getElementById('wEwsPageBtns');
        if (!tbody && !mobileWrap) return;

        const filtered = allItems.filter(it => {
            if (lvl && it.level !== lvl) return false;
            if (fokus && it.fokus !== fokus) return false;
            if (q) {
                const hay = [
                    it.nama_siswa, it.nis, it.fokus_label, it.level_label,
                    (it.reasons || []).join(' '), it.rekomendasi
                ].join(' ').toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        const total = filtered.length;
        if (cntEl) cntEl.textContent = total.toLocaleString('id-ID') + ' siswa cocok';

        if (total === 0) {
            const emptyMsg = allItems.length === 0
                ? '<i class="bi bi-shield-check fs-2 text-success d-block mb-2"></i>Semua siswa di kelas perwalian Anda saat ini dalam status aman.'
                : 'Tidak ada siswa yang cocok dengan filter.';
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-5">' + emptyMsg + '</td></tr>';
            }
            if (mobileWrap) {
                mobileWrap.innerHTML = '<div class="text-center text-muted py-4 small">' + emptyMsg + '</div>';
            }
            if (barEl) barEl.classList.add('d-none');
            return;
        }

        const totalPages = (perPage > 0) ? Math.max(1, Math.ceil(total / perPage)) : 1;
        if (currentPage > totalPages) currentPage = totalPages;
        if (currentPage < 1) currentPage = 1;

        const startIdx = (perPage > 0) ? (currentPage - 1) * perPage : 0;
        const endIdx   = (perPage > 0) ? Math.min(total, startIdx + perPage) : total;
        const slice    = filtered.slice(startIdx, endIdx);

        if (tbody) {
            tbody.innerHTML = slice.map(it => {
                const barCls = it.level === 'tinggi' ? 'bg-danger' : (it.level === 'sedang' ? 'bg-warning' : 'bg-info');
                const badgeCls = it.level === 'tinggi' ? 'bg-danger text-white' : (it.level === 'sedang' ? 'bg-warning text-dark' : 'bg-info-subtle text-info-emphasis');
                const fokusBadge = it.fokus === 'kombinasi'
                    ? 'bg-danger-subtle text-danger'
                    : (it.fokus === 'kehadiran' ? 'bg-primary-subtle text-primary' : 'bg-warning-subtle text-warning-emphasis');

                const anomBadge = it.is_anomaly
                    ? '<span class="badge bg-dark-subtle text-dark" style="font-size:0.65rem;" title="Anomali Statistik Z-Score"><i class="bi bi-activity text-danger me-1"></i>Z = +' + Number(it.max_z || 0).toFixed(1) + '&sigma;</span>'
                    : '';

                const streakBadge = Number(it.max_alfa_streak || 0) >= 2
                    ? '<span class="badge bg-danger-subtle text-danger ms-1">Streak ' + Number(it.max_alfa_streak) + 'h</span>'
                    : '';

                const kasusHtml = Number(it.kasus_aktif || 0) > 0
                    ? '<div class="text-warning-emphasis fw-semibold"><i class="bi bi-folder-symlink me-1"></i>' + Number(it.kasus_aktif) + ' kasus BK aktif</div>'
                    : '';

                const reasonsHtml = (it.reasons || []).map(r =>
                    '<span class="badge bg-light text-dark border fw-normal" style="font-size:0.72rem;"><i class="bi bi-dot text-danger"></i>' + esc(r) + '</span>'
                ).join('');

                return (
                    '<tr>' +
                        '<td>' +
                            '<div class="d-flex align-items-center justify-content-between mb-1">' +
                                '<span class="fw-bold fs-6 text-dark">' + Number(it.risk_score || 0) + '%</span>' +
                                '<span class="badge rounded-pill ' + badgeCls + '" style="font-size:0.68rem;">' + esc(it.level_label) + '</span>' +
                            '</div>' +
                            '<div class="progress rounded-pill mb-1" style="height:7px;background:#e2e8f0;">' +
                                '<div class="progress-bar ' + barCls + ' rounded-pill" style="width:' + Number(it.risk_score || 0) + '%;"></div>' +
                            '</div>' +
                            anomBadge +
                        '</td>' +
                        '<td>' +
                            '<div class="fw-bold text-dark">' + esc(it.nama_siswa) + '</div>' +
                            '<div class="small text-muted">NIS ' + esc(it.nis || '-') + '</div>' +
                            '<div class="mt-1"><span class="badge ' + fokusBadge + ' rounded-pill" style="font-size:0.68rem;">' + esc(it.fokus_label) + '</span></div>' +
                        '</td>' +
                        '<td class="small text-nowrap">' +
                            '<div><span class="text-muted">Alfa 14h / Total:</span> <strong class="' + (Number(it.alfa_14d) >= 2 ? 'text-danger' : 'text-dark') + '">' + Number(it.alfa_14d || 0) + '</strong> / ' + Number(it.alfa_total || 0) + streakBadge + '</div>' +
                            '<div><span class="text-muted">Poin 30h / Total:</span> <strong class="' + (Number(it.poin_total) >= 20 ? 'text-danger' : 'text-dark') + '">+' + Number(it.poin_30d || 0) + '</strong> / ' + Number(it.poin_total || 0) + '</div>' +
                            kasusHtml +
                        '</td>' +
                        '<td style="min-width:250px;">' +
                            '<div class="d-flex flex-wrap gap-1 mb-1">' + reasonsHtml + '</div>' +
                            '<div class="small text-success fw-semibold"><i class="bi bi-lightbulb-fill text-warning me-1"></i>' + esc(it.rekomendasi) + '</div>' +
                        '</td>' +
                        '<td class="text-center text-nowrap">' +
                            '<a href="../dashboard/rapor/input_catatan_walas.php" class="btn btn-sm btn-outline-success rounded-pill px-3" title="Tulis Catatan Wali Kelas">' +
                                '<i class="bi bi-journal-text me-1"></i>Catatan Walas' +
                            '</a>' +
                        '</td>' +
                    '</tr>'
                );
            }).join('');
        }

        if (mobileWrap) {
            mobileWrap.innerHTML = '<div class="d-flex flex-column gap-3">' + slice.map(it => {
                const risk = Number(it.risk_score || 0);
                const barCls = it.level === 'tinggi' ? 'bg-danger' : (it.level === 'sedang' ? 'bg-warning' : 'bg-info');
                const badgeCls = it.level === 'tinggi' ? 'bg-danger text-white' : (it.level === 'sedang' ? 'bg-warning text-dark' : 'bg-info-subtle text-info-emphasis');
                const borderTop = it.level === 'tinggi' ? '#dc2626' : (it.level === 'sedang' ? '#f59e0b' : '#0ea5e9');
                const fokusBadge = it.fokus === 'kombinasi'
                    ? 'bg-danger-subtle text-danger'
                    : (it.fokus === 'kehadiran' ? 'bg-primary-subtle text-primary' : 'bg-warning-subtle text-warning-emphasis');

                const anomBadge = it.is_anomaly
                    ? '<span class="badge bg-dark-subtle text-dark" style="font-size:0.68rem;"><i class="bi bi-activity text-danger me-1"></i>Z = +' + Number(it.max_z || 0).toFixed(1) + '&sigma;</span>'
                    : '';

                const streakBadge = Number(it.max_alfa_streak || 0) >= 2
                    ? '<span class="badge bg-danger-subtle text-danger" style="font-size:0.68rem;">Streak ' + Number(it.max_alfa_streak) + 'h</span>'
                    : '';

                const kasusBadge = Number(it.kasus_aktif || 0) > 0
                    ? '<span class="badge bg-warning-subtle text-warning-emphasis" style="font-size:0.68rem;"><i class="bi bi-folder-symlink me-1"></i>' + Number(it.kasus_aktif) + ' kasus BK</span>'
                    : '';

                const reasonsHtml = (it.reasons || []).map(r =>
                    '<span class="badge bg-light text-dark border fw-normal text-wrap text-start" style="font-size:0.74rem;"><i class="bi bi-dot text-danger"></i>' + esc(r) + '</span>'
                ).join('');

                return (
                    '<div class="ews-mobile-card" style="border-top: 3px solid ' + borderTop + ';">' +
                        '<div class="ews-mc-header">' +
                            '<div class="flex-grow-1 min-w-0">' +
                                '<div class="ews-mc-name">' + esc(it.nama_siswa) + '</div>' +
                                '<div class="ews-mc-sub">NIS ' + esc(it.nis || '-') + '</div>' +
                                '<div class="d-flex flex-wrap gap-1 mt-1">' +
                                    '<span class="badge ' + fokusBadge + ' rounded-pill" style="font-size:0.68rem;">' + esc(it.fokus_label) + '</span>' +
                                    anomBadge + streakBadge + kasusBadge +
                                '</div>' +
                            '</div>' +
                            '<div class="ews-mc-score-box">' +
                                '<div class="ews-mc-score-num">' + risk + '%</div>' +
                                '<span class="badge rounded-pill ' + badgeCls + '" style="font-size:0.68rem;">' + esc(it.level_label) + '</span>' +
                            '</div>' +
                        '</div>' +
                        '<div class="progress rounded-pill mt-2" style="height:6px;background:#e2e8f0;">' +
                            '<div class="progress-bar ' + barCls + ' rounded-pill" style="width:' + risk + '%;"></div>' +
                        '</div>' +
                        '<div class="ews-mc-metrics">' +
                            '<div class="ews-mc-stats-grid">' +
                                '<div class="ews-mc-stat-box">' +
                                    '<span class="lbl">Alfa 14h / Total</span>' +
                                    '<span class="val ' + (Number(it.alfa_14d) >= 2 ? 'text-danger' : 'text-dark') + '">' + Number(it.alfa_14d || 0) + ' <small class="text-muted fw-normal">/ ' + Number(it.alfa_total || 0) + '</small></span>' +
                                '</div>' +
                                '<div class="ews-mc-stat-box">' +
                                    '<span class="lbl">Poin 30h / Total</span>' +
                                    '<span class="val ' + (Number(it.poin_total) >= 20 ? 'text-danger' : 'text-dark') + '">+' + Number(it.poin_30d || 0) + ' <small class="text-muted fw-normal">/ ' + Number(it.poin_total || 0) + '</small></span>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        (reasonsHtml ? '<div class="d-flex flex-wrap gap-1 mb-2">' + reasonsHtml + '</div>' : '') +
                        (it.rekomendasi ? '<div class="ews-mc-rek"><i class="bi bi-lightbulb-fill text-warning me-1"></i>' + esc(it.rekomendasi) + '</div>' : '') +
                        '<a href="../dashboard/rapor/input_catatan_walas.php" class="btn btn-sm btn-outline-success w-100 rounded-pill fw-semibold">' +
                            '<i class="bi bi-journal-text me-1"></i>Tulis Catatan Walas' +
                        '</a>' +
                    '</div>'
                );
            }).join('') + '</div>';
        }

        if (barEl) barEl.classList.remove('d-none');
        if (infoEl) {
            infoEl.textContent = (perPage <= 0 || totalPages <= 1)
                ? ('Menampilkan semua ' + total.toLocaleString('id-ID') + ' siswa')
                : ('Menampilkan ' + (startIdx + 1) + '–' + endIdx + ' dari ' + total.toLocaleString('id-ID') + ' siswa');
        }

        if (btnsEl) {
            if (totalPages <= 1) {
                btnsEl.innerHTML = '';
            } else {
                let html = '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" ' + (currentPage <= 1 ? 'disabled' : '') + ' data-page="' + (currentPage - 1) + '">&laquo; Prev</button>';
                const maxVis = 5;
                let pStart = Math.max(1, currentPage - 2);
                let pEnd   = Math.min(totalPages, pStart + maxVis - 1);
                if (pEnd - pStart + 1 < maxVis) pStart = Math.max(1, pEnd - maxVis + 1);

                if (pStart > 1) {
                    html += '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" data-page="1">1</button>';
                    if (pStart > 2) html += '<span class="px-1 text-muted small">&hellip;</span>';
                }
                for (let p = pStart; p <= pEnd; p++) {
                    const act = (p === currentPage) ? 'btn-success text-white fw-bold' : 'btn-outline-secondary';
                    html += '<button type="button" class="btn btn-sm ' + act + ' rounded-pill px-2" data-page="' + p + '">' + p + '</button>';
                }
                if (pEnd < totalPages) {
                    if (pEnd < totalPages - 1) html += '<span class="px-1 text-muted small">&hellip;</span>';
                    html += '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" data-page="' + totalPages + '">' + totalPages + '</button>';
                }
                html += '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" ' + (currentPage >= totalPages ? 'disabled' : '') + ' data-page="' + (currentPage + 1) + '">Next &raquo;</button>';
                btnsEl.innerHTML = html;

                btnsEl.querySelectorAll('button[data-page]').forEach(btn => {
                    btn.addEventListener('click', function () {
                        const pg = parseInt(this.getAttribute('data-page') || '1', 10);
                        if (pg >= 1) renderTable(pg);
                    });
                });
            }
        }
    }

    window.loadWalasEws = function () {
        const tbody = document.getElementById('wEwsTbody');
        const mobileWrap = document.getElementById('wEwsMobileCards');
        if (tbody) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm text-success me-2"></div>Menjalankan analisis Machine Learning (EWS)...</td></tr>';
        }
        if (mobileWrap) {
            mobileWrap.innerHTML = '<div class="text-center text-muted py-4 small"><div class="spinner-border spinner-border-sm text-success me-2"></div>Menjalankan analisis Machine Learning (EWS)...</div>';
        }

        fetch('ajax_ews_walas.php', { credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (!res || res.status !== 'success') {
                    const errTxt = esc((res && res.message) || 'Gagal memuat analisis EWS.');
                    if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center text-danger py-4">' + errTxt + '</td></tr>';
                    if (mobileWrap) mobileWrap.innerHTML = '<div class="text-center text-danger py-4 small">' + errTxt + '</div>';
                    return;
                }

                const s = res.summary || {};
                allItems = Array.isArray(res.items) ? res.items : [];

                const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
                setTxt('wEwsTinggi', Number(s.risiko_tinggi || 0).toLocaleString('id-ID'));
                setTxt('wEwsSedang', Number(s.risiko_sedang || 0).toLocaleString('id-ID'));
                setTxt('wEwsAnomali', Number(s.anomali_count || 0).toLocaleString('id-ID'));
                setTxt('wEwsTotal', Number(s.total_dianalisis || 0).toLocaleString('id-ID'));
                setTxt('wEwsRadarSub', allItems.length + ' siswa masuk radar EWS');

                const mi = s.model_info || {};
                const isTrained = (mi.mode === 'trained');
                const met = mi.metrics || {};

                const updEl = document.getElementById('walasEwsUpdated');
                if (updEl) {
                    updEl.innerHTML = isTrained
                        ? '<i class="bi bi-patch-check-fill text-success me-1"></i>Model Terlatih (F1: ' + Number(met.f1_score || 0).toFixed(1) + '%)'
                        : '<i class="bi bi-clock-history text-success me-1"></i>Analisis: ' + esc(s.generated_at || '-');
                }

                const baseEl = document.getElementById('walasEwsBaseline');
                if (baseEl) {
                    const modelNote = isTrained
                        ? '<span>&bull;</span> <span class="text-success fw-semibold"><i class="bi bi-cpu-fill me-1"></i>Model Terlatih (Akurasi ' + Number(met.accuracy || 0).toFixed(1) + '%, dilatih ' + esc(mi.trained_at || '-') + ')</span>'
                        : '<span>&bull;</span> <span class="text-muted">Mode Baseline</span>';
                    const autoNote = ' <span>&bull;</span> <span><i class="bi bi-calendar-check text-primary me-1"></i>Auto-Retrain: <strong>Setiap Minggu</strong> (' + esc(mi.next_auto_train || 'Minggu') + ')</span>';
                    baseEl.innerHTML =
                        '<span><i class="bi bi-bar-chart-steps text-success me-1"></i>Baseline Kelas:</span> ' +
                        '<span>Rata-rata Alfa: <strong>' + Number(s.mean_alfa || 0).toFixed(2) + '</strong> (&sigma; = ' + Number(s.std_alfa || 0).toFixed(2) + ')</span> ' +
                        '<span>&bull;</span> ' +
                        '<span>Rata-rata Poin: <strong>' + Number(s.mean_poin || 0).toFixed(2) + '</strong> (&sigma; = ' + Number(s.std_poin || 0).toFixed(2) + ')</span> ' +
                        '<span>&bull;</span> ' +
                        '<span>Status Aman (&lt;20%): <strong class="text-success">' + Number(s.aman || 0).toLocaleString('id-ID') + ' siswa</strong></span> ' +
                        modelNote + autoNote;
                }

                renderTable(1);
            })
            .catch(() => {
                if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="text-center text-danger py-4">Kesalahan jaringan saat mengambil analisis EWS.</td></tr>';
                if (mobileWrap) mobileWrap.innerHTML = '<div class="text-center text-danger py-4 small">Kesalahan jaringan saat mengambil analisis EWS.</div>';
            });
    };

    window.trainWalasEwsModel = function (btn) {
        if (!confirm('Latih ulang model Machine Learning EWS dari data historis sekolah sekarang?')) return;
        const origHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Melatih Model...';
        }
        fetch('ajax_ews_walas.php?action=train_ews_model', { method: 'POST', credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                alert((res && res.message) ? res.message : 'Proses pelatihan selesai.');
                if (res && res.status === 'success') {
                    window.loadWalasEws();
                }
            })
            .catch(() => alert('Terjadi kesalahan jaringan saat melatih model EWS.'))
            .finally(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            });
    };

    document.addEventListener('DOMContentLoaded', function () {
        ['wEwsFilterLevel', 'wEwsFilterFokus', 'wEwsPerPage'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', () => renderTable(1));
        });
        const fQ = document.getElementById('wEwsSearch');
        if (fQ) fQ.addEventListener('input', () => renderTable(1));

        window.loadWalasEws();
    });
})();
