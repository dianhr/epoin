<?php
/**
 * Live Monitoring Endpoint (VPS Worker)
 * Mengirim daftar siswa yang sedang mengerjakan (evaluasi_sesi_aktif) & ringkasan selesai (evaluasi_hasil) ke Guru di E-Poin Sekolah.
 */
require_once __DIR__ . '/_auth.php';

$id_quiz = (int)($_GET['id_quiz'] ?? ($examApiBody['id_quiz'] ?? 0));
if ($id_quiz <= 0) {
    exam_api_out(['ok' => false, 'message' => 'Parameter id_quiz tidak valid.'], 400);
}

$online = [];
$stOn = $conn->prepare("
    SELECT sa.id_siswa, sa.id_kelas, k.nama_kelas, sa.nama_siswa, sa.nis,
           sa.total_soal, sa.soal_dijawab, sa.pelanggaran,
           sa.mulai_at, sa.deadline_at, sa.last_ping
    FROM evaluasi_sesi_aktif sa
    LEFT JOIN tb_kelas k ON k.id_kelas = sa.id_kelas
    WHERE sa.id_quiz = ?
      AND sa.last_ping >= DATE_SUB(NOW(), INTERVAL 120 SECOND)
      AND sa.deadline_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
    ORDER BY sa.pelanggaran DESC, sa.last_ping DESC
");
if ($stOn) {
    $stOn->bind_param('i', $id_quiz);
    $stOn->execute();
    $res = $stOn->get_result();
    while ($r = $res->fetch_assoc()) $online[] = $r;
    $stOn->close();
}

$selesai = [];
$stFin = $conn->prepare("
    SELECT h.id_siswa, h.id_kelas, k.nama_kelas, h.nama_siswa, h.nis,
           h.jumlah_benar, h.jumlah_salah, h.total_soal, h.nilai, h.selesai_at
    FROM evaluasi_hasil h
    LEFT JOIN tb_kelas k ON k.id_kelas = h.id_kelas
    WHERE h.id_quiz = ?
    ORDER BY h.selesai_at DESC
    LIMIT 200
");
if ($stFin) {
    $stFin->bind_param('i', $id_quiz);
    $stFin->execute();
    $resF = $stFin->get_result();
    while ($rf = $resF->fetch_assoc()) $selesai[] = $rf;
    $stFin->close();
}

$totalSelesai = count($selesai);
if ($stCnt = $conn->prepare("SELECT COUNT(*) AS c, AVG(nilai) AS avg_nilai FROM evaluasi_hasil WHERE id_quiz = ?")) {
    $stCnt->bind_param('i', $id_quiz);
    $stCnt->execute();
    $rc = $stCnt->get_result()->fetch_assoc();
    $totalSelesai = (int)($rc['c'] ?? 0);
    $avgNilai = $rc['avg_nilai'] !== null ? round((float)$rc['avg_nilai'], 2) : 0;
    $stCnt->close();
} else {
    $avgNilai = 0;
}

exam_api_out([
    'ok'            => true,
    'id_quiz'       => $id_quiz,
    'server_time'   => date('H:i:s') . ' WIB',
    'online_count'  => count($online),
    'selesai_count' => $totalSelesai,
    'avg_nilai'     => $avgNilai,
    'online'        => $online,
    'selesai'       => $selesai,
]);
