<?php
session_start();
include '../../config/koneksi.php';

// Proteksi role: hanya BK atau Admin
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['bk', 'admin'])) {
    header("Location: ../../login.php");
    exit;
}

$nama_user = $_SESSION['nama_user'] ?? 'Pengguna';
$message = '';
$message_type = 'danger';

// Cek apakah tabel bk_agenda ada, lalu pastikan kolom laporan_hasil & id_user tersedia
$tabel_agenda_exists = $conn->query("SHOW TABLES LIKE 'bk_agenda'")->num_rows > 0;
if ($tabel_agenda_exists) {
    try {
        if ($chkCol = $conn->query("SHOW COLUMNS FROM bk_agenda LIKE 'laporan_hasil'")) {
            if ($chkCol->num_rows === 0) {
                $conn->query("ALTER TABLE bk_agenda ADD COLUMN laporan_hasil TEXT NULL AFTER keterangan");
            }
            $chkCol->free();
        }
        if ($chkUsr = $conn->query("SHOW COLUMNS FROM bk_agenda LIKE 'id_user'")) {
            if ($chkUsr->num_rows === 0) {
                $conn->query("ALTER TABLE bk_agenda ADD COLUMN id_user INT NULL");
            }
            $chkUsr->free();
        }
    } catch (Throwable $e) {
        // Abaikan jika tidak ada izin ALTER; query akan ditangani aman
    }
}

// Proses update status atau laporan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tabel_agenda_exists) {
    // Update status (Selesai / Batal)
    if (isset($_POST['update_status'])) {
        $id_agenda = (int)$_POST['id_agenda'];
        $new_status = $_POST['new_status'];
        if ($id_agenda > 0 && in_array($new_status, ['Selesai', 'Batal'])) {
            $stmt = $conn->prepare("UPDATE bk_agenda SET status = ? WHERE id_agenda = ?");
            $stmt->bind_param("si", $new_status, $id_agenda);
            if ($stmt->execute()) {
                $message = "Status home visit berhasil diperbarui.";
                $message_type = "success";
            } else {
                $message = "Gagal memperbarui status: " . $conn->error;
            }
            $stmt->close();
        }
    }

    // Simpan laporan hasil visit
    if (isset($_POST['simpan_laporan'])) {
        $id_agenda = (int)$_POST['id_agenda'];
        $laporan_hasil = trim($_POST['laporan_hasil']);
        if ($id_agenda > 0 && !empty($laporan_hasil)) {
            // Otomatis set status ke 'Selesai' saat laporan diisi
            $stmt = $conn->prepare("UPDATE bk_agenda SET laporan_hasil = ?, status = 'Selesai' WHERE id_agenda = ?");
            $stmt->bind_param("si", $laporan_hasil, $id_agenda);
            if ($stmt->execute()) {
                $message = "Laporan hasil home visit berhasil disimpan.";
                $message_type = "success";
            } else {
                $message = "Gagal menyimpan laporan: " . $conn->error;
            }
            $stmt->close();
        } else {
            $message = "Laporan tidak boleh kosong.";
        }
    }
}

// --- LOGIKA FILTER DAN PENGAMBILAN DATA ---
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'Dijadwalkan';
$allowed_filters = ['Semua', 'Dijadwalkan', 'Selesai', 'Batal'];
if (!in_array($filter_status, $allowed_filters)) {
    $filter_status = 'Dijadwalkan';
}

$agenda_list = [];
if ($tabel_agenda_exists) {
    $sql = "
        SELECT a.id_agenda, a.tanggal_visit, a.keterangan, a.laporan_hasil, a.status, 
               s.nama_siswa, kl.nama_kelas, u.nama_user as nama_penjadwal
        FROM bk_agenda a
        JOIN tb_siswa s ON a.id_siswa = s.id_siswa
        JOIN tb_kelas kl ON s.id_kelas = kl.id_kelas
        LEFT JOIN tb_user u ON a.id_user = u.id_user
    ";
    if ($filter_status !== 'Semua') {
        $sql .= " WHERE a.status = ?";
    }
    $sql .= " ORDER BY a.tanggal_visit DESC";

    $stmt = $conn->prepare($sql);
    // Menambahkan pemeriksaan untuk mencegah fatal error jika $conn->prepare() gagal.
    if ($stmt) {
        if ($filter_status !== 'Semua') {
            $stmt->bind_param("s", $filter_status);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $agenda_list[] = $row;
        }
        $stmt->close();
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Manajemen Home Visit</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../../assets/css/bk-dashboard.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/bk-dashboard.css') ?: time() ?>" rel="stylesheet">
</head>
<body>
<?php require_once __DIR__ . '/_layout.php'; bk_render_shell_start('home_visit.php', 'Manajemen Home Visit'); ?>

<div class="container-fluid px-0">
    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center">
            <h4 class="mb-0 py-2"><i class="bi bi-house-door-fill me-2"></i>Manajemen Home Visit</h4>
            <div class="d-flex gap-2">
                <a href="input_catatan.php" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i> Jadwalkan Visit Baru</a>
            </div>
        </div>
        <div class="card-body">
            <?php if ($message): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!$tabel_agenda_exists): ?>
                <div class="alert alert-danger">
                    <h5 class="alert-heading">Tabel Diperlukan!</h5>
                    <p>Fitur Home Visit memerlukan tabel `bk_agenda` di database. Silakan jalankan query SQL berikut di phpMyAdmin untuk membuat tabel:</p>
                    <hr>
                    <pre class="mb-0"><code>CREATE TABLE `bk_agenda` (
  `id_agenda` int(11) NOT NULL AUTO_INCREMENT,
  `id_siswa` int(11) NOT NULL,
  `id_user` int(11) NOT NULL COMMENT 'User BK yang menjadwalkan',
  `tanggal_visit` datetime NOT NULL,
  `keterangan` text DEFAULT NULL COMMENT 'Agenda atau tujuan visit',
  `laporan_hasil` text DEFAULT NULL COMMENT 'Laporan setelah visit dilakukan',
  `status` enum('Dijadwalkan','Selesai','Batal') NOT NULL DEFAULT 'Dijadwalkan',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_agenda`),
  KEY `id_siswa` (`id_siswa`),
  KEY `id_user` (`id_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;</code></pre>
                </div>
            <?php else: ?>
                <!-- Filter Navs -->
                <ul class="nav nav-tabs mb-3">
                    <?php foreach ($allowed_filters as $status): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $filter_status == $status ? 'active' : '' ?>" href="?status=<?= $status ?>"><?= $status ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <!-- Tabel Agenda -->
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Tanggal Visit</th>
                                <th>Siswa</th>
                                <th>Kelas</th>
                                <th>Agenda</th>
                                <th class="text-center">Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($agenda_list)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted p-4">Tidak ada data home visit dengan status '<?= htmlspecialchars($filter_status) ?>'.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($agenda_list as $agenda): ?>
                                    <tr>
                                        <td><?= date('d M Y, H:i', strtotime($agenda['tanggal_visit'])) ?></td>
                                        <td><?= htmlspecialchars($agenda['nama_siswa']) ?></td>
                                        <td><?= htmlspecialchars($agenda['nama_kelas']) ?></td>
                                        <td><?= htmlspecialchars($agenda['keterangan'] ?: '-') ?></td>
                                        <td class="text-center">
                                            <?php
                                                $status_class = '';
                                                if ($agenda['status'] == 'Dijadwalkan') $status_class = 'bg-info text-dark';
                                                else if ($agenda['status'] == 'Selesai') $status_class = 'bg-success';
                                                else if ($agenda['status'] == 'Batal') $status_class = 'bg-secondary';
                                            ?>
                                            <span class="badge <?= $status_class ?>"><?= htmlspecialchars($agenda['status']) ?></span>
                                        </td>
                                        <td>
                                            <?php if ($agenda['status'] == 'Dijadwalkan'): ?>
                                                <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#laporanModal" data-id="<?= $agenda['id_agenda'] ?>" data-laporan="<?= htmlspecialchars($agenda['laporan_hasil'] ?? '') ?>"><i class="bi bi-check2-circle"></i> Selesai</button>
                                                <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#batalModal" data-id="<?= $agenda['id_agenda'] ?>"><i class="bi bi-x-circle"></i> Batal</button>
                                            <?php elseif ($agenda['status'] == 'Selesai'): ?>
                                                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#laporanModal" data-id="<?= $agenda['id_agenda'] ?>" data-laporan="<?= htmlspecialchars($agenda['laporan_hasil'] ?? '') ?>"><i class="bi bi-eye"></i> Lihat Laporan</button>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Laporan Hasil Visit -->
<div class="modal fade" id="laporanModal" tabindex="-1" aria-labelledby="laporanModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="laporanModalLabel">Laporan Hasil Home Visit</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id_agenda" id="laporan_id_agenda">
                    <div class="mb-3">
                        <label for="laporan_hasil" class="form-label"><strong>Tuliskan hasil dari kunjungan yang telah dilakukan:</strong></label>
                        <textarea name="laporan_hasil" id="laporan_hasil" class="form-control" rows="8" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" name="simpan_laporan" class="btn btn-primary" id="btnSimpanLaporan"><i class="bi bi-save"></i> Simpan Laporan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Batal -->
<div class="modal fade" id="batalModal" tabindex="-1" aria-labelledby="batalModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="batalModalLabel">Konfirmasi Pembatalan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Apakah Anda yakin ingin membatalkan jadwal home visit ini?</p>
                    <input type="hidden" name="id_agenda" id="batal_id_agenda">
                    <input type="hidden" name="new_status" value="Batal">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tidak</button>
                    <button type="submit" name="update_status" class="btn btn-danger">Ya, Batalkan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const laporanModal = document.getElementById('laporanModal');
    if (laporanModal) {
        laporanModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const id = button.getAttribute('data-id');
            const laporan = button.getAttribute('data-laporan');
            
            const modalTitle = laporanModal.querySelector('.modal-title');
            const laporanTextarea = laporanModal.querySelector('#laporan_hasil');
            const simpanButton = laporanModal.querySelector('#btnSimpanLaporan');

            laporanModal.querySelector('#laporan_id_agenda').value = id;
            laporanTextarea.value = laporan;

            // Jika hanya melihat laporan (sudah selesai), buat readonly
            if (button.classList.contains('btn-primary')) { // Tombol "Lihat Laporan"
                modalTitle.textContent = 'Lihat Laporan Hasil Visit';
                laporanTextarea.readOnly = true;
                simpanButton.style.display = 'none';
            } else { // Tombol "Selesai"
                modalTitle.textContent = 'Input Laporan Hasil Visit';
                laporanTextarea.readOnly = false;
                simpanButton.style.display = 'block';
            }
        });
    }

    const batalModal = document.getElementById('batalModal');
    if (batalModal) {
        batalModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const id = button.getAttribute('data-id');
            batalModal.querySelector('#batal_id_agenda').value = id;
        });
    }
});
</script>
<?php bk_render_shell_end(); ?>
</body>
</html>