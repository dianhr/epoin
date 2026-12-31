    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function previewFotoPkl(src, caption) {
        document.getElementById('fotoPklImg').src = src;
        document.getElementById('fotoPklCaption').textContent = caption || 'Preview Foto PKL';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('fotoPklModal')).show();
    }

    function openValidasiModal(tipe, id, currentStatus, currentCatatan, namaSiswa) {
        document.getElementById('val_tipe').value = tipe;
        document.getElementById('val_id').value = id;
        document.getElementById('val_nama_siswa').textContent = namaSiswa || '-';
        document.getElementById('val_catatan').value = currentCatatan || '';
        document.getElementById('validasiModalTitle').textContent =
            tipe === 'absen' ? 'Validasi Kehadiran Selfie PKL' : (tipe === 'laporan' ? 'Review Laporan PKL Siswa' : 'Review Jurnal Harian PKL');

        const sel = document.getElementById('val_status');
        if (tipe === 'absen') {
            sel.innerHTML = `
                <option value="disetujui">Disetujui</option>
                <option value="menunggu">Menunggu</option>
                <option value="ditolak">Ditolak</option>
            `;
        } else {
            sel.innerHTML = `
                <option value="disetujui">Disetujui</option>
                <option value="menunggu">Menunggu</option>
                <option value="revisi">Perlu Revisi</option>
            `;
        }
        sel.value = currentStatus || 'disetujui';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('validasiPklModal')).show();
    }

    function openMonitoringSiswa(idSiswa) {
        const modalEl = document.getElementById('monitoringSiswaModal');
        const body = document.getElementById('monSiswaBody');
        document.getElementById('monSiswaTitle').innerHTML = '<i class="fas fa-camera me-2"></i>Monitoring PKL Siswa';
        document.getElementById('monSiswaSub').textContent = 'Memuat data...';
        body.innerHTML = '<div class="text-center py-5 text-muted"><i class="fas fa-spinner fa-spin fa-2x mb-2"></i><div>Memuat data kehadiran &amp; jurnal...</div></div>';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();

        fetch('ajax_monitoring_pkl.php?action=detail_siswa&id_siswa=' + encodeURIComponent(idSiswa))
            .then(r => r.json())
            .then(res => {
                if (res.status !== 'success') {
                    body.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(res.message || 'Gagal memuat data.') + '</div>';
                    return;
                }
                const s = res.siswa || {};
                document.getElementById('monSiswaTitle').innerHTML = '<i class="fas fa-user-graduate me-2"></i>' + escapeHtml(s.nama_siswa || 'Siswa');
                document.getElementById('monSiswaSub').textContent = (s.nama_kelas || '-') + ' • ' + (s.nama_perusahaan || 'Belum ada perusahaan');

                const absList = res.absensi || [];
                const jurList = res.jurnal || [];

                let absHtml = '';
                if (absList.length === 0) {
                    absHtml = '<div class="text-center text-muted py-4">Siswa ini belum pernah mengirim absensi selfie PKL.</div>';
                } else {
                    absHtml = '<div class="row g-3">';
                    absList.forEach(a => {
                        const foto = a.foto_selfie
                            ? `<img src="../${escapeHtml(a.foto_selfie)}" class="pkl-thumb me-3" onclick="previewFotoPkl('../${escapeHtml(a.foto_selfie)}', '${escapeHtml((s.nama_siswa || '') + ' — ' + a.tanggal)}')">`
                            : '<div class="d-grid place-items-center bg-light rounded me-3 text-muted" style="width:58px;height:58px;text-align:center;line-height:58px;"><i class="fas fa-user"></i></div>';
                        absHtml += `
                            <div class="col-md-6">
                                <div class="border rounded-3 p-3 d-flex align-items-start h-100 bg-white">
                                    ${foto}
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                            <strong>${escapeHtml(a.tanggal)}</strong>
                                            <span class="badge text-bg-${a.status === 'hadir' ? 'success' : (a.status === 'izin' ? 'info' : 'warning')}">${escapeHtml(a.status)}</span>
                                        </div>
                                        <div class="small text-muted mb-1"><i class="far fa-clock me-1"></i>${escapeHtml((a.waktu_absen || '').slice(11, 16))} WIB</div>
                                        ${a.lokasi ? `<div class="small text-dark"><i class="fas fa-map-marker-alt text-danger me-1"></i>${escapeHtml(a.lokasi)}</div>` : ''}
                                        ${a.keterangan ? `<div class="small text-muted">${escapeHtml(a.keterangan)}</div>` : ''}
                                        ${a.catatan_pembimbing ? `<div class="small text-primary mt-1"><strong>Catatan:</strong> ${escapeHtml(a.catatan_pembimbing)}</div>` : ''}
                                    </div>
                                </div>
                            </div>`;
                    });
                    absHtml += '</div>';
                }

                let jurHtml = '';
                if (jurList.length === 0) {
                    jurHtml = '<div class="text-center text-muted py-4">Siswa ini belum pernah mengirim jurnal harian PKL.</div>';
                } else {
                    jurHtml = '<div class="d-flex flex-column gap-3">';
                    jurList.forEach(j => {
                        const foto = j.foto_kegiatan
                            ? `<img src="../${escapeHtml(j.foto_kegiatan)}" class="pkl-thumb me-3" onclick="previewFotoPkl('../${escapeHtml(j.foto_kegiatan)}', '${escapeHtml((s.nama_siswa || '') + ' — Jurnal ' + j.tanggal)}')">`
                            : '';
                        jurHtml += `
                            <div class="border rounded-3 p-3 d-flex align-items-start bg-white">
                                ${foto}
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                        <strong>${escapeHtml(j.tanggal)}${j.judul_kegiatan ? ' — ' + escapeHtml(j.judul_kegiatan) : ''}</strong>
                                        <span class="badge text-bg-${j.status_validasi === 'disetujui' ? 'success' : (j.status_validasi === 'revisi' ? 'warning' : 'secondary')}">${escapeHtml(j.status_validasi)}</span>
                                    </div>
                                    <div class="small text-dark" style="white-space:pre-line;">${escapeHtml(j.kegiatan_harian)}</div>
                                    ${j.catatan_pembimbing ? `<div class="small text-primary mt-1"><strong>Catatan:</strong> ${escapeHtml(j.catatan_pembimbing)}</div>` : ''}
                                </div>
                            </div>`;
                    });
                    jurHtml += '</div>';
                }

                body.innerHTML = `
                    <ul class="nav nav-pills mb-3" role="tablist">
                        <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#monSubAbsen" type="button"><i class="fas fa-camera me-1"></i>Kehadiran Selfie (${absList.length})</button></li>
                        <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#monSubJurnal" type="button"><i class="fas fa-book-open me-1"></i>Jurnal Harian (${jurList.length})</button></li>
                    </ul>
                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="monSubAbsen">${absHtml}</div>
                        <div class="tab-pane fade" id="monSubJurnal">${jurHtml}</div>
                    </div>
                `;
            })
            .catch(() => {
                body.innerHTML = '<div class="alert alert-danger mb-0">Terjadi kesalahan saat mengambil data monitoring siswa.</div>';
            });
    }

    const pklPagingState = {
        bimbingan: { page: 1, perPage: 'all' },
        absen: { page: 1, perPage: 1 },
        jurnal: { page: 1, perPage: 1 }
    };

    function applyFilterBimbingan(resetPage = true) {
        if (resetPage) pklPagingState.bimbingan.page = 1;
        const query = (document.getElementById('filterSiswaPkl')?.value || '').trim().toLowerCase();
        const tbl = document.getElementById('tabelBimbinganPkl');
        const mobileWrap = document.getElementById('bimbinganMobileCards');
        const emptyEl = document.getElementById('hasilFilterKosong');
        if (!tbl && !mobileWrap) return;

        const allRows = tbl ? Array.from(tbl.querySelectorAll('tbody tr')) : [];
        const allCards = mobileWrap ? Array.from(mobileWrap.querySelectorAll('.pkl-mobile-card')) : [];
        const totalSource = Math.max(allRows.length, allCards.length);

        const matchedIndices = [];
        for (let i = 0; i < totalSource; i++) {
            const tr = allRows[i];
            const card = allCards[i];
            const textSrc = (tr ? tr.textContent : '') + ' ' + (card ? card.textContent : '');
            const ok = !query || textSrc.toLowerCase().includes(query);
            if (ok) matchedIndices.push(i);
            if (tr) tr.classList.add('d-none');
            if (card) card.classList.add('d-none');
        }

        const isShowAll = (pklPagingState.bimbingan.perPage === 'all' || Number(pklPagingState.bimbingan.perPage) <= 0);
        const effectivePerPage = isShowAll ? Math.max(1, matchedIndices.length) : Number(pklPagingState.bimbingan.perPage);
        const totalPages = Math.max(1, Math.ceil(matchedIndices.length / effectivePerPage));
        if (pklPagingState.bimbingan.page > totalPages) pklPagingState.bimbingan.page = totalPages;

        const start = isShowAll ? 0 : (pklPagingState.bimbingan.page - 1) * effectivePerPage;
        const end = isShowAll ? matchedIndices.length : (start + effectivePerPage);
        matchedIndices.slice(start, end).forEach(idx => {
            if (allRows[idx]) allRows[idx].classList.remove('d-none');
            if (allCards[idx]) allCards[idx].classList.remove('d-none');
        });

        if (emptyEl) emptyEl.classList.toggle('d-none', matchedIndices.length > 0);
        if (tbl) tbl.classList.toggle('d-none', matchedIndices.length === 0);
        if (mobileWrap) mobileWrap.classList.toggle('d-none', matchedIndices.length === 0);

        renderPklPagination(
            document.getElementById('bimbinganPaginationList'),
            document.getElementById('bimbinganPageInfo'),
            document.getElementById('bimbinganPaginationBar'),
            matchedIndices.length,
            pklPagingState.bimbingan,
            () => applyFilterBimbingan(false)
        );
    }

    function changeBimbinganPerPage(val) {
        pklPagingState.bimbingan.perPage = (val === 'all') ? 'all' : Math.max(1, parseInt(val, 10) || 10);
        applyFilterBimbingan(true);
    }

    function renderPklPagination(listEl, infoEl, barEl, totalItems, state, onPageChange) {
        if (!listEl || !infoEl || !barEl) return;
        if (totalItems === 0) {
            barEl.classList.add('d-none');
            return;
        }
        barEl.classList.remove('d-none');
        const isShowAll = (state.perPage === 'all' || Number(state.perPage) <= 0);
        const effectivePerPage = isShowAll ? Math.max(1, totalItems) : Number(state.perPage);
        const totalPages = Math.max(1, Math.ceil(totalItems / effectivePerPage));
        if (state.page > totalPages) state.page = totalPages;
        if (state.page < 1) state.page = 1;

        if (isShowAll || totalPages <= 1) {
            infoEl.textContent = `Menampilkan semua ${totalItems} data`;
            listEl.innerHTML = '';
            return;
        }

        const startIdx = (state.page - 1) * effectivePerPage + 1;
        const endIdx = Math.min(totalItems, state.page * effectivePerPage);
        infoEl.textContent = `Menampilkan ${startIdx}–${endIdx} dari ${totalItems} data`;

        listEl.innerHTML = '';
        const makeItem = (label, targetPage, disabled, active) => {
            const li = document.createElement('li');
            li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'page-link';
            btn.innerHTML = label;
            if (!disabled && !active && targetPage !== null) {
                btn.addEventListener('click', () => {
                    state.page = targetPage;
                    onPageChange();
                });
            }
            li.appendChild(btn);
            return li;
        };

        listEl.appendChild(makeItem('&laquo;', state.page - 1, state.page <= 1, false));

        const pages = [];
        for (let p = 1; p <= totalPages; p++) {
            if (p === 1 || p === totalPages || (p >= state.page - 1 && p <= state.page + 1)) {
                pages.push(p);
            } else if (pages[pages.length - 1] !== '...') {
                pages.push('...');
            }
        }
        pages.forEach(p => {
            if (p === '...') {
                listEl.appendChild(makeItem('&hellip;', null, true, false));
            } else {
                listEl.appendChild(makeItem(String(p), p, false, p === state.page));
            }
        });

        listEl.appendChild(makeItem('&raquo;', state.page + 1, state.page >= totalPages, false));
    }

    function applyFilterAbsen(resetPage = true) {
        if (resetPage) pklPagingState.absen.page = 1;
        const tgl = (document.getElementById('filterAbsenTanggal')?.value || '').trim();
        const sid = (document.getElementById('filterAbsenSiswa')?.value || '').trim();
        const st = (document.getElementById('filterAbsenStatus')?.value || '').trim();
        const tbl = document.getElementById('tabelMonitoringAbsen');
        const mobileWrap = document.getElementById('absenMobileCards');
        const emptyEl = document.getElementById('absenFilterKosong');
        if (!tbl && !mobileWrap) return;

        const allRows = tbl ? Array.from(tbl.querySelectorAll('tbody tr')) : [];
        const allCards = mobileWrap ? Array.from(mobileWrap.querySelectorAll('.pkl-mobile-card')) : [];
        const totalSource = Math.max(allRows.length, allCards.length);

        const matchedIndices = [];
        for (let i = 0; i < totalSource; i++) {
            const tr = allRows[i];
            const card = allCards[i];
            const src = tr || card;
            const ok = (!tgl || src.dataset.tgl === tgl)
                && (!sid || src.dataset.siswa === sid)
                && (!st || src.dataset.status === st);
            if (ok) matchedIndices.push(i);
            if (tr) tr.classList.add('d-none');
            if (card) card.classList.add('d-none');
        }

        const isShowAll = (pklPagingState.absen.perPage === 'all' || Number(pklPagingState.absen.perPage) <= 0);
        const effectivePerPage = isShowAll ? Math.max(1, matchedIndices.length) : Number(pklPagingState.absen.perPage);
        const totalPages = Math.max(1, Math.ceil(matchedIndices.length / effectivePerPage));
        if (pklPagingState.absen.page > totalPages) pklPagingState.absen.page = totalPages;

        const start = isShowAll ? 0 : (pklPagingState.absen.page - 1) * effectivePerPage;
        const end = isShowAll ? matchedIndices.length : (start + effectivePerPage);
        matchedIndices.slice(start, end).forEach(idx => {
            if (allRows[idx]) allRows[idx].classList.remove('d-none');
            if (allCards[idx]) allCards[idx].classList.remove('d-none');
        });

        if (emptyEl) emptyEl.classList.toggle('d-none', matchedIndices.length > 0);
        if (tbl) tbl.classList.toggle('d-none', matchedIndices.length === 0);
        if (mobileWrap) mobileWrap.classList.toggle('d-none', matchedIndices.length === 0);

        renderPklPagination(
            document.getElementById('absenPaginationList'),
            document.getElementById('absenPageInfo'),
            document.getElementById('absenPaginationBar'),
            matchedIndices.length,
            pklPagingState.absen,
            () => applyFilterAbsen(false)
        );
    }

    function changeAbsenPerPage(val) {
        pklPagingState.absen.perPage = (val === 'all') ? 'all' : Math.max(1, parseInt(val, 10) || 10);
        applyFilterAbsen(true);
    }

    function resetFilterAbsen() {
        if (document.getElementById('filterAbsenTanggal')) document.getElementById('filterAbsenTanggal').value = '';
        if (document.getElementById('filterAbsenSiswa')) document.getElementById('filterAbsenSiswa').value = '';
        if (document.getElementById('filterAbsenStatus')) document.getElementById('filterAbsenStatus').value = '';
        applyFilterAbsen(true);
    }

    function applyFilterJurnal(resetPage = true) {
        if (resetPage) pklPagingState.jurnal.page = 1;
        const tgl = (document.getElementById('filterJurnalTanggal')?.value || '').trim();
        const sid = (document.getElementById('filterJurnalSiswa')?.value || '').trim();
        const val = (document.getElementById('filterJurnalValidasi')?.value || '').trim();
        const tbl = document.getElementById('tabelMonitoringJurnal');
        const mobileWrap = document.getElementById('jurnalMobileCards');
        const emptyEl = document.getElementById('jurnalFilterKosong');
        if (!tbl && !mobileWrap) return;

        const allRows = tbl ? Array.from(tbl.querySelectorAll('tbody tr')) : [];
        const allCards = mobileWrap ? Array.from(mobileWrap.querySelectorAll('.pkl-mobile-card')) : [];
        const totalSource = Math.max(allRows.length, allCards.length);

        const matchedIndices = [];
        for (let i = 0; i < totalSource; i++) {
            const tr = allRows[i];
            const card = allCards[i];
            const src = tr || card;
            const ok = (!tgl || src.dataset.tgl === tgl)
                && (!sid || src.dataset.siswa === sid)
                && (!val || src.dataset.validasi === val);
            if (ok) matchedIndices.push(i);
            if (tr) tr.classList.add('d-none');
            if (card) card.classList.add('d-none');
        }

        const isShowAll = (pklPagingState.jurnal.perPage === 'all' || Number(pklPagingState.jurnal.perPage) <= 0);
        const effectivePerPage = isShowAll ? Math.max(1, matchedIndices.length) : Number(pklPagingState.jurnal.perPage);
        const totalPages = Math.max(1, Math.ceil(matchedIndices.length / effectivePerPage));
        if (pklPagingState.jurnal.page > totalPages) pklPagingState.jurnal.page = totalPages;

        const start = isShowAll ? 0 : (pklPagingState.jurnal.page - 1) * effectivePerPage;
        const end = isShowAll ? matchedIndices.length : (start + effectivePerPage);
        matchedIndices.slice(start, end).forEach(idx => {
            if (allRows[idx]) allRows[idx].classList.remove('d-none');
            if (allCards[idx]) allCards[idx].classList.remove('d-none');
        });

        if (emptyEl) emptyEl.classList.toggle('d-none', matchedIndices.length > 0);
        if (tbl) tbl.classList.toggle('d-none', matchedIndices.length === 0);
        if (mobileWrap) mobileWrap.classList.toggle('d-none', matchedIndices.length === 0);

        renderPklPagination(
            document.getElementById('jurnalPaginationList'),
            document.getElementById('jurnalPageInfo'),
            document.getElementById('jurnalPaginationBar'),
            matchedIndices.length,
            pklPagingState.jurnal,
            () => applyFilterJurnal(false)
        );
    }

    function changeJurnalPerPage(val) {
        pklPagingState.jurnal.perPage = (val === 'all') ? 'all' : Math.max(1, parseInt(val, 10) || 10);
        applyFilterJurnal(true);
    }

    function resetFilterJurnal() {
        if (document.getElementById('filterJurnalTanggal')) document.getElementById('filterJurnalTanggal').value = '';
        if (document.getElementById('filterJurnalSiswa')) document.getElementById('filterJurnalSiswa').value = '';
        if (document.getElementById('filterJurnalValidasi')) document.getElementById('filterJurnalValidasi').value = '';
        applyFilterJurnal(true);
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Sidebar toggle
        const sidebar = document.getElementById('sidebar');
        const sidebarOverlay = document.getElementById('sidebarOverlay');
        window.toggleSidebar = function() {
            sidebar.classList.toggle('active');
            sidebarOverlay.classList.toggle('active');
        };
        window.closeSidebar = function() {
            sidebar.classList.remove('active');
            sidebarOverlay.classList.remove('active');
        };

        // Filter & pagination daftar bimbingan
        const filterInput = document.getElementById('filterSiswaPkl');
        if (filterInput) {
            filterInput.addEventListener('input', () => applyFilterBimbingan(true));
        }
        applyFilterBimbingan(true);

        // Filter absen & jurnal listeners + inisialisasi pagination
        ['filterAbsenTanggal', 'filterAbsenSiswa', 'filterAbsenStatus'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', () => applyFilterAbsen(true));
        });
        ['filterJurnalTanggal', 'filterJurnalSiswa', 'filterJurnalValidasi'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', () => applyFilterJurnal(true));
        });
        applyFilterAbsen(true);
        applyFilterJurnal(true);

        // Form validasi pembimbing
        const formVal = document.getElementById('formValidasiPkl');
        if (formVal) {
            formVal.addEventListener('submit', function(e) {
                e.preventDefault();
                const tipe = document.getElementById('val_tipe').value;
                const fd = new FormData(this);
                fd.append('action', tipe === 'absen' ? 'validasi_absen' : (tipe === 'laporan' ? 'validasi_laporan' : 'validasi_jurnal'));

                const btn = this.querySelector('button[type="submit"]');
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Menyimpan...';

                fetch('ajax_monitoring_pkl.php', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(data => {
                        alert(data.message || 'Selesai.');
                        if (data.status === 'success') {
                            const modalInst = bootstrap.Modal.getInstance(document.getElementById('validasiPklModal'));
                            if (modalInst) modalInst.hide();
                            if (tipe === 'absen') loadTabKehadiran(true);
                            else if (tipe === 'laporan') loadTabLaporan(true);
                            else loadTabJurnal(true);
                        }
                    })
                    .catch(() => alert('Gagal menyimpan validasi.'))
                    .finally(() => {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-save me-1"></i>Simpan Validasi';
                    });
            });
        }

        // Fungsi format tanggal
        function formatTanggalJS(tanggal) {
            if (!tanggal) return '-';
            const d = new Date(tanggal);
            if (isNaN(d.getTime())) return '-';
            return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
        }

        function formatTanggalUntukInput(tanggal) {
            if (!tanggal) return '';
            const d = new Date(tanggal);
            if (isNaN(d.getTime())) return '';
            const day = String(d.getDate()).padStart(2, '0');
            const month = String(d.getMonth() + 1).padStart(2, '0');
            return `${day}:${month}:${d.getFullYear()}`;
        }

        function formatTanggalUntukServer(tanggal) {
            if (!tanggal || !/^\d{2}:\d{2}:\d{4}$/.test(tanggal)) return null;
            const parts = tanggal.split(':');
            return `${parts[2]}-${parts[1]}-${parts[0]}`;
        }

        // Modal Detail (Modern dengan Foto Siswa & Selfie Terbaru)
        const detailPklModal = document.getElementById('detailPklModal');
        if (detailPklModal) {
            detailPklModal.addEventListener('show.bs.modal', event => {
                try {
                    const pklData = JSON.parse(event.relatedTarget.getAttribute('data-pkl'));
                    const nama = pklData.nama_siswa || '-';
                    const pembimbing = pklData.pembimbing_industri || pklData.pembimbing_industri_perusahaan || '-';
                    const periode = `${formatTanggalJS(pklData.mulai)} s.d. ${formatTanggalJS(pklData.akhir)}`;

                    // Avatar / Foto Siswa (jika ada foto profil, atau fallback ke selfie terbaru, atau inisial)
                    const avatarWrap = detailPklModal.querySelector('#detail_avatar_wrap');
                    const fotoProfil = (pklData.foto_siswa_url || '').trim();
                    const fotoSelfie = (pklData.latest_selfie_url || '').trim();
                    const fotoUtama = fotoProfil || fotoSelfie;
                    if (fotoUtama) {
                        const img = document.createElement('img');
                        img.src = fotoUtama;
                        img.alt = nama;
                        img.title = 'Klik untuk perbesar foto';
                        img.onclick = () => previewFotoPkl(fotoUtama, nama + (fotoProfil ? ' — Foto Siswa' : ' — Selfie PKL Terbaru'));
                        avatarWrap.innerHTML = '';
                        avatarWrap.appendChild(img);
                    } else {
                        const words = nama.trim().split(/\s+/).filter(Boolean);
                        const initials = words.length >= 2
                            ? (words[0][0] + words[1][0]).toUpperCase()
                            : (nama.slice(0, 2).toUpperCase() || 'PK');
                        avatarWrap.textContent = initials;
                    }

                    detailPklModal.querySelector('#detail_nama_siswa').textContent = nama;
                    const idParts = [];
                    if (pklData.nama_kelas) idParts.push(pklData.nama_kelas);
                    if (pklData.nis) idParts.push('NIS ' + pklData.nis);
                    if (pklData.nisn) idParts.push('NISN ' + pklData.nisn);
                    detailPklModal.querySelector('#detail_identitas_siswa').textContent = idParts.join(' · ') || '-';

                    const stBadge = detailPklModal.querySelector('#detail_status_badge');
                    stBadge.textContent = pklData.status_label || 'Aktif';
                    stBadge.className = 'badge rounded-pill text-bg-' + (pklData.status_badge || 'primary');

                    detailPklModal.querySelector('#detail_tot_hadir').textContent = pklData.total_hadir ?? 0;
                    detailPklModal.querySelector('#detail_tot_jurnal').textContent = pklData.total_jurnal ?? 0;
                    detailPklModal.querySelector('#detail_nama_perusahaan').textContent = pklData.nama_perusahaan || '-';
                    detailPklModal.querySelector('#detail_alamat_perusahaan').innerHTML = pklData.alamat ? escapeHtml(pklData.alamat).replace(/\n/g, '<br>') : '-';
                    detailPklModal.querySelector('#detail_periode').textContent = periode;
                    detailPklModal.querySelector('#detail_pembimbing_industri').textContent = pembimbing;
                    detailPklModal.querySelector('#detail_nilai_pkl').textContent = pklData.nilai_pkl !== null && pklData.nilai_pkl !== '' ? pklData.nilai_pkl : '-';
                    detailPklModal.querySelector('#detail_catatan_pkl').innerHTML = pklData.catatan_pkl
                        ? escapeHtml(pklData.catatan_pkl).replace(/\n/g, '<br>')
                        : '<span class="text-muted fst-italic">Belum ada catatan pembimbing.</span>';

                    // Kartu Selfie Terbaru (jika ada)
                    const selfieSec = detailPklModal.querySelector('#detail_selfie_section');
                    const selfieImg = detailPklModal.querySelector('#detail_selfie_img');
                    const selfieInfo = detailPklModal.querySelector('#detail_selfie_info');
                    if (fotoSelfie) {
                        selfieImg.src = fotoSelfie;
                        selfieImg.onclick = () => previewFotoPkl(fotoSelfie, `${nama} — Selfie PKL (${pklData.latest_selfie_info || ''})`);
                        selfieInfo.textContent = pklData.latest_selfie_info || '-';
                        selfieSec.classList.remove('d-none');
                    } else {
                        selfieSec.classList.add('d-none');
                    }

                    // Rincian Nilai Capaian Kompetensi di Modal Detail
                    const capSec = detailPklModal.querySelector('#detail_capaian_section');
                    const capTbody = detailPklModal.querySelector('#detail_capaian_tbody');
                    const capList = Array.isArray(pklData.nilai_capaian) ? pklData.nilai_capaian : [];
                    if (capSec && capTbody) {
                        if (capList.length > 0) {
                            capTbody.innerHTML = capList.map(c => `
                                <tr>
                                    <td class="small">${escapeHtml(c.deskripsi || '-')}</td>
                                    <td class="text-center fw-bold text-success">${c.nilai !== null && c.nilai !== '' ? escapeHtml(String(c.nilai)) : '-'}</td>
                                </tr>
                            `).join('');
                            capSec.classList.remove('d-none');
                        } else {
                            capTbody.innerHTML = '';
                            capSec.classList.add('d-none');
                        }
                    }

                    // Tombol pintasan monitoring siswa
                    const btnMon = detailPklModal.querySelector('#detail_btn_monitoring');
                    if (btnMon) {
                        const sid = parseInt(pklData.id_siswa || 0, 10);
                        btnMon.classList.toggle('d-none', !sid);
                        btnMon.onclick = () => {
                            if (sid > 0) setTimeout(() => openMonitoringSiswa(sid), 200);
                        };
                    }
                } catch (e) {
                    console.error("Error saat membuka modal detail:", e);
                }
            });
        }

        // Master Capaian Kompetensi untuk Form 2 Kolom (Deskripsi & Nilai)
        const CAPAIAN_MASTER = window.PKL_CAPAIAN_MASTER || [];
        let currentEditCapaianScores = {};

        function getPredikatKompetensiPkl(val) {
            if (val === '' || val === null || val === undefined || isNaN(val)) return null;
            const n = parseFloat(val);
            if (n >= 90) return { label: 'Sangat Kompeten', phrase: 'Murid sangat kompeten', cls: 'bg-success text-white' };
            if (n >= 75) return { label: 'Kompeten', phrase: 'Murid kompeten', cls: 'bg-primary text-white' };
            if (n >= 60) return { label: 'Cukup Kompeten', phrase: 'Murid cukup kompeten', cls: 'bg-warning text-dark' };
            return { label: 'Belum Kompeten', phrase: 'Murid belum kompeten', cls: 'bg-danger text-white' };
        }

        function formatKalimatCapaianPkl(baseDesk, pred) {
            const clean = String(baseDesk || '')
                .replace(/^(?:Murid\s+)?(?:sangat kompeten|cukup kompeten|belum kompeten|kompeten)(?:\s*[—:\-]\s*|\s+)/i, '')
                .trim();
            if (!pred) return clean;
            // Turunkan huruf pertama jika bukan singkatan (mis. Menerapkan -> menerapkan)
            const body = /^[A-Z][a-z]/.test(clean) ? (clean.charAt(0).toLowerCase() + clean.slice(1)) : clean;
            return `${pred.phrase} ${body}`.trim();
        }

        function updateRowPredikatPkl(inp) {
            const tr = inp.closest('tr');
            if (!tr) return;
            const baseDesk = tr.dataset.baseDesk || '';
            const pred = getPredikatKompetensiPkl((inp.value || '').trim());
            const badgeEl = tr.querySelector('.predikat-badge-slot');
            const textEl = tr.querySelector('.desk-preview-text');
            const hiddenEl = tr.querySelector('input.inp-capaian-desk');
            const kalimat = formatKalimatCapaianPkl(baseDesk, pred);
            if (pred) {
                if (badgeEl) badgeEl.innerHTML = `<span class="badge ${pred.cls} ms-1">${pred.label}</span>`;
                if (textEl) textEl.textContent = kalimat;
                if (hiddenEl) hiddenEl.value = kalimat;
            } else {
                if (badgeEl) badgeEl.innerHTML = '';
                if (textEl) textEl.textContent = baseDesk;
                if (hiddenEl) hiddenEl.value = baseDesk;
            }
        }

        window.recalcEditCapaianAverage = function () {
            const inputs = document.querySelectorAll('#edit_capaian_tbody input.inp-capaian-nilai');
            let sum = 0, cnt = 0;
            inputs.forEach(inp => {
                updateRowPredikatPkl(inp);
                const raw = (inp.value || '').trim();
                const cid = inp.dataset.capId;
                if (raw !== '' && !isNaN(raw)) {
                    const num = Math.max(0, Math.min(100, parseFloat(raw)));
                    currentEditCapaianScores[cid] = num;
                    sum += num;
                    cnt++;
                } else {
                    delete currentEditCapaianScores[cid];
                }
            });
            const infoEl = document.getElementById('edit_capaian_avg_info');
            const nilaiAkhirEl = document.getElementById('edit_nilai_pkl');
            if (cnt > 0) {
                const avg = Math.round((sum / cnt) * 10) / 10;
                const avgPred = getPredikatKompetensiPkl(avg);
                if (infoEl) infoEl.textContent = `Rata-rata (${cnt} deskripsi): ${avg}${avgPred ? ' (' + avgPred.label + ')' : ''}`;
                if (nilaiAkhirEl) nilaiAkhirEl.value = Math.round(sum / cnt);
            } else {
                if (infoEl) infoEl.textContent = '';
            }
        };

        window.renderEditCapaianTable = function () {
            const tbody = document.getElementById('edit_capaian_tbody');
            const selMapel = document.getElementById('edit_capaian_mapel_filter');
            const selTingkat = document.getElementById('edit_capaian_tingkat_filter');
            const linkKelola = document.getElementById('linkKelolaCapaianPkl');
            if (!tbody) return;

            const mapelId = parseInt(selMapel?.value || '0', 10) || 0;
            const tingkat = (selTingkat?.value || '').trim();
            if (linkKelola && mapelId > 0) {
                linkKelola.href = `../pages/capaian_kompetensi.php?id=${mapelId}&tingkat=${encodeURIComponent(tingkat || 'XII')}`;
            }

            let rows = CAPAIAN_MASTER.filter(r => (!mapelId || r.id_mapel === mapelId) && (!tingkat || r.tingkat_kelas === tingkat));
            // Jika filter tingkat XII kosong untuk mapel terpilih, tampilkan semua tingkat untuk mapel tersebut
            if (rows.length === 0 && mapelId > 0 && tingkat !== '') {
                rows = CAPAIAN_MASTER.filter(r => r.id_mapel === mapelId);
                if (rows.length > 0 && selTingkat) selTingkat.value = '';
            }

            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="2" class="text-center text-muted small py-3">Belum ada deskripsi capaian kompetensi untuk mapel ini. Silakan tambah terlebih dahulu di halaman Capaian Kompetensi.</td></tr>';
                const infoEl = document.getElementById('edit_capaian_avg_info');
                if (infoEl) infoEl.textContent = '';
                return;
            }

            tbody.innerHTML = rows.map(r => {
                const savedVal = (currentEditCapaianScores[r.id] !== undefined && currentEditCapaianScores[r.id] !== null)
                    ? currentEditCapaianScores[r.id]
                    : '';
                const pred = getPredikatKompetensiPkl(savedVal);
                const katBadge = r.kategori === 'perlu_peningkatan'
                    ? '<span class="badge bg-warning-subtle text-warning-emphasis me-1">Perlu Peningkatan</span>'
                    : '<span class="badge bg-success-subtle text-success me-1">Mencapai</span>';
                const predBadgeHtml = pred ? `<span class="badge ${pred.cls} ms-1">${pred.label}</span>` : '';
                const kalimatAwal = formatKalimatCapaianPkl(r.keterangan, pred);
                const previewHtml = escapeHtml(kalimatAwal);
                const hiddenVal = kalimatAwal;
                return `
                    <tr data-base-desk="${escapeHtml(r.keterangan)}">
                        <td class="small">
                            <div class="mb-1">${katBadge}<span class="badge bg-light text-muted border">Kls ${escapeHtml(r.tingkat_kelas)} · Smt ${r.semester_aktual}</span><span class="predikat-badge-slot">${predBadgeHtml}</span></div>
                            <div class="text-dark desk-preview-text">${previewHtml}</div>
                            <input type="hidden" class="inp-capaian-desk" name="capaian_deskripsi[${r.id}]" value="${escapeHtml(hiddenVal)}">
                        </td>
                        <td class="text-center">
                            <input type="number" class="form-control form-control-sm text-center fw-bold inp-capaian-nilai"
                                   data-cap-id="${r.id}"
                                   name="capaian_nilai[${r.id}]"
                                   min="0" max="100" step="1"
                                   placeholder="0-100"
                                   value="${escapeHtml(String(savedVal))}"
                                   oninput="recalcEditCapaianAverage()">
                        </td>
                    </tr>
                `;
            }).join('');

            // Hitung ringkasan awal tanpa menimpa nilai_pkl manual jika belum ada nilai capaian
            const inputs = tbody.querySelectorAll('input.inp-capaian-nilai');
            let sum = 0, cnt = 0;
            inputs.forEach(inp => {
                const raw = (inp.value || '').trim();
                if (raw !== '' && !isNaN(raw)) { sum += parseFloat(raw); cnt++; }
            });
            const infoEl = document.getElementById('edit_capaian_avg_info');
            if (infoEl) infoEl.textContent = cnt > 0 ? `Rata-rata (${cnt} deskripsi): ${Math.round((sum / cnt) * 10) / 10}` : '';
        };

        // Modal Edit (Modern dengan Foto & Identitas Siswa + Nilai Per Deskripsi)
        const editPklModal = document.getElementById('editPklModal');
        if (editPklModal) {
            editPklModal.addEventListener('show.bs.modal', event => {
                try {
                    const pklData = JSON.parse(event.relatedTarget.getAttribute('data-pkl'));
                    const nama = pklData.nama_siswa || '-';

                    const avatarWrap = editPklModal.querySelector('#edit_avatar_wrap');
                    const fotoProfil = (pklData.foto_siswa_url || '').trim();
                    const fotoSelfie = (pklData.latest_selfie_url || '').trim();
                    const fotoUtama = fotoProfil || fotoSelfie;
                    if (fotoUtama) {
                        const img = document.createElement('img');
                        img.src = fotoUtama;
                        img.alt = nama;
                        img.title = 'Klik untuk perbesar foto';
                        img.onclick = () => previewFotoPkl(fotoUtama, nama + (fotoProfil ? ' — Foto Siswa' : ' — Selfie PKL Terbaru'));
                        avatarWrap.innerHTML = '';
                        avatarWrap.appendChild(img);
                    } else {
                        const words = nama.trim().split(/\s+/).filter(Boolean);
                        const initials = words.length >= 2
                            ? (words[0][0] + words[1][0]).toUpperCase()
                            : (nama.slice(0, 2).toUpperCase() || 'PK');
                        avatarWrap.textContent = initials;
                    }

                    editPklModal.querySelector('#edit_nama_siswa').textContent = nama;
                    const idParts = [];
                    if (pklData.nama_kelas) idParts.push(pklData.nama_kelas);
                    if (pklData.nis) idParts.push('NIS ' + pklData.nis);
                    if (pklData.nisn) idParts.push('NISN ' + pklData.nisn);
                    editPklModal.querySelector('#edit_identitas_siswa').textContent = idParts.join(' · ') || '-';

                    const stBadge = editPklModal.querySelector('#edit_status_badge');
                    stBadge.textContent = pklData.status_label || 'Aktif';
                    stBadge.className = 'badge rounded-pill text-bg-' + (pklData.status_badge || 'primary');

                    editPklModal.querySelector('#edit_tot_hadir').textContent = pklData.total_hadir ?? 0;
                    editPklModal.querySelector('#edit_tot_jurnal').textContent = pklData.total_jurnal ?? 0;

                    editPklModal.querySelector('#edit_id_pkl').value = pklData.id_pkl || '';
                    editPklModal.querySelector('#edit_id_perusahaan_lama').value = pklData.id_perusahaan || '';
                    editPklModal.querySelector('#edit_id_perusahaan').value = pklData.id_perusahaan || '';
                    editPklModal.querySelector('#edit_mulai').value = formatTanggalUntukInput(pklData.mulai);
                    editPklModal.querySelector('#edit_akhir').value = formatTanggalUntukInput(pklData.akhir);
                    editPklModal.querySelector('#edit_pembimbing_industri').value = pklData.pembimbing_industri || pklData.pembimbing_industri_perusahaan || '';
                    editPklModal.querySelector('#edit_nilai_pkl').value = pklData.nilai_pkl || '';
                    editPklModal.querySelector('#edit_catatan_pkl').value = pklData.catatan_pkl || '';

                    // Muat nilai per deskripsi capaian kompetensi yang sudah tersimpan
                    currentEditCapaianScores = {};
                    const savedCap = Array.isArray(pklData.nilai_capaian) ? pklData.nilai_capaian : [];
                    savedCap.forEach(c => {
                        if (c.id_capaian && c.nilai !== null && c.nilai !== '') {
                            currentEditCapaianScores[c.id_capaian] = c.nilai;
                        }
                    });
                    renderEditCapaianTable();
                } catch (e) {
                    console.error("Error saat membuka modal edit:", e);
                }
            });
        }

        // ===== MODAL KHUSUS ISI NILAI PER CAPAIAN KOMPETENSI =====
        let currentNcScores = {};

        window.recalcNcAverage = function () {
            const inputs = document.querySelectorAll('#nc_capaian_tbody input.inp-nc-nilai');
            let sum = 0, cnt = 0;
            inputs.forEach(inp => {
                updateRowPredikatPkl(inp);
                const raw = (inp.value || '').trim();
                const cid = inp.dataset.capId;
                if (raw !== '' && !isNaN(raw)) {
                    const num = Math.max(0, Math.min(100, parseFloat(raw)));
                    currentNcScores[cid] = num;
                    sum += num;
                    cnt++;
                } else {
                    delete currentNcScores[cid];
                }
            });
            const avgView = document.getElementById('nc_nilai_avg_view');
            const avgHidden = document.getElementById('nc_nilai_pkl_hidden');
            const infoEl = document.getElementById('nc_avg_info');
            if (cnt > 0) {
                const avg = Math.round((sum / cnt) * 10) / 10;
                const avgRound = Math.round(sum / cnt);
                const pred = getPredikatKompetensiPkl(avg);
                if (avgView) avgView.textContent = String(avgRound);
                if (avgHidden) avgHidden.value = String(avgRound);
                if (infoEl) infoEl.textContent = `Terisi ${cnt} deskripsi • Rata-rata: ${avg}${pred ? ' (' + pred.label + ')' : ''}`;
            } else {
                if (avgView) avgView.textContent = '-';
                if (avgHidden) avgHidden.value = '';
                if (infoEl) infoEl.textContent = '';
            }
        };

        window.renderNcCapaianTable = function () {
            const tbody = document.getElementById('nc_capaian_tbody');
            const selMapel = document.getElementById('nc_mapel_filter');
            const selTingkat = document.getElementById('nc_tingkat_filter');
            const linkKelola = document.getElementById('nc_link_kelola');
            if (!tbody) return;

            const mapelId = parseInt(selMapel?.value || '0', 10) || 0;
            const tingkat = (selTingkat?.value || '').trim();
            if (linkKelola && mapelId > 0) {
                linkKelola.href = `../pages/capaian_kompetensi.php?id=${mapelId}&tingkat=${encodeURIComponent(tingkat || 'XII')}`;
            }

            let rows = CAPAIAN_MASTER.filter(r => (!mapelId || r.id_mapel === mapelId) && (!tingkat || r.tingkat_kelas === tingkat));
            if (rows.length === 0 && mapelId > 0 && tingkat !== '') {
                rows = CAPAIAN_MASTER.filter(r => r.id_mapel === mapelId);
                if (rows.length > 0 && selTingkat) selTingkat.value = '';
            }

            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="3" class="text-center text-muted small py-3">Belum ada deskripsi capaian kompetensi untuk mata pelajaran PKL ini.</td></tr>';
                return;
            }

            tbody.innerHTML = rows.map((r, idx) => {
                const savedVal = (currentNcScores[r.id] !== undefined && currentNcScores[r.id] !== null) ? currentNcScores[r.id] : '';
                const pred = getPredikatKompetensiPkl(savedVal);
                const katBadge = r.kategori === 'perlu_peningkatan'
                    ? '<span class="badge bg-warning-subtle text-warning-emphasis me-1">Perlu Peningkatan</span>'
                    : '<span class="badge bg-success-subtle text-success me-1">Mencapai</span>';
                const predBadgeHtml = pred ? `<span class="badge ${pred.cls} ms-1">${pred.label}</span>` : '';
                const kalimatAwal = formatKalimatCapaianPkl(r.keterangan, pred);
                return `
                    <tr data-base-desk="${escapeHtml(r.keterangan)}">
                        <td class="text-center small fw-semibold">${idx + 1}</td>
                        <td class="small">
                            <div class="mb-1">${katBadge}<span class="badge bg-light text-muted border">Kls ${escapeHtml(r.tingkat_kelas)} · Smt ${r.semester_aktual}</span><span class="predikat-badge-slot">${predBadgeHtml}</span></div>
                            <div class="text-dark desk-preview-text">${escapeHtml(kalimatAwal)}</div>
                            <input type="hidden" class="inp-capaian-desk" name="capaian_deskripsi[${r.id}]" value="${escapeHtml(kalimatAwal)}">
                        </td>
                        <td class="text-center">
                            <input type="number" class="form-control form-control-sm text-center fw-bold inp-nc-nilai"
                                   data-cap-id="${r.id}"
                                   name="capaian_nilai[${r.id}]"
                                   min="0" max="100" step="1"
                                   placeholder="0-100"
                                   value="${escapeHtml(String(savedVal))}"
                                   oninput="recalcNcAverage()">
                        </td>
                    </tr>
                `;
            }).join('');

            recalcNcAverage();
        };

        const nilaiCapaianModalEl = document.getElementById('nilaiCapaianPklModal');
        if (nilaiCapaianModalEl) {
            nilaiCapaianModalEl.addEventListener('show.bs.modal', event => {
                try {
                    const pklData = JSON.parse(event.relatedTarget.getAttribute('data-pkl') || '{}');
                    const nama = pklData.nama_siswa || '-';
                    const avatarWrap = nilaiCapaianModalEl.querySelector('#nc_avatar_wrap');
                    const fotoUtama = (pklData.foto_siswa_url || '').trim() || (pklData.latest_selfie_url || '').trim();
                    if (fotoUtama) {
                        const img = document.createElement('img');
                        img.src = fotoUtama;
                        img.alt = nama;
                        img.onclick = () => previewFotoPkl(fotoUtama, nama);
                        avatarWrap.innerHTML = '';
                        avatarWrap.appendChild(img);
                    } else {
                        const words = nama.trim().split(/\s+/).filter(Boolean);
                        avatarWrap.textContent = words.length >= 2 ? (words[0][0] + words[1][0]).toUpperCase() : (nama.slice(0, 2).toUpperCase() || 'PK');
                    }

                    nilaiCapaianModalEl.querySelector('#nc_id_pkl').value = pklData.id_pkl || '';
                    nilaiCapaianModalEl.querySelector('#nc_nama_siswa').textContent = nama;
                    const idParts = [];
                    if (pklData.nama_kelas) idParts.push(pklData.nama_kelas);
                    if (pklData.nis) idParts.push('NIS ' + pklData.nis);
                    nilaiCapaianModalEl.querySelector('#nc_identitas_siswa').textContent = idParts.join(' · ') || '-';
                    nilaiCapaianModalEl.querySelector('#nc_perusahaan_siswa').textContent = pklData.nama_perusahaan || '-';
                    nilaiCapaianModalEl.querySelector('#nc_nilai_avg_view').textContent = (pklData.nilai_pkl !== null && pklData.nilai_pkl !== '') ? pklData.nilai_pkl : '-';
                    nilaiCapaianModalEl.querySelector('#nc_nilai_pkl_hidden').value = pklData.nilai_pkl || '';

                    currentNcScores = {};
                    const savedCap = Array.isArray(pklData.nilai_capaian) ? pklData.nilai_capaian : [];
                    savedCap.forEach(c => {
                        if (c.id_capaian && c.nilai !== null && c.nilai !== '') {
                            currentNcScores[c.id_capaian] = c.nilai;
                        }
                    });
                    renderNcCapaianTable();
                } catch (e) {
                    console.error('Error saat membuka modal nilai capaian:', e);
                }
            });
        }

        const formNilaiCapaianPkl = document.getElementById('formNilaiCapaianPkl');
        if (formNilaiCapaianPkl) {
            formNilaiCapaianPkl.addEventListener('submit', function (e) {
                e.preventDefault();
                const btn = this.querySelector('button[type="submit"]');
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Menyimpan...';

                const fd = new FormData(this);
                const id_pkl = fd.get('id_pkl');
                fetch('ajax_update_bimbingan_pkl.php', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(data => {
                        alert(data.message || 'Selesai.');
                        if (data.status === 'success' && data.updated_data) {
                            const upd = data.updated_data;
                            const row = Array.from(document.querySelectorAll('button[data-pkl]')).find(button => {
                                try {
                                    return String(JSON.parse(button.getAttribute('data-pkl')).id_pkl) === String(id_pkl);
                                } catch (err) { return false; }
                            })?.closest('tr');
                            if (row) {
                                const scoreCell = row.querySelector('.pkl-score');
                                if (scoreCell) {
                                    scoreCell.textContent = (upd.nilai_pkl !== null && upd.nilai_pkl !== '') ? upd.nilai_pkl : '-';
                                }
                                row.querySelectorAll('button[data-pkl]').forEach(button => {
                                    try {
                                        const prev = JSON.parse(button.getAttribute('data-pkl') || '{}');
                                        prev.nilai_pkl = upd.nilai_pkl;
                                        prev.nilai_capaian = upd.nilai_capaian;
                                        button.setAttribute('data-pkl', JSON.stringify(prev));
                                    } catch (err) {}
                                });
                            }
                            const inst = bootstrap.Modal.getInstance(nilaiCapaianModalEl);
                            if (inst) inst.hide();
                        }
                    })
                    .catch(() => alert('Terjadi kesalahan saat menyimpan nilai capaian.'))
                    .finally(() => {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-save me-1"></i>Simpan Nilai Capaian';
                    });
            });
        }

        // Form Submit Edit PKL
        const formEditPkl = document.getElementById('formEditPkl');
        if (formEditPkl) {
            formEditPkl.addEventListener('submit', function(e) {
                e.preventDefault();
                const submitButton = this.querySelector('button[type="submit"]');
                submitButton.disabled = true;
                submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';

                const formData = new FormData(this);
                const id_pkl = formData.get('id_pkl');
                const mulaiFormatted = formatTanggalUntukServer(formData.get('mulai'));
                const akhirFormatted = formatTanggalUntukServer(formData.get('akhir'));

                if (!mulaiFormatted || !akhirFormatted) {
                    alert('Format tanggal tidak valid. Gunakan format DD:MM:YYYY.');
                    submitButton.disabled = false;
                    submitButton.innerHTML = 'Simpan Perubahan';
                    return;
                }

                formData.set('mulai', mulaiFormatted);
                formData.set('akhir', akhirFormatted);

                fetch('ajax_update_bimbingan_pkl.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    alert(data.message);
                    if (data.status === 'success' && data.updated_data) {
                        const row = Array.from(document.querySelectorAll('button[data-pkl]')).find(button => {
                            try {
                                return String(JSON.parse(button.getAttribute('data-pkl')).id_pkl) === String(id_pkl);
                            } catch (error) {
                                return false;
                            }
                        })?.closest('tr');
                        if (row) {
                            const pklData = data.updated_data;
                            const companyCell = row.querySelector('.pkl-company');
                            if (companyCell) {
                                const pembimbing = pklData.pembimbing_industri || pklData.pembimbing_industri_perusahaan || '';
                                companyCell.innerHTML = `
                                    <strong>${escapeHtml(pklData.nama_perusahaan || '-')}</strong>
                                    ${pklData.alamat ? `<div class="small text-muted">${escapeHtml(pklData.alamat).replace(/\n/g, '<br>')}</div>` : ''}
                                    ${pembimbing ? `<div class="small mt-1"><i class="fas fa-user-tie me-1 text-muted"></i>${escapeHtml(pembimbing)}</div>` : ''}
                                `;
                            }
                            const dateCell = row.querySelector('.pkl-date');
                            if (dateCell) {
                                dateCell.innerHTML = `${formatTanggalJS(pklData.mulai)}<br><small class="text-muted">s.d. ${formatTanggalJS(pklData.akhir)}</small>`;
                            }
                            const scoreCell = row.querySelector('.pkl-score');
                            if (scoreCell) {
                                scoreCell.textContent = pklData.nilai_pkl !== null && pklData.nilai_pkl !== '' ? pklData.nilai_pkl : '-';
                            }
                            row.querySelectorAll('button[data-pkl]').forEach(button => {
                                let merged = pklData;
                                try {
                                    const prev = JSON.parse(button.getAttribute('data-pkl') || '{}');
                                    merged = Object.assign({}, prev, pklData);
                                } catch (e) {}
                                button.setAttribute('data-pkl', JSON.stringify(merged));
                            });
                        }
                        const modalInstance = bootstrap.Modal.getInstance(editPklModal);
                        if (modalInstance) modalInstance.hide();
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Terjadi kesalahan saat menyimpan data.');
                })
                .finally(() => {
                    submitButton.disabled = false;
                    submitButton.innerHTML = '<i class="fas fa-save me-1"></i>Simpan Perubahan';
                });
            });
        }
    });

    function filterLaporanPkl() {
        const q = (document.getElementById('cariLaporanPkl')?.value || '').trim().toLowerCase();
        const st = (document.getElementById('filterStatusLaporanPkl')?.value || '').trim().toLowerCase();
        const tbl = document.getElementById('tabelLaporanPkl');
        const mobileWrap = document.getElementById('laporanMobileCards');
        const emptyEl = document.getElementById('laporanFilterKosong');
        if (!tbl && !mobileWrap) return;

        const allRows = tbl ? Array.from(tbl.querySelectorAll('tbody tr.row-laporan-item')) : [];
        const allCards = mobileWrap ? Array.from(mobileWrap.querySelectorAll('.card-laporan-item')) : [];
        const totalSource = Math.max(allRows.length, allCards.length);

        let visible = 0;
        for (let i = 0; i < totalSource; i++) {
            const tr = allRows[i];
            const card = allCards[i];
            const src = tr || card;
            const txt = (tr ? tr.textContent : '') + ' ' + (card ? card.textContent : '');
            const matchText = !q || txt.toLowerCase().includes(q);
            const matchStatus = !st || (src.getAttribute('data-status') || '').toLowerCase() === st;
            const show = matchText && matchStatus;
            if (tr) tr.classList.toggle('d-none', !show);
            if (card) card.classList.toggle('d-none', !show);
            if (show) visible++;
        }
        if (emptyEl) emptyEl.classList.toggle('d-none', visible > 0);
        if (tbl) tbl.classList.toggle('d-none', visible === 0);
        if (mobileWrap) mobileWrap.classList.toggle('d-none', visible === 0);
    }

    function cekPlagiarismeLaporan(idLaporan, namaSiswa, judulLaporan) {
        const modalEl = document.getElementById('plagiarismeModal');
        const bodyEl = document.getElementById('plagiarismeModalBody');
        const subEl = document.getElementById('plagiarismeModalSub');
        if (!modalEl || !bodyEl) return;

        if (subEl) subEl.textContent = (namaSiswa || '-') + ' — ' + (judulLaporan || '');
        bodyEl.innerHTML = `
            <div class="text-center py-5 text-muted">
                <div class="spinner-border text-warning mb-3" role="status"></div>
                <div class="fw-semibold text-dark">Menganalisis kemiripan teks laporan...</div>
                <div class="small mt-1">Membandingkan frasa (5-kata) terhadap seluruh laporan PKL siswa lain di server E-Poin.</div>
            </div>
        `;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();

        fetch('ajax_monitoring_pkl.php?action=cek_plagiarisme&id_laporan=' + encodeURIComponent(idLaporan))
            .then(r => r.json())
            .then(res => {
                if (!res || res.status === 'error') {
                    bodyEl.innerHTML = `<div class="alert alert-danger mb-0"><i class="fas fa-exclamation-circle me-2"></i>${escapeHtml((res && res.message) || 'Gagal melakukan pengecekan plagiarisme.')}</div>`;
                    return;
                }
                if (res.status === 'unreadable') {
                    bodyEl.innerHTML = `
                        <div class="alert alert-warning mb-0">
                            <div class="fw-bold mb-1"><i class="fas fa-file-circle-exclamation me-1"></i>Teks Tidak Dapat Diekstrak</div>
                            <div class="small">${escapeHtml(res.message || '')}</div>
                        </div>
                    `;
                    return;
                }

                const score = Number(res.overall_score || 0);
                const exactScore = Number(res.exact_score !== undefined ? res.exact_score : score);
                const mlCosineScore = Number(res.ml_cosine_score || 0);
                const kat = res.kategori || { label: 'Aman', level: 'success' };
                const t = res.target || {};
                const matches = Array.isArray(res.matches) ? res.matches : [];
                const overallPassages = Array.isArray(res.overall_passages) ? res.overall_passages : [];
                const compared = Number(res.compared_count || 0);
                const tpl = res.template_check || { has_template: false };
                const meth = res.methodology || {};

                // Perbarui badge skor di baris tabel & card mobile secara langsung
                const pCls = score > 35
                    ? 'bg-danger-subtle text-danger border-danger-subtle'
                    : (score > 15 ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle' : 'bg-success-subtle text-success border-success-subtle');
                const badgeHtml = `<span class="badge border rounded-pill ${pCls}" style="font-size:0.7rem;" title="Skor kemiripan antar laporan PKL"><i class="fas fa-fingerprint me-1"></i>Kemiripan: ${score.toFixed(1)}%</span>`;
                ['plagBadgeWrap_' + idLaporan, 'plagBadgeWrapMobile_' + idLaporan].forEach(wid => {
                    const wrap = document.getElementById(wid);
                    if (wrap) wrap.innerHTML = badgeHtml;
                });

                // Panel Detail Frasa Identik (dibuka saat kartu Tingkat Kemiripan Total diklik)
                let detailFrasaHtml = '';
                if (overallPassages.length > 0) {
                    const itemsHtml = overallPassages.map((op, i) => {
                        const srcBadges = (Array.isArray(op.sources) && op.sources.length)
                            ? op.sources.map(sn => `<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill" style="font-size:0.72rem;"><i class="fas fa-user me-1"></i>${escapeHtml(sn)}</span>`).join(' ')
                            : '';
                        return `
                            <div class="p-2 px-3 rounded-3 border bg-white">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                                    <span class="small fw-bold text-danger">Frasa #${i + 1} (mulai kata ke-${op.start_word}, ${op.word_count} kata sama)</span>
                                    <div class="d-flex flex-wrap gap-1">${srcBadges}</div>
                                </div>
                                <div class="small text-dark" style="background:#fef2f2; border-left:3px solid #ef4444; padding:6px 10px; border-radius:6px;">
                                    “${escapeHtml(op.text)}”
                                </div>
                            </div>
                        `;
                    }).join('');
                    detailFrasaHtml = `
                        <div id="plagDetailFrasaBox" class="d-none border border-danger-subtle rounded-3 p-3 mb-3" style="background:#fff7f7;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="fw-bold text-danger">
                                    <i class="fas fa-highlighter me-1"></i>Detail Bagian / Frasa yang Sama Persis (${overallPassages.length} potongan)
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-0" onclick="toggleDetailPlagiarisme()">Tutup</button>
                            </div>
                            <div class="d-flex flex-column gap-2" style="max-height:280px; overflow-y:auto;">
                                ${itemsHtml}
                            </div>
                        </div>
                    `;
                }

                // Panel Kesesuaian Format Template Sekolah
                let tplHtml = '';
                if (tpl.has_template) {
                    const compPct = Number(tpl.compliance_pct || 0);
                    const compLvl = compPct >= 85 ? 'success' : (compPct >= 60 ? 'warning' : 'danger');
                    const compLbl = compPct >= 85 ? 'Format Sesuai Template' : (compPct >= 60 ? 'Sebagian Sesuai' : 'Belum Sesuai Template');
                    const secBadges = Array.isArray(tpl.sections) ? tpl.sections.map(sec => {
                        const cls = sec.found
                            ? 'bg-success-subtle text-success border-success-subtle'
                            : 'bg-danger-subtle text-danger border-danger-subtle';
                        const ico = sec.found ? 'fa-check' : 'fa-times';
                        return `<span class="badge border rounded-pill ${cls}" style="font-size:0.74rem;"><i class="fas ${ico} me-1"></i>${escapeHtml(sec.name)}</span>`;
                    }).join(' ') : '';
                    const wlNote = Number(tpl.whitelisted_phrases || 0) > 0
                        ? `<div class="small text-muted mt-2"><i class="fas fa-shield-alt text-success me-1"></i><strong>${Number(tpl.whitelisted_phrases).toLocaleString('id-ID')} frasa</strong> bawaan template sekolah otomatis dikecualikan agar tidak menaikkan skor plagiarisme.</div>`
                        : '';
                    tplHtml = `
                        <div class="border rounded-3 p-3 mb-3 bg-light bg-opacity-50">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div>
                                    <div class="fw-bold text-dark"><i class="fas fa-file-contract text-primary me-1"></i>Kesesuaian Format Template Sekolah</div>
                                    <div class="small text-muted">${escapeHtml(tpl.nama_template || 'Template Resmi')} (${tpl.found_count || 0} / ${tpl.total_sections || 0} bagian wajib ditemukan)</div>
                                </div>
                                <span class="badge bg-${compLvl} rounded-pill px-3 py-2">${compPct.toFixed(1)}% — ${compLbl}</span>
                            </div>
                            <div class="progress rounded-pill mb-2" style="height:7px;">
                                <div class="progress-bar bg-${compLvl}" style="width:${Math.min(100, compPct)}%"></div>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mt-2">${secBadges}</div>
                            ${wlNote}
                        </div>
                    `;
                } else {
                    tplHtml = `
                        <div class="alert alert-light border small text-muted mb-3 py-2">
                            <i class="fas fa-info-circle me-1"></i>Template Laporan PKL resmi sekolah belum diunggah oleh Hubin (menu <em>Hubin &rarr; Template Laporan PKL</em>).
                        </div>
                    `;
                }

                let matchesHtml = '';
                if (compared === 0) {
                    matchesHtml = `<div class="alert alert-info small mb-0"><i class="fas fa-info-circle me-1"></i>Belum ada laporan PKL dari siswa lain yang dapat dijadikan pembanding di database.</div>`;
                } else if (matches.length === 0) {
                    matchesHtml = `<div class="alert alert-success small mb-0"><i class="fas fa-check-circle me-1"></i>Tidak ditemukan kemiripan signifikan (&ge;1%) terhadap ${compared} laporan PKL siswa lain.</div>`;
                } else {
                    matchesHtml = `<div class="d-flex flex-column gap-2">`;
                    matches.forEach((m, mIdx) => {
                        const mSim = Number(m.similarity || 0);
                        const mExact = Number(m.exact_similarity !== undefined ? m.exact_similarity : mSim);
                        const mCos = Number(m.ml_cosine || 0);
                        const barCls = mSim > 35 ? 'bg-danger' : (mSim > 15 ? 'bg-warning' : 'bg-info');
                        const topTermsHtml = (Array.isArray(m.top_terms) && m.top_terms.length)
                            ? `<div class="mt-1 small text-muted"><i class="fas fa-brain text-primary me-1"></i>Kata kunci ML identik: ${m.top_terms.map(t => `<span class="badge bg-primary-subtle text-primary rounded-pill me-1" style="font-size:0.68rem;">${escapeHtml(t)}</span>`).join('')}</div>`
                            : '';
                        const passList = (Array.isArray(m.passages) && m.passages.length)
                            ? m.passages
                            : (Array.isArray(m.samples) ? m.samples.map(s => ({ text: s, word_count: 5, start_word: '-' })) : []);
                        const detId = 'plagMatchDet_' + mIdx;
                        const openDocBtn = m.file_path
                            ? `<a href="../${escapeHtml(String(m.file_path).replace(/^\/+/, ''))}" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-2 py-0" style="font-size:0.74rem;"><i class="fas fa-external-link-alt me-1"></i>Buka Dokumen</a>`
                            : '';
                        const passHtml = passList.length
                            ? `
                                <div class="mt-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 py-0" style="font-size:0.75rem;" onclick="toggleMatchPassages('${detId}', this)">
                                        <i class="fas fa-chevron-down me-1"></i>Lihat Detail Frasa Mirip (${passList.length})
                                    </button>
                                    ${openDocBtn}
                                </div>
                                <div id="${detId}" class="d-none mt-2 pt-2 border-top small">
                                    <div class="d-flex flex-column gap-1" style="max-height:220px; overflow-y:auto;">
                                        ${passList.map((p, pi) => `
                                            <div style="background:#fef2f2; border-left:3px solid #ef4444; padding:5px 9px; border-radius:5px;">
                                                <span class="fw-bold text-danger me-1">#${pi + 1}</span>
                                                <span class="text-dark">“${escapeHtml(p.text)}”</span>
                                                ${p.word_count ? `<span class="text-muted ms-1">(${p.word_count} kata)</span>` : ''}
                                            </div>
                                        `).join('')}
                                    </div>
                                </div>
                            `
                            : (openDocBtn ? `<div class="mt-2 text-end">${openDocBtn}</div>` : '');
                        matchesHtml += `
                            <div class="border rounded-3 p-3 bg-light bg-opacity-50">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                    <div>
                                        <div class="fw-bold text-dark">${escapeHtml(m.nama_siswa)} <span class="badge bg-light text-dark border ms-1">${escapeHtml(m.nama_kelas)}</span></div>
                                        <div class="small text-muted">${escapeHtml(m.judul_laporan)} &bull; ${escapeHtml(m.nama_perusahaan)}</div>
                                        ${topTermsHtml}
                                    </div>
                                    <div class="text-end">
                                        <span class="badge ${barCls} rounded-pill px-3">${mSim.toFixed(1)}% hybrid</span>
                                        <div class="small text-muted mt-1" style="font-size:0.72rem;">Exact: <strong>${mExact.toFixed(1)}%</strong> &bull; ML Cosine: <strong>${mCos.toFixed(1)}%</strong></div>
                                    </div>
                                </div>
                                <div class="progress rounded-pill mt-2" style="height:6px;">
                                    <div class="progress-bar ${barCls}" style="width:${Math.min(100, mSim)}%"></div>
                                </div>
                                ${passHtml}
                            </div>
                        `;
                    });
                    matchesHtml += `</div>`;
                }

                const clickableCardAttrs = overallPassages.length > 0
                    ? `role="button" onclick="toggleDetailPlagiarisme()" style="cursor:pointer; transition:transform .15s;" title="Klik untuk melihat detail frasa yang mirip"`
                    : '';
                const clickableCue = overallPassages.length > 0
                    ? `<div class="small mt-2 fw-semibold text-${kat.level}"><i class="fas fa-hand-pointer me-1"></i>Klik untuk lihat detail ${overallPassages.length} frasa mirip</div>`
                    : '';

                bodyEl.innerHTML = `
                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <div class="p-3 rounded-3 border bg-${kat.level}-subtle border-${kat.level}-subtle text-center h-100 d-flex flex-column justify-content-center" ${clickableCardAttrs}>
                                <div class="small text-uppercase fw-semibold text-muted">Tingkat Kemiripan Total (Hybrid ML)</div>
                                <div class="display-5 fw-bold text-${kat.level} my-1">${score.toFixed(1)}%</div>
                                <div><span class="badge bg-${kat.level} rounded-pill px-3">${escapeHtml(kat.label)}</span></div>
                                <div class="d-flex justify-content-center flex-wrap gap-1 mt-2" style="font-size:0.72rem;">
                                    <span class="badge bg-white text-dark border rounded-pill">Exact Copy: ${exactScore.toFixed(1)}%</span>
                                    <span class="badge bg-white text-primary border border-primary-subtle rounded-pill"><i class="fas fa-brain me-1"></i>ML Parafrase: ${mlCosineScore.toFixed(1)}%</span>
                                </div>
                                ${clickableCue}
                            </div>
                        </div>
                        <div class="col-md-7">
                            <div class="p-3 rounded-3 border bg-light h-100 small">
                                <div class="fw-bold text-dark mb-2"><i class="fas fa-file-lines me-1 text-primary"></i>Ringkasan Dokumen</div>
                                <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted">Format File</span><strong>${escapeHtml(t.file_ext || '-')}</strong></div>
                                <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted">Total Kata Terbaca</span><strong>${Number(t.word_count || 0).toLocaleString('id-ID')} kata</strong></div>
                                <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted">Frasa Unik Dianalisis</span><strong>${Number(t.total_phrases || 0).toLocaleString('id-ID')} frasa (5-kata)</strong></div>
                                <div class="d-flex justify-content-between pt-1"><span class="text-muted">Pembanding (Laporan Siswa Lain)</span><strong>${compared} laporan</strong></div>
                            </div>
                        </div>
                    </div>
                    ${detailFrasaHtml}
                    ${tplHtml}
                    <h6 class="fw-bold text-dark mb-2"><i class="fas fa-copy me-1 text-warning"></i>Daftar Kemiripan dengan Laporan Siswa Lain</h6>
                    ${matchesHtml}
                    <div class="border rounded-3 p-3 mt-3 bg-light small">
                        <div class="fw-bold text-dark mb-2">
                            <i class="fas fa-microchip text-primary me-1"></i>Metode &amp; Sistem yang Digunakan
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <div class="text-muted" style="font-size:0.74rem;">Sistem</div>
                                <div class="fw-semibold text-dark">${escapeHtml(meth.sistem || 'Mesin Cek Plagiarisme Internal E-Poin (Server-Side PHP, Offline/Lokal)')}</div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted" style="font-size:0.74rem;">Algoritma Pembandingan</div>
                                <div class="fw-semibold text-dark">${escapeHtml(meth.algoritma || 'Hybrid: N-Gram Shingling (5 Kata) + Machine Learning TF-IDF & Cosine Similarity')}</div>
                                <div class="text-muted mt-1" style="font-size:0.73rem; line-height:1.45;">
                                    <strong>N-Gram Shingling (5 Kata)</strong> mendeteksi salinan kata per kata secara persis; <strong>ML TF-IDF &amp; Cosine Similarity</strong> mengubah dokumen menjadi vektor bobot kata penting (tanpa <em>stopwords</em>) untuk mendeteksi <strong>parafrase</strong> walau urutan kalimat diacak atau sebagian kata diubah.
                                    <div class="mt-1 pt-1 border-top" style="font-size:0.71rem;">
                                        <strong>Sejarah &amp; Pencetus:</strong> <em>N-Gram</em> berakar dari <strong>Claude E. Shannon (1948)</strong>, <em>Shingling &amp; Containment</em> oleh <strong>Andrei Z. Broder (1997)</strong> (DEC/AltaVista), sedangkan pembobotan <em>IDF</em> &amp; <em>Vector Space Model (TF-IDF + Cosine Similarity)</em> dicetuskan oleh <strong>Karen Spärck Jones (1972)</strong> dan <strong>Gerard Salton (1975)</strong> di Cornell University (sistem SMART).
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted" style="font-size:0.74rem;">Ekstraktor Teks Dokumen</div>
                                <div class="fw-semibold text-dark">${escapeHtml(meth.ekstraktor || (t.file_ext || '-'))}</div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted" style="font-size:0.74rem;">Basis Pembanding</div>
                                <div class="fw-semibold text-dark">${escapeHtml(meth.basis_pembanding || 'Seluruh laporan PKL siswa lain di database E-Poin')}</div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted" style="font-size:0.74rem;">Normalisasi &amp; Whitelist</div>
                                <div class="text-dark">${escapeHtml(meth.filter_whitelist || 'Normalisasi teks + pengecualian frasa sampul umum & Template Resmi Sekolah')}</div>
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted" style="font-size:0.74rem;">Ambang Batas Kategori</div>
                                <div class="text-dark">${escapeHtml(meth.ambang_batas || '≤15% Aman/Orisinal | 15,1%–35% Waspada | >35% Indikasi Plagiarisme Tinggi')}</div>
                            </div>
                        </div>
                    </div>
                `;
            })
            .catch(() => {
                bodyEl.innerHTML = `<div class="alert alert-danger mb-0">Terjadi kesalahan jaringan saat memeriksa plagiarisme.</div>`;
            });
    }

    function toggleDetailPlagiarisme() {
        const box = document.getElementById('plagDetailFrasaBox');
        if (!box) return;
        const willShow = box.classList.contains('d-none');
        box.classList.toggle('d-none');
        if (willShow) {
            box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function toggleMatchPassages(detId, btn) {
        const el = document.getElementById(detId);
        if (!el) return;
        const willShow = el.classList.contains('d-none');
        el.classList.toggle('d-none');
        if (btn) {
            const ico = btn.querySelector('i');
            if (ico) {
                ico.classList.toggle('fa-chevron-down', !willShow);
                ico.classList.toggle('fa-chevron-up', willShow);
            }
        }
    }

    // ===== SPA LAZY-LOAD TABS (Kehadiran, Jurnal, Laporan) =====
    const pklTabLoaded = { kehadiran: false, jurnal: false, laporan: false };

    function fmtTglIdShort(ymd) {
        if (!ymd) return '-';
        const d = new Date(ymd.length === 10 ? ymd + 'T00:00:00' : ymd);
        if (isNaN(d.getTime())) return ymd;
        const bln = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
        return String(d.getDate()).padStart(2, '0') + ' ' + bln[d.getMonth()] + ' ' + d.getFullYear();
    }

    function fmtJamWib(dt) {
        if (!dt) return '-';
        const m = String(dt).match(/(\d{2}:\d{2})/);
        return m ? (m[1] + ' WIB') : '-';
    }

    function fmtBytesPkl(bytes) {
        const b = Number(bytes || 0);
        if (b >= 1048576) return (b / 1048576).toFixed(2) + ' MB';
        if (b >= 1024) return (b / 1024).toFixed(1) + ' KB';
        return b + ' B';
    }

    function badgeAbsenMeta(st) {
        const s = String(st || '').toLowerCase();
        if (s === 'hadir') return ['Hadir', 'success'];
        if (s === 'izin') return ['Izin', 'warning'];
        if (s === 'sakit') return ['Sakit', 'info'];
        return [st || '-', 'secondary'];
    }

    function badgeValMeta(st) {
        const s = String(st || '').toLowerCase();
        if (s === 'disetujui') return ['Disetujui', 'success'];
        if (s === 'ditolak') return ['Ditolak', 'danger'];
        if (s === 'revisi') return ['Perlu Revisi', 'warning'];
        return ['Menunggu', 'secondary'];
    }

    function jsAttrEsc(v) {
        return escapeHtml(String(v == null ? '' : v)).replace(/\r?\n/g, ' ');
    }

    async function loadTabKehadiran(force = false) {
        if (pklTabLoaded.kehadiran && !force) return;
        const wrap = document.getElementById('kehadiranContentWrap');
        if (!wrap) return;
        wrap.innerHTML = '<div class="p-5 text-center text-muted"><div class="spinner-border text-success mb-2" role="status"></div><div class="small">Memuat data kehadiran selfie PKL...</div></div>';
        try {
            const resp = await fetch('ajax_monitoring_pkl.php?action=list_kehadiran&_=' + Date.now(), { credentials: 'same-origin' });
            const res = await resp.json();
            if (!res || res.status !== 'success') throw new Error((res && res.message) || 'Gagal memuat');
            pklTabLoaded.kehadiran = true;

            const rows = Array.isArray(res.rows) ? res.rows : [];
            const belum = Array.isArray(res.belum_absen_hari_ini) ? res.belum_absen_hari_ini : [];
            const badgeEl = document.getElementById('badgeTabKehadiran');
            if (badgeEl) badgeEl.textContent = String(rows.length);

            const missingHtml = belum.length > 0
                ? `<div class="pkl-missing-strip"><i class="fas fa-exclamation-triangle me-1"></i><strong>Belum kirim absen hari ini (${belum.length} siswa):</strong> ${belum.map(n => escapeHtml(n)).join(', ')}</div>`
                : '';

            if (!rows.length) {
                wrap.innerHTML = missingHtml + '<div class="p-5 text-center text-muted"><i class="fas fa-camera fa-2x mb-2 d-block opacity-50"></i>Belum ada data absensi selfie yang dikirim siswa bimbingan PKL.</div>';
                return;
            }

            const trs = rows.map(ab => {
                const bs = badgeAbsenMeta(ab.status);
                const bv = badgeValMeta(ab.status_validasi);
                const fotoHtml = ab.foto_selfie
                    ? `<img src="../${escapeHtml(ab.foto_selfie)}" alt="Selfie" class="pkl-thumb" loading="lazy" onclick="previewFotoPkl('../${jsAttrEsc(ab.foto_selfie)}', '${jsAttrEsc((ab.nama_siswa || '') + ' — Absen ' + fmtTglIdShort(ab.tanggal) + ' ' + fmtJamWib(ab.waktu_absen))}')">`
                    : '<span class="badge text-bg-light text-muted">Tanpa foto</span>';
                return `
                    <tr data-tgl="${escapeHtml(ab.tanggal)}" data-siswa="${Number(ab.id_siswa)}" data-status="${escapeHtml(ab.status)}">
                        <td class="pkl-date"><strong>${fmtTglIdShort(ab.tanggal)}</strong><br><small class="text-muted"><i class="far fa-clock me-1"></i>${fmtJamWib(ab.waktu_absen)}</small></td>
                        <td><strong>${escapeHtml(ab.nama_siswa || '-')}</strong><br><small class="text-muted">${escapeHtml(ab.nama_kelas || '-')} · ${escapeHtml(ab.nama_perusahaan || '-')}</small></td>
                        <td>${fotoHtml}</td>
                        <td><span class="badge text-bg-${bs[1]}">${bs[0]}</span></td>
                        <td class="pkl-note">
                            ${ab.lokasi ? `<div class="small text-dark"><i class="fas fa-map-marker-alt text-danger me-1"></i>${escapeHtml(ab.lokasi)}</div>` : ''}
                            ${ab.keterangan ? `<div class="small">${escapeHtml(ab.keterangan)}</div>` : ''}
                            ${ab.catatan_pembimbing ? `<div class="small text-primary mt-1"><strong>Catatan Anda:</strong> ${escapeHtml(ab.catatan_pembimbing)}</div>` : ''}
                        </td>
                        <td><span class="badge text-bg-${bv[1]}" id="badge-absen-${Number(ab.id_absen)}">${bv[0]}</span></td>
                        <td class="text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-success"
                                onclick="openValidasiModal('absen', ${Number(ab.id_absen)}, '${jsAttrEsc(ab.status_validasi)}', '${jsAttrEsc(ab.catatan_pembimbing || '')}', '${jsAttrEsc(ab.nama_siswa || '')}')">
                                <i class="fas fa-check-double"></i> Validasi
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');

            const cardsHtml = rows.map(ab => {
                const bs = badgeAbsenMeta(ab.status);
                const bv = badgeValMeta(ab.status_validasi);
                const fotoEl = ab.foto_selfie
                    ? `<img src="../${escapeHtml(ab.foto_selfie)}" alt="Selfie" class="pkl-thumb flex-shrink-0" style="width:62px;height:62px;" loading="lazy" onclick="previewFotoPkl('../${jsAttrEsc(ab.foto_selfie)}', '${jsAttrEsc((ab.nama_siswa || '') + ' — Absen ' + fmtTglIdShort(ab.tanggal) + ' ' + fmtJamWib(ab.waktu_absen))}')">`
                    : `<div class="pkl-mc-avatar flex-shrink-0" style="width:62px;height:62px;background:#e2e8f0;color:#64748b;"><i class="fas fa-camera"></i></div>`;
                return `
                    <div class="pkl-mobile-card" data-tgl="${escapeHtml(ab.tanggal)}" data-siswa="${Number(ab.id_siswa)}" data-status="${escapeHtml(ab.status)}">
                        <div class="pkl-mc-header">
                            ${fotoEl}
                            <div class="flex-grow-1 min-w-0">
                                <div class="pkl-mc-name">${escapeHtml(ab.nama_siswa || '-')}</div>
                                <div class="pkl-mc-sub">${escapeHtml(ab.nama_kelas || '-')} &bull; ${escapeHtml(ab.nama_perusahaan || '-')}</div>
                                <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                    <span class="badge text-bg-${bs[1]}">${bs[0]}</span>
                                    <span class="badge text-bg-${bv[1]}">${bv[0]}</span>
                                    <span class="small text-muted ms-1"><i class="far fa-clock me-1"></i>${fmtTglIdShort(ab.tanggal)}, ${fmtJamWib(ab.waktu_absen)}</span>
                                </div>
                            </div>
                        </div>
                        ${(ab.lokasi || ab.keterangan || ab.catatan_pembimbing) ? `
                        <div class="pkl-mc-info">
                            ${ab.lokasi ? `<div class="pkl-mc-info-row"><i class="fas fa-map-marker-alt text-danger"></i><span>${escapeHtml(ab.lokasi)}</span></div>` : ''}
                            ${ab.keterangan ? `<div class="pkl-mc-info-row"><i class="fas fa-comment text-muted"></i><span>${escapeHtml(ab.keterangan)}</span></div>` : ''}
                            ${ab.catatan_pembimbing ? `<div class="pkl-mc-info-row"><i class="fas fa-sticky-note text-primary"></i><span class="text-primary"><strong>Catatan Anda:</strong> ${escapeHtml(ab.catatan_pembimbing)}</span></div>` : ''}
                        </div>` : '<div class="py-1"></div>'}
                        <button type="button" class="btn btn-sm btn-outline-success w-100 rounded-pill fw-semibold"
                            onclick="openValidasiModal('absen', ${Number(ab.id_absen)}, '${jsAttrEsc(ab.status_validasi)}', '${jsAttrEsc(ab.catatan_pembimbing || '')}', '${jsAttrEsc(ab.nama_siswa || '')}')">
                            <i class="fas fa-check-double me-1"></i>Validasi Kehadiran
                        </button>
                    </div>
                `;
            }).join('');

            wrap.innerHTML = missingHtml + `
                <div class="table-responsive d-none d-md-block">
                    <table class="table pkl-table" id="tabelMonitoringAbsen">
                        <thead><tr><th>Tanggal &amp; Jam</th><th>Siswa</th><th>Foto Selfie</th><th>Status</th><th>Lokasi &amp; Keterangan</th><th>Validasi</th><th>Aksi</th></tr></thead>
                        <tbody>${trs}</tbody>
                    </table>
                </div>
                <div class="d-md-none p-3" id="absenMobileCards">
                    <div class="d-flex flex-column gap-3">${cardsHtml}</div>
                </div>
                <div id="absenFilterKosong" class="d-none p-4 text-center text-muted">Tidak ada data kehadiran yang sesuai filter.</div>
                <div id="absenPaginationBar" class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-3 border-top bg-light">
                    <div class="d-flex align-items-center gap-2 small text-muted">
                        <span id="absenPageInfo">Menampilkan 0 data</span>
                        <select id="absenPerPage" class="form-select form-select-sm" style="width:auto;" onchange="changeAbsenPerPage(this.value)">
                            <option value="all">Semua</option><option value="5">5 / hal</option><option value="10" selected>10 / hal</option><option value="20">20 / hal</option><option value="50">50 / hal</option>
                        </select>
                    </div>
                    <nav aria-label="Pagination Kehadiran PKL"><ul class="pagination pagination-sm mb-0" id="absenPaginationList"></ul></nav>
                </div>
            `;
            pklPagingState.absen.perPage = 10;
            applyFilterAbsen(true);
        } catch (err) {
            wrap.innerHTML = `<div class="p-4 text-center"><div class="alert alert-warning d-inline-block mb-0">Gagal memuat data kehadiran. <button type="button" class="btn btn-sm btn-warning ms-2" onclick="loadTabKehadiran(true)">Coba Lagi</button></div></div>`;
        }
    }

    async function loadTabJurnal(force = false) {
        if (pklTabLoaded.jurnal && !force) return;
        const wrap = document.getElementById('jurnalContentWrap');
        if (!wrap) return;
        wrap.innerHTML = '<div class="p-5 text-center text-muted"><div class="spinner-border text-primary mb-2" role="status"></div><div class="small">Memuat jurnal harian siswa PKL...</div></div>';
        try {
            const resp = await fetch('ajax_monitoring_pkl.php?action=list_jurnal&_=' + Date.now(), { credentials: 'same-origin' });
            const res = await resp.json();
            if (!res || res.status !== 'success') throw new Error((res && res.message) || 'Gagal memuat');
            pklTabLoaded.jurnal = true;

            const rows = Array.isArray(res.rows) ? res.rows : [];
            const badgeEl = document.getElementById('badgeTabJurnal');
            if (badgeEl) badgeEl.textContent = String(rows.length);

            if (!rows.length) {
                wrap.innerHTML = '<div class="p-5 text-center text-muted"><i class="fas fa-book-open fa-2x mb-2 d-block opacity-50"></i>Belum ada jurnal harian yang dikirim siswa bimbingan PKL.</div>';
                return;
            }

            const trs = rows.map(jn => {
                const bv = badgeValMeta(jn.status_validasi);
                const fotoHtml = jn.foto_kegiatan
                    ? `<img src="../${escapeHtml(jn.foto_kegiatan)}" alt="Foto Kegiatan" class="pkl-thumb" loading="lazy" onclick="previewFotoPkl('../${jsAttrEsc(jn.foto_kegiatan)}', '${jsAttrEsc((jn.nama_siswa || '') + ' — Jurnal ' + fmtTglIdShort(jn.tanggal))}')">`
                    : '<span class="badge text-bg-light text-muted">Tanpa foto</span>';
                return `
                    <tr data-tgl="${escapeHtml(jn.tanggal)}" data-siswa="${Number(jn.id_siswa)}" data-validasi="${escapeHtml(jn.status_validasi)}">
                        <td class="pkl-date"><strong>${fmtTglIdShort(jn.tanggal)}</strong><br><small class="text-muted">${fmtJamWib(jn.created_at)}</small></td>
                        <td><strong>${escapeHtml(jn.nama_siswa || '-')}</strong><br><small class="text-muted">${escapeHtml(jn.nama_kelas || '-')} · ${escapeHtml(jn.nama_perusahaan || '-')}</small></td>
                        <td>
                            ${jn.judul_kegiatan ? `<div class="fw-bold text-dark mb-1">${escapeHtml(jn.judul_kegiatan)}</div>` : ''}
                            <div class="pkl-jurnal-text">${escapeHtml(jn.kegiatan_harian || '')}</div>
                            ${jn.catatan_pembimbing ? `<div class="small text-primary mt-1"><strong>Catatan Anda:</strong> ${escapeHtml(jn.catatan_pembimbing)}</div>` : ''}
                        </td>
                        <td>${fotoHtml}</td>
                        <td><span class="badge text-bg-${bv[1]}" id="badge-jurnal-${Number(jn.id_jurnal)}">${bv[0]}</span></td>
                        <td class="text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary"
                                onclick="openValidasiModal('jurnal', ${Number(jn.id_jurnal)}, '${jsAttrEsc(jn.status_validasi)}', '${jsAttrEsc(jn.catatan_pembimbing || '')}', '${jsAttrEsc(jn.nama_siswa || '')}')">
                                <i class="fas fa-check-double"></i> Review
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');

            const cardsHtml = rows.map(jn => {
                const bv = badgeValMeta(jn.status_validasi);
                const fotoEl = jn.foto_kegiatan
                    ? `<img src="../${escapeHtml(jn.foto_kegiatan)}" alt="Foto Kegiatan" class="pkl-thumb flex-shrink-0" style="width:64px;height:64px;" loading="lazy" onclick="previewFotoPkl('../${jsAttrEsc(jn.foto_kegiatan)}', '${jsAttrEsc((jn.nama_siswa || '') + ' — Jurnal ' + fmtTglIdShort(jn.tanggal))}')">`
                    : '';
                return `
                    <div class="pkl-mobile-card" data-tgl="${escapeHtml(jn.tanggal)}" data-siswa="${Number(jn.id_siswa)}" data-validasi="${escapeHtml(jn.status_validasi)}">
                        <div class="pkl-mc-header">
                            <div class="flex-grow-1 min-w-0">
                                <div class="pkl-mc-name">${escapeHtml(jn.nama_siswa || '-')}</div>
                                <div class="pkl-mc-sub">${escapeHtml(jn.nama_kelas || '-')} &bull; ${escapeHtml(jn.nama_perusahaan || '-')}</div>
                                <div class="small text-muted mt-1"><i class="far fa-calendar-alt me-1 text-primary"></i>${fmtTglIdShort(jn.tanggal)} &bull; ${fmtJamWib(jn.created_at)}</div>
                            </div>
                            <span class="badge rounded-pill text-bg-${bv[1]} flex-shrink-0">${bv[0]}</span>
                        </div>
                        <div class="pkl-mc-monitor mt-2 mb-2">
                            <div class="d-flex align-items-start gap-3">
                                <div class="flex-grow-1 min-w-0">
                                    ${jn.judul_kegiatan ? `<div class="fw-bold text-dark small mb-1">${escapeHtml(jn.judul_kegiatan)}</div>` : ''}
                                    <div class="small text-dark" style="white-space:pre-line; line-height:1.45;">${escapeHtml(jn.kegiatan_harian || '-')}</div>
                                </div>
                                ${fotoEl}
                            </div>
                            ${jn.catatan_pembimbing ? `<div class="small text-primary mt-2 pt-2 border-top"><strong>Catatan Anda:</strong> ${escapeHtml(jn.catatan_pembimbing)}</div>` : ''}
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary w-100 rounded-pill fw-semibold"
                            onclick="openValidasiModal('jurnal', ${Number(jn.id_jurnal)}, '${jsAttrEsc(jn.status_validasi)}', '${jsAttrEsc(jn.catatan_pembimbing || '')}', '${jsAttrEsc(jn.nama_siswa || '')}')">
                            <i class="fas fa-check-double me-1"></i>Review Jurnal
                        </button>
                    </div>
                `;
            }).join('');

            wrap.innerHTML = `
                <div class="table-responsive d-none d-md-block">
                    <table class="table pkl-table" id="tabelMonitoringJurnal">
                        <thead><tr><th>Tanggal</th><th>Siswa</th><th>Kegiatan Harian</th><th>Foto Kegiatan</th><th>Validasi</th><th>Aksi</th></tr></thead>
                        <tbody>${trs}</tbody>
                    </table>
                </div>
                <div class="d-md-none p-3" id="jurnalMobileCards">
                    <div class="d-flex flex-column gap-3">${cardsHtml}</div>
                </div>
                <div id="jurnalFilterKosong" class="d-none p-4 text-center text-muted">Tidak ada jurnal harian yang sesuai filter.</div>
                <div id="jurnalPaginationBar" class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-3 border-top bg-light">
                    <div class="d-flex align-items-center gap-2 small text-muted">
                        <span id="jurnalPageInfo">Menampilkan 0 data</span>
                        <select id="jurnalPerPage" class="form-select form-select-sm" style="width:auto;" onchange="changeJurnalPerPage(this.value)">
                            <option value="all">Semua</option><option value="5">5 / hal</option><option value="10" selected>10 / hal</option><option value="20">20 / hal</option><option value="50">50 / hal</option>
                        </select>
                    </div>
                    <nav aria-label="Pagination Jurnal Harian PKL"><ul class="pagination pagination-sm mb-0" id="jurnalPaginationList"></ul></nav>
                </div>
            `;
            pklPagingState.jurnal.perPage = 10;
            applyFilterJurnal(true);
        } catch (err) {
            wrap.innerHTML = `<div class="p-4 text-center"><div class="alert alert-warning d-inline-block mb-0">Gagal memuat data jurnal. <button type="button" class="btn btn-sm btn-warning ms-2" onclick="loadTabJurnal(true)">Coba Lagi</button></div></div>`;
        }
    }

    async function loadTabLaporan(force = false) {
        if (pklTabLoaded.laporan && !force) return;
        const wrap = document.getElementById('laporanContentWrap');
        if (!wrap) return;
        wrap.innerHTML = '<div class="p-5 text-center text-muted"><div class="spinner-border text-danger mb-2" role="status"></div><div class="small">Memuat laporan PKL siswa...</div></div>';
        try {
            const resp = await fetch('ajax_monitoring_pkl.php?action=list_laporan&_=' + Date.now(), { credentials: 'same-origin' });
            const res = await resp.json();
            if (!res || res.status !== 'success') throw new Error((res && res.message) || 'Gagal memuat');
            pklTabLoaded.laporan = true;

            const rows = Array.isArray(res.rows) ? res.rows : [];
            const badgeEl = document.getElementById('badgeTabLaporan');
            if (badgeEl) badgeEl.textContent = String(rows.length);

            if (!rows.length) {
                wrap.innerHTML = '<div class="p-5 text-center text-muted"><i class="fas fa-file-upload fa-2x mb-2 opacity-25 d-block"></i>Belum ada laporan PKL yang diunggah oleh siswa bimbingan Anda.</div>';
                return;
            }

            const trs = rows.map((lp, idxL) => {
                const stL = String(lp.status_validasi || 'menunggu');
                const stLCls = stL === 'disetujui'
                    ? 'bg-success-subtle text-success border border-success-subtle'
                    : (stL === 'revisi' ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-secondary-subtle text-secondary border border-secondary-subtle');
                const stLLbl = stL === 'disetujui' ? 'Disetujui' : (stL === 'revisi' ? 'Perlu Revisi' : 'Menunggu');
                const extUp = String(lp.file_ext || 'FILE').toUpperCase();
                let plagBadge = '';
                if (lp.plagiarisme_skor !== null && lp.plagiarisme_skor !== undefined && lp.plagiarisme_skor !== '') {
                    const pSk = Number(lp.plagiarisme_skor);
                    const pCls = pSk > 35 ? 'bg-danger-subtle text-danger border-danger-subtle' : (pSk > 15 ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle' : 'bg-success-subtle text-success border-success-subtle');
                    plagBadge = `<span class="badge border rounded-pill ${pCls}" style="font-size:0.7rem;" title="Skor kemiripan antar laporan PKL"><i class="fas fa-fingerprint me-1"></i>Kemiripan: ${pSk.toFixed(1)}%</span>`;
                }
                const relPath = String(lp.file_path || '').replace(/^\/+/, '');
                return `
                    <tr class="row-laporan-item" data-status="${escapeHtml(stL)}">
                        <td class="text-center text-muted">${idxL + 1}</td>
                        <td>
                            <div class="fw-bold text-dark">${escapeHtml(lp.nama_siswa || '-')}</div>
                            <div class="text-muted" style="font-size:0.75rem;">${escapeHtml(lp.nama_kelas || '-')}${lp.nis ? ' • ' + escapeHtml(lp.nis) : ''}</div>
                        </td>
                        <td>${escapeHtml(lp.nama_perusahaan || '-')}</td>
                        <td>
                            <div class="fw-semibold text-dark">${escapeHtml(lp.judul_laporan || '-')}</div>
                            <div class="text-muted" style="font-size:0.76rem;"><span class="badge bg-danger-subtle text-danger me-1">${escapeHtml(extUp)}</span>${escapeHtml(lp.file_name || '')} (${fmtBytesPkl(lp.file_size)})</div>
                            ${lp.keterangan ? `<div class="text-muted fst-italic mt-1" style="font-size:0.76rem;">“${escapeHtml(lp.keterangan)}”</div>` : ''}
                        </td>
                        <td class="text-nowrap text-muted">${fmtTglIdShort(lp.created_at)}<br><span style="font-size:0.74rem;">${fmtJamWib(lp.created_at)}</span></td>
                        <td>
                            <span class="badge rounded-pill ${stLCls}">${stLLbl}</span>
                            <div class="mt-1" id="plagBadgeWrap_${Number(lp.id_laporan)}">${plagBadge}</div>
                            ${lp.catatan_pembimbing ? `<div class="text-muted mt-1" style="font-size:0.75rem; max-width:220px;"><i class="fas fa-comment-dots me-1"></i>${escapeHtml(lp.catatan_pembimbing)}</div>` : ''}
                        </td>
                        <td class="text-center text-nowrap">
                            <a href="../${escapeHtml(relPath)}" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-2 me-1" title="Lihat / Unduh Laporan"><i class="fas fa-eye"></i> Lihat</a>
                            <button type="button" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-2 me-1"
                                onclick="cekPlagiarismeLaporan(${Number(lp.id_laporan)}, '${jsAttrEsc(lp.nama_siswa || '')}', '${jsAttrEsc(lp.judul_laporan || '')}')"
                                title="Cek kemiripan teks terhadap seluruh laporan PKL siswa lain"><i class="fas fa-magnifying-glass-chart"></i> Cek Plagiarisme</button>
                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2"
                                onclick="openValidasiModal('laporan', ${Number(lp.id_laporan)}, '${jsAttrEsc(stL)}', '${jsAttrEsc(lp.catatan_pembimbing || '')}', '${jsAttrEsc(lp.nama_siswa || '')}')"
                                title="Review &amp; Validasi Laporan"><i class="fas fa-check-circle"></i> Review</button>
                        </td>
                    </tr>
                `;
            }).join('');

            const cardsHtml = rows.map(lp => {
                const stL = String(lp.status_validasi || 'menunggu');
                const stLCls = stL === 'disetujui'
                    ? 'bg-success-subtle text-success border border-success-subtle'
                    : (stL === 'revisi' ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-secondary-subtle text-secondary border border-secondary-subtle');
                const stLLbl = stL === 'disetujui' ? 'Disetujui' : (stL === 'revisi' ? 'Perlu Revisi' : 'Menunggu');
                const borderTop = stL === 'disetujui' ? '#16a34a' : (stL === 'revisi' ? '#f59e0b' : '#94a3b8');
                const extUp = String(lp.file_ext || 'FILE').toUpperCase();
                let plagBadge = '';
                if (lp.plagiarisme_skor !== null && lp.plagiarisme_skor !== undefined && lp.plagiarisme_skor !== '') {
                    const pSk = Number(lp.plagiarisme_skor);
                    const pCls = pSk > 35 ? 'bg-danger-subtle text-danger border-danger-subtle' : (pSk > 15 ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle' : 'bg-success-subtle text-success border-success-subtle');
                    plagBadge = `<span class="badge border rounded-pill ${pCls}" style="font-size:0.7rem;" title="Skor kemiripan antar laporan PKL"><i class="fas fa-fingerprint me-1"></i>Kemiripan: ${pSk.toFixed(1)}%</span>`;
                }
                const relPath = String(lp.file_path || '').replace(/^\/+/, '');
                return `
                    <div class="pkl-mobile-card card-laporan-item" data-status="${escapeHtml(stL)}" style="border-top: 3px solid ${borderTop};">
                        <div class="pkl-mc-header">
                            <div class="flex-grow-1 min-w-0">
                                <div class="pkl-mc-name">${escapeHtml(lp.nama_siswa || '-')}</div>
                                <div class="pkl-mc-sub">${escapeHtml(lp.nama_kelas || '-')}${lp.nis ? ' &bull; ' + escapeHtml(lp.nis) : ''}</div>
                                <div class="small text-muted mt-1"><i class="fas fa-building text-success me-1"></i>${escapeHtml(lp.nama_perusahaan || '-')}</div>
                            </div>
                            <span class="badge rounded-pill ${stLCls} flex-shrink-0">${stLLbl}</span>
                        </div>
                        <div class="pkl-mc-monitor mt-2 mb-2">
                            <div class="fw-bold text-dark small mb-1">${escapeHtml(lp.judul_laporan || '-')}</div>
                            <div class="small text-muted text-break">
                                <span class="badge bg-danger-subtle text-danger me-1">${escapeHtml(extUp)}</span>
                                ${escapeHtml(lp.file_name || '')} (${fmtBytesPkl(lp.file_size)})
                            </div>
                            <div class="small text-muted mt-1"><i class="far fa-clock me-1"></i>Upload: ${fmtTglIdShort(lp.created_at)}, ${fmtJamWib(lp.created_at)}</div>
                            ${lp.keterangan ? `<div class="small text-muted fst-italic mt-1">“${escapeHtml(lp.keterangan)}”</div>` : ''}
                            <div class="mt-2" id="plagBadgeWrapMobile_${Number(lp.id_laporan)}">${plagBadge}</div>
                            ${lp.catatan_pembimbing ? `<div class="small text-primary mt-2 pt-2 border-top"><i class="fas fa-comment-dots me-1"></i><strong>Catatan:</strong> ${escapeHtml(lp.catatan_pembimbing)}</div>` : ''}
                        </div>
                        <div class="d-grid gap-2">
                            <div class="pkl-mc-actions">
                                <a href="../${escapeHtml(relPath)}" target="_blank" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-eye me-1"></i>Lihat File
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-warning text-dark"
                                    onclick="cekPlagiarismeLaporan(${Number(lp.id_laporan)}, '${jsAttrEsc(lp.nama_siswa || '')}', '${jsAttrEsc(lp.judul_laporan || '')}')">
                                    <i class="fas fa-magnifying-glass-chart me-1"></i>Plagiarisme
                                </button>
                            </div>
                            <button type="button" class="btn btn-sm btn-success w-100 rounded-pill fw-semibold"
                                onclick="openValidasiModal('laporan', ${Number(lp.id_laporan)}, '${jsAttrEsc(stL)}', '${jsAttrEsc(lp.catatan_pembimbing || '')}', '${jsAttrEsc(lp.nama_siswa || '')}')">
                                <i class="fas fa-check-circle me-1"></i>Review &amp; Validasi
                            </button>
                        </div>
                    </div>
                `;
            }).join('');

            wrap.innerHTML = `
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle mb-0 small" id="tabelLaporanPkl">
                        <thead class="table-light">
                            <tr><th class="text-center" style="width:45px;">No</th><th>Siswa &amp; Kelas</th><th>DUDI</th><th>Judul &amp; File Laporan</th><th class="text-nowrap">Tgl Upload</th><th>Status &amp; Catatan</th><th class="text-center text-nowrap">Aksi</th></tr>
                        </thead>
                        <tbody>${trs}</tbody>
                    </table>
                </div>
                <div class="d-md-none p-3" id="laporanMobileCards">
                    <div class="d-flex flex-column gap-3">${cardsHtml}</div>
                </div>
                <div id="laporanFilterKosong" class="d-none p-4 text-center text-muted">Tidak ada laporan PKL yang sesuai filter.</div>
            `;
            filterLaporanPkl();
        } catch (err) {
            wrap.innerHTML = `<div class="p-4 text-center"><div class="alert alert-warning d-inline-block mb-0">Gagal memuat laporan PKL. <button type="button" class="btn btn-sm btn-warning ms-2" onclick="loadTabLaporan(true)">Coba Lagi</button></div></div>`;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const btnKeh = document.getElementById('tab-kehadiran-btn');
        const btnJur = document.getElementById('tab-jurnal-btn');
        const btnLap = document.getElementById('tab-laporan-btn');
        if (btnKeh) btnKeh.addEventListener('shown.bs.tab', () => loadTabKehadiran(false));
        if (btnJur) btnJur.addEventListener('shown.bs.tab', () => loadTabJurnal(false));
        if (btnLap) btnLap.addEventListener('shown.bs.tab', () => loadTabLaporan(false));
    });
