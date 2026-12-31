<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Koneksi database tidak tersedia. Pastikan path config/koneksi.php benar dan variabel $conn dibuat di sana.');
}

if (!isset($_SESSION['perpus_login'])) {
    header('Location: login.php');
    exit;
}

$id_pinjam = (int)($_GET['id_pinjam'] ?? ($_GET['id'] ?? 0));
if ($id_pinjam <= 0) {
    die('ID peminjaman tidak valid.');
}

function h($v){
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Ambil detail peminjaman. Struktur tabel bisa berbeda, maka ada fallback.
$data = null;
$err = '';

try {
    $sql = "
        SELECT 
            p.id_pinjam,
            p.tanggal_pinjam,
            p.tanggal_kembali,
            p.status,
            s.nama_siswa,
            s.nis,
            s.nisn,
            s.id_siswa,
            k.nama_kelas,
            pk.nama AS nama_pustakawan
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN pustakawan pk ON pk.id_pustakawan = p.id_pustakawan
        WHERE p.id_pinjam = ?
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new RuntimeException('Query detail peminjaman gagal dipersiapkan.');
    }
    $stmt->bind_param('i', $id_pinjam);
    $stmt->execute();
    $res = $stmt->get_result();
    $data = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$data) {
        throw new RuntimeException('Data peminjaman tidak ditemukan.');
    }
} catch (Throwable $e) {
    $err = $e->getMessage();

    try {
        $stmt = $conn->prepare('SELECT * FROM peminjaman WHERE id_pinjam = ? LIMIT 1');
        $stmt->bind_param('i', $id_pinjam);
        $stmt->execute();
        $res = $stmt->get_result();
        $data = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$data) {
            die('Data peminjaman tidak ditemukan.');
        }
    } catch (Throwable $e2) {
        die('Gagal mengambil data bukti cetak: ' . h($e2->getMessage()));
    }
}

// Nama/identitas untuk tampilan
$namaSiswa = $data['nama_siswa'] ?? $data['nama'] ?? $data['id_siswa'] ?? '-';
$nis = $data['nis'] ?? '';
$nisn = $data['nisn'] ?? '';
$kelas = $data['nama_kelas'] ?? '';
$namaPustakawan = $data['nama_pustakawan'] ?? '';

$tanggalPinjam = $data['tanggal_pinjam'] ?? '';
$tanggalKembali = $data['tanggal_kembali'] ?? '';
$status = $data['status'] ?? '';

// Footer cetak: tanggal hari ini
$dicetak = date('Y-m-d');

// Ambil buku yang dipinjam (jika tersedia di tabel buku relasi)
// Umumnya peminjaman hanya menyimpan id_siswa/id_pustakawan + tanggal/status, sementara buku bisa jadi relasi melalui id_buku.
$bukuDipinjam = [];
$judulBuku = '';
try {
    $sqlBuku = "
        SELECT b.judul
        FROM peminjaman p
        LEFT JOIN buku b ON b.id_buku = p.id_buku
        WHERE p.id_pinjam = ?
        LIMIT 1
    ";

    $stmtBuku = $conn->prepare($sqlBuku);
    if ($stmtBuku) {
        $stmtBuku->bind_param('i', $id_pinjam);
        $stmtBuku->execute();
        $resBuku = $stmtBuku->get_result();
        if ($resBuku) {
            $rowBuku = $resBuku->fetch_assoc();
            if ($rowBuku && !empty($rowBuku['judul'])) {
                $judulBuku = $rowBuku['judul'];
            }
        }
        $stmtBuku->close();
    }
} catch (Throwable $e3) {
    // ignore jika kolom id_buku tidak ada
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Kartu Pinjaman</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #fff; }
        .card { border: 1px solid #ddd; }
        .kb { font-weight: 700; }
        .line { height: 1px; background: #ddd; margin: 8px 0; }
        .small { font-size: 12px; }
        @page { margin: 12mm; }
        @media print {
            nav, .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<div class="no-print mb-3">
    <div class="d-flex gap-2 align-items-center">
        <button class="btn btn-secondary btn-sm" onclick="window.print()">Print</button>
        <a class="btn btn-outline-secondary btn-sm" href="index.php">Kembali</a>
    </div>
</div>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <div class="text-center mb-3">
                        <div class="kb" style="font-size:20px;">BUKTI KARTU PINJAMAN</div>
                        <div class="small text-muted">Perpustakaan</div>
                        <div class="line"></div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="small text-muted">ID Pinjam</div>
                            <div class="kb fs-5">#<?= h($data['id_pinjam'] ?? $id_pinjam) ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="small text-muted">Status</div>
                            <div class="kb fs-5"><?= h($status ?: '-') ?></div>
                        </div>

                        <div class="col-md-12">
                            <div class="small text-muted">Siswa</div>
                            <div class="kb fs-5"><?= h($namaSiswa) ?></div>
                            <div class="small">
                                <?php if($nis !== '' || $nisn !== ''): ?>
                                    NIS: <?= h($nis) ?> <?php if($nisn !== ''): ?> | NISN: <?= h($nisn) ?><?php endif; ?>
                                <?php endif; ?>
                                <?php if($kelas !== ''): ?>
                                    <div>Kelas: <?= h($kelas) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="small text-muted">Tanggal Pinjam</div>
                            <div class="kb fs-5"><?= h($tanggalPinjam) ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="small text-muted">Tanggal Kembali</div>
                            <div class="kb fs-5"><?= h($tanggalKembali ?: '-') ?></div>
                        </div>

                        <div class="col-md-12 mt-2">
                            <div class="small text-muted">Judul Buku</div>
                            <div class="kb fs-5"><?= h($judulBuku ?: '-') ?></div>
                        </div>

                        <div class="col-md-12 mt-2">
                            <div class="small text-muted">Pustakawan</div>
                            <div class="kb fs-5"><?= h($namaPustakawan ?: '-') ?></div>
                        </div>
                    </div>


                    <div class="mt-4">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="small text-muted">Diperiksa</div>
                                <div style="height:48px;"></div>
                                <div class="small">Tanggal: <?= h($dicetak) ?></div>
                            </div>
                            <div class="col-md-6">
                                <div class="small text-muted">Petugas</div>
                                <div style="height:48px;"></div>
                                <div class="small">(Tanda tangan)</div>
                            </div>
                        </div>
                    </div>

                    <?php if ($err): ?>
                        <div class="alert alert-warning small mt-3 mb-0">
                            Catatan: sebagian data tidak dapat dimuat lengkap. <?= h($err) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // auto print
    window.addEventListener('load', () => {
        setTimeout(() => window.print(), 300);
    });
</script>
</body>
</html>

