<?php
session_start();
include '../../config/koneksi.php';

if (
    empty($_SESSION['login_siswa']) ||
    empty($_SESSION['student_login_verified']) ||
    !in_array($_SESSION['level'] ?? '', ['siswa', 'km'], true) ||
    empty($_SESSION['siswa_id'])
) {
    header("Location: ../../login_siswa.php");
    exit;
}

$id_siswa = $_SESSION['siswa_id'];
$nama_siswa = $_SESSION['nama_siswa'];
$database_siap = false;

// Ambil semua riwayat test siswa
$riwayat_test = [];
$create_table = "CREATE TABLE IF NOT EXISTS `test_kraepelin` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `id_siswa` int(11) NOT NULL,
    `skor_total` int(11) NOT NULL,
    `waktu_tempuh` int(11) NOT NULL,
    `speed_score` decimal(10,2) NOT NULL DEFAULT 0,
    `accuracy_score` decimal(5,2) NOT NULL DEFAULT 0,
    `consistency_score` decimal(5,2) NOT NULL DEFAULT 0,
    `tgl_test` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `id_siswa` (`id_siswa`),
    CONSTRAINT `fk_test_kraepelin_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `tb_siswa` (`id_siswa`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if (!$conn->query($create_table)) {
    die('Tabel test_kraepelin tidak dapat dibuat: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}
$database_siap = true;

// Tambahkan kolom metrik untuk database lama yang sudah memiliki tabel ini.
$metric_columns = [
    'speed_score' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
    'accuracy_score' => 'DECIMAL(5,2) NOT NULL DEFAULT 0',
    'consistency_score' => 'DECIMAL(5,2) NOT NULL DEFAULT 0'
];
foreach ($metric_columns as $column => $definition) {
    $column_check = $conn->query("SHOW COLUMNS FROM test_kraepelin LIKE '{$column}'");
    if ($column_check && $column_check->num_rows === 0) {
        $conn->query("ALTER TABLE test_kraepelin ADD COLUMN {$column} {$definition}");
    }
}

$stmt = $conn->prepare("SELECT * FROM test_kraepelin WHERE id_siswa = ? ORDER BY tgl_test DESC LIMIT 10");
if ($stmt) {
    $stmt->bind_param("i", $id_siswa);
    $stmt->execute();
    $riwayat_test = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$sudah_pernah_test = !empty($riwayat_test);
$already_take_test = false; // Selalu izinkan mengikuti test lagi

// Jika form disubmit
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$already_take_test) {
    $jawaban_data = json_decode($_POST['jawaban_data'] ?? '[]', true);
    $jawaban_data = is_array($jawaban_data) ? $jawaban_data : [];
    $jumlah_benar = 0;
    $total_soal = count($jawaban_data);
    $interval_soal = array_fill(0, 6, 0);

    foreach ($jawaban_data as $jawaban) {
        if (!empty($jawaban['benar'])) {
            $jumlah_benar++;
        }
        $interval = min(5, max(0, (int) floor(((float) ($jawaban['detik'] ?? 0)) / 10)));
        $interval_soal[$interval]++;
    }

    $waktu_tempuh = max(1, min(60, (int) ($_POST['waktu_tempuh'] ?? 0)));
    $skor_total = $jumlah_benar;
    $speed_score = round(($total_soal / $waktu_tempuh) * 60, 2);
    $accuracy_score = $total_soal > 0 ? round(($jumlah_benar / $total_soal) * 100, 2) : 0;
    if ($total_soal > 0) {
        $rata_rata_interval = array_sum($interval_soal) / count($interval_soal);
        $varians = 0;
        foreach ($interval_soal as $jumlah) {
            $varians += ($jumlah - $rata_rata_interval) ** 2;
        }
        $simpangan_baku = sqrt($varians / count($interval_soal));
        $consistency_score = round(max(0, min(100, (1 - ($simpangan_baku / $rata_rata_interval)) * 100)), 2);
    } else {
        $consistency_score = 0;
    }

    $stmt_insert = $conn->prepare("INSERT INTO test_kraepelin (id_siswa, skor_total, waktu_tempuh, speed_score, accuracy_score, consistency_score, tgl_test) VALUES (?, ?, ?, ?, ?, ?, NOW())");
    $stmt_insert->bind_param("iiiddd", $id_siswa, $skor_total, $waktu_tempuh, $speed_score, $accuracy_score, $consistency_score);
    $stmt_insert->execute();
    
    $already_take_test = true;
    $nilai_test = $skor_total;
    $message = "Test Kraepelin selesai! Anda berhasil menjawab {$skor_total} soal dalam waktu {$waktu_tempuh} detik.";
}

// Generate angka acak untuk test penjumlahan sederhana (hanya 2 angka yang terus bertukar)
$angka1 = rand(1, 9);
$angka2 = rand(1, 9);
// Simpan angka awal di session untuk digunakan selama test
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['angka_test_sekarang'] = [$angka1, $angka2];
$_SESSION['total_soal'] = 0;
$_SESSION['jawaban_benar'] = 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Test Kraepelin</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body { background: #eafaf7; min-height: 100vh; display: flex; }
.database-badge {
    position: fixed;
    top: 16px;
    right: 20px;
    z-index: 10;
    padding: 8px 14px;
    border: 1px solid #b7dfc0;
    border-radius: 999px;
    background: #e8f7ec;
    color: #176b2c;
    font-size: 0.85rem;
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(23, 107, 44, 0.14);
}
.sidebar {
    width: 260px; background: linear-gradient(180deg, #0b6e63 0%, #0a4d46 100%);
    color: #fff; padding: 24px 18px; display: flex; flex-direction: column; gap: 20px;
}
.sidebar-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.sidebar-toggle {
    display: none;
    background: rgba(255,255,255,0.14);
    color: #fff;
    border: 1px solid rgba(255,255,255,0.3);
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 1.1rem;
    cursor: pointer;
}
.brand { font-size: 1.4rem; font-weight: 700; margin-bottom: 12px; }
.nav-group { display: flex; flex-direction: column; gap: 10px; }
.nav-item {
    display: block; padding: 12px 14px; border-radius: 10px; text-decoration: none; color: #fff;
    background: rgba(255,255,255,0.08); font-weight: 600; transition: 0.2s ease;
}
.nav-item:hover, .nav-item.active { background: rgba(255,255,255,0.18); }
.nav-item.logout { background: #d95b5b; margin-top: 12px; }
.main {
    flex: 1; padding: 30px;
}
.topbar {
    background: #fff; border-radius: 16px; padding: 22px 28px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08);
    margin-bottom: 24px;
}
.topbar h1 { margin: 0; color: #0d544d; font-size: 1.8rem; }
.topbar p { margin: 8px 0 0; color: #5b6b6a; }
.content-card {
    background: #fff; border-radius: 16px; padding: 30px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08);
    margin-bottom: 24px;
}
.timer-box {
    background: #fff3cd; border: 2px solid #ffc107; border-radius: 12px; padding: 15px;
    text-align: center; font-size: 1.5rem; font-weight: 700; color: #856404;
    margin-bottom: 20px; max-width: 300px; margin-left: auto; margin-right: auto;
}
.info-text {
    background: #d1ecf1; border: 1px solid #bee5eb; border-radius: 10px; padding: 18px;
    margin-bottom: 25px; color: #0c5460;
}
.kraepelin-grid {
    display: grid; grid-template-columns: repeat(10, 1fr); gap: 5px; margin-bottom: 25px;
}
.number-cell {
    padding: 8px; text-align: center; background: #f8f9fa; border-radius: 6px;
    font-weight: 600; font-size: 1.1rem; border: 1px solid #dee2e6;
}
.answer-cell {
    padding: 5px; text-align: center;
}
.answer-input {
    width: 100%; padding: 6px; text-align: center; border: 1px solid #ced4da;
    border-radius: 4px; font-size: 1rem; font-weight: 600;
}
.penjumlahan-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    width: 100%;
    max-width: 280px;
    margin: 0 auto 30px;
    font-size: 2rem;
    font-weight: 700;
    scroll-margin: 24px;
}
.angka-pertama,
.angka-kedua {
    width: 100%;
    padding: 14px 20px;
    text-align: center;
    background: #f8f9fa;
    border: 2px solid #dee2e6;
    border-radius: 10px;
}
.tanda {
    line-height: 1;
}
.jawaban-input {
    display: block;
    width: 100%;
    max-width: 180px;
    min-height: 68px;
    padding: 12px;
    text-align: center;
    border: 2px solid #ced4da;
    border-radius: 10px;
    font-size: 2rem;
    font-weight: 700;
}
.riwayat-container {
    max-width: 100%;
    overflow: hidden;
}
.riwayat-table-wrap {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
.riwayat-table {
    min-width: 620px;
}
.btn-start {
    background: #28a745; color: #fff; border: none; padding: 14px 28px; border-radius: 10px;
    font-size: 1.05rem; font-weight: 600; cursor: pointer; transition: 0.3s;
    display: block; margin: 0 auto 20px;
}
.btn-start:hover { background: #218838; }
.btn-submit {
    background: #0b6e63; color: #fff; border: none; padding: 14px 28px; border-radius: 10px;
    font-size: 1.05rem; font-weight: 600; cursor: pointer; transition: 0.3s;
    display: none; margin: 0 auto;
}
.btn-submit:hover { background: #084f48; }
.result-box {
    background: #d4edda; border: 1px solid #c3e6cb; border-radius: 12px; padding: 20px;
    text-align: center; color: #155724; font-size: 1.2rem; font-weight: 600;
}
.btn-back {
    background: #6c757d; color: #fff; border: none; padding: 12px 24px; border-radius: 10px;
    text-decoration: none; display: inline-block; margin-top: 20px; font-weight: 600;
    transition: 0.3s;
}
.btn-back:hover { background: #5a6268; }
.hidden { display: none; }
.kraepelin-container { display: none; }
@media (max-width: 768px) {
    body { flex-direction: column; }
    .sidebar {
        width: 100%;
        padding: 12px 14px;
        gap: 0;
    }
    .sidebar-header { width: 100%; }
    .sidebar-toggle { display: block; }
    .sidebar .nav-group { display: none; width: 100%; margin-top: 12px; }
    .sidebar.mobile-open .nav-group { display: flex; }
    .sidebar.mobile-open { padding-bottom: 16px; }
    .brand { margin-bottom: 0; font-size: 1.1rem; }
    .main { width: 100%; padding: 12px; }
    .content-card { padding: 18px 14px; }
    .riwayat-container { padding: 14px !important; }
    .riwayat-table { font-size: 0.78rem; }
    .riwayat-table th,
    .riwayat-table td { padding: 8px !important; }
    .topbar h1 { font-size: 1.4rem; }
    .kraepelin-grid { grid-template-columns: repeat(5, 1fr); }
}
</style>
</head>
<body>
    <?php if ($database_siap): ?>
        <div class="database-badge" role="status">Tabel sudah siap</div>
    <?php endif; ?>
    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="brand">OSIS Dashboard</div>
            <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-expanded="false" aria-controls="sidebarNav">Menu</button>
        </div>
        <nav class="nav-group" id="sidebarNav">
            <a href="dashboard.php" class="nav-item">Dashboard</a>
            <a href="pemilihan.php?kategori=osis" class="nav-item">Pemilihan Ketua OSIS</a>
            <a href="pemilihan.php?kategori=mpk" class="nav-item">Pemilihan MPK</a>
            <a href="pemilihan.php?kategori=satgas" class="nav-item">Pemilihan Satgas</a>
            <a href="cek_fisik.php" class="nav-item">Cek Kondisi Fisik</a>
            <a href="asesmen_bpbk.php" class="nav-item">Asesmen BP BK</a>
            <a href="test_koran.php" class="nav-item active">Test Kraepelin</a>
            <a href="../../logout_siswa.php" class="nav-item logout">Logout</a>
        </nav>
    </aside>

    <main class="main">
        <div class="topbar">
            <h1>Test Kraepelin (Pauli Test)</h1>
            <p>Uji konsentrasi, kecepatan, dan ketahanan mental Anda melalui test Kraepelin</p>
        </div>

        <div class="content-card">
            <?php if ($already_take_test): ?>
                <div class="result-box">
                    <?php if (!empty($message)) echo $message; ?>
                    <div style="margin-top: 18px; display: grid; gap: 8px; text-align: left;">
                        <div>Speed (Kecepatan): <?php echo number_format($speed_score, 2); ?> soal/menit</div>
                        <div>Accuracy (Ketelitian): <?php echo number_format($accuracy_score, 2); ?>%</div>
                        <div>Consistency (Keajekan): <?php echo number_format($consistency_score, 2); ?>%</div>
                    </div>
                    <br>
                    <a href="dashboard.php" class="btn-back">Kembali ke Dashboard</a>
                </div>
            <?php else: ?>
                <?php if ($sudah_pernah_test): ?>
                <div class="riwayat-container" style="background: #f8f9fa; border-radius: 12px; padding: 20px; margin-bottom: 25px;">
                    <h3 style="margin-bottom: 15px; color: #0d544d;">Riwayat Test Anda</h3>
                    <div class="riwayat-table-wrap">
                    <table class="riwayat-table" style="width: 100%; border-collapse: collapse;">
                        <tr style="background: #0b6e63; color: #fff;">
                            <th style="padding: 12px; text-align: left; border-radius: 6px 0 0 6px;">Tanggal</th>
                            <th style="padding: 12px; text-align: left;">Speed</th>
                            <th style="padding: 12px; text-align: left;">Accuracy</th>
                            <th style="padding: 12px; text-align: left;">Consistency</th>
                            <th style="padding: 12px; text-align: left; border-radius: 0 6px 6px 0;">Waktu (detik)</th>
                        </tr>
                        <?php foreach ($riwayat_test as $riwayat): ?>
                        <tr style="border-bottom: 1px solid #dee2e6;">
                            <td style="padding: 10px;"><?php echo date('d/m/Y H:i', strtotime($riwayat['tgl_test'])); ?></td>
                            <td style="padding: 10px;"><?php echo number_format((float) $riwayat['speed_score'], 2); ?> soal/menit</td>
                            <td style="padding: 10px;"><?php echo number_format((float) $riwayat['accuracy_score'], 2); ?>%</td>
                            <td style="padding: 10px;"><?php echo number_format((float) $riwayat['consistency_score'], 2); ?>%</td>
                            <td style="padding: 10px;"><?php echo $riwayat['waktu_tempuh']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                    </div>
                </div>
                <?php endif; ?>

                <div id="pre-test" class="info-text">
                    <h3 style="margin-bottom: 10px;">📋 Petunjuk Pengerjaan Test Kraepelin:</h3>
                    <ol style="margin-left: 20px; line-height: 1.6;">
                        <li>Test ini mengukur kemampuan Anda untuk menjumlahkan angka dengan cepat dan akurat</li>
                        <li>Anda akan diberikan 2 angka, jumlahkan kedua angka tersebut</li>
                        <li>Masukkan hasil penjumlahan dan sistem akan menggenerate angka baru secara otomatis</li>
                        <li>Kerjakan secepat mungkin selama 60 detik, sistem akan otomatis mengumpulkan jawaban Anda</li>
                    </ol>
                </div>

                <button id="startBtn" class="btn-start">Mulai Test Kraepelin</button>
                
                <div id="kraepelinContainer" class="kraepelin-container">
                    <div class="timer-box">Waktu: <span id="timer">60</span> detik</div>
                    <div class="skor-container" style="background: #d1ecf1; border: 1px solid #bee5eb; border-radius: 10px; padding: 15px; margin-bottom: 20px; text-align: center; color: #0c5460;">
                        <p>Total Soal: <span id="totalSoal">0</span> | Jawaban Benar: <span id="jawabanBenar">0</span></p>
                    </div>
                    
                    <form method="POST" action="" id="kraepelinForm">
                        <input type="hidden" name="waktu_tempuh" id="waktuTempuh" value="0">
                        <input type="hidden" name="skor_total" id="skorTotal" value="0">
                        <input type="hidden" name="jawaban_data" id="jawabanData" value="[]">
                        <div class="penjumlahan-box">
                            <div class="angka-pertama" id="angkaPertama"><?php echo $angka1; ?></div>
                            <div class="tanda">+</div>
                            <div class="angka-kedua" id="angkaKedua"><?php echo $angka2; ?></div>
                            <div class="tanda">=</div>
                            <input type="text" name="jawaban" id="jawabanInput" maxlength="2" class="jawaban-input" autocomplete="off" autofocus>
                        </div>
                        <button type="button" id="submitBtn" class="btn-submit">Kirim Jawaban</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        const sidebar = document.querySelector('.sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        sidebarToggle.addEventListener('click', function() {
            const isOpen = sidebar.classList.toggle('mobile-open');
            sidebarToggle.setAttribute('aria-expanded', String(isOpen));
        });

        const jawabanBox = document.querySelector('.penjumlahan-box');
        const jawabanInputMobile = document.getElementById('jawabanInput');
        if (jawabanBox && jawabanInputMobile) {
            jawabanInputMobile.addEventListener('focus', function() {
                if (window.matchMedia('(max-width: 768px)').matches) {
                    window.setTimeout(function() {
                        jawabanBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }, 300);
                }
            });
        }

        <?php if (!$already_take_test): ?>
        // Variabel global untuk menyimpan skor
        let totalSoal = 0;
        let jawabanBenar = 0;
        let angka1, angka2;
        const jawabanData = [];
        let audioContext;

        function playCorrectSound() {
            if (!audioContext) {
                audioContext = new (window.AudioContext || window.webkitAudioContext)();
            }
            if (audioContext.state === 'suspended') {
                audioContext.resume();
            }

            const oscillator = audioContext.createOscillator();
            const gainNode = audioContext.createGain();
            const waktuMulai = audioContext.currentTime;

            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(660, waktuMulai);
            oscillator.frequency.setValueAtTime(880, waktuMulai + 0.08);
            gainNode.gain.setValueAtTime(0.0001, waktuMulai);
            gainNode.gain.exponentialRampToValueAtTime(0.16, waktuMulai + 0.02);
            gainNode.gain.exponentialRampToValueAtTime(0.0001, waktuMulai + 0.2);

            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);
            oscillator.start(waktuMulai);
            oscillator.stop(waktuMulai + 0.2);
        }

        // Update tampilan skor
        function updateSkor() {
            document.getElementById('totalSoal').textContent = totalSoal;
            document.getElementById('jawabanBenar').textContent = jawabanBenar;
            document.getElementById('skorTotal').value = jawabanBenar;
            document.getElementById('jawabanData').value = JSON.stringify(jawabanData);
        }

        // Generate angka baru
        function generateAngkaBaru() {
            angka1 = Math.floor(Math.random() * 9) + 1;
            angka2 = Math.floor(Math.random() * 9) + 1;
            document.getElementById('angkaPertama').textContent = angka1;
            document.getElementById('angkaKedua').textContent = angka2;
            document.getElementById('jawabanInput').value = '';
            document.getElementById('jawabanInput').focus();
        }

        // Mulai test saat klik tombol mulai
        document.getElementById('startBtn').addEventListener('click', function() {
            document.getElementById('pre-test').classList.add('hidden');
            this.classList.add('hidden');
            document.getElementById('kraepelinContainer').style.display = 'block';
            document.getElementById('submitBtn').style.display = 'block';
            
            let timeLeft = 60;
            const timerEl = document.getElementById('timer');
            const waktuTempuh = document.getElementById('waktuTempuh');
            const submitBtn = document.getElementById('submitBtn');
            const form = document.getElementById('kraepelinForm');
            const jawabanInput = document.getElementById('jawabanInput');

            function catatJawaban() {
                if (jawabanInput.value.trim() === '') {
                    return;
                }

                const jawaban = parseInt(jawabanInput.value, 10);
                const hasilSeharusnya = angka1 + angka2;
                const waktuJawaban = 60 - timeLeft;
                const benar = jawaban === hasilSeharusnya;

                totalSoal++;
                if (benar) {
                    jawabanBenar++;
                    playCorrectSound();
                }
                jawabanData.push({ benar: benar, detik: waktuJawaban });
                updateSkor();
            }
            
            // Inisialisasi angka pertama
            generateAngkaBaru();
            
            // Event listener untuk input jawaban
            jawabanInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    catatJawaban();
                    generateAngkaBaru();
                }
            });

            submitBtn.addEventListener('click', function() {
                catatJawaban();
                generateAngkaBaru();
            });

            form.addEventListener('submit', function() {
                catatJawaban();
                waktuTempuh.value = Math.max(1, 60 - timeLeft);
            });
            
            const timer = setInterval(function() {
                timeLeft--;
                waktuTempuh.value = 60 - timeLeft;
                timerEl.textContent = timeLeft;
                
                if (timeLeft <= 0) {
                    clearInterval(timer);
                    document.getElementById('skorTotal').value = jawabanBenar;
                    document.getElementById('jawabanData').value = JSON.stringify(jawabanData);
                    alert('Waktu habis! Jawaban Anda akan otomatis dikirim.');
                    form.submit();
                }
            }, 1000);
        });
        <?php endif; ?>
    </script>
</body>
</html>