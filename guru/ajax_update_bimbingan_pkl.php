<?php
session_start();
include '../config/koneksi.php';
include '../includes/pkl_monitoring_db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'])) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Metode permintaan tidak valid.']);
    exit;
}

pkl_monitoring_ensure_tables($conn);

$action_pkl = trim((string)($_POST['action'] ?? ''));

// Ambil dan sanitasi data
$id_pkl = isset($_POST['id_pkl']) ? (int)$_POST['id_pkl'] : 0;
$id_guru = isset($_SESSION['id_guru']) ? (int)$_SESSION['id_guru'] : 0;
$nilai_pkl = isset($_POST['nilai_pkl']) && $_POST['nilai_pkl'] !== '' ? $_POST['nilai_pkl'] : null;
$capaian_nilai_post = isset($_POST['capaian_nilai']) && is_array($_POST['capaian_nilai']) ? $_POST['capaian_nilai'] : [];
$capaian_desk_post  = isset($_POST['capaian_deskripsi']) && is_array($_POST['capaian_deskripsi']) ? $_POST['capaian_deskripsi'] : [];

// Mode khusus: Simpan Nilai per Capaian Kompetensi saja (tanpa mengubah data DUDI/periode)
if ($action_pkl === 'simpan_nilai_capaian') {
    if ($id_pkl <= 0 || $id_guru <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID PKL tidak valid.']);
        exit;
    }

    $stmt_check = $conn->prepare("SELECT id_pkl, id_siswa FROM data_pkl WHERE id_pkl = ? AND id_guru = ?");
    $stmt_check->bind_param('ii', $id_pkl, $id_guru);
    $stmt_check->execute();
    $row_chk_pkl = $stmt_check->get_result()->fetch_assoc();
    if (!$row_chk_pkl) {
        echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki izin untuk mengubah nilai siswa ini.']);
        exit;
    }
    $id_siswa_pkl = (int)($row_chk_pkl['id_siswa'] ?? 0);
    $stmt_check->close();

    $valid_items = [];
    $sum_c = 0.0;
    $cnt_c = 0;
    foreach ($capaian_nilai_post as $cap_id_raw => $val_raw) {
        $cap_id = (int)$cap_id_raw;
        if ($cap_id <= 0) continue;
        $val_str = trim((string)$val_raw);
        if ($val_str === '') {
            $valid_items[$cap_id] = null;
            continue;
        }
        if (!is_numeric($val_str) || (float)$val_str < 0 || (float)$val_str > 100) {
            echo json_encode(['status' => 'error', 'message' => 'Setiap nilai capaian kompetensi harus berupa angka antara 0 dan 100.']);
            exit;
        }
        $num = round((float)$val_str, 2);
        $raw_desk = trim((string)($capaian_desk_post[$cap_id_raw] ?? ''));
        $clean_desk = trim(preg_replace('/^(?:Murid\s+)?(?:sangat kompeten|cukup kompeten|belum kompeten|kompeten)(?:\s*[—:\-]\s*|\s+)/iu', '', $raw_desk));
        if (preg_match('/^[A-Z][a-z]/u', $clean_desk)) {
            $clean_desk = mb_strtolower(mb_substr($clean_desk, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($clean_desk, 1, null, 'UTF-8');
        }
        $pred = $num >= 90 ? 'Murid sangat kompeten' : ($num >= 75 ? 'Murid kompeten' : ($num >= 60 ? 'Murid cukup kompeten' : 'Murid belum kompeten'));
        $valid_items[$cap_id] = [
            'nilai' => $num,
            'deskripsi' => $clean_desk !== '' ? ($pred . ' ' . $clean_desk) : $pred,
        ];
        $sum_c += $num;
        $cnt_c++;
    }

    if ($cnt_c > 0) {
        $nilai_pkl = (string)round($sum_c / $cnt_c);
    } elseif ($nilai_pkl !== null && (!is_numeric($nilai_pkl) || $nilai_pkl < 0 || $nilai_pkl > 100)) {
        echo json_encode(['status' => 'error', 'message' => 'Nilai akhir PKL harus antara 0 dan 100.']);
        exit;
    }

    $stUpCap = $conn->prepare("
        INSERT INTO pkl_nilai_capaian (id_pkl, id_capaian, deskripsi, nilai)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE deskripsi = VALUES(deskripsi), nilai = VALUES(nilai)
    ");
    $stDelCap = $conn->prepare("DELETE FROM pkl_nilai_capaian WHERE id_pkl = ? AND id_capaian = ?");
    foreach ($valid_items as $cap_id => $cap_info) {
        if ($cap_info === null) {
            if ($stDelCap) {
                $stDelCap->bind_param('ii', $id_pkl, $cap_id);
                $stDelCap->execute();
            }
        } elseif ($stUpCap) {
            $desk_v = $cap_info['deskripsi'];
            $nil_v = $cap_info['nilai'];
            $stUpCap->bind_param('iisd', $id_pkl, $cap_id, $desk_v, $nil_v);
            $stUpCap->execute();
        }
    }
    if ($stUpCap) $stUpCap->close();
    if ($stDelCap) $stDelCap->close();

    // Update nilai_pkl utama pada data_pkl
    $stUpNilai = $conn->prepare("UPDATE data_pkl SET nilai_pkl = ? WHERE id_pkl = ? AND id_guru = ?");
    if ($stUpNilai) {
        $stUpNilai->bind_param('sii', $nilai_pkl, $id_pkl, $id_guru);
        $stUpNilai->execute();
        $stUpNilai->close();
    }

    // Sinkronkan nilai rata-rata dari komponen PKL ke tb_leger_nilai
    $legerSyncInfo = null;
    if ($id_siswa_pkl > 0 && $nilai_pkl !== null && is_numeric($nilai_pkl)) {
        $legerSyncInfo = pkl_sync_nilai_to_leger($conn, $id_siswa_pkl, (float)$nilai_pkl, '', 0, 'guru/ajax_update_bimbingan_pkl.php');
    }

    $nilai_capaian_rows = [];
    $stFetchCap = $conn->prepare("SELECT id_capaian, deskripsi, nilai FROM pkl_nilai_capaian WHERE id_pkl = ? ORDER BY id ASC");
    if ($stFetchCap) {
        $stFetchCap->bind_param('i', $id_pkl);
        $stFetchCap->execute();
        $resCap = $stFetchCap->get_result();
        while ($cr = $resCap->fetch_assoc()) $nilai_capaian_rows[] = $cr;
        $stFetchCap->close();
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Nilai per Capaian Kompetensi berhasil disimpan' . (!empty($legerSyncInfo['ok']) ? ' & nilai rata-rata (' . $legerSyncInfo['nilai'] . ') otomatis masuk ke leger Semester ' . $legerSyncInfo['semester'] . '.' : '.'),
        'updated_data' => [
            'id_pkl' => $id_pkl,
            'nilai_pkl' => $nilai_pkl,
            'nilai_capaian' => $nilai_capaian_rows,
            'leger_sync' => $legerSyncInfo,
        ],
    ]);
    $conn->close();
    exit;
}

$id_perusahaan = isset($_POST['id_perusahaan']) ? (int)$_POST['id_perusahaan'] : 0;
$mulai = isset($_POST['mulai']) ? $_POST['mulai'] : null;
$akhir = isset($_POST['akhir']) ? $_POST['akhir'] : null;
$pembimbing_industri = isset($_POST['pembimbing_industri']) ? trim($_POST['pembimbing_industri']) : null;
$catatan_pkl = isset($_POST['catatan_pkl']) ? trim($_POST['catatan_pkl']) : null;

// Validasi dasar
if ($id_pkl <= 0 || $id_guru <= 0 || $id_perusahaan <= 0 || empty($mulai) || empty($akhir)) {
    echo json_encode(['status' => 'error', 'message' => 'Data tidak lengkap atau tidak valid.']);
    exit;
}

// Validasi nilai per deskripsi capaian kompetensi
$valid_capaian_items = [];
$sum_cap = 0.0;
$cnt_cap = 0;
foreach ($capaian_nilai_post as $cap_id_raw => $val_raw) {
    $cap_id = (int)$cap_id_raw;
    if ($cap_id <= 0) continue;
    $val_str = trim((string)$val_raw);
    if ($val_str === '') {
        $valid_capaian_items[$cap_id] = null;
        continue;
    }
    if (!is_numeric($val_str) || (float)$val_str < 0 || (float)$val_str > 100) {
        echo json_encode(['status' => 'error', 'message' => 'Setiap nilai capaian kompetensi harus berupa angka antara 0 dan 100.']);
        exit;
    }
    $num = round((float)$val_str, 2);
    $raw_desk = trim((string)($capaian_desk_post[$cap_id_raw] ?? ''));
    // Bersihkan prefiks predikat lama agar tidak dobel, lalu susun kalimat "Murid [predikat] [deskripsi]"
    $clean_desk = trim(preg_replace('/^(?:Murid\s+)?(?:sangat kompeten|cukup kompeten|belum kompeten|kompeten)(?:\s*[—:\-]\s*|\s+)/iu', '', $raw_desk));
    if (preg_match('/^[A-Z][a-z]/u', $clean_desk)) {
        $clean_desk = mb_strtolower(mb_substr($clean_desk, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($clean_desk, 1, null, 'UTF-8');
    }
    if ($num >= 90) {
        $predikat = 'Murid sangat kompeten';
    } elseif ($num >= 75) {
        $predikat = 'Murid kompeten';
    } elseif ($num >= 60) {
        $predikat = 'Murid cukup kompeten';
    } else {
        $predikat = 'Murid belum kompeten';
    }
    $desk_final = $clean_desk !== '' ? ($predikat . ' ' . $clean_desk) : $predikat;
    $valid_capaian_items[$cap_id] = [
        'nilai' => $num,
        'deskripsi' => $desk_final,
    ];
    $sum_cap += $num;
    $cnt_cap++;
}

// Jika ada nilai capaian yang diisi, selalu hitung rata-rata dari komponen capaian sebagai nilai akhir PKL
if ($cnt_cap > 0) {
    $nilai_pkl = (string)round($sum_cap / $cnt_cap);
}

// Validasi nilai akhir PKL
if ($nilai_pkl !== null) {
    if (!is_numeric($nilai_pkl) || $nilai_pkl < 0 || $nilai_pkl > 100) {
        echo json_encode(['status' => 'error', 'message' => 'Nilai harus berupa angka antara 0 dan 100.']);
        exit;
    }
}

// Verifikasi kepemilikan
$stmt_check = $conn->prepare("SELECT id_pkl, id_siswa FROM data_pkl WHERE id_pkl = ? AND id_guru = ?");
$stmt_check->bind_param('ii', $id_pkl, $id_guru);
$stmt_check->execute();
$row_chk_main = $stmt_check->get_result()->fetch_assoc();
if (!$row_chk_main) {
    echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki izin untuk mengubah data ini.']);
    exit;
}
$id_siswa_main = (int)($row_chk_main['id_siswa'] ?? 0);
$stmt_check->close();

// Update data utama PKL
$stmt_update = $conn->prepare(
    "UPDATE data_pkl 
     SET id_perusahaan = ?, mulai = ?, akhir = ?, pembimbing_industri = ?, nilai_pkl = ?, catatan_pkl = ? 
     WHERE id_pkl = ?"
);
if (!$stmt_update) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan query pembaruan: ' . $conn->error]);
    exit;
}
$stmt_update->bind_param('isssssi', $id_perusahaan, $mulai, $akhir, $pembimbing_industri, $nilai_pkl, $catatan_pkl, $id_pkl);

if ($stmt_update->execute()) {
    // Simpan / hapus nilai per deskripsi capaian kompetensi
    if (!empty($valid_capaian_items)) {
        $stUpCap = $conn->prepare("
            INSERT INTO pkl_nilai_capaian (id_pkl, id_capaian, deskripsi, nilai)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE deskripsi = VALUES(deskripsi), nilai = VALUES(nilai)
        ");
        $stDelCap = $conn->prepare("DELETE FROM pkl_nilai_capaian WHERE id_pkl = ? AND id_capaian = ?");
        foreach ($valid_capaian_items as $cap_id => $cap_info) {
            if ($cap_info === null) {
                if ($stDelCap) {
                    $stDelCap->bind_param('ii', $id_pkl, $cap_id);
                    $stDelCap->execute();
                }
            } elseif ($stUpCap) {
                $desk_val = $cap_info['deskripsi'];
                $nil_val = $cap_info['nilai'];
                $stUpCap->bind_param('iisd', $id_pkl, $cap_id, $desk_val, $nil_val);
                $stUpCap->execute();
            }
        }
        if ($stUpCap) $stUpCap->close();
        if ($stDelCap) $stDelCap->close();
    }

    // Sinkronkan nilai rata-rata PKL ke tb_leger_nilai
    $legerSyncMain = null;
    if ($id_siswa_main > 0 && $nilai_pkl !== null && is_numeric($nilai_pkl)) {
        $legerSyncMain = pkl_sync_nilai_to_leger($conn, $id_siswa_main, (float)$nilai_pkl, '', 0, 'guru/ajax_update_bimbingan_pkl.php');
    }

    // Ambil data yang sudah diperbarui untuk dikirim kembali ke klien
    $stmt_fetch = $conn->prepare("
        SELECT dp.id_pkl, dp.id_perusahaan, dp.mulai, dp.akhir, dp.nilai_pkl, dp.pembimbing_industri, dp.catatan_pkl,
               s.nama_siswa, s.nis, s.nisn,
               k.nama_kelas,
               p.nama_perusahaan, p.alamat, p.pembimbing_industri AS pembimbing_industri_perusahaan
        FROM data_pkl dp
        LEFT JOIN tb_siswa s ON s.id_siswa = dp.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan
        WHERE dp.id_pkl = ?
    ");
    $stmt_fetch->bind_param('i', $id_pkl);
    $stmt_fetch->execute();
    $updated_data = $stmt_fetch->get_result()->fetch_assoc();
    $stmt_fetch->close();

    // Lampirkan rincian nilai capaian kompetensi terbaru
    $nilai_capaian_rows = [];
    $stFetchCap = $conn->prepare("
        SELECT id_capaian, deskripsi, nilai
        FROM pkl_nilai_capaian
        WHERE id_pkl = ?
        ORDER BY id ASC
    ");
    if ($stFetchCap) {
        $stFetchCap->bind_param('i', $id_pkl);
        $stFetchCap->execute();
        $resCap = $stFetchCap->get_result();
        while ($cr = $resCap->fetch_assoc()) {
            $nilai_capaian_rows[] = $cr;
        }
        $stFetchCap->close();
    }
    $updated_data['nilai_capaian'] = $nilai_capaian_rows;

    echo json_encode([
        'status' => 'success', 
        'message' => 'Data bimbingan & nilai capaian PKL berhasil diperbarui.',
        'updated_data' => $updated_data
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Gagal memperbarui data: ' . $stmt_update->error]);
}

$stmt_update->close();
$conn->close();
?>