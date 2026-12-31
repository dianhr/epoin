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
$asesmen_baru_selesai = isset($_GET['status']) && $_GET['status'] === 'selesai';

// Siapkan tabel dan ambil asesmen yang sudah dikerjakan per jadwal.
$asesmen_selesai = [];
$check_table = $conn->query("SHOW TABLES LIKE 'asesmen_bpbk'");
if ($check_table->num_rows === 0) {
    $create_table = "CREATE TABLE IF NOT EXISTS `asesmen_bpbk` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_siswa` int(11) NOT NULL,
        `id_jadwal` int(11) NULL,
        `hasil_asesmen` varchar(255) NOT NULL,
        `tgl_asesmen` datetime NOT NULL,
        `total_skor` int(11) NOT NULL,
        PRIMARY KEY (`id`),
        KEY `id_siswa` (`id_siswa`),
        KEY `id_jadwal` (`id_jadwal`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$conn->query($create_table)) {
        die('Tabel asesmen_bpbk tidak dapat dibuat: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
    }
} else {
    $column_check = $conn->query("SHOW COLUMNS FROM asesmen_bpbk LIKE 'id_jadwal'");
    if ($column_check && $column_check->num_rows === 0) {
        $conn->query("ALTER TABLE asesmen_bpbk ADD COLUMN id_jadwal INT NULL AFTER id_siswa");
    }
    // Migrasikan tabel lama agar satu siswa dapat memiliki hasil untuk banyak jadwal.
    $index_check = $conn->query("SHOW INDEX FROM asesmen_bpbk WHERE Key_name = 'id_siswa'");
    if ($index_check && $index_check->num_rows > 0) {
        $conn->query("ALTER TABLE asesmen_bpbk DROP INDEX id_siswa");
    }
}

$stmt = $conn->prepare("SELECT id_jadwal, hasil_asesmen, tgl_asesmen, total_skor FROM asesmen_bpbk WHERE id_siswa = ?");
if ($stmt) {
    $stmt->bind_param("i", $id_siswa);
    $stmt->execute();
    $asesmen_result = $stmt->get_result();
    while ($row = $asesmen_result->fetch_assoc()) {
        if ((int)$row['id_jadwal'] > 0) {
            $asesmen_selesai[(int)$row['id_jadwal']] = $row;
        }
    }
    $stmt->close();
}

// Jika form disubmit
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jawaban = $_POST['jawaban'] ?? [];
    $id_jadwal_post = isset($_POST['id_jadwal']) ? (int)$_POST['id_jadwal'] : 0;
    $id_jenis_post = isset($_POST['id_jenis_asesmen']) ? (int)$_POST['id_jenis_asesmen'] : 0;
    $sudah_dikerjakan = isset($asesmen_selesai[$id_jadwal_post]);
    $skor = 0;
    $max_skor = 0;

    // Muat soal dari bank untuk jenis asesmen yang dikerjakan
    $soal_list = [];
    if ($id_jadwal_post > 0 && $id_jenis_post > 0 && !$sudah_dikerjakan) {
        $st_soal = $conn->prepare("SELECT * FROM bk_soal_asesmen WHERE id_jenis_asesmen = ? AND is_active = 1 ORDER BY id ASC");
        $st_soal->bind_param("i", $id_jenis_post);
        $st_soal->execute();
        $res_soal = $st_soal->get_result();
        while ($r_soal = $res_soal->fetch_assoc()) $soal_list[] = $r_soal;
        $st_soal->close();
    }

    foreach ($soal_list as $soal) {
        $sid = (int)$soal['id'];
        $tipe = $soal['jenis_soal'];
        $bobot = max(1, (int)$soal['bobot']);
        $jawab = trim($jawaban[$sid] ?? '');

        if ($tipe === 'skala_likert') {
            $w = (int)$jawab;
            if ($w >= 1 && $w <= 5) { $skor += $w * $bobot; }
            $max_skor += 5 * $bobot;
        } elseif ($tipe === 'pilihan_ganda' || $tipe === 'benar_salah') {
            $jawaban_benar = strtoupper(trim($soal['jawaban_benar'] ?? ''));
            if ($tipe === 'benar_salah') {
                $label = (strtoupper($jawab) === 'A') ? 'BENAR' : ((strtoupper($jawab) === 'B') ? 'SALAH' : strtoupper($jawab));
                if ($label === $jawaban_benar) $skor += $bobot;
            } else {
                if (strtoupper($jawab) === $jawaban_benar) $skor += $bobot;
            }
            $max_skor += $bobot;
        } else {
            // isian / esai: tidak discer otomatis
            $max_skor += $bobot;
        }
    }

    // Tentukan hasil asesmen berdasarkan persentase skor
    $pct = $max_skor > 0 ? round(($skor / $max_skor) * 100) : 0;
    if ($pct >= 80) {
        $hasil = "Kondisi psikologis sangat baik";
    } elseif ($pct >= 60) {
        $hasil = "Kondisi psikologis baik";
    } elseif ($pct >= 40) {
        $hasil = "Perlu pendampingan lebih lanjut";
    } else {
        $hasil = "Membutuhkan bimbingan intensif dari BP BK";
    }

    if (!$sudah_dikerjakan && $id_jadwal_post > 0) {
        $stmt_insert = $conn->prepare("INSERT INTO asesmen_bpbk (id_siswa, id_jadwal, hasil_asesmen, tgl_asesmen, total_skor) VALUES (?, ?, ?, NOW(), ?)");
        $stmt_insert->bind_param("iisi", $id_siswa, $id_jadwal_post, $hasil, $skor);
        $stmt_insert->execute();
        $stmt_insert->close();
    }

    header('Location: asesmen_bpbk.php?status=selesai');
    exit;
}

// ===================== JADWAL ASESMEN BERLAKU VOOR SISWA =====================
$id_kelas_siswa = null;
$stmt_k = $conn->prepare("SELECT id_kelas FROM tb_siswa WHERE id_siswa = ?");
$stmt_k->bind_param("i", $id_siswa);
$stmt_k->execute();
$kelas_row = $stmt_k->get_result()->fetch_assoc();
$stmt_k->close();
if ($kelas_row) $id_kelas_siswa = $kelas_row['id_kelas'];

$daftar_jadwal = [];
if ($id_kelas_siswa) {
    $stmt_j = $conn->prepare("
        SELECT a.*, j.nama_jenis,
               (SELECT COUNT(*) FROM bk_soal_asesmen s WHERE s.id_jenis_asesmen = a.id_jenis_asesmen) AS jumlah_soal_tersedia,
               (SELECT COUNT(*) FROM bk_soal_asesmen s WHERE s.id_jenis_asesmen = a.id_jenis_asesmen AND s.is_active = 1) AS jumlah_soal_dikerjakan
        FROM bk_jadwal_asesmen a
        LEFT JOIN bk_jenis_asesmen j ON a.id_jenis_asesmen = j.id
        WHERE a.status = 'aktif'
          AND a.tanggal_mulai <= CURDATE()
          AND (a.tanggal_selesai IS NULL OR a.tanggal_selesai >= CURDATE())
          AND (a.target_kelas IS NULL OR a.target_kelas = '' OR FIND_IN_SET(?, a.target_kelas))
        ORDER BY a.tanggal_mulai ASC, a.id ASC
    ");
    if ($stmt_j) {
        $stmt_j->bind_param("i", $id_kelas_siswa);
        $stmt_j->execute();
        $res_j = $stmt_j->get_result();
        while ($row_j = $res_j->fetch_assoc()) $daftar_jadwal[] = $row_j;
        $stmt_j->close();
    }
}

$hasil_jadwal_id = isset($_GET['hasil']) ? (int)$_GET['hasil'] : 0;
$hasil_terpilih = $hasil_jadwal_id > 0 ? ($asesmen_selesai[$hasil_jadwal_id] ?? null) : null;
$judul_hasil = '';
if ($hasil_terpilih) {
    foreach ($daftar_jadwal as $jadwal) {
        if ((int)$jadwal['id'] === $hasil_jadwal_id) {
            $judul_hasil = $jadwal['judul'];
            break;
        }
    }
}

// Jadwal terpilih via tombol "Kerjakan Asesmen"
$kerjakan_id = isset($_GET['kerjakan']) ? (int)$_GET['kerjakan'] : 0;
$jadwal_terpilih = null;
if ($kerjakan_id > 0) {
    foreach ($daftar_jadwal as $j) {
        if ($j['id'] == $kerjakan_id && !isset($asesmen_selesai[$kerjakan_id])) {
            $jadwal_terpilih = $j;
            break;
        }
    }
}

// Muat soal aktif dari bank untuk jenis asesmen yang dikerjakan
$daftar_soal_asesmen = [];
if ($jadwal_terpilih) {
    $st_soal = $conn->prepare("SELECT * FROM bk_soal_asesmen WHERE id_jenis_asesmen = ? AND is_active = 1 ORDER BY id ASC");
    if ($st_soal) {
        $id_jenis_terpilih = (int)$jadwal_terpilih['id_jenis_asesmen'];
        $st_soal->bind_param("i", $id_jenis_terpilih);
        $st_soal->execute();
        $res_soal = $st_soal->get_result();
        while ($r_soal = $res_soal->fetch_assoc()) $daftar_soal_asesmen[] = $r_soal;
        $st_soal->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Asesmen BP BK</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body { background: #eafaf7; min-height: 100vh; display: flex; }
.sidebar {
    width: 260px; background: linear-gradient(180deg, #0b6e63 0%, #0a4d46 100%);
    color: #fff; padding: 24px 18px; display: flex; flex-direction: column; gap: 20px;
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
.question-block {
    margin-bottom: 25px; padding-bottom: 20px; border-bottom: 1px solid #e0e0e0;
}
.question-block:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
.question-text { font-size: 1.1rem; font-weight: 600; color: #0d544d; margin-bottom: 15px; }
.option-label {
    display: block; padding: 10px 15px; margin-bottom: 8px; border-radius: 8px;
    background: #f5f5f5; cursor: pointer; transition: 0.2s ease;
}
.option-label:hover { background: #e0f2f1; }
.option-input { margin-right: 10px; }
.btn-submit {
    background: #0b6e63; color: #fff; border: none; padding: 14px 28px; border-radius: 10px;
    font-size: 1.05rem; font-weight: 600; cursor: pointer; transition: 0.3s;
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
.info-text {
    background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 10px; padding: 15px;
    margin-bottom: 25px; color: #856404;
}
/* ===== Tabel Jadwal Asesmen ===== */
.jadwal-table { width: 100%; border-collapse: collapse; }
.jadwal-table th, .jadwal-table td {
    padding: 12px 14px; text-align: left; border-bottom: 1px solid #e0e0e0;
}
.jadwal-table th { background: #0b6e63; color: #fff; font-weight: 700; }
.jadwal-table tr:hover td { background: #f0f7f6; }
.badge-jenis {
    display: inline-block; padding: 3px 12px; border-radius: 999px; font-size: .8rem; font-weight: 700;
    color: #0a4d46; background: #d9efe9;
}
.badge-selesai {
    display: inline-block; padding: 8px 12px; border-radius: 999px; font-size: .85rem; font-weight: 700;
    color: #155724; background: #d4edda; border: 1px solid #c3e6cb;
}
.btn-jadwal {
    background: #0b6e63; color: #fff; border: none; padding: 8px 16px; border-radius: 8px;
    font-size: .9rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block;
    transition: .3s;
}
.btn-jadwal:hover { background: #084f48; }
.btn-hasil {
    display: inline-block; margin-top: 8px; padding: 8px 16px; border-radius: 8px;
    color: #0b6e63; background: #e0f2f1; border: 1px solid #b7dfda;
    font-size: .9rem; font-weight: 600; text-decoration: none; transition: .3s;
}
.btn-hasil:hover { background: #c8e8e4; }
@media (max-width: 768px) {
    .jadwal-table th, .jadwal-table td { display: block; }
}
@media (max-width: 768px) {
    body { flex-direction: column; }
    .sidebar { width: 100%; }
    .main { padding: 18px; }
    .topbar h1 { font-size: 1.4rem; }
}
</style>
</head>
<body>
    <aside class="sidebar">
        <div class="brand">OSIS Dashboard</div>
        <nav class="nav-group">
            <a href="dashboard.php" class="nav-item">Dashboard</a>
            <a href="pemilihan.php?kategori=osis" class="nav-item">Pemilihan Ketua OSIS</a>
            <a href="pemilihan.php?kategori=mpk" class="nav-item">Pemilihan MPK</a>
            <a href="pemilihan.php?kategori=satgas" class="nav-item">Pemilihan Satgas</a>
            <a href="cek_fisik.php" class="nav-item">Cek Kondisi Fisik</a>
            <a href="asesmen_bpbk.php" class="nav-item active">Asesmen BP BK</a>
            <a href="test_koran.php" class="nav-item">Test Koran</a>
            <a href="../../logout_siswa.php" class="nav-item logout">Logout</a>
        </nav>
    </aside>

    <main class="main">
        <div class="topbar">
            <h1>Asesmen BP BK</h1>
            <p><?= $jadwal_terpilih ? 'Asesmen "' . htmlspecialchars($jadwal_terpilih['judul']) . '" kesenju' : '' ?></p>
        </div>

        <div class="content-card">
            <?php if ($jadwal_terpilih): ?>
                <!-- Fase: kerjakan asesmen untuk jadwal terpilih -->
                <div class="info-text">
                    <strong>Petunjuk:</strong> Jawablah semua pertanyaan dibawah ini dengan jujur sesuai kondisi Anda.
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="id_jadwal" value="<?= $jadwal_terpilih['id'] ?>">
                    <input type="hidden" name="id_jenis_asesmen" value="<?= $jadwal_terpilih['id_jenis_asesmen'] ?>">
                    <?php if (empty($daftar_soal_asesmen)): ?>
                        <div class="info-text"><strong>Belum ada soal aktif</strong> voor asesmen ini. Vraag de BP/BK om soal ter maken.</div>
                    <?php else: ?>
                    <?php foreach ($daftar_soal_asesmen as $sno => $soal): ?>

<div class="question-block">
                        <div class="question-text"><?= $sno + 1 ?>. <?= nl2br(htmlspecialchars($soal['pertanyaan'])) ?></div>
                        <?php if ($soal['jenis_soal'] === 'skala_likert'): ?>
                            <?php
                                $likert_labels = ['a' => '1 - Tidak Pernah', 'b' => '2 - Jarang', 'c' => '3 - Kadang-kadang', 'd' => '4 - Sering', 'e' => '5 - Sangat Sering'];
                                $likert_vals   = ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5];
                            ?>
                            <?php foreach ($likert_labels as $op => $lbl): ?>
                                <label class="option-label">
                                    <input type="radio" name="jawaban[<?= $soal['id'] ?>]" value="<?= $likert_vals[$op] ?>" class="option-input" <?= $op === 'a' ? 'required' : '' ?>> <?= $lbl ?>
                                </label>
                            <?php endforeach; ?>
                        <?php elseif ($soal['jenis_soal'] === 'benar_salah'): ?>
                            <label class="option-label"><input type="radio" name="jawaban[<?= $soal['id'] ?>]" value="A" class="option-input" required> Benar</label>
                            <label class="option-label"><input type="radio" name="jawaban[<?= $soal['id'] ?>]" value="B" class="option-input"> Salah</label>
                        <?php elseif ($soal['jenis_soal'] === 'pilihan_ganda'): ?>
                            <?php foreach (['a','b','c','d','e'] as $op): if (!empty($soal['opsi_'.$op])): ?>
                                <label class="option-label">
                                    <input type="radio" name="jawaban[<?= $soal['id'] ?>]" value="<?= strtoupper($op) ?>" class="option-input" <?= $op === 'a' ? 'required' : '' ?>> <?= htmlspecialchars($soal['opsi_'.$op]) ?>
                                </label>
                            <?php endif; endforeach; ?>
                        <?php elseif ($soal['jenis_soal'] === 'isian'): ?>
                            <input type="text" name="jawaban[<?= $soal['id'] ?>]" class="option-input" placeholder="Tulis jawaban..." style="width:100%; max-width:420px; padding:8px 12px; border:1px solid #cbd5cc; border-radius:8px;" required>
                        <?php elseif ($soal['jenis_soal'] === 'esai'): ?>
                            <textarea name="jawaban[<?= $soal['id'] ?>]" class="option-input" rows="3" placeholder="Tulis jawaban..." style="width:100%; padding:8px 12px; border:1px solid #cbd5cc; border-radius:8px;" required></textarea>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php endif; ?>

<button type="submit" class="btn-submit">Kirim Jawaban Asesmen</button>
                </form>

            <?php else: ?>
                <!-- Fase: daftar jadwal asesmen berlaku -->
                <?php if ($hasil_terpilih): ?>
                    <div class="result-box" style="margin-bottom: 20px; text-align: left;">
                        <strong>Hasil Asesmen<?= $judul_hasil !== '' ? ': ' . htmlspecialchars($judul_hasil) : '' ?></strong>
                        <p style="margin-top: 10px;">Hasil: <?= htmlspecialchars($hasil_terpilih['hasil_asesmen']) ?></p>
                        <p style="margin-top: 6px; font-size: .95rem; font-weight: 400;">
                            Skor: <?= (int)$hasil_terpilih['total_skor'] ?> ·
                            Dikerjakan: <?= date('d/m/Y H:i', strtotime($hasil_terpilih['tgl_asesmen'])) ?>
                        </p>
                    </div>
                <?php endif; ?>
                <?php if (empty($daftar_jadwal)): ?>
                    <div class="info-text">
                        <strong>Belum ada jadwal asesmen berlaku</strong> untuk kelas Anda saat ini. Kembali lagi pada waktu lain.
                    </div>
                    <a href="dashboard.php" class="btn-back">Kembali ke Dashboard</a>
                <?php else: ?>
                    <?php if ($asesmen_baru_selesai): ?>
                        <div class="result-box" style="margin-bottom: 20px;">
                            Asesmen berhasil disimpan. Daftar berikut menunjukkan asesmen yang sudah dan belum dikerjakan.
                        </div>
                    <?php endif; ?>
                    <p>Daftar jadwal asesmen yang berlaku untuk kelas Anda. Klik <strong>Kerjakan Asesmen</strong> untuk mengerjakan asesmen yang belum selesai.</p>
                    <table class="jadwal-table">
                        <thead>
                            <tr>
                                <th>Judul Asesmen</th>
                                <th>Tanggal</th>
                                <th>Waktu</th>
                                <th>Soal<br><small style="color:#fff3cd;">tersedia / dikerjakan</small></th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($daftar_jadwal as $jad): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($jad['judul']) ?></strong>
                                        <?php if (!empty($jad['deskripsi'])): ?>
                                            <br><small style="color:#5b6b6a;"><?= htmlspecialchars(mb_strimwidth($jad['deskripsi'], 0, 70, '...')) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= date('d M Y', strtotime($jad['tanggal_mulai'])) ?>
                                        <?php if (!empty($jad['tanggal_selesai']) && $jad['tanggal_selesai'] != $jad['tanggal_mulai']): ?>
                                            <br><small style="color:#5b6b6a;">seles: <?= date('d M Y', strtotime($jad['tanggal_selesai'])) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($jad['waktu_mulai'])): ?>
                                            <?= substr($jad['waktu_mulai'], 0, 5) ?> <small style="color:#5b6b6a;">(<?= $jad['durasi_menit'] ?> mnt)</small>
                                        <?php else: ?>-<?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <strong><?= $jad['jumlah_soal_dikerjakan'] ?></strong>
                                        <small style="color:#5b6b6a;"> / <?= $jad['jumlah_soal_tersedia'] ?></small>
                                    </td>
                                    <td>
                                        <?php if (isset($asesmen_selesai[(int)$jad['id']])): ?>
                                            <span class="badge-selesai">Soal sudah dikerjakan</span>
                                            <br>
                                            <a href="asesmen_bpbk.php?hasil=<?= $jad['id'] ?>" class="btn-hasil">Lihat Hasil</a>
                                        <?php else: ?>
                                            <a href="asesmen_bpbk.php?kerjakan=<?= $jad['id'] ?>" class="btn-jadwal">Kerjakan Asesmen</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>