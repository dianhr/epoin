<?php
/**
 * Push Quiz Endpoint (VPS Worker)
 * Menerima paket quiz, guru, mapel, paket_soal, soal, gambar soal, kelas tujuan, dan daftar siswa dari Server Sekolah.
 */
require_once __DIR__ . '/_auth.php';

$quiz = $examApiBody['quiz'] ?? null;
if (!is_array($quiz) || empty($quiz['id_quiz']) || empty($quiz['share_token'])) {
    exam_api_out(['ok' => false, 'message' => 'Payload quiz tidak lengkap.'], 400);
}

// Pastikan tabel pendukung minimal tersedia di VPS kosong
@$conn->query("CREATE TABLE IF NOT EXISTS guru (id_guru INT PRIMARY KEY, nama_guru VARCHAR(150) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
@$conn->query("CREATE TABLE IF NOT EXISTS mapel (id_mapel INT PRIMARY KEY, nama_mapel VARCHAR(150) NOT NULL DEFAULT '', id_jurusan INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
@$conn->query("CREATE TABLE IF NOT EXISTS tb_kelas (id_kelas INT PRIMARY KEY, nama_kelas VARCHAR(100) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
@$conn->query("CREATE TABLE IF NOT EXISTS tb_siswa (id_siswa INT PRIMARY KEY, id_kelas INT NOT NULL DEFAULT 0, nis VARCHAR(50) NULL, nama_siswa VARCHAR(150) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
@$conn->query("CREATE TABLE IF NOT EXISTS paket_soal (id_paket INT PRIMARY KEY, id_mapel INT NOT NULL DEFAULT 0, id_guru INT NOT NULL DEFAULT 0, nama_paket VARCHAR(200) NOT NULL DEFAULT '', deskripsi TEXT NULL, semester INT NOT NULL DEFAULT 1, status VARCHAR(30) NOT NULL DEFAULT 'aktif', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
@$conn->query("CREATE TABLE IF NOT EXISTS soal (id_soal INT PRIMARY KEY, id_paket INT NOT NULL, nomor INT NOT NULL DEFAULT 1, tipe_soal VARCHAR(30) NOT NULL DEFAULT 'pg', pertanyaan LONGTEXT NULL, gambar VARCHAR(255) NULL, opsi_a TEXT NULL, opsi_b TEXT NULL, opsi_c TEXT NULL, opsi_d TEXT NULL, opsi_e TEXT NULL, jawaban TEXT NULL, skor DECIMAL(8,2) NOT NULL DEFAULT 1) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$id_quiz = (int)$quiz['id_quiz'];

// Simpan gambar soal terlebih dahulu jika ada
$savedImgs = 0;
$images = $examApiBody['images'] ?? [];
if (is_array($images) && !empty($images)) {
    $imgDir = dirname(__DIR__, 2) . '/assets/uploads/soal/';
    if (!is_dir($imgDir)) @mkdir($imgDir, 0755, true);
    $allowedImgExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    foreach ($images as $fn => $b64) {
        $safeFn = basename((string)$fn);
        $ext = strtolower(pathinfo($safeFn, PATHINFO_EXTENSION));
        if ($safeFn === '' || !in_array($ext, $allowedImgExt, true)) continue;
        $bin = base64_decode((string)$b64, true);
        if ($bin !== false && strlen($bin) <= 2 * 1024 * 1024) {
            if (@file_put_contents($imgDir . $safeFn, $bin) !== false) $savedImgs++;
        }
    }
}

$conn->begin_transaction();
try {
    // 1. Upsert guru
    if (!empty($examApiBody['guru']) && is_array($examApiBody['guru'])) {
        $g = $examApiBody['guru'];
        $gid = (int)($g['id_guru'] ?? 0);
        $gnm = (string)($g['nama_guru'] ?? 'Guru');
        if ($gid > 0 && ($st = $conn->prepare("INSERT INTO guru (id_guru, nama_guru) VALUES (?, ?) ON DUPLICATE KEY UPDATE nama_guru = VALUES(nama_guru)"))) {
            $st->bind_param('is', $gid, $gnm);
            $st->execute();
            $st->close();
        }
    }

    // 2. Upsert mapel
    foreach (($examApiBody['mapel_rows'] ?? []) as $m) {
        $mid = (int)($m['id_mapel'] ?? 0);
        $mnm = (string)($m['nama_mapel'] ?? '');
        if ($mid > 0 && ($st = $conn->prepare("INSERT INTO mapel (id_mapel, nama_mapel) VALUES (?, ?) ON DUPLICATE KEY UPDATE nama_mapel = VALUES(nama_mapel)"))) {
            $st->bind_param('is', $mid, $mnm);
            $st->execute();
            $st->close();
        }
    }

    // 3. Upsert paket_soal
    foreach (($examApiBody['paket_rows'] ?? []) as $p) {
        $pid  = (int)($p['id_paket'] ?? 0);
        $pmid = (int)($p['id_mapel'] ?? 0);
        $pgid = (int)($p['id_guru'] ?? 0);
        $pnm  = (string)($p['nama_paket'] ?? '');
        $pds  = (string)($p['deskripsi'] ?? '');
        $psem = (int)($p['semester'] ?? 1);
        $pst  = (string)($p['status'] ?? 'aktif');
        if ($pid > 0 && ($st = $conn->prepare("
            INSERT INTO paket_soal (id_paket, id_mapel, id_guru, nama_paket, deskripsi, semester, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE id_mapel = VALUES(id_mapel), id_guru = VALUES(id_guru), nama_paket = VALUES(nama_paket), deskripsi = VALUES(deskripsi), semester = VALUES(semester), status = VALUES(status)
        "))) {
            $st->bind_param('iiissis', $pid, $pmid, $pgid, $pnm, $pds, $psem, $pst);
            $st->execute();
            $st->close();
        }
    }

    // 4. Upsert soal
    $soalSaved = 0;
    $stSoal = $conn->prepare("
        INSERT INTO soal (id_soal, id_paket, nomor, tipe_soal, pertanyaan, gambar, opsi_a, opsi_b, opsi_c, opsi_d, opsi_e, jawaban, skor)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            id_paket = VALUES(id_paket), nomor = VALUES(nomor), tipe_soal = VALUES(tipe_soal),
            pertanyaan = VALUES(pertanyaan), gambar = VALUES(gambar),
            opsi_a = VALUES(opsi_a), opsi_b = VALUES(opsi_b), opsi_c = VALUES(opsi_c),
            opsi_d = VALUES(opsi_d), opsi_e = VALUES(opsi_e),
            jawaban = VALUES(jawaban), skor = VALUES(skor)
    ");
    foreach (($examApiBody['soal_rows'] ?? []) as $s) {
        $sid   = (int)($s['id_soal'] ?? 0);
        $spid  = (int)($s['id_paket'] ?? 0);
        if ($sid <= 0) continue;
        $snom  = (int)($s['nomor'] ?? 1);
        $stipe = (string)($s['tipe_soal'] ?? 'pg');
        $spert = (string)($s['pertanyaan'] ?? '');
        $sgmb  = (string)($s['gambar'] ?? '');
        $oa    = (string)($s['opsi_a'] ?? '');
        $ob    = (string)($s['opsi_b'] ?? '');
        $oc    = (string)($s['opsi_c'] ?? '');
        $od    = (string)($s['opsi_d'] ?? '');
        $oe    = (string)($s['opsi_e'] ?? '');
        $sjwb  = (string)($s['jawaban'] ?? '');
        $sskr  = (float)($s['skor'] ?? 1);
        $stSoal->bind_param('iiisssssssssd', $sid, $spid, $snom, $stipe, $spert, $sgmb, $oa, $ob, $oc, $od, $oe, $sjwb, $sskr);
        $stSoal->execute();
        $soalSaved++;
    }
    $stSoal->close();

    // 5. Upsert evaluasi_quiz
    $qGuru  = (int)($quiz['id_guru'] ?? 0);
    $qPaket = (int)($quiz['id_paket'] ?? 0);
    $qJudul = (string)($quiz['judul_quiz'] ?? '');
    $qDesk  = (string)($quiz['deskripsi'] ?? '');
    $qDur   = max(1, (int)($quiz['durasi_menit'] ?? 30));
    $qMulai = !empty($quiz['waktu_mulai']) ? (string)$quiz['waktu_mulai'] : null;
    $qSls   = !empty($quiz['waktu_selesai']) ? (string)$quiz['waktu_selesai'] : null;
    $qAcak  = !empty($quiz['acak_soal']) ? 1 : 0;
    $qTamp  = !empty($quiz['tampilkan_nilai']) ? 1 : 0;
    $qStat  = (string)($quiz['status'] ?? 'aktif');
    $qTok   = (string)($quiz['share_token'] ?? '');

    $stQ = $conn->prepare("
        INSERT INTO evaluasi_quiz (id_quiz, id_guru, id_paket, judul_quiz, deskripsi, durasi_menit, waktu_mulai, waktu_selesai, acak_soal, tampilkan_nilai, status, share_token)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            id_guru = VALUES(id_guru), id_paket = VALUES(id_paket), judul_quiz = VALUES(judul_quiz),
            deskripsi = VALUES(deskripsi), durasi_menit = VALUES(durasi_menit),
            waktu_mulai = VALUES(waktu_mulai), waktu_selesai = VALUES(waktu_selesai),
            acak_soal = VALUES(acak_soal), tampilkan_nilai = VALUES(tampilkan_nilai),
            status = VALUES(status), share_token = VALUES(share_token)
    ");
    $stQ->bind_param('iiississiiss', $id_quiz, $qGuru, $qPaket, $qJudul, $qDesk, $qDur, $qMulai, $qSls, $qAcak, $qTamp, $qStat, $qTok);
    $stQ->execute();
    $stQ->close();

    // 6. Sinkron evaluasi_quiz_soal (untuk mode campuran multi-paket)
    $stDelQS = $conn->prepare("DELETE FROM evaluasi_quiz_soal WHERE id_quiz = ?");
    $stDelQS->bind_param('i', $id_quiz);
    $stDelQS->execute();
    $stDelQS->close();

    $qsLinks = $examApiBody['quiz_soal_links'] ?? [];
    if (is_array($qsLinks) && !empty($qsLinks)) {
        $stInsQS = $conn->prepare("INSERT INTO evaluasi_quiz_soal (id_quiz, id_soal, id_paket, urutan) VALUES (?, ?, ?, ?)");
        foreach ($qsLinks as $lnk) {
            $ls = (int)($lnk['id_soal'] ?? 0);
            $lp = (int)($lnk['id_paket'] ?? 0);
            $lu = (int)($lnk['urutan'] ?? 0);
            if ($ls > 0) {
                $stInsQS->bind_param('iiii', $id_quiz, $ls, $lp, $lu);
                $stInsQS->execute();
            }
        }
        $stInsQS->close();
    }

    // 7. Upsert tb_kelas & evaluasi_quiz_kelas
    $stDelQK = $conn->prepare("DELETE FROM evaluasi_quiz_kelas WHERE id_quiz = ?");
    $stDelQK->bind_param('i', $id_quiz);
    $stDelQK->execute();
    $stDelQK->close();

    $stKls = $conn->prepare("INSERT INTO tb_kelas (id_kelas, nama_kelas) VALUES (?, ?) ON DUPLICATE KEY UPDATE nama_kelas = VALUES(nama_kelas)");
    $stQK  = $conn->prepare("INSERT IGNORE INTO evaluasi_quiz_kelas (id_quiz, id_kelas) VALUES (?, ?)");
    foreach (($examApiBody['kelas_rows'] ?? []) as $kr) {
        $kid = (int)($kr['id_kelas'] ?? 0);
        $knm = (string)($kr['nama_kelas'] ?? '');
        if ($kid <= 0) continue;
        $stKls->bind_param('is', $kid, $knm);
        $stKls->execute();
        $stQK->bind_param('ii', $id_quiz, $kid);
        $stQK->execute();
    }
    $stKls->close();
    $stQK->close();

    // 8. Upsert tb_siswa peserta
    $siswaSaved = 0;
    $stSw = $conn->prepare("
        INSERT INTO tb_siswa (id_siswa, id_kelas, nis, nama_siswa)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE id_kelas = VALUES(id_kelas), nis = VALUES(nis), nama_siswa = VALUES(nama_siswa)
    ");
    foreach (($examApiBody['siswa_rows'] ?? []) as $sr) {
        $swId  = (int)($sr['id_siswa'] ?? 0);
        $swKls = (int)($sr['id_kelas'] ?? 0);
        $swNis = (string)($sr['nis'] ?? '');
        $swNm  = (string)($sr['nama_siswa'] ?? '');
        if ($swId <= 0) continue;
        $stSw->bind_param('iiss', $swId, $swKls, $swNis, $swNm);
        $stSw->execute();
        $siswaSaved++;
    }
    $stSw->close();

    $conn->commit();
    exam_api_out([
        'ok'          => true,
        'id_quiz'     => $id_quiz,
        'soal_saved'  => $soalSaved,
        'siswa_saved' => $siswaSaved,
        'img_saved'   => $savedImgs,
        'message'     => "Quiz #{$id_quiz} berhasil disinkronkan ke VPS ({$soalSaved} soal, {$siswaSaved} siswa, {$savedImgs} gambar).",
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    exam_api_out(['ok' => false, 'message' => 'Gagal menyimpan quiz di VPS: ' . $e->getMessage()], 500);
}
