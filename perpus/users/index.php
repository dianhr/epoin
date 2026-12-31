<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

// Cek login
if (!isset($_SESSION['perpus_login'])) {
    header("Location: ../login.php");
    exit;
}

// Hanya admin perpus
if ($_SESSION['level_perpus'] != 'admin_perpus') {
    die("Akses ditolak!");
}

$query = mysqli_query($conn, "
    SELECT *
    FROM pustakawan
    ORDER BY id_pustakawan DESC
");

require_once __DIR__ . '/../_layout.php';
$extraHead = '<style>.user-avatar-img{width:42px;height:42px;object-fit:cover;border-radius:50%;border:2px solid #e2e8f0;}</style>';
perpus_render_layout_start('User Perpustakaan', 'users', '../', $extraHead);
?>

    <div class="perpus-card">
        <div class="perpus-card-header">
            <h5><i class="bi bi-people-fill text-primary me-2"></i>Daftar User Perpustakaan</h5>
            <a href="tambah.php" class="btn btn-primary btn-sm px-3"><i class="bi bi-plus-lg me-1"></i>Tambah User</a>
        </div>

        <div class="table-responsive">
            <table class="table perpus-table align-middle">
                <thead>
                    <tr>
                        <th style="width:60px">No</th>
                        <th style="width:80px">Foto</th>
                        <th>Nama</th>
                        <th>Username</th>
                        <th>Level</th>
                        <th style="width:170px">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $no = 1;
                $hasRows = ($query && mysqli_num_rows($query) > 0);
                if ($hasRows):
                    while($data = mysqli_fetch_assoc($query)):
                        ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td class="text-center">
                                <?php if(!empty($data['foto'])): ?>
                                    <img class="user-avatar-img" src="../../uploads/pustakawan/<?= htmlspecialchars($data['foto'], ENT_QUOTES, 'UTF-8') ?>" alt="">
                                <?php else: ?>
                                    <img class="user-avatar-img" src="https://ui-avatars.com/api/?name=<?= urlencode($data['nama']) ?>&background=2563eb&color=fff" alt="">
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold"><?= htmlspecialchars($data['nama'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><code><?= htmlspecialchars($data['username'], ENT_QUOTES, 'UTF-8') ?></code></td>
                            <td>
                                <?php if($data['level'] == 'admin_perpus'): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3">Admin Perpus</span>
                                <?php else: ?>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3">Pustakawan</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap">
                                <a href="edit.php?id=<?= (int)$data['id_pustakawan'] ?>" class="btn btn-warning btn-sm"><i class="bi bi-pencil-square me-1"></i>Edit</a>
                                <?php if($data['id_pustakawan'] != $_SESSION['id_pustakawan']): ?>
                                    <a href="hapus.php?id=<?= (int)$data['id_pustakawan'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus user ini?')"><i class="bi bi-trash"></i></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Tidak ada data user.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php perpus_render_layout_end(); ?>

