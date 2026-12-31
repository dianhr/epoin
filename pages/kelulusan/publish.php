<?php
include '../../config/koneksi.php';

// AJAX handler untuk autocomplete
if (isset($_GET['ajax']) && $_GET['ajax'] == 'search' && isset($_GET['q'])) {
    header('Content-Type: application/json');
    $query = '%' . trim($_GET['q']) . '%';
    
    // Validasi status publish
    $settingPublish = $conn->query("SELECT status_publish, tahun_ajaran FROM setting_kelulusan WHERE status_publish = 1 ORDER BY tahun_ajaran DESC LIMIT 1")->fetch_assoc();
    
    if (!$settingPublish) {
        echo json_encode([]);
        exit;
    }
    
    $stmt = $conn->prepare("
        SELECT DISTINCT s.nis, s.nama_siswa, k.nama_kelas
        FROM tb_siswa s
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        JOIN kelulusan kel ON s.nis = kel.nis
        WHERE (s.nis LIKE ? OR s.nama_siswa LIKE ?)
        AND kel.tahun_ajaran = ?
        AND k.nama_kelas LIKE 'XII%'
        ORDER BY s.nama_siswa
        LIMIT 10
    ");
    
    $stmt->bind_param("sss", $query, $query, $settingPublish['tahun_ajaran']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = [
            'nis' => $row['nis'],
            'nama_siswa' => $row['nama_siswa'],
            'nama_kelas' => $row['nama_kelas'],
            'label' => $row['nis'] . ' - ' . $row['nama_siswa'] . ' (' . $row['nama_kelas'] . ')'
        ];
    }
    
    echo json_encode($data);
    exit;
}

$settingPublish = $conn->query("SELECT status_publish, nama_kepsek, nip_kepsek, tanggal_pengumuman, tahun_ajaran FROM setting_kelulusan ORDER BY tahun_ajaran DESC LIMIT 1")->fetch_assoc();

if (!$settingPublish || $settingPublish['status_publish'] != 1) {
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <title>Pengumuman Kelulusan</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
        <style>
            body {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            }
            .announcement-card {
                background: white;
                border-radius: 15px;
                box-shadow: 0 15px 35px rgba(0,0,0,0.1);
                padding: 40px;
                max-width: 500px;
                text-align: center;
                animation: fadeIn 0.8s ease-out;
            }
            @keyframes fadeIn {
                from { opacity: 0; transform: translateY(20px); }
                to { opacity: 1; transform: translateY(0); }
            }

                                /* Penyesuaian Desain Ulang untuk Mobile */
        @media (max-width: 576px) {
            /* 1. Atur container terluar sebagai satu-satunya sumber padding */
            .container {
                width: 100%;
                max-width: 100%;
                padding: 0 15px; /* Jarak aman 15px dari tepi layar */
            }
            
            /* 2. Hapus padding dari pembungkus di dalamnya untuk memaksimalkan ruang */
            .result-card .card-body {
                padding: 0;
            }

            /* 3. Atur ulang layout SKL agar lebih rapi dan modern */
            .skl-paper {
                padding: 0;
                border: none;
                box-shadow: none;
                background: none; /* Hilangkan latar belakang putih kertas */
            }

            .kop-surat {
                padding-bottom: 15px;
                margin-bottom: 15px;
            }

            /* 4. Atur blok tanda tangan */
            .signature {
                float: none;
                width: 100%; /* Gunakan lebar penuh */
                margin: 30px auto 0;
                text-align: center; /* Pusatkan teks di dalam blok tanda tangan */
            }

            /* 5. KUNCI UTAMA: Paksa nama kepala sekolah untuk tidak turun baris */
            .signature p[style*="underline"] {
                white-space: nowrap;     /* Larang teks pindah baris */
                overflow: hidden;        /* Sembunyikan teks yang meluap */
                text-overflow: ellipsis; /* Tampilkan "..." jika teks terlalu panjang */
            }
        }




            .school-logo {
                width: 80px;
                height: 80px;
                background: linear-gradient(135deg, #667eea, #764ba2);
                border-radius: 50%;
                margin: 0 auto 20px;
                display: flex;
                align-items: center;
                justify-content: center;
                color: white;
                font-size: 30px;
            }
        </style>
    </head>
    <body>
        <div class="announcement-card">
            <div class="school-logo">
                <i class="bi bi-mortarboard"></i>
            </div>
            <h3 class="text-muted">PENGUMUMAN KELULUSAN</h3>
            <h5>SMKN 1 CIKAMPEK</h5>
            <div class="alert alert-info mt-4">
                <h5><i class="bi bi-info-circle"></i> Informasi</h5>
                <p class="mb-0">Pengumuman kelulusan akan segera dibuka.</p>
                <p>Silakan kembali lagi nanti untuk melihat hasil kelulusan.</p>
            </div>
            <hr>
            <small class="text-muted">
                <i class="bi bi-shield-check"></i> Sistem Informasi Akademik<br>
               
            </small>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$search_result = null;
$error_message = '';
$search_type = '';

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nisn_nis'])) {
    $input = trim($_POST['nisn_nis']);
    if (!empty($input)) {
        $search_type = 'nis';
        $stmt = $conn->prepare("
            SELECT s.nis, s.nama_siswa, k.nama_kelas, kel.status, kel.tahun_ajaran,
                   sk.nama_kepsek, sk.nip_kepsek, sk.tanggal_pengumuman
            FROM tb_siswa s
            JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            JOIN kelulusan kel ON s.nis = kel.nis
            JOIN setting_kelulusan sk ON kel.tahun_ajaran = sk.tahun_ajaran
            WHERE s.nis = ?
              AND sk.status_publish = 1
              AND sk.tahun_ajaran = ( 
                  SELECT tahun_ajaran FROM setting_kelulusan
                  WHERE status_publish = 1
                  ORDER BY tahun_ajaran DESC
                  LIMIT 1
              )
        ");
        if ($stmt === false) {
            $error_message = 'Database error: ' . htmlspecialchars($conn->error);
        } else {
            $stmt->bind_param("s", $input);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $search_result = $result->fetch_assoc();
                if ($search_result['tanggal_pengumuman']) {
                    $search_result['tanggal_formatted'] = date('d F Y', strtotime($search_result['tanggal_pengumuman']));
                    $search_result['hari'] = date('l', strtotime($search_result['tanggal_pengumuman']));
                }
                $stats = $conn->query("
                    SELECT
                        COUNT(*) as total_siswa,
                        SUM(CASE WHEN status = 'LULUS' THEN 1 ELSE 0 END) as total_lulus,
                        SUM(CASE WHEN status = 'TIDAK LULUS' THEN 1 ELSE 0 END) as total_tidak_lulus
                    FROM kelulusan k
                    JOIN setting_kelulusan sk ON k.tahun_ajaran = sk.tahun_ajaran
                    WHERE sk.status_publish = 1
                ")->fetch_assoc();
                $search_result['stats'] = $stats;
            } else {
                $error_message = 'Data tidak ditemukan. Pastikan NIS yang Anda masukkan benar.';
            }
            $stmt->close();
        }
    } else {
        $error_message = 'Silakan masukkan NIS.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengumuman Kelulusan - SMKN 1 CIKAMPEK</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-container {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 20px;
        }
        .search-card, .result-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            padding: 40px;
            max-width: 500px;
            width: 100%;
            text-align: center;
            animation: fadeIn 0.8s ease-out;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .school-logo {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 30px;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        .form-control {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            transition: all 0.3s ease;
        }
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            border: none;
            border-radius: 10px;
            padding: 10px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        .result-card {
            max-width: 600px;
        }
        .status-lulus {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            padding: 15px;
            border-radius: 10px;
            font-size: 1.2rem;
            font-weight: bold;
            margin: 20px 0;
            animation: bounce 1s ease-in-out;
        }
        .status-tidak-lulus {
            background: linear-gradient(135deg, #dc3545, #fd7e14);
            color: white;
            padding: 15px;
            border-radius: 10px;
            font-size: 1.2rem;
            font-weight: bold;
            margin: 20px 0;
            animation: shake 0.5s ease-in-out;
        }
        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(-10px); }
            60% { transform: translateY(-5px); }
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }
        .student-info {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin: 20px 0;
            text-align: left;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #dee2e6;
        }
        .info-row:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        .info-label {
            font-weight: 600;
            color: #495057;
        }
        .info-value {
            color: #212529;
        }
        .signature-section {
            margin-top: 40px;
            text-align: right;
        }
        .signature-box {
            display: inline-block;
            text-align: center;
        }
        .new-search-btn {
            margin-top: 20px;
        }
        .stats-card {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            padding: 15px;
            border-radius: 10px;
            margin: 20px 0;
        }
        .stat-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }
        .stat-item:last-child {
            margin-bottom: 0;
        }
        .search-hint {
            font-size: 0.9rem;
            color: #6c757d;
            margin-top: 10px;
        }
        .loading-spinner {
            display: none;
            margin: 20px auto;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <?php if ($search_result): ?>
            <div class="result-card">
                <div class="school-logo">
                    <i class="bi bi-mortarboard"></i>
                </div>
                <h3 class="text-muted">PENGUMUMAN KELULUSAN</h3>
                <h5>SMKN 1 CIKAMPEK</h5>
                <?php if ($search_result['status'] == 'LULUS'): ?>
                    <div class="status-lulus">
                        <i class="bi bi-check-circle-fill"></i> SELAMAT! ANDA DINYATAKAN LULUS
                    </div>
                <?php else: ?>
                    <div class="status-tidak-lulus">
                        <i class="bi bi-x-circle-fill"></i> ANDA DINYATAKAN TIDAK LULUS
                    </div>
                <?php endif; ?>
                <div class="student-info">
                    <div class="info-row">
                        <span class="info-label">NIS</span>
                        <span class="info-value"><?= htmlspecialchars($search_result['nis']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Nama Siswa</span>
                        <span class="info-value"><?= htmlspecialchars($search_result['nama_siswa']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Kelas</span>
                        <span class="info-value"><?= htmlspecialchars($search_result['nama_kelas']) ?></span>
                    </div>

                <div class="stats-card">
                    <h6 class="text-center mb-3">Statistik Kelulusan</h6>
                    <div class="stat-item">
                        <span><i class="bi bi-people-fill text-primary"></i> Total Siswa</span>
                        <strong><?= $search_result['stats']['total_siswa'] ?></strong>
                    </div>

                <div class="signature-section">
                    <p class="mb-0">Cikampek, <?= htmlspecialchars($search_result['tanggal_formatted']) ?></p>
                    <p>Kepala Sekolah,</p>
                    <br><br>
                    <div class="signature-box">
                        <strong><u><?= htmlspecialchars($search_result['nama_kepsek']) ?></u></strong><br>
                        <span>NIP. <?= htmlspecialchars($search_result['nip_kepsek']) ?></span>
                    </div>

                <div class="new-search-btn">
                    <a href="publish.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Cek Siswa Lain
                    </a>
                </div>
        <?php else: ?>
            <div class="search-card">
                <div class="school-logo">
                    <i class="bi bi-mortarboard"></i>
                </div>
                <h3 class="text-muted">PENGUMUMAN KELULUSAN</h3>
                <h5>SMKN 1 CIKAMPEK</h5>
                
                <?php if ($error_message): ?>
                    <div class="alert alert-danger mt-3"><i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?></div>
                <?php endif; ?>

                <form action="publish.php" method="POST" class="mt-4" onsubmit="document.querySelector('.loading-spinner').style.display = 'block'; document.querySelector('button[type=submit]').disabled = true;">
                    <div class="mb-3">
                        <input type="text" class="form-control form-control-lg" id="nisn_nis" name="nisn_nis" placeholder="Masukkan NIS Anda" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg w-100">Cek Hasil Kelulusan</button>
                    <div class="spinner-border text-primary loading-spinner" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </form>
                <hr>
                <small class="text-muted">
                    <i class="bi bi-shield-check"></i> Sistem Informasi Akademik
                </small>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
