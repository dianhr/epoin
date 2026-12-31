<?php
require_once __DIR__ . '/api/bootstrap.php';

$id = (int)($_GET['id'] ?? 0);
$row = null;
if ($id > 0 && ($st = $conn->prepare("
    SELECT p.*, s.nama_siswa, s.nis, COALESCE(k.nama_kelas, '-') AS nama_kelas,
           b.kode_buku, b.judul AS judul_buku, b.pengarang, b.lokasi_rak,
           COALESCE(pt.nama, 'Pustakawan') AS nama_petugas
    FROM peminjaman p
    LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN buku b ON b.id_buku = p.id_buku
    LEFT JOIN pustakawan pt ON pt.id_pustakawan = p.id_pustakawan
    WHERE p.id_pinjam = ?
    LIMIT 1
"))) {
    $st->bind_param('i', $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
}
if (!$row) {
    die('Data peminjaman tidak ditemukan.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Peminjaman #<?= (int)$row['id_pinjam'] ?> — Perpustakaan SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Segoe UI', system-ui, sans-serif; }
        .receipt { max-width: 520px; margin: 24px auto; background: #fff; border-radius: 16px; padding: 28px; box-shadow: 0 10px 30px rgba(15,23,42,.08); }
        @media print { body { background: #fff; } .receipt { box-shadow: none; margin: 0; max-width: 100%; } .no-print { display: none !important; } }
    </style>
</head>
<body>
<div class="receipt">
    <div class="text-center border-bottom pb-3 mb-3">
        <div class="fw-bold fs-5 text-success">PERPUSTAKAAN SMKN 1 CIKAMPEK</div>
        <div class="small text-muted">Bukti Peminjaman Buku &bull; No. #<?= str_pad((string)$row['id_pinjam'], 5, '0', STR_PAD_LEFT) ?></div>
    </div>
    <table class="table table-sm table-borderless small mb-3">
        <tr><th class="text-muted" style="width:38%;">Nama Siswa</th><td class="fw-bold"><?= prp_h($row['nama_siswa'] ?: '-') ?></td></tr>
        <tr><th class="text-muted">NIS / Kelas</th><td><?= prp_h(($row['nis'] ?: '-') . ' / ' . ($row['nama_kelas'] ?: '-')) ?></td></tr>
        <tr><th class="text-muted">Kode / Judul Buku</th><td class="fw-bold"><?= prp_h(($row['kode_buku'] ? '[' . $row['kode_buku'] . '] ' : '') . ($row['judul_buku'] ?: '-')) ?></td></tr>
        <tr><th class="text-muted">Pengarang / Rak</th><td><?= prp_h(($row['pengarang'] ?: '-') . ' / Rak ' . ($row['lokasi_rak'] ?: '-')) ?></td></tr>
        <tr><th class="text-muted">Tanggal Pinjam</th><td><?= prp_h(date('d M Y', strtotime($row['tanggal_pinjam']))) ?></td></tr>
        <tr><th class="text-muted">Batas / Tgl Kembali</th><td class="fw-bold text-primary"><?= !empty($row['tanggal_kembali']) ? prp_h(date('d M Y', strtotime($row['tanggal_kembali']))) : '-' ?></td></tr>
        <tr><th class="text-muted">Status</th><td><span class="badge <?= $row['status'] === 'dikembalikan' ? 'bg-success' : 'bg-warning text-dark' ?>"><?= strtoupper(prp_h($row['status'])) ?></span></td></tr>
        <tr><th class="text-muted">Petugas</th><td><?= prp_h($row['nama_petugas']) ?></td></tr>
    </table>
    <div class="small text-muted border-top pt-2 mb-3">Harap kembalikan buku tepat waktu dalam kondisi baik.</div>
    <div class="d-flex gap-2 justify-content-center no-print">
        <button type="button" class="btn btn-success btn-sm rounded-pill px-4 fw-bold" onclick="window.print()">Cetak Bukti</button>
        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="window.close()">Tutup</button>
    </div>
</div>
</body>
</html>
