<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    header("Location: ../login.php");
    exit;
}

$id_guru = $_SESSION['id_guru'];
$currentPage = 'input_cek_fisik.php';

// Periksa apakah guru mengajar PJOK
$is_pjok_guru = false;
$pjok_check = $conn->prepare("SELECT 1 FROM guru_mapel gm 
    JOIN mapel m ON gm.id_mapel = m.id_mapel 
    WHERE gm.id_guru = ? AND (
        LOWER(m.nama_mapel) LIKE '%pjok%' OR
        LOWER(m.nama_mapel) LIKE '%jasmani%' OR
        LOWER(m.nama_mapel) LIKE '%olahraga%'
    ) LIMIT 1");

if ($pjok_check) {
    $pjok_check->bind_param('i', $id_guru);
    $pjok_check->execute();
    $pjok_check->store_result();
    $is_pjok_guru = $pjok_check->num_rows > 0;
    $pjok_check->close();
}

if (!$is_pjok_guru) {
    header("Location: index.php");
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'search_siswa') {
    header('Content-Type: application/json; charset=utf-8');
    $keyword = trim($_GET['q'] ?? '');
    if (strlen($keyword) < 2) {
        echo json_encode([]);
        exit;
    }

    $gender_column_check = $conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'jenis_kelamin'");
    $gender_select = ($gender_column_check && $gender_column_check->num_rows > 0) ? 's.jenis_kelamin' : "'' AS jenis_kelamin";
    $stmt_search = $conn->prepare("SELECT s.id_siswa, s.nama_siswa, {$gender_select}, k.nama_kelas
        FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE s.nama_siswa LIKE ? ORDER BY s.nama_siswa LIMIT 15");
    if (!$stmt_search) {
        echo json_encode(['error' => 'Query pencarian gagal']);
        exit;
    }
    $search_value = '%' . $keyword . '%';
    $stmt_search->bind_param('s', $search_value);
    $stmt_search->execute();
    $search_result = $stmt_search->get_result();
    $search_rows = [];
    while ($row = $search_result->fetch_assoc()) {
        $search_rows[] = $row;
    }
    $stmt_search->close();
    echo json_encode($search_rows, JSON_UNESCAPED_UNICODE);
    exit;
}

// Setup table jika belum ada
$check_table = $conn->query("SHOW TABLES LIKE 'cek_fisik_siswa'");
if (!$check_table || $check_table->num_rows == 0) {
    include 'setup_cek_fisik_table.php';
}

$kategori = $_GET['kategori'] ?? 'lari_sprint';
$id_siswa_preselect = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
$valid_kategori = ['lari_sprint', 'pull_up', 'situp', 'vertical_jump', 'lari_jarak'];

if (!in_array($kategori, $valid_kategori)) {
    header("Location: cek_fisik_siswa.php");
    exit;
}

// Jika ada id_siswa yang dipilih, ambil datanya untuk pre-select
$preselected_siswa = null;
if ($id_siswa_preselect > 0) {
    $stmt = $conn->prepare("SELECT s.id_siswa, s.nama_siswa, s.jenis_kelamin, k.nama_kelas 
        FROM tb_siswa s 
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas 
        WHERE s.id_siswa = ?");
    if ($stmt) { // Pastikan prepare statement berhasil
        $stmt->bind_param('i', $id_siswa_preselect);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $preselected_siswa = $result->fetch_assoc();
        }
        $stmt->close();
    }
}

// Definisi kategori
$kategori_info = [
    'lari_sprint' => [
        'name' => 'Lari Sprint 60 Meter',
        'icon' => 'fas fa-dash',
        'field' => 'lari_sprint_detik',
        'unit' => 'detik',
        'description' => 'Masukkan waktu tempuh dalam satuan detik (misal: 8.5)'
    ],
    'pull_up' => [
        'name' => 'Pull Up (Putra) / Gantung Siku (Putri)',
        'icon' => 'fas fa-arrow-up',
        'field' => 'pull_up_putra_kali',
        'unit' => 'kali',
        'description' => 'Masukkan jumlah kali berhasil (untuk putri, gunakan gantung siku)'
    ],
    'situp' => [
        'name' => 'Sit Up 60 Detik',
        'icon' => 'fas fa-person',
        'field' => 'situp_kali',
        'unit' => 'kali',
        'description' => 'Masukkan jumlah kali dalam 60 detik'
    ],
    'vertical_jump' => [
        'name' => 'Vertical Jump',
        'icon' => 'fas fa-arrow-circle-up',
        'field' => 'vertical_jump_cm',
        'unit' => 'cm',
        'description' => 'Masukkan tinggi lompatan dalam cm'
    ],
    'lari_jarak' => [
        'name' => 'Lari Jarak Jauh (1200m Putra / 1000m Putri)',
        'icon' => 'fas fa-route',
        'field' => 'lari_1200m_detik',
        'unit' => 'detik',
        'description' => 'Masukkan waktu tempuh dalam satuan detik'
    ]
];

$info = $kategori_info[$kategori];

// Handle form submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_siswa = $_POST['id_siswa'] ?? null;
    $nilai = $_POST['nilai'] ?? null;
    $keterangan = $_POST['keterangan'] ?? '';
    $jenis_kelamin = $_POST['jenis_kelamin'] ?? null;

    if ($id_siswa && $nilai !== null && $nilai !== '') {
        try {
            // Check if student exists
            $check_siswa = $conn->prepare("SELECT id_siswa FROM tb_siswa WHERE id_siswa = ?");
            $check_siswa->bind_param('i', $id_siswa);
            $check_siswa->execute();
            $check_siswa->store_result();
            
            if ($check_siswa->num_rows > 0) {
                // Insert or update cek fisik data
                $sql = "INSERT INTO cek_fisik_siswa (id_siswa, id_guru, kategori_cek, " . $info['field'] . ", jenis_kelamin, keterangan) 
                        VALUES (?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE 
                        " . $info['field'] . " = VALUES(" . $info['field'] . "),
                        jenis_kelamin = VALUES(jenis_kelamin),
                        keterangan = VALUES(keterangan),
                        tanggal_input = CURRENT_TIMESTAMP";

                $stmt = $conn->prepare($sql);
                if ($stmt) {
                        // Determine data type for nilai based on kategori
                        // Bind parameters: id_siswa(i), id_guru(i), kategori(s), nilai(d for decimal), jenis_kelamin(s), keterangan(s)
                        $nilai_float = floatval($nilai);
                        $stmt->bind_param('iisdss', $id_siswa, $id_guru, $kategori, $nilai_float, $jenis_kelamin, $keterangan);
                    
                    if ($stmt->execute()) {
                        $message = 'Data cek fisik berhasil disimpan!';
                        $message_type = 'success';
                    } else {
                        $message = 'Error saat menyimpan data: ' . $stmt->error;
                        $message_type = 'danger';
                    }
                    $stmt->close();
                }
            } else {
                $message = 'Siswa tidak ditemukan!';
                $message_type = 'warning';
            }
            $check_siswa->close();
        } catch (Exception $e) {
            $message = 'Error: ' . $e->getMessage();
            $message_type = 'danger';
        }
    } else {
        $message = 'Silakan isi semua data yang diperlukan!';
        $message_type = 'warning';
    }
}

// Get siswa list
$siswa_list = [];
$query_siswa = "SELECT id_siswa, nama_siswa, jenis_kelamin FROM tb_siswa ORDER BY nama_siswa";
$result_siswa = $conn->query($query_siswa);
if ($result_siswa) {
    while ($row = $result_siswa->fetch_assoc()) {
        $siswa_list[] = $row;
    }
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input <?= $info['name'] ?> - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        .student-search-results {
            position: absolute;
            z-index: 10;
            width: 100%;
            max-height: 240px;
            overflow-y: auto;
            background: #fff;
            border: 1px solid #ced4da;
            border-radius: 0 0 .375rem .375rem;
            box-shadow: 0 .25rem .75rem rgba(0, 0, 0, .12);
        }

        .student-search-item {
            display: block;
            width: 100%;
            padding: .6rem .75rem;
            border: 0;
            background: #fff;
            text-align: left;
        }

        .student-search-item:hover,
        .student-search-item:focus {
            background: #f0f6ff;
            outline: 0;
        }
        .container-fb > .flex-grow-1 {
            min-width: 0;
        }
        .score-guide {
            line-height: 1.65;
        }
        @media (max-width: 576px) {
            .container-fb {
                margin-top: 8px;
                padding: 0 8px;
            }
            .container-fb > .flex-grow-1 > .p-4 {
                padding: .75rem !important;
            }
            .welcome-text {
                max-width: calc(100vw - 110px);
                font-size: 14px;
                white-space: normal;
            }
            .card-body {
                padding: .85rem;
            }
            .form-control,
            .btn {
                min-height: 44px;
            }
            .form-control[type="number"] {
                font-size: 16px;
            }
            .score-guide {
                font-size: .78rem;
                overflow-wrap: anywhere;
            }
            .student-search-item {
                min-height: 44px;
            }
            .form-check,
            .btn {
                margin-bottom: .35rem;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <button class="mobile-menu-btn me-2" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="<?= $info['icon'] ?> me-2"></i>
                <?= $info['name'] ?>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../logout.php" class="nav-icon" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include '_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column">
            <div class="p-4">
                <div class="mb-4">
                    <a href="cek_fisik_siswa.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-arrow-left me-1"></i> Kembali
                    </a>
                </div>

                <h3 class="mb-1"><i class="<?= $info['icon'] ?> me-2"></i><?= $info['name'] ?></h3>
                <p class="text-muted mb-4"><?= $info['description'] ?></p>

                <?php if (!empty($message)): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                    <?= $message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header bg-light">
                        <h5 class="mb-0">Input Data Cek Fisik</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="formCekFisik">
                            <div class="row mb-3">
                                <label class="col-md-3 col-form-label">Nama Siswa <span class="text-danger">*</span></label>
                                <div class="col-md-9">
                                    <div class="position-relative">
                                        <input type="search" id="nama_siswa" class="form-control" placeholder="Ketik nama siswa..." autocomplete="off" required>
                                        <input type="hidden" name="id_siswa" id="id_siswa" value="">
                                        <div id="studentSearchResults" class="student-search-results d-none" role="listbox"></div>
                                    </div>
                                    <small class="text-muted">Ketik minimal 2 huruf, lalu pilih siswa dari daftar.</small>
                                </div>
                            </div>

                            <input type="hidden" name="jenis_kelamin" id="jenis_kelamin" value="">

                            <div class="row mb-3">
                                <label class="col-md-3 col-form-label">
                                    Nilai (<?= $info['unit'] ?>) <span class="text-danger">*</span>
                                </label>
                                <div class="col-md-9">
                                    <input type="number" 
                                           name="nilai" 
                                           id="nilai" 
                                           class="form-control" 
                                           step="0.01" 
                                           min="0"
                                           placeholder="Masukkan nilai dalam <?= $info['unit'] ?>"
                                           required>
                                    <small class="text-muted">Format: angka desimal (misal: 8.5, 12, 45.25)</small>
                                    <?php if ($kategori === 'lari_sprint'): ?>
                                    <div class="score-guide mt-2 p-2 bg-light border rounded small">
                                        <strong>Putra:</strong> &le; 7,2 detik = 5 &middot; 7,3-8,3 = 4 &middot; 8,4-9,6 = 3 &middot; 9,7-11,0 = 2 &middot; &gt; 11,0 = 1<br>
                                        <strong>Putri:</strong> &le; 8,4 detik = 5 &middot; 8,5-9,8 = 4 &middot; 9,9-11,4 = 3 &middot; 11,5-13,4 = 2 &middot; &gt; 13,4 = 1
                                    </div>
                                    <div id="nilaiSprintBadge" class="badge text-bg-secondary mt-2">Nilai sprint belum dihitung</div>
                                    <?php endif; ?>
                                    <?php if ($kategori === 'pull_up'): ?>
                                    <div class="score-guide mt-2 p-2 bg-light border rounded small">
                                        <strong>Putra:</strong> &gt; 19 = 5 &middot; 14-18 = 4 &middot; 9-13 = 3 &middot; 5-8 = 2 &middot; 0-4 = 1<br>
                                        <strong>Putri:</strong> &gt; 41 = 5 &middot; 22-40 = 4 &middot; 10-21 = 3 &middot; 3-9 = 2 &middot; 0-2 = 1
                                    </div>
                                    <div id="nilaiPullUpBadge" class="badge text-bg-secondary mt-2">Nilai belum dihitung</div>
                                    <?php endif; ?>
                                    <?php if ($kategori === 'situp'): ?>
                                    <div class="score-guide mt-2 p-2 bg-light border rounded small">
                                        <strong>Putra:</strong> &gt; 41 = 5 &middot; 30-40 = 4 &middot; 21-29 = 3 &middot; 10-20 = 2 &middot; 0-9 = 1<br>
                                        <strong>Putri:</strong> &gt; 28 = 5 &middot; 20-27 = 4 &middot; 10-19 = 3 &middot; 3-9 = 2 &middot; 0-2 = 1
                                    </div>
                                    <div id="nilaiSitUpBadge" class="badge text-bg-secondary mt-2">Nilai belum dihitung</div>
                                    <?php endif; ?>
                                    <?php if ($kategori === 'vertical_jump'): ?>
                                    <div class="score-guide mt-2 p-2 bg-light border rounded small">
                                        <strong>Putra:</strong> &gt; 73 = 5 &middot; 60-72 = 4 &middot; 50-59 = 3 &middot; 39-49 = 2 &middot; 0-38 = 1<br>
                                        <strong>Putri:</strong> &gt; 50 = 5 &middot; 39-49 = 4 &middot; 31-38 = 3 &middot; 23-30 = 2 &middot; 0-22 = 1
                                    </div>
                                    <div id="nilaiVerticalJumpBadge" class="badge text-bg-secondary mt-2">Nilai belum dihitung</div>
                                    <?php endif; ?>
                                    <?php if ($kategori === 'lari_jarak'): ?>
                                    <div class="score-guide mt-2 p-2 bg-light border rounded small">
                                        <strong>Putra (1200 m):</strong> &le; 3.14 = 5 &middot; 3.15-3.25 = 4 &middot; 4.26-5.12 = 3 &middot; 5.13-6.33 = 2 &middot; &ge; 6.34 = 1<br>
                                        <strong>Putri (1000 m):</strong> &le; 3.52 = 5 &middot; 3.53-4.56 = 4 &middot; 4.57-5.58 = 3 &middot; 5.59-7.23 = 2 &middot; &ge; 7.24 = 1
                                    </div>
                                    <div id="nilaiLariJarakBadge" class="badge text-bg-secondary mt-2">Nilai belum dihitung</div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="row mb-3">
                                <label class="col-md-3 col-form-label">Keterangan</label>
                                <div class="col-md-9">
                                    <textarea name="keterangan" class="form-control" rows="3" placeholder="Catatan tambahan (opsional)"></textarea>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-9 offset-md-3">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save me-1"></i> Simpan Data
                                    </button>
                                    <a href="cek_fisik_siswa.php" class="btn btn-secondary">
                                        <i class="fas fa-times me-1"></i> Batal
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <footer class="text-center mt-3 py-3">
                <i class="fas fa-school me-2"></i>
                E-Poin - Sistem Informasi Akademik &copy; <?php echo date('Y'); ?>
            </footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('active');
            document.getElementById('sidebarOverlay').classList.toggle('active');
        }
        
        function closeSidebar() {
            document.getElementById('sidebar').classList.remove('active');
            document.getElementById('sidebarOverlay').classList.remove('active');
        }

        const studentNameInput = document.getElementById('nama_siswa');
        const studentIdInput = document.getElementById('id_siswa');
        const genderInput = document.getElementById('jenis_kelamin');
        const resultsBox = document.getElementById('studentSearchResults');
        const form = document.getElementById('formCekFisik');
        const sprintScoreBadge = document.getElementById('nilaiSprintBadge');
        const pullUpScoreBadge = document.getElementById('nilaiPullUpBadge');
        const sitUpScoreBadge = document.getElementById('nilaiSitUpBadge');
        const verticalJumpScoreBadge = document.getElementById('nilaiVerticalJumpBadge');
        const longRunScoreBadge = document.getElementById('nilaiLariJarakBadge');
        let searchRequestNumber = 0;

        function hideStudentResults() {
            resultsBox.classList.add('d-none');
            resultsBox.innerHTML = '';
        }

        function updateSprintScore() {
            if (!sprintScoreBadge) {
                return;
            }
            const sprintTime = parseFloat(document.getElementById('nilai').value);
            if (!sprintTime || sprintTime <= 0 || !genderInput.value) {
                sprintScoreBadge.className = 'badge text-bg-secondary mt-2';
                sprintScoreBadge.textContent = 'Nilai sprint belum dihitung';
                return;
            }

            let score;
            if (genderInput.value === 'L') {
                score = sprintTime <= 7.2 ? 5 : sprintTime <= 8.3 ? 4 : sprintTime <= 9.6 ? 3 : sprintTime <= 11 ? 2 : 1;
            } else if (genderInput.value === 'P') {
                score = sprintTime <= 8.4 ? 5 : sprintTime <= 9.8 ? 4 : sprintTime <= 11.4 ? 3 : sprintTime <= 13.4 ? 2 : 1;
            } else {
                sprintScoreBadge.className = 'badge text-bg-secondary mt-2';
                sprintScoreBadge.textContent = 'Jenis kelamin belum tersedia';
                return;
            }

            const badgeClass = score >= 4 ? 'text-bg-success' : score === 3 ? 'text-bg-warning' : 'text-bg-danger';
            sprintScoreBadge.className = `badge ${badgeClass} mt-2`;
            sprintScoreBadge.textContent = `Nilai Sprint ${genderInput.value === 'L' ? 'Putra' : 'Putri'}: ${score}`;
        }

        function updatePullUpScore() {
            if (!pullUpScoreBadge) {
                return;
            }
            const repetitions = parseInt(document.getElementById('nilai').value, 10);
            const gender = genderInput.value;
            if (Number.isNaN(repetitions) || repetitions < 0 || !gender) {
                pullUpScoreBadge.className = 'badge text-bg-secondary mt-2';
                pullUpScoreBadge.textContent = 'Nilai belum dihitung';
                return;
            }

            let score;
            if (gender === 'L') {
                score = repetitions > 19 ? 5 : repetitions >= 14 ? 4 : repetitions >= 9 ? 3 : repetitions >= 5 ? 2 : 1;
            } else if (gender === 'P') {
                score = repetitions > 41 ? 5 : repetitions >= 22 ? 4 : repetitions >= 10 ? 3 : repetitions >= 3 ? 2 : 1;
            } else {
                pullUpScoreBadge.className = 'badge text-bg-secondary mt-2';
                pullUpScoreBadge.textContent = 'Jenis kelamin belum tersedia';
                return;
            }

            const badgeClass = score >= 4 ? 'text-bg-success' : score === 3 ? 'text-bg-warning' : 'text-bg-danger';
            pullUpScoreBadge.className = `badge ${badgeClass} mt-2`;
            pullUpScoreBadge.textContent = `${gender === 'L' ? 'Nilai Pull Up' : 'Nilai Gantung Siku'}: ${score}`;
        }

        function updateSitUpScore() {
            if (!sitUpScoreBadge) {
                return;
            }
            const repetitions = parseInt(document.getElementById('nilai').value, 10);
            const gender = genderInput.value;
            if (Number.isNaN(repetitions) || repetitions < 0 || !gender) {
                sitUpScoreBadge.className = 'badge text-bg-secondary mt-2';
                sitUpScoreBadge.textContent = 'Nilai belum dihitung';
                return;
            }

            let score;
            if (gender === 'L') {
                score = repetitions > 41 ? 5 : repetitions >= 30 ? 4 : repetitions >= 21 ? 3 : repetitions >= 10 ? 2 : 1;
            } else if (gender === 'P') {
                score = repetitions > 28 ? 5 : repetitions >= 20 ? 4 : repetitions >= 10 ? 3 : repetitions >= 3 ? 2 : 1;
            } else {
                sitUpScoreBadge.className = 'badge text-bg-secondary mt-2';
                sitUpScoreBadge.textContent = 'Jenis kelamin belum tersedia';
                return;
            }

            const badgeClass = score >= 4 ? 'text-bg-success' : score === 3 ? 'text-bg-warning' : 'text-bg-danger';
            sitUpScoreBadge.className = `badge ${badgeClass} mt-2`;
            sitUpScoreBadge.textContent = `Nilai Sit Up: ${score}`;
        }

        function updateVerticalJumpScore() {
            if (!verticalJumpScoreBadge) {
                return;
            }
            const height = parseInt(document.getElementById('nilai').value, 10);
            const gender = genderInput.value;
            if (Number.isNaN(height) || height < 0 || !gender) {
                verticalJumpScoreBadge.className = 'badge text-bg-secondary mt-2';
                verticalJumpScoreBadge.textContent = 'Nilai belum dihitung';
                return;
            }

            let score;
            if (gender === 'L') {
                score = height > 73 ? 5 : height >= 60 ? 4 : height >= 50 ? 3 : height >= 39 ? 2 : 1;
            } else if (gender === 'P') {
                score = height > 50 ? 5 : height >= 39 ? 4 : height >= 31 ? 3 : height >= 23 ? 2 : 1;
            } else {
                verticalJumpScoreBadge.className = 'badge text-bg-secondary mt-2';
                verticalJumpScoreBadge.textContent = 'Jenis kelamin belum tersedia';
                return;
            }

            const badgeClass = score >= 4 ? 'text-bg-success' : score === 3 ? 'text-bg-warning' : 'text-bg-danger';
            verticalJumpScoreBadge.className = `badge ${badgeClass} mt-2`;
            verticalJumpScoreBadge.textContent = `Nilai Vertical Jump: ${score}`;
        }

        function updateLongRunScore() {
            if (!longRunScoreBadge) {
                return;
            }
            const runTime = parseFloat(document.getElementById('nilai').value);
            const gender = genderInput.value;
            if (Number.isNaN(runTime) || runTime <= 0 || !gender) {
                longRunScoreBadge.className = 'badge text-bg-secondary mt-2';
                longRunScoreBadge.textContent = 'Nilai belum dihitung';
                return;
            }

            let score;
            if (gender === 'L') {
                score = runTime <= 3.14 ? 5 : runTime <= 3.25 ? 4 : runTime <= 5.12 ? 3 : runTime <= 6.33 ? 2 : 1;
            } else if (gender === 'P') {
                score = runTime <= 3.52 ? 5 : runTime <= 4.56 ? 4 : runTime <= 5.58 ? 3 : runTime <= 7.23 ? 2 : 1;
            } else {
                longRunScoreBadge.className = 'badge text-bg-secondary mt-2';
                longRunScoreBadge.textContent = 'Jenis kelamin belum tersedia';
                return;
            }

            const badgeClass = score >= 4 ? 'text-bg-success' : score === 3 ? 'text-bg-warning' : 'text-bg-danger';
            longRunScoreBadge.className = `badge ${badgeClass} mt-2`;
            longRunScoreBadge.textContent = `Nilai Lari Jarak: ${score}`;
        }

        async function renderStudentResults() {
            const keyword = studentNameInput.value.trim();

            if (keyword.length < 2) {
                hideStudentResults();
                return;
            }

            const requestNumber = ++searchRequestNumber;
            try {
                const response = await fetch(`input_cek_fisik.php?action=search_siswa&kategori=<?= rawurlencode($kategori) ?>&q=${encodeURIComponent(keyword)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const matches = await response.json();
                if (requestNumber !== searchRequestNumber || studentNameInput.value.trim() !== keyword) {
                    return;
                }
                resultsBox.innerHTML = '';

                matches.forEach((student) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'student-search-item';
                    button.setAttribute('role', 'option');
                    const name = document.createElement('span');
                    name.textContent = student.nama_siswa;
                    const details = document.createElement('small');
                    details.className = 'text-muted';
                    details.textContent = ` (${student.nama_kelas || 'Kelas belum diatur'} | ${student.jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan'})`;
                    button.append(name, details);
                    button.addEventListener('click', () => {
                        studentNameInput.value = student.nama_siswa;
                        studentIdInput.value = student.id_siswa;
                        genderInput.value = student.jenis_kelamin || '';
                        updateSprintScore();
                        updatePullUpScore();
                        updateVerticalJumpScore();
                        updateLongRunScore();
                        hideStudentResults();
                    });
                    resultsBox.appendChild(button);
                });

                resultsBox.classList.toggle('d-none', matches.length === 0);
            } catch (error) {
                hideStudentResults();
            }
        }

        studentNameInput.addEventListener('input', () => {
            studentIdInput.value = '';
            genderInput.value = '';
            renderStudentResults();
        });
        studentNameInput.addEventListener('focus', renderStudentResults);
        document.getElementById('nilai').addEventListener('input', updateSprintScore);
        document.getElementById('nilai').addEventListener('input', updatePullUpScore);
        document.getElementById('nilai').addEventListener('input', updateSitUpScore);
        document.getElementById('nilai').addEventListener('input', updateVerticalJumpScore);
        document.getElementById('nilai').addEventListener('input', updateLongRunScore);
        document.addEventListener('click', (event) => {
            if (!event.target.closest('.position-relative')) {
                hideStudentResults();
            }
        });
        form.addEventListener('submit', (event) => {
            if (!studentIdInput.value) {
                event.preventDefault();
                studentNameInput.setCustomValidity('Pilih siswa dari daftar autocomplete.');
                studentNameInput.reportValidity();
            } else {
                studentNameInput.setCustomValidity('');
            }
        });
        studentNameInput.addEventListener('input', () => studentNameInput.setCustomValidity(''));
        
        // Jika ada siswa yang sudah dipilih (preselected) dari halaman sebelumnya
         <?php if ($preselected_siswa): ?>
         // Isi data siswa yang dipilih
         document.getElementById('id_siswa').value = <?= $preselected_siswa['id_siswa'] ?>;
         document.getElementById('nama_siswa').value = '<?= htmlspecialchars($preselected_siswa['nama_siswa']) ?>';
         document.getElementById('jenis_kelamin').value = '<?= htmlspecialchars($preselected_siswa['jenis_kelamin'] ?? '') ?>';
         // Update tampilan nama siswa yang sudah dipilih
         genderInput.value = '<?= htmlspecialchars($preselected_siswa['jenis_kelamin'] ?? '') ?>';
         // Jalankan update skor untuk menampilkan perhitungan awal jika nilai sudah diisi
         if (document.getElementById('nilai').value) {
             updateSprintScore();
             updatePullUpScore();
             updateSitUpScore();
             updateVerticalJumpScore();
             updateLongRunScore();
         }
         <?php endif; ?>
    </script>
</body>
</html>