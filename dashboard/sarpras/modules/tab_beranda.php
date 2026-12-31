<?php
// Modul 1: Beranda (Ringkasan Eksekutif Sarpras)
$kpi = [
    'total_unit' => 0, 'total_jenis' => 0, 'baik' => 0, 'rusak_ringan' => 0, 'rusak_berat' => 0, 'nilai_aset' => 0,
    'ruangan' => 0, 'tiket_aktif' => 0, 'pinjam_aktif' => 0, 'pinjam_telat' => 0, 'bhp_tipis' => 0, 'usulan_pending' => 0,
];
if ($r = @$conn->query("
    SELECT COUNT(*) AS jenis, COALESCE(SUM(jumlah),0) AS unit,
           COALESCE(SUM(CASE WHEN kondisi='Baik' THEN jumlah ELSE 0 END),0) AS baik,
           COALESCE(SUM(CASE WHEN kondisi='Rusak Ringan' THEN jumlah ELSE 0 END),0) AS rr,
           COALESCE(SUM(CASE WHEN kondisi='Rusak Berat' THEN jumlah ELSE 0 END),0) AS rb,
           COALESCE(SUM(jumlah * harga_satuan),0) AS nilai
    FROM sarpras_inventaris WHERE status_aset = 'Aktif'
")) {
    if ($w = $r->fetch_assoc()) {
        $kpi['total_jenis'] = (int)$w['jenis'];
        $kpi['total_unit'] = (int)$w['unit'];
        $kpi['baik'] = (int)$w['baik'];
        $kpi['rusak_ringan'] = (int)$w['rr'];
        $kpi['rusak_berat'] = (int)$w['rb'];
        $kpi['nilai_aset'] = (float)$w['nilai'];
    }
}
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM sarpras_ruangan")) $kpi['ruangan'] = (int)($r->fetch_assoc()['c'] ?? 0);
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM sarpras_kerusakan WHERE status IN ('dilaporkan','dicek','perbaikan')")) $kpi['tiket_aktif'] = (int)($r->fetch_assoc()['c'] ?? 0);
if ($r = @$conn->query("SELECT COUNT(*) AS c, SUM(CASE WHEN batas_kembali < CURDATE() THEN 1 ELSE 0 END) AS telat FROM sarpras_peminjaman WHERE status = 'dipinjam'")) {
    if ($w = $r->fetch_assoc()) { $kpi['pinjam_aktif'] = (int)$w['c']; $kpi['pinjam_telat'] = (int)$w['telat']; }
}
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM sarpras_bhp WHERE stok <= stok_minimum")) $kpi['bhp_tipis'] = (int)($r->fetch_assoc()['c'] ?? 0);
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM sarpras_pengadaan WHERE status = 'diajukan'")) $kpi['usulan_pending'] = (int)($r->fetch_assoc()['c'] ?? 0);

$recent_tiket = [];
if ($r = @$conn->query("SELECT k.*, r.nama_ruang FROM sarpras_kerusakan k LEFT JOIN sarpras_ruangan r ON r.id = k.id_ruangan ORDER BY k.id DESC LIMIT 5")) {
    while ($w = $r->fetch_assoc()) $recent_tiket[] = $w;
}
$pctBaik = $kpi['total_unit'] > 0 ? round(($kpi['baik'] / $kpi['total_unit']) * 100, 1) : 100;
?>
<div class="d-flex flex-column gap-3">
    <!-- Hero -->
    <div class="rounded-4 p-4 text-white" style="background:linear-gradient(120deg,#0c4a6e 0%,#0284c7 60%,#0f766e 100%); box-shadow:0 10px 24px rgba(12,74,110,0.18);">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="small text-uppercase fw-bold opacity-75">Dashboard Wakasek Sarana &amp; Prasarana</div>
                <h4 class="fw-bold mb-1">Monitoring Aset, Bengkel, &amp; Fasilitas Sekolah</h4>
                <div class="small opacity-85">Kelayakan aset aktif saat ini: <strong><?= $pctBaik ?>% Baik</strong> &bull; Estimasi total nilai aset: <strong><?= sarpras_fmt_rp($kpi['nilai_aset']) ?></strong></div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-light text-primary fw-bold rounded-pill px-3" onclick="loadSarprasTab('inventaris')"><i class="bi bi-plus-circle me-1"></i>Kelola Aset</button>
                <button type="button" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3" onclick="loadSarprasTab('kerusakan')"><i class="bi bi-tools me-1"></i>Tiket Perbaikan</button>
            </div>
        </div>
    </div>

    <!-- 6 KPI Cards -->
    <div class="row g-3">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="sp-kpi" style="border-top:3px solid #0284c7;">
                <div class="small text-muted fw-semibold">Total Unit Aset</div>
                <div class="fs-3 fw-bold text-primary"><?= number_format($kpi['total_unit']) ?></div>
                <div class="small text-muted"><?= $kpi['total_jenis'] ?> jenis barang</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="sp-kpi" style="border-top:3px solid #16a34a;">
                <div class="small text-muted fw-semibold">Kondisi Baik</div>
                <div class="fs-3 fw-bold text-success"><?= number_format($kpi['baik']) ?></div>
                <div class="small text-muted">RR: <?= $kpi['rusak_ringan'] ?> &bull; RB: <?= $kpi['rusak_berat'] ?></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="sp-kpi" style="border-top:3px solid #0f766e;">
                <div class="small text-muted fw-semibold">Ruang &amp; Bengkel</div>
                <div class="fs-3 fw-bold" style="color:#0f766e;"><?= number_format($kpi['ruangan']) ?></div>
                <div class="small text-muted">Terdaftar di KIR</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="sp-kpi" style="border-top:3px solid #dc2626;">
                <div class="small text-muted fw-semibold">Tiket Kerusakan</div>
                <div class="fs-3 fw-bold text-danger"><?= number_format($kpi['tiket_aktif']) ?></div>
                <div class="small text-muted">Menunggu / Proses</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="sp-kpi" style="border-top:3px solid #d97706;">
                <div class="small text-muted fw-semibold">Sedang Dipinjam</div>
                <div class="fs-3 fw-bold text-warning"><?= number_format($kpi['pinjam_aktif']) ?></div>
                <div class="small <?= $kpi['pinjam_telat'] > 0 ? 'text-danger fw-bold' : 'text-muted' ?>"><?= $kpi['pinjam_telat'] ?> terlambat</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="sp-kpi" style="border-top:3px solid #7c3aed;">
                <div class="small text-muted fw-semibold">Pengadaan &amp; BHP</div>
                <div class="fs-3 fw-bold" style="color:#7c3aed;"><?= number_format($kpi['usulan_pending']) ?></div>
                <div class="small text-muted">BHP menipis: <strong><?= $kpi['bhp_tipis'] ?></strong></div>
            </div>
        </div>
    </div>

    <!-- Laporan Kerusakan Terbaru -->
    <div class="sp-card">
        <div class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark"><i class="bi bi-exclamation-triangle-fill text-danger me-1"></i>Laporan Kerusakan Terbaru (Guru &amp; Sarpras)</span>
            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="loadSarprasTab('kerusakan')">Lihat Semua</button>
        </div>
        <div class="p-3">
            <?php if (empty($recent_tiket)): ?>
                <div class="text-center text-muted py-4 small">Belum ada laporan kerusakan fasilitas.</div>
            <?php else: ?>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($recent_tiket as $tk):
                        $stC = $tk['status'] === 'selesai' ? 'success' : ($tk['status'] === 'perbaikan' ? 'primary' : ($tk['status'] === 'dicek' ? 'info' : 'danger'));
                    ?>
                    <div class="border rounded-3 p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                <span class="badge bg-dark-subtle text-dark"><?= htmlspecialchars($tk['kode_tiket']) ?></span>
                                <span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars($tk['nama_ruang'] ?: ($tk['nama_lokasi'] ?: '-')) ?></span>
                                <span class="badge text-bg-<?= $stC ?>"><?= ucfirst($tk['status']) ?></span>
                            </div>
                            <div class="fw-bold small text-dark"><?= htmlspecialchars($tk['nama_barang_manual'] ?: 'Fasilitas') ?> &mdash; <?= htmlspecialchars(mb_substr($tk['deskripsi'], 0, 90, 'UTF-8')) ?></div>
                            <div class="small text-muted">Pelapor: <?= htmlspecialchars($tk['pelapor_nama']) ?> &bull; <?= htmlspecialchars(date('d M Y', strtotime($tk['tanggal_lapor']))) ?></div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="loadSarprasTab('kerusakan')">Tindak Lanjuti</button>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
