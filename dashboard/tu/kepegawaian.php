<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

tu_require_auth();
tu_ensure_tables($conn);

$cari = trim($_GET['cari'] ?? '');
$like = '%' . $cari . '%';

$guru_rows = [];
$stmt = $conn->prepare("
    SELECT g.id_guru, g.nama_guru, g.nip, g.mapel,
           u.level AS role_akun,
           GROUP_CONCAT(DISTINCT k.nama_kelas ORDER BY k.nama_kelas SEPARATOR ', ') AS walas_kelas,
           CASE WHEN kaj.id_kajur IS NOT NULL THEN 'Kajur Aktif' ELSE '-' END AS status_kajur
    FROM guru g
    LEFT JOIN tb_user u ON u.id_guru = g.id_guru
    LEFT JOIN tb_walas w ON w.id_guru = g.id_guru
    LEFT JOIN tb_kelas k ON k.id_kelas = w.id_kelas
    LEFT JOIN tb_kajur kaj ON kaj.id_guru = g.id_guru AND kaj.status = 'aktif'
    WHERE (? = '' OR g.nama_guru LIKE ? OR g.nip LIKE ? OR g.mapel LIKE ?)
    GROUP BY g.id_guru
    ORDER BY g.nama_guru ASC
");
if ($stmt) {
    $stmt->bind_param('ssss', $cari, $like, $like, $like);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $guru_rows[] = $row;
    $stmt->close();
}

// Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="data_kepegawaian_guru.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['No', 'Nama Guru', 'NIP / Email', 'Mata Pelajaran', 'Role Akun', 'Wali Kelas', 'Status Kajur']);
    $n = 1;
    foreach ($guru_rows as $gr) {
        fputcsv($out, [
            $n++,
            $gr['nama_guru'],
            $gr['nip'] ?: '-',
            $gr['mapel'] ?: '-',
            $gr['role_akun'] ?: '-',
            $gr['walas_kelas'] ?: '-',
            $gr['status_kajur'],
        ]);
    }
    fclose($out);
    exit;
}

tu_render_layout_start('Data Kepegawaian', 'kepegawaian');
?>

<div class="tu-card">
    <div class="tu-card-header">
        <div>
            <h6 class="mb-0 fw-bold"><i class="bi bi-person-badge-fill text-success me-2"></i>Data Kepegawaian (Guru &amp; Pendidik)</h6>
            <div class="small text-muted">Total <?= count($guru_rows) ?> pegawai terdaftar</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <form method="GET" class="d-flex gap-2">
                <input type="search" name="cari" class="form-control form-control-sm rounded-pill px-3" style="width:220px;" value="<?= tu_h($cari) ?>" placeholder="Cari nama / NIP / mapel...">
                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3">Cari</button>
            </form>
            <a href="?cari=<?= urlencode($cari) ?>&export=csv" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
            </a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table tu-table mb-0">
            <thead>
                <tr>
                    <th style="width:50px">No</th>
                    <th>Nama Guru</th>
                    <th>NIP / Email</th>
                    <th>Mata Pelajaran</th>
                    <th class="text-center">Role</th>
                    <th>Wali Kelas</th>
                    <th class="text-center">Kajur</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($guru_rows)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data pegawai ditemukan.</td></tr>
            <?php else: ?>
                <?php $no = 1; foreach ($guru_rows as $g): ?>
                <tr>
                    <td class="text-muted"><?= $no++ ?></td>
                    <td class="fw-semibold"><?= tu_h($g['nama_guru']) ?></td>
                    <td class="small text-muted"><?= tu_h($g['nip'] ?: '-') ?></td>
                    <td class="small"><?= tu_h($g['mapel'] ?: '-') ?></td>
                    <td class="text-center">
                        <span class="badge bg-primary-subtle text-primary rounded-pill px-3"><?= tu_h($g['role_akun'] ?: '-') ?></span>
                    </td>
                    <td class="small"><?= tu_h($g['walas_kelas'] ?: '-') ?></td>
                    <td class="text-center">
                        <?php if ($g['status_kajur'] === 'Kajur Aktif'): ?>
                            <span class="badge bg-warning text-dark rounded-pill px-3">Kajur</span>
                        <?php else: ?>
                            <span class="text-muted small">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php tu_render_layout_end(); ?>
