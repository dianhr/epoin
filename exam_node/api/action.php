<?php
/**
 * Teacher Control Action Endpoint (VPS Worker)
 * Mendukung: reset_sesi (hapus sesi aktif siswa), reset_hasil (izinkan siswa mengulang quiz).
 */
require_once __DIR__ . '/_auth.php';

$id_quiz  = (int)($examApiBody['id_quiz'] ?? 0);
$act      = trim((string)($examApiBody['act'] ?? ''));
$id_siswa = (int)($examApiBody['id_siswa'] ?? 0);

if ($id_quiz <= 0 || $id_siswa <= 0) {
    exam_api_out(['ok' => false, 'message' => 'Parameter id_quiz dan id_siswa wajib diisi.'], 400);
}

if ($act === 'reset_sesi') {
    $st = $conn->prepare("DELETE FROM evaluasi_sesi_aktif WHERE id_quiz = ? AND id_siswa = ?");
    $st->bind_param('ii', $id_quiz, $id_siswa);
    $st->execute();
    $st->close();
    exam_api_out(['ok' => true, 'message' => 'Sesi aktif siswa di VPS berhasil direset.']);
} elseif ($act === 'reset_hasil') {
    $st1 = $conn->prepare("DELETE FROM evaluasi_sesi_aktif WHERE id_quiz = ? AND id_siswa = ?");
    $st1->bind_param('ii', $id_quiz, $id_siswa);
    $st1->execute();
    $st1->close();

    $st2 = $conn->prepare("DELETE FROM evaluasi_hasil WHERE id_quiz = ? AND id_siswa = ?");
    $st2->bind_param('ii', $id_quiz, $id_siswa);
    $st2->execute();
    $st2->close();
    exam_api_out(['ok' => true, 'message' => 'Hasil & sesi siswa di VPS berhasil direset. Siswa dapat mengerjakan ulang.']);
}

exam_api_out(['ok' => false, 'message' => 'Aksi tidak dikenali.'], 400);
