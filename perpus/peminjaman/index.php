<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

// fallback jika config/koneksi.php tidak menyediakan $conn
if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Koneksi database tidak tersedia. Pastikan path config/koneksi.php benar dan variabel $conn dibuat di sana.');
}

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

// NOTE: Struktur tabel peminjaman tidak ada di repo yang terbaca saat ini.
// File ini dibuat sebagai kerangka agar menu tidak error.

$table = 'peminjaman';
$idField = 'id_pinjam';

$items = [];
$err = '';

// Ambil langsung data peminjaman.
// Jika tabel/kolom belum sesuai, error akan ditampilkan agar tidak false-negative.
try {
    // Ambil data peminjaman.
    // Jika tb_siswa memiliki kolom kelas/nama_siswa, maka tabel bisa menampilkan nama & kelas.
    // Jika struktur berbeda, query join bisa gagal, maka kita fallback ke SELECT tanpa JOIN.
    $sql = "
        SELECT 
            p.id_pinjam,
            p.id_siswa,
            s.nama_siswa,
            k.nama_kelas,
            pk.nama AS nama_pustakawan,
            p.tanggal_pinjam,
            p.tanggal_kembali,
            p.status,
            b.judul AS judul_buku
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN pustakawan pk ON pk.id_pustakawan = p.id_pustakawan
        LEFT JOIN buku b ON b.id_buku = p.id_buku
        ORDER BY p.{$idField} DESC
    ";

    $stmt2 = $conn->prepare($sql);
    if ($stmt2 === false) {
        throw new RuntimeException('Query daftar peminjaman gagal dipersiapkan (mungkin kolom tb_siswa tidak cocok).');
    }

    $stmt2->execute();
    $r2 = $stmt2->get_result();
    while ($row = $r2->fetch_assoc()) {
        $items[] = $row;
    }
    $stmt2->close();
} catch (Throwable $e) {
    // fallback query tanpa join
    try {
        $items = [];
        $sql2 = "SELECT * FROM peminjaman ORDER BY {$idField} DESC";
        $stmt2 = $conn->prepare($sql2);
        $stmt2->execute();
        $r2 = $stmt2->get_result();
        while ($row = $r2->fetch_assoc()) {
            $items[] = $row;
        }
        $stmt2->close();
        $err = 'Relasi tb_siswa tidak dapat digunakan (fallback). Detail: ' . $e->getMessage();
    } catch (Throwable $e2) {
        $err = $e2->getMessage();
    }
}

function h($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
require_once __DIR__ . '/../_layout.php';
$extraHead = '<style>.aksi-cell{white-space:nowrap;}.aksi-cell .btn{flex:0 0 auto;}@media print{.btn,.d-flex.gap-2,a.btn{display:none!important;}}</style>';
perpus_render_layout_start('Kelola Peminjaman', 'peminjaman', '../', $extraHead);
?>

    <?php if(!empty($_GET['ok'])): ?>
        <div class="alert alert-success rounded-3">Peminjaman berhasil ditambahkan.</div>
    <?php endif; ?>

    <?php if($err): ?>
        <div class="alert alert-warning rounded-3">Perlu penyesuaian: <?= h($err) ?></div>
    <?php endif; ?>

    <?php if(!empty($items) && isset($items[0]['id_siswa']) && !isset($items[0]['nama_siswa'])): ?>
        <div class="alert alert-info rounded-3">Catatan: kolom nama_siswa belum tersedia, tabel masih menampilkan id.</div>
    <?php endif; ?>

    <div class="perpus-card">
        <div class="perpus-card-header">
            <h5><i class="bi bi-journal-arrow-up text-success me-2"></i>Daftar Peminjaman</h5>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
                <a href="tambah.php" class="btn btn-primary btn-sm px-3"><i class="bi bi-plus-lg me-1"></i>Tambah Peminjaman</a>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table perpus-table align-middle">
                <thead>
                <tr>
                    <th style="width:60px">No</th>
                    <?php if (!empty($items)): ?>
                        <?php foreach (array_keys($items[0]) as $col): ?>
                            <?php if ($col === $idField || $col === 'id_siswa') continue; ?>
                            <?php if ($col === 'id_pinjam') continue; ?>
                            <th><?= h(str_replace('_', ' ', $col)) ?></th>
                        <?php endforeach; ?>
                        <th style="width:280px">Aksi</th>
                    <?php else: ?>
                        <th>Data</th>
                    <?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($items)): ?>
                    <tr><td colspan="2" class="text-center text-muted py-4">Tidak ada data peminjaman</td></tr>
                <?php else: ?>
                    <?php $no=1; foreach($items as $it): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <?php foreach ($it as $k => $v): ?>
                                <?php if ($k === $idField || $k === 'id_siswa' || $k === 'id_pinjam') continue; ?>
                                <td><?= h($v) ?></td>
                            <?php endforeach; ?>

                            <td>
                                <?php
                                    $idPinjamRow = $it[$idField] ?? '';
                                    $namaRow = $it['nama_siswa'] ?? ($it['nama'] ?? $it['id_siswa'] ?? '');
                                    $kelasRow = $it['nama_kelas'] ?? '';
                                    $tanggalPinjamRow = $it['tanggal_pinjam'] ?? '';
                                    $judulBukuRow = $it['judul_buku'] ?? ($it['judul'] ?? ($it['nama_buku'] ?? ''));
                                    if ($judulBukuRow === null || $judulBukuRow === '') { $judulBukuRow = '-'; }
                                ?>

                                <div class="aksi-cell d-flex gap-1 flex-nowrap align-items-center">
                                    <a class="btn btn-success btn-sm" href="print_bukti.php?id_pinjam=<?= h($idPinjamRow) ?>" target="_blank"><i class="bi bi-printer me-1"></i>Bukti</a>
                                    <button type="button" class="btn btn-info btn-sm text-white"
                                            onclick="alert('FORM DETAIL PEMINJAMAN\n\nNama: <?= addslashes(h($namaRow)) ?>\nKelas: <?= addslashes(h($kelasRow)) ?>\nTanggal Pinjam: <?= addslashes(h($tanggalPinjamRow)) ?>\nJudul Buku: <?= addslashes(h($judulBukuRow)) ?>');">
                                        Detail
                                    </button>
                                    <a class="btn btn-warning btn-sm" href="edit.php?id=<?= h($idPinjamRow) ?>">Edit</a>
                                    <a class="btn btn-danger btn-sm" href="hapus.php?id=<?= h($idPinjamRow) ?>" onclick="return confirm('Yakin hapus?')"><i class="bi bi-trash"></i></a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php perpus_render_layout_end(); ?>

