<?php
session_start();
// Aktifkan error reporting untuk debugging (bisa dimatikan kembali jika sudah normal)
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once __DIR__ . '/../../config/koneksi.php';

// Cek koneksi database
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// Cek akses hanya untuk guru, walas, atau admin
if (!isset($_SESSION['level']) || ($_SESSION['level'] != 'guru' && $_SESSION['level'] != 'walas' && $_SESSION['level'] != 'admin')) {
    header("Location: ../../login.php");
    exit;
}

// Ambil parameter dari URL
$id_siswa = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
$tahun_pelajaran = isset($_GET['tahun_pelajaran']) ? $_GET['tahun_pelajaran'] : '';
$semester = isset($_GET['semester']) ? (int)$_GET['semester'] : 0;
$kelas = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;

// Cek apakah id_siswa valid
if ($id_siswa <= 0) {
    echo "ID Siswa tidak valid!";
    exit;
}

if (empty($_SESSION['csrf_biodata'])) {
    $_SESSION['csrf_biodata'] = bin2hex(random_bytes(24));
}
$biodata_flash = isset($_GET['saved']) && $_GET['saved'] === '1'
    ? 'Perubahan biodata murid berhasil disimpan dan langsung diterapkan pada pratinjau cetak.'
    : '';
$biodata_err = '';

// Ambil data utama siswa dari tb_siswa + kelas
$stmt = $conn->prepare("
    SELECT s.*, k.nama_kelas AS nama_kelas_siswa
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    WHERE s.id_siswa = ?
    LIMIT 1
");
if (!$stmt) {
    die("Prepare statement gagal: " . $conn->error);
}
$stmt->bind_param("i", $id_siswa);
if (!$stmt->execute()) {
    die("Execute gagal: " . $stmt->error);
}
$result = $stmt->get_result();
$tb_siswa = $result->fetch_assoc();
$stmt->close();

if (!$tb_siswa) {
    echo "Data siswa tidak ditemukan: id_siswa=$id_siswa";
    exit;
}

// Deteksi kolom aktual dapodik_siswa agar ORDER BY tidak pernah gagal jika updated_at tidak ada
$dpCols = [];
if ($rcDp = @$conn->query("SHOW COLUMNS FROM dapodik_siswa")) {
    while ($cDp = $rcDp->fetch_assoc()) {
        $dpCols[$cDp['Field']] = true;
    }
}
$dpOrderSql = isset($dpCols['updated_at']) ? 'ORDER BY updated_at DESC, id_dapodik DESC' : 'ORDER BY id_dapodik DESC';

// Ambil data lengkap terbaru dari dapodik_siswa (prioritas: NISN -> NIPD/NIS -> Nama)
$dapodik = [];
$nisVal  = trim((string)($tb_siswa['nis'] ?? ''));
$nisnVal = trim((string)($tb_siswa['nisn'] ?? ''));
$namaVal = trim((string)($tb_siswa['nama_siswa'] ?? ''));

if (!empty($dpCols)) {
    if ($nisnVal !== '' && isset($dpCols['nisn'])) {
        $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nisn) = ? $dpOrderSql LIMIT 1");
        if ($stD) {
            $stD->bind_param('s', $nisnVal);
            if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) $dapodik = $rD;
            $stD->close();
        }
    }
    if (empty($dapodik) && $nisVal !== '' && isset($dpCols['nipd'])) {
        $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE TRIM(nipd) = ? $dpOrderSql LIMIT 1");
        if ($stD) {
            $stD->bind_param('s', $nisVal);
            if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) $dapodik = $rD;
            $stD->close();
        }
    }
    if (empty($dapodik) && $namaVal !== '' && isset($dpCols['nama'])) {
        $stD = @$conn->prepare("SELECT * FROM dapodik_siswa WHERE LOWER(TRIM(nama)) = LOWER(?) $dpOrderSql LIMIT 1");
        if ($stD) {
            $stD->bind_param('s', $namaVal);
            if ($stD->execute() && ($rD = $stD->get_result()->fetch_assoc())) $dapodik = $rD;
            $stD->close();
        }
    }
}

// Proses Simpan Edit Biodata (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'simpan_biodata') {
    $csrf_post = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)$_SESSION['csrf_biodata'], $csrf_post)) {
        $biodata_err = 'Sesi tidak valid. Silakan muat ulang halaman lalu coba lagi.';
    } else {
        $cleanPost = function ($key) {
            $v = trim((string)($_POST[$key] ?? ''));
            return ($v === '' || $v === '-') ? null : $v;
        };

        $p_nama   = trim((string)($_POST['nama'] ?? ''));
        $p_nipd   = $cleanPost('nipd');
        $p_nisn   = $cleanPost('nisn');
        $p_nik    = $cleanPost('nik');
        $p_tlahir = $cleanPost('tempat_lahir');
        $p_tgl    = $cleanPost('tanggal_lahir');
        if ($p_tgl === '0000-00-00') $p_tgl = null;
        $p_jk     = $cleanPost('jenis_kelamin');
        $p_agama  = $cleanPost('agama');
        $p_status = $cleanPost('status_dalam_keluarga');
        $p_anak   = (isset($_POST['anak_ke']) && trim((string)$_POST['anak_ke']) !== '') ? (int)$_POST['anak_ke'] : null;
        $p_tinggi = (isset($_POST['tinggi_badan']) && trim((string)$_POST['tinggi_badan']) !== '') ? (float)$_POST['tinggi_badan'] : null;
        $p_berat  = (isset($_POST['berat_badan']) && trim((string)$_POST['berat_badan']) !== '') ? (float)$_POST['berat_badan'] : null;
        $p_jalan  = $cleanPost('alamat_jalan');
        $p_rt     = $cleanPost('rt');
        $p_rw     = $cleanPost('rw');
        $p_dusun  = $cleanPost('dusun');
        $p_kel    = $cleanPost('kelurahan');
        $p_kec    = $cleanPost('kecamatan');
        $p_kpos   = $cleanPost('kode_pos');
        $p_hp     = $cleanPost('hp');
        $p_lint   = (isset($_POST['lintang']) && trim((string)$_POST['lintang']) !== '') ? (float)str_replace(',', '.', trim((string)$_POST['lintang'])) : null;
        $p_bujur  = (isset($_POST['bujur']) && trim((string)$_POST['bujur']) !== '') ? (float)str_replace(',', '.', trim((string)$_POST['bujur'])) : null;
        $p_asal   = $cleanPost('sekolah_asal');
        $p_rombel = $cleanPost('rombel');
        $p_kls    = $cleanPost('kelas_rombel');
        if ($p_rombel === null && $p_kls !== null) $p_rombel = $p_kls;
        $p_ta_dp  = $cleanPost('tahun_ajaran');
        $p_tgl_d  = $cleanPost('tanggal_diterima');
        if ($p_tgl_d === '0000-00-00') $p_tgl_d = null;
        $p_n_ayah = $cleanPost('nama_ayah');
        $p_p_ayah = $cleanPost('pekerjaan_ayah');
        $p_n_ibu  = $cleanPost('nama_ibu');
        $p_p_ibu  = $cleanPost('pekerjaan_ibu');
        $p_a_ortu = $cleanPost('alamat_orangtua');
        $p_n_wali = $cleanPost('nama_wali');
        $p_a_wali = $cleanPost('alamat_wali');
        $p_p_wali = $cleanPost('pekerjaan_wali');
        $p_kip    = isset($_POST['penerima_kip']) ? (int)$_POST['penerima_kip'] : 0;
        $p_kks    = $cleanPost('no_kks');
        $p_pip    = isset($_POST['layak_pip']) ? (int)$_POST['layak_pip'] : 0;
        $p_norek  = $cleanPost('no_rekening_bank');
        $p_anrek  = $cleanPost('rekening_atas_nama');

        if ($p_nama === '') {
            $biodata_err = 'Nama lengkap murid wajib diisi.';
        } else {
            // Pastikan kolom tambahan tersedia di dapodik_siswa bila belum ada
            if (!empty($dpCols)) {
                $extraCols = [
                    'status_dalam_keluarga' => "VARCHAR(60) DEFAULT NULL",
                    'tanggal_diterima'      => "DATE DEFAULT NULL",
                    'alamat_orangtua'       => "TEXT DEFAULT NULL",
                    'alamat_wali'           => "TEXT DEFAULT NULL",
                    'hp'                    => "VARCHAR(40) DEFAULT NULL",
                    'kelas_rombel'          => "VARCHAR(80) DEFAULT NULL",
                ];
                foreach ($extraCols as $cName => $cDef) {
                    if (!isset($dpCols[$cName])) {
                        if (@$conn->query("ALTER TABLE dapodik_siswa ADD COLUMN `$cName` $cDef")) {
                            $dpCols[$cName] = true;
                        }
                    }
                }
            }

            // 1. Update tb_siswa (kolom yang tersedia)
            $tbCols = [];
            if ($rcTb = @$conn->query("SHOW COLUMNS FROM tb_siswa")) {
                while ($ct = $rcTb->fetch_assoc()) $tbCols[$ct['Field']] = true;
            }
            $tbSet = [];
            $tbTypes = '';
            $tbVals = [];
            $addTb = function ($col, $val, $t = 's') use (&$tbSet, &$tbTypes, &$tbVals, $tbCols) {
                if (isset($tbCols[$col])) {
                    $tbSet[] = "`$col` = ?";
                    $tbTypes .= $t;
                    $tbVals[] = $val;
                }
            };
            $addTb('nama_siswa', $p_nama);
            if ($p_nipd !== null) $addTb('nis', $p_nipd);
            $addTb('nisn', $p_nisn ?? '');
            if ($p_agama !== null) $addTb('agama', $p_agama);
            if ($p_jk !== null) $addTb('jenis_kelamin', $p_jk);
            if ($p_tlahir !== null) $addTb('tempat_lahir', $p_tlahir);
            if ($p_tgl !== null) $addTb('tanggal_lahir', $p_tgl);
            if ($p_jalan !== null) $addTb('alamat', $p_jalan);
            if ($p_hp !== null) $addTb('no_hp', $p_hp);

            // Handle Upload / Reset Foto Siswa
            $is_reset_foto  = (isset($_POST['reset_foto']) && $_POST['reset_foto'] === '1');
            $has_new_upload = (isset($_FILES['foto_siswa']) && isset($_FILES['foto_siswa']['error']) && (int)$_FILES['foto_siswa']['error'] === UPLOAD_ERR_OK && is_uploaded_file($_FILES['foto_siswa']['tmp_name']));

            $deleteOldFotoSafe = function ($oldRelRaw) {
                $old_rel = ltrim(str_replace('\\', '/', trim((string)$oldRelRaw)), '/');
                if ($old_rel === '') return;
                $project_root = realpath(dirname(__DIR__, 2));
                if (!$project_root) return;
                $allowed_dirs = array_filter([
                    realpath($project_root . '/assets/img/foto_siswa'),
                    realpath($project_root . '/uploads/foto_siswa'),
                    realpath($project_root . '/uploads/siswa'),
                    realpath($project_root . '/assets/foto_siswa'),
                ]);
                $baseName = basename($old_rel);
                $candidates = [
                    $project_root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $old_rel),
                    $project_root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'siswa' . DIRECTORY_SEPARATOR . $baseName,
                    $project_root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'foto_siswa' . DIRECTORY_SEPARATOR . $baseName,
                    $project_root . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'foto_siswa' . DIRECTORY_SEPARATOR . $baseName,
                    $project_root . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'foto_siswa' . DIRECTORY_SEPARATOR . $baseName,
                ];
                foreach (array_unique($candidates) as $cand) {
                    $realCand = realpath($cand);
                    if (!$realCand || !is_file($realCand)) continue;
                    foreach ($allowed_dirs as $ad) {
                        if (strpos($realCand, $ad . DIRECTORY_SEPARATOR) === 0) {
                            @unlink($realCand);
                            break;
                        }
                    }
                }
            };

            if ($has_new_upload) {
                $tmpFile = $_FILES['foto_siswa']['tmp_name'];
                $imgInfo = @getimagesize($tmpFile);
                $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if ($imgInfo && isset($allowedMimes[$imgInfo['mime']])) {
                    $upload_dir = dirname(__DIR__, 2) . '/uploads/siswa/';
                    if (!is_dir($upload_dir)) {
                        @mkdir($upload_dir, 0755, true);
                    }
                    $new_filename = 'siswa_' . $id_siswa . '_' . time() . '.jpg';
                    $target_file  = $upload_dir . $new_filename;
                    $savedOk = false;

                    // Resize otomatis ke maks 480x720 px (JPEG 82%) bila GD tersedia
                    if (function_exists('imagecreatetruecolor')) {
                        $srcImg = null;
                        if ($imgInfo['mime'] === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
                            $srcImg = @imagecreatefromjpeg($tmpFile);
                            if ($srcImg && function_exists('exif_read_data')) {
                                $exif = @exif_read_data($tmpFile);
                                $ori = (int)($exif['Orientation'] ?? 1);
                                if ($ori === 3) $srcImg = imagerotate($srcImg, 180, 0);
                                elseif ($ori === 6) $srcImg = imagerotate($srcImg, -90, 0);
                                elseif ($ori === 8) $srcImg = imagerotate($srcImg, 90, 0);
                            }
                        } elseif ($imgInfo['mime'] === 'image/png' && function_exists('imagecreatefrompng')) {
                            $srcImg = @imagecreatefrompng($tmpFile);
                        } elseif ($imgInfo['mime'] === 'image/webp' && function_exists('imagecreatefromwebp')) {
                            $srcImg = @imagecreatefromwebp($tmpFile);
                        }
                        if ($srcImg) {
                            $sw = imagesx($srcImg);
                            $sh = imagesy($srcImg);
                            $scale = min(480 / max(1, $sw), 720 / max(1, $sh), 1.0);
                            $nw = max(1, (int)round($sw * $scale));
                            $nh = max(1, (int)round($sh * $scale));
                            $dstImg = imagecreatetruecolor($nw, $nh);
                            $white = imagecolorallocate($dstImg, 255, 255, 255);
                            imagefill($dstImg, 0, 0, $white);
                            imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $nw, $nh, $sw, $sh);
                            $savedOk = @imagejpeg($dstImg, $target_file, 82);
                            imagedestroy($dstImg);
                            imagedestroy($srcImg);
                        }
                    }
                    if (!$savedOk) {
                        $extFallback = $allowedMimes[$imgInfo['mime']];
                        $new_filename = 'siswa_' . $id_siswa . '_' . time() . '.' . $extFallback;
                        $target_file  = $upload_dir . $new_filename;
                        $savedOk = @move_uploaded_file($tmpFile, $target_file);
                    }
                    if ($savedOk) {
                        $deleteOldFotoSafe($tb_siswa['foto_siswa'] ?? '');
                        $addTb('foto_siswa', $new_filename);
                    }
                }
            } elseif ($is_reset_foto) {
                $deleteOldFotoSafe($tb_siswa['foto_siswa'] ?? '');
                $addTb('foto_siswa', '');
            }
            if (!empty($tbSet)) {
                $tbTypes .= 'i';
                $tbVals[] = $id_siswa;
                $stTb = @$conn->prepare("UPDATE tb_siswa SET " . implode(', ', $tbSet) . " WHERE id_siswa = ?");
                if ($stTb) {
                    $stTb->bind_param($tbTypes, ...$tbVals);
                    $stTb->execute();
                    $stTb->close();
                }
            }

            // 2. Update atau Insert ke dapodik_siswa
            if (!empty($dpCols)) {
                $dpData = [
                    'nama'                  => ['s', $p_nama],
                    'nipd'                  => ['s', $p_nipd],
                    'nisn'                  => ['s', $p_nisn],
                    'nik'                   => ['s', $p_nik],
                    'tempat_lahir'          => ['s', $p_tlahir],
                    'tanggal_lahir'         => ['s', $p_tgl],
                    'jenis_kelamin'         => ['s', $p_jk],
                    'agama'                 => ['s', $p_agama],
                    'status_dalam_keluarga' => ['s', $p_status],
                    'anak_ke'               => ['i', $p_anak],
                    'tinggi_badan'          => ['d', $p_tinggi],
                    'berat_badan'           => ['d', $p_berat],
                    'alamat_jalan'          => ['s', $p_jalan],
                    'rt'                    => ['s', $p_rt],
                    'rw'                    => ['s', $p_rw],
                    'dusun'                 => ['s', $p_dusun],
                    'kelurahan'             => ['s', $p_kel],
                    'kecamatan'             => ['s', $p_kec],
                    'kode_pos'              => ['s', $p_kpos],
                    'hp'                    => ['s', $p_hp],
                    'telepon'               => ['s', $p_hp],
                    'lintang'               => ['d', $p_lint],
                    'bujur'                 => ['d', $p_bujur],
                    'sekolah_asal'          => ['s', $p_asal],
                    'rombel'                => ['s', $p_rombel],
                    'kelas_rombel'          => ['s', $p_kls],
                    'tahun_ajaran'          => ['s', $p_ta_dp],
                    'tanggal_diterima'      => ['s', $p_tgl_d],
                    'nama_ayah'             => ['s', $p_n_ayah],
                    'pekerjaan_ayah'        => ['s', $p_p_ayah],
                    'nama_ibu'              => ['s', $p_n_ibu],
                    'pekerjaan_ibu'         => ['s', $p_p_ibu],
                    'alamat_orangtua'       => ['s', $p_a_ortu],
                    'nama_wali'             => ['s', $p_n_wali],
                    'alamat_wali'           => ['s', $p_a_wali],
                    'pekerjaan_wali'        => ['s', $p_p_wali],
                    'penerima_kip'          => ['i', $p_kip],
                    'no_kks'                => ['s', $p_kks],
                    'layak_pip'             => ['i', $p_pip],
                    'no_rekening_bank'      => ['s', $p_norek],
                    'rekening_atas_nama'    => ['s', $p_anrek],
                ];
                $dpId = (int)($dapodik['id_dapodik'] ?? 0);
                if ($dpId > 0) {
                    $sets = [];
                    $tps = '';
                    $vls = [];
                    foreach ($dpData as $col => $spec) {
                        if (!isset($dpCols[$col])) continue;
                        $sets[] = "`$col` = ?";
                        $tps .= ($spec[1] === null) ? 's' : $spec[0];
                        $vls[] = $spec[1];
                    }
                    if (!empty($sets)) {
                        $tps .= 'i';
                        $vls[] = $dpId;
                        $stUp = @$conn->prepare("UPDATE dapodik_siswa SET " . implode(', ', $sets) . " WHERE id_dapodik = ?");
                        if ($stUp) {
                            $stUp->bind_param($tps, ...$vls);
                            $stUp->execute();
                            $stUp->close();
                        }
                    }
                } else {
                    $colsIns = [];
                    $phIns = [];
                    $tps = '';
                    $vls = [];
                    foreach ($dpData as $col => $spec) {
                        if (!isset($dpCols[$col])) continue;
                        $colsIns[] = "`$col`";
                        $phIns[] = '?';
                        $tps .= ($spec[1] === null) ? 's' : $spec[0];
                        $vls[] = $spec[1];
                    }
                    if (!empty($colsIns)) {
                        $stIn = @$conn->prepare("INSERT INTO dapodik_siswa (" . implode(', ', $colsIns) . ") VALUES (" . implode(', ', $phIns) . ")");
                        if ($stIn) {
                            $stIn->bind_param($tps, ...$vls);
                            $stIn->execute();
                            $stIn->close();
                        }
                    }
                }
            }

            $redirQ = http_build_query([
                'id_siswa'        => $id_siswa,
                'tahun_pelajaran' => $tahun_pelajaran,
                'semester'        => $semester,
                'kelas'           => $kelas,
                'saved'           => 1,
            ]);
            header('Location: cetak_biodata.php?' . $redirQ);
            exit;
        }
    }
}

// Gabungkan data: dapodik sebagai sumber utama biodata, tb_siswa sebagai fallback
$siswa = array_merge($tb_siswa, $dapodik);
$siswa['id_siswa']    = $tb_siswa['id_siswa'];
$siswa['nama_siswa']  = $tb_siswa['nama_siswa'] ?? '';
$siswa['nis']         = $tb_siswa['nis'] ?? '';
$siswa['nisn_siswa']  = $tb_siswa['nisn'] ?? '';
$siswa['agama_siswa'] = $tb_siswa['agama'] ?? '';
$siswa['foto_siswa']  = $tb_siswa['foto_siswa'] ?? '';

$val_clean = function ($v, $default = '-') {
    $s = trim((string)($v ?? ''));
    return ($s === '' || $s === '-') ? $default : $s;
};

// Ambil nama kelas untuk "Diterima di sekolah ini : Di kelas"
// Prioritas: data hasil edit Dapodik (kelas_rombel -> rombel) -> parameter ?kelas -> tb_siswa.id_kelas
$nama_kelas = $val_clean($dapodik['kelas_rombel'] ?? '');
if ($nama_kelas === '-') {
    $nama_kelas = $val_clean($dapodik['rombel'] ?? '');
}
if ($nama_kelas === '-' && $kelas > 0) {
    $stmt_kelas = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
    if ($stmt_kelas) {
        $stmt_kelas->bind_param("i", $kelas);
        $stmt_kelas->execute();
        $row_kelas = $stmt_kelas->get_result()->fetch_assoc();
        if (!empty($row_kelas['nama_kelas'])) $nama_kelas = $row_kelas['nama_kelas'];
        $stmt_kelas->close();
    }
}
if ($nama_kelas === '-' && !empty($tb_siswa['nama_kelas_siswa'])) {
    $nama_kelas = $tb_siswa['nama_kelas_siswa'];
}

// Susun alamat lengkap dari dapodik_siswa / tb_siswa (tanpa duplikasi prefix Desa/Kel. / Kec. / Dusun)
$alamatParts = [];
$jalan = trim((string)($dapodik['alamat_jalan'] ?? ''));
if ($jalan !== '' && $jalan !== '-') {
    $alamatParts[] = $jalan;
} elseif (!empty($tb_siswa['alamat']) && trim((string)$tb_siswa['alamat']) !== '-') {
    $alamatParts[] = trim((string)$tb_siswa['alamat']);
}
$rtVal = trim((string)($dapodik['rt'] ?? ''));
$rwVal = trim((string)($dapodik['rw'] ?? ''));
$rtRw = [];
if ($rtVal !== '' && $rtVal !== '0' && $rtVal !== '-') $rtRw[] = 'RT ' . $rtVal;
if ($rwVal !== '' && $rwVal !== '0' && $rwVal !== '-') $rtRw[] = 'RW ' . $rwVal;
if (!empty($rtRw)) $alamatParts[] = implode('/', $rtRw);

$dusunVal = trim((string)($dapodik['dusun'] ?? ''));
if ($dusunVal !== '' && $dusunVal !== '-') {
    $alamatParts[] = preg_match('/^(dusun|dsn\.?)\b/i', $dusunVal) ? $dusunVal : ('Dusun ' . $dusunVal);
}
$kelVal = trim((string)($dapodik['kelurahan'] ?? ''));
if ($kelVal !== '' && $kelVal !== '-') {
    $alamatParts[] = preg_match('/^(desa|kel\.?|desa\/kel\.?)\b/i', $kelVal) ? $kelVal : ('Desa/Kel. ' . $kelVal);
}
$kecVal = trim((string)($dapodik['kecamatan'] ?? ''));
if ($kecVal !== '' && $kecVal !== '-') {
    $alamatParts[] = preg_match('/^kec\.?\b/i', $kecVal) ? $kecVal : ('Kec. ' . $kecVal);
}
$kodePosVal = trim((string)($dapodik['kode_pos'] ?? ''));
if ($kodePosVal !== '' && $kodePosVal !== '-' && $kodePosVal !== '0') {
    $alamatParts[] = 'Kode Pos ' . $kodePosVal;
}
$alamat_lengkap = !empty($alamatParts) ? implode(', ', $alamatParts) : '-';

// Ambil data pengaturan rapor (termasuk tanggal cetak biodata) — aman di PHP 8.1+
$setting = [
    'kepala_sekolah'        => 'Kepala Sekolah',
    'nip_kepala'            => '-',
    'tanggal_cetak_biodata' => null,
];
try {
    $chkSet = @$conn->query("SHOW TABLES LIKE 'tb_setting_rapor'");
    if ($chkSet && $chkSet->num_rows > 0) {
        $stmt_setting = $conn->prepare("SELECT kepala_sekolah, nip_kepala, tanggal_cetak_biodata FROM tb_setting_rapor LIMIT 1");
        if ($stmt_setting) {
            $stmt_setting->execute();
            $res_setting = $stmt_setting->get_result();
            if ($row_set = $res_setting->fetch_assoc()) {
                $setting = array_merge($setting, $row_set);
            }
            $stmt_setting->close();
        }
    }
} catch (Throwable $e) {
    // Fallback default bila tabel/kolom belum tersedia
}

// --- Helper: tanggal dalam bahasa Indonesia (contoh: 24 Juni 2026) ---
function tanggal_id($tgl_db = null) {
    static $bulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    if ($tgl_db && ($t = strtotime($tgl_db))) {
        $j = (int)date('j', $t);
        $n = (int)date('n', $t);
        $y = date('Y', $t);
    } else {
        $j = (int)date('j');
        $n = (int)date('n');
        $y = date('Y');
    }
    return $j . ' ' . $bulan[$n] . ' ' . $y;
}

// Ambil data sekolah dari tabel opsional dapodik_sekolah (aman di PHP 8.1+ bila tabel tidak ada)
$sekolah = [
    'nama_sekolah'   => 'SMK Negeri 1 Cikampek',
    'alamat_sekolah' => 'Cikampek',
    'nama_kepala'    => $setting['kepala_sekolah'] ?? 'Kepala Sekolah',
    'nip_kepala'     => $setting['nip_kepala'] ?? '-',
];
try {
    $chkSek = @$conn->query("SHOW TABLES LIKE 'dapodik_sekolah'");
    if ($chkSek && $chkSek->num_rows > 0) {
        $stmt_sekolah = $conn->prepare("SELECT nama_sekolah, alamat_sekolah, nama_kepala, nip_kepala FROM dapodik_sekolah LIMIT 1");
        if ($stmt_sekolah) {
            $stmt_sekolah->execute();
            $res_sekolah = $stmt_sekolah->get_result();
            if ($row_sek = $res_sekolah->fetch_assoc()) {
                $sekolah = array_merge($sekolah, $row_sek);
            }
            $stmt_sekolah->close();
        }
    }
} catch (Throwable $e) {
    // Gunakan nilai default jika tabel dapodik_sekolah belum ada
}

// Resolusi path foto siswa (konsisten dengan cetak_cover.php)
$foto_biodata_src = '';
$raw_foto = trim((string)($tb_siswa['foto_siswa'] ?? ($siswa['foto_siswa'] ?? '')));
if ($raw_foto !== '') {
    $root_dir = dirname(__DIR__, 2);
    $clean_f = ltrim(str_replace('\\', '/', $raw_foto), '/');
    $cands = [
        $clean_f,
        'uploads/siswa/' . basename($clean_f),
        'uploads/foto_siswa/' . basename($clean_f),
        'assets/foto_siswa/' . basename($clean_f),
    ];
    foreach ($cands as $c) {
        if (is_file($root_dir . '/' . $c)) {
            $foto_biodata_src = '../../' . $c;
            break;
        }
    }
}

// Helper format Title Case seragam (huruf awal besar + huruf kecil),
// dengan pengecualian singkatan umum (RT, RW, PNS, TNI, POLRI, dll.) dan singkatan sekolah (SMPN, SMPS, MTSN, dll.)
function format_biodata_title($str, $mode = 'general') {
    $s = trim((string)($str ?? ''));
    if ($s === '' || $s === '-') return '-';

    $upperGeneral = [
        'RT', 'RW', 'DKI', 'DIY', 'PNS', 'TNI', 'POLRI', 'BUMN', 'BUMD',
        'ASN', 'PPPK', 'RI', 'SD', 'SMP', 'SMA', 'SMK', 'MI', 'MA',
        'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII',
    ];
    $upperSekolah = [
        'SMPN', 'SMPS', 'SMP', 'SMPIT', 'MTSN', 'MTSS', 'MTS',
        'SMKN', 'SMKS', 'SMK', 'SMKIT', 'SMAN', 'SMAS', 'SMA', 'SMAIT',
        'SDN', 'SDS', 'SD', 'SDIT', 'MIN', 'MIS', 'MI', 'MAN', 'MAS', 'MA',
        'SLTP', 'SLTPN', 'SLTA', 'SLTAN', 'SLB', 'PKBM', 'SKB', 'IT', 'YPI', 'YPP', 'NU', 'LP',
    ];
    $keepUpper = ($mode === 'sekolah')
        ? array_merge($upperGeneral, $upperSekolah)
        : $upperGeneral;
    $keepUpperMap = array_fill_keys($keepUpper, true);

    // Ubah ke huruf kecil semua lalu kapitalisasi awal kata (tidak mengkapitalisasi huruf setelah apostrof seperti Ri'fat)
    $lower = mb_strtolower($s, 'UTF-8');
    $formatted = preg_replace_callback('/(?<![\p{L}\'’`])([\p{L}]+)/u', function ($m) use ($keepUpperMap) {
        $word = $m[1];
        $up = mb_strtoupper($word, 'UTF-8');
        if (isset($keepUpperMap[$up])) {
            return $up;
        }
        return mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($word, 1, null, 'UTF-8');
    }, $lower);

    return $formatted !== null ? $formatted : $s;
}

// Siapkan field biodata terformat dari Dapodik + fallback tb_siswa
$nama_tampil    = format_biodata_title($val_clean($dapodik['nama'] ?? ($tb_siswa['nama_siswa'] ?? '')));
$nipd_tampil    = $val_clean($dapodik['nipd'] ?? ($tb_siswa['nis'] ?? ''));
$nisn_tampil    = $val_clean($dapodik['nisn'] ?? ($tb_siswa['nisn'] ?? ''));
$tempat_lahir   = format_biodata_title($val_clean($dapodik['tempat_lahir'] ?? ($tb_siswa['tempat_lahir'] ?? '')));
$tgl_lahir_raw  = $dapodik['tanggal_lahir'] ?? ($tb_siswa['tanggal_lahir'] ?? '');
$tgl_lahir_fmt  = (!empty($tgl_lahir_raw) && $tgl_lahir_raw !== '0000-00-00') ? tanggal_id($tgl_lahir_raw) : '-';
$ttl_tampil     = ($tempat_lahir === '-' && $tgl_lahir_fmt === '-') ? '-' : ($tempat_lahir . ', ' . $tgl_lahir_fmt);

$jk_raw = strtoupper(trim((string)($dapodik['jenis_kelamin'] ?? ($tb_siswa['jenis_kelamin'] ?? ''))));
$jk_tampil = ($jk_raw === 'L' || $jk_raw === 'LAKI-LAKI') ? 'Laki-laki' : (($jk_raw === 'P' || $jk_raw === 'PEREMPUAN') ? 'Perempuan' : ($jk_raw ?: '-'));

$agama_raw = trim((string)($dapodik['agama'] ?? ''));
if ($agama_raw === '') $agama_raw = trim((string)($tb_siswa['agama'] ?? ''));
$agama_tampil = $agama_raw !== '' ? format_biodata_title($agama_raw) : '-';

$status_keluarga_tampil = format_biodata_title($val_clean($siswa['status_dalam_keluarga'] ?? '', 'Anak Kandung'));
$anak_ke_tampil = (isset($dapodik['anak_ke']) && $dapodik['anak_ke'] !== null && $dapodik['anak_ke'] !== '') ? (string)(int)$dapodik['anak_ke'] : '-';
$alamat_lengkap = format_biodata_title($alamat_lengkap);
$telp_tampil    = $val_clean($dapodik['hp'] ?? ($dapodik['telepon'] ?? ($dapodik['nomor_telepon'] ?? ($tb_siswa['no_hp'] ?? ''))));
$sekolah_asal   = format_biodata_title($val_clean($dapodik['sekolah_asal'] ?? ''), 'sekolah');
$tgl_diterima   = !empty($siswa['tanggal_diterima']) ? tanggal_id($siswa['tanggal_diterima']) : tanggal_id($setting['tanggal_cetak_biodata'] ?? null);

$nama_ayah_tampil   = format_biodata_title($val_clean($siswa['nama_ayah'] ?? ''));
$nama_ibu_tampil    = format_biodata_title($val_clean($siswa['nama_ibu'] ?? ''));
$alamat_ortu        = format_biodata_title($val_clean($dapodik['alamat_orangtua'] ?? '', $alamat_lengkap));
$pek_ayah_tampil    = format_biodata_title($val_clean($siswa['pekerjaan_ayah'] ?? ''));
$pek_ibu_tampil     = format_biodata_title($val_clean($siswa['pekerjaan_ibu'] ?? ''));
$nama_wali_tampil   = format_biodata_title($val_clean($siswa['nama_wali'] ?? ''));
$alamat_wali_tampil = format_biodata_title($val_clean($siswa['alamat_wali'] ?? ''));
$pek_wali_tampil    = format_biodata_title($val_clean($siswa['pekerjaan_wali'] ?? ''));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Biodata - <?= htmlspecialchars($siswa['nama'] ?? $siswa['nama_siswa'] ?? 'Siswa') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Plus Jakarta Sans', Arial, sans-serif;
            background: #edf2f7;
            color: #0f172a;
            line-height: 1.6;
            min-height: 100vh;
        }
        /* Ribbon Pancawaluya */
        .pw-ribbon {
            height: 4px;
            background: linear-gradient(90deg, #065f46 0%, #10b981 45%, #f59e0b 75%, #0284c7 100%);
            position: sticky;
            top: 0;
            z-index: 1001;
        }
        /* Sticky Modern Toolbar (Web Only) */
        .web-toolbar {
            position: sticky;
            top: 4px;
            z-index: 1000;
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid #dbe4ee;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.05);
            padding: 12px 24px;
        }
        .web-toolbar-inner {
            max-width: 1120px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .web-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        .web-brand img {
            width: 38px;
            height: 38px;
            object-fit: contain;
            border-radius: 10px;
            background: #f8fafc;
            padding: 4px;
            border: 1px solid #e2e8f0;
            flex-shrink: 0;
        }
        .web-brand-title {
            font-size: 0.96rem;
            font-weight: 800;
            color: #064e3b;
            line-height: 1.25;
        }
        .web-brand-sub {
            font-size: 0.78rem;
            color: #475569;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            margin-top: 2px;
        }
        .web-pill-info {
            display: inline-flex;
            align-items: center;
            padding: 1px 8px;
            border-radius: 999px;
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
            font-weight: 700;
            font-size: 0.72rem;
        }
        .web-nav-jumps {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .web-jump-btn {
            text-decoration: none;
            font-size: 0.76rem;
            font-weight: 600;
            color: #334155;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 6px 12px;
            border-radius: 999px;
            transition: all 0.16s ease;
        }
        .web-jump-btn:hover {
            background: #ecfdf5;
            color: #065f46;
            border-color: #6ee7b7;
        }
        .web-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn-modern {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-family: inherit;
            font-size: 0.84rem;
            font-weight: 700;
            padding: 9px 18px;
            border-radius: 999px;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.18s ease;
        }
        .btn-modern-primary {
            background: linear-gradient(135deg, #059669, #047857);
            color: #fff;
            box-shadow: 0 6px 16px rgba(5, 150, 105, 0.25);
        }
        .btn-modern-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(5, 150, 105, 0.34);
        }
        .btn-modern-edit {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: #fff;
            box-shadow: 0 6px 16px rgba(217, 119, 6, 0.25);
        }
        .btn-modern-edit:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(217, 119, 6, 0.35);
        }
        .btn-modern-info {
            background: linear-gradient(135deg, #0284c7, #0369a1);
            color: #fff;
            box-shadow: 0 6px 16px rgba(2, 132, 199, 0.24);
        }
        .btn-modern-info:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(2, 132, 199, 0.34);
        }
        .map-embed-box {
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            overflow: hidden;
            background: #f8fafc;
            margin-top: 10px;
        }
        .map-embed-box iframe {
            width: 100%;
            height: 230px;
            border: 0;
            display: block;
        }
        .map-empty-box {
            padding: 20px 14px;
            text-align: center;
            color: #64748b;
            font-size: 0.8rem;
        }
        .detail-kv-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px 16px;
        }
        @media (max-width: 640px) {
            .detail-kv-grid { grid-template-columns: 1fr; }
        }
        .detail-kv-item {
            padding: 8px 11px;
            border-radius: 10px;
            background: #f8fafc;
            border: 1px solid #eef2f7;
        }
        .detail-kv-item.full { grid-column: 1 / -1; }
        .detail-kv-label {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            margin-bottom: 2px;
        }
        .detail-kv-val {
            font-size: 0.86rem;
            font-weight: 600;
            color: #0f172a;
            word-break: break-word;
        }
        .btn-modern-ghost {
            background: #fff;
            color: #475569;
            border-color: #cbd5e1;
        }
        .btn-modern-ghost:hover {
            background: #f8fafc;
            color: #0f172a;
            border-color: #94a3b8;
        }
        .web-toast-banner {
            max-width: 215mm;
            margin: 18px auto 0;
            padding: 12px 16px;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .web-toast-success {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        .web-toast-error {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        /* Modal Edit Biodata (Modern Card UI, Web Only) */
        .edit-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.58);
            backdrop-filter: blur(6px);
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 18px;
        }
        .edit-modal-backdrop.open {
            display: flex;
            animation: fadeInModal 0.18s ease-out;
        }
        @keyframes fadeInModal {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @keyframes popInModal {
            from { opacity: 0; transform: translateY(10px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .edit-modal-box {
            background: #f1f5f9;
            width: 100%;
            max-width: 880px;
            max-height: 92vh;
            border-radius: 20px;
            box-shadow: 0 28px 70px rgba(15, 23, 42, 0.32);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            animation: popInModal 0.22s ease-out;
        }
        .edit-modal-head {
            background: linear-gradient(125deg, #043326 0%, #065f46 58%, #0f766e 100%);
            color: #fff;
            padding: 18px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            border-bottom: 3px solid #f59e0b;
        }
        .edit-modal-head h3 {
            font-size: 1.04rem;
            font-weight: 800;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 9px;
        }
        .edit-modal-head-sub {
            font-size: 0.76rem;
            color: rgba(255, 255, 255, 0.78);
            margin-top: 2px;
        }
        .edit-modal-close {
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.22);
            color: #fff;
            width: 34px;
            height: 34px;
            border-radius: 10px;
            cursor: pointer;
            font-size: 1.2rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background 0.16s ease;
            flex-shrink: 0;
        }
        .edit-modal-close:hover { background: rgba(255, 255, 255, 0.28); }
        .edit-modal-body {
            padding: 20px 24px;
            overflow-y: auto;
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        /* Profile Hero Card di dalam Modal (dengan Foto Siswa) */
        .edit-profile-card {
            background: linear-gradient(135deg, #ffffff 0%, #ecfdf5 100%);
            border: 1px solid #cce7db;
            border-radius: 16px;
            padding: 16px 18px;
            display: flex;
            align-items: center;
            gap: 18px;
            box-shadow: 0 4px 14px rgba(6, 78, 59, 0.06);
        }
        .edit-profile-photo {
            width: 72px;
            height: 96px;
            border-radius: 12px;
            overflow: hidden;
            border: 2.5px solid #fff;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.14);
            background: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .edit-profile-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center top;
            display: block;
        }
        .edit-profile-photo-empty {
            text-align: center;
            color: #64748b;
            font-size: 0.68rem;
            font-weight: 700;
            line-height: 1.3;
            padding: 6px;
        }
        .edit-profile-photo-empty i {
            display: block;
            font-size: 1.5rem;
            color: #94a3b8;
            margin-bottom: 3px;
        }
        .edit-profile-meta {
            min-width: 0;
            flex: 1;
        }
        .edit-profile-name {
            font-size: 1.06rem;
            font-weight: 800;
            color: #064e3b;
            line-height: 1.3;
        }
        .edit-profile-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 7px;
        }
        .edit-meta-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 0.73rem;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 999px;
            background: #fff;
            border: 1px solid #cbd5e1;
            color: #334155;
        }
        .edit-meta-pill.emerald {
            background: #d1fae5;
            border-color: #6ee7b7;
            color: #065f46;
        }
        .edit-meta-pill.amber {
            background: #fef3c7;
            border-color: #fcd34d;
            color: #92400e;
        }
        .edit-photo-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
        }
        .btn-photo-act {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-family: inherit;
            font-size: 0.76rem;
            font-weight: 700;
            padding: 6px 13px;
            border-radius: 999px;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.16s ease;
        }
        .btn-photo-upload {
            background: #065f46;
            color: #fff;
        }
        .btn-photo-upload:hover {
            background: #047857;
        }
        .btn-photo-reset {
            background: #fff;
            color: #dc2626;
            border-color: #fca5a5;
        }
        .btn-photo-reset:hover {
            background: #fef2f2;
            border-color: #ef4444;
        }
        .edit-photo-hint {
            font-size: 0.72rem;
            color: #64748b;
            margin-top: 6px;
        }
        /* Card per Seksi Form */
        .edit-sec-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 16px 18px 18px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
        }
        .edit-sec-title {
            font-size: 0.78rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #065f46;
            border-bottom: 1px solid #eef2f7;
            padding-bottom: 10px;
            margin: 0 0 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .edit-sec-num {
            width: 22px;
            height: 22px;
            border-radius: 7px;
            background: #ecfdf5;
            color: #059669;
            border: 1px solid #a7f3d0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            font-weight: 800;
        }
        .edit-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px 14px;
        }
        .edit-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px 14px;
        }
        .edit-col-full { grid-column: 1 / -1; }
        @media (max-width: 640px) {
            .edit-grid, .edit-grid-3 { grid-template-columns: 1fr; }
            .edit-profile-card { flex-direction: column; text-align: center; }
            .edit-profile-badges { justify-content: center; }
        }
        .edit-field label {
            display: block;
            font-size: 0.75rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 5px;
        }
        .edit-field input, .edit-field select, .edit-field textarea {
            width: 100%;
            font-family: inherit;
            font-size: 0.85rem;
            padding: 9px 12px;
            border: 1.5px solid #dbe4ee;
            border-radius: 10px;
            background: #f8fafc;
            color: #0f172a;
            outline: none;
            transition: all 0.16s ease;
        }
        .edit-field input:focus, .edit-field select:focus, .edit-field textarea:focus {
            background: #fff;
            border-color: #059669;
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.14);
        }
        .edit-modal-foot {
            padding: 14px 24px;
            background: #fff;
            border-top: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .edit-foot-hint {
            font-size: 0.75rem;
            color: #64748b;
        }
        /* Preview Canvas */
        .preview-stage {
            padding: 28px 16px 48px;
            overflow-x: auto;
        }
        .page-shell {
            width: 215mm;
            margin: 0 auto 28px;
        }
        .page-shell:last-child {
            margin-bottom: 0;
        }
        .page-indicator {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
            padding: 0 4px;
            font-size: 0.76rem;
            font-weight: 700;
            color: #64748b;
            letter-spacing: 0.03em;
            text-transform: uppercase;
        }
        .page-indicator-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #fff;
            border: 1px solid #dbe4ee;
            color: #065f46;
            padding: 3px 11px;
            border-radius: 999px;
            font-size: 0.72rem;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
        }
        .page {
            font-family: Arial, sans-serif;
            width: 215mm;
            min-height: 330mm;
            padding: 20mm 20mm 22mm 20mm;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #dbe4ee;
            border-radius: 10px;
            box-shadow: 0 14px 36px rgba(15, 23, 42, 0.08);
            page-break-after: always;
            color: #111827;
        }
        .page-shell:last-child .page {
            page-break-after: auto;
        }
        @media screen {
            .info-table tr:hover td {
                background-color: #f8fafc;
            }
        }
        @page {
            size: 215mm 330mm;
            margin: 0;
        }
        @media print {
            .no-print, .pw-ribbon, .web-toolbar, .page-indicator { display: none !important; }
            body { background: #fff !important; padding: 0 !important; font-family: Arial, sans-serif !important; }
            .preview-stage { padding: 0 !important; overflow: visible !important; }
            .page-shell { margin: 0 !important; width: auto !important; }
            .page {
                margin: 0 !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                page-break-after: always;
            }
            .page-shell:last-child .page {
                page-break-after: auto;
            }
        }
        .page2-title {
            text-align: center;
            font-size: 16px;
            font-weight: bold;
            margin-bottom: 25px;
            text-decoration: underline;
            letter-spacing: 0.4px;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
        }
        .info-table td {
            padding: 4px 6px;
            vertical-align: top;
        }
        .info-table .label {
            font-weight: normal;
        }
        .info-table .separator {
            width: 10px;
        }
        .info-table .value {
            font-weight: 500;
        }
        .biodata-ttd-wrap {
            margin-top: 28px;
            display: flex;
            justify-content: flex-end;
            align-items: stretch;
            gap: 36px;
        }
        .foto-frame-biodata {
            width: 30mm;
            height: 40mm;
            border: 1.5px solid #000;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            box-sizing: border-box;
            flex-shrink: 0;
        }
        .foto-frame-biodata img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center top;
            display: block;
        }
        .foto-frame-biodata-empty {
            color: #9ca3af;
            font-size: 11px;
            line-height: 1.4;
            text-align: center;
            letter-spacing: 0.3px;
            user-select: none;
        }
        .tanda-tangan {
            text-align: left;
            font-size: 13px;
            min-width: 68mm;
            min-height: 40mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            line-height: 1.45;
        }
        .tanda-tangan-bawah {
            margin-top: auto;
        }
        .page-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }
        .page-table th, .page-table td {
            border: 1px solid #000;
            padding: 8px;
        }
        .page-table th {
            background-color: #f5f5f5;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="pw-ribbon no-print"></div>

    <!-- Sticky Toolbar Modern (Tidak Dicetak) -->
    <header class="web-toolbar no-print">
        <div class="web-toolbar-inner">
            <div class="web-brand">
                <img src="../../assets/logo.png" alt="Logo" onerror="this.style.display='none'">
                <div>
                    <div class="web-brand-title">Pratinjau Cetak Biodata Murid</div>
                    <div class="web-brand-sub">
                        <strong><?= htmlspecialchars($nama_tampil) ?></strong>
                        <span class="web-pill-info"><?= htmlspecialchars($nama_kelas) ?></span>
                        <span>NIS: <?= htmlspecialchars($nipd_tampil) ?> &bull; NISN: <?= htmlspecialchars($nisn_tampil) ?></span>
                    </div>
                </div>
            </div>

            <nav class="web-nav-jumps" aria-label="Navigasi Halaman">
                <a href="#hal-identitas" class="web-jump-btn"><i class="bi bi-person-vcard me-1"></i>Hal 1: Identitas</a>
                <a href="#hal-pindah-keluar" class="web-jump-btn"><i class="bi bi-box-arrow-right me-1"></i>Hal 2: Pindah Keluar</a>
                <a href="#hal-pindah-masuk" class="web-jump-btn"><i class="bi bi-box-arrow-in-right me-1"></i>Hal 3: Pindah Masuk</a>
            </nav>

            <div class="web-actions">
                <button type="button" onclick="openDetailDapodikModal()" class="btn-modern btn-modern-info">
                    <i class="bi bi-eye-fill"></i> Detail Siswa
                </button>
                <button type="button" onclick="openEditBiodataModal()" class="btn-modern btn-modern-edit">
                    <i class="bi bi-pencil-square"></i> Edit Biodata
                </button>
                <button type="button" onclick="window.print()" class="btn-modern btn-modern-primary">
                    <i class="bi bi-printer-fill"></i> Cetak Biodata
                </button>
                <button type="button" onclick="window.close()" class="btn-modern btn-modern-ghost">
                    <i class="bi bi-x-lg"></i> Tutup
                </button>
            </div>
        </div>
    </header>

    <?php if ($biodata_flash !== ''): ?>
        <div class="web-toast-banner web-toast-success no-print">
            <span><i class="bi bi-check-circle-fill"></i> <?= htmlspecialchars($biodata_flash) ?></span>
            <button type="button" onclick="this.parentElement.remove()" style="background:none;border:0;color:inherit;cursor:pointer;font-weight:700;">&times;</button>
        </div>
    <?php endif; ?>
    <?php if ($biodata_err !== ''): ?>
        <div class="web-toast-banner web-toast-error no-print">
            <span><i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($biodata_err) ?></span>
            <button type="button" onclick="this.parentElement.remove()" style="background:none;border:0;color:inherit;cursor:pointer;font-weight:700;">&times;</button>
        </div>
    <?php endif; ?>

    <main class="preview-stage">
    <!-- HALAMAN 1 (IDENTITAS MURID) -->
    <div class="page-shell" id="hal-identitas">
        <div class="page-indicator no-print">
            <span class="page-indicator-badge"><i class="bi bi-file-earmark-person-fill"></i> Halaman 1 dari 3 &mdash; Identitas Murid</span>
            <span>Format F4 Portrait (215 &times; 330 mm)</span>
        </div>
    <div class="page">
        <h2 class="page2-title">IDENTITAS MURID</h2>
        <table class="info-table" style="font-size: 13px;">
            <tr>
                <td style="width: 5%;">1.</td>
                <td class="label" style="width: 30%;">Nama Lengkap</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($nama_tampil) ?></td>
            </tr>
            <tr>
                <td>2.</td>
                <td class="label">Nomor Induk/NISN</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($nipd_tampil) ?> / <?= htmlspecialchars($nisn_tampil) ?></td>
            </tr>
            <tr>
                <td>3.</td>
                <td class="label">Tempat, Tanggal Lahir</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($ttl_tampil) ?></td>
            </tr>
            <tr>
                <td>4.</td>
                <td class="label">Jenis Kelamin</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($jk_tampil) ?></td>
            </tr>
            <tr>
                <td>5.</td>
                <td class="label">Agama</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($agama_tampil) ?></td>
            </tr>
            <tr>
                <td>6.</td>
                <td class="label">Status dalam Keluarga</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($status_keluarga_tampil) ?></td>
            </tr>
            <tr>
                <td>7.</td>
                <td class="label">Anak ke</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($anak_ke_tampil) ?></td>
            </tr>
            <tr>
                <td>8.</td>
                <td class="label">Alamat Murid</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($alamat_lengkap) ?></td>
            </tr>
            <tr>
                <td>9.</td>
                <td class="label">Nomor Telepon Rumah</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($telp_tampil) ?></td>
            </tr>
            <tr>
                <td>10.</td>
                <td class="label">Sekolah Asal</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($sekolah_asal) ?></td>
            </tr>
            <tr>
                <td>11.</td>
                <td class="label">Diterima di sekolah ini<br>&nbsp;&nbsp;&nbsp;&nbsp;Di kelas<br>&nbsp;&nbsp;&nbsp;&nbsp;Pada tanggal</td>
                <td class="separator"><br>:<br>:</td>
                <td class="value"><br><?= htmlspecialchars($nama_kelas) ?><br><?= htmlspecialchars($tgl_diterima) ?></td>
            </tr>
            <tr>
                <td>12.</td>
                <td class="label">Nama Orang Tua<br>&nbsp;&nbsp;&nbsp;&nbsp;a. Ayah<br>&nbsp;&nbsp;&nbsp;&nbsp;b. Ibu</td>
                <td class="separator"><br>:<br>:</td>
                <td class="value"><br><?= htmlspecialchars($nama_ayah_tampil) ?><br><?= htmlspecialchars($nama_ibu_tampil) ?></td>
            </tr>
            <tr>
                <td>13.</td>
                <td class="label">Alamat Orang Tua</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($alamat_ortu) ?></td>
            </tr>
            <tr>
                <td>14.</td>
                <td class="label">Pekerjaan Orang Tua<br>&nbsp;&nbsp;&nbsp;&nbsp;a. Ayah<br>&nbsp;&nbsp;&nbsp;&nbsp;b. Ibu</td>
                <td class="separator"><br>:<br>:</td>
                <td class="value"><br><?= htmlspecialchars($pek_ayah_tampil) ?><br><?= htmlspecialchars($pek_ibu_tampil) ?></td>
            </tr>
            <tr>
                <td>15.</td>
                <td class="label">Nama Wali Murid</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($nama_wali_tampil) ?></td>
            </tr>
            <tr>
                <td>16.</td>
                <td class="label">Alamat Wali Murid</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($alamat_wali_tampil) ?></td>
            </tr>
            <tr>
                <td>17.</td>
                <td class="label">Pekerjaan Wali Murid</td>
                <td class="separator">:</td>
                <td class="value"><?= htmlspecialchars($pek_wali_tampil) ?></td>
            </tr>
        </table>

        <div class="biodata-ttd-wrap">
            <div class="foto-frame-biodata">
                <?php if ($foto_biodata_src !== ''): ?>
                    <img src="<?= htmlspecialchars($foto_biodata_src) ?>" alt="Foto <?= htmlspecialchars($nama_tampil) ?>">
                <?php else: ?>
                    <div class="foto-frame-biodata-empty">Pas Foto<br>3 &times; 4</div>
                <?php endif; ?>
            </div>
            <div class="tanda-tangan">
                <div class="tanda-tangan-atas">
                    Karawang, <?php 
                        // Gunakan tanggal cetak biodata yang di-setting di settings.php, jika tidak ada pakai tanggal hari ini
                        echo tanggal_id($setting['tanggal_cetak_biodata'] ?? null);
                    ?><br>
                    <?php
                        $nama_sekolah_ttd = trim((string)($sekolah['nama_sekolah'] ?? ''));
                        if ($nama_sekolah_ttd === '' || stripos($nama_sekolah_ttd, 'SMK Negeri 1 Karawang') !== false) {
                            $nama_sekolah_ttd = 'SMK Negeri 1 Cikampek';
                        }
                    ?>
                    Kepala <?= htmlspecialchars($nama_sekolah_ttd) ?>
                </div>
                <div class="tanda-tangan-bawah">
                    <b><?= htmlspecialchars($setting['kepala_sekolah'] ?? $sekolah['nama_kepala'] ?? 'Nama Kepala Sekolah') ?></b><br>
                    NIP. <?= htmlspecialchars($setting['nip_kepala'] ?? $sekolah['nip_kepala'] ?? '-') ?>
                </div>
            </div>
        </div>
    </div>
    </div>

    <!-- HALAMAN 2 (KETERANGAN PINDAH SEKOLAH - KELUAR) -->
    <div class="page-shell" id="hal-pindah-keluar">
        <div class="page-indicator no-print">
            <span class="page-indicator-badge"><i class="bi bi-box-arrow-right"></i> Halaman 2 dari 3 &mdash; Keterangan Pindah Sekolah (Keluar)</span>
            <span>Format F4 Portrait (215 &times; 330 mm)</span>
        </div>
    <div class="page">
        <div style="text-align: center; font-weight: bold; font-size: 14px; margin-bottom: 20px;">
            KETERANGAN PINDAH SEKOLAH<br>KELUAR
        </div>
        <table class="page-table">
            <thead>
                <tr>
                    <th style="padding: 8px;">Tanggal</th>
                    <th style="padding: 8px;">Kelas yang ditinggalkan</th>
                    <th style="padding: 8px;">Sebab-sebab Keluar atau Atas Permintaan (Tertulis)</th>
                    <th style="padding: 8px;">Tanda Tangan Kepala Sekolah, Stempel Sekolah, dan Tanda Tangan Orang Tua/Wali</th>
                </tr>
            </thead>
            <tbody>
                <tr style="height: 120px;">
                    <td></td>
                    <td></td>
                    <td></td>
                    <td style="text-align: left; padding: 10px; vertical-align: top;">
                        Kepala Sekolah, <br><br><br><br>
                        Orang Tua/Wali,
                    </td>
                </tr>
                <tr style="height: 120px;">
                    <td></td>
                    <td></td>
                    <td></td>
                    <td style="text-align: left; padding: 10px; vertical-align: top;">
                        Kepala Sekolah, <br><br><br><br>
                        Orang Tua/Wali,
                    </td>
                </tr>
                <tr style="height: 120px;">
                    <td></td>
                    <td></td>
                    <td></td>
                    <td style="text-align: left; padding: 10px; vertical-align: top;">
                        Kepala Sekolah, <br><br><br><br>
                        Orang Tua/Wali,
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    </div>

    <!-- HALAMAN 3 (KETERANGAN PINDAH SEKOLAH - MASUK) -->
    <div class="page-shell" id="hal-pindah-masuk">
        <div class="page-indicator no-print">
            <span class="page-indicator-badge"><i class="bi bi-box-arrow-in-right"></i> Halaman 3 dari 3 &mdash; Keterangan Pindah Sekolah (Masuk)</span>
            <span>Format F4 Portrait (215 &times; 330 mm)</span>
        </div>
    <div class="page">
        <div style="text-align: center; font-weight: bold; font-size: 14px; margin-bottom: 20px;">
            KETERANGAN PINDAH SEKOLAH<br>MASUK
        </div>
        <table class="page-table" style="margin-bottom: 15px;">
            <tr>
                <td style="width: 5%; padding: 5px; text-align: center;">1.</td>
                <td style="width: 30%; padding: 5px;">Nama Siswa</td>
                <td style="width: 65%; padding: 5px;"><?= htmlspecialchars($nama_tampil) ?></td>
            </tr>
            <tr>
                <td style="padding: 5px; text-align: center;">2.</td>
                <td style="padding: 5px;">Nomor Induk</td>
                <td style="padding: 5px;"><?= htmlspecialchars($nipd_tampil) ?></td>
            </tr>
            <tr>
                <td style="padding: 5px; text-align: center;">3.</td>
                <td style="padding: 5px;">Nama Sekolah</td>
                <td style="padding: 5px;"></td>
            </tr>
            <tr>
                <td style="padding: 5px; text-align: center;">4.</td>
                <td style="padding: 5px;">Masuk di Sekolah ini:</td>
                <td style="padding: 5px;"></td>
            </tr>
            <tr>
                <td style="padding: 5px; text-align: center;">5.</td>
                <td style="padding: 5px;">a. Tanggal<br>b. Di Kelas<br>Tahun Ajaran</td>
                <td style="padding: 5px; vertical-align: bottom; text-align: right; padding-bottom: 10px;">
                    Kepala Sekolah, _________________
                </td>
            </tr>
        </table>

        <table class="page-table">
            <tr>
                <td style="width: 5%; padding: 5px; text-align: center;">1.</td>
                <td style="width: 30%; padding: 5px;">Nama Siswa</td>
                <td style="width: 65%; padding: 5px;"><?= htmlspecialchars($nama_tampil) ?></td>
            </tr>
            <tr>
                <td style="padding: 5px; text-align: center;">2.</td>
                <td style="padding: 5px;">Nomor Induk</td>
                <td style="padding: 5px;"><?= htmlspecialchars($nipd_tampil) ?></td>
            </tr>
            <tr>
                <td style="padding: 5px; text-align: center;">3.</td>
                <td style="padding: 5px;">Nama Sekolah</td>
                <td style="padding: 5px;"></td>
            </tr>
            <tr>
                <td style="padding: 5px; text-align: center;">4.</td>
                <td style="padding: 5px;">Masuk di Sekolah ini:</td>
                <td style="padding: 5px;"></td>
            </tr>
            <tr>
                <td style="padding: 5px; text-align: center;">5.</td>
                <td style="padding: 5px;">a. Tanggal<br>b. Di Kelas<br>Tahun Ajaran</td>
                <td style="padding: 5px; vertical-align: bottom; text-align: right; padding-bottom: 10px;">
                    Kepala Sekolah, _________________
                </td>
            </tr>
        </table>
    </div>
    </div>
    </main>

    <!-- Modal Edit Biodata Murid (Web Only) -->
    <?php
        $f_tgl_lahir_val = (!empty($tgl_lahir_raw) && $tgl_lahir_raw !== '0000-00-00' && strtotime($tgl_lahir_raw)) ? date('Y-m-d', strtotime($tgl_lahir_raw)) : '';
        $f_tgl_terima_raw = $siswa['tanggal_diterima'] ?? '';
        $f_tgl_terima_val = (!empty($f_tgl_terima_raw) && $f_tgl_terima_raw !== '0000-00-00' && strtotime($f_tgl_terima_raw)) ? date('Y-m-d', strtotime($f_tgl_terima_raw)) : '';
        $f_jk_code = ($jk_raw === 'L' || $jk_raw === 'LAKI-LAKI') ? 'L' : (($jk_raw === 'P' || $jk_raw === 'PEREMPUAN') ? 'P' : '');
    ?>
    <div class="edit-modal-backdrop no-print" id="modalEditBiodata" onclick="if (event.target === this) closeEditBiodataModal()">
        <div class="edit-modal-box" role="dialog" aria-modal="true" aria-labelledby="modalEditBiodataTitle">
            <div class="edit-modal-head">
                <div>
                    <h3 id="modalEditBiodataTitle"><i class="bi bi-person-lines-fill"></i> Edit Biodata Murid</h3>
                    <div class="edit-modal-head-sub">Perbarui biodata resmi rapor &mdash; otomatis tersinkronisasi ke Dapodik &amp; Data Siswa</div>
                </div>
                <button type="button" class="edit-modal-close" onclick="closeEditBiodataModal()" aria-label="Tutup">&times;</button>
            </div>
            <form method="POST" enctype="multipart/form-data" style="display:flex; flex-direction:column; flex:1; min-height:0;">
                <input type="hidden" name="action" value="simpan_biodata">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_biodata']) ?>">
                <input type="hidden" name="reset_foto" id="biodataResetFotoInput" value="0">

                <div class="edit-modal-body">
                    <!-- Kartu Profil & Foto Siswa (Upload & Reset Foto) -->
                    <div class="edit-profile-card">
                        <div class="edit-profile-photo" id="editProfilePhotoFrame">
                            <?php if ($foto_biodata_src !== ''): ?>
                                <img id="editProfilePhotoImg" src="<?= htmlspecialchars($foto_biodata_src) ?>" alt="Foto <?= htmlspecialchars($nama_tampil) ?>">
                            <?php else: ?>
                                <div class="edit-profile-photo-empty" id="editProfilePhotoEmpty">
                                    <i class="bi bi-person-bounding-box"></i>
                                    Pas Foto<br>3 &times; 4
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="edit-profile-meta">
                            <div class="edit-profile-name"><?= htmlspecialchars($nama_tampil) ?></div>
                            <div class="edit-profile-badges">
                                <span class="edit-meta-pill emerald"><i class="bi bi-door-open-fill"></i> <?= htmlspecialchars($nama_kelas) ?></span>
                                <span class="edit-meta-pill"><i class="bi bi-hash"></i> NIS: <?= htmlspecialchars($nipd_tampil) ?></span>
                                <span class="edit-meta-pill"><i class="bi bi-card-text"></i> NISN: <?= htmlspecialchars($nisn_tampil) ?></span>
                                <span class="edit-meta-pill <?= $foto_biodata_src !== '' ? 'emerald' : 'amber' ?>" id="editPhotoStatusPill">
                                    <i class="bi <?= $foto_biodata_src !== '' ? 'bi-camera-fill' : 'bi-camera-video-off' ?>"></i>
                                    <?= $foto_biodata_src !== '' ? 'Foto Tersedia' : 'Belum Ada Foto' ?>
                                </span>
                            </div>
                            <div class="edit-photo-actions">
                                <input type="file" name="foto_siswa" id="biodataFotoInput" accept="image/jpeg,image/png,image/webp" style="display:none;" onchange="previewBiodataFoto(this)">
                                <label for="biodataFotoInput" class="btn-photo-act btn-photo-upload">
                                    <i class="bi bi-upload"></i> <?= $foto_biodata_src !== '' ? 'Ganti Foto' : 'Upload Foto' ?>
                                </label>
                                <button type="button" id="btnResetBiodataFoto" class="btn-photo-act btn-photo-reset" onclick="resetBiodataFoto()" style="<?= $foto_biodata_src !== '' ? '' : 'display:none;' ?>">
                                    <i class="bi bi-trash3"></i> Reset Foto
                                </button>
                            </div>
                            <div class="edit-photo-hint" id="editPhotoHint">Format JPG/PNG/WebP &bull; otomatis dikompresi ukuran pas foto 3&times;4 saat disimpan.</div>
                        </div>
                    </div>

                    <div class="edit-sec-card">
                        <div class="edit-sec-title"><span class="edit-sec-num">1</span> Identitas Pribadi &amp; Fisik</div>
                        <div class="edit-grid">
                        <div class="edit-field edit-col-full">
                            <label>Nama Lengkap <span style="color:#dc2626;">*</span></label>
                            <input type="text" name="nama" required value="<?= htmlspecialchars($nama_tampil === '-' ? '' : $nama_tampil) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Nomor Induk / NIPD (NIS)</label>
                            <input type="text" name="nipd" value="<?= htmlspecialchars($nipd_tampil === '-' ? '' : $nipd_tampil) ?>">
                        </div>
                        <div class="edit-field">
                            <label>NISN</label>
                            <input type="text" name="nisn" value="<?= htmlspecialchars($nisn_tampil === '-' ? '' : $nisn_tampil) ?>">
                        </div>
                        <div class="edit-field">
                            <label>NIK</label>
                            <input type="text" name="nik" value="<?= htmlspecialchars(trim((string)($dapodik['nik'] ?? ''))) ?>" placeholder="16 digit NIK">
                        </div>
                        <div class="edit-field">
                            <label>Jenis Kelamin</label>
                            <select name="jenis_kelamin">
                                <option value="">-- Pilih --</option>
                                <option value="L" <?= $f_jk_code === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                <option value="P" <?= $f_jk_code === 'P' ? 'selected' : '' ?>>Perempuan</option>
                            </select>
                        </div>
                        <div class="edit-field">
                            <label>Tempat Lahir</label>
                            <input type="text" name="tempat_lahir" value="<?= htmlspecialchars($tempat_lahir === '-' ? '' : $tempat_lahir) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Tanggal Lahir</label>
                            <input type="date" name="tanggal_lahir" value="<?= htmlspecialchars($f_tgl_lahir_val) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Agama</label>
                            <select name="agama">
                                <?php $agOpts = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu']; ?>
                                <option value="">-- Pilih --</option>
                                <?php foreach ($agOpts as $agO): ?>
                                    <option value="<?= $agO ?>" <?= strcasecmp($agama_tampil, $agO) === 0 ? 'selected' : '' ?>><?= $agO ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="edit-field">
                            <label>Status dalam Keluarga</label>
                            <input type="text" name="status_dalam_keluarga" value="<?= htmlspecialchars($val_clean($siswa['status_dalam_keluarga'] ?? '', 'Anak Kandung')) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Anak ke</label>
                            <input type="number" name="anak_ke" min="1" max="20" value="<?= htmlspecialchars($anak_ke_tampil === '-' ? '' : $anak_ke_tampil) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Tinggi Badan (cm)</label>
                            <input type="number" step="0.1" name="tinggi_badan" value="<?= htmlspecialchars(isset($dapodik['tinggi_badan']) && $dapodik['tinggi_badan'] !== null ? (string)$dapodik['tinggi_badan'] : '') ?>" placeholder="Contoh: 165">
                        </div>
                        <div class="edit-field">
                            <label>Berat Badan (kg)</label>
                            <input type="number" step="0.1" name="berat_badan" value="<?= htmlspecialchars(isset($dapodik['berat_badan']) && $dapodik['berat_badan'] !== null ? (string)$dapodik['berat_badan'] : '') ?>" placeholder="Contoh: 55">
                        </div>
                        </div>
                    </div>

                    <?php
                        $f_lintang = isset($dapodik['lintang']) && $dapodik['lintang'] !== null && (float)$dapodik['lintang'] != 0 ? (string)$dapodik['lintang'] : '';
                        $f_bujur   = isset($dapodik['bujur']) && $dapodik['bujur'] !== null && (float)$dapodik['bujur'] != 0 ? (string)$dapodik['bujur'] : '';
                        $f_has_map = ($f_lintang !== '' && $f_bujur !== '');
                    ?>
                    <div class="edit-sec-card">
                        <div class="edit-sec-title"><span class="edit-sec-num">2</span> Alamat, Kontak &amp; Peta Lokasi (Maps)</div>
                        <div class="edit-grid">
                        <div class="edit-field edit-col-full">
                            <label>Alamat Jalan / Kampung</label>
                            <input type="text" name="alamat_jalan" value="<?= htmlspecialchars(trim((string)($dapodik['alamat_jalan'] ?? ($tb_siswa['alamat'] ?? '')))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>RT</label>
                            <input type="text" name="rt" value="<?= htmlspecialchars(trim((string)($dapodik['rt'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>RW</label>
                            <input type="text" name="rw" value="<?= htmlspecialchars(trim((string)($dapodik['rw'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Dusun</label>
                            <input type="text" name="dusun" value="<?= htmlspecialchars(trim((string)($dapodik['dusun'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Desa / Kelurahan</label>
                            <input type="text" name="kelurahan" value="<?= htmlspecialchars(trim((string)($dapodik['kelurahan'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Kecamatan</label>
                            <input type="text" name="kecamatan" value="<?= htmlspecialchars(trim((string)($dapodik['kecamatan'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Kode Pos</label>
                            <input type="text" name="kode_pos" value="<?= htmlspecialchars(trim((string)($dapodik['kode_pos'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field edit-col-full">
                            <label>Nomor Telepon / HP</label>
                            <input type="text" name="hp" value="<?= htmlspecialchars($telp_tampil === '-' ? '' : $telp_tampil) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Lintang (Latitude)</label>
                            <input type="text" name="lintang" id="editLintangInput" value="<?= htmlspecialchars($f_lintang) ?>" placeholder="Contoh: -6.402484" oninput="updateEditMapPreview()">
                        </div>
                        <div class="edit-field">
                            <label>Bujur (Longitude)</label>
                            <input type="text" name="bujur" id="editBujurInput" value="<?= htmlspecialchars($f_bujur) ?>" placeholder="Contoh: 107.456789" oninput="updateEditMapPreview()">
                        </div>
                        <div class="edit-field edit-col-full">
                            <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px;">
                                <span style="font-size:0.75rem; font-weight:700; color:#065f46;"><i class="bi bi-geo-alt-fill"></i> Pratinjau Peta Lokasi Rumah Siswa</span>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <button type="button" class="btn-photo-act btn-photo-upload" onclick="ambilLokasiSaya()" style="padding:4px 10px; font-size:0.72rem;">
                                        <i class="bi bi-crosshair"></i> Ambil GPS Saat Ini
                                    </button>
                                    <a id="editGmapsExtLink" href="<?= $f_has_map ? 'https://www.google.com/maps?q=' . rawurlencode($f_lintang . ',' . $f_bujur) : '#' ?>" target="_blank" rel="noopener"
                                       class="btn-photo-act" style="background:#0284c7; color:#fff; text-decoration:none; padding:4px 10px; font-size:0.72rem; <?= $f_has_map ? '' : 'display:none;' ?>">
                                        <i class="bi bi-box-arrow-up-right"></i> Buka Google Maps
                                    </a>
                                </div>
                            </div>
                            <div class="map-embed-box" id="editMapEmbedWrap">
                                <?php if ($f_has_map): ?>
                                    <iframe id="editMapIframe" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                                            src="https://maps.google.com/maps?q=<?= rawurlencode($f_lintang . ',' . $f_bujur) ?>&z=16&output=embed"></iframe>
                                <?php else: ?>
                                    <div class="map-empty-box" id="editMapEmptyBox">
                                        <i class="bi bi-map" style="font-size:1.4rem; display:block; margin-bottom:4px; color:#94a3b8;"></i>
                                        Koordinat Lintang &amp; Bujur belum diisi. Masukkan koordinat di atas untuk melihat peta lokasi.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        </div>
                    </div>

                    <div class="edit-sec-card">
                        <div class="edit-sec-title"><span class="edit-sec-num">3</span> Sekolah Asal &amp; Data Akademik Dapodik</div>
                        <div class="edit-grid">
                        <div class="edit-field edit-col-full">
                            <label>Sekolah Asal</label>
                            <input type="text" name="sekolah_asal" value="<?= htmlspecialchars($sekolah_asal === '-' ? '' : $sekolah_asal) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Diterima di Kelas (Kelas Rombel)</label>
                            <input type="text" name="kelas_rombel" value="<?= htmlspecialchars($nama_kelas === '-' ? '' : $nama_kelas) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Rombel (Dapodik)</label>
                            <input type="text" name="rombel" value="<?= htmlspecialchars(trim((string)($dapodik['rombel'] ?? $nama_kelas))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Tahun Ajaran (Dapodik)</label>
                            <input type="text" name="tahun_ajaran" value="<?= htmlspecialchars(trim((string)($dapodik['tahun_ajaran'] ?? $tahun_pelajaran))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Diterima Pada Tanggal</label>
                            <input type="date" name="tanggal_diterima" value="<?= htmlspecialchars($f_tgl_terima_val) ?>">
                        </div>
                        </div>
                    </div>

                    <div class="edit-sec-card">
                        <div class="edit-sec-title"><span class="edit-sec-num">4</span> Data Orang Tua &amp; Wali Murid</div>
                        <div class="edit-grid">
                        <div class="edit-field">
                            <label>Nama Ayah</label>
                            <input type="text" name="nama_ayah" value="<?= htmlspecialchars(trim((string)($siswa['nama_ayah'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Pekerjaan Ayah</label>
                            <input type="text" name="pekerjaan_ayah" value="<?= htmlspecialchars(trim((string)($siswa['pekerjaan_ayah'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Nama Ibu</label>
                            <input type="text" name="nama_ibu" value="<?= htmlspecialchars(trim((string)($siswa['nama_ibu'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Pekerjaan Ibu</label>
                            <input type="text" name="pekerjaan_ibu" value="<?= htmlspecialchars(trim((string)($siswa['pekerjaan_ibu'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field edit-col-full">
                            <label>Alamat Orang Tua</label>
                            <input type="text" name="alamat_orangtua" value="<?= htmlspecialchars(trim((string)($dapodik['alamat_orangtua'] ?? ''))) ?>" placeholder="Kosongkan untuk otomatis mengikuti alamat murid">
                        </div>
                        <div class="edit-field">
                            <label>Nama Wali Murid</label>
                            <input type="text" name="nama_wali" value="<?= htmlspecialchars(trim((string)($siswa['nama_wali'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field">
                            <label>Pekerjaan Wali Murid</label>
                            <input type="text" name="pekerjaan_wali" value="<?= htmlspecialchars(trim((string)($siswa['pekerjaan_wali'] ?? ''))) ?>">
                        </div>
                        <div class="edit-field edit-col-full">
                            <label>Alamat Wali Murid</label>
                            <input type="text" name="alamat_wali" value="<?= htmlspecialchars(trim((string)($siswa['alamat_wali'] ?? ''))) ?>">
                        </div>
                        </div>
                    </div>

                    <?php
                        $f_kip = (int)($dapodik['penerima_kip'] ?? 0);
                        $f_pip = (int)($dapodik['layak_pip'] ?? 0);
                    ?>
                    <div class="edit-sec-card">
                        <div class="edit-sec-title"><span class="edit-sec-num">5</span> Bantuan Sosial (KIP / PIP) &amp; Rekening Bank</div>
                        <div class="edit-grid">
                        <div class="edit-field">
                            <label>Penerima KIP</label>
                            <select name="penerima_kip">
                                <option value="0" <?= $f_kip !== 1 ? 'selected' : '' ?>>Tidak</option>
                                <option value="1" <?= $f_kip === 1 ? 'selected' : '' ?>>Ya (Penerima KIP)</option>
                            </select>
                        </div>
                        <div class="edit-field">
                            <label>Layak PIP</label>
                            <select name="layak_pip">
                                <option value="0" <?= $f_pip !== 1 ? 'selected' : '' ?>>Tidak</option>
                                <option value="1" <?= $f_pip === 1 ? 'selected' : '' ?>>Ya (Layak PIP)</option>
                            </select>
                        </div>
                        <div class="edit-field">
                            <label>Nomor KKS</label>
                            <input type="text" name="no_kks" value="<?= htmlspecialchars(trim((string)($dapodik['no_kks'] ?? ''))) ?>" placeholder="Kosongkan jika tidak ada">
                        </div>
                        <div class="edit-field">
                            <label>Nomor Rekening Bank</label>
                            <input type="text" name="no_rekening_bank" value="<?= htmlspecialchars(trim((string)($dapodik['no_rekening_bank'] ?? ''))) ?>" placeholder="No. rekening PIP/Bantuan">
                        </div>
                        <div class="edit-field edit-col-full">
                            <label>Rekening Atas Nama</label>
                            <input type="text" name="rekening_atas_nama" value="<?= htmlspecialchars(trim((string)($dapodik['rekening_atas_nama'] ?? ''))) ?>">
                        </div>
                        </div>
                    </div>
                </div>

                <div class="edit-modal-foot">
                    <span class="edit-foot-hint"><i class="bi bi-shield-check text-success"></i> Perubahan langsung diperbarui pada lembar biodata</span>
                    <div style="display:flex; gap:10px;">
                        <button type="button" class="btn-modern btn-modern-ghost" onclick="closeEditBiodataModal()">Batal</button>
                        <button type="submit" class="btn-modern btn-modern-primary"><i class="bi bi-save-fill"></i> Simpan Perubahan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Detail Lengkap Data Dapodik Siswa (Web Only) -->
    <?php
        $dp_known_keys = [
            'id_dapodik', 'nama', 'nipd', 'nisn', 'nik', 'jenis_kelamin', 'agama', 'tempat_lahir', 'tanggal_lahir',
            'status_dalam_keluarga', 'anak_ke', 'tinggi_badan', 'berat_badan',
            'alamat_jalan', 'rt', 'rw', 'dusun', 'kelurahan', 'kecamatan', 'kode_pos', 'hp', 'telepon', 'nomor_telepon',
            'lintang', 'bujur', 'sekolah_asal', 'rombel', 'kelas_rombel', 'tahun_ajaran', 'tanggal_diterima',
            'nama_ayah', 'pekerjaan_ayah', 'nama_ibu', 'pekerjaan_ibu', 'alamat_orangtua',
            'nama_wali', 'pekerjaan_wali', 'alamat_wali',
            'penerima_kip', 'no_kks', 'layak_pip', 'no_rekening_bank', 'rekening_atas_nama',
            'created_at', 'updated_at',
        ];
        $dp_extra_rows = [];
        if (!empty($dapodik)) {
            foreach ($dapodik as $dk => $dv) {
                if (in_array($dk, $dp_known_keys, true)) continue;
                $dvClean = trim((string)($dv ?? ''));
                if ($dvClean === '' || $dvClean === '0000-00-00') continue;
                $dp_extra_rows[$dk] = $dvClean;
            }
        }
    ?>
    <div class="edit-modal-backdrop no-print" id="modalDetailDapodik" onclick="if (event.target === this) closeDetailDapodikModal()">
        <div class="edit-modal-box" role="dialog" aria-modal="true" aria-labelledby="modalDetailDapodikTitle">
            <div class="edit-modal-head" style="background:linear-gradient(125deg,#0c4a6e 0%,#0369a1 58%,#0f766e 100%);">
                <div>
                    <h3 id="modalDetailDapodikTitle"><i class="bi bi-person-vcard-fill"></i> Detail Lengkap Data Dapodik Siswa</h3>
                    <div class="edit-modal-head-sub">Seluruh data profil, akademik, lokasi peta, orang tua/wali, dan bantuan sosial dari Dapodik</div>
                </div>
                <button type="button" class="edit-modal-close" onclick="closeDetailDapodikModal()" aria-label="Tutup">&times;</button>
            </div>
            <div class="edit-modal-body">
                <!-- Profil Header -->
                <div class="edit-profile-card">
                    <div class="edit-profile-photo">
                        <?php if ($foto_biodata_src !== ''): ?>
                            <img src="<?= htmlspecialchars($foto_biodata_src) ?>" alt="Foto <?= htmlspecialchars($nama_tampil) ?>">
                        <?php else: ?>
                            <div class="edit-profile-photo-empty">
                                <i class="bi bi-person-bounding-box"></i>
                                Pas Foto<br>3 &times; 4
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="edit-profile-meta">
                        <div class="edit-profile-name"><?= htmlspecialchars($nama_tampil) ?></div>
                        <div class="edit-profile-badges">
                            <span class="edit-meta-pill emerald"><i class="bi bi-door-open-fill"></i> <?= htmlspecialchars($nama_kelas) ?></span>
                            <span class="edit-meta-pill">NIS: <?= htmlspecialchars($nipd_tampil) ?></span>
                            <span class="edit-meta-pill">NISN: <?= htmlspecialchars($nisn_tampil) ?></span>
                            <span class="edit-meta-pill">NIK: <?= htmlspecialchars($val_clean($dapodik['nik'] ?? '')) ?></span>
                            <?php if ($f_kip === 1): ?>
                                <span class="edit-meta-pill amber"><i class="bi bi-patch-check-fill"></i> Penerima KIP</span>
                            <?php endif; ?>
                            <?php if ($f_pip === 1): ?>
                                <span class="edit-meta-pill emerald"><i class="bi bi-award-fill"></i> Layak PIP</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- 1. Identitas Pribadi & Fisik -->
                <div class="edit-sec-card">
                    <div class="edit-sec-title"><span class="edit-sec-num">1</span> Identitas Pribadi &amp; Fisik</div>
                    <div class="detail-kv-grid">
                        <div class="detail-kv-item"><div class="detail-kv-label">Nama Lengkap</div><div class="detail-kv-val"><?= htmlspecialchars($nama_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">NIPD / NISN</div><div class="detail-kv-val"><?= htmlspecialchars($nipd_tampil) ?> / <?= htmlspecialchars($nisn_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">NIK</div><div class="detail-kv-val"><?= htmlspecialchars($val_clean($dapodik['nik'] ?? '')) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Jenis Kelamin</div><div class="detail-kv-val"><?= htmlspecialchars($jk_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Tempat, Tanggal Lahir</div><div class="detail-kv-val"><?= htmlspecialchars($ttl_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Agama</div><div class="detail-kv-val"><?= htmlspecialchars($agama_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Status dalam Keluarga</div><div class="detail-kv-val"><?= htmlspecialchars($status_keluarga_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Anak ke</div><div class="detail-kv-val"><?= htmlspecialchars($anak_ke_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Tinggi Badan</div><div class="detail-kv-val"><?= !empty($dapodik['tinggi_badan']) ? htmlspecialchars((string)$dapodik['tinggi_badan']) . ' cm' : '-' ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Berat Badan</div><div class="detail-kv-val"><?= !empty($dapodik['berat_badan']) ? htmlspecialchars((string)$dapodik['berat_badan']) . ' kg' : '-' ?></div></div>
                    </div>
                </div>

                <!-- 2. Akademik & Sekolah -->
                <div class="edit-sec-card">
                    <div class="edit-sec-title"><span class="edit-sec-num">2</span> Data Akademik &amp; Asal Sekolah</div>
                    <div class="detail-kv-grid">
                        <div class="detail-kv-item full"><div class="detail-kv-label">Sekolah Asal</div><div class="detail-kv-val"><?= htmlspecialchars($sekolah_asal) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Kelas Rombel</div><div class="detail-kv-val"><?= htmlspecialchars($nama_kelas) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Rombel (Dapodik)</div><div class="detail-kv-val"><?= htmlspecialchars($val_clean($dapodik['rombel'] ?? $nama_kelas)) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Tahun Ajaran</div><div class="detail-kv-val"><?= htmlspecialchars($val_clean($dapodik['tahun_ajaran'] ?? $tahun_pelajaran)) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Tanggal Diterima</div><div class="detail-kv-val"><?= htmlspecialchars($tgl_diterima) ?></div></div>
                    </div>
                </div>

                <!-- 3. Alamat & Peta Lokasi -->
                <div class="edit-sec-card">
                    <div class="edit-sec-title"><span class="edit-sec-num">3</span> Alamat, Kontak &amp; Peta Lokasi</div>
                    <div class="detail-kv-grid">
                        <div class="detail-kv-item full"><div class="detail-kv-label">Alamat Lengkap</div><div class="detail-kv-val"><?= htmlspecialchars($alamat_lengkap) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Nomor Telepon / HP</div><div class="detail-kv-val"><?= htmlspecialchars($telp_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Koordinat (Lintang, Bujur)</div><div class="detail-kv-val"><?= $f_has_map ? htmlspecialchars($f_lintang . ', ' . $f_bujur) : '-' ?></div></div>
                    </div>
                    <?php if ($f_has_map): ?>
                    <div style="display:flex; justify-content:flex-end; margin-top:8px;">
                        <a href="https://www.google.com/maps?q=<?= rawurlencode($f_lintang . ',' . $f_bujur) ?>" target="_blank" rel="noopener"
                           class="btn-photo-act" style="background:#0284c7; color:#fff; text-decoration:none;">
                            <i class="bi bi-geo-alt-fill"></i> Buka di Google Maps
                        </a>
                    </div>
                    <div class="map-embed-box">
                        <iframe loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                                src="https://maps.google.com/maps?q=<?= rawurlencode($f_lintang . ',' . $f_bujur) ?>&z=16&output=embed"></iframe>
                    </div>
                    <?php else: ?>
                    <div class="map-embed-box">
                        <div class="map-empty-box"><i class="bi bi-geo-alt" style="margin-right:4px;"></i>Koordinat peta belum tersedia pada data Dapodik siswa ini.</div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- 4. Orang Tua & Wali -->
                <div class="edit-sec-card">
                    <div class="edit-sec-title"><span class="edit-sec-num">4</span> Data Orang Tua &amp; Wali Murid</div>
                    <div class="detail-kv-grid">
                        <div class="detail-kv-item"><div class="detail-kv-label">Nama Ayah</div><div class="detail-kv-val"><?= htmlspecialchars($nama_ayah_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Pekerjaan Ayah</div><div class="detail-kv-val"><?= htmlspecialchars($pek_ayah_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Nama Ibu</div><div class="detail-kv-val"><?= htmlspecialchars($nama_ibu_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Pekerjaan Ibu</div><div class="detail-kv-val"><?= htmlspecialchars($pek_ibu_tampil) ?></div></div>
                        <div class="detail-kv-item full"><div class="detail-kv-label">Alamat Orang Tua</div><div class="detail-kv-val"><?= htmlspecialchars($alamat_ortu) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Nama Wali Murid</div><div class="detail-kv-val"><?= htmlspecialchars($nama_wali_tampil) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Pekerjaan Wali Murid</div><div class="detail-kv-val"><?= htmlspecialchars($pek_wali_tampil) ?></div></div>
                        <div class="detail-kv-item full"><div class="detail-kv-label">Alamat Wali Murid</div><div class="detail-kv-val"><?= htmlspecialchars($alamat_wali_tampil) ?></div></div>
                    </div>
                </div>

                <!-- 5. Bantuan & Rekening -->
                <div class="edit-sec-card">
                    <div class="edit-sec-title"><span class="edit-sec-num">5</span> Bantuan Sosial &amp; Rekening Bank</div>
                    <div class="detail-kv-grid">
                        <div class="detail-kv-item"><div class="detail-kv-label">Penerima KIP</div><div class="detail-kv-val"><?= $f_kip === 1 ? 'Ya' : 'Tidak' ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Layak PIP</div><div class="detail-kv-val"><?= $f_pip === 1 ? 'Ya' : 'Tidak' ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Nomor KKS</div><div class="detail-kv-val"><?= htmlspecialchars($val_clean($dapodik['no_kks'] ?? '')) ?></div></div>
                        <div class="detail-kv-item"><div class="detail-kv-label">Nomor Rekening Bank</div><div class="detail-kv-val"><?= htmlspecialchars($val_clean($dapodik['no_rekening_bank'] ?? '')) ?></div></div>
                        <div class="detail-kv-item full"><div class="detail-kv-label">Rekening Atas Nama</div><div class="detail-kv-val"><?= htmlspecialchars($val_clean($dapodik['rekening_atas_nama'] ?? '')) ?></div></div>
                    </div>
                </div>

                <?php if (!empty($dp_extra_rows)): ?>
                <!-- 6. Kolom Tambahan Lainnya dari Import Dapodik -->
                <div class="edit-sec-card">
                    <div class="edit-sec-title"><span class="edit-sec-num">6</span> Data Kolom Dapodik Lainnya</div>
                    <div class="detail-kv-grid">
                        <?php foreach ($dp_extra_rows as $ekKey => $ekVal): ?>
                        <div class="detail-kv-item">
                            <div class="detail-kv-label"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $ekKey))) ?></div>
                            <div class="detail-kv-val"><?= htmlspecialchars($ekVal) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <div class="edit-modal-foot">
                <span class="edit-foot-hint">
                    <?php if (!empty($dapodik['updated_at'])): ?>
                        <i class="bi bi-clock-history"></i> Terakhir diperbarui: <?= date('d/m/Y H:i', strtotime($dapodik['updated_at'])) ?>
                    <?php else: ?>
                        <i class="bi bi-database-check"></i> Sumber: Dapodik &amp; Data Siswa
                    <?php endif; ?>
                </span>
                <div style="display:flex; gap:10px;">
                    <button type="button" class="btn-modern btn-modern-edit" onclick="closeDetailDapodikModal(); openEditBiodataModal();">
                        <i class="bi bi-pencil-square"></i> Edit Biodata
                    </button>
                    <button type="button" class="btn-modern btn-modern-ghost" onclick="closeDetailDapodikModal()">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openDetailDapodikModal() {
            const m = document.getElementById('modalDetailDapodik');
            if (m) m.classList.add('open');
        }
        function closeDetailDapodikModal() {
            const m = document.getElementById('modalDetailDapodik');
            if (m) m.classList.remove('open');
        }
        function openEditBiodataModal() {
            const m = document.getElementById('modalEditBiodata');
            if (m) m.classList.add('open');
        }
        function closeEditBiodataModal() {
            const m = document.getElementById('modalEditBiodata');
            if (m) m.classList.remove('open');
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeEditBiodataModal();
                closeDetailDapodikModal();
            }
        });

        function updateEditMapPreview() {
            const latRaw = (document.getElementById('editLintangInput')?.value || '').trim().replace(',', '.');
            const lngRaw = (document.getElementById('editBujurInput')?.value || '').trim().replace(',', '.');
            const lat = parseFloat(latRaw);
            const lng = parseFloat(lngRaw);
            const wrap = document.getElementById('editMapEmbedWrap');
            const ext  = document.getElementById('editGmapsExtLink');
            if (!wrap) return;
            if (!isNaN(lat) && !isNaN(lng) && lat !== 0 && lng !== 0) {
                const q = encodeURIComponent(lat + ',' + lng);
                wrap.innerHTML = '<iframe id="editMapIframe" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://maps.google.com/maps?q=' + q + '&z=16&output=embed"></iframe>';
                if (ext) {
                    ext.href = 'https://www.google.com/maps?q=' + q;
                    ext.style.display = '';
                }
            } else {
                wrap.innerHTML = '<div class="map-empty-box"><i class="bi bi-map" style="font-size:1.4rem; display:block; margin-bottom:4px; color:#94a3b8;"></i>Koordinat Lintang &amp; Bujur belum diisi. Masukkan koordinat di atas untuk melihat peta lokasi.</div>';
                if (ext) ext.style.display = 'none';
            }
        }

        function ambilLokasiSaya() {
            if (!navigator.geolocation) {
                alert('Browser tidak mendukung pengambilan lokasi GPS.');
                return;
            }
            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    const latEl = document.getElementById('editLintangInput');
                    const lngEl = document.getElementById('editBujurInput');
                    if (latEl) latEl.value = pos.coords.latitude.toFixed(6);
                    if (lngEl) lngEl.value = pos.coords.longitude.toFixed(6);
                    updateEditMapPreview();
                },
                function () {
                    alert('Gagal mengambil lokasi GPS. Pastikan izin lokasi diaktifkan pada browser.');
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        }

        function previewBiodataFoto(input) {
            if (!input || !input.files || !input.files[0]) return;
            const file = input.files[0];
            if (!file.type.match(/^image\/(jpeg|png|webp)$/)) {
                alert('Format foto harus JPG, PNG, atau WebP.');
                input.value = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = function (ev) {
                const frame = document.getElementById('editProfilePhotoFrame');
                const resetInp = document.getElementById('biodataResetFotoInput');
                const pill = document.getElementById('editPhotoStatusPill');
                const hint = document.getElementById('editPhotoHint');
                const btnReset = document.getElementById('btnResetBiodataFoto');
                if (frame) {
                    frame.innerHTML = '<img id="editProfilePhotoImg" src="' + ev.target.result + '" alt="Pratinjau Foto">';
                }
                if (resetInp) resetInp.value = '0';
                if (pill) {
                    pill.className = 'edit-meta-pill emerald';
                    pill.innerHTML = '<i class="bi bi-check-circle-fill"></i> Foto Baru Dipilih';
                }
                if (hint) {
                    hint.style.color = '#065f46';
                    hint.textContent = 'Foto baru siap diunggah (' + file.name + '). Klik Simpan Perubahan untuk menyimpan.';
                }
                if (btnReset) btnReset.style.display = '';
            };
            reader.readAsDataURL(file);
        }

        function resetBiodataFoto() {
            if (!confirm('Reset / hapus foto siswa ini? Foto tidak akan tampil di Biodata maupun Rapor setelah disimpan.')) return;
            const fileInp = document.getElementById('biodataFotoInput');
            const resetInp = document.getElementById('biodataResetFotoInput');
            const frame = document.getElementById('editProfilePhotoFrame');
            const pill = document.getElementById('editPhotoStatusPill');
            const hint = document.getElementById('editPhotoHint');
            const btnReset = document.getElementById('btnResetBiodataFoto');

            if (fileInp) fileInp.value = '';
            if (resetInp) resetInp.value = '1';
            if (frame) {
                frame.innerHTML = '<div class="edit-profile-photo-empty" id="editProfilePhotoEmpty"><i class="bi bi-person-bounding-box"></i>Pas Foto<br>3 &times; 4</div>';
            }
            if (pill) {
                pill.className = 'edit-meta-pill amber';
                pill.innerHTML = '<i class="bi bi-trash3"></i> Akan Direset';
            }
            if (hint) {
                hint.style.color = '#dc2626';
                hint.textContent = 'Foto ditandai untuk dihapus. Klik Simpan Perubahan untuk menerapkan.';
            }
            if (btnReset) btnReset.style.display = 'none';
        }
    </script>
</body>
</html>