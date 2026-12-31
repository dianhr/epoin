<?php
session_start();
require_once __DIR__ . '/../config/koneksi.php';

header('Content-Type: application/json');

// Keamanan: Hanya Guru/Walas yang boleh mengakses via POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['level']) || ($_SESSION['level'] !== 'walas' && $_SESSION['level'] !== 'guru')) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Silakan login kembali.']);
    exit;
}

$id_dapodik = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$id_siswa = isset($_POST['id_siswa']) ? (int)$_POST['id_siswa'] : 0;
$nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
$response = [];

if ($id_siswa <= 0 || empty($nama)) {
    echo json_encode(['status' => 'error', 'message' => 'Data tidak lengkap: Nama dan ID siswa wajib valid.']);
    exit;
}

// Helper untuk membersihkan input string opsional
function cleanInput($val) {
    if ($val === null) return null;
    $trimmed = trim($val);
    return ($trimmed !== '' && $trimmed !== '-') ? $trimmed : null;
}

// 1. Identitas Pribadi
$nipd = cleanInput($_POST['nipd'] ?? null);
$nisn = cleanInput($_POST['nisn'] ?? null);
$nik = cleanInput($_POST['nik'] ?? null);
$jenis_kelamin = cleanInput($_POST['jenis_kelamin'] ?? null);
$agama = cleanInput($_POST['agama'] ?? null);
$tempat_lahir = cleanInput($_POST['tempat_lahir'] ?? null);
$tanggal_lahir = cleanInput($_POST['tanggal_lahir'] ?? null);
if ($tanggal_lahir === '0000-00-00') $tanggal_lahir = null;
$anak_ke = isset($_POST['anak_ke']) && $_POST['anak_ke'] !== '' ? (int)$_POST['anak_ke'] : null;

// 2. Data Akademik & Sekolah
$rombel = cleanInput($_POST['rombel'] ?? null);
$kelas_rombel = cleanInput($_POST['kelas_rombel'] ?? null);
$tahun_ajaran = cleanInput($_POST['tahun_ajaran'] ?? null);
$sekolah_asal = cleanInput($_POST['sekolah_asal'] ?? null);
$tinggi_badan = isset($_POST['tinggi_badan']) && $_POST['tinggi_badan'] !== '' ? (float)$_POST['tinggi_badan'] : null;
$berat_badan = isset($_POST['berat_badan']) && $_POST['berat_badan'] !== '' ? (float)$_POST['berat_badan'] : null;

// 3. Alamat & Tempat Tinggal
$alamat_jalan = cleanInput($_POST['alamat_jalan'] ?? null);
$rt = cleanInput($_POST['rt'] ?? null);
$rw = cleanInput($_POST['rw'] ?? null);
$dusun = cleanInput($_POST['dusun'] ?? null);
$kelurahan = cleanInput($_POST['kelurahan'] ?? null);
$kecamatan = cleanInput($_POST['kecamatan'] ?? null);
$kode_pos = cleanInput($_POST['kode_pos'] ?? null);
$lintang = isset($_POST['lintang']) && $_POST['lintang'] !== '' ? (float)$_POST['lintang'] : null;
$bujur = isset($_POST['bujur']) && $_POST['bujur'] !== '' ? (float)$_POST['bujur'] : null;

// 4. Bantuan & Rekening
$penerima_kip = isset($_POST['penerima_kip']) ? (int)$_POST['penerima_kip'] : 0;
$no_kks = cleanInput($_POST['no_kks'] ?? null);
$layak_pip = isset($_POST['layak_pip']) ? (int)$_POST['layak_pip'] : 0;
$no_rekening_bank = cleanInput($_POST['no_rekening_bank'] ?? null);
$rekening_atas_nama = cleanInput($_POST['rekening_atas_nama'] ?? null);

// 5. Data Orang Tua & Wali
$nama_ayah = cleanInput($_POST['nama_ayah'] ?? null);
$pekerjaan_ayah = cleanInput($_POST['pekerjaan_ayah'] ?? null);
$nama_ibu = cleanInput($_POST['nama_ibu'] ?? null);
$pekerjaan_ibu = cleanInput($_POST['pekerjaan_ibu'] ?? null);
$nama_wali = cleanInput($_POST['nama_wali'] ?? null);
$pekerjaan_wali = cleanInput($_POST['pekerjaan_wali'] ?? null);
$alamat_wali = cleanInput($_POST['alamat_wali'] ?? null);

// Pastikan id_siswa valid di tb_siswa (ambil juga foto_siswa lama untuk keperluan reset/hapus)
$cekSiswa = $conn->prepare("SELECT id_siswa, foto_siswa FROM tb_siswa WHERE id_siswa = ? LIMIT 1");
if (!$cekSiswa) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal memvalidasi siswa: ' . $conn->error]);
    exit;
}
$cekSiswa->bind_param('i', $id_siswa);
$cekSiswa->execute();
$siswaExists = $cekSiswa->get_result()->fetch_assoc();
$cekSiswa->close();
if (!$siswaExists) {
    echo json_encode(['status' => 'error', 'message' => 'Data siswa tidak ditemukan di tb_siswa.']);
    exit;
}

if ($id_dapodik > 0) {
    $linkSql = "SELECT s.id_siswa
                FROM dapodik_siswa d
                INNER JOIN tb_siswa s ON (
                    (s.nisn IS NOT NULL AND s.nisn != '' AND TRIM(d.nisn) = TRIM(s.nisn))
                    OR (s.nis IS NOT NULL AND s.nis != '' AND TRIM(d.nipd) = TRIM(s.nis))
                    OR LOWER(TRIM(d.nama)) = LOWER(TRIM(s.nama_siswa))
                )
                WHERE d.id_dapodik = ? AND s.id_siswa = ?
                LIMIT 1";
    $linkStmt = $conn->prepare($linkSql);
    if (!$linkStmt) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal memvalidasi data siswa: ' . $conn->error]);
        exit;
    }
    $linkStmt->bind_param('ii', $id_dapodik, $id_siswa);
    $linkStmt->execute();
    $isLinked = $linkStmt->get_result()->fetch_assoc();
    $linkStmt->close();
    if (!$isLinked) {
        echo json_encode(['status' => 'error', 'message' => 'Data siswa tidak cocok untuk diperbarui.']);
        exit;
    }
}

// Baca kolom aktual di tabel dapodik_siswa & pastikan kolom orang tua / wali tersedia
$dpCols = [];
if ($resCols = $conn->query("SHOW COLUMNS FROM dapodik_siswa")) {
    while ($c = $resCols->fetch_assoc()) {
        $dpCols[$c['Field']] = true;
    }
}
$ensureCols = [
    'agama'          => 'VARCHAR(50) DEFAULT NULL',
    'nama_ayah'      => 'VARCHAR(255) DEFAULT NULL',
    'pekerjaan_ayah' => 'VARCHAR(150) DEFAULT NULL',
    'nama_ibu'       => 'VARCHAR(255) DEFAULT NULL',
    'pekerjaan_ibu'  => 'VARCHAR(150) DEFAULT NULL',
    'nama_wali'      => 'VARCHAR(255) DEFAULT NULL',
    'pekerjaan_wali' => 'VARCHAR(150) DEFAULT NULL',
    'alamat_wali'    => 'VARCHAR(255) DEFAULT NULL',
];
foreach ($ensureCols as $colName => $colDef) {
    if (!isset($dpCols[$colName])) {
        if (@$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN `$colName` $colDef")) {
            $dpCols[$colName] = true;
        }
    }
}

$dpFieldSpecs = [
    'nama'               => ['s', $nama],
    'nipd'               => ['s', $nipd],
    'nisn'               => ['s', $nisn],
    'nik'                => ['s', $nik],
    'jenis_kelamin'      => ['s', $jenis_kelamin],
    'agama'              => ['s', $agama],
    'tempat_lahir'       => ['s', $tempat_lahir],
    'tanggal_lahir'      => ['s', $tanggal_lahir],
    'anak_ke'            => ['i', $anak_ke],
    'rombel'             => ['s', $rombel],
    'kelas_rombel'       => ['s', $kelas_rombel],
    'tahun_ajaran'       => ['s', $tahun_ajaran],
    'sekolah_asal'       => ['s', $sekolah_asal],
    'tinggi_badan'       => ['d', $tinggi_badan],
    'berat_badan'        => ['d', $berat_badan],
    'alamat_jalan'       => ['s', $alamat_jalan],
    'rt'                 => ['s', $rt],
    'rw'                 => ['s', $rw],
    'dusun'              => ['s', $dusun],
    'kelurahan'          => ['s', $kelurahan],
    'kecamatan'          => ['s', $kecamatan],
    'kode_pos'           => ['s', $kode_pos],
    'lintang'            => ['d', $lintang],
    'bujur'              => ['d', $bujur],
    'penerima_kip'       => ['i', $penerima_kip],
    'no_kks'             => ['s', $no_kks],
    'layak_pip'          => ['i', $layak_pip],
    'no_rekening_bank'   => ['s', $no_rekening_bank],
    'rekening_atas_nama' => ['s', $rekening_atas_nama],
    'nama_ayah'          => ['s', $nama_ayah],
    'pekerjaan_ayah'     => ['s', $pekerjaan_ayah],
    'nama_ibu'           => ['s', $nama_ibu],
    'pekerjaan_ibu'      => ['s', $pekerjaan_ibu],
    'nama_wali'          => ['s', $nama_wali],
    'pekerjaan_wali'     => ['s', $pekerjaan_wali],
    'alamat_wali'        => ['s', $alamat_wali],
];

$conn->begin_transaction();

if ($id_dapodik > 0) {
    $setParts = [];
    $bindTypes = '';
    $bindVals = [];
    foreach ($dpFieldSpecs as $colName => $spec) {
        if (!isset($dpCols[$colName])) continue;
        $setParts[] = "`$colName` = ?";
        $bindTypes .= $spec[0];
        $bindVals[] = $spec[1];
    }
    if (isset($dpCols['updated_at'])) {
        $setParts[] = "`updated_at` = NOW()";
    }
    $sql = "UPDATE dapodik_siswa SET " . implode(', ', $setParts) . " WHERE id_dapodik = ?";
    $bindTypes .= 'i';
    $bindVals[] = $id_dapodik;

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan query update: ' . $conn->error]);
        exit;
    }
    $stmt->bind_param($bindTypes, ...$bindVals);
} else {
    $insCols = [];
    $insPlaceholders = [];
    $bindTypes = '';
    $bindVals = [];
    foreach ($dpFieldSpecs as $colName => $spec) {
        if (!isset($dpCols[$colName])) continue;
        $insCols[] = "`$colName`";
        $insPlaceholders[] = "?";
        $bindTypes .= $spec[0];
        $bindVals[] = $spec[1];
    }
    if (isset($dpCols['updated_at'])) {
        $insCols[] = "`updated_at`";
        $insPlaceholders[] = "NOW()";
    }
    $sql = "INSERT INTO dapodik_siswa (" . implode(', ', $insCols) . ") VALUES (" . implode(', ', $insPlaceholders) . ")";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Gagal mempersiapkan query insert: ' . $conn->error]);
        exit;
    }
    $stmt->bind_param($bindTypes, ...$bindVals);
}

if (!$stmt->execute()) {
    $err_exec = $stmt->error;
    $stmt->close();
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => 'Gagal memperbarui data: ' . $err_exec]);
    exit;
}
if ($id_dapodik <= 0) {
    $id_dapodik = (int)$conn->insert_id;
}
$stmt->close();

// Sinkronkan nama_siswa, nisn (jika diisi), dan agama ke tb_siswa agar relasi JOIN tidak putus
if ($nisn !== null && $nisn !== '') {
    $siswaUpd = $conn->prepare("UPDATE tb_siswa SET nama_siswa = ?, nisn = ?, agama = ? WHERE id_siswa = ?");
    if ($siswaUpd) {
        $siswaUpd->bind_param('sssi', $nama, $nisn, $agama, $id_siswa);
    }
} else {
    $siswaUpd = $conn->prepare("UPDATE tb_siswa SET nama_siswa = ?, agama = ? WHERE id_siswa = ?");
    if ($siswaUpd) {
        $siswaUpd->bind_param('ssi', $nama, $agama, $id_siswa);
    }
}
if (!$siswaUpd || !$siswaUpd->execute()) {
    $err_s = $siswaUpd ? $siswaUpd->error : $conn->error;
    if ($siswaUpd) $siswaUpd->close();
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyinkronkan data ke tb_siswa: ' . $err_s]);
    exit;
}
$siswaUpd->close();

// Handle reset atau upload file untuk foto_siswa
$foto_message = '';
$is_reset_foto = isset($_POST['reset_foto']) && $_POST['reset_foto'] === '1';
$has_new_upload = isset($_FILES['foto_siswa']) && $_FILES['foto_siswa']['error'] == 0;

if ($is_reset_foto && !$has_new_upload) {
    $old_rel = ltrim(str_replace('\\', '/', trim((string)($siswaExists['foto_siswa'] ?? ''))), '/');
    $project_root = realpath(__DIR__ . '/..');
    $allowed_dirs = array_filter([
        realpath(__DIR__ . '/../assets/img/foto_siswa'),
        realpath(__DIR__ . '/../uploads/foto_siswa'),
        realpath(__DIR__ . '/../uploads/siswa'),
        realpath(__DIR__ . '/../assets/foto_siswa'),
    ]);

    if ($old_rel !== '' && $project_root) {
        $candidates = [$project_root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $old_rel)];
        $base = basename($old_rel);
        if ($base !== '') {
            foreach ($allowed_dirs as $adir) {
                $candidates[] = $adir . DIRECTORY_SEPARATOR . $base;
            }
        }
        foreach (array_unique($candidates) as $cand) {
            $realCand = realpath($cand);
            if (!$realCand || !is_file($realCand)) continue;
            foreach ($allowed_dirs as $adir) {
                $prefix = rtrim($adir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
                if (strncasecmp($realCand, $prefix, strlen($prefix)) === 0) {
                    @unlink($realCand);
                    break;
                }
            }
        }
    }

    $resetFotoStmt = $conn->prepare("UPDATE tb_siswa SET foto_siswa = '' WHERE id_siswa = ?");
    if ($resetFotoStmt) {
        $resetFotoStmt->bind_param('i', $id_siswa);
        if ($resetFotoStmt->execute()) {
            $foto_message = ' Foto siswa berhasil direset/dihapus.';
            $response['foto_reset'] = true;
        } else {
            $foto_message = ' Gagal mereset foto di database.';
        }
        $resetFotoStmt->close();
    }
} elseif ($has_new_upload) {
    $upload_dir = __DIR__ . '/../uploads/siswa/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $file_info = pathinfo($_FILES['foto_siswa']['name']);
    $file_ext = strtolower($file_info['extension'] ?? 'jpg');
    $new_filename = 'siswa_' . $id_siswa . '_' . time() . '.' . $file_ext;
    $target_file = $upload_dir . $new_filename;

    if (move_uploaded_file($_FILES['foto_siswa']['tmp_name'], $target_file)) {
        $fotoStmt = $conn->prepare("UPDATE tb_siswa SET foto_siswa = ? WHERE id_siswa = ?");
        if ($fotoStmt) {
            $fotoStmt->bind_param('si', $new_filename, $id_siswa);
            if (!$fotoStmt->execute()) {
                $foto_message = ' Gagal memperbarui foto di database.';
            } else {
                $foto_message = ' Foto berhasil diperbarui.';
                $response['new_foto_filename'] = $new_filename;
            }
            $fotoStmt->close();
        }
    } else {
        $foto_message = ' Gagal mengunggah file foto.';
    }
}

$conn->commit();
$response['status'] = 'success';
$response['message'] = 'Data siswa Dapodik berhasil diperbarui.' . $foto_message;
$response['updated_data'] = [
    'id_dapodik' => $id_dapodik,
    'id_siswa' => $id_siswa,
    'nama' => $nama,
    'nipd' => $nipd,
    'nisn' => $nisn,
    'nik' => $nik,
    'jenis_kelamin' => $jenis_kelamin,
    'agama' => $agama,
    'tempat_lahir' => $tempat_lahir,
    'tanggal_lahir' => $tanggal_lahir,
    'anak_ke' => $anak_ke,
    'rombel' => $rombel,
    'kelas_rombel' => $kelas_rombel,
    'tahun_ajaran' => $tahun_ajaran,
    'sekolah_asal' => $sekolah_asal,
    'tinggi_badan' => $tinggi_badan,
    'berat_badan' => $berat_badan,
    'alamat_jalan' => $alamat_jalan,
    'rt' => $rt,
    'rw' => $rw,
    'dusun' => $dusun,
    'kelurahan' => $kelurahan,
    'kecamatan' => $kecamatan,
    'kode_pos' => $kode_pos,
    'lintang' => $lintang,
    'bujur' => $bujur,
    'penerima_kip' => $penerima_kip,
    'no_kks' => $no_kks,
    'layak_pip' => $layak_pip,
    'no_rekening_bank' => $no_rekening_bank,
    'rekening_atas_nama' => $rekening_atas_nama,
    'nama_ayah' => $nama_ayah,
    'pekerjaan_ayah' => $pekerjaan_ayah,
    'nama_ibu' => $nama_ibu,
    'pekerjaan_ibu' => $pekerjaan_ibu,
    'nama_wali' => $nama_wali,
    'pekerjaan_wali' => $pekerjaan_wali,
    'alamat_wali' => $alamat_wali,
];
echo json_encode($response);
$conn->close();