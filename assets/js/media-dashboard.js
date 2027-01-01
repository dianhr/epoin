/**
 * SPA Modular Controller — Dashboard Media & Identitas Visual Siswa
 * - Lazy-load tab ('beranda', 'upload', 'daftar_foto', 'optimasi') via ajax_media.php
 * - Mengelola Webcam 4x6, Detail Dapodik, Daftar Foto (Desktop Table + Mobile Card), dan Batch Resize
 */
(function () {
    const TAB_TITLES = {
        beranda: 'Beranda — Portal Media & Foto Siswa',
        upload: 'Upload / Edit Foto Siswa (Webcam)',
        daftar_foto: 'Daftar Foto Siswa Tersimpan',
        optimasi: 'Optimasi & Resize Foto Lama',
    };

    const VALID_TABS = Object.keys(TAB_TITLES);
    const tabContainer = document.getElementById('mdTabContainer');
    const sidebar = document.getElementById('mdSidebar');
    const overlay = document.getElementById('mdSbOverlay');
    const topbarTitle = document.getElementById('mdTopbarTitle');
    const flashAlert = document.getElementById('mdFlashAlert');

    let currentTab = (tabContainer && tabContainer.dataset.activeTab) || 'beranda';
    let lastFilterKelas = '';
    let lastSelectedSiswaId = '';

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        const div = document.createElement('div');
        div.textContent = String(text);
        return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    // ===== 1. SIDEBAR CONTROLS =====
    window.toggleMediaSidebar = function (show) {
        if (!sidebar || !overlay) return;
        const open = (typeof show === 'boolean') ? show : !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', open);
        overlay.classList.toggle('show', open);
    };

    window.toggleMediaDesktopSidebar = function () {
        document.body.classList.toggle('md-sb-collapsed');
        try {
            localStorage.setItem('md_sb_collapsed', document.body.classList.contains('md-sb-collapsed') ? '1' : '0');
        } catch (e) {}
    };

    try {
        if (localStorage.getItem('md_sb_collapsed') === '1' && window.innerWidth >= 992) {
            document.body.classList.add('md-sb-collapsed');
        }
    } catch (e) {}

    function setSidebarActive(tabName) {
        document.querySelectorAll('.md-sb-link[data-tab]').forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.tab === tabName);
        });
        if (topbarTitle && TAB_TITLES[tabName]) {
            topbarTitle.textContent = TAB_TITLES[tabName];
        }
    }

    // ===== 2. SPA TAB ROUTER =====
    window.loadMediaTab = async function (tabName, forceReload, opts) {
        if (!tabContainer || VALID_TABS.indexOf(tabName) === -1) return;
        opts = opts || {};

        if (window.innerWidth < 992) {
            window.toggleMediaSidebar(false);
        }

        // Hentikan webcam bila user berpindah tab saat kamera masih aktif
        if (typeof window.stopWebcam === 'function') {
            window.stopWebcam();
        }

        currentTab = tabName;
        setSidebarActive(tabName);

        if (flashAlert && !opts.keepFlash) {
            flashAlert.classList.add('d-none');
        }

        tabContainer.innerHTML =
            '<div class="md-spa-loading">' +
                '<div class="spinner-border text-success mb-2" role="status"></div>' +
                '<div class="fw-semibold small">Memuat modul ' + escapeHtml(TAB_TITLES[tabName] || tabName) + '...</div>' +
            '</div>';

        const params = new URLSearchParams();
        params.set('tab', tabName);
        if (opts.filterKelas) params.set('filter_kelas', opts.filterKelas);
        if (opts.studentId) params.set('student_id', String(opts.studentId));
        if (forceReload) params.set('_', String(Date.now()));

        if (opts.pushState !== false && window.history && window.history.pushState) {
            const urlParams = new URLSearchParams();
            urlParams.set('tab', tabName);
            if (opts.filterKelas) urlParams.set('filter_kelas', opts.filterKelas);
            if (opts.studentId) urlParams.set('student_id', String(opts.studentId));
            window.history.pushState({ tab: tabName, opts: opts }, '', 'index.php?' + urlParams.toString());
        }

        try {
            const resp = await fetch('ajax_media.php?' + params.toString(), { credentials: 'same-origin' });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const html = await resp.text();
            tabContainer.innerHTML = html;
            tabContainer.dataset.activeTab = tabName;
            initActiveTab(tabName, opts);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (err) {
            tabContainer.innerHTML =
                '<div class="alert alert-danger rounded-4 shadow-sm">' +
                    '<i class="bi bi-exclamation-triangle-fill me-2"></i>Gagal memuat modul. ' +
                    '<button type="button" class="btn btn-sm btn-outline-danger ms-2 rounded-pill" onclick="window.loadMediaTab(\'' + tabName + '\', true)">Coba Lagi</button>' +
                '</div>';
        }
    };

    window.addEventListener('popstate', function (e) {
        const u = new URL(window.location.href);
        const t = (e.state && e.state.tab) || u.searchParams.get('tab') || 'beranda';
        if (VALID_TABS.indexOf(t) !== -1) {
            window.loadMediaTab(t, false, { pushState: false });
        }
    });

    // ===== 3. SHARED FILTER & UPLOAD HELPERS (DOM REBUILD AGAR 100% BEKERJA DI SEMUA BROWSER & HP) =====
    function cacheSelectOptions(selectEl) {
        if (!selectEl) return [];
        if (selectEl._mdOrigOptions) return selectEl._mdOrigOptions;
        const list = [];
        for (let i = 0; i < selectEl.options.length; i++) {
            const opt = selectEl.options[i];
            list.push({
                value: opt.value,
                text: opt.textContent,
                jurusan: (opt.getAttribute('data-jurusan') || '').trim(),
                kelas: (opt.getAttribute('data-kelas') || '').trim(),
                nis: (opt.getAttribute('data-nis') || '').trim(),
                nama: (opt.getAttribute('data-nama') || '').trim(),
                foto: (opt.getAttribute('data-foto') || '').trim(),
                dapodik: opt.getAttribute('data-dapodik') || '',
            });
        }
        selectEl._mdOrigOptions = list;
        return list;
    }

    window.filterKelasOptionsByJurusan = function (kelasSelectId, jurusan) {
        const selectKelas = document.getElementById(kelasSelectId);
        if (!selectKelas) return;
        const orig = cacheSelectOptions(selectKelas);
        const jFilter = String(jurusan || '').trim().toUpperCase();
        const prevVal = selectKelas.value;

        const frag = document.createDocumentFragment();
        let matchedCount = 0;
        let prevStillExists = false;

        orig.forEach((item, idx) => {
            if (idx === 0 && item.value === '') {
                return;
            }
            const match = !jFilter || item.jurusan.toUpperCase() === jFilter;
            if (match) {
                matchedCount++;
                const opt = document.createElement('option');
                opt.value = item.value;
                opt.textContent = item.text;
                opt.setAttribute('data-jurusan', item.jurusan);
                if (item.value === prevVal) prevStillExists = true;
                frag.appendChild(opt);
            }
        });

        const firstOpt = document.createElement('option');
        firstOpt.value = '';
        firstOpt.textContent = jFilter
            ? `Semua Kelas di Jurusan Ini (${matchedCount})`
            : `Semua Kelas (${matchedCount})`;

        selectKelas.innerHTML = '';
        selectKelas.appendChild(firstOpt);
        selectKelas.appendChild(frag);
        selectKelas.value = prevStillExists ? prevVal : '';
    };

    window.updateNisAndShowDetail = function () {
        const select = document.getElementById('id_siswa');
        if (!select) return;
        const selectedOption = select.options[select.selectedIndex];
        const nisEl = document.getElementById('nis');
        const btnLihatDetail = document.getElementById('btnLihatDetail');
        if (!selectedOption) return;

        const nis = selectedOption.getAttribute('data-nis');
        if (nisEl) nisEl.value = nis || '';

        // Reset hasil jepretan webcam jika petugas mengganti siswa agar foto tidak tertukar
        const currentSiswaId = String(selectedOption.value || '');
        if (lastSelectedSiswaId !== currentSiswaId) {
            lastSelectedSiswaId = currentSiswaId;
            if (window.MediaMLEnhancer && typeof window.MediaMLEnhancer.clearCapture === 'function') {
                window.MediaMLEnhancer.clearCapture();
            }
        }

        if (btnLihatDetail) {
            if (selectedOption.value !== '') {
                btnLihatDetail.classList.remove('d-none');
                btnLihatDetail.setAttribute('data-dapodik', selectedOption.getAttribute('data-dapodik') || '{}');
            } else {
                btnLihatDetail.classList.add('d-none');
            }
        }

        // Tampilkan foto siswa yang sudah tersimpan bila ada
        const existingBox = document.getElementById('mdExistingFotoBox');
        const existingImg = document.getElementById('mdExistingFotoImg');
        const existingNama = document.getElementById('mdExistingFotoNama');
        const existingMeta = document.getElementById('mdExistingFotoMeta');
        const existingTrigger = document.getElementById('mdExistingFotoTrigger');
        const existingBtnZoom = document.getElementById('mdExistingFotoBtnZoom');
        if (existingBox && existingImg) {
            const fotoUrl = (selectedOption.getAttribute('data-foto') || '').trim();
            if (selectedOption.value !== '' && fotoUrl !== '') {
                const namaSw = (selectedOption.getAttribute('data-nama') || selectedOption.textContent || 'Siswa').trim();
                const kelasSw = (selectedOption.getAttribute('data-kelas') || '-').trim();
                existingImg.src = fotoUrl;
                existingImg.alt = 'Foto ' + namaSw;
                if (existingNama) existingNama.textContent = namaSw;
                if (existingMeta) existingMeta.textContent = `NIS: ${nis || '-'} • Kelas: ${kelasSw}`;
                [existingTrigger, existingBtnZoom].forEach((el) => {
                    if (!el) return;
                    el.setAttribute('data-foto-src', fotoUrl);
                    el.setAttribute('data-foto-nama', namaSw);
                });
                existingBox.classList.remove('d-none');
            } else {
                existingBox.classList.add('d-none');
                existingImg.removeAttribute('src');
            }
        }
    };

    window.filterSiswaByKelas = function () {
        const filterJurusanEl = document.getElementById('filter_jurusan_upload');
        const filterKelasEl = document.getElementById('filter_kelas_upload');
        const searchEl = document.getElementById('search_siswa_upload');
        const selectSiswa = document.getElementById('id_siswa');
        const countBadge = document.getElementById('mdUploadSiswaCount');
        if (!selectSiswa) return;

        const orig = cacheSelectOptions(selectSiswa);
        const filterJurusan = filterJurusanEl ? filterJurusanEl.value.trim().toUpperCase() : '';
        const filterKelas = filterKelasEl ? filterKelasEl.value.trim() : '';
        const searchQ = searchEl ? searchEl.value.trim().toLowerCase() : '';
        const prevVal = selectSiswa.value;
        lastFilterKelas = filterKelas;

        const frag = document.createDocumentFragment();
        let matchedCount = 0;
        let prevStillExists = false;

        orig.forEach((item, idx) => {
            if (idx === 0 && item.value === '') return;
            const matchJurusan = !filterJurusan || item.jurusan.toUpperCase() === filterJurusan;
            const matchKelas = !filterKelas || item.kelas === filterKelas;
            const matchSearch = !searchQ
                || item.text.toLowerCase().includes(searchQ)
                || item.nis.toLowerCase().includes(searchQ);
            if (matchJurusan && matchKelas && matchSearch) {
                matchedCount++;
                const opt = document.createElement('option');
                opt.value = item.value;
                opt.textContent = item.text;
                opt.setAttribute('data-nis', item.nis);
                opt.setAttribute('data-nama', item.nama);
                opt.setAttribute('data-kelas', item.kelas);
                opt.setAttribute('data-jurusan', item.jurusan);
                opt.setAttribute('data-foto', item.foto);
                opt.setAttribute('data-dapodik', item.dapodik);
                if (item.value === prevVal) prevStillExists = true;
                frag.appendChild(opt);
            }
        });

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = matchedCount > 0
            ? `-- Pilih Siswa (${matchedCount} siswa) --`
            : '-- Tidak ada siswa yang sesuai filter --';

        selectSiswa.innerHTML = '';
        selectSiswa.appendChild(placeholder);
        selectSiswa.appendChild(frag);
        selectSiswa.value = prevStillExists ? prevVal : '';

        if (countBadge) {
            countBadge.textContent = matchedCount.toLocaleString('id-ID') + ' siswa tersedia';
        }
        window.updateNisAndShowDetail();
    };

    window.filterKelasByJurusan = function (source) {
        if (source === 'upload') {
            const el = document.getElementById('filter_jurusan_upload');
            window.filterKelasOptionsByJurusan('filter_kelas_upload', el ? el.value : '');
            window.filterSiswaByKelas();
        } else {
            const el = document.getElementById('filter_jurusan_tabel');
            window.filterKelasOptionsByJurusan('filter_kelas_tabel', el ? el.value : '');
            if (typeof window._mdFilterDaftarFoto === 'function') {
                window._mdFilterDaftarFoto();
            }
        }
    };

    // ===== 4. WEBCAM FUNCTIONS (DELEGASI KE MediaMLEnhancer) =====
    window.startWebcam = async function () {
        if (window.MediaMLEnhancer && typeof window.MediaMLEnhancer.startWebcam === 'function') {
            return window.MediaMLEnhancer.startWebcam();
        }
    };

    window.stopWebcam = function () {
        if (window.MediaMLEnhancer && typeof window.MediaMLEnhancer.stopWebcam === 'function') {
            window.MediaMLEnhancer.stopWebcam();
        }
    };

    window.switchWebcamCamera = async function () {
        if (window.MediaMLEnhancer && typeof window.MediaMLEnhancer.switchCamera === 'function') {
            return window.MediaMLEnhancer.switchCamera();
        }
    };

    window.captureWebcam = async function () {
        if (window.MediaMLEnhancer && typeof window.MediaMLEnhancer.captureWebcam === 'function') {
            return window.MediaMLEnhancer.captureWebcam();
        }
    };

    // ===== 5. TAB INITIALIZERS =====
    function initUploadTab(opts) {
        const form = document.getElementById('uploadFotoForm');
        if (!form) return;

        const jurUpload = document.getElementById('filter_jurusan_upload');
        const klsUpload = document.getElementById('filter_kelas_upload');
        const searchUpload = document.getElementById('search_siswa_upload');
        const btnReset = document.getElementById('btnResetFilterUpload');
        const selectSiswa = document.getElementById('id_siswa');

        // Cache seluruh opsi awal sebelum filter dijalankan
        cacheSelectOptions(klsUpload);
        cacheSelectOptions(selectSiswa);

        // Jika ada siswa yang sudah terpilih dari tombol Edit (student_id), sinkronkan filter jurusan & kelasnya
        if (selectSiswa && selectSiswa.value !== '') {
            const curOpt = selectSiswa.options[selectSiswa.selectedIndex];
            if (curOpt) {
                const sJur = curOpt.getAttribute('data-jurusan') || '';
                const sKls = curOpt.getAttribute('data-kelas') || '';
                if (jurUpload && sJur && !jurUpload.value) {
                    jurUpload.value = sJur;
                }
                if (klsUpload && sKls && !klsUpload.value) {
                    klsUpload.value = sKls;
                }
            }
        }

        if (jurUpload) {
            jurUpload.addEventListener('change', function () {
                window.filterKelasOptionsByJurusan('filter_kelas_upload', jurUpload.value);
                window.filterSiswaByKelas();
            });
        }
        if (klsUpload) {
            klsUpload.addEventListener('change', function () {
                // Jika user pilih kelas langsung saat jurusan kosong, biarkan jurusan tetap sinkron
                window.filterSiswaByKelas();
            });
        }
        if (searchUpload) {
            searchUpload.addEventListener('input', function () {
                window.filterSiswaByKelas();
            });
        }
        if (btnReset) {
            btnReset.addEventListener('click', function () {
                if (jurUpload) jurUpload.value = '';
                if (searchUpload) searchUpload.value = '';
                window.filterKelasOptionsByJurusan('filter_kelas_upload', '');
                if (klsUpload) klsUpload.value = '';
                window.filterSiswaByKelas();
            });
        }

        // Terapkan filter awal & bind kontrol ML preview
        window.filterKelasOptionsByJurusan('filter_kelas_upload', jurUpload ? jurUpload.value : '');
        window.filterSiswaByKelas();
        if (window.MediaMLEnhancer && typeof window.MediaMLEnhancer.bindPreviewControls === 'function') {
            window.MediaMLEnhancer.bindPreviewControls();
        }

        if (opts && opts.focusWebcam) {
            const btnCam = document.getElementById('btnAmbilFotoWebcam');
            if (btnCam) btnCam.focus({ preventScroll: true });
        }

        form.addEventListener('submit', function (e) {
            const retEl = document.getElementById('return_filter_kelas');
            if (retEl && klsUpload) {
                retEl.value = klsUpload.value || lastFilterKelas || '';
            }
            const webcamCapture = document.getElementById('webcam_capture')?.value || '';
            if (!webcamCapture) {
                e.preventDefault();
                alert('Anda harus mengambil foto terlebih dahulu menggunakan webcam sebelum menyimpan!');
                return false;
            }
            return true;
        });
    }

    function initDaftarFotoTab() {
        const dataEl = document.getElementById('mdDaftarFotoData');
        const tabelBody = document.getElementById('tabel_siswa_body');
        const cardList = document.getElementById('mdFotoCardList');
        const paginationNav = document.getElementById('pagination_nav');
        if (!dataEl || !tabelBody || !paginationNav) return;

        let payload = { rows: [], focusStudentId: 0, selectedFilterKelas: '' };
        try {
            payload = JSON.parse(dataEl.textContent || '{}');
        } catch (e) {}

        const semuaSiswa = Array.isArray(payload.rows) ? payload.rows : [];
        const focusStudentId = payload.focusStudentId || 0;
        const selectedFilterKelas = payload.selectedFilterKelas || '';

        let dataTerfilter = [...semuaSiswa];
        let currentPage = 1;
        let limitPerHalaman = 10;

        const prevPageLi = document.getElementById('prev_page');
        const nextPageLi = document.getElementById('next_page');
        const totalDataTerfilter = document.getElementById('total_data_terfilter');
        const elFilterJurusan = document.getElementById('filter_jurusan_tabel');
        const elFilterKelas = document.getElementById('filter_kelas_tabel');
        const elSearch = document.getElementById('search_nama');
        const elLimit = document.getElementById('limit_perhalaman');

        if (elFilterJurusan && elFilterJurusan.value) {
            window.filterKelasOptionsByJurusan('filter_kelas_tabel', elFilterJurusan.value);
        }

        function updatePaginationButtons(totalHalaman) {
            const ul = paginationNav.querySelector('ul');
            if (!ul) return;
            ul.querySelectorAll('.page-item:not(#prev_page):not(#next_page)').forEach((el) => el.remove());

            if (currentPage > totalHalaman) currentPage = Math.max(1, totalHalaman);

            const rangeInfoEl = document.getElementById('pagination_range_info');
            const pageInfoEl = document.getElementById('pagination_page_info');
            if (rangeInfoEl) {
                if (dataTerfilter.length === 0) {
                    rangeInfoEl.textContent = 'Menampilkan 0';
                } else if (limitPerHalaman === 'semua') {
                    rangeInfoEl.textContent = `Menampilkan 1–${dataTerfilter.length}`;
                } else {
                    const startNum = (currentPage - 1) * limitPerHalaman + 1;
                    const endNum = Math.min(currentPage * limitPerHalaman, dataTerfilter.length);
                    rangeInfoEl.textContent = `Menampilkan ${startNum}–${endNum}`;
                }
            }
            if (pageInfoEl) {
                pageInfoEl.textContent = totalHalaman > 1 ? `(Halaman ${currentPage} / ${totalHalaman})` : '';
            }

            const pages = [];
            if (totalHalaman <= 7) {
                for (let i = 1; i <= totalHalaman; i++) pages.push(i);
            } else if (currentPage <= 4) {
                pages.push(1, 2, 3, 4, 5, '...', totalHalaman);
            } else if (currentPage >= totalHalaman - 3) {
                pages.push(1, '...', totalHalaman - 4, totalHalaman - 3, totalHalaman - 2, totalHalaman - 1, totalHalaman);
            } else {
                pages.push(1, '...', currentPage - 1, currentPage, currentPage + 1, '...', totalHalaman);
            }

            pages.forEach((p) => {
                const li = document.createElement('li');
                if (p === '...') {
                    li.className = 'page-item disabled page-ellipsis';
                    li.innerHTML = '<span class="page-link">&hellip;</span>';
                } else {
                    li.className = `page-item ${p === currentPage ? 'active' : ''}`;
                    li.innerHTML = `<a class="page-link" href="#" data-page="${p}">${p}</a>`;
                }
                ul.insertBefore(li, nextPageLi);
            });

            if (prevPageLi) prevPageLi.classList.toggle('disabled', currentPage <= 1);
            if (nextPageLi) nextPageLi.classList.toggle('disabled', currentPage >= totalHalaman);

            ul.querySelectorAll('.page-link[data-page]').forEach((link) => {
                link.addEventListener('click', (e) => {
                    e.preventDefault();
                    currentPage = parseInt(e.currentTarget.dataset.page, 10) || 1;
                    renderDaftar();
                });
            });
        }

        function renderDaftar() {
            const totalHalaman = limitPerHalaman === 'semua' ? 1 : Math.ceil(dataTerfilter.length / limitPerHalaman);
            if (totalDataTerfilter) totalDataTerfilter.textContent = dataTerfilter.length;

            if (limitPerHalaman === 'semua' || dataTerfilter.length <= limitPerHalaman) {
                paginationNav.classList.add('d-none');
            } else {
                paginationNav.classList.remove('d-none');
            }

            const dataTampil = (limitPerHalaman === 'semua')
                ? dataTerfilter
                : dataTerfilter.slice((currentPage - 1) * limitPerHalaman, currentPage * limitPerHalaman);

            if (dataTampil.length === 0) {
                tabelBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Tidak ada data foto yang cocok.</td></tr>';
                if (cardList) {
                    cardList.innerHTML = '<div class="text-center text-muted py-4 border rounded-4 bg-light small">Tidak ada data foto yang cocok.</div>';
                }
                updatePaginationButtons(1);
                return;
            }

            let showThumbs = true;
            const elToggleThumbs = document.getElementById('mdToggleThumbPhotos');
            if (elToggleThumbs) {
                if (!elToggleThumbs.dataset.mdBound) {
                    elToggleThumbs.dataset.mdBound = '1';
                    try {
                        if (localStorage.getItem('md_show_thumb_photos') === '0') {
                            elToggleThumbs.checked = false;
                        }
                    } catch (e) {}
                    elToggleThumbs.addEventListener('change', () => {
                        try { localStorage.setItem('md_show_thumb_photos', elToggleThumbs.checked ? '1' : '0'); } catch (e) {}
                        renderTabel();
                    });
                }
                showThumbs = elToggleThumbs.checked;
            }

            const isDesktop = window.matchMedia('(min-width: 768px)').matches;
            if (!window._mdViewportListenerBound) {
                window._mdViewportListenerBound = true;
                const mq = window.matchMedia('(min-width: 768px)');
                if (mq && typeof mq.addEventListener === 'function') {
                    mq.addEventListener('change', () => {
                        if (document.getElementById('tabel_siswa_body')) renderTabel();
                    });
                }
            }

            const avatarPalette = ['#059669', '#0284c7', '#7c3aed', '#d97706', '#dc2626', '#0f766e', '#2563eb'];
            const makeAvatar = (namaRaw, idRaw, sizePx) => {
                const parts = String(namaRaw || 'S').trim().split(/\s+/).filter(Boolean);
                const ini = escapeHtml(parts.length >= 2 ? (parts[0][0] + parts[1][0]).toUpperCase() : String(namaRaw || 'S').trim().slice(0, 2).toUpperCase());
                const bg = avatarPalette[Math.abs(Number(idRaw || 0)) % avatarPalette.length];
                return `<span style="display:inline-flex;align-items:center;justify-content:center;width:${sizePx}px;height:${sizePx}px;border-radius:10px;background:${bg};color:#fff;font-weight:800;font-size:0.8rem;" title="Klik untuk melihat foto asli">${ini}</span>`;
            };

            let tHtml = '';
            let cHtml = '';
            dataTampil.forEach((s) => {
                const fullSrc = escapeHtml(s.full_img_path);
                const thumbSrc = escapeHtml(s.thumb_img_path || s.full_img_path);
                const nama = escapeHtml(s.nama_siswa);
                const nis = escapeHtml(s.nis || '-');
                const nisn = escapeHtml(s.nisn || '-');
                const kelas = escapeHtml(s.kelas || '-');
                const idSw = escapeHtml(s.id_siswa);

                if (isDesktop) {
                    const thumbEl = showThumbs
                        ? `<img src="${thumbSrc}" alt="Lihat foto ${nama}" loading="lazy" decoding="async" class="img-thumbnail" style="width: 50px; height: 50px; object-fit: cover;" onerror="this.onerror=null;this.src='${fullSrc}';">`
                        : makeAvatar(s.nama_siswa, s.id_siswa, 46);
                    tHtml += `
                    <tr>
                        <td>${nis}</td>
                        <td>${nisn}</td>
                        <td class="fw-semibold text-dark">${nama}</td>
                        <td><span class="badge bg-success-subtle text-success border border-success-subtle">${kelas}</span></td>
                        <td class="text-center">
                            <button type="button" class="foto-preview-trigger p-0 border-0 bg-transparent" data-bs-toggle="modal" data-bs-target="#fotoPreviewModal" data-foto-src="${fullSrc}" data-foto-nama="${nama}">
                                ${thumbEl}
                            </button>
                        </td>
                        <td class="text-center text-nowrap">
                            <div class="d-inline-flex align-items-center gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary edit-foto-trigger text-nowrap" data-edit-siswa="${idSw}" title="Edit foto ${nama}">
                                    <i class="bi bi-pencil-square me-1"></i>Edit
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger reset-foto-trigger text-nowrap" data-reset-siswa="${idSw}" data-reset-nama="${nama}" title="Reset/hapus foto ${nama}">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                                </button>
                            </div>
                        </td>
                    </tr>`;
                } else {
                    const cardThumbEl = showThumbs
                        ? `<img src="${thumbSrc}" alt="Foto ${nama}" loading="lazy" decoding="async" class="md-foto-thumb" onerror="this.onerror=null;this.src='${fullSrc}';">`
                        : makeAvatar(s.nama_siswa, s.id_siswa, 54);
                    cHtml += `
                    <div class="md-foto-card">
                        <div class="md-foto-card-top">
                            <button type="button" class="foto-preview-trigger p-0 border-0 bg-transparent flex-shrink-0" data-bs-toggle="modal" data-bs-target="#fotoPreviewModal" data-foto-src="${fullSrc}" data-foto-nama="${nama}">
                                ${cardThumbEl}
                            </button>
                            <div class="md-foto-info">
                                <div class="md-foto-name">${nama}</div>
                                <div class="mb-1">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">${kelas}</span>
                                </div>
                                <div class="md-foto-meta">
                                    NIS: <code>${nis}</code> &bull; NISN: <code>${nisn}</code>
                                </div>
                            </div>
                        </div>
                        <div class="md-foto-actions">
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill edit-foto-trigger" data-edit-siswa="${idSw}">
                                <i class="bi bi-pencil-square me-1"></i>Edit Foto
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill reset-foto-trigger" data-reset-siswa="${idSw}" data-reset-nama="${nama}">
                                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                            </button>
                        </div>
                    </div>`;
                }
            });

            tabelBody.innerHTML = isDesktop ? tHtml : '';
            if (cardList) cardList.innerHTML = isDesktop ? '' : cHtml;
            updatePaginationButtons(totalHalaman);
        }

        function filterData() {
            const filterJurusan = elFilterJurusan ? elFilterJurusan.value.toUpperCase() : '';
            const filterKelas = elFilterKelas ? elFilterKelas.value.toLowerCase() : '';
            const searchQ = elSearch ? elSearch.value.trim().toLowerCase() : '';
            lastFilterKelas = elFilterKelas ? elFilterKelas.value : '';

            dataTerfilter = semuaSiswa.filter((s) => {
                const cocokJurusan = !filterJurusan || (s.jurusan && s.jurusan.toUpperCase() === filterJurusan);
                const cocokKelas = !filterKelas || (s.kelas && s.kelas.toLowerCase() === filterKelas);
                const cocokNama = !searchQ
                    || (s.nama_siswa && s.nama_siswa.toLowerCase().includes(searchQ))
                    || (s.nis && String(s.nis).toLowerCase().includes(searchQ))
                    || (s.nisn && String(s.nisn).toLowerCase().includes(searchQ));
                return cocokJurusan && cocokKelas && cocokNama;
            });
            currentPage = 1;
            renderDaftar();
        }
        window._mdFilterDaftarFoto = filterData;

        if (elFilterKelas) elFilterKelas.addEventListener('change', filterData);
        if (elSearch) elSearch.addEventListener('input', filterData);
        if (elLimit) {
            elLimit.addEventListener('change', (e) => {
                limitPerHalaman = e.target.value === 'semua' ? 'semua' : parseInt(e.target.value, 10);
                currentPage = 1;
                renderDaftar();
            });
        }
        if (prevPageLi) {
            prevPageLi.querySelector('a')?.addEventListener('click', (e) => {
                e.preventDefault();
                if (currentPage > 1) {
                    currentPage--;
                    renderDaftar();
                }
            });
        }
        if (nextPageLi) {
            nextPageLi.querySelector('a')?.addEventListener('click', (e) => {
                e.preventDefault();
                const totalHalaman = limitPerHalaman === 'semua' ? 1 : Math.ceil(dataTerfilter.length / limitPerHalaman);
                if (currentPage < totalHalaman) {
                    currentPage++;
                    renderDaftar();
                }
            });
        }

        function handleRowActionClick(e) {
            const tombolReset = e.target.closest('.reset-foto-trigger');
            if (tombolReset) {
                const resetId = tombolReset.dataset.resetSiswa || '';
                const resetNama = tombolReset.dataset.resetNama || 'siswa ini';
                if (!resetId) return;
                if (confirm(`Yakin ingin mereset/menghapus foto milik ${resetNama}?\n\nFile foto akan dihapus dari server dan tidak akan tampil pada e-Rapor.`)) {
                    document.getElementById('reset_id_siswa').value = resetId;
                    document.getElementById('reset_return_filter_kelas').value = elFilterKelas ? elFilterKelas.value : '';
                    document.getElementById('resetFotoForm').submit();
                }
                return;
            }

            const tombolEdit = e.target.closest('.edit-foto-trigger');
            if (tombolEdit) {
                const siswaId = tombolEdit.dataset.editSiswa;
                const kls = elFilterKelas ? elFilterKelas.value : '';
                window.loadMediaTab('upload', true, {
                    studentId: siswaId,
                    filterKelas: kls,
                    focusWebcam: true,
                });
            }
        }

        tabelBody.addEventListener('click', handleRowActionClick);
        if (cardList) cardList.addEventListener('click', handleRowActionClick);

        if (selectedFilterKelas) {
            const normKls = selectedFilterKelas.toLowerCase();
            dataTerfilter = semuaSiswa.filter((s) => s.kelas && s.kelas.toLowerCase() === normKls);
        }
        if (focusStudentId) {
            const idx = dataTerfilter.findIndex((s) => String(s.id_siswa) === String(focusStudentId));
            if (idx >= 0) currentPage = Math.floor(idx / limitPerHalaman) + 1;
        }
        renderDaftar();
    }

    function initOptimasiTab() {
        const scanLoading = document.getElementById('resizeScanLoading');
        const scanSummary = document.getElementById('resizeScanSummary');
        const progressWrap = document.getElementById('resizeProgressWrap');
        const resultAlert = document.getElementById('resizeResultAlert');
        const btnStart = document.getElementById('btnStartResize');
        const btnReload = document.getElementById('btnReloadAfterResize');
        const btnRescan = document.getElementById('btnRescanFoto');
        if (!scanLoading || !btnStart) return;

        let filesToResize = [];
        let isRunning = false;
        const fmtMb = (bytes) => (bytes / (1024 * 1024)).toFixed(2) + ' MB';

        async function runScan() {
            if (isRunning) return;
            filesToResize = [];
            scanLoading.classList.remove('d-none');
            scanSummary.classList.add('d-none');
            progressWrap.classList.add('d-none');
            resultAlert.className = 'alert d-none mt-3 mb-0 rounded-4 small';
            btnStart.classList.add('d-none');
            btnReload.classList.add('d-none');

            try {
                const resp = await fetch('index.php?ajax_resize_foto=1&action=scan', { credentials: 'same-origin' });
                const data = await resp.json();
                scanLoading.classList.add('d-none');
                if (!data.ok) {
                    resultAlert.className = 'alert alert-danger mt-2 mb-0 rounded-4 small';
                    resultAlert.textContent = data.error || 'Gagal memindai folder foto.';
                    return;
                }
                filesToResize = Array.isArray(data.files) ? data.files : [];
                document.getElementById('rsTotalFiles').textContent = data.total_files ?? 0;
                document.getElementById('rsNeedResize').textContent = data.need_resize ?? 0;
                document.getElementById('rsTotalSize').textContent = fmtMb(data.total_bytes || 0);
                scanSummary.classList.remove('d-none');

                if (filesToResize.length > 0) {
                    btnStart.classList.remove('d-none');
                } else {
                    resultAlert.className = 'alert alert-success mt-2 mb-0 rounded-4 small';
                    resultAlert.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Semua foto siswa sudah optimal (&le; 480&times;720 px dan &le; 250 KB).';
                }
            } catch (err) {
                scanLoading.classList.add('d-none');
                resultAlert.className = 'alert alert-danger mt-2 mb-0 rounded-4 small';
                resultAlert.textContent = 'Terjadi kesalahan jaringan saat memindai folder foto.';
            }
        }

        if (btnRescan) btnRescan.addEventListener('click', runScan);

        btnStart.addEventListener('click', async () => {
            if (isRunning || filesToResize.length === 0) return;
            isRunning = true;
            btnStart.classList.add('d-none');
            if (btnRescan) btnRescan.disabled = true;
            progressWrap.classList.remove('d-none');
            resultAlert.className = 'alert d-none mt-3 mb-0 rounded-4 small';

            const total = filesToResize.length;
            const batchSize = 10;
            let done = 0;
            let sumResized = 0;
            let sumSkipped = 0;
            let sumFailed = 0;
            let sumBytesBefore = 0;
            let sumBytesAfter = 0;

            const bar = document.getElementById('rsProgressBar');
            const pctEl = document.getElementById('rsProgressPct');
            const lblEl = document.getElementById('rsProgressLabel');

            try {
                for (let i = 0; i < total; i += batchSize) {
                    const chunk = filesToResize.slice(i, i + batchSize);
                    lblEl.textContent = `Memproses ${Math.min(i + chunk.length, total)} dari ${total} foto...`;

                    const resp = await fetch('index.php?ajax_resize_foto=1&action=batch', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ files: chunk })
                    });
                    const res = await resp.json();
                    if (!res.ok) throw new Error(res.error || 'Gagal memproses batch.');

                    done += chunk.length;
                    sumResized += res.resized || 0;
                    sumSkipped += res.skipped || 0;
                    sumFailed += res.failed || 0;
                    sumBytesBefore += res.bytes_before || 0;
                    sumBytesAfter += res.bytes_after || 0;

                    const pct = Math.min(100, Math.round((done / total) * 100));
                    bar.style.width = pct + '%';
                    pctEl.textContent = pct + '%';
                    document.getElementById('rsCountResized').textContent = sumResized;
                    document.getElementById('rsCountSkipped').textContent = sumSkipped;
                    document.getElementById('rsCountFailed').textContent = sumFailed;
                    document.getElementById('rsSavedMb').textContent = fmtMb(Math.max(0, sumBytesBefore - sumBytesAfter));
                }

                bar.classList.remove('progress-bar-animated');
                lblEl.textContent = 'Selesai!';
                const savedMb = fmtMb(Math.max(0, sumBytesBefore - sumBytesAfter));
                resultAlert.className = 'alert alert-success mt-3 mb-0 rounded-4 small';
                resultAlert.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i><strong>Optimasi selesai!</strong> ${sumResized} foto berhasil di-resize tanpa mengubah nama file (hemat <strong>${savedMb}</strong>).`;
                btnReload.classList.remove('d-none');
            } catch (err) {
                bar.classList.remove('progress-bar-animated');
                bar.classList.add('bg-danger');
                resultAlert.className = 'alert alert-danger mt-3 mb-0 rounded-4 small';
                resultAlert.textContent = 'Proses terhenti: ' + err.message;
            } finally {
                isRunning = false;
                if (btnRescan) btnRescan.disabled = false;
            }
        });

        runScan();
    }

    function initActiveTab(tabName, opts) {
        if (tabName === 'upload') initUploadTab(opts);
        else if (tabName === 'daftar_foto') initDaftarFotoTab();
        else if (tabName === 'optimasi') initOptimasiTab();
    }

    // ===== 6. GLOBAL SHARED MODAL LISTENERS =====
    const fotoPreviewModalEl = document.getElementById('fotoPreviewModal');
    if (fotoPreviewModalEl) {
        fotoPreviewModalEl.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;
            if (!trigger) return;
            const fotoNama = trigger.dataset.fotoNama || 'Siswa';
            const fotoImage = document.getElementById('fotoPreviewImage');
            if (fotoImage) {
                fotoImage.src = trigger.dataset.fotoSrc || '';
                fotoImage.alt = `Foto ${fotoNama}`;
            }
            const lbl = document.getElementById('fotoPreviewModalLabel');
            if (lbl) lbl.textContent = `Foto ${fotoNama}`;
        });
    }

    const webcamModalEl = document.getElementById('webcamModal');
    if (webcamModalEl) {
        webcamModalEl.addEventListener('hidden.bs.modal', () => {
            window.stopWebcam();
        });
    }

    const detailDapodikModalEl = document.getElementById('detailDapodikModal');
    if (detailDapodikModalEl) {
        detailDapodikModalEl.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            if (!button) return;

            let data = {};
            try {
                const rawJson = button.getAttribute('data-dapodik');
                if (rawJson) data = JSON.parse(rawJson);
            } catch (e) {}

            const getVal = (v, def = '-') => {
                if (v === null || v === undefined) return def;
                const s = String(v).trim();
                if (s === '' || s === '0' || s === '-' || s.toLowerCase() === 'null') return def;
                return s;
            };
            const fmtNum = (v) => {
                const s = getVal(v, '');
                if (!s || isNaN(Number(s)) || Number(s) <= 0) return '';
                return String(Number(s));
            };

            const nama = getVal(data.nama || data.nama_siswa, '-');
            const rombel = getVal(data.kelas_rombel, getVal(data.rombel, data.kelas || '-'));
            detailDapodikModalEl.querySelector('#detail_nama_header').textContent = nama;
            detailDapodikModalEl.querySelector('#detail_rombel_header').textContent = rombel;

            detailDapodikModalEl.querySelector('#detail_nama').textContent = nama;
            detailDapodikModalEl.querySelector('#detail_nipd').textContent = getVal(data.nipd);
            detailDapodikModalEl.querySelector('#detail_nisn').textContent = getVal(data.nisn);
            detailDapodikModalEl.querySelector('#detail_nik').textContent = getVal(data.nik);

            const jkRaw = String(data.jenis_kelamin || '').trim().toUpperCase();
            let jkText = '-';
            if (jkRaw === 'L' || jkRaw === 'LAKI-LAKI') jkText = 'Laki-laki (L)';
            else if (jkRaw === 'P' || jkRaw === 'PEREMPUAN') jkText = 'Perempuan (P)';
            detailDapodikModalEl.querySelector('#detail_jk').textContent = jkText;

            let ttl = '-';
            const tempat = getVal(data.tempat_lahir, '');
            let tgl = '';
            if (data.tanggal_lahir && data.tanggal_lahir !== '-' && data.tanggal_lahir !== '0000-00-00') {
                try {
                    tgl = new Date(data.tanggal_lahir).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
                } catch (err) {
                    tgl = data.tanggal_lahir;
                }
            }
            if (tempat && tgl) ttl = `${tempat}, ${tgl}`;
            else if (tempat) ttl = tempat;
            else if (tgl) ttl = tgl;
            detailDapodikModalEl.querySelector('#detail_ttl').textContent = ttl;
            detailDapodikModalEl.querySelector('#detail_anak_ke').textContent = getVal(data.anak_ke);

            detailDapodikModalEl.querySelector('#detail_rombel').textContent = getVal(data.rombel, rombel);
            detailDapodikModalEl.querySelector('#detail_kelas_rombel').textContent = getVal(data.kelas_rombel, rombel);
            detailDapodikModalEl.querySelector('#detail_tahun_ajaran').textContent = getVal(data.tahun_ajaran);
            detailDapodikModalEl.querySelector('#detail_sekolah_asal').textContent = getVal(data.sekolah_asal);

            const tb = fmtNum(data.tinggi_badan);
            const bb = fmtNum(data.berat_badan);
            let fisikText = '-';
            if (tb && bb) fisikText = `${tb} cm / ${bb} kg`;
            else if (tb) fisikText = `${tb} cm`;
            else if (bb) fisikText = `${bb} kg`;
            detailDapodikModalEl.querySelector('#detail_fisik').textContent = fisikText;

            detailDapodikModalEl.querySelector('#detail_alamat_jalan').textContent = getVal(data.alamat_jalan);
            const rt = getVal(data.rt, '');
            const rw = getVal(data.rw, '');
            let rtrwText = '-';
            if (rt && rw) rtrwText = `RT ${rt} / RW ${rw}`;
            else if (rt) rtrwText = `RT ${rt}`;
            else if (rw) rtrwText = `RW ${rw}`;
            detailDapodikModalEl.querySelector('#detail_rt_rw').textContent = rtrwText;

            detailDapodikModalEl.querySelector('#detail_dusun').textContent = getVal(data.dusun);
            detailDapodikModalEl.querySelector('#detail_kelurahan').textContent = getVal(data.kelurahan);
            detailDapodikModalEl.querySelector('#detail_kecamatan').textContent = getVal(data.kecamatan);
            detailDapodikModalEl.querySelector('#detail_kode_pos').textContent = getVal(data.kode_pos);

            const lintang = getVal(data.lintang, '');
            const bujur = getVal(data.bujur, '');
            detailDapodikModalEl.querySelector('#detail_koordinat').textContent =
                (lintang && bujur && lintang !== '0' && bujur !== '0') ? `${lintang}, ${bujur}` : '-';

            const isKip = (data.penerima_kip == 1 || data.penerima_kip === '1');
            const kipEl = detailDapodikModalEl.querySelector('#detail_kip');
            if (kipEl) {
                kipEl.innerHTML = isKip
                    ? '<span class="badge bg-success"><i class="bi bi-check-circle-fill me-1"></i>Ya (Penerima KIP)</span>'
                    : '<span class="badge bg-secondary">Bukan Penerima</span>';
            }
            detailDapodikModalEl.querySelector('#detail_kks').textContent = getVal(data.no_kks);

            const isPip = (data.layak_pip == 1 || data.layak_pip === '1');
            const pipEl = detailDapodikModalEl.querySelector('#detail_pip');
            if (pipEl) {
                pipEl.innerHTML = isPip
                    ? '<span class="badge bg-success"><i class="bi bi-check-circle-fill me-1"></i>Layak PIP</span>'
                    : '<span class="badge bg-secondary">Tidak</span>';
            }

            const norek = getVal(data.no_rekening_bank, '');
            const atasNama = getVal(data.rekening_atas_nama, '');
            let rekText = '-';
            if (norek && atasNama) rekText = `${norek} (a.n. ${atasNama})`;
            else if (norek) rekText = norek;
            detailDapodikModalEl.querySelector('#detail_rekening').textContent = rekText;
        });
    }

    // Inisialisasi tab awal saat halaman pertama kali dibuka
    setSidebarActive(currentTab);
    initActiveTab(currentTab, {});
})();
