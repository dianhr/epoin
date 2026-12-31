<?php
session_start();
include '../../config/koneksi.php';

// Proteksi role: hanya BK atau Admin
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['bk', 'admin'])) {
    header("Location: ../../login.php");
    exit;
}

$id_user_bk = $_SESSION['id_user'] ?? 0;
$nama_user = $_SESSION['nama_user'] ?? 'Pengguna';
$message = '';
$message_type = 'danger';

// Proses simpan catatan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_catatan'])) {
    $id_siswa = (int)$_POST['id_siswa'];
    $kategori = $_POST['kategori'];
    $status = $_POST['status'];
    $permasalahan = trim($_POST['permasalahan']);
    $tindak_lanjut = trim($_POST['tindak_lanjut']);
    $tanggal = date('Y-m-d H:i:s');
    $id_user = $id_user_bk;

    $allowed_kategori = ['Pribadi', 'Akademik', 'Sosial', 'Karir'];
    $allowed_status = ['Proses', 'Selesai', 'Panggil'];

    if (empty($permasalahan) || empty($id_siswa) || !in_array($kategori, $allowed_kategori) || !in_array($status, $allowed_status)) {
        $message = "Siswa, Kategori, Status, dan Permasalahan tidak boleh kosong.";
    } else {
        // Menggunakan tabel 'konseling' yang baru
        $stmt = $conn->prepare(
            "INSERT INTO konseling (id_siswa, id_user, tanggal, kategori, permasalahan, tindak_lanjut, status) 
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("iisssss", $id_siswa, $id_user, $tanggal, $kategori, $permasalahan, $tindak_lanjut, $status);
        if ($stmt->execute()) {
            $message = "Catatan konseling berhasil disimpan untuk siswa yang dipilih.";
            $message_type = "success";
        } else {
            $message = "Gagal menyimpan catatan konseling: " . $conn->error;
        }
        $stmt->close();
    }
}

// Proses simpan jadwal home visit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_jadwal_visit'])) {
    $id_siswa = (int)$_POST['id_siswa'];
    $tanggal_visit_date = $_POST['tanggal_visit'];
    $waktu_visit = $_POST['waktu_visit'];
    $keterangan_visit = trim($_POST['keterangan_visit']);
    $id_user = $id_user_bk;

    if (empty($id_siswa) || empty($tanggal_visit_date) || empty($waktu_visit)) {
        $message = "Siswa, Tanggal, dan Waktu home visit tidak boleh kosong.";
    } else {
        $tanggal_visit = $tanggal_visit_date . ' ' . $waktu_visit . ':00';
        $stmt = $conn->prepare(
            "INSERT INTO bk_agenda (id_siswa, id_user, tanggal_visit, keterangan) 
             VALUES (?, ?, ?, ?)"
        );
        $stmt->bind_param("iiss", $id_siswa, $id_user, $tanggal_visit, $keterangan_visit);
        if ($stmt->execute()) {
            $message = "Jadwal home visit berhasil disimpan.";
            $message_type = "success";
        } else {
            if ($conn->errno === 1146) { // Error: Table doesn't exist
                $message = "Gagal menyimpan jadwal. Tabel 'bk_agenda' tidak ditemukan. Silakan buat tabel terlebih dahulu sesuai panduan.";
            } else {
                $message = "Gagal menyimpan jadwal: " . $conn->error;
            }
        }
        $stmt->close();
    }
}

// Data untuk form
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$selected_siswa_id = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
$search_results = [];
$selected_siswa_data = null;

// Jika ada query pencarian
if (!empty($search_query)) {
    $sql = "SELECT s.id_siswa, s.nama_siswa, 
                   (SELECT k.nama_kelas FROM tb_kelas k WHERE k.id_kelas = s.id_kelas) AS nama_kelas 
            FROM tb_siswa s 
            WHERE s.nama_siswa LIKE ? OR s.nis LIKE ? LIMIT 10";
    $stmt = $conn->prepare($sql);
    $search_param = "%$search_query%";
    $stmt->bind_param("ss", $search_param, $search_param);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $search_results[] = $row;
    }
    $stmt->close();
}

// Jika ada siswa yang dipilih
if ($selected_siswa_id > 0) {
    $stmt = $conn->prepare("SELECT s.id_siswa, s.nama_siswa, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE s.id_siswa = ?");
    $stmt->bind_param("i", $selected_siswa_id);
    $stmt->execute();
    $selected_siswa_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Ambil riwayat catatan konseling jika siswa sudah dipilih
$riwayat_catatan = [];
if ($selected_siswa_id > 0) {
    $stmt = $conn->prepare("
        SELECT k.tanggal, k.kategori, k.permasalahan, k.tindak_lanjut, k.status, u.nama_user 
        FROM konseling k
        LEFT JOIN tb_user u ON k.id_user = u.id_user
        WHERE k.id_siswa = ?
        ORDER BY k.tanggal DESC
    ");
    $stmt->bind_param("i", $selected_siswa_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $riwayat_catatan[] = $row;
    }
    $stmt->close();
}

// Ambil riwayat home visit jika siswa sudah dipilih
$riwayat_visit = [];
if ($selected_siswa_id > 0) {
    $table_exists_check = $conn->query("SHOW TABLES LIKE 'bk_agenda'");
    if ($table_exists_check && $table_exists_check->num_rows > 0) {
        $stmt = $conn->prepare("
            SELECT a.tanggal_visit, a.keterangan, a.status, u.nama_user 
            FROM bk_agenda a
            LEFT JOIN tb_user u ON a.id_user = u.id_user
            WHERE a.id_siswa = ?
            ORDER BY a.tanggal_visit DESC
        ");
        $stmt->bind_param("i", $selected_siswa_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $riwayat_visit[] = $row;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Input Catatan Konseling</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../../assets/css/bk-dashboard.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/bk-dashboard.css') ?: time() ?>" rel="stylesheet">
</head>
<body>
<?php require_once __DIR__ . '/_layout.php'; bk_render_shell_start('input_catatan.php', 'Input Catatan Konseling'); ?>

<div class="container-fluid px-0">
    <div class="card">
        <div class="card-header">
            <h4 class="mb-0"><i class="bi bi-search"></i> Cari Siswa & Input Catatan</h4>
        </div>
        <div class="card-body">
            <?php if ($message): ?>
                <div class="alert alert-<?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <!-- Search Form -->
            <form method="GET" class="mb-4">
                <div class="input-group">
                    <input type="text" name="search" class="form-control" placeholder="Ketik nama atau NIS siswa..." value="<?= htmlspecialchars($search_query) ?>" required>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Cari</button>
                </div>
            </form>

            <!-- Search Results -->
            <?php if (!empty($search_query) && empty($selected_siswa_data)): ?>
                <h5 class="mb-3">Hasil Pencarian:</h5>
                <?php if (empty($search_results)): ?>
                    <div class="alert alert-warning">Siswa dengan nama atau NIS "<?= htmlspecialchars($search_query) ?>" tidak ditemukan.</div>
                <?php else: ?>
                    <ul class="list-group">
                        <?php foreach ($search_results as $siswa): ?>
                            <a href="?id_siswa=<?= $siswa['id_siswa'] ?>" class="list-group-item list-group-item-action">
                                <strong><?= htmlspecialchars($siswa['nama_siswa']) ?></strong> - <?= htmlspecialchars($siswa['nama_kelas'] ?? 'Belum ada kelas') ?>
                            </a>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endif; ?>

            <!-- Note Input Form -->
            <?php if ($selected_siswa_data): ?>
                <hr>
                <h5 class="mb-3"><i class="bi bi-pencil-square me-2"></i>Input Catatan untuk: <strong><?= htmlspecialchars($selected_siswa_data['nama_siswa']) ?></strong> (<?= htmlspecialchars($selected_siswa_data['nama_kelas']) ?>)</h5>
                <form method="POST" action="input_catatan.php">
                    <input type="hidden" name="id_siswa" value="<?= $selected_siswa_data['id_siswa'] ?>">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="kategori" class="form-label"><strong>Kategori Masalah</strong></label>
                            <select name="kategori" id="kategori" class="form-select" required>
                                <option value="" disabled selected>-- Pilih Kategori --</option>
                                <option value="Pribadi">Pribadi</option>
                                <option value="Akademik">Akademik</option>
                                <option value="Sosial">Sosial</option>
                                <option value="Karir">Karir</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="status" class="form-label"><strong>Status Penanganan</strong></label>
                            <select name="status" id="status" class="form-select" required>
                                <option value="Proses">Proses</option>
                                <option value="Selesai">Selesai</option>
                                <option value="Panggil">Panggil Orang Tua</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="permasalahan" class="form-label"><strong>Permasalahan / Hasil Konseling</strong></label>
                        <textarea name="permasalahan" id="permasalahan" class="form-control" rows="4" placeholder="Tulis hasil konseling atau observasi di sini..." required></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="tindak_lanjut" class="form-label">Tindak Lanjut (Opsional)</label>
                        <textarea name="tindak_lanjut" id="tindak_lanjut" class="form-control" rows="2" placeholder="Contoh: Pemanggilan orang tua, perjanjian dengan siswa, dll."></textarea>
                    </div>
                    <button type="submit" name="simpan_catatan" class="btn btn-success"><i class="bi bi-save"></i> Simpan Catatan</button>
                    <a href="input_catatan.php" class="btn btn-secondary">Cari Siswa Lain</a>
                </form>

                <hr class="my-4">

                <!-- Riwayat Catatan Konseling -->
                <h5 class="mb-3"><i class="bi bi-clock-history me-2"></i>Riwayat Catatan Konseling</h5>
                <?php if (empty($riwayat_catatan)): ?>
                    <div class="alert alert-info text-center">Belum ada riwayat catatan konseling untuk siswa ini.</div>
                <?php else: ?>
                    <div class="list-group">
                        <?php foreach ($riwayat_catatan as $catatan): ?>
                            <div class="list-group-item list-group-item-action flex-column align-items-start mb-2">
                                <div class="d-flex w-100 justify-content-between">
                                    <h6 class="mb-1">
                                        <span class="badge bg-primary me-2"><?= htmlspecialchars($catatan['kategori']) ?></span>
                                        <?= htmlspecialchars(substr($catatan['permasalahan'], 0, 70)) . (strlen($catatan['permasalahan']) > 70 ? '...' : '') ?>
                                    </h6>
                                    <small class="text-muted">
                                        <?= date('d M Y, H:i', strtotime($catatan['tanggal'])) ?>
                                    </small>
                                </div>
                                <p class="mb-1 mt-2">
                                    <strong>Permasalahan:</strong> <?= nl2br(htmlspecialchars($catatan['permasalahan'])) ?>
                                </p>
                                <?php if (!empty($catatan['tindak_lanjut'])): ?>
                                    <p class="mb-1">
                                        <strong>Tindak Lanjut:</strong> <?= nl2br(htmlspecialchars($catatan['tindak_lanjut'])) ?>
                                    </p>
                                <?php endif; ?>
                                <div class="d-flex w-100 justify-content-between align-items-center mt-2">
                                    <div>
                                        <?php
                                            $status_class = '';
                                            if ($catatan['status'] == 'Proses') $status_class = 'bg-warning text-dark';
                                            else if ($catatan['status'] == 'Selesai') $status_class = 'bg-success';
                                            else if ($catatan['status'] == 'Panggil') $status_class = 'bg-danger';
                                        ?>
                                        <span class="badge <?= $status_class ?>"><?= htmlspecialchars($catatan['status']) ?></span>
                                    </div>
                                    <small class="text-muted">Dicatat oleh: <strong><?= htmlspecialchars($catatan['nama_user'] ?? 'N/A') ?></strong></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <hr class="my-5">

                <!-- Form Jadwal Home Visit -->
                <h5 class="mb-3"><i class="bi bi-house-door-fill me-2"></i>Jadwalkan Home Visit</h5>
                <form method="POST" action="input_catatan.php?id_siswa=<?= $selected_siswa_data['id_siswa'] ?>">
                    <input type="hidden" name="id_siswa" value="<?= $selected_siswa_data['id_siswa'] ?>">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="tanggal_visit" class="form-label"><strong>Tanggal Visit</strong></label>
                            <input type="date" name="tanggal_visit" id="tanggal_visit" class="form-control" required min="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="waktu_visit" class="form-label"><strong>Waktu Visit</strong></label>
                            <input type="time" name="waktu_visit" id="waktu_visit" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="keterangan_visit" class="form-label">Keterangan / Agenda Visit (Opsional)</label>
                        <textarea name="keterangan_visit" id="keterangan_visit" class="form-control" rows="2" placeholder="Contoh: Diskusi perkembangan akademik dengan orang tua."></textarea>
                    </div>
                    <button type="submit" name="simpan_jadwal_visit" class="btn btn-info text-white"><i class="bi bi-calendar-plus"></i> Simpan Jadwal</button>
                </form>

                <!-- Riwayat Home Visit -->
                <?php if (!empty($riwayat_visit)): ?>
                <h6 class="mt-4 mb-3">Riwayat Home Visit</h6>
                <div class="list-group">
                    <?php foreach ($riwayat_visit as $visit): ?>
                        <div class="list-group-item list-group-item-action flex-column align-items-start mb-2">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">
                                    <i class="bi bi-calendar-check me-2"></i>
                                    <?= date('d M Y, H:i', strtotime($visit['tanggal_visit'])) ?>
                                </h6>
                                <?php
                                    $visit_status_class = '';
                                    if ($visit['status'] == 'Dijadwalkan') $visit_status_class = 'bg-info text-dark';
                                    else if ($visit['status'] == 'Selesai') $visit_status_class = 'bg-success';
                                    else if ($visit['status'] == 'Batal') $visit_status_class = 'bg-danger';
                                ?>
                                <span class="badge <?= $visit_status_class ?>"><?= htmlspecialchars($visit['status']) ?></span>
                            </div>
                            <?php if (!empty($visit['keterangan'])): ?>
                                <p class="mb-1 mt-2"><strong>Keterangan:</strong> <?= nl2br(htmlspecialchars($visit['keterangan'])) ?></p>
                            <?php endif; ?>
                            <small class="text-muted d-block mt-2">Dijadwalkan oleh: <strong><?= htmlspecialchars($visit['nama_user'] ?? 'N/A') ?></strong></small>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php bk_render_shell_end(); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>