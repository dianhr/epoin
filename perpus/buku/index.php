<?php
session_start();
include __DIR__ . '/../../config/koneksi.php';

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

$q = trim($_GET['q'] ?? '');

$where = '';
$params = [];

if ($q !== '') {
    // sesuai struktur db: judul/pengarang/penerbit/kode
    $where = 'WHERE (judul LIKE ? OR pengarang LIKE ? OR penerbit LIKE ? OR kode_buku LIKE ?)';
    $like = "%{$q}%";
    $params = [$like, $like, $like, $like];
}

$sql = 'SELECT * FROM buku ' . $where . ' ORDER BY id_buku DESC';
$rows = [];

$stmt = $conn->prepare($sql);
if ($stmt) {
    if ($where !== '') {
        $stmt->bind_param('ssss', $params[0], $params[1], $params[2], $params[3]);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    $stmt->close();
}

function h($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function statusBadge($status)
{
    $status = (string)$status;
    if ($status === 'dipinjam') {
        return '<span class="badge bg-warning">dipinjam</span>';
    }
    if ($status === 'rusak') {
        return '<span class="badge bg-danger">rusak</span>';
    }
    if ($status === 'hilang') {
        return '<span class="badge bg-secondary">hilang</span>';
    }
    return '<span class="badge bg-success">tersedia</span>';
}
require_once __DIR__ . '/../_layout.php';
$extraHead = '<style>.cover-thumb{width:54px;height:72px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;object-fit:cover;}</style>';
perpus_render_layout_start('Kelola Buku', 'buku', '../', $extraHead);
?>

    <div class="perpus-card">
        <div class="perpus-card-header">
            <h5><i class="bi bi-book-half text-primary me-2"></i>Daftar Koleksi Buku</h5>
            <div class="d-flex flex-wrap gap-2">
                <form class="d-flex gap-2" method="GET">
                    <input class="form-control form-control-sm" style="width:260px" name="q" value="<?= h($q) ?>" placeholder="Cari kode/judul/pengarang/penerbit...">
                    <button class="btn btn-outline-primary btn-sm px-3" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
                </form>
                <a href="tambah.php" class="btn btn-primary btn-sm px-3"><i class="bi bi-plus-lg me-1"></i>Tambah Buku</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table perpus-table align-middle">
                <thead>
                <tr>
                    <th style="width:60px">No</th>
                    <th style="width:84px">Cover</th>
                    <th>Kode</th>
                    <th>Judul</th>
                    <th>Pengarang</th>
                    <th>Penerbit</th>
                    <th style="width:90px">Tahun</th>
                    <th style="width:80px">Stok</th>
                    <th style="width:120px">Status</th>
                    <th style="width:160px">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php if (count($rows) === 0): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted py-4">Tidak ada data buku</td>
                    </tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($rows as $r): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td class="text-center">
                                <?php if (!empty($r['cover'])): ?>
                                    <img class="cover-thumb" src="../uploads/buku/<?= h($r['cover']) ?>" alt="cover">
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold text-primary"><?= h($r['kode_buku'] ?? '') ?></td>
                            <td class="fw-semibold"><?= h($r['judul'] ?? '') ?></td>
                            <td><?= h($r['pengarang'] ?? '') ?></td>
                            <td><?= h($r['penerbit'] ?? '') ?></td>
                            <td><?= h($r['tahun_terbit'] ?? '') ?></td>
                            <td><span class="badge bg-light text-dark border"><?= (int)($r['stok'] ?? 0) ?></span></td>
                            <td><?= statusBadge($r['status'] ?? 'tersedia') ?></td>
                            <td class="text-nowrap">
                                <a class="btn btn-warning btn-sm" href="edit.php?id=<?= h($r['id_buku']) ?>"><i class="bi bi-pencil-square me-1"></i>Edit</a>
                                <a class="btn btn-danger btn-sm" href="hapus.php?id=<?= h($r['id_buku']) ?>" onclick="return confirm('Yakin hapus buku ini?')"><i class="bi bi-trash"></i></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php perpus_render_layout_end(); ?>

