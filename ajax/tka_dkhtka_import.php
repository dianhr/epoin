<?php
/**
 * Endpoint AJAX untuk mengimpor hasil parsing PDF DKHTKA kolektif ke tabel tb_nilai_tka.
 * Menerima JSON { tahun_ajaran, sumber_file, rows: [...] } dan mencocokkan otomatis ke tb_siswa (NISN -> Nama).
 * Kompatibel PHP 7.4 & PHP 8.1+.
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/tka_abm_db.php';

tka_abm_ensure_tables($conn);

$access = tka_abm_get_user_access($conn);
if (!$access['can_manage']) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Akses ditolak. Hanya Kurikulum, BP/BK, atau Admin yang dapat mengimpor DKHTKA.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode((string)$raw, true);
if (!is_array($payload) || empty($payload['rows']) || !is_array($payload['rows'])) {
    echo json_encode(['ok' => false, 'message' => 'Data baris DKHTKA kosong atau format JSON tidak valid.']);
    exit;
}

$tahunAjaran = trim((string)($payload['tahun_ajaran'] ?? ''));
if ($tahunAjaran === '') {
    $tahunAjaran = (date('n') >= 7) ? (date('Y') . '/' . (date('Y') + 1)) : ((date('Y') - 1) . '/' . date('Y'));
}
$sumberFile = substr(trim((string)($payload['sumber_file'] ?? 'DKHTKA.pdf')), 0, 250);
$importedBy = substr(trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? $access['role_label'])), 0, 120);

$studentIndex = tka_abm_build_student_index($conn);

$sql = "
    INSERT INTO tb_nilai_tka (
        id_siswa, id_kelas, tahun_ajaran, no_urut, nomor_peserta, nisn, nama_peserta, ttl,
        bind_nilai, bind_predikat, bing_nilai, bing_predikat, mat_nilai, mat_predikat,
        pil1_mapel, pil1_nilai, pil1_predikat, pil2_mapel, pil2_nilai, pil2_predikat,
        match_method, sumber_file, imported_by
    ) VALUES (
        NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?,
        ?, ?, ?
    )
    ON DUPLICATE KEY UPDATE
        id_siswa      = COALESCE(VALUES(id_siswa), id_siswa),
        id_kelas      = COALESCE(VALUES(id_kelas), id_kelas),
        no_urut       = VALUES(no_urut),
        nisn          = VALUES(nisn),
        nama_peserta  = VALUES(nama_peserta),
        ttl           = VALUES(ttl),
        bind_nilai    = VALUES(bind_nilai),
        bind_predikat = VALUES(bind_predikat),
        bing_nilai    = VALUES(bing_nilai),
        bing_predikat = VALUES(bing_predikat),
        mat_nilai     = VALUES(mat_nilai),
        mat_predikat  = VALUES(mat_predikat),
        pil1_mapel    = VALUES(pil1_mapel),
        pil1_nilai    = VALUES(pil1_nilai),
        pil1_predikat = VALUES(pil1_predikat),
        pil2_mapel    = VALUES(pil2_mapel),
        pil2_nilai    = VALUES(pil2_nilai),
        pil2_predikat = VALUES(pil2_predikat),
        match_method  = IF(VALUES(id_siswa) IS NOT NULL, VALUES(match_method), match_method),
        sumber_file   = VALUES(sumber_file),
        imported_by   = VALUES(imported_by),
        updated_at    = NOW()
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['ok' => false, 'message' => 'Gagal menyiapkan query simpan: ' . $conn->error]);
    exit;
}

$saved = 0;
$matched = 0;
$unmatched = 0;

foreach ($payload['rows'] as $row) {
    if (!is_array($row)) continue;
    $noPeserta = trim((string)($row['nomor_peserta'] ?? ''));
    if ($noPeserta === '') continue;

    $noUrut = (int)($row['no_urut'] ?? 0);
    $nisn   = preg_replace('/\D+/', '', (string)($row['nisn'] ?? ''));
    $nama   = substr(trim((string)($row['nama_peserta'] ?? '')), 0, 150);
    $ttl    = substr(trim((string)($row['ttl'] ?? '')), 0, 150);

    $bindN = substr(trim((string)($row['bind_nilai'] ?? '-')), 0, 20);
    $bindP = substr(trim((string)($row['bind_predikat'] ?? '-')), 0, 30);
    $bingN = substr(trim((string)($row['bing_nilai'] ?? '-')), 0, 20);
    $bingP = substr(trim((string)($row['bing_predikat'] ?? '-')), 0, 30);
    $matN  = substr(trim((string)($row['mat_nilai'] ?? '-')), 0, 20);
    $matP  = substr(trim((string)($row['mat_predikat'] ?? '-')), 0, 30);

    $p1M   = substr(trim((string)($row['pil1_mapel'] ?? '')), 0, 120);
    $p1N   = substr(trim((string)($row['pil1_nilai'] ?? '-')), 0, 20);
    $p1P   = substr(trim((string)($row['pil1_predikat'] ?? '-')), 0, 30);

    $p2M   = substr(trim((string)($row['pil2_mapel'] ?? '')), 0, 120);
    $p2N   = substr(trim((string)($row['pil2_nilai'] ?? '-')), 0, 20);
    $p2P   = substr(trim((string)($row['pil2_predikat'] ?? '-')), 0, 30);

    // Cocokkan siswa (NISN -> Nama Siswa)
    $idSiswa = 0;
    $idKelas = 0;
    $matchMethod = 'unmatched';

    if ($nisn !== '' && isset($studentIndex['by_nisn'][$nisn])) {
        $sid = (int)$studentIndex['by_nisn'][$nisn];
        $idSiswa = $sid;
        $idKelas = (int)($studentIndex['students'][$sid]['id_kelas'] ?? 0);
        $matchMethod = 'nisn';
    } elseif ($nisn !== '' && strlen($nisn) === 9 && isset($studentIndex['by_nisn']['0' . $nisn])) {
        $sid = (int)$studentIndex['by_nisn']['0' . $nisn];
        $idSiswa = $sid;
        $idKelas = (int)($studentIndex['students'][$sid]['id_kelas'] ?? 0);
        $matchMethod = 'nisn';
    } elseif ($nama !== '') {
        $m = tka_abm_match_student($nama . '.pdf', $studentIndex, 'TKA');
        if ($m && !empty($m['student']['id_siswa'])) {
            $idSiswa = (int)$m['student']['id_siswa'];
            $idKelas = (int)($m['student']['id_kelas'] ?? 0);
            $matchMethod = (string)$m['method'];
        }
    }

    $stmt->bind_param(
        'iisisssssssssssssssssss',
        $idSiswa, $idKelas, $tahunAjaran, $noUrut, $noPeserta, $nisn, $nama, $ttl,
        $bindN, $bindP, $bingN, $bingP, $matN, $matP,
        $p1M, $p1N, $p1P, $p2M, $p2N, $p2P,
        $matchMethod, $sumberFile, $importedBy
    );

    if ($stmt->execute()) {
        $saved++;
        if ($idSiswa > 0) $matched++;
        else $unmatched++;
    }
}
$stmt->close();

echo json_encode([
    'ok'        => true,
    'saved'     => $saved,
    'matched'   => $matched,
    'unmatched' => $unmatched,
    'message'   => "Berhasil menyimpan {$saved} peserta TKA ({$matched} cocok dengan data siswa, {$unmatched} belum cocok).",
]);
