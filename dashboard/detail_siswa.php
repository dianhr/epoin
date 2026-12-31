<?php
session_start();
// Gunakan path absolut untuk menghindari masalah path relatif
$root_path = $_SERVER['DOCUMENT_ROOT'] . '/epoin2025/';
include $root_path . 'config/koneksi.php';

// Proteksi role: hanya BK atau Admin
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['bk', 'admin'])) {
    header("Location: " . $root_path . 'login.php');
    exit;
}

$id_siswa = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$filter_kelas = isset($_GET['filter_kelas']) ? (int)$_GET['filter_kelas'] : null;

// Buat URL kembali yang dinamis
$url_kembali = '../pages/data_siswa.php';
if ($filter_kelas) {
    $url_kembali .= '?filter_kelas=' . $filter_kelas;
}

if (!$id_siswa) {
    die("ID Siswa tidak valid.");
}

$id_user_bk = $_SESSION['id_user'] ?? 0;
$message = '';
$message_type = 'danger';

// Proses simpan catatan BK
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_catatan'])) {
    $catatan = trim($_POST['catatan']);
    $tindak_lanjut = trim($_POST['tindak_lanjut']);
    $tanggal_catatan = date('Y-m-d H:i:s');

    if (empty($catatan)) {
        $message = "Catatan tidak boleh kosong.";
    } else {
        // Create table if not exists
        $conn->query("CREATE TABLE IF NOT EXISTS `bk_catatan` (
            `id_catatan` int(11) NOT NULL AUTO_INCREMENT,
            `id_siswa` int(11) NOT NULL,
            `id_user_bk` int(11) NOT NULL,
            `tanggal_catatan` datetime NOT NULL,
            `catatan` text NOT NULL,
            `tindak_lanjut` text,
            PRIMARY KEY (`id_catatan`),
            KEY `id_siswa` (`id_siswa`)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $stmt = $conn->prepare("INSERT INTO bk_catatan (id_siswa, id_user_bk, tanggal_catatan, catatan, tindak_lanjut) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("iisss", $id_siswa, $id_user_bk, $tanggal_catatan, $catatan, $tindak_lanjut);
        if ($stmt->execute()) {
            $message = "Catatan berhasil disimpan.";
            $message_type = "success";
        } else {
            $message = "Gagal menyimpan catatan: " . $conn->error;
        }
        $stmt->close();
    }
}

// Ambil data siswa
$sql = "
    SELECT
        s.nama_siswa, s.nis, k.nama_kelas, s.catatan_walas,
        d.nisn, d.nik, d.tempat_lahir, d.tanggal_lahir, d.jenis_kelamin
    FROM
        tb_siswa s
    JOIN
        tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN
        dapodik_siswa d ON s.nis = d.nipd
    WHERE
        s.id_siswa = ?
";
$stmtSiswa = $conn->prepare($sql);
if ($stmtSiswa === false) {
    // Tampilkan error jika prepare gagal
    die('Error preparing statement: ' . htmlspecialchars($conn->error));
}
$stmtSiswa->bind_param("i", $id_siswa);
$stmtSiswa->execute();
$siswa = $stmtSiswa->get_result()->fetch_assoc();
$stmtSiswa->close();

if (!$siswa) {
    die("Siswa tidak ditemukan.");
}

// Ambil data poin pelanggaran
$poin_pelanggaran = [];
$stmtPoin = $conn->prepare("SELECT * FROM poin WHERE id_siswa = ? ORDER BY tanggal DESC");
if ($stmtPoin) {
    $stmtPoin->bind_param("i", $id_siswa);
    $stmtPoin->execute();
    $resPoin = $stmtPoin->get_result();
    while ($row = $resPoin->fetch_assoc()) {
        $poin_pelanggaran[] = $row;
    }
    $stmtPoin->close();
}

// Ambil data absensi
$absensi = [];
$stmtAbsen = $conn->prepare("SELECT * FROM absensi WHERE id_siswa = ? AND status IN ('Izin', 'Sakit', 'Alfa') ORDER BY tanggal DESC");
if ($stmtAbsen) {
    $stmtAbsen->bind_param("i", $id_siswa);
    $stmtAbsen->execute();
    $resAbsen = $stmtAbsen->get_result();
    while ($row = $resAbsen->fetch_assoc()) {
        $absensi[] = $row;
    }
    $stmtAbsen->close();
}

// Ambil data catatan BK
$catatan_bk = [];
$stmtCatatan = $conn->prepare("SELECT c.*, u.nama_user as nama_guru_bk FROM bk_catatan c JOIN tb_user u ON c.id_user_bk = u.id_user WHERE c.id_siswa = ? ORDER BY c.tanggal_catatan DESC");
if ($stmtCatatan) {
    $stmtCatatan->bind_param("i", $id_siswa);
    $stmtCatatan->execute();
    $resCatatan = $stmtCatatan->get_result();
    while ($row = $resCatatan->fetch_assoc()) {
        $catatan_bk[] = $row;
    }
    $stmtCatatan->close();
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Detail Siswa - <?= htmlspecialchars($siswa['nama_siswa']) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Detail Siswa</h2>
        <a href="<?= $url_kembali ?>" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Kembali ke Data Siswa</a>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $message_type ?>"><?= $message ?></div>
    <?php endif; ?>

    <!-- Info Siswa -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h4 class="mb-0"><i class="bi bi-person-badge"></i> <?= htmlspecialchars($siswa['nama_siswa']) ?></h4>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <p><strong>NIS:</strong> <?= htmlspecialchars($siswa['nis']) ?></p>
                    <p><strong>Kelas:</strong> <?= htmlspecialchars($siswa['nama_kelas']) ?></p>
                    <?php if (!empty($siswa['nisn'])): ?>
                        <p><strong>NISN:</strong> <?= htmlspecialchars($siswa['nisn']) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($siswa['nik'])): ?>
                        <p><strong>NIK:</strong> <?= htmlspecialchars($siswa['nik']) ?></p>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <?php if (!empty($siswa['tempat_lahir'])): ?>
                        <p><strong>Tempat Lahir:</strong> <?= htmlspecialchars($siswa['tempat_lahir']) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($siswa['tanggal_lahir'])): ?>
                        <p><strong>Tanggal Lahir:</strong> <?= date('d M Y', strtotime($siswa['tanggal_lahir'])) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($siswa['jenis_kelamin'])): ?>
                        <p><strong>Jenis Kelamin:</strong> <?= htmlspecialchars($siswa['jenis_kelamin']) ?></p>
                    <?php endif; ?>
                        <!-- Tempatkan baris ini SETELAH baris Jenis Kelamin -->
<tr>
    <th>Alamat</th>
    <td>
        <?php if (!empty($siswa['jenis_kelamin'])): ?>
    <p><strong>Jenis Kelamin:</strong> <?= htmlspecialchars($siswa['jenis_kelamin']) ?></p>
<?php endif; ?>
<?php 
// Tampilkan Alamat Lengkap dari dapodik_siswa
$alamat = [];
if (!empty($siswa['alamat_jalan'])) $alamat[] = $siswa['alamat_jalan'];
if (!empty($siswa['dusun'])) $alamat[] = $siswa['dusun'];
if (!empty($siswa['rt']) && !empty($siswa['rw'])) $alamat[] = "RT/RW {$siswa['rt']}/{$siswa['rw']}";
if (!empty($siswa['kelurahan'])) $alamat[] = $siswa['kelurahan'];
if (!empty($siswa['kecamatan'])) $alamat[] = $siswa['kecamatan'];
if (!empty($siswa['kode_pos'])) $alamat[] = "Kode Pos: {$siswa['kode_pos']}";
if (!empty($alamat)): ?>
    <p><strong>Alamat Lengkap:</strong><br><?= htmlspecialchars(implode(', ', $alamat)) ?></p>
<?php endif; ?>
    </td>
</tr>

                </div>
            </div>
            <?php if (!empty($siswa['catatan_walas'])): ?>
                <div class="alert alert-info">
                    <strong>Catatan dari Wali Kelas:</strong><br>
                    <?= nl2br(htmlspecialchars($siswa['catatan_walas'])) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-4">
        <!-- Kolom Pelanggaran -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-journal-x"></i> Riwayat Poin Pelanggaran</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($poin_pelanggaran)): ?>
                        <p class="text-muted">Tidak ada riwayat pelanggaran.</p>
                    <?php else: ?>
                        <ul class="list-group">
                            <?php foreach ($poin_pelanggaran as $p): ?>
                                <li class="list-group-item">
                                    <div class="d-flex w-100 justify-content-between">
                                        <h6 class="mb-1"><?= htmlspecialchars($p['keterangan']) ?></h6>
                                        <span class="badge bg-danger rounded-pill"><?= $p['poin'] ?> Poin</span>
                                    </div>
                                    <small class="text-muted"><?= date('d M Y', strtotime($p['tanggal'])) ?> - Kategori: <?= htmlspecialchars($p['kategori']) ?></small>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Kolom Absensi -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-calendar-x"></i> Riwayat Absensi (I/S/A)</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($absensi)): ?>
                        <p class="text-muted">Tidak ada riwayat absensi (Izin/Sakit/Alfa).</p>
                    <?php else: ?>
                        <ul class="list-group">
                            <?php foreach ($absensi as $a): ?>
                                <?php
                                $badge_class = 'bg-secondary';
                                if ($a['status'] == 'Izin') $badge_class = 'bg-warning text-dark';
                                if ($a['status'] == 'Sakit') $badge_class = 'bg-info';
                                if ($a['status'] == 'Alfa') $badge_class = 'bg-danger';
                                ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <?= date('d M Y', strtotime($a['tanggal'])) ?>
                                    <span class="badge <?= $badge_class ?>"><?= htmlspecialchars($a['status']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Catatan BK -->
    <div class="card mt-4">
        <div class="card-header">
            <h5 class="mb-0"><i class="bi bi-pencil-square"></i> Catatan Bimbingan Konseling</h5>
        </div>
        <div class="card-body">
            <!-- Form Tambah Catatan -->
            <form method="POST" class="mb-4">
                <div class="mb-3">
                    <label for="catatan" class="form-label"><strong>Tambah Catatan Baru</strong></label>
                    <textarea name="catatan" id="catatan" class="form-control" rows="3" placeholder="Tulis hasil konseling atau observasi..." required></textarea>
                </div>
                <div class="mb-3">
                    <label for="tindak_lanjut" class="form-label">Tindak Lanjut (Opsional)</label>
                    <textarea name="tindak_lanjut" id="tindak_lanjut" class="form-control" rows="2" placeholder="Rencana tindak lanjut, misal: pemanggilan orang tua, dll."></textarea>
                </div>
                <button type="submit" name="simpan_catatan" class="btn btn-primary"><i class="bi bi-save"></i> Simpan Catatan</button>
            </form>

            <hr>

            <!-- Riwayat Catatan -->
            <h6 class="mb-3">Riwayat Catatan</h6>
            <?php if (empty($catatan_bk)): ?>
                <p class="text-muted">Belum ada catatan BK untuk siswa ini.</p>
            <?php else: ?>
                <?php foreach ($catatan_bk as $c): ?>
                    <div class="card mb-3 bg-light">
                        <div class="card-body">
                            <p><?= nl2br(htmlspecialchars($c['catatan'])) ?></p>
                            <?php if (!empty($c['tindak_lanjut'])): ?>
                                <p class="mt-2"><strong>Tindak Lanjut:</strong><br><?= nl2br(htmlspecialchars($c['tindak_lanjut'])) ?></p>
                            <?php endif; ?>
                            <hr>
                            <small class="text-muted">
                                Dicatat oleh: <strong><?= htmlspecialchars($c['nama_guru_bk']) ?></strong> pada <?= date('d M Y, H:i', strtotime($c['tanggal_catatan'])) ?>
                            </small>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>