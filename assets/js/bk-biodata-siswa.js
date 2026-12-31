/**
 * SPA Modular Controller — Detail Biodata Siswa (Read-Only) untuk Role BK/BP
 * Menggunakan endpoint ajax_bk_dashboard.php (action=cari_siswa & action=detail_siswa).
 * Tanpa fitur edit atau hapus (murni baca / read-only).
 */
(function () {
    const state = {
        page: 1,
        selectedSiswaId: 0,
        searchTimer: null,
    };

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function rowItem(label, value) {
        const v = (value !== undefined && value !== null && String(value).trim() !== '') ? String(value) : '-';
        return '<div class="d-flex justify-content-between align-items-start gap-2 py-1 border-bottom">'
            + '<span class="text-muted small flex-shrink-0">' + esc(label) + '</span>'
            + '<span class="fw-semibold text-dark small text-end">' + esc(v) + '</span>'
            + '</div>';
    }

    function loadStudentList(page) {
        state.page = page || 1;
        const listEl = document.getElementById('bkBioList');
        const pagEl  = document.getElementById('bkBioPagination');
        const cntEl  = document.getElementById('bkBioCountBadge');
        if (!listEl) return;

        const idKelas = (document.getElementById('bkBioFilterKelas') || {}).value || '0';
        const q       = ((document.getElementById('bkBioSearch') || {}).value || '').trim();
        const periode = (document.getElementById('bkBioPeriode') || {}).value || 'semua';

        listEl.innerHTML = '<div class="text-center text-muted small py-4"><div class="spinner-border spinner-border-sm text-success me-1"></div>Memuat daftar siswa...</div>';

        const url = 'ajax_bk_dashboard.php?action=cari_siswa'
            + '&id_kelas=' + encodeURIComponent(idKelas)
            + '&q=' + encodeURIComponent(q)
            + '&periode=' + encodeURIComponent(periode)
            + '&page=' + encodeURIComponent(state.page);

        fetch(url, { credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (!res || res.status !== 'success') {
                    listEl.innerHTML = '<div class="alert alert-danger small m-2">' + esc((res && res.message) || 'Gagal memuat daftar siswa.') + '</div>';
                    return;
                }
                const items = Array.isArray(res.data) ? res.data : [];
                const total = Number(res.total || 0);
                const totalPages = Number(res.total_pages || 1);

                if (cntEl) cntEl.textContent = total.toLocaleString('id-ID') + ' siswa';

                if (!items.length) {
                    listEl.innerHTML = '<div class="text-center text-muted small py-4"><i class="bi bi-inbox fs-4 d-block mb-1 opacity-50"></i>Tidak ada siswa yang cocok.</div>';
                    if (pagEl) pagEl.innerHTML = '';
                    return;
                }

                let html = '';
                items.forEach(s => {
                    const sid = Number(s.id_siswa || 0);
                    const isAct = (sid === state.selectedSiswaId);
                    html +=
                        '<button type="button" class="bk-bio-item' + (isAct ? ' active' : '') + '" data-sid="' + sid + '">' +
                            '<div class="min-w-0">' +
                                '<div class="fw-bold text-truncate" style="font-size:0.84rem;">' + esc(s.nama_siswa || '-') + '</div>' +
                                '<div class="small text-muted text-truncate" style="font-size:0.72rem;">' +
                                    esc(s.nama_kelas || '-') + (s.nis ? ' &bull; NIS ' + esc(s.nis) : '') +
                                '</div>' +
                            '</div>' +
                            '<i class="bi bi-chevron-right small opacity-50 flex-shrink-0"></i>' +
                        '</button>';
                });
                listEl.innerHTML = html;

                listEl.querySelectorAll('.bk-bio-item').forEach(btn => {
                    btn.addEventListener('click', function () {
                        const sid = Number(this.getAttribute('data-sid') || 0);
                        if (sid > 0) selectStudent(sid);
                    });
                });

                // Pagination ringkas
                if (pagEl) {
                    if (totalPages <= 1) {
                        pagEl.innerHTML = '';
                    } else {
                        pagEl.innerHTML =
                            '<div class="d-flex justify-content-between align-items-center px-2 py-2 border-top bg-light small">' +
                                '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-0" ' + (state.page <= 1 ? 'disabled' : '') + ' id="bkBioPrevBtn">&laquo; Prev</button>' +
                                '<span class="text-muted">Hal ' + state.page + ' / ' + totalPages + '</span>' +
                                '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-0" ' + (state.page >= totalPages ? 'disabled' : '') + ' id="bkBioNextBtn">Next &raquo;</button>' +
                            '</div>';
                        const prevB = document.getElementById('bkBioPrevBtn');
                        const nextB = document.getElementById('bkBioNextBtn');
                        if (prevB) prevB.addEventListener('click', () => loadStudentList(state.page - 1));
                        if (nextB) nextB.addEventListener('click', () => loadStudentList(state.page + 1));
                    }
                }
            })
            .catch(() => {
                listEl.innerHTML = '<div class="alert alert-danger small m-2">Kesalahan jaringan saat memuat siswa.</div>';
            });
    }

    function selectStudent(idSiswa) {
        state.selectedSiswaId = idSiswa;
        document.querySelectorAll('#bkBioList .bk-bio-item').forEach(b => {
            b.classList.toggle('active', Number(b.getAttribute('data-sid')) === idSiswa);
        });

        const emptyEl = document.getElementById('bkBioEmpty');
        const bodyEl  = document.getElementById('bkBioDetailBody');
        if (emptyEl) emptyEl.classList.add('d-none');
        if (!bodyEl) return;

        bodyEl.classList.remove('d-none');
        bodyEl.innerHTML = '<div class="text-center py-5 text-muted"><div class="spinner-border text-success mb-2"></div><div class="small fw-semibold">Memuat biodata lengkap siswa...</div></div>';

        const periode = (document.getElementById('bkBioPeriode') || {}).value || 'semua';

        fetch('ajax_bk_dashboard.php?action=detail_siswa&id_siswa=' + encodeURIComponent(idSiswa) + '&periode=' + encodeURIComponent(periode), {
            credentials: 'same-origin'
        })
            .then(r => r.json())
            .then(res => {
                if (!res || res.status !== 'success') {
                    bodyEl.innerHTML = '<div class="alert alert-danger m-3">' + esc((res && res.message) || 'Gagal memuat detail siswa.') + '</div>';
                    return;
                }

                const s  = res.siswa || {};
                const al = res.alamat || {};
                const pr = res.presensi || {};
                const dpSynced = Boolean(res.dapodik_synced);

                const nama    = s.nama_siswa || '-';
                const inisial = nama.split(/\s+/).slice(0, 2).map(w => w.charAt(0).toUpperCase()).join('') || 'S';

                const fotoHtml = s.foto_url
                    ? '<img src="' + esc(s.foto_url) + '" alt="' + esc(nama) + '" style="width:68px;height:68px;object-fit:cover;border-radius:50%;border:3px solid #fff;box-shadow:0 4px 12px rgba(6,95,70,0.2);">'
                    : '<div class="d-inline-flex align-items-center justify-content-center fw-bold text-white" style="width:68px;height:68px;border-radius:50%;background:linear-gradient(135deg,#065f46,#0f766e);font-size:1.3rem;border:3px solid #fff;">' + esc(inisial) + '</div>';

                const mapBtn = al.maps_url
                    ? '<a href="' + esc(al.maps_url) + '" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success rounded-pill px-3"><i class="bi bi-geo-alt-fill me-1"></i>Buka Peta</a>'
                    : '';

                const syncBadge = dpSynced
                    ? '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill"><i class="bi bi-check-circle-fill me-1"></i>Sinkron Dapodik</span>'
                    : '';

                const poinTotal = Number(s.total_poin_pelanggaran || 0);
                const poinBadge = poinTotal > 0
                    ? '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill">Poin Pelanggaran: ' + poinTotal + '</span>'
                    : '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Poin Pelanggaran: 0</span>';

                const persenHadir = (pr.total > 0) ? (pr.persen_hadir + '%') : '-';

                bodyEl.innerHTML =
                    '<div class="p-3 p-md-4">' +
                        // Header Profil (Read-Only)
                        '<div class="rounded-4 p-3 mb-3 border d-flex flex-wrap align-items-center justify-content-between gap-3" style="background:linear-gradient(135deg,#f0fdf9,#fffbeb); border-color:#d1e7dd !important;">' +
                            '<div class="d-flex align-items-center gap-3 min-w-0">' +
                                fotoHtml +
                                '<div class="min-w-0">' +
                                    '<div class="d-flex flex-wrap align-items-center gap-2">' +
                                        '<h5 class="fw-bold mb-0 text-dark">' + esc(nama) + '</h5>' +
                                        '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Read-Only BK</span>' +
                                        syncBadge +
                                        poinBadge +
                                    '</div>' +
                                    '<div class="small text-muted mt-1">' +
                                        '<strong>' + esc(s.nama_kelas || '-') + '</strong>' +
                                        (s.nama_jurusan && s.nama_jurusan !== '-' ? ' &bull; ' + esc(s.nama_jurusan) : '') +
                                        (s.nama_walas && s.nama_walas !== '-' ? ' &bull; Walas: ' + esc(s.nama_walas) : '') +
                                    '</div>' +
                                    '<div class="small text-muted">' +
                                        'NIS: <strong>' + esc(s.nis || '-') + '</strong> &bull; NISN: <strong>' + esc(s.nisn || '-') + '</strong>' +
                                    '</div>' +
                                '</div>' +
                            '</div>' +
                            '<div class="d-flex flex-wrap gap-2 no-print">' +
                                mapBtn +
                                '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>' +
                            '</div>' +
                        '</div>' +

                        // 4 Kartu Biodata Lengkap (Read-Only, tanpa tombol edit/hapus)
                        '<div class="row g-3">' +
                            '<div class="col-lg-6">' +
                                '<div class="border rounded-4 p-3 bg-white h-100">' +
                                    '<h6 class="fw-bold text-success mb-2 pb-1 border-bottom"><i class="bi bi-person-badge me-1"></i>Identitas Pribadi</h6>' +
                                    rowItem('Nama Lengkap', nama) +
                                    rowItem('NIS / NIPD', s.nis) +
                                    rowItem('NISN', s.nisn) +
                                    rowItem('NIK', s.nik) +
                                    rowItem('Jenis Kelamin', s.jenis_kelamin) +
                                    rowItem('Tempat, Tgl Lahir', s.ttl) +
                                    rowItem('Agama', s.agama) +
                                    rowItem('Anak Ke-', s.anak_ke) +
                                    rowItem('No. HP / Telepon', al.no_hp) +
                                '</div>' +
                            '</div>' +

                            '<div class="col-lg-6">' +
                                '<div class="border rounded-4 p-3 bg-white h-100">' +
                                    '<h6 class="fw-bold text-primary mb-2 pb-1 border-bottom"><i class="bi bi-people me-1"></i>Data Orang Tua / Wali &amp; Akademik</h6>' +
                                    rowItem('Nama Ayah', al.nama_ayah) +
                                    rowItem('Pekerjaan Ayah', al.pekerjaan_ayah) +
                                    rowItem('Nama Ibu', al.nama_ibu) +
                                    rowItem('Pekerjaan Ibu', al.pekerjaan_ibu) +
                                    rowItem('Nama Wali', al.nama_wali) +
                                    rowItem('Pekerjaan Wali', al.pekerjaan_wali) +
                                    rowItem('Sekolah Asal', s.sekolah_asal) +
                                    rowItem('Tinggi / Berat Badan', (s.tinggi_badan || '-') + ' / ' + (s.berat_badan || '-')) +
                                    rowItem('KIP / Layak PIP', (s.penerima_kip || 'Tidak') + ' / ' + (s.layak_pip || 'Tidak')) +
                                    rowItem('No. KKS', s.no_kks) +
                                '</div>' +
                            '</div>' +

                            '<div class="col-lg-6">' +
                                '<div class="border rounded-4 p-3 bg-white h-100">' +
                                    '<h6 class="fw-bold text-warning-emphasis mb-2 pb-1 border-bottom"><i class="bi bi-geo-alt-fill text-warning me-1"></i>Alamat &amp; Tempat Tinggal</h6>' +
                                    '<div class="small text-dark fw-semibold mb-2 p-2 rounded-3 bg-light border">' + esc(al.alamat_lengkap || '-') + '</div>' +
                                    rowItem('Jalan / Alamat', al.alamat_jalan) +
                                    rowItem('RT / RW', (al.rt || '-') + ' / ' + (al.rw || '-')) +
                                    rowItem('Dusun', al.dusun) +
                                    rowItem('Desa / Kelurahan', al.kelurahan) +
                                    rowItem('Kecamatan', al.kecamatan) +
                                    rowItem('Kode Pos', al.kode_pos) +
                                    rowItem('Koordinat', al.koordinat) +
                                    rowItem('Alamat Wali', al.alamat_wali) +
                                '</div>' +
                            '</div>' +

                            '<div class="col-lg-6">' +
                                '<div class="border rounded-4 p-3 bg-white h-100">' +
                                    '<div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">' +
                                        '<h6 class="fw-bold text-info-emphasis mb-0"><i class="bi bi-calendar2-check text-info me-1"></i>Ringkasan Presensi &amp; Catatan Walas</h6>' +
                                        '<span class="badge bg-light text-dark border">Kehadiran: ' + esc(persenHadir) + '</span>' +
                                    '</div>' +
                                    '<div class="row g-2 text-center mb-3">' +
                                        '<div class="col-3"><div class="p-2 rounded-3 bg-success-subtle text-success"><div class="fs-5 fw-bold">' + Number(pr.hadir || 0) + '</div><div style="font-size:0.7rem;">Hadir</div></div></div>' +
                                        '<div class="col-3"><div class="p-2 rounded-3 bg-warning-subtle text-warning-emphasis"><div class="fs-5 fw-bold">' + Number(pr.sakit || 0) + '</div><div style="font-size:0.7rem;">Sakit</div></div></div>' +
                                        '<div class="col-3"><div class="p-2 rounded-3 bg-info-subtle text-info-emphasis"><div class="fs-5 fw-bold">' + Number(pr.izin || 0) + '</div><div style="font-size:0.7rem;">Izin</div></div></div>' +
                                        '<div class="col-3"><div class="p-2 rounded-3 bg-danger-subtle text-danger"><div class="fs-5 fw-bold">' + Number(pr.alfa || 0) + '</div><div style="font-size:0.7rem;">Alfa</div></div></div>' +
                                    '</div>' +
                                    '<div class="small text-muted fw-semibold mb-1">Catatan Wali Kelas:</div>' +
                                    '<div class="small text-dark p-2 rounded-3 bg-light border">' + esc(s.catatan_walas || 'Belum ada catatan wali kelas.') + '</div>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                    '</div>';
            })
            .catch(() => {
                bodyEl.innerHTML = '<div class="alert alert-danger m-3">Terjadi kesalahan jaringan saat mengambil detail biodata siswa.</div>';
            });
    }

    document.addEventListener('DOMContentLoaded', function () {
        const selKelas = document.getElementById('bkBioFilterKelas');
        const selPer   = document.getElementById('bkBioPeriode');
        const inpQ     = document.getElementById('bkBioSearch');

        if (selKelas) selKelas.addEventListener('change', () => loadStudentList(1));
        if (selPer) {
            selPer.addEventListener('change', () => {
                loadStudentList(1);
                if (state.selectedSiswaId > 0) selectStudent(state.selectedSiswaId);
            });
        }
        if (inpQ) {
            inpQ.addEventListener('input', function () {
                clearTimeout(state.searchTimer);
                state.searchTimer = setTimeout(() => loadStudentList(1), 320);
            });
        }

        // Dukung query parameter ?id_siswa=... jika dibuka dari tautan langsung
        const urlParams = new URLSearchParams(window.location.search);
        const initialSid = Number(urlParams.get('id_siswa') || 0);
        if (initialSid > 0) {
            selectStudent(initialSid);
        }

        loadStudentList(1);
    });
})();
