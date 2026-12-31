<?php
/**
 * Pull Results Endpoint (VPS Worker)
 * Mengembalikan seluruh baris evaluasi_hasil untuk id_quiz tertentu agar ditarik masuk ke database E-Poin Sekolah.
 */
require_once __DIR__ . '/_auth.php';

$id_quiz = (int)($_GET['id_quiz'] ?? ($examApiBody['id_quiz'] ?? 0));
if ($id_quiz <= 0) {
    exam_api_out(['ok' => false, 'message' => 'Parameter id_quiz tidak valid.'], 400);
}

$results = [];
$st = $conn->prepare("
    SELECT id_quiz, id_siswa, id_kelas, nama_siswa, nis,
           jumlah_benar, jumlah_salah, total_soal, skor_total, skor_maks, nilai,
           jawaban_json, mulai_at, selesai_at
    FROM evaluasi_hasil
    WHERE id_quiz = ?
    ORDER BY id_hasil ASC
");
if ($st) {
    $st->bind_param('i', $id_quiz);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $results[] = $r;
    }
    $st->close();
}

exam_api_out([
    'ok'      => true,
    'id_quiz' => $id_quiz,
    'count'   => count($results),
    'results' => $results,
]);
