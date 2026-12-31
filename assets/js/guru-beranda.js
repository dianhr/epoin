/* ===== BERANDA GURU — SPA RINGAN (MODULAR JS) ===== */
(function () {
    'use strict';

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fmtNum(n) {
        return Number(n || 0).toLocaleString('id-ID');
    }

    // --- Sidebar Mobile Toggle ---
    window.toggleSidebar = function () {
        const sb = document.getElementById('sidebar');
        const ov = document.getElementById('sidebarOverlay');
        const btn = document.getElementById('sidebarToggleButton');
        if (!sb) return;
        const active = sb.classList.toggle('active');
        if (ov) ov.classList.toggle('active', active);
        if (btn) btn.setAttribute('aria-expanded', active ? 'true' : 'false');
    };

    window.closeSidebar = function () {
        const sb = document.getElementById('sidebar');
        const ov = document.getElementById('sidebarOverlay');
        const btn = document.getElementById('sidebarToggleButton');
        if (sb) sb.classList.remove('active');
        if (ov) ov.classList.remove('active');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    };

    // --- Modal Fullscreen Foto Kondisi Kelas ---
    window.openFotoModal = function (src, title) {
        const modal = document.getElementById('modalFotoFull');
        const img = document.getElementById('modalImg');
        const cap = document.getElementById('modalCaption');
        if (!modal || !img) return;
        img.src = src;
        if (cap) cap.textContent = title || '';
        modal.style.display = 'flex';
    };

    function initFotoModalClose() {
        const modal = document.getElementById('modalFotoFull');
        const btnClose = document.getElementById('modalClose');
        if (!modal) return;
        if (btnClose) btnClose.addEventListener('click', () => { modal.style.display = 'none'; });
        modal.addEventListener('click', (e) => {
            if (e.target === modal) modal.style.display = 'none';
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal.style.display === 'flex') {
                modal.style.display = 'none';
            }
        });
    }

    // --- Renderers SPA ---
    function renderGuruFavorit(gf) {
        const wrap = document.getElementById('heroGuruFavWrap');
        if (!wrap || !gf) return;
        const extraTotal = Number(gf.total_siswa || 0) > Number(gf.bulan_siswa || 0)
            ? ` <span class="opacity-75">(Total: ${fmtNum(gf.total_siswa)} Siswa)</span>`
            : '';
        wrap.innerHTML = `
            <span class="pw-guru-fav-badge">
                <span class="pw-guru-fav-line1"><i class="fas fa-star text-warning me-1"></i>Guru Favorit ${esc(gf.bulan_label || '')}:</span>
                <span class="pw-guru-fav-line2"><strong>Terpilih oleh ${fmtNum(gf.bulan_siswa)} Siswa</strong>${extraTotal}</span>
            </span>
        `;
    }

    function renderKpi(kpi) {
        if (!kpi) return;
        const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
        setTxt('kpiHadirPct', Number(kpi.hadir_pct || 0).toFixed(1) + '%');
        setTxt('kpiHadirSub', `${fmtNum(kpi.total_checked)} / ${fmtNum(kpi.total_siswa)} siswa`);
        const bar = document.getElementById('kpiHadirBar');
        if (bar) bar.style.width = Math.min(100, Math.max(0, Number(kpi.hadir_pct || 0))) + '%';

        setTxt('kpiPendingAttend', fmtNum(kpi.pending_attend));
        setTxt('kpiAlfaSub', `Alfa hari ini: ${Number(kpi.alfa_pct || 0).toFixed(1)}%`);

        setTxt('kpiTotalPoin', fmtNum(kpi.total_poin));
        setTxt('kpiAvgPoinSub', `Rata-rata ${Number(kpi.avg_poin || 0).toFixed(1)} poin/siswa`);

        const selfCnt = Number(kpi.self_obs_count || 0);
        setTxt('kpiSelfObs', fmtNum(selfCnt));
        setTxt('kpiSelfObsSub', selfCnt > 0 ? 'Sudah tercatat' : 'Belum diisi');
    }

    function renderFotoKelas(list) {
        const body = document.getElementById('fotoKelasBody');
        const badge = document.getElementById('fotoKelasCountBadge');
        if (badge) badge.textContent = `${list.length} Foto`;
        if (!body) return;

        if (!list.length) {
            body.innerHTML = `
                <div class="text-center text-muted py-5">
                    <i class="fas fa-images fa-2x mb-2 opacity-25 d-block"></i>
                    Belum ada foto kondisi kelas yang dikirim hari ini.
                </div>
            `;
            return;
        }

        const slidesHtml = list.map((f, idx) => `
            <div class="carousel-item ${idx === 0 ? 'active' : ''}">
                <img src="${esc(f.src)}" class="d-block w-100 js-foto-slide"
                     data-src="${esc(f.src)}" data-caption="${esc(f.caption_plain)}"
                     style="height:310px; object-fit:cover; cursor:pointer;" alt="${esc(f.nama_kelas)}">
                <div class="carousel-caption d-block pb-2">
                    <span class="badge rounded-pill px-3 py-2" style="background:rgba(4,51,42,.85); backdrop-filter:blur(4px); font-size:13px;">
                        <i class="fas fa-school text-warning me-1"></i>${esc(f.nama_kelas)}
                        ${f.waktu_label ? ` &bull; <i class="far fa-clock text-warning me-1"></i>${esc(f.waktu_label)}` : ''}
                    </span>
                </div>
            </div>
        `).join('');

        const thumbsHtml = list.length > 1 ? `
            <div class="thumbnail-wrap mt-2">
                ${list.slice(0, 8).map((f, idx) => `
                    <div class="text-center flex-shrink-0" style="width:92px;">
                        <img src="${esc(f.src)}" class="thumb" data-bs-target="#carouselFotoKelas" data-bs-slide-to="${idx}" title="${esc(f.caption_plain)}" alt="${esc(f.nama_kelas)}">
                        <small class="d-block text-truncate text-muted mt-1" style="max-width:92px; font-size:11px;">${esc(f.nama_kelas)}</small>
                        ${f.jam ? `<small class="d-block text-muted" style="font-size:10px; line-height:1.1;">${esc(f.jam)}</small>` : ''}
                    </div>
                `).join('')}
            </div>
        ` : '';

        body.innerHTML = `
            <div id="carouselFotoKelas" class="carousel slide" data-bs-ride="carousel" data-bs-interval="3500">
                <div class="carousel-inner rounded-4 overflow-hidden">${slidesHtml}</div>
                <button class="carousel-control-prev" type="button" data-bs-target="#carouselFotoKelas" data-bs-slide="prev">
                    <span class="carousel-control-prev-icon"></span>
                </button>
                <button class="carousel-control-next" type="button" data-bs-target="#carouselFotoKelas" data-bs-slide="next">
                    <span class="carousel-control-next-icon"></span>
                </button>
            </div>
            ${thumbsHtml}
        `;

        body.querySelectorAll('.js-foto-slide').forEach(img => {
            img.addEventListener('click', () => {
                window.openFotoModal(img.dataset.src, img.dataset.caption);
            });
        });

        const carouselEl = document.getElementById('carouselFotoKelas');
        if (carouselEl && typeof bootstrap !== 'undefined' && bootstrap.Carousel) {
            bootstrap.Carousel.getOrCreateInstance(carouselEl, { interval: 3500, ride: 'carousel' });
        }
    }

    function renderBerita(list) {
        const body = document.getElementById('wartaSekolahBody');
        const badge = document.getElementById('wartaCountBadge');
        if (badge) badge.textContent = String(list.length);
        if (!body) return;
        if (!list.length) {
            body.innerHTML = '<div class="text-muted small text-center py-3">Belum ada pengumuman terbaru.</div>';
            return;
        }
        body.innerHTML = `<div class="d-flex flex-column gap-2">${list.map(b => `
            <div class="p-2 px-3 rounded-3 border bg-light">
                <div class="fw-bold small text-dark text-truncate">${esc(b.judul)}</div>
                <div style="font-size:11px;" class="text-muted"><i class="far fa-clock me-1"></i>${esc(b.tanggal)}</div>
            </div>
        `).join('')}</div>`;
    }

    function renderAsesi(list) {
        const row = document.getElementById('asesiObsSection');
        if (!row) return;
        if (!list.length) {
            row.classList.add('d-none');
            return;
        }
        row.classList.remove('d-none');
        const countEl = document.getElementById('asesiCountText');
        const badgeEl = document.getElementById('asesiCountBadge');
        const tbody = document.getElementById('asesiTableBody');
        if (countEl) countEl.textContent = String(list.length);
        if (badgeEl) badgeEl.innerHTML = `<i class="fas fa-users me-1"></i>${list.length} Guru Asesi`;
        if (!tbody) return;

        tbody.innerHTML = list.map((as, idx) => {
            const sfHtml = as.self_last
                ? `<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill px-2">Sudah &bull; ${Number(as.self_last.nilai_rata).toFixed(1)} (${esc(as.self_last.predikat)})</span>`
                : `<span class="badge bg-light text-muted border rounded-pill px-2">Belum</span>`;
            const obHtml = as.obs_last
                ? `<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2">Sudah &bull; ${Number(as.obs_last.nilai_rata).toFixed(1)} (${esc(as.obs_last.predikat)})</span>
                   <div style="font-size:11px;" class="text-muted">${esc(as.obs_last.tanggal_observasi)}</div>`
                : `<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-2">Belum Diobservasi</span>`;
            const actHtml = as.obs_last
                ? `<a href="asesor_observasi.php?id=${as.obs_last.id_observasi}&asesi=${as.id_guru}" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold"><i class="fas fa-edit me-1"></i>Edit Observasi</a>
                   <a href="asesor_observasi.php?asesi=${as.id_guru}" class="btn btn-warning btn-sm text-dark rounded-pill px-2" title="Buat Observasi Baru"><i class="fas fa-plus"></i></a>`
                : `<a href="asesor_observasi.php?asesi=${as.id_guru}" class="btn btn-warning btn-sm text-dark rounded-pill px-3 fw-bold"><i class="fas fa-clipboard-check me-1"></i>Mulai Observasi</a>`;
            return `
                <tr>
                    <td class="text-muted">${idx + 1}</td>
                    <td><div class="fw-bold text-dark">${esc(as.nama_guru)}</div><div class="small text-muted">${esc(as.nip)}</div></td>
                    <td class="small">${esc(as.mapel)}</td>
                    <td class="text-center">${sfHtml}</td>
                    <td class="text-center">${obHtml}</td>
                    <td class="text-end text-nowrap">${actHtml}</td>
                </tr>
            `;
        }).join('');
    }

    function renderSelfObs(list) {
        const body = document.getElementById('selfObsBody');
        if (!body) return;
        if (!list.length) {
            body.innerHTML = `
                <div class="alert alert-success border-0 rounded-3 d-flex align-items-center justify-content-between mb-0 py-2 px-3">
                    <span class="small"><i class="fas fa-info-circle me-2"></i>Anda belum mengisi form self-assessment observasi pembelajaran.</span>
                    <a href="self_observasi.php" class="btn btn-sm btn-success rounded-pill px-3 ms-2 fw-semibold">Mulai Isi</a>
                </div>
            `;
            return;
        }
        body.innerHTML = `
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Mata Pelajaran</th>
                            <th>Tanggal</th>
                            <th>Tahun Pelajaran</th>
                            <th class="text-center">Nilai Rata-Rata</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${list.map(obs => `
                            <tr>
                                <td class="fw-semibold">${esc(obs.mapel)}</td>
                                <td class="small text-muted">${esc(obs.tanggal_observasi)}</td>
                                <td class="small">${esc(obs.tahun_pelajaran)}</td>
                                <td class="text-center">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3">
                                        ${Number(obs.nilai_rata).toFixed(2)} (${esc(obs.predikat)})
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    ${obs.sudah_diobservasi ? `<span class="badge bg-success text-white rounded-pill px-3 py-2 me-1" title="${esc(obs.sup_info)}"><i class="fas fa-check-double me-1"></i>Sudah di Observasi</span>` : ''}
                                    <a href="self_observasi.php?id=${obs.id_observasi}" class="btn btn-outline-success btn-sm rounded-pill px-3">
                                        <i class="fas fa-edit me-1"></i>Buka / Edit
                                    </a>
                                </td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>
        `;
    }

    async function loadBerandaData() {
        const btnRef = document.getElementById('btnRefreshBeranda');
        if (btnRef) btnRef.classList.add('disabled');
        try {
            const resp = await fetch('api_beranda.php?_=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' });
            const rawText = await resp.text();
            const res = JSON.parse(rawText);
            if (!res || res.status !== 'success') {
                throw new Error((res && res.message) || 'Respon server tidak valid');
            }
            renderGuruFavorit(res.guru_favorit);
            renderKpi(res.kpi);
            renderFotoKelas(Array.isArray(res.foto_kelas) ? res.foto_kelas : []);
            renderBerita(Array.isArray(res.berita) ? res.berita : []);
            renderAsesi(Array.isArray(res.asesi_obs) ? res.asesi_obs : []);
            renderSelfObs(Array.isArray(res.self_obs) ? res.self_obs : []);
        } catch (err) {
            console.error('Gagal memuat data beranda guru:', err);
            const setFallback = (id, html) => { const el = document.getElementById(id); if (el) el.innerHTML = html; };
            setFallback('kpiHadirPct', '-');
            setFallback('kpiHadirSub', 'Gagal memuat');
            setFallback('kpiPendingAttend', '-');
            setFallback('kpiAlfaSub', 'Gagal memuat');
            setFallback('kpiTotalPoin', '-');
            setFallback('kpiAvgPoinSub', 'Gagal memuat');
            setFallback('kpiSelfObs', '-');
            setFallback('kpiSelfObsSub', 'Gagal memuat');
            setFallback('fotoKelasBody', '<div class="alert alert-warning small mb-0 d-flex justify-content-between align-items-center"><span>Gagal memuat foto kondisi kelas.</span><button type="button" class="btn btn-sm btn-warning rounded-pill px-3" onclick="loadBerandaData()">Coba Lagi</button></div>');
            setFallback('wartaSekolahBody', '<div class="text-muted small text-center py-2">Gagal memuat warta sekolah.</div>');
            setFallback('selfObsBody', '<div class="text-muted small text-center py-2">Gagal memuat data observasi.</div>');
        } finally {
            if (btnRef) btnRef.classList.remove('disabled');
        }
    }
    window.loadBerandaData = loadBerandaData;

    // --- Live Online Users Counter ---
    function initOnlinePolling() {
        const badge = document.getElementById('guruOnlineBadge');
        const cntEl = document.getElementById('guruOnlineCount');
        if (!badge || !cntEl) return;
        setInterval(async () => {
            try {
                const r = await fetch('index.php?ajax_online=1', { credentials: 'same-origin' });
                const d = await r.json();
                if (d && typeof d.total !== 'undefined') {
                    cntEl.textContent = String(d.total);
                    badge.title = `User aktif dalam 5 menit terakhir • Diperbarui ${d.checked || ''}`;
                }
            } catch (e) {}
        }, 60000);
    }

    // --- Modal Ganti Password ---
    window.togglePassField = function (inputId, btn) {
        const inp = document.getElementById(inputId);
        if (!inp) return;
        const isPass = inp.type === 'password';
        inp.type = isPass ? 'text' : 'password';
        const ico = btn.querySelector('i');
        if (ico) {
            ico.classList.toggle('fa-eye', !isPass);
            ico.classList.toggle('fa-eye-slash', isPass);
        }
    };

    function initGantiPassword() {
        const form = document.getElementById('formGantiPasswordGuru');
        const alertBox = document.getElementById('gantiPassAlert');
        const btnSave = document.getElementById('btnSimpanGantiPass');
        const modalEl = document.getElementById('modalGantiPasswordGuru');
        if (!form) return;

        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', () => {
                form.reset();
                alertBox.className = 'alert d-none rounded-3 small mb-3';
                alertBox.textContent = '';
            });
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const newP = document.getElementById('gp_new_password').value;
            const confP = document.getElementById('gp_confirm_password').value;
            if (newP.length < 6) {
                alertBox.className = 'alert alert-danger rounded-3 small mb-3';
                alertBox.textContent = 'Password baru minimal 6 karakter.';
                return;
            }
            if (newP !== confP) {
                alertBox.className = 'alert alert-danger rounded-3 small mb-3';
                alertBox.textContent = 'Konfirmasi password baru tidak cocok.';
                return;
            }
            btnSave.disabled = true;
            btnSave.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Menyimpan...';
            alertBox.className = 'alert d-none rounded-3 small mb-3';

            try {
                const resp = await fetch('index.php?ajax_ganti_password=1', {
                    method: 'POST',
                    body: new FormData(form)
                });
                const res = await resp.json();
                if (res && res.status === 'success') {
                    alertBox.className = 'alert alert-success rounded-3 small mb-3';
                    alertBox.innerHTML = '<i class="fas fa-check-circle me-1"></i>' + esc(res.message || 'Password berhasil diubah.');
                    form.reset();
                } else {
                    alertBox.className = 'alert alert-danger rounded-3 small mb-3';
                    alertBox.textContent = (res && res.message) ? res.message : 'Gagal mengubah password.';
                }
            } catch (err) {
                alertBox.className = 'alert alert-danger rounded-3 small mb-3';
                alertBox.textContent = 'Terjadi kesalahan jaringan. Silakan coba lagi.';
            } finally {
                btnSave.disabled = false;
                btnSave.innerHTML = '<i class="fas fa-save me-1"></i>Simpan Password';
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initFotoModalClose();
        initGantiPassword();
        initOnlinePolling();
        loadBerandaData();
    });
})();
