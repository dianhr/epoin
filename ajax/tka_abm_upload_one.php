<?php
/**
 * Endpoint AJAX untuk mengunggah 1 file PDF ABM/TKA per request.
 * Kompatibel penuh dengan PHP 7.4 (Linux/Windows) & PHP 8.1+.
 */
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

$sendJson = static function (array $data, int $code = 200) {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

try {
    require_once __DIR__ . '/../config/koneksi.php';
    require_once __DIR__ . '/../includes/tka_abm_db.php';

    tka_abm_ensure_tables($conn);

    $access = tka_abm_get_user_access($conn);
    if (!$access['can_manage']) {
        $sendJson(['ok' => false, 'message' => 'Akses ditolak. Sesi login mungkin berakhir, silakan login ulang.'], 403);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $sendJson(['ok' => false, 'message' => 'Metode tidak diizinkan.'], 405);
    }

    if (empty($_FILES['pdf_file']['tmp_name']) || (int)($_FILES['pdf_file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
        $errCode = (int)($_FILES['pdf_file']['error'] ?? -1);
        $errMap = [
            UPLOAD_ERR_INI_SIZE   => 'Ukuran file melebihi upload_max_filesize server (' . ini_get('upload_max_filesize') . ').',
            UPLOAD_ERR_FORM_SIZE  => 'Ukuran file melebihi batas form.',
            UPLOAD_ERR_PARTIAL    => 'File hanya terunggah sebagian.',
            UPLOAD_ERR_NO_FILE    => 'Tidak ada file yang diterima server.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary upload server tidak tersedia.',
            UPLOAD_ERR_CANT_WRITE => 'Server gagal menulis file ke disk.',
        ];
        $msg = isset($errMap[$errCode]) ? $errMap[$errCode] : ('File PDF tidak diterima (kode ' . $errCode . ').');
        $sendJson(['ok' => false, 'message' => $msg]);
    }

    $jenis = strtoupper(trim((string)($_POST['jenis'] ?? 'ABM'))) === 'TKA' ? 'TKA' : 'ABM';
    $ta    = trim((string)($_POST['tahun_ajaran'] ?? ''));
    if ($ta === '') {
        $ta = (date('n') >= 7) ? (date('Y') . '/' . (date('Y') + 1)) : ((date('Y') - 1) . '/' . date('Y'));
    }

    $origName = trim((string)($_POST['orig_name'] ?? $_FILES['pdf_file']['name'] ?? 'dokumen.pdf'));
    $tmpPath  = (string)$_FILES['pdf_file']['tmp_name'];
    $namaUser = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? $access['role_label']));

    $index = tka_abm_build_student_index($conn);
    $match = tka_abm_match_student($origName, $index, $jenis);

    $idSiswa = $match ? (int)$match['student']['id_siswa'] : null;
    $idKelas = $match ? (int)$match['student']['id_kelas'] : null;
    $method  = $match ? (string)$match['method'] : 'unmatched';

    $res = tka_abm_save_record(
        $conn,
        $tmpPath,
        $origName,
        $jenis,
        $ta,
        $idSiswa,
        $idKelas,
        $method,
        $namaUser,
        $access['role_label']
    );

    if (!$res['ok']) {
        $sendJson(['ok' => false, 'message' => $res['error'] ?? 'Gagal menyimpan PDF.']);
    }

    // Jika skor 7 dimensi ABM ikut dikirim dari browser, simpan otomatis ke tb_nilai_abm untuk analisis ML
    if ($jenis === 'ABM' && $idSiswa !== null && $idSiswa > 0 && !empty($_POST['abm_scores_json'])) {
        $sc = json_decode((string)$_POST['abm_scores_json'], true);
        if (is_array($sc) && !empty($sc['has_scores'])) {
            $stAbm = @$conn->prepare("
                INSERT INTO tb_nilai_abm (
                    id_siswa, id_kelas, tahun_ajaran,
                    klerikal, mekanik, verbal, spasial, kuantitatif, penggunaan_bahasa, penalaran,
                    bakat_1, bakat_2, bakat_3, tanggal_tes
                ) VALUES (?, NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    id_kelas = COALESCE(VALUES(id_kelas), id_kelas),
                    klerikal = VALUES(klerikal), mekanik = VALUES(mekanik), verbal = VALUES(verbal),
                    spasial = VALUES(spasial), kuantitatif = VALUES(kuantitatif),
                    penggunaan_bahasa = VALUES(penggunaan_bahasa), penalaran = VALUES(penalaran),
                    bakat_1 = VALUES(bakat_1), bakat_2 = VALUES(bakat_2), bakat_3 = VALUES(bakat_3),
                    tanggal_tes = VALUES(tanggal_tes), updated_at = NOW()
            ");
            if ($stAbm) {
                $kler = (float)($sc['klerikal'] ?? 0);
                $mek  = (float)($sc['mekanik'] ?? 0);
                $verb = (float)($sc['verbal'] ?? 0);
                $spas = (float)($sc['spasial'] ?? 0);
                $kuan = (float)($sc['kuantitatif'] ?? 0);
                $bhs  = (float)($sc['penggunaan_bahasa'] ?? 0);
                $pen  = (float)($sc['penalaran'] ?? 0);
                $b1   = substr(trim((string)($sc['bakat_1'] ?? '')), 0, 60);
                $b2   = substr(trim((string)($sc['bakat_2'] ?? '')), 0, 60);
                $b3   = substr(trim((string)($sc['bakat_3'] ?? '')), 0, 60);
                $tgl  = substr(trim((string)($sc['tanggal_tes'] ?? '')), 0, 60);
                $ikv  = (int)($idKelas ?? 0);
                $stAbm->bind_param('iisdddddddssss', $idSiswa, $ikv, $ta, $kler, $mek, $verb, $spas, $kuan, $bhs, $pen, $b1, $b2, $b3, $tgl);
                $stAbm->execute();
                $stAbm->close();
            }
        }
    }

    $sendJson([
        'ok'           => true,
        'matched'      => ($idSiswa !== null),
        'replaced'     => !empty($res['replaced']),
        'match_method' => $method,
        'student_name' => $match ? (string)$match['student']['nama_siswa'] : '',
        'kelas'        => $match ? (string)$match['student']['nama_kelas'] : '',
    ]);
} catch (Throwable $e) {
    $sendJson(['ok' => false, 'message' => 'Error server: ' . $e->getMessage()], 500);
}
