<?php
session_start();
include '../config/koneksi.php';

// Include app config if it exists
if (file_exists('../config/app_config.php')) { include '../config/app_config.php'; }

// Autentikasi
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header("Location: ../login.php");
    exit;
}

$currentPage = basename($_SERVER['SCRIPT_NAME']);
$id_guru = $_SESSION['id_guru'];
$message = '';
$message_type = 'info';

// Filter
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_tanggal = isset($_GET['filter_tanggal']) ? $_GET['filter_tanggal'] : date('Y-m-d');

// Handle POST submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn->begin_transaction();
    try {
        // 1. Simpan Absensi Guru
        $id_kelas_post = intval($_POST['id_kelas']);
        $id_mapel_post = intval($_POST['id_mapel']);
        $nama_mapel_post = trim($_POST['nama_mapel'] ?? '');
        $tanggal_post = $_POST['tanggal'];
        $jam_mulai = $_POST['jam_mulai'];
        $jam_selesai = $_POST['jam_selesai'];
        $status_kehadiran_guru = $_POST['status_kehadiran_guru'];
        $materi_pembahasan = trim($_POST['materi_pembahasan']);

        $stmt_check_mapel = $conn->prepare("SELECT m.id_mapel
            FROM guru_mapel gm
            JOIN mapel m ON gm.id_mapel = m.id_mapel
            WHERE gm.id_guru = ? AND m.nama_mapel = ?
            LIMIT 1");
        $stmt_check_mapel->bind_param("is", $id_guru, $nama_mapel_post);
        $stmt_check_mapel->execute();
        $mapel_data = $stmt_check_mapel->get_result()->fetch_assoc();
        $stmt_check_mapel->close();
        if (!$mapel_data) {
            throw new Exception("Mata pelajaran tidak tersedia untuk guru ini.");
        }
        $id_mapel_post = (int)$mapel_data['id_mapel'];
        
        $stmt_guru = $conn->prepare("
            INSERT INTO absensi_guru (id_guru, id_kelas, id_mapel, tanggal, jam_mulai, jam_selesai, status_kehadiran, materi_pembahasan)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                jam_mulai = VALUES(jam_mulai), 
                jam_selesai = VALUES(jam_selesai), 
                status_kehadiran = VALUES(status_kehadiran), 
                materi_pembahasan = VALUES(materi_pembahasan)
        ");
        if ($stmt_guru === false) {
            throw new Exception("Prepare statement (absensi_guru) failed: " . $conn->error);
        }
        $stmt_guru->bind_param("iiisssss", $id_guru, $id_kelas_post, $id_mapel_post, $tanggal_post, $jam_mulai, $jam_selesai, $status_kehadiran_guru, $materi_pembahasan);
        $stmt_guru->execute();
        $stmt_guru->close();

        // 2. Simpan Absensi Siswa
        $waktu_kirim = date('Y-m-d H:i:s');
        if (isset($_POST['status']) && is_array($_POST['status'])) {
            $stmt_siswa = $conn->prepare("
                INSERT INTO absensi (id_siswa, tanggal, status, waktu_kirim)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE status = VALUES(status), waktu_kirim = VALUES(waktu_kirim)
            ");
            if ($stmt_siswa === false) {
                throw new Exception("Prepare statement (absensi) failed: " . $conn->error);
            }
            foreach ($_POST['status'] as $id_siswa_post => $status_siswa) {
                $stmt_siswa->bind_param("isss", $id_siswa_post, $tanggal_post, $status_siswa, $waktu_kirim);
                $stmt_siswa->execute();
            }
            $stmt_siswa->close();
        }

        $conn->commit();
        $message = "Absensi berhasil disimpan.";
        $message_type = 'success';

    } catch (Exception $e) {
        $conn->rollback();
        $message = "Terjadi kesalahan: " . $e->getMessage();
        $message_type = 'danger';
    }
}

// Data untuk halaman
$kelas_list = [];
$kelas_result = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");
while ($row = $kelas_result->fetch_assoc()) $kelas_list[] = $row;

$mapel_list = [];
$mapel_query = $conn->prepare("SELECT m.id_mapel, m.nama_mapel
    FROM guru_mapel gm
    JOIN mapel m ON gm.id_mapel = m.id_mapel
    WHERE gm.id_guru = ?
    ORDER BY m.nama_mapel");
if ($mapel_query === false) {
    die("Prepare failed (mapel_query): " . htmlspecialchars($conn->error));
}
$mapel_query->bind_param("i", $id_guru);
$mapel_query->execute();
$mapel_result = $mapel_query->get_result();
while ($row = $mapel_result->fetch_assoc()) $mapel_list[] = $row;
$mapel_query->close();

$siswa_list = [];
$absensi_guru = null;
$absensi_siswa = [];

if ($filter_kelas > 0) {
    $stmt_siswa_list = $conn->prepare("SELECT id_siswa, nama_siswa, nis FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa");
    if ($stmt_siswa_list === false) {
        die("Prepare failed (stmt_siswa_list): " . htmlspecialchars($conn->error));
    }
    $stmt_siswa_list->bind_param("i", $filter_kelas);
    $stmt_siswa_list->execute();
    $result_siswa_list = $stmt_siswa_list->get_result();
    while ($row = $result_siswa_list->fetch_assoc()) $siswa_list[] = $row;
    $stmt_siswa_list->close();

    $stmt_absensi_guru = $conn->prepare("SELECT * FROM absensi_guru WHERE id_guru = ? AND id_kelas = ? AND tanggal = ? LIMIT 1");
    if ($stmt_absensi_guru === false) {
        die("Prepare failed (stmt_absensi_guru): " . htmlspecialchars($conn->error));
    }
    $stmt_absensi_guru->bind_param("iis", $id_guru, $filter_kelas, $filter_tanggal);
    $stmt_absensi_guru->execute();
    $absensi_guru = $stmt_absensi_guru->get_result()->fetch_assoc();
    $stmt_absensi_guru->close();

    $stmt_absensi_siswa = $conn->prepare("
        SELECT a.id_siswa, a.status 
        FROM absensi a 
        JOIN tb_siswa s ON a.id_siswa = s.id_siswa 
        WHERE s.id_kelas = ? AND a.tanggal = ?
    ");
    if ($stmt_absensi_siswa === false) {
        die("Prepare failed (stmt_absensi_siswa): " . htmlspecialchars($conn->error));
    }
    $stmt_absensi_siswa->bind_param("is", $filter_kelas, $filter_tanggal);
    $stmt_absensi_siswa->execute();
    $result_absensi_siswa = $stmt_absensi_siswa->get_result();
    while ($row = $result_absensi_siswa->fetch_assoc()) $absensi_siswa[$row['id_siswa']] = $row['status'];
    $stmt_absensi_siswa->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Absen Harian Guru - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css" rel="stylesheet">
    <style>
        .mapel-autocomplete { position: relative; }
        .mapel-suggestions {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            z-index: 1050;
            max-height: 280px;
            overflow-y: auto;
            background: #fff;
            border: 1px solid #ced4da;
            border-top: none;
            border-radius: 0 0 0.375rem 0.375rem;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.12);
            display: none;
        }
        .mapel-suggestions.show {
            display: block !important;
        }
        .mapel-suggestion { 
            padding: 0.75rem 0.75rem; 
            cursor: pointer; 
            border-bottom: 1px solid #f0f0f0;
            transition: background-color 0.15s ease;
        }
        .mapel-suggestion:last-child { border-bottom: none; }
        .mapel-suggestion:hover, .mapel-suggestion.active { 
            background: #e9f2ff; 
            color: #0c63e4;
        }
        .mapel-empty { 
            padding: 0.75rem 0.75rem; 
            color: #6c757d; 
            text-align: center;
        }
    </style>
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
            <div class="welcome-text"><i class="fas fa-user-check me-2"></i>Absen Harian Guru</div>
        </div>
        <div class="d-flex gap-2"><a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a></div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column">
            <div class="group-card">
                <h2 class="mb-4">Jurnal & Absensi Kelas</h2>
                <?php if ($message): ?><div class="alert alert-<?= $message_type ?>"><?= htmlspecialchars($message) ?></div><?php endif; ?>

                <form method="GET" class="row g-3 align-items-end bg-light p-3 rounded mb-4 border">
                    <div class="col-md-5">
                        <label for="filter_kelas" class="form-label">Kelas</label>
                        <select name="filter_kelas" id="filter_kelas" class="form-select" onchange="this.form.submit()">
                            <option value="">-- Pilih Kelas --</option>
                            <?php foreach ($kelas_list as $kelas): ?>
                            <option value="<?= $kelas['id_kelas'] ?>" <?= $filter_kelas == $kelas['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($kelas['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="filter_tanggal" class="form-label">Tanggal</label>
                        <input type="date" name="filter_tanggal" id="filter_tanggal" class="form-control" value="<?= htmlspecialchars($filter_tanggal) ?>" onchange="this.form.submit()">
                    </div>
                    <div class="col-md-2"><button type="submit" class="btn btn-primary w-100">Terapkan</button></div>
                </form>

                <?php if ($filter_kelas > 0): ?>
                <form method="POST">
                    <input type="hidden" name="id_kelas" value="<?= $filter_kelas ?>">
                    <input type="hidden" name="tanggal" value="<?= $filter_tanggal ?>">

                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white"><strong><i class="fas fa-chalkboard-teacher me-2"></i>Jurnal Mengajar Guru</strong></div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-3"><label class="form-label">Status Kehadiran</label><select name="status_kehadiran_guru" class="form-select" required><option value="Hadir" <?= ($absensi_guru['status_kehadiran'] ?? '') == 'Hadir' ? 'selected' : '' ?>>Hadir</option><option value="Tidak Hadir" <?= ($absensi_guru['status_kehadiran'] ?? '') == 'Tidak Hadir' ? 'selected' : '' ?>>Tidak Hadir</option><option value="Tugas" <?= ($absensi_guru['status_kehadiran'] ?? '') == 'Tugas' ? 'selected' : '' ?>>Memberi Tugas</option></select></div>
                                <div class="col-md-3 mapel-autocomplete">
                                    <label for="nama_mapel" class="form-label">Mata Pelajaran</label>
                                    <input type="text" id="nama_mapel" name="nama_mapel" class="form-control"
                                           placeholder="Ketik untuk cari..." autocomplete="off"
                                           value="<?php foreach ($mapel_list as $mapel) { if (($absensi_guru['id_mapel'] ?? 0) == $mapel['id_mapel']) { echo htmlspecialchars($mapel['nama_mapel']); break; } } ?>" required>
                                    <div id="daftar_mapel" class="mapel-suggestions" role="listbox">
                                        <?php if (!empty($mapel_list)): ?>
                                            <?php foreach ($mapel_list as $mapel): ?>
                                                <div class="mapel-suggestion" role="option"
                                                     data-id="<?= (int)$mapel['id_mapel'] ?>"
                                                     data-name="<?= htmlspecialchars($mapel['nama_mapel'], ENT_QUOTES, 'UTF-8') ?>"
                                                     tabindex="0">
                                                    <?= htmlspecialchars($mapel['nama_mapel']) ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="mapel-empty">Tidak ada mata pelajaran yang tersedia</div>
                                        <?php endif; ?>
                                    </div>
                                    <input type="hidden" name="id_mapel" id="id_mapel" value="<?= (int)($absensi_guru['id_mapel'] ?? 0) ?>" required>
                                </div>
                                <div class="col-md-3"><label class="form-label">Jam Mulai</label><input type="time" name="jam_mulai" class="form-control" value="<?= htmlspecialchars($absensi_guru['jam_mulai'] ?? '') ?>" required></div>
                                <div class="col-md-3"><label class="form-label">Jam Selesai</label><input type="time" name="jam_selesai" class="form-control" value="<?= htmlspecialchars($absensi_guru['jam_selesai'] ?? '') ?>" required></div>
                                <div class="col-12"><label class="form-label">Materi Pembahasan</label><textarea name="materi_pembahasan" class="form-control" rows="2" placeholder="Contoh: Membahas bab 3 tentang integral..."><?= htmlspecialchars($absensi_guru['materi_pembahasan'] ?? '') ?></textarea></div>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header bg-success text-white"><strong><i class="fas fa-users me-2"></i>Absensi Siswa</strong></div>
                        <div class="table-responsive">
                            <table class="table table-striped table-hover mb-0">
                                <thead class="table-dark"><tr><th>No</th><th>Nama Siswa</th><th class="text-center">Status</th></tr></thead>
                                <tbody>
                                    <?php $no = 1; foreach ($siswa_list as $siswa): 
                                        $id_s = $siswa['id_siswa'];
                                        // Ambil status dari database, jika tidak ada, default ke 'Hadir'.
                                        $status_dari_db = $absensi_siswa[$id_s] ?? 'Hadir';

                                        // Definisikan status yang memiliki tombol.
                                        $valid_statuses = ['Hadir', 'Izin', 'Sakit', 'Alfa', 'PKL'];
                                        // Jika status dari database tidak ada di daftar tombol yang valid (misal, status custom atau null), maka anggap sebagai 'Hadir'.
                                        $status_siswa = in_array($status_dari_db, $valid_statuses) ? $status_dari_db : 'Hadir';
                                    ?>
                                    <tr>
                                        <td><?= $no++ ?></td>
                                        <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                        <td class="text-center">
                                            <div class="btn-group" role="group">
                                                <?php 
                                                $statuses = [
                                                    'Hadir' => 'success',
                                                    'Izin' => 'info',
                                                    'Sakit' => 'warning',
                                                    'Alfa' => 'danger',
                                                    'PKL' => 'dark'
                                                ]; 
                                                ?>
                                                <?php foreach ($statuses as $s => $color): ?>
                                                <input type="radio" class="btn-check" name="status[<?= $id_s ?>]" id="status_<?= $s ?>_<?= $id_s ?>" value="<?= $s ?>" <?= $status_siswa == $s ? 'checked' : '' ?> autocomplete="off">
                                                <label class="btn btn-outline-<?= $color ?> btn-sm" for="status_<?= $s ?>_<?= $id_s ?>"><?= $s ?></label>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="mt-4 text-end">
                        <button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-save me-2"></i>Simpan Absensi</button>
                    </div>
                </form>
                <?php else: ?>
                <div class="alert alert-info text-center">Silakan pilih kelas dan tanggal untuk memulai absensi.</div>
                <?php endif; ?>
            </div>

            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>E-Poin - Sistem Informasi Akademik &copy; <?php echo date('Y'); ?>
            </footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const mapelInput = document.getElementById('nama_mapel');
        const mapelIdInput = document.getElementById('id_mapel');
        const mapelSuggestions = document.getElementById('daftar_mapel');
        const mapelOptions = mapelSuggestions ? Array.from(mapelSuggestions.querySelectorAll('.mapel-suggestion:not(.mapel-empty)')) : [];
        let activeMapelIndex = -1;

        function showMapelSuggestions() {
            if (!mapelSuggestions) return;
            
            const search = mapelInput.value.trim().toLowerCase();
            let visibleCount = 0;
            
            mapelOptions.forEach(option => {
                const matches = option.dataset.name.toLowerCase().includes(search) || search === '';
                option.style.display = matches ? '' : 'none';
                if (matches) visibleCount++;
            });
            
            // Hide empty message if there are visible options
            const emptyMsg = mapelSuggestions.querySelector('.mapel-empty');
            if (emptyMsg) {
                emptyMsg.style.display = (visibleCount === 0 && mapelOptions.length === 0) ? '' : 'none';
            }
            
            // Show suggestions if there are visible options
            if (visibleCount > 0) {
                mapelSuggestions.classList.add('show');
            } else if (mapelOptions.length === 0) {
                // Show only if no mapel exist (show empty message)
                mapelSuggestions.classList.add('show');
            } else {
                mapelSuggestions.classList.remove('show');
            }
            
            activeMapelIndex = -1;
        }

        function selectMapel(option) {
            if (option.classList.contains('mapel-empty')) return;
            mapelInput.value = option.dataset.name;
            mapelIdInput.value = option.dataset.id;
            mapelInput.setCustomValidity('');
            mapelSuggestions.classList.remove('show');
        }

        if (mapelInput && mapelIdInput && mapelSuggestions) {
            // Show suggestions on focus
            mapelInput.addEventListener('focus', function() {
                showMapelSuggestions();
            });
            
            // Filter suggestions on input
            mapelInput.addEventListener('input', function () {
                mapelIdInput.value = '';
                showMapelSuggestions();
            });
            
            // Click on suggestion
            mapelOptions.forEach(option => option.addEventListener('mousedown', function (event) {
                event.preventDefault();
                selectMapel(this);
            }));

            // Keyboard navigation
            mapelInput.addEventListener('keydown', function (event) {
                const visibleOptions = mapelOptions.filter(option => option.style.display !== 'none');
                
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    activeMapelIndex = event.key === 'ArrowDown'
                        ? Math.min(activeMapelIndex + 1, visibleOptions.length - 1)
                        : Math.max(activeMapelIndex - 1, 0);
                    
                    visibleOptions.forEach(option => option.classList.remove('active'));
                    if (visibleOptions[activeMapelIndex]) visibleOptions[activeMapelIndex].classList.add('active');
                } else if (event.key === 'Enter') {
                    if (visibleOptions[activeMapelIndex]) {
                        event.preventDefault();
                        selectMapel(visibleOptions[activeMapelIndex]);
                    }
                } else if (event.key === 'Escape') {
                    mapelSuggestions.classList.remove('show');
                }
            });

            // Form submission validation
            mapelInput.form.addEventListener('submit', function (event) {
                if (mapelOptions.length > 0 && !mapelIdInput.value) {
                    event.preventDefault();
                    mapelInput.setCustomValidity('Pilih mata pelajaran dari daftar.');
                    mapelInput.reportValidity();
                } else {
                    mapelInput.setCustomValidity('');
                }
            });

            // Close suggestions when clicking outside
            document.addEventListener('click', function (event) {
                if (!event.target.closest('.mapel-autocomplete')) {
                    mapelSuggestions.classList.remove('show');
                }
            });
        }

        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('active');
            document.getElementById('sidebarOverlay').classList.toggle('active');
        }
        function closeSidebar() {
            document.getElementById('sidebar').classList.remove('active');
            document.getElementById('sidebarOverlay').classList.remove('active');
        }
    </script>
</body>
</html>