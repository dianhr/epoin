<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Koneksi database tidak tersedia. Pastikan path config/koneksi.php benar dan variabel $conn dibuat di sana.');
}

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

$err = '';

// Return pengembalian
if (isset($_GET['id']) && (int)$_GET['id'] > 0) {
    $id_pinjam = (int)$_GET['id'];

    // Update status peminjaman -> dikembalikan
    $stmt = $conn->prepare('UPDATE peminjaman SET status = ? WHERE id_pinjam = ?');
    $status = 'dikembalikan';
    $stmt->bind_param('si', $status, $id_pinjam);

    if ($stmt->execute()) {
        header('Location: index.php?ok=1');
        exit;
    } else {
        $err = 'Gagal mengubah status pengembalian: ' . $conn->error;
    }

    $stmt->close();
}

// Ambil daftar peminjaman yang masih dipinjam
$items = [];
try {
    $sql = "
        SELECT p.id_pinjam, p.id_siswa, p.id_pustakawan, p.tanggal_pinjam, p.tanggal_kembali, p.status,
               s.nama_siswa, pk.nama AS nama_pustakawan
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN pustakawan pk ON pk.id_pustakawan = p.id_pustakawan
        WHERE p.status = 'dipinjam'
        ORDER BY p.id_pinjam DESC
    ";
    $res = $conn->query($sql);

    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $items[] = $row;
        }
    } else {
        $err = 'Query gagal: ' . $conn->error;
    }
} catch (Throwable $e) {
    $err = $e->getMessage();
}

function h($v){
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
require_once __DIR__ . '/../_layout.php';
perpus_render_layout_start('Pengembalian Buku', 'pengembalian', '../');
?>

    <?php if (!empty($_GET['ok'])): ?>
        <div class="alert alert-success rounded-3">Status pengembalian berhasil diperbarui.</div>
    <?php endif; ?>

    <?php if($err): ?>
        <div class="alert alert-warning rounded-3"><?= h($err) ?></div>
    <?php endif; ?>

    <div class="perpus-card">
        <div class="perpus-card-header">
            <h5><i class="bi bi-journal-check text-warning me-2"></i>Daftar Peminjaman Aktif (Dipinjam)</h5>
            <a href="../peminjaman/index.php" class="btn btn-outline-primary btn-sm px-3"><i class="bi bi-journal-arrow-up me-1"></i>Kelola Peminjaman</a>
        </div>

        <div class="table-responsive">
            <table class="table perpus-table align-middle">
                <thead>
                    <tr>
                        <th style="width:60px">No</th>
                        <th>ID Pinjam</th>
                        <th>Siswa</th>
                        <th>Pustakawan</th>
                        <th>Tanggal Pinjam</th>
                        <th>Tanggal Kembali</th>
                        <th>Status</th>
                        <th style="width:190px">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada buku yang sedang dipinjam.</td></tr>
                    <?php else: ?>
                        <?php $no=1; foreach($items as $it): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td class="fw-semibold text-muted">#<?= h($it['id_pinjam']) ?></td>
                                <td class="fw-semibold"><?= h($it['nama_siswa'] ?? $it['id_siswa']) ?></td>
                                <td><?= h($it['nama_pustakawan'] ?? $it['id_pustakawan']) ?></td>
                                <td><?= h($it['tanggal_pinjam']) ?></td>
                                <td><?= h($it['tanggal_kembali']) ?></td>
                                <td>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3">Dipinjam</span>
                                </td>
                                <td class="text-nowrap">
                                    <a class="btn btn-success btn-sm"
                                       href="index.php?id=<?= h($it['id_pinjam']) ?>"
                                       onclick="return confirm('Tandai pengembalian untuk ID pinjam ini?')">
                                        <i class="bi bi-check2-circle me-1"></i>Dikembalikan
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php perpus_render_layout_end(); ?>

