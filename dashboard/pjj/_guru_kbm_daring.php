<?php
/**
 * KBM Daring — Pengiriman Tugas Pengganti Tatap Muka untuk Guru / Wali Kelas
 * - Khusus menampilkan kelas & mata pelajaran yang diampu guru (guru_mapel_kelas).
 * - Tidak menampilkan laporan semua siswa.
 * - Tampilan modern berbasis card (nyaman di HP & PC).
 * - Kompatibel PHP 7.4 & PHP 8.1+.
 */

$id_guru = (int)($_SESSION['id_guru'] ?? 0);
if ($id_guru <= 0) {
    header('Location: ../../guru/index.php');
    exit;
}

// Pastikan tabel tb_kbm_daring_tugas tersedia
@$conn->query("
    CREATE TABLE IF NOT EXISTS tb_kbm_daring_tugas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_guru INT NOT NULL,
        id_kelas INT NOT NULL,
        id_mapel INT NOT NULL,
        tanggal DATE NOT NULL,
        judul_tugas VARCHAR(200) NOT NULL,
        instruksi_tugas TEXT NOT NULL,
        alasan_berhalangan VARCHAR(150) DEFAULT NULL,
        batas_waktu DATETIME DEFAULT NULL,
        lampiran_file VARCHAR(255) DEFAULT NULL,
        lampiran_nama VARCHAR(255) DEFAULT NULL,
        tautan_materi VARCHAR(500) DEFAULT NULL,
        status ENUM('aktif','selesai') NOT NULL DEFAULT 'aktif',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_kbm_guru_tgl (id_guru, tanggal),
        INDEX idx_kbm_kelas_mapel (id_kelas, id_mapel)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
@$conn->query("
    CREATE TABLE IF NOT EXISTS tb_kbm_daring_pengumpulan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_tugas INT NOT NULL,
        id_siswa INT NOT NULL,
        catatan_siswa TEXT DEFAULT NULL,
        file_jawaban VARCHAR(255) DEFAULT NULL,
        file_nama VARCHAR(255) DEFAULT NULL,
        submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_kbm_tugas_siswa (id_tugas, id_siswa),
        INDEX idx_kbm_sub_tugas (id_tugas),
        INDEX idx_kbm_sub_siswa (id_siswa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Pastikan kolom nilai, catatan_guru, dan id_nilai_harian ada pada tb_kbm_daring_pengumpulan
foreach ([
    'nilai'           => "ALTER TABLE tb_kbm_daring_pengumpulan ADD COLUMN nilai DECIMAL(5,2) DEFAULT NULL AFTER file_nama",
    'catatan_guru'    => "ALTER TABLE tb_kbm_daring_pengumpulan ADD COLUMN catatan_guru VARCHAR(255) DEFAULT NULL AFTER nilai",
    'id_nilai_harian' => "ALTER TABLE tb_kbm_daring_pengumpulan ADD COLUMN id_nilai_harian INT DEFAULT NULL AFTER catatan_guru",
] as $_col => $_alterSql) {
    $_chk = @$conn->query("SHOW COLUMNS FROM tb_kbm_daring_pengumpulan LIKE '{$_col}'");
    if ($_chk && $_chk->num_rows === 0) {
        @$conn->query($_alterSql);
    }
}

// Endpoint AJAX: Simpan nilai jawaban siswa KBM Daring & sinkron otomatis ke tabel nilai_harian
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['kbm_action'] ?? '') === 'simpan_nilai_ajax') {
    header('Content-Type: application/json; charset=utf-8');
    $id_sub = (int)($_POST['id_pengumpulan'] ?? 0);
    $raw_nilai = trim((string)($_POST['nilai'] ?? ''));
    $catatan_guru = trim((string)($_POST['catatan_guru'] ?? ''));

    if ($id_sub <= 0 || $raw_nilai === '' || !is_numeric($raw_nilai)) {
        echo json_encode(['ok' => false, 'error' => 'Nilai harus berupa angka (0 - 100).']);
        exit;
    }
    $nilai_num = round((float)$raw_nilai, 2);
    if ($nilai_num < 0 || $nilai_num > 100) {
        echo json_encode(['ok' => false, 'error' => 'Rentang nilai harus antara 0 sampai 100.']);
        exit;
    }

    // Pastikan pengumpulan ini memang milik tugas guru yang sedang login
    $subRow = null;
    if ($stChk = @$conn->prepare("
        SELECT p.id, p.id_tugas, p.id_siswa, p.id_nilai_harian,
               t.id_mapel, t.tanggal, t.judul_tugas
        FROM tb_kbm_daring_pengumpulan p
        INNER JOIN tb_kbm_daring_tugas t ON t.id = p.id_tugas
        WHERE p.id = ? AND t.id_guru = ?
        LIMIT 1
    ")) {
        $stChk->bind_param('ii', $id_sub, $id_guru);
        if ($stChk->execute()) {
            $subRow = $stChk->get_result()->fetch_assoc();
        }
        $stChk->close();
    }

    if (!$subRow) {
        echo json_encode(['ok' => false, 'error' => 'Data pengumpulan tugas tidak ditemukan.']);
        exit;
    }

    $id_siswa_nh = (int)$subRow['id_siswa'];
    $id_mapel_nh = (int)$subRow['id_mapel'];
    $tgl_nh      = (string)$subRow['tanggal'];
    $jenis_nh    = 'Tugas';
    $ket_nh      = 'KBM Daring: ' . mb_substr(trim((string)$subRow['judul_tugas']), 0, 175, 'UTF-8');
    $id_nh_lama  = (int)($subRow['id_nilai_harian'] ?? 0);
    $id_nh_saved = 0;

    $conn->begin_transaction();
    try {
        // 1. Cek apakah sudah ada record di nilai_harian
        if ($id_nh_lama > 0) {
            if ($stExist = @$conn->prepare("SELECT id_nilai FROM nilai_harian WHERE id_nilai = ? LIMIT 1")) {
                $stExist->bind_param('i', $id_nh_lama);
                if ($stExist->execute() && $stExist->get_result()->fetch_assoc()) {
                    $id_nh_saved = $id_nh_lama;
                }
                $stExist->close();
            }
        }
        if ($id_nh_saved === 0) {
            if ($stFind = @$conn->prepare("SELECT id_nilai FROM nilai_harian WHERE id_siswa = ? AND id_mapel = ? AND tanggal = ? AND jenis_nilai = ? AND keterangan = ? LIMIT 1")) {
                $stFind->bind_param('iisss', $id_siswa_nh, $id_mapel_nh, $tgl_nh, $jenis_nh, $ket_nh);
                if ($stFind->execute() && ($rf = $stFind->get_result()->fetch_assoc())) {
                    $id_nh_saved = (int)$rf['id_nilai'];
                }
                $stFind->close();
            }
        }

        if ($id_nh_saved > 0) {
            $stUpdNh = $conn->prepare("UPDATE nilai_harian SET nilai = ?, keterangan = ?, id_guru = ? WHERE id_nilai = ?");
            if (!$stUpdNh) throw new Exception('Gagal menyiapkan update nilai harian: ' . $conn->error);
            $stUpdNh->bind_param('dsii', $nilai_num, $ket_nh, $id_guru, $id_nh_saved);
            if (!$stUpdNh->execute()) throw new Exception('Gagal memperbarui nilai harian: ' . $stUpdNh->error);
            $stUpdNh->close();
        } else {
            $stInsNh = $conn->prepare("INSERT INTO nilai_harian (id_siswa, id_mapel, id_guru, tanggal, jenis_nilai, keterangan, nilai) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if (!$stInsNh) throw new Exception('Gagal menyiapkan simpan nilai harian: ' . $conn->error);
            $stInsNh->bind_param('iiisssd', $id_siswa_nh, $id_mapel_nh, $id_guru, $tgl_nh, $jenis_nh, $ket_nh, $nilai_num);
            if (!$stInsNh->execute()) throw new Exception('Gagal menyimpan ke nilai harian: ' . $stInsNh->error);
            $id_nh_saved = (int)$conn->insert_id;
            $stInsNh->close();
        }

        // 2. Simpan juga nilai & referensi id_nilai_harian di tb_kbm_daring_pengumpulan
        $stUpdSub = $conn->prepare("UPDATE tb_kbm_daring_pengumpulan SET nilai = ?, catatan_guru = ?, id_nilai_harian = ? WHERE id = ?");
        if (!$stUpdSub) throw new Exception('Gagal menyiapkan update pengumpulan: ' . $conn->error);
        $stUpdSub->bind_param('dsii', $nilai_num, $catatan_guru, $id_nh_saved, $id_sub);
        if (!$stUpdSub->execute()) throw new Exception('Gagal memperbarui nilai pengumpulan: ' . $stUpdSub->error);
        $stUpdSub->close();

        $conn->commit();
        echo json_encode([
            'ok' => true,
            'nilai' => $nilai_num,
            'catatan_guru' => $catatan_guru,
            'id_nilai_harian' => $id_nh_saved,
            'message' => 'Nilai tersimpan & otomatis masuk ke Nilai Harian (Tugas).'
        ], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Identitas guru untuk navbar
$nama_nav_user = $_SESSION['nama_user'] ?? 'Guru';
if ($stGN = @$conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1")) {
    $stGN->bind_param('i', $id_guru);
    if ($stGN->execute() && ($rGN = $stGN->get_result()->fetch_assoc())) {
        $nama_nav_user = $rGN['nama_guru'];
    }
    $stGN->close();
}

// Ambil HANYA kelas & mapel yang diampu oleh guru ini (dari guru_mapel_kelas)
$mapping_ampu = [];
$kelas_ampu   = [];
$mapel_ampu   = [];
$valid_pairs  = [];

if ($stAmpu = @$conn->prepare("
    SELECT DISTINCT gm.id_kelas, k.nama_kelas, gm.id_mapel, m.nama_mapel
    FROM guru_mapel_kelas gm
    INNER JOIN tb_kelas k ON k.id_kelas = gm.id_kelas
    INNER JOIN mapel m ON m.id_mapel = gm.id_mapel
    WHERE gm.id_guru = ?
    ORDER BY k.nama_kelas ASC, m.nama_mapel ASC
")) {
    $stAmpu->bind_param('i', $id_guru);
    if ($stAmpu->execute()) {
        $resAmpu = $stAmpu->get_result();
        while ($ra = $resAmpu->fetch_assoc()) {
            $idk = (int)$ra['id_kelas'];
            $idm = (int)$ra['id_mapel'];
            $mapping_ampu[] = $ra;
            $kelas_ampu[$idk] = (string)$ra['nama_kelas'];
            $mapel_ampu[$idm] = (string)$ra['nama_mapel'];
            $valid_pairs[$idk . '_' . $idm] = true;
        }
    }
    $stAmpu->close();
}

$flash_msg  = '';
$flash_type = 'success';

// Proses POST (Kirim / Edit / Ubah Status / Hapus Tugas KBM Daring)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = trim((string)($_POST['kbm_action'] ?? ''));

    if ($act === 'save_tugas') {
        $edit_id   = (int)($_POST['tugas_id'] ?? 0);
        $pair_raw  = trim((string)($_POST['kelas_mapel_pair'] ?? ''));
        $id_kelas  = 0;
        $id_mapel  = 0;
        if (strpos($pair_raw, '_') !== false) {
            $pts = explode('_', $pair_raw, 2);
            $id_kelas = (int)$pts[0];
            $id_mapel = (int)$pts[1];
        }
        $tanggal   = trim((string)($_POST['tanggal'] ?? date('Y-m-d')));
        $alasan    = trim((string)($_POST['alasan_berhalangan'] ?? ''));
        $judul     = trim((string)($_POST['judul_tugas'] ?? ''));
        $instruksi = trim((string)($_POST['instruksi_tugas'] ?? ''));
        $batas_raw = trim((string)($_POST['batas_waktu'] ?? ''));
        $tautan    = trim((string)($_POST['tautan_materi'] ?? ''));

        $batas_sql = null;
        if ($batas_raw !== '') {
            $tsBatas = strtotime(str_replace('T', ' ', $batas_raw));
            if ($tsBatas !== false) {
                $batas_sql = date('Y-m-d H:i:s', $tsBatas);
            }
        }

        if ($id_kelas <= 0 || $id_mapel <= 0 || !isset($valid_pairs[$id_kelas . '_' . $id_mapel])) {
            $flash_msg = 'Pilih kelas & mata pelajaran yang valid dari daftar yang Anda ampu.';
            $flash_type = 'danger';
        } elseif ($judul === '' || $instruksi === '') {
            $flash_msg = 'Judul tugas dan instruksi tugas wajib diisi.';
            $flash_type = 'danger';
        } else {
            // Handle lampiran opsional dengan kompresi otomatis (foto & dokumen Office)
            require_once __DIR__ . '/../../includes/kbm_daring_compress.php';
            $lampiran_file = null;
            $lampiran_nama = null;
            $upload_err_msg = '';
            $cmp_note = '';

            if (!empty($_FILES['lampiran']['name']) && (int)($_FILES['lampiran']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $dir = __DIR__ . '/../../uploads/kbm_daring';
                $upRes = kbm_daring_save_uploaded_file($_FILES['lampiran'], $dir, 'kbm_' . $id_guru);
                if (!$upRes['ok']) {
                    $upload_err_msg = $upRes['error'] ?: 'Gagal mengunggah lampiran.';
                } else {
                    $lampiran_file = $upRes['file_name'];
                    $lampiran_nama = $upRes['orig_name'];
                    if ($upRes['compressed'] && $upRes['size_before'] > 0) {
                        $hemat = (int)round((1 - ($upRes['size_after'] / $upRes['size_before'])) * 100);
                        $cmp_note = ' (Lampiran dikompresi: ' . kbm_daring_fmt_bytes($upRes['size_before']) . ' → ' . kbm_daring_fmt_bytes($upRes['size_after']) . ', hemat ' . $hemat . '%)';
                    }
                }
            }

            if ($upload_err_msg !== '') {
                $flash_msg = $upload_err_msg;
                $flash_type = 'danger';
            } elseif ($edit_id > 0) {
                if ($lampiran_file !== null) {
                    // Hapus lampiran lama bila diganti
                    if ($stOld = @$conn->prepare("SELECT lampiran_file FROM tb_kbm_daring_tugas WHERE id = ? AND id_guru = ? LIMIT 1")) {
                        $stOld->bind_param('ii', $edit_id, $id_guru);
                        if ($stOld->execute() && ($ro = $stOld->get_result()->fetch_assoc()) && !empty($ro['lampiran_file'])) {
                            $oldPath = __DIR__ . '/../../uploads/kbm_daring/' . basename($ro['lampiran_file']);
                            if (is_file($oldPath)) @unlink($oldPath);
                        }
                        $stOld->close();
                    }
                    $stU = $conn->prepare("
                        UPDATE tb_kbm_daring_tugas
                        SET id_kelas = ?, id_mapel = ?, tanggal = ?, judul_tugas = ?, instruksi_tugas = ?,
                            alasan_berhalangan = ?, batas_waktu = ?, tautan_materi = ?, lampiran_file = ?, lampiran_nama = ?
                        WHERE id = ? AND id_guru = ?
                    ");
                    if ($stU) {
                        $stU->bind_param('iissssssssii', $id_kelas, $id_mapel, $tanggal, $judul, $instruksi, $alasan, $batas_sql, $tautan, $lampiran_file, $lampiran_nama, $edit_id, $id_guru);
                        $stU->execute();
                        $stU->close();
                    }
                } else {
                    $stU = $conn->prepare("
                        UPDATE tb_kbm_daring_tugas
                        SET id_kelas = ?, id_mapel = ?, tanggal = ?, judul_tugas = ?, instruksi_tugas = ?,
                            alasan_berhalangan = ?, batas_waktu = ?, tautan_materi = ?
                        WHERE id = ? AND id_guru = ?
                    ");
                    if ($stU) {
                        $stU->bind_param('iissssssii', $id_kelas, $id_mapel, $tanggal, $judul, $instruksi, $alasan, $batas_sql, $tautan, $edit_id, $id_guru);
                        $stU->execute();
                        $stU->close();
                    }
                }
                $flash_msg = 'Tugas KBM Daring berhasil diperbarui.' . $cmp_note;
                $flash_type = 'success';
            } else {
                $stI = $conn->prepare("
                    INSERT INTO tb_kbm_daring_tugas
                        (id_guru, id_kelas, id_mapel, tanggal, judul_tugas, instruksi_tugas, alasan_berhalangan, batas_waktu, lampiran_file, lampiran_nama, tautan_materi, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aktif')
                ");
                if ($stI) {
                    $stI->bind_param('iiissssssss', $id_guru, $id_kelas, $id_mapel, $tanggal, $judul, $instruksi, $alasan, $batas_sql, $lampiran_file, $lampiran_nama, $tautan);
                    if ($stI->execute()) {
                        $flash_msg = 'Tugas KBM Daring berhasil dikirim ke kelas tujuan.' . $cmp_note;
                        $flash_type = 'success';
                    } else {
                        $flash_msg = 'Gagal menyimpan tugas: ' . $stI->error;
                        $flash_type = 'danger';
                    }
                    $stI->close();
                }
            }
        }
    } elseif ($act === 'toggle_status') {
        $tid = (int)($_POST['tugas_id'] ?? 0);
        $new_st = ($_POST['new_status'] ?? '') === 'selesai' ? 'selesai' : 'aktif';
        if ($tid > 0 && ($stT = @$conn->prepare("UPDATE tb_kbm_daring_tugas SET status = ? WHERE id = ? AND id_guru = ?"))) {
            $stT->bind_param('sii', $new_st, $tid, $id_guru);
            $stT->execute();
            $stT->close();
            $flash_msg = $new_st === 'selesai' ? 'Tugas ditandai selesai.' : 'Tugas diaktifkan kembali.';
            $flash_type = 'success';
        }
    } elseif ($act === 'delete_tugas') {
        $tid = (int)($_POST['tugas_id'] ?? 0);
        if ($tid > 0) {
            if ($stOld = @$conn->prepare("SELECT lampiran_file FROM tb_kbm_daring_tugas WHERE id = ? AND id_guru = ? LIMIT 1")) {
                $stOld->bind_param('ii', $tid, $id_guru);
                if ($stOld->execute() && ($ro = $stOld->get_result()->fetch_assoc()) && !empty($ro['lampiran_file'])) {
                    $oldPath = __DIR__ . '/../../uploads/kbm_daring/' . basename($ro['lampiran_file']);
                    if (is_file($oldPath)) @unlink($oldPath);
                }
                $stOld->close();
            }
            if ($stD = @$conn->prepare("DELETE FROM tb_kbm_daring_tugas WHERE id = ? AND id_guru = ?")) {
                $stD->bind_param('ii', $tid, $id_guru);
                $stD->execute();
                $stD->close();
                $flash_msg = 'Tugas KBM Daring berhasil dihapus.';
                $flash_type = 'success';
            }
        }
    }
}

// Filter kelas & mapel (dibatasi ketat pada yang diampu guru)
$f_kelas  = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$f_mapel  = isset($_GET['mapel']) ? (int)$_GET['mapel'] : 0;
$f_status = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
if ($f_kelas > 0 && !isset($kelas_ampu[$f_kelas])) $f_kelas = 0;
if ($f_mapel > 0 && !isset($mapel_ampu[$f_mapel])) $f_mapel = 0;
if (!in_array($f_status, ['', 'aktif', 'selesai'], true)) $f_status = '';

// Ambil daftar tugas KBM Daring milik guru ini saja + jumlah pengumpulan siswa di kelas tsb
$tugas_list = [];
$sqlT = "
    SELECT t.*, k.nama_kelas, m.nama_mapel,
           (SELECT COUNT(*) FROM tb_kbm_daring_pengumpulan kp WHERE kp.id_tugas = t.id) AS jml_kumpul,
           (SELECT COUNT(*) FROM tb_siswa s WHERE s.id_kelas = t.id_kelas) AS jml_siswa_kelas
    FROM tb_kbm_daring_tugas t
    INNER JOIN tb_kelas k ON k.id_kelas = t.id_kelas
    INNER JOIN mapel m ON m.id_mapel = t.id_mapel
    WHERE t.id_guru = ?
";
$paramsT = [$id_guru];
$typesT  = 'i';
if ($f_kelas > 0) {
    $sqlT .= " AND t.id_kelas = ?";
    $paramsT[] = $f_kelas;
    $typesT .= 'i';
}
if ($f_mapel > 0) {
    $sqlT .= " AND t.id_mapel = ?";
    $paramsT[] = $f_mapel;
    $typesT .= 'i';
}
if ($f_status !== '') {
    $sqlT .= " AND t.status = ?";
    $paramsT[] = $f_status;
    $typesT .= 's';
}
$sqlT .= " ORDER BY t.status ASC, t.tanggal DESC, t.id DESC";

if ($stT = @$conn->prepare($sqlT)) {
    $stT->bind_param($typesT, ...$paramsT);
    if ($stT->execute()) {
        $resT = $stT->get_result();
        while ($rt = $resT->fetch_assoc()) {
            $tugas_list[] = $rt;
        }
    }
    $stT->close();
}

$cnt_aktif = 0;
$cnt_selesai = 0;
$tugas_ids = [];
foreach ($tugas_list as $tl) {
    if (($tl['status'] ?? 'aktif') === 'selesai') $cnt_selesai++;
    else $cnt_aktif++;
    $tugas_ids[] = (int)$tl['id'];
}

// Ambil detail pengumpulan hanya untuk tugas-tugas milik guru ini (untuk modal lihat pengumpulan per tugas)
$pengumpulan_by_tugas = [];
if (!empty($tugas_ids)) {
    $ids_in = implode(',', array_map('intval', $tugas_ids));
    if ($rSub = @$conn->query("
        SELECT p.*, s.nama_siswa, s.nis
        FROM tb_kbm_daring_pengumpulan p
        INNER JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        WHERE p.id_tugas IN ($ids_in)
        ORDER BY p.submitted_at DESC
    ")) {
        while ($rs = $rSub->fetch_assoc()) {
            $pengumpulan_by_tugas[(int)$rs['id_tugas']][] = [
                'id'           => (int)$rs['id'],
                'nama'         => (string)($rs['nama_siswa'] ?? '-'),
                'nis'          => (string)($rs['nis'] ?? '-'),
                'catatan'      => (string)($rs['catatan_siswa'] ?? ''),
                'file'         => (string)($rs['file_jawaban'] ?? ''),
                'fname'        => (string)($rs['file_nama'] ?? ''),
                'nilai'        => ($rs['nilai'] !== null && $rs['nilai'] !== '') ? (string)$rs['nilai'] : '',
                'catatan_guru' => (string)($rs['catatan_guru'] ?? ''),
                'waktu'        => !empty($rs['submitted_at']) ? date('d M Y, H:i', strtotime($rs['submitted_at'])) . ' WIB' : '-',
            ];
        }
    }
}

$currentPage = 'pjj_manajemen';
$guruBase    = '../../guru/';
$rootBase    = '../../';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KBM Daring - E-Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <link href="../../assets/css/style-guru.css?v=<?= filemtime(__DIR__ . '/../../assets/css/style-guru.css') ?>" rel="stylesheet">
    <style>
        body { background: #f3f6fb; color: #172033; }
        .kbm-hero {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 20px 22px;
            margin-bottom: 16px;
            border-radius: 18px;
            background: linear-gradient(120deg, #1e3a8a 0%, #2563eb 60%, #3b82f6 100%);
            color: #fff;
            box-shadow: 0 10px 26px rgba(37, 99, 235, 0.2);
        }
        .kbm-hero h1 { margin: 0 0 4px; font-size: clamp(1.18rem, 2vw, 1.55rem); font-weight: 750; }
        .kbm-hero p { margin: 0; color: rgba(255,255,255,.88); font-size: 0.86rem; line-height: 1.45; }
        .kbm-task-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 15px 16px;
            height: 100%;
            display: flex;
            flex-direction: column;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.045);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .kbm-task-card:hover {
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.08);
        }
        .kbm-task-card.status-aktif { border-top: 4px solid #2563eb; }
        .kbm-task-card.status-selesai { border-top: 4px solid #94a3b8; opacity: 0.9; }
        .kbm-instruksi-box {
            background: #f8fafc;
            border: 1px solid #e6ecf5;
            border-radius: 11px;
            padding: 10px 12px;
            font-size: 0.85rem;
            color: #1e293b;
            line-height: 1.5;
            white-space: pre-line;
            margin: 10px 0;
            flex-grow: 1;
        }
        .kbm-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
            text-decoration: none;
        }
        .kbm-card-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            padding-top: 10px;
            border-top: 1px solid #f1f5f9;
            margin-top: auto;
        }
        @media (max-width: 767.98px) {
            .kbm-hero { flex-direction: column; align-items: stretch; padding: 17px; }
            .kbm-hero .btn { width: 100%; }
        }
    </style>
</head>
<body class="guru-dashboard-page">
    <nav class="navbar-fb d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center flex-grow-1">
            <button class="mobile-menu-btn me-2" id="sidebarToggleButton" type="button" aria-label="Buka menu navigasi" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <div class="welcome-text">
                <i class="fas fa-chalkboard me-2"></i>
                <?= htmlspecialchars($nama_nav_user) ?>
                <span class="welcome-role ms-2 badge bg-primary">KBM Daring</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="../../logout.php" class="nav-icon" title="Logout" aria-label="Keluar"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <div class="container-fb">
        <div class="sidebar" id="sidebar">
            <?php include __DIR__ . '/../../guru/_sidebar.php'; ?>
        </div>

        <div class="flex-grow-1 d-flex flex-column" style="min-width: 0;">
            <!-- Hero KBM Daring -->
            <div class="kbm-hero">
                <div>
                    <h1><i class="fas fa-chalkboard me-2"></i>KBM Daring</h1>
                    <p>Kirim tugas pengganti tatap muka ke kelas yang Anda ampu saat berhalangan hadir di kelas.</p>
                </div>
                <?php if (!empty($mapping_ampu)): ?>
                <button type="button" class="btn btn-light text-primary fw-bold rounded-pill px-4 flex-shrink-0" onclick="openModalTugasKbm()">
                    <i class="fas fa-paper-plane me-1"></i>Kirim Tugas Daring
                </button>
                <?php endif; ?>
            </div>

            <?php if ($flash_msg !== ''): ?>
                <div class="alert alert-<?= htmlspecialchars($flash_type) ?> alert-dismissible fade show rounded-3 py-2 px-3 small" role="alert">
                    <?= htmlspecialchars($flash_msg) ?>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            <?php endif; ?>

            <?php if (empty($mapping_ampu)): ?>
                <div class="card border-0 shadow-sm rounded-4 p-5 text-center text-muted">
                    <i class="fas fa-chalkboard-teacher fa-2x mb-2 opacity-50 d-block"></i>
                    <div class="fw-semibold text-dark">Belum ada mapping kelas &amp; mata pelajaran yang Anda ampu.</div>
                    <div class="small mt-1">Hubungi admin kurikulum untuk mengatur jadwal / mapping di menu Data Pelajaran.</div>
                </div>
            <?php else: ?>
                <!-- Filter Kelas & Mapel Diampu -->
                <div class="card border-0 shadow-sm rounded-4 mb-3">
                    <div class="card-body p-3">
                        <form method="GET" class="row g-2 align-items-end">
                            <div class="col-6 col-md-3">
                                <label class="form-label small fw-semibold mb-1">Kelas Diampu</label>
                                <select name="kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="0">Semua Kelas (<?= count($kelas_ampu) ?>)</option>
                                    <?php foreach ($kelas_ampu as $idk => $nmk): ?>
                                        <option value="<?= (int)$idk ?>" <?= $f_kelas === (int)$idk ? 'selected' : '' ?>><?= htmlspecialchars($nmk) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small fw-semibold mb-1">Mapel Diampu</label>
                                <select name="mapel" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="0">Semua Mapel (<?= count($mapel_ampu) ?>)</option>
                                    <?php foreach ($mapel_ampu as $idm => $nmm): ?>
                                        <option value="<?= (int)$idm ?>" <?= $f_mapel === (int)$idm ? 'selected' : '' ?>><?= htmlspecialchars($nmm) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small fw-semibold mb-1">Status</label>
                                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="">Semua</option>
                                    <option value="aktif" <?= $f_status === 'aktif' ? 'selected' : '' ?>>Aktif (<?= $cnt_aktif ?>)</option>
                                    <option value="selesai" <?= $f_status === 'selesai' ? 'selected' : '' ?>>Selesai (<?= $cnt_selesai ?>)</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-4">
                                <label class="form-label small fw-semibold mb-1">Cari Tugas</label>
                                <input type="search" id="cariTugasKbm" class="form-control form-control-sm rounded-pill px-3" placeholder="Cari judul / instruksi / kelas...">
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Daftar Tugas KBM Daring (Modern Card Grid — Nyaman di HP & PC) -->
                <?php if (empty($tugas_list)): ?>
                    <div class="card border-0 shadow-sm rounded-4 p-5 text-center text-muted">
                        <i class="fas fa-paper-plane fa-2x mb-2 opacity-50 text-primary d-block"></i>
                        <div class="fw-semibold text-dark">Belum ada tugas KBM Daring yang dikirim.</div>
                        <div class="small mt-1 mb-3">Klik tombol di bawah untuk mengirim tugas ke kelas yang Anda ampu saat berhalangan hadir.</div>
                        <div>
                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-4 fw-semibold" onclick="openModalTugasKbm()">
                                <i class="fas fa-plus me-1"></i>Kirim Tugas Pertama
                            </button>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="row g-3" id="kbmTaskGrid">
                        <?php foreach ($tugas_list as $tg):
                            $isSelesai = (($tg['status'] ?? 'aktif') === 'selesai');
                            $batasVal = !empty($tg['batas_waktu']) ? date('Y-m-d\TH:i', strtotime($tg['batas_waktu'])) : '';
                            $batasDisp = !empty($tg['batas_waktu']) ? date('d M Y, H:i', strtotime($tg['batas_waktu'])) . ' WIB' : '';
                            $tgJson = htmlspecialchars(json_encode([
                                'id'        => (int)$tg['id'],
                                'pair'      => (int)$tg['id_kelas'] . '_' . (int)$tg['id_mapel'],
                                'tanggal'   => (string)$tg['tanggal'],
                                'alasan'    => (string)($tg['alasan_berhalangan'] ?? ''),
                                'judul'     => (string)$tg['judul_tugas'],
                                'instruksi' => (string)$tg['instruksi_tugas'],
                                'batas'     => $batasVal,
                                'tautan'    => (string)($tg['tautan_materi'] ?? ''),
                            ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                        ?>
                        <div class="col-12 col-md-6 kbm-task-col">
                            <div class="kbm-task-card <?= $isSelesai ? 'status-selesai' : 'status-aktif' ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div class="d-flex flex-wrap gap-1">
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                            <i class="fas fa-door-open me-1"></i><?= htmlspecialchars($tg['nama_kelas']) ?>
                                        </span>
                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                            <?= htmlspecialchars($tg['nama_mapel']) ?>
                                        </span>
                                        <?php if (!empty($tg['alasan_berhalangan'])): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                <?= htmlspecialchars($tg['alasan_berhalangan']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="badge rounded-pill <?= $isSelesai ? 'text-bg-secondary' : 'text-bg-success' ?> flex-shrink-0">
                                        <?= $isSelesai ? 'Selesai' : 'Aktif' ?>
                                    </span>
                                </div>

                                <div class="fw-bold text-dark" style="font-size:1rem; line-height:1.3;">
                                    <?= htmlspecialchars($tg['judul_tugas']) ?>
                                </div>
                                <div class="small text-muted mt-1 d-flex flex-wrap gap-2">
                                    <span><i class="far fa-calendar-alt text-primary me-1"></i><?= htmlspecialchars(date('d M Y', strtotime($tg['tanggal']))) ?></span>
                                    <?php if ($batasDisp !== ''): ?>
                                        <span class="text-danger"><i class="far fa-clock me-1"></i>Batas: <?= htmlspecialchars($batasDisp) ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="kbm-instruksi-box"><?= htmlspecialchars($tg['instruksi_tugas']) ?></div>

                                <?php if (!empty($tg['lampiran_file']) || !empty($tg['tautan_materi'])): ?>
                                <div class="d-flex flex-wrap gap-2 mb-2">
                                    <?php if (!empty($tg['lampiran_file'])): ?>
                                        <a href="../../uploads/kbm_daring/<?= rawurlencode(basename($tg['lampiran_file'])) ?>" target="_blank" class="kbm-chip bg-danger-subtle text-danger border border-danger-subtle">
                                            <i class="fas fa-paperclip"></i><?= htmlspecialchars($tg['lampiran_nama'] ?: 'Lampiran') ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($tg['tautan_materi'])): ?>
                                        <a href="<?= htmlspecialchars($tg['tautan_materi']) ?>" target="_blank" rel="noopener noreferrer" class="kbm-chip bg-primary-subtle text-primary border border-primary-subtle">
                                            <i class="fas fa-external-link-alt"></i>Buka Tautan Materi
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>

                                <div class="kbm-card-actions justify-content-between align-items-center">
                                    <div class="d-flex flex-wrap gap-1 align-items-center">
                                        <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3 fw-semibold"
                                                data-judul="<?= htmlspecialchars($tg['judul_tugas'] . ' (' . $tg['nama_kelas'] . ')', ENT_QUOTES, 'UTF-8') ?>"
                                                data-subs="<?= htmlspecialchars(json_encode($pengumpulan_by_tugas[(int)$tg['id']] ?? [], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
                                                onclick="openLihatPengumpulanKbm(this)">
                                            <i class="fas fa-users me-1"></i><?= (int)($tg['jml_kumpul'] ?? 0) ?>/<?= (int)($tg['jml_siswa_kelas'] ?? 0) ?> Kumpul
                                        </button>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="kbm_action" value="toggle_status">
                                            <input type="hidden" name="tugas_id" value="<?= (int)$tg['id'] ?>">
                                            <input type="hidden" name="new_status" value="<?= $isSelesai ? 'aktif' : 'selesai' ?>">
                                            <button type="submit" class="btn btn-sm <?= $isSelesai ? 'btn-outline-success' : 'btn-outline-secondary' ?> rounded-pill px-2" title="<?= $isSelesai ? 'Aktifkan kembali' : 'Tandai selesai' ?>">
                                                <i class="fas <?= $isSelesai ? 'fa-rotate-left' : 'fa-check' ?>"></i>
                                            </button>
                                        </form>
                                    </div>
                                    <div class="d-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-tugas="<?= $tgJson ?>" onclick="openEditTugasKbm(this)">
                                            <i class="fas fa-pen me-1"></i>Edit
                                        </button>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus tugas KBM Daring ini?')">
                                            <input type="hidden" name="kbm_action" value="delete_tugas">
                                            <input type="hidden" name="tugas_id" value="<?= (int)$tg['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2" title="Hapus">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div id="kbmFilterKosong" class="d-none card border-0 shadow-sm rounded-4 p-4 text-center text-muted small mt-3">
                        Tidak ada tugas KBM Daring yang cocok dengan pencarian.
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <footer class="text-center mt-4 py-3 text-muted small">
                <i class="fas fa-school me-2"></i>E-Poin - Sistem Informasi Akademik &copy; <?= date('Y') ?>
            </footer>
        </div>
    </div>

    <!-- Modal Kirim / Edit Tugas KBM Daring -->
    <div class="modal fade" id="modalKbmTugas" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="kbm_action" value="save_tugas">
                    <input type="hidden" name="tugas_id" id="kbm_id" value="0">
                    <div class="modal-header text-white" style="background:linear-gradient(120deg,#1e3a8a,#2563eb);">
                        <h5 class="modal-title fw-bold" id="kbm_modal_title"><i class="fas fa-paper-plane me-2"></i>Kirim Tugas KBM Daring</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label small fw-bold">Kelas &amp; Mata Pelajaran Diampu <span class="text-danger">*</span></label>
                                <select name="kelas_mapel_pair" id="kbm_pair" class="form-select" required>
                                    <option value="">-- Pilih Kelas &amp; Mata Pelajaran --</option>
                                    <?php foreach ($mapping_ampu as $mp):
                                        $pv = (int)$mp['id_kelas'] . '_' . (int)$mp['id_mapel'];
                                    ?>
                                        <option value="<?= $pv ?>"><?= htmlspecialchars($mp['nama_kelas'] . ' — ' . $mp['nama_mapel']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">Tanggal KBM <span class="text-danger">*</span></label>
                                <input type="date" name="tanggal" id="kbm_tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">Alasan Berhalangan</label>
                                <select name="alasan_berhalangan" id="kbm_alasan" class="form-select">
                                    <option value="Dinas Luar">Dinas Luar</option>
                                    <option value="Sakit">Sakit</option>
                                    <option value="Izin / Keperluan Mendesak">Izin / Keperluan Mendesak</option>
                                    <option value="Pelatihan / Workshop">Pelatihan / Workshop</option>
                                    <option value="Lainnya">Lainnya</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Judul Tugas <span class="text-danger">*</span></label>
                                <input type="text" name="judul_tugas" id="kbm_judul" class="form-control" maxlength="200" placeholder="Contoh: Tugas Mandiri Bab 3 — Rangkuman & Latihan Soal" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Instruksi Tugas untuk Siswa <span class="text-danger">*</span></label>
                                <textarea name="instruksi_tugas" id="kbm_instruksi" class="form-control" rows="4" placeholder="Tuliskan langkah pengerjaan, halaman buku/modul, dan cara pengumpulan tugas..." required></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Batas Waktu <span class="text-muted fw-normal">(Opsional)</span></label>
                                <input type="datetime-local" name="batas_waktu" id="kbm_batas" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Lampiran File <span class="text-muted fw-normal">(PDF/Word/Gambar, maks 10MB)</span></label>
                                <input type="file" name="lampiran" class="form-control" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.webp">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Tautan Materi / Video / Form <span class="text-muted fw-normal">(Opsional)</span></label>
                                <input type="url" name="tautan_materi" id="kbm_tautan" class="form-control" placeholder="https://drive.google.com/... atau https://youtu.be/...">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold"><i class="fas fa-paper-plane me-1"></i>Kirim Tugas</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Lihat Pengumpulan Siswa per Tugas -->
    <div class="modal fade" id="modalKbmSubs" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
                <div class="modal-header text-white" style="background:linear-gradient(120deg,#0f766e,#14b8a6);">
                    <h5 class="modal-title fw-bold" id="kbmSubsTitle"><i class="fas fa-users me-2"></i>Pengumpulan Tugas</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" id="kbmSubsBody" style="max-height:70vh; overflow-y:auto;"></div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        var activeSubsTriggerBtn = null;
        var activeSubsList = [];
        function escKbm(s) {
            return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }
        function openLihatPengumpulanKbm(btn) {
            activeSubsTriggerBtn = btn;
            var judul = btn.getAttribute('data-judul') || 'Pengumpulan Tugas';
            var raw = btn.getAttribute('data-subs') || '[]';
            var list = [];
            try { list = JSON.parse(raw); } catch (e) {}
            activeSubsList = list;
            document.getElementById('kbmSubsTitle').innerHTML = '<i class="fas fa-users me-2"></i>' + escKbm(judul);
            var body = document.getElementById('kbmSubsBody');
            if (!list.length) {
                body.innerHTML = '<div class="text-center text-muted py-4 small">Belum ada siswa yang mengumpulkan tugas ini.</div>';
            } else {
                var html = '<div class="alert alert-info py-2 px-3 small mb-3"><i class="fas fa-info-circle me-1"></i>Nilai yang Anda simpan di sini otomatis masuk ke menu <strong>Input Nilai Harian</strong> (Jenis: <strong>Tugas</strong>) pada tanggal &amp; mapel terkait.</div>';
                html += '<div class="d-flex flex-column gap-3">';
                for (var i = 0; i < list.length; i++) {
                    var s = list[i];
                    var hasNilai = (s.nilai !== undefined && s.nilai !== null && String(s.nilai) !== '');
                    html += '<div class="border rounded-3 p-3 bg-light">'
                        + '<div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">'
                        + '<div><strong>' + escKbm(s.nama) + '</strong> <span class="text-muted small">(' + escKbm(s.nis) + ')</span></div>'
                        + '<div class="d-flex align-items-center gap-2">'
                        + '<span id="kbmSubBadge_' + s.id + '" class="badge rounded-pill ' + (hasNilai ? 'text-bg-success' : 'text-bg-secondary') + '">' + (hasNilai ? ('Nilai: ' + escKbm(s.nilai)) : 'Belum Dinilai') + '</span>'
                        + '<span class="small text-muted">' + escKbm(s.waktu) + '</span>'
                        + '</div>'
                        + '</div>'
                        + (s.catatan ? '<div class="small text-dark mb-2" style="white-space:pre-line;">' + escKbm(s.catatan) + '</div>' : '')
                        + (s.file ? '<div class="mb-2"><a href="../../uploads/kbm_daring/jawaban/' + encodeURIComponent(s.file) + '" target="_blank" class="btn btn-sm btn-outline-danger rounded-pill px-3"><i class="fas fa-file-pdf me-1"></i>Buka ' + escKbm(s.fname || 'PDF Tugas') + '</a></div>' : '')
                        + '<div class="row g-2 align-items-center pt-2 border-top mt-2">'
                        + '<div class="col-4 col-sm-3"><input type="number" min="0" max="100" step="0.5" id="kbmInpNilai_' + s.id + '" class="form-control form-control-sm fw-bold text-center" placeholder="0-100" value="' + escKbm(s.nilai) + '"></div>'
                        + '<div class="col-8 col-sm-6"><input type="text" maxlength="200" id="kbmInpCat_' + s.id + '" class="form-control form-control-sm" placeholder="Catatan guru (opsional)..." value="' + escKbm(s.catatan_guru) + '"></div>'
                        + '<div class="col-12 col-sm-3 d-grid"><button type="button" class="btn btn-sm btn-success rounded-pill fw-semibold" id="kbmBtnSimpan_' + s.id + '" onclick="simpanNilaiKbm(' + s.id + ', ' + i + ')"><i class="fas fa-save me-1"></i>Simpan Nilai</button></div>'
                        + '</div>'
                        + '<div id="kbmSubMsg_' + s.id + '" class="small mt-1"></div>'
                        + '</div>';
                }
                html += '</div>';
                body.innerHTML = html;
            }
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalKbmSubs')).show();
        }
        function simpanNilaiKbm(subId, idx) {
            var inpN = document.getElementById('kbmInpNilai_' + subId);
            var inpC = document.getElementById('kbmInpCat_' + subId);
            var btn  = document.getElementById('kbmBtnSimpan_' + subId);
            var msg  = document.getElementById('kbmSubMsg_' + subId);
            var bdg  = document.getElementById('kbmSubBadge_' + subId);
            if (!inpN) return;
            var val = (inpN.value || '').trim();
            if (val === '' || isNaN(val) || Number(val) < 0 || Number(val) > 100) {
                if (msg) msg.innerHTML = '<span class="text-danger">Masukkan nilai angka 0 sampai 100.</span>';
                return;
            }
            var oldHtml = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }
            if (msg) msg.innerHTML = '';

            var fd = new FormData();
            fd.append('kbm_action', 'simpan_nilai_ajax');
            fd.append('id_pengumpulan', String(subId));
            fd.append('nilai', val);
            fd.append('catatan_guru', inpC ? inpC.value.trim() : '');

            fetch('manajemen.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (res && res.ok) {
                        if (bdg) { bdg.className = 'badge rounded-pill text-bg-success'; bdg.textContent = 'Nilai: ' + res.nilai; }
                        if (msg) msg.innerHTML = '<span class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i>' + escKbm(res.message || 'Tersimpan ke Nilai Harian') + '</span>';
                        if (activeSubsList[idx]) {
                            activeSubsList[idx].nilai = String(res.nilai);
                            activeSubsList[idx].catatan_guru = res.catatan_guru || '';
                            if (activeSubsTriggerBtn) {
                                activeSubsTriggerBtn.setAttribute('data-subs', JSON.stringify(activeSubsList));
                            }
                        }
                    } else {
                        if (msg) msg.innerHTML = '<span class="text-danger">' + escKbm((res && res.error) || 'Gagal menyimpan nilai.') + '</span>';
                    }
                })
                .catch(function () {
                    if (msg) msg.innerHTML = '<span class="text-danger">Kesalahan jaringan saat menyimpan nilai.</span>';
                })
                .finally(function () {
                    if (btn) { btn.disabled = false; btn.innerHTML = oldHtml; }
                });
        }
        function toggleSidebar() {
            var sb = document.getElementById('sidebar');
            var ov = document.getElementById('sidebarOverlay');
            if (sb) sb.classList.toggle('active');
            if (ov) ov.classList.toggle('active');
        }
        function closeSidebar() {
            var sb = document.getElementById('sidebar');
            var ov = document.getElementById('sidebarOverlay');
            if (sb) sb.classList.remove('active');
            if (ov) ov.classList.remove('active');
        }
        function openModalTugasKbm() {
            document.getElementById('kbm_modal_title').innerHTML = '<i class="fas fa-paper-plane me-2"></i>Kirim Tugas KBM Daring';
            document.getElementById('kbm_id').value = '0';
            document.getElementById('kbm_pair').value = '';
            document.getElementById('kbm_tanggal').value = '<?= date('Y-m-d') ?>';
            document.getElementById('kbm_alasan').value = 'Dinas Luar';
            document.getElementById('kbm_judul').value = '';
            document.getElementById('kbm_instruksi').value = '';
            document.getElementById('kbm_batas').value = '';
            document.getElementById('kbm_tautan').value = '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalKbmTugas')).show();
        }
        function openEditTugasKbm(btn) {
            var raw = btn.getAttribute('data-tugas');
            if (!raw) return;
            var d;
            try { d = JSON.parse(raw); } catch (e) { return; }
            document.getElementById('kbm_modal_title').innerHTML = '<i class="fas fa-pen me-2"></i>Edit Tugas KBM Daring';
            document.getElementById('kbm_id').value = d.id || 0;
            document.getElementById('kbm_pair').value = d.pair || '';
            document.getElementById('kbm_tanggal').value = d.tanggal || '';
            document.getElementById('kbm_alasan').value = d.alasan || 'Dinas Luar';
            document.getElementById('kbm_judul').value = d.judul || '';
            document.getElementById('kbm_instruksi').value = d.instruksi || '';
            document.getElementById('kbm_batas').value = d.batas || '';
            document.getElementById('kbm_tautan').value = d.tautan || '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalKbmTugas')).show();
        }
        var cariEl = document.getElementById('cariTugasKbm');
        if (cariEl) {
            cariEl.addEventListener('input', function () {
                var q = this.value.trim().toLowerCase();
                var vis = 0;
                document.querySelectorAll('#kbmTaskGrid .kbm-task-col').forEach(function (col) {
                    var ok = !q || col.textContent.toLowerCase().indexOf(q) !== -1;
                    col.classList.toggle('d-none', !ok);
                    if (ok) vis++;
                });
                var emp = document.getElementById('kbmFilterKosong');
                if (emp) emp.classList.toggle('d-none', vis > 0);
            });
        }
    </script>
</body>
</html>
