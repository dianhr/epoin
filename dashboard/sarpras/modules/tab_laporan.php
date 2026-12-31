<?php
// Modul 8: Laporan & Analisis Prioritas Perbaikan (Siap Cetak)
$rekap_dana = [];
if ($r = @$conn->query("
    SELECT sumber_dana, COUNT(*) AS jml_item, COALESCE(SUM(jumlah),0) AS jml_unit,
           COALESCE(SUM(jumlah * harga_satuan),0) AS total_nilai
    FROM sarpras_inventaris WHERE status_aset = 'Aktif'
    GROUP BY sumber_dana ORDER BY total_nilai DESC
")) {
    while ($w = $r->fetch_assoc()) $rekap_dana[] = $w;
}

$rekap_ruang = [];
if ($r = @$conn->query("
    SELECT COALESCE(r.nama_ruang, 'Belum Ditempatkan') AS nama_ruang, COALESCE(r.kategori, '-') AS kategori,
           COALESCE(SUM(CASE WHEN i.kondisi='Baik' THEN i.jumlah ELSE 0 END),0) AS baik,
           COALESCE(SUM(CASE WHEN i.kondisi='Rusak Ringan' THEN i.jumlah ELSE 0 END),0) AS rr,
           COALESCE(SUM(CASE WHEN i.kondisi='Rusak Berat' THEN i.jumlah ELSE 0 END),0) AS rb,
           COALESCE(SUM(CASE WHEN i.kondisi IN ('Rusak Ringan','Rusak Berat') THEN i.jumlah ELSE 0 END),0) AS rusak_total,
           COALESCE(SUM(i.jumlah),0) AS total
    FROM sarpras_inventaris i
    LEFT JOIN sarpras_ruangan r ON r.id = i.id_ruangan
    WHERE i.status_aset = 'Aktif'
    GROUP BY i.id_ruangan, r.nama_ruang, r.kategori
    ORDER BY rusak_total DESC, total DESC
")) {
    while ($w = $r->fetch_assoc()) $rekap_ruang[] = $w;
}

$top_rusak = [];
if ($r = @$conn->query("
    SELECT COALESCE(NULLIF(nama_barang_manual,''), 'Fasilitas') AS item, COUNT(*) AS frekuensi,
           COALESCE(SUM(biaya_perbaikan),0) AS total_biaya
    FROM sarpras_kerusakan
    GROUP BY item
    ORDER BY frekuensi DESC, total_biaya DESC
    LIMIT 10
")) {
    while ($w = $r->fetch_assoc()) $top_rusak[] = $w;
}
?>
<div class="d-flex flex-column gap-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 sp-no-print">
        <div>
            <h5 class="fw-bold mb-0"><i class="bi bi-file-earmark-bar-graph-fill text-primary me-2"></i>Laporan &amp; Analisis Prioritas Sarpras</h5>
            <div class="small text-muted">Rekap kondisi aset per ruangan, sumber dana, dan fasilitas paling sering rusak.</div>
        </div>
        <button type="button" class="btn btn-sm btn-primary rounded-pill px-4 fw-semibold" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>Cetak Laporan
        </button>
    </div>

    <!-- Rekap per Sumber Dana -->
    <div class="sp-card">
        <div class="p-3 bg-light border-bottom fw-bold text-dark"><i class="bi bi-cash-stack text-success me-1"></i>Rekap Aset Aktif per Sumber Dana</div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light text-uppercase text-muted">
                    <tr><th>Sumber Dana</th><th class="text-center">Jenis Aset</th><th class="text-center">Total Unit</th><th class="text-end">Estimasi Total Nilai</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($rekap_dana)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada data aset.</td></tr>
                    <?php else: foreach ($rekap_dana as $rd): ?>
                        <tr>
                            <td class="fw-bold"><?= htmlspecialchars($rd['sumber_dana']) ?></td>
                            <td class="text-center"><?= (int)$rd['jml_item'] ?></td>
                            <td class="text-center fw-bold"><?= number_format((int)$rd['jml_unit']) ?></td>
                            <td class="text-end fw-bold text-success"><?= sarpras_fmt_rp($rd['total_nilai']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Rekap Kondisi per Ruangan (Prioritas Perbaikan) -->
    <div class="sp-card">
        <div class="p-3 bg-light border-bottom fw-bold text-dark"><i class="bi bi-building-exclamation text-warning me-1"></i>Rekap Kondisi Aset per Ruangan / Bengkel</div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light text-uppercase text-muted">
                    <tr><th>Ruangan / Bengkel</th><th>Kategori</th><th class="text-center">Baik</th><th class="text-center">Rusak Ringan</th><th class="text-center">Rusak Berat</th><th class="text-center">Total</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($rekap_ruang)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data aset di ruangan.</td></tr>
                    <?php else: foreach ($rekap_ruang as $rr): ?>
                        <tr>
                            <td class="fw-bold"><?= htmlspecialchars($rr['nama_ruang']) ?></td>
                            <td><?= htmlspecialchars($rr['kategori']) ?></td>
                            <td class="text-center"><span class="badge bg-success-subtle text-success"><?= (int)$rr['baik'] ?></span></td>
                            <td class="text-center"><span class="badge bg-warning-subtle text-warning-emphasis"><?= (int)$rr['rr'] ?></span></td>
                            <td class="text-center"><span class="badge bg-danger-subtle text-danger"><?= (int)$rr['rb'] ?></span></td>
                            <td class="text-center fw-bold"><?= (int)$rr['total'] ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Fasilitas Paling Sering Dilaporkan Rusak -->
    <div class="sp-card">
        <div class="p-3 bg-light border-bottom fw-bold text-dark"><i class="bi bi-graph-up-arrow text-danger me-1"></i>Analisis Fasilitas / Alat Paling Sering Dilaporkan Rusak</div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light text-uppercase text-muted">
                    <tr><th>Nama Fasilitas / Alat</th><th class="text-center">Frekuensi Laporan</th><th class="text-end">Total Biaya Perbaikan</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($top_rusak)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">Belum ada riwayat laporan kerusakan.</td></tr>
                    <?php else: foreach ($top_rusak as $tr): ?>
                        <tr>
                            <td class="fw-bold"><?= htmlspecialchars($tr['item']) ?></td>
                            <td class="text-center"><span class="badge bg-danger rounded-pill"><?= (int)$tr['frekuensi'] ?>x</span></td>
                            <td class="text-end fw-semibold"><?= sarpras_fmt_rp($tr['total_biaya']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
