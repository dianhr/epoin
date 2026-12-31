<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_akses.php';

if (!isset($_SESSION['level']) || ($_SESSION['level'] != 'guru' && $_SESSION['level'] != 'walas')) {
    header("Location: ../../login.php");
    exit;
}

$id_guru = (int)$_SESSION['id_guru'];
$mapel_ids_guru = banksoal_guru_mapel_ids($conn, $id_guru);

$cari = isset($_GET['cari']) ? trim($_GET['cari']) : '';

// Tampilkan paket milik guru sendiri + semua paket rekan guru dengan mata pelajaran yang sama
$access_where = "p.id_guru = ?";
if (!empty($mapel_ids_guru)) {
    $in_mapel = implode(',', array_map('intval', $mapel_ids_guru));
    $access_where = "(p.id_guru = ? OR p.id_mapel IN ($in_mapel))";
}

$sql = "
SELECT
    p.*,
    g.nama_guru AS pembuat_nama,
    m.nama_mapel,
    j.nama_jurusan,
    (SELECT COUNT(*) FROM soal s WHERE s.id_paket = p.id_paket) AS jumlah_soal
FROM paket_soal p
LEFT JOIN guru g ON p.id_guru = g.id_guru
LEFT JOIN mapel m ON p.id_mapel = m.id_mapel
LEFT JOIN jurusan j ON m.id_jurusan = j.id_jurusan
WHERE $access_where
";

if (!empty($cari)) {
    $sql .= " AND (p.nama_paket LIKE ? OR m.nama_mapel LIKE ? OR g.nama_guru LIKE ?)";
}

$sql .= " ORDER BY p.created_at DESC";

$stmt = $conn->prepare($sql);

if (!empty($cari)) {
    $keyword = "%".$cari."%";
    $stmt->bind_param("isss", $id_guru, $keyword, $keyword, $keyword);
} else {
    $stmt->bind_param("i", $id_guru);
}

$stmt->execute();
$result = $stmt->get_result();

require_once __DIR__ . '/_layout.php';
banksoal_render_layout_start($conn, 'Bank Soal Moodle');
?>

    <div class="card shadow-sm">

        <div class="card-header bg-primary text-white">

            <div class="d-flex justify-content-between align-items-center">

                <h5 class="mb-0">
                    <i class="fas fa-folder-open"></i>
                    Bank Soal Moodle <small class="fw-normal opacity-75">(Kolaborasi Guru Satu Mapel)</small>
                </h5>

                <div class="d-flex gap-2">
                    <a href="../index.php" class="btn btn-outline-light btn-sm">
                        <i class="fas fa-arrow-left"></i>
                        Beranda
                    </a>
                    <a href="tambah_paket.php" class="btn btn-light btn-sm">
                        <i class="fas fa-plus"></i>
                        Paket Baru
                    </a>
                </div>

            </div>

        </div>

        <div class="card-body">

            <form method="get" class="row mb-3">

                <div class="col-md-6">
                    <input
                        type="text"
                        name="cari"
                        class="form-control"
                        placeholder="Cari paket soal..."
                        value="<?= htmlspecialchars($cari) ?>">
                </div>

                <div class="col-md-2">
                    <button class="btn btn-primary w-100">
                        <i class="fas fa-search"></i>
                        Cari
                    </button>
                </div>

            </form>

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">

                    <tr>
                        <th width="60">No</th>
                        <th>Jurusan</th>
                        <th>Mapel</th>
                        <th>Nama Paket</th>
                        <th>Pembuat</th>
                        <th>Semester</th>
                        <th>Status</th>
                        <th>Dibuat</th>
                        <th class="text-nowrap" style="min-width: 340px;">Aksi</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php
                    $no = 1;

                    if ($result->num_rows > 0):
                        while ($row = $result->fetch_assoc()):
                    ?>

                    <tr>

                        <td><?= $no++; ?></td>

                        <td>
                            <?= htmlspecialchars($row['nama_jurusan'] ?? '-'); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($row['nama_mapel'] ?? '-'); ?>
                        </td>

                        <td>
                            <strong>
                                <?= htmlspecialchars($row['nama_paket']); ?>
                            </strong>
                            <span class="badge bg-primary-subtle text-primary ms-1"><?= (int)($row['jumlah_soal'] ?? 0); ?> soal</span>

                            <?php if (!empty($row['deskripsi'])): ?>
                                <br>
                                <small class="text-muted">
                                    <?= htmlspecialchars($row['deskripsi']); ?>
                                </small>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?php if ((int)$row['id_guru'] === $id_guru): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">Milik Anda</span>
                            <?php else: ?>
                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Rekan Mapel</span>
                                <div class="small text-muted mt-1"><?= htmlspecialchars($row['pembuat_nama'] ?? '-'); ?></div>
                            <?php endif; ?>
                        </td>

                        <td>
                            Semester <?= $row['semester']; ?>
                        </td>

                        <td>

                            <?php if ($row['status'] == 'aktif'): ?>

                                <span class="badge bg-success">
                                    Aktif
                                </span>

                            <?php else: ?>

                                <span class="badge bg-secondary">
                                    Draft
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>
                            <?= date('d-m-Y', strtotime($row['created_at'])); ?>
                        </td>

                        <td class="text-nowrap">
                            <div class="d-flex flex-nowrap align-items-center gap-1">

                            <a href="preview.php?id_paket=<?= $row['id_paket']; ?>"
                               class="btn btn-info btn-sm"
                               target="_blank">

                                <i class="fas fa-play"></i>
                                Play

                            </a>

                            <a href="soal.php?id_paket=<?= $row['id_paket']; ?>"
                               class="btn btn-primary btn-sm">

                                <i class="fas fa-question-circle"></i>
                                + Soal

                            </a>

                            <a href="edit_paket.php?id=<?= $row['id_paket']; ?>"
                               class="btn btn-warning btn-sm">

                                <i class="fas fa-edit"></i>

                            </a>

                            <a href="export_xml.php?id_paket=<?= $row['id_paket']; ?>"
                               class="btn btn-success btn-sm" title="Export Moodle XML">

                                <i class="fas fa-file-code"></i>

                            </a>

                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Download Word">
                                    <i class="fas fa-file-word"></i> Word
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <a class="dropdown-item" href="../../dashboard/banksoal/download.php?id_paket=<?= (int)$row['id_paket']; ?>&kunci=0">
                                            <i class="fas fa-file-word text-primary me-2"></i>Word (.doc) — Naskah Soal
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="../../dashboard/banksoal/download.php?id_paket=<?= (int)$row['id_paket']; ?>&kunci=1">
                                            <i class="fas fa-check-circle text-success me-2"></i>Word (.doc) — Soal + Kunci
                                        </a>
                                    </li>
                                </ul>
                            </div>

                            <?php if ((int)$row['id_guru'] === $id_guru): ?>
                            <a href="hapus_paket.php?id_paket=<?= $row['id_paket']; ?>"
                               class="btn btn-danger btn-sm"
                               title="Hapus Paket"
                               onclick="return confirm('Hapus paket soal ini beserta seluruh soalnya?')">

                                <i class="fas fa-trash"></i>

                            </a>
                            <?php endif; ?>

                            </div>
                        </td>

                    </tr>

                    <?php
                        endwhile;
                    else:
                    ?>

                    <tr>
                        <td colspan="9" class="text-center text-muted">
                            Belum ada paket soal
                        </td>
                    </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

<?php banksoal_render_layout_end(); ?>