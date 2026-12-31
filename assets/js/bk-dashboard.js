function escapeHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function activateBkTab(btnId) {
    const btn = document.getElementById(btnId);
    if (btn) {
        bootstrap.Tab.getOrCreateInstance(btn).show();
        window.scrollTo({ top: 180, behavior: 'smooth' });
    }
}

function openDetailSiswaBk(idSiswa, periodeOpt) {
    const modalEl = document.getElementById('detailSiswaBkModal');
    const body = document.getElementById('detBkBody');
    const periode = periodeOpt || (document.getElementById('filterPeriodeDir')?.value || 'semua');
    document.getElementById('detBkNama').innerHTML = '<i class="bi bi-person-vcard me-2"></i>Detail Siswa Dapodik &amp; Presensi';
    document.getElementById('detBkSub').textContent = 'Memuat data...';
    body.innerHTML = '<div class="text-center py-5 text-muted"><div class="spinner-border text-success mb-2"></div><div>Mengambil data Dapodik &amp; riwayat presensi...</div></div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    fetch('ajax_bk_dashboard.php?action=detail_siswa&id_siswa=' + encodeURIComponent(idSiswa) + '&periode=' + encodeURIComponent(periode))
        .then(r => r.json())
        .then(res => {
            if (res.status !== 'success') {
                body.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(res.message || 'Gagal memuat data.') + '</div>';
                return;
            }
            const s = res.siswa || {};
            const a = res.alamat || {};
            const p = res.presensi || {};
            const riwayat = res.riwayat_presensi || [];
            const syncedBadge = res.dapodik_synced
                ? '<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-patch-check-fill me-1"></i>Tersinkron Dapodik</span>'
                : '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Belum di Dapodik</span>';

            document.getElementById('detBkNama').innerHTML = '<i class="bi bi-person-vcard me-2"></i>' + escapeHtml(s.nama_siswa);
            document.getElementById('detBkSub').textContent = (s.nama_kelas || '-') + ' • ' + (s.nama_jurusan || '-') + ' • NIS: ' + (s.nis || '-');

            let riwRows = '';
            if (riwayat.length === 0) {
                riwRows = '<tr><td colspan="2" class="text-center text-muted py-3">Belum ada riwayat presensi tercatat pada periode ini.</td></tr>';
            } else {
                riwayat.forEach(item => {
                    const stLow = String(item.status || '').toLowerCase();
                    let cls = 'secondary';
                    if (stLow === 'hadir') cls = 'success';
                    else if (stLow === 'izin') cls = 'info';
                    else if (stLow === 'sakit') cls = 'warning';
                    else if (stLow === 'alfa' || stLow === 'alpa') cls = 'danger';
                    riwRows += `<tr><td>${escapeHtml(item.tanggal_fmt || item.tanggal)}</td><td><span class="badge text-bg-${cls}">${escapeHtml(item.status)}</span></td></tr>`;
                });
            }

            const fotoHtml = s.foto_url
                ? `<img src="${escapeHtml(s.foto_url)}" alt="Foto ${escapeHtml(s.nama_siswa)}" class="rounded-3 border shadow-sm flex-shrink-0" style="width:96px;height:116px;object-fit:cover;background:#e2e8f0;">`
                : `<div class="rounded-3 border d-flex flex-column align-items-center justify-content-center text-muted flex-shrink-0" style="width:96px;height:116px;background:#e8f3ef;"><i class="bi bi-person-fill fs-1 text-success opacity-50"></i><span style="font-size:0.68rem;">Tanpa Foto</span></div>`;

            const mapPreviewHtml = a.maps_embed_url
                ? `<div class="p-3 border-top bg-light">
                       <div class="d-flex justify-content-between align-items-center mb-2">
                           <span class="small fw-bold text-secondary"><i class="bi bi-geo-alt-fill text-danger me-1"></i>Posisi Rumah Siswa (Home Visit)</span>
                           <a href="${escapeHtml(a.maps_url)}" target="_blank" rel="noopener" class="btn btn-sm btn-danger py-0 px-2 rounded-pill" style="font-size:0.75rem;"><i class="bi bi-box-arrow-up-right me-1"></i>Buka Google Maps</a>
                       </div>
                       <div class="rounded-3 overflow-hidden border shadow-sm" style="height:185px;">
                           <iframe src="${escapeHtml(a.maps_embed_url)}" style="width:100%;height:100%;border:0;" loading="lazy" allowfullscreen></iframe>
                       </div>
                   </div>`
                : '';

            const kipBadge = s.penerima_kip === 'Ya'
                ? '<span class="badge bg-success rounded-pill px-2"><i class="bi bi-check-circle me-1"></i>Ya (Penerima KIP)</span>'
                : '<span class="badge bg-secondary-subtle text-secondary rounded-pill px-2">Bukan Penerima</span>';
            const pipBadge = s.layak_pip === 'Ya'
                ? '<span class="badge bg-success rounded-pill px-2"><i class="bi bi-check-circle me-1"></i>Layak PIP</span>'
                : '<span class="badge bg-secondary-subtle text-secondary rounded-pill px-2">Tidak</span>';
            const rekText = (s.no_rekening_bank && s.no_rekening_bank !== '-')
                ? (escapeHtml(s.no_rekening_bank) + (s.rekening_atas_nama && s.rekening_atas_nama !== '-' ? ' <span class="text-muted">(a.n. ' + escapeHtml(s.rekening_atas_nama) + ')</span>' : ''))
                : '-';
            const fisikText = (s.tinggi_badan !== '-' || s.berat_badan !== '-')
                ? `${escapeHtml(s.tinggi_badan)} / ${escapeHtml(s.berat_badan)}`
                : '-';
            const pctHadir = Number(p.persen_hadir || 0);
            const pctBarCls = pctHadir >= 85 ? 'bg-success' : (pctHadir >= 70 ? 'bg-warning' : 'bg-danger');

            body.innerHTML = `
                <!-- Header Profil Siswa -->
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body d-flex align-items-center gap-3 flex-wrap">
                        ${fotoHtml}
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <span class="badge bg-success rounded-pill px-2">${escapeHtml(s.nama_kelas)}</span>
                                <span class="badge bg-light text-dark border rounded-pill px-2">${escapeHtml(s.nama_jurusan)}</span>
                                ${syncedBadge}
                            </div>
                            <h5 class="fw-bold mb-1 text-dark">${escapeHtml(s.nama_siswa)}</h5>
                            <div class="small text-muted mb-2">
                                NIPD/NIS: <strong>${escapeHtml(s.nis)}</strong>
                                &bull; NISN: <strong>${escapeHtml(s.nisn)}</strong>
                                &bull; NIK: <strong>${escapeHtml(s.nik)}</strong>
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                <span class="badge bg-danger-subtle text-danger">Poin Pelanggaran: ${escapeHtml(s.total_poin_pelanggaran)}</span>
                                ${s.penerima_kip === 'Ya' ? '<span class="badge bg-primary-subtle text-primary">KIP</span>' : ''}
                                ${s.layak_pip === 'Ya' ? '<span class="badge bg-info-subtle text-info-emphasis">PIP</span>' : ''}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4 Kartu Lengkap Data Dapodik (2 Kolom) -->
                <div class="row g-3 mb-3">
                    <!-- Card 1: Identitas Pribadi & Orang Tua / Wali -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white fw-bold text-primary py-2">
                                <i class="bi bi-person-fill me-2"></i>Identitas Pribadi, Orang Tua &amp; Wali
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-striped mb-0 small">
                                    <tbody>
                                        <tr><th class="ps-3 py-2 text-muted" width="40%">Nama Lengkap</th><td class="fw-semibold">${escapeHtml(s.nama_siswa)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">NIPD / NIS</th><td>${escapeHtml(s.nis)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">NISN</th><td>${escapeHtml(s.nisn)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">NIK</th><td>${escapeHtml(s.nik)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Jenis Kelamin</th><td>${escapeHtml(s.jenis_kelamin)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Agama</th><td>${escapeHtml(s.agama)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Tempat, Tgl Lahir</th><td>${escapeHtml(s.ttl)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Anak Ke-</th><td>${escapeHtml(s.anak_ke)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">No. HP / Telepon</th><td>${escapeHtml(a.no_hp)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Nama Ayah</th><td>${escapeHtml(a.nama_ayah)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Pekerjaan Ayah</th><td>${escapeHtml(a.pekerjaan_ayah)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Nama Ibu</th><td>${escapeHtml(a.nama_ibu)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Pekerjaan Ibu</th><td>${escapeHtml(a.pekerjaan_ibu)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Nama Wali</th><td>${escapeHtml(a.nama_wali)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Pekerjaan Wali</th><td>${escapeHtml(a.pekerjaan_wali)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Alamat Wali</th><td>${escapeHtml(a.alamat_wali)}</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Card 2: Data Akademik, Periodik & Bantuan Sosial -->
                    <div class="col-lg-6 d-flex flex-column gap-3">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white fw-bold text-success py-2">
                                <i class="bi bi-mortarboard-fill me-2"></i>Data Akademik, Sekolah &amp; Periodik
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-striped mb-0 small">
                                    <tbody>
                                        <tr><th class="ps-3 py-2 text-muted" width="40%">Kelas / Jurusan</th><td class="fw-semibold">${escapeHtml(s.nama_kelas)} &mdash; ${escapeHtml(s.nama_jurusan)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Wali Kelas</th><td>${escapeHtml(s.nama_walas)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Rombel Dapodik</th><td class="fw-semibold text-success">${escapeHtml(s.rombel_dapodik)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Tahun Ajaran</th><td>${escapeHtml(s.tahun_ajaran)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Sekolah Asal</th><td>${escapeHtml(s.sekolah_asal)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Tinggi &amp; Berat Badan</th><td>${fisikText}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Catatan Walas</th><td>${s.catatan_walas ? escapeHtml(s.catatan_walas) : '<span class="text-muted fst-italic">Belum ada catatan</span>'}</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="card border-0 shadow-sm flex-grow-1">
                            <div class="card-header bg-white fw-bold text-warning py-2">
                                <i class="bi bi-wallet2 me-2"></i>Bantuan Sosial &amp; Kesejahteraan
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-striped mb-0 small">
                                    <tbody>
                                        <tr><th class="ps-3 py-2 text-muted" width="40%">Penerima KIP</th><td>${kipBadge}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Nomor KKS</th><td>${escapeHtml(s.no_kks)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Layak PIP</th><td>${pipBadge}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Rekening Bank</th><td>${rekText}</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Card 3: Alamat & Tempat Tinggal (Full Width / 2 kolom rapi) -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white fw-bold text-info py-2">
                                <i class="bi bi-geo-alt-fill me-2"></i>Alamat &amp; Tempat Tinggal (Dapodik)
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-striped mb-0 small">
                                    <tbody>
                                        <tr><th class="ps-3 py-2 text-muted" width="38%">Alamat Lengkap</th><td class="fw-semibold">${escapeHtml(a.alamat_lengkap)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Alamat Jalan</th><td>${escapeHtml(a.alamat_jalan)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">RT / RW</th><td>${escapeHtml(a.rt)} / ${escapeHtml(a.rw)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Dusun</th><td>${escapeHtml(a.dusun)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Kelurahan / Desa</th><td>${escapeHtml(a.kelurahan)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Kecamatan</th><td>${escapeHtml(a.kecamatan)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Kode Pos</th><td>${escapeHtml(a.kode_pos)}</td></tr>
                                        <tr><th class="ps-3 py-2 text-muted">Koordinat (Lat, Lng)</th><td>${escapeHtml(a.koordinat)}</td></tr>
                                    </tbody>
                                </table>
                                ${mapPreviewHtml}
                            </div>
                        </div>
                    </div>

                    <!-- Card 4: Detail Presensi Siswa -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span class="fw-bold text-success"><i class="bi bi-calendar2-check-fill me-2"></i>Rekap &amp; Riwayat Presensi</span>
                                <select class="form-select form-select-sm" style="width:auto;" onchange="openDetailSiswaBk(${Number(s.id_siswa)}, this.value)">
                                    <option value="semua" ${periode === 'semua' ? 'selected' : ''}>Semua Waktu</option>
                                    <option value="bulan_ini" ${periode === 'bulan_ini' ? 'selected' : ''}>Bulan Ini</option>
                                    <option value="30_hari" ${periode === '30_hari' ? 'selected' : ''}>30 Hari Terakhir</option>
                                    <option value="hari_ini" ${periode === 'hari_ini' ? 'selected' : ''}>Hari Ini</option>
                                </select>
                            </div>
                            <div class="card-body p-3">
                                <div class="d-flex justify-content-between align-items-center small mb-1">
                                    <span class="text-muted">Tingkat Kehadiran (${p.total || 0} hari tercatat)</span>
                                    <strong class="text-dark">${pctHadir}%</strong>
                                </div>
                                <div class="progress rounded-pill mb-3" style="height:8px; background:#e2e8f0;">
                                    <div class="progress-bar ${pctBarCls} rounded-pill" style="width:${Math.min(100, pctHadir)}%;"></div>
                                </div>
                                <div class="row g-2 mb-3 text-center">
                                    <div class="col-3"><div class="p-2 rounded-3 bg-success-subtle text-success"><div class="fs-5 fw-bold">${p.hadir || 0}</div><div style="font-size:0.72rem;">Hadir</div></div></div>
                                    <div class="col-3"><div class="p-2 rounded-3 bg-info-subtle text-info-emphasis"><div class="fs-5 fw-bold">${p.izin || 0}</div><div style="font-size:0.72rem;">Izin</div></div></div>
                                    <div class="col-3"><div class="p-2 rounded-3 bg-warning-subtle text-warning-emphasis"><div class="fs-5 fw-bold">${p.sakit || 0}</div><div style="font-size:0.72rem;">Sakit</div></div></div>
                                    <div class="col-3"><div class="p-2 rounded-3 bg-danger-subtle text-danger"><div class="fs-5 fw-bold">${p.alfa || 0}</div><div style="font-size:0.72rem;">Alfa</div></div></div>
                                </div>
                                <div class="table-responsive border rounded-3" style="max-height:260px;">
                                    <table class="table table-sm table-striped mb-0 small">
                                        <thead class="table-light sticky-top"><tr><th class="ps-3">Hari, Tanggal</th><th class="text-center">Status</th></tr></thead>
                                        <tbody>${riwRows}</tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        })
        .catch(() => {
            body.innerHTML = '<div class="alert alert-danger mb-0">Terjadi kesalahan saat mengambil detail siswa.</div>';
        });
}

let dirCurrentPage = 1;
let dirSearchTimer = null;

function resetDirektoriSiswa() {
    const qEl = document.getElementById('cariSiswaDir');
    const kEl = document.getElementById('filterKelasDir');
    const pEl = document.getElementById('filterPeriodeDir');
    if (qEl) qEl.value = '';
    if (kEl) kEl.value = '0';
    if (pEl) pEl.value = 'semua';
    cariDirektoriSiswa(1);
}

function cariDirektoriSiswa(page = 1) {
    dirCurrentPage = Math.max(1, parseInt(page, 10) || 1);
    const q = (document.getElementById('cariSiswaDir')?.value || '').trim();
    const idKelas = document.getElementById('filterKelasDir')?.value || '0';
    const periode = document.getElementById('filterPeriodeDir')?.value || 'semua';
    const tbody = document.getElementById('tbodyDirektoriSiswa');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm text-success me-2"></span>Memuat data alamat &amp; presensi...</td></tr>';

    const url = 'ajax_bk_dashboard.php?action=cari_siswa'
        + '&q=' + encodeURIComponent(q)
        + '&id_kelas=' + encodeURIComponent(idKelas)
        + '&periode=' + encodeURIComponent(periode)
        + '&page=' + encodeURIComponent(dirCurrentPage);

    fetch(url)
        .then(r => r.json())
        .then(res => {
            const list = (res && res.data) ? res.data : [];
            const total = Number(res.total || 0);
            const totalPages = Math.max(1, Number(res.total_pages || 1));
            dirCurrentPage = Math.min(Math.max(1, Number(res.page || 1)), totalPages);
            const perPage = Number(res.per_page || 20);
            const startIdx = total > 0 ? ((dirCurrentPage - 1) * perPage + 1) : 0;
            const endIdx = Math.min(total, dirCurrentPage * perPage);

            const infoEl = document.getElementById('dirPagingInfo');
            const badgeEl = document.getElementById('dirPageBadge');
            const prevBtn = document.getElementById('dirPrevBtn');
            const nextBtn = document.getElementById('dirNextBtn');
            if (infoEl) infoEl.textContent = total > 0 ? `Menampilkan ${startIdx}–${endIdx} dari ${total} siswa` : 'Tidak ada siswa cocok';
            if (badgeEl) badgeEl.textContent = `Hal ${dirCurrentPage} / ${totalPages}`;
            if (prevBtn) prevBtn.disabled = (dirCurrentPage <= 1);
            if (nextBtn) nextBtn.disabled = (dirCurrentPage >= totalPages);

            if (list.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Siswa tidak ditemukan.</td></tr>';
                return;
            }
            tbody.innerHTML = list.map(ds => {
                const pct = Number(ds.persen_hadir || 0);
                const pctCls = (Number(ds.hadir) + Number(ds.izin) + Number(ds.sakit) + Number(ds.alfa)) === 0
                    ? 'text-muted'
                    : (pct >= 85 ? 'text-success' : (pct >= 70 ? 'text-warning' : 'text-danger'));
                const mapsBtn = ds.maps_url
                    ? `<a href="${escapeHtml(ds.maps_url)}" target="_blank" rel="noopener" class="badge bg-danger-subtle text-danger text-decoration-none ms-1" title="Buka lokasi rumah di Google Maps"><i class="bi bi-geo-alt-fill me-1"></i>Peta</a>`
                    : '';
                const waBtn = ds.wa_url
                    ? `<a href="${escapeHtml(ds.wa_url)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success rounded-pill px-2 me-1" title="Hubungi via WhatsApp (${escapeHtml(ds.no_hp || '')})"><i class="bi bi-whatsapp me-1"></i>WA</a>`
                    : `<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2 me-1" disabled title="Nomor HP/WhatsApp belum tersedia di Dapodik"><i class="bi bi-whatsapp"></i></button>`;
                return `
                <tr>
                    <td>
                        <strong>${escapeHtml(ds.nama_siswa)}</strong>
                        <div class="small text-muted">NIS: ${escapeHtml(ds.nis || '-')}</div>
                    </td>
                    <td>
                        <div>${escapeHtml(ds.nama_kelas || '-')}</div>
                        <small class="text-muted">${escapeHtml(ds.nama_jurusan || '-')}</small>
                    </td>
                    <td class="small text-muted" style="max-width:300px;">
                        ${ds.alamat ? escapeHtml(ds.alamat) : '<span class="fst-italic">Belum ada alamat Dapodik</span>'}${mapsBtn}
                    </td>
                    <td class="text-nowrap small">
                        <span class="badge bg-success-subtle text-success">H:${ds.hadir}</span>
                        <span class="badge bg-info-subtle text-info">I:${ds.izin}</span>
                        <span class="badge bg-warning-subtle text-warning">S:${ds.sakit}</span>
                        <span class="badge bg-danger-subtle text-danger">A:${ds.alfa}</span>
                    </td>
                    <td class="text-center fw-bold ${pctCls}">${pct}%</td>
                    <td class="text-center text-nowrap">
                        ${waBtn}
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-3" onclick="openDetailSiswaBk(${ds.id_siswa})">
                            <i class="bi bi-card-list me-1"></i>Detail
                        </button>
                    </td>
                </tr>`;
            }).join('');
        })
        .catch(() => {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger py-4">Gagal memuat pencarian siswa.</td></tr>';
        });
}

function openTindakLanjutModal(btn) {
    try {
        const d = JSON.parse(btn.getAttribute('data-saran') || '{}');
        document.getElementById('tl_id_saran').value = d.id_saran || '';
        document.getElementById('tl_pengirim').textContent = d.pengirim || '-';
        const mapelWrap = document.getElementById('tl_mapel_wrap');
        if (d.mapel) {
            document.getElementById('tl_mapel').textContent = d.mapel;
            mapelWrap.style.display = 'block';
        } else {
            mapelWrap.style.display = 'none';
        }
        document.getElementById('tl_saran_preview').textContent = d.saran ? d.saran : '(Siswa hanya mengirimkan skor survei tanpa pesan teks)';
        document.getElementById('tl_status').value = d.status === 'baru' ? 'ditindaklanjuti' : (d.status || 'ditindaklanjuti');
        document.getElementById('tl_catatan').value = '';

        const threadBox = document.getElementById('tl_thread_box');
        if (threadBox) {
            threadBox.innerHTML = '<div class="text-center text-muted small py-2"><span class="spinner-border spinner-border-sm text-success me-1"></span>Memuat percakapan...</div>';
            fetch('ajax_bk_dashboard.php?action=get_saran_thread&id_saran=' + encodeURIComponent(d.id_saran || 0), { credentials: 'same-origin' })
                .then(r => r.json())
                .then(res => {
                    const msgs = (res && Array.isArray(res.messages)) ? res.messages : [];
                    if (!msgs.length) {
                        threadBox.innerHTML = '<div class="text-center text-muted small py-2 fst-italic">Belum ada riwayat percakapan.</div>';
                        return;
                    }
                    threadBox.innerHTML = msgs.map(m => {
                        const isSiswa = m.pengirim === 'siswa';
                        const isSis   = m.pengirim === 'sistem';
                        const cls = isSiswa ? 'bg-primary-subtle text-primary-emphasis border-primary-subtle'
                                  : (isSis ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle'
                                           : 'bg-success-subtle text-success-emphasis border-success-subtle');
                        const ico = isSiswa ? 'bi-person-fill' : (isSis ? 'bi-robot' : 'bi-reply-fill');
                        return '<div class="p-2 rounded-3 border mb-2 small ' + cls + '">' +
                            '<div class="d-flex justify-content-between align-items-center mb-1" style="font-size:0.74rem;">' +
                                '<strong><i class="bi ' + ico + ' me-1"></i>' + escapeHtml(m.nama_pengirim || m.pengirim) + '</strong>' +
                                '<span class="opacity-75">' + escapeHtml(m.created_at || '') + '</span>' +
                            '</div>' +
                            '<div style="white-space:pre-line;">' + escapeHtml(m.pesan || '') + '</div>' +
                        '</div>';
                    }).join('');
                    threadBox.scrollTop = threadBox.scrollHeight;
                })
                .catch(() => {
                    threadBox.innerHTML = '<div class="text-center text-danger small py-2">Gagal memuat riwayat percakapan.</div>';
                });
        }

        bootstrap.Modal.getOrCreateInstance(document.getElementById('tindakLanjutSaranModal')).show();
    } catch (e) {
        alert('Gagal membuka form respon saran.');
    }
}

function filterTabelSaran() {
    const st  = (document.getElementById('filterStatusSaran')?.value || '').trim();
    const urg = (document.getElementById('filterUrgensiSaran')?.value || '').trim();
    const q   = (document.getElementById('filterCariSaran')?.value || '').trim().toLowerCase();
    const tbl = document.getElementById('tabelKotakSaran');
    if (!tbl) return;
    tbl.querySelectorAll('tbody tr').forEach(tr => {
        const okSt  = !st  || tr.dataset.status === st;
        const okUrg = !urg || tr.dataset.urgensi === urg;
        const okQ   = !q   || tr.textContent.toLowerCase().includes(q);
        tr.classList.toggle('d-none', !(okSt && okUrg && okQ));
    });
}

// =========================================================================
// SPA MODULAR CONTROLLER UNTUK DASHBOARD BK / BP
// =========================================================================
function bindBkAlamatEvents() {
    const filterKelas   = document.getElementById('filterKelasDir');
    const filterPeriode = document.getElementById('filterPeriodeDir');
    const cariInput     = document.getElementById('cariSiswaDir');

    if (filterKelas && !filterKelas.dataset.bkBound) {
        filterKelas.dataset.bkBound = '1';
        filterKelas.addEventListener('change', () => cariDirektoriSiswa(1));
    }
    if (filterPeriode && !filterPeriode.dataset.bkBound) {
        filterPeriode.dataset.bkBound = '1';
        filterPeriode.addEventListener('change', () => cariDirektoriSiswa(1));
    }
    if (cariInput && !cariInput.dataset.bkBound) {
        cariInput.dataset.bkBound = '1';
        cariInput.addEventListener('input', function () {
            clearTimeout(dirSearchTimer);
            dirSearchTimer = setTimeout(() => cariDirektoriSiswa(1), 350);
        });
        cariInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(dirSearchTimer);
                cariDirektoriSiswa(1);
            }
        });
    }
    if (typeof cariDirektoriSiswa === 'function') {
        cariDirektoriSiswa(1);
    }
}

let bkEwsCurrentPage = 1;

function filterTabelEws(page) {
    if (typeof page === 'number' && page >= 1) {
        bkEwsCurrentPage = page;
    } else if (page && typeof page === 'object') {
        bkEwsCurrentPage = 1;
    }

    const lvl     = (document.getElementById('ewsFilterLevel')?.value || '').trim();
    const fokus   = (document.getElementById('ewsFilterFokus')?.value || '').trim();
    const kelas   = (document.getElementById('ewsFilterKelas')?.value || '').trim();
    const q       = (document.getElementById('ewsSearchInput')?.value || '').trim().toLowerCase();
    const perPage = parseInt(document.getElementById('ewsPerPage')?.value || '10', 10) || 0;
    const tbl     = document.getElementById('tabelBkEws');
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
    if (bkEwsCurrentPage > totalPages) bkEwsCurrentPage = totalPages;
    if (bkEwsCurrentPage < 1) bkEwsCurrentPage = 1;

    const startIdx = (perPage > 0) ? (bkEwsCurrentPage - 1) * perPage : 0;
    const endIdx   = (perPage > 0) ? Math.min(total, startIdx + perPage) : total;

    matched.forEach((tr, idx) => {
        tr.classList.toggle('d-none', !(idx >= startIdx && idx < endIdx));
    });

    const cntEl  = document.getElementById('ewsVisibleCount');
    const infoEl = document.getElementById('ewsPageInfo');
    const btnsEl = document.getElementById('ewsPageBtns');
    const barEl  = document.getElementById('ewsPaginationBar');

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
            let html = '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" ' + (bkEwsCurrentPage <= 1 ? 'disabled' : '') + ' onclick="filterTabelEws(' + (bkEwsCurrentPage - 1) + ')">&laquo; Prev</button>';
            const maxVisible = 5;
            let pStart = Math.max(1, bkEwsCurrentPage - 2);
            let pEnd   = Math.min(totalPages, pStart + maxVisible - 1);
            if (pEnd - pStart + 1 < maxVisible) pStart = Math.max(1, pEnd - maxVisible + 1);

            if (pStart > 1) {
                html += '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" onclick="filterTabelEws(1)">1</button>';
                if (pStart > 2) html += '<span class="px-1 text-muted small">&hellip;</span>';
            }
            for (let p = pStart; p <= pEnd; p++) {
                const act = (p === bkEwsCurrentPage) ? 'btn-success text-white fw-bold' : 'btn-outline-secondary';
                html += '<button type="button" class="btn btn-sm ' + act + ' rounded-pill px-2" onclick="filterTabelEws(' + p + ')">' + p + '</button>';
            }
            if (pEnd < totalPages) {
                if (pEnd < totalPages - 1) html += '<span class="px-1 text-muted small">&hellip;</span>';
                html += '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" onclick="filterTabelEws(' + totalPages + ')">' + totalPages + '</button>';
            }
            html += '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2" ' + (bkEwsCurrentPage >= totalPages ? 'disabled' : '') + ' onclick="filterTabelEws(' + (bkEwsCurrentPage + 1) + ')">Next &raquo;</button>';
            btnsEl.innerHTML = html;
        }
    }
}

function trainBkEwsModel(btn) {
    if (!confirm('Latih ulang model ML EWS menggunakan data historis absensi, poin, dan konseling sekolah saat ini?')) return;
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Melatih Model...';
    }
    fetch('ajax_bk_dashboard.php?action=train_ews_model', { method: 'POST', credentials: 'same-origin' })
        .then(r => r.json())
        .then(res => {
            alert((res && res.message) || 'Training selesai.');
            if (res && res.status === 'success') {
                window.loadBkTab('ews', true);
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

const _bkEwsChartMap = {};

function renderBkEwsWeeklyChart(canvasId, payloadId) {
    const canvas = document.getElementById(canvasId);
    const payloadEl = document.getElementById(payloadId);
    if (!canvas || !payloadEl || typeof Chart === 'undefined') return;

    let rows = [];
    try { rows = JSON.parse(payloadEl.textContent || '[]'); } catch (e) { return; }
    if (!Array.isArray(rows) || rows.length === 0) return;

    if (_bkEwsChartMap[canvasId]) {
        try { _bkEwsChartMap[canvasId].destroy(); } catch (e) {}
        delete _bkEwsChartMap[canvasId];
    }

    const labels = rows.map(r => r.label || r.short_label || r.week_key);
    _bkEwsChartMap[canvasId] = new Chart(canvas, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Risiko Tinggi (Kritis ≥70%)',
                    data: rows.map(r => Number(r.risiko_tinggi || 0)),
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
                    data: rows.map(r => Number(r.risiko_sedang || 0)),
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
                    data: rows.map(r => Number(r.anomali_count || 0)),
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

function bindBkEwsEvents() {
    renderBkEwsWeeklyChart('bkEwsWeeklyChart', 'bkEwsWeeklyPayload');
    ['ewsFilterLevel', 'ewsFilterFokus', 'ewsFilterKelas', 'ewsPerPage'].forEach(id => {
        const el = document.getElementById(id);
        if (el && !el.dataset.bkBound) {
            el.dataset.bkBound = '1';
            el.addEventListener('change', () => filterTabelEws(1));
        }
    });
    const fQ = document.getElementById('ewsSearchInput');
    if (fQ && !fQ.dataset.bkBound) {
        fQ.dataset.bkBound = '1';
        fQ.addEventListener('input', () => filterTabelEws(1));
    }
    filterTabelEws(1);
}

function bindBkSaranEvents() {
    const fSt  = document.getElementById('filterStatusSaran');
    const fUrg = document.getElementById('filterUrgensiSaran');
    const fQ   = document.getElementById('filterCariSaran');
    if (fSt && !fSt.dataset.bkBound) {
        fSt.dataset.bkBound = '1';
        fSt.addEventListener('change', filterTabelSaran);
    }
    if (fUrg && !fUrg.dataset.bkBound) {
        fUrg.dataset.bkBound = '1';
        fUrg.addEventListener('change', filterTabelSaran);
    }
    if (fQ && !fQ.dataset.bkBound) {
        fQ.dataset.bkBound = '1';
        fQ.addEventListener('input', filterTabelSaran);
    }
}

let _bkActiveAbort = null;
window.loadBkTab = function (tabName, forceRefresh, extraParams) {
    const pane = document.getElementById('tab-' + tabName);
    if (!pane) return;
    if (!forceRefresh && pane.dataset.loaded === '1') return;

    if (_bkActiveAbort) {
        try { _bkActiveAbort.abort(); } catch (e) {}
    }
    _bkActiveAbort = new AbortController();

    pane.innerHTML =
        '<div class="bk-spa-loading">' +
            '<div class="spinner-border text-success mb-2" role="status"></div>' +
            '<div class="fw-semibold text-dark small">Memuat modul ' + tabName + '...</div>' +
        '</div>';

    const params = new URLSearchParams(Object.assign({ action: 'load_tab', tab: tabName }, extraParams || {}));
    fetch('ajax_bk_dashboard.php?' + params.toString(), {
        credentials: 'same-origin',
        signal: _bkActiveAbort.signal
    })
        .then(r => r.json())
        .then(res => {
            if (!res || res.status !== 'success') {
                pane.innerHTML = '<div class="alert alert-danger rounded-4 small">' + ((res && res.message) || 'Gagal memuat tab.') + '</div>';
                return;
            }
            pane.innerHTML = res.html || '';
            pane.dataset.loaded = '1';
            if (tabName === 'ews')   bindBkEwsEvents();
            if (tabName === 'saran') bindBkSaranEvents();
        })
        .catch(err => {
            if (err && err.name === 'AbortError') return;
            pane.innerHTML = '<div class="alert alert-danger rounded-4 small">Terjadi kesalahan jaringan. <button type="button" class="btn btn-sm btn-outline-danger rounded-pill ms-2" onclick="loadBkTab(\'' + tabName + '\', true)">Coba Lagi</button></div>';
        });
};

document.addEventListener('DOMContentLoaded', function () {
    // Render grafik resume mingguan EWS di Beranda (Ringkasan)
    renderBkEwsWeeklyChart('bkRingkasanEwsChart', 'bkRingkasanEwsPayload');

    // Lazy-load tab saat diklik (Bootstrap tab event)
    document.querySelectorAll('[data-bs-toggle="tab"][data-bk-tab]').forEach(btn => {
        btn.addEventListener('shown.bs.tab', function () {
            const t = this.getAttribute('data-bk-tab');
            if (t) window.loadBkTab(t, false);
        });
    });

    // Buka tab otomatis bila dibuka dari link index.php#saran atau index.php#ews
    if (window.location.hash === '#saran' && typeof activateBkTab === 'function') {
        activateBkTab('tab-saran-btn');
    } else if (window.location.hash === '#ews' && typeof activateBkTab === 'function') {
        activateBkTab('tab-ews-btn');
    }

    // Tombol refresh tab aktif
    const btnRef = document.getElementById('btnRefreshBkTab');
    if (btnRef) {
        btnRef.addEventListener('click', function () {
            const act = document.querySelector('[data-bs-toggle="tab"][data-bk-tab].active');
            const t = act ? act.getAttribute('data-bk-tab') : 'ringkasan';
            window.loadBkTab(t, true);
        });
    }

    // Bind event jika tab ews/saran sudah ter-render SSR
    const paneEws = document.getElementById('tab-ews');
    if (paneEws && paneEws.dataset.loaded === '1') bindBkEwsEvents();
    const paneSaran = document.getElementById('tab-saran');
    if (paneSaran && paneSaran.dataset.loaded === '1') bindBkSaranEvents();

    // Form Tindak Lanjut Kotak Saran (update via AJAX & refresh tab-saran tanpa reload penuh)
    const formTl = document.getElementById('formTindakLanjutSaran');
    if (formTl) {
        formTl.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData(this);
            fd.append('action', 'update_saran');
            const btn = this.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';

            fetch('ajax_bk_dashboard.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    alert(res.message || 'Selesai.');
                    if (res.status === 'success') {
                        const modalEl = document.getElementById('tindakLanjutSaranModal');
                        if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                        window.loadBkTab('saran', true);
                    }
                })
                .catch(() => alert('Gagal menyimpan tindak lanjut.'))
                .finally(() => {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-send-fill me-1"></i>Kirim Respon ke Siswa';
                });
        });
    }
});