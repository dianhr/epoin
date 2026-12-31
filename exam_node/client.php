<?php
/**
 * Klien Hybrid Exam Node (digunakan di Server Sekolah / Master)
 * - Resolve URL quiz otomatis (lokal vs VPS ujian)
 * - Push Quiz (paket soal + gambar + peserta) ke VPS
 * - Live Monitoring & Aksi Reset dari VPS
 * - Pull Hasil Nilai dari VPS kembali ke DB E-Poin Sekolah
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../guru/evaluasi/_init.php';

if (!function_exists('exam_node_is_hybrid_active')) {
    function exam_node_is_hybrid_active(mysqli $conn): bool
    {
        $cfg = exam_node_get_config($conn);
        return ($cfg['node_role'] === 'master' && (int)$cfg['hybrid_enabled'] === 1 && $cfg['vps_url'] !== '' && $cfg['api_secret'] !== '');
    }
}

if (!function_exists('exam_node_get_synced_map')) {
    function exam_node_get_synced_map(mysqli $conn): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        exam_node_ensure_tables($conn);
        $cache = ['by_id' => [], 'by_token' => []];
        if ($res = @$conn->query("SELECT * FROM tb_exam_node_sync")) {
            while ($r = $res->fetch_assoc()) {
                $cache['by_id'][(int)$r['id_quiz']] = $r;
                if (!empty($r['share_token'])) {
                    $cache['by_token'][(string)$r['share_token']] = $r;
                }
            }
        }
        return $cache;
    }
}

if (!function_exists('exam_node_resolve_quiz_url')) {
    function exam_node_resolve_quiz_url(mysqli $conn, string $share_token, int $id_quiz = 0, string $local_fallback = ''): string
    {
        $cfg = exam_node_get_config($conn);
        if ($cfg['node_role'] !== 'master' || (int)$cfg['hybrid_enabled'] !== 1 || $cfg['vps_url'] === '') {
            return $local_fallback;
        }

        $useVps = ($cfg['redirect_mode'] === 'all');
        if (!$useVps) {
            $syncMap = exam_node_get_synced_map($conn);
            if ($id_quiz > 0 && isset($syncMap['by_id'][$id_quiz])) {
                $useVps = true;
            } elseif ($share_token !== '' && isset($syncMap['by_token'][$share_token])) {
                $useVps = true;
            }
        }

        if ($useVps) {
            return $cfg['vps_url'] . '/quiz.php?token=' . urlencode($share_token);
        }
        return $local_fallback;
    }
}

if (!function_exists('exam_node_http_request')) {
    function exam_node_http_request(array $cfg, string $endpoint, array $payload = [], string $method = 'POST', int $timeout = 30): array
    {
        $baseUrl = rtrim((string)($cfg['vps_url'] ?? ''), '/');
        $secret  = (string)($cfg['api_secret'] ?? '');
        if ($baseUrl === '' || $secret === '') {
            return ['ok' => false, 'message' => 'URL VPS atau API Secret belum dikonfigurasi.'];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'message' => 'Ekstensi PHP cURL tidak aktif di server ini.'];
        }

        $url  = $baseUrl . '/exam_node/api/' . ltrim($endpoint, '/');
        $ts   = (string)time();
        $body = ($method === 'GET') ? '' : (json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '{}');
        $sig  = hash_hmac('sha256', $ts . '.' . $body, $secret);

        if ($method === 'GET' && !empty($payload)) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($payload);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
                'X-Exam-Node-Key: ' . $secret,
                'X-Exam-Node-Ts: ' . $ts,
                'X-Exam-Node-Sig: ' . $sig,
            ],
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $raw      = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'message' => 'Gagal terhubung ke VPS (' . $curlErr . ')', 'http_code' => $httpCode];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [
                'ok'        => false,
                'message'   => 'Respon VPS bukan JSON valid (HTTP ' . $httpCode . '). Pastikan URL VPS & exam_node/api/ sudah terpasang.',
                'http_code' => $httpCode,
                'raw'       => substr($raw, 0, 200),
            ];
        }
        $decoded['http_code'] = $httpCode;
        return $decoded;
    }
}

if (!function_exists('exam_node_health')) {
    function exam_node_health(mysqli $conn): array
    {
        $cfg = exam_node_get_config($conn);
        return exam_node_http_request($cfg, 'health.php', [], 'GET', 12);
    }
}

if (!function_exists('exam_node_push_quiz')) {
    function exam_node_push_quiz(mysqli $conn, int $id_quiz): array
    {
        exam_node_ensure_tables($conn);
        evaluasi_ensure_tables($conn);
        $cfg = exam_node_get_config($conn);

        $stQ = $conn->prepare("SELECT * FROM evaluasi_quiz WHERE id_quiz = ? LIMIT 1");
        $stQ->bind_param('i', $id_quiz);
        $stQ->execute();
        $quiz = $stQ->get_result()->fetch_assoc();
        $stQ->close();
        if (!$quiz) {
            return ['ok' => false, 'message' => 'Quiz tidak ditemukan di server sekolah.'];
        }

        // Ambil guru pembuat quiz
        $guruRow = null;
        if ($stG = @$conn->prepare("SELECT id_guru, nama_guru FROM guru WHERE id_guru = ? LIMIT 1")) {
            $gid = (int)$quiz['id_guru'];
            $stG->bind_param('i', $gid);
            $stG->execute();
            $guruRow = $stG->get_result()->fetch_assoc();
            $stG->close();
        }

        // Ambil butir soal (mendukung 1 paket maupun campuran multi-paket)
        $soalRowsMap = evaluasi_get_quiz_soal_rows($conn, $id_quiz, (int)$quiz['id_paket']);
        $soalList = array_values($soalRowsMap);
        if (empty($soalList)) {
            return ['ok' => false, 'message' => 'Quiz belum memiliki butir soal untuk dikirim ke VPS.'];
        }

        // Ambil evaluasi_quiz_soal jika mode campuran
        $quizSoalLinks = [];
        if ($stQS = @$conn->prepare("SELECT id_soal, id_paket, urutan FROM evaluasi_quiz_soal WHERE id_quiz = ? ORDER BY urutan ASC, id ASC")) {
            $stQS->bind_param('i', $id_quiz);
            if ($stQS->execute()) {
                $rqs = $stQS->get_result();
                while ($row = $rqs->fetch_assoc()) $quizSoalLinks[] = $row;
            }
            $stQS->close();
        }

        // Kumpulkan semua id_paket yang terlibat
        $paketIds = [(int)$quiz['id_paket']];
        foreach ($soalList as $sl) {
            if (!empty($sl['id_paket'])) $paketIds[] = (int)$sl['id_paket'];
        }
        $paketIds = array_values(array_unique(array_filter($paketIds, static fn($v) => $v > 0)));
        $paketRows = [];
        $mapelIds = [];
        if (!empty($paketIds)) {
            $inP = implode(',', $paketIds);
            if ($rp = @$conn->query("SELECT id_paket, id_mapel, id_guru, nama_paket, deskripsi, semester, status FROM paket_soal WHERE id_paket IN ($inP)")) {
                while ($row = $rp->fetch_assoc()) {
                    $paketRows[] = $row;
                    if (!empty($row['id_mapel'])) $mapelIds[] = (int)$row['id_mapel'];
                }
            }
        }

        $mapelRows = [];
        $mapelIds = array_values(array_unique(array_filter($mapelIds, static fn($v) => $v > 0)));
        if (!empty($mapelIds)) {
            $inM = implode(',', $mapelIds);
            if ($rm = @$conn->query("SELECT id_mapel, nama_mapel FROM mapel WHERE id_mapel IN ($inM)")) {
                while ($row = $rm->fetch_assoc()) $mapelRows[] = $row;
            }
        }

        // Ambil gambar soal (base64, maks 2MB/file agar aman)
        $images = [];
        $imgDir = dirname(__DIR__) . '/assets/uploads/soal/';
        foreach ($soalList as $sl) {
            $fn = trim((string)($sl['gambar'] ?? ''));
            if ($fn === '' || isset($images[$fn])) continue;
            $safeFn = basename($fn);
            $fullPath = $imgDir . $safeFn;
            if (is_file($fullPath) && filesize($fullPath) <= 2 * 1024 * 1024) {
                $bin = @file_get_contents($fullPath);
                if ($bin !== false) {
                    $images[$safeFn] = base64_encode($bin);
                }
            }
        }

        // Ambil daftar kelas tujuan & seluruh siswa di kelas tersebut
        $kelasRows = [];
        $kelasIds = [];
        if ($stK = $conn->prepare("
            SELECT k.id_kelas, k.nama_kelas
            FROM evaluasi_quiz_kelas qk
            JOIN tb_kelas k ON k.id_kelas = qk.id_kelas
            WHERE qk.id_quiz = ?
            ORDER BY k.nama_kelas ASC
        ")) {
            $stK->bind_param('i', $id_quiz);
            $stK->execute();
            $rk = $stK->get_result();
            while ($row = $rk->fetch_assoc()) {
                $kelasRows[] = $row;
                $kelasIds[] = (int)$row['id_kelas'];
            }
            $stK->close();
        }

        $siswaRows = [];
        if (!empty($kelasIds)) {
            $inK = implode(',', $kelasIds);
            if ($rs = @$conn->query("SELECT id_siswa, id_kelas, nis, nama_siswa FROM tb_siswa WHERE id_kelas IN ($inK) ORDER BY nama_siswa ASC")) {
                while ($row = $rs->fetch_assoc()) $siswaRows[] = $row;
            }
        }

        $payload = [
            'quiz'            => $quiz,
            'guru'            => $guruRow,
            'mapel_rows'      => $mapelRows,
            'paket_rows'      => $paketRows,
            'soal_rows'       => $soalList,
            'quiz_soal_links' => $quizSoalLinks,
            'kelas_rows'      => $kelasRows,
            'siswa_rows'      => $siswaRows,
            'images'          => $images,
        ];

        $resp = exam_node_http_request($cfg, 'push_quiz.php', $payload, 'POST', 60);
        if (!empty($resp['ok'])) {
            $nowStr = date('Y-m-d H:i:s');
            $cntSoal = count($soalList);
            $cntSiswa = count($siswaRows);
            $tok = (string)$quiz['share_token'];
            if ($stSync = @$conn->prepare("
                INSERT INTO tb_exam_node_sync (id_quiz, share_token, last_pushed_at, pushed_soal_count, pushed_siswa_count)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    share_token = VALUES(share_token),
                    last_pushed_at = VALUES(last_pushed_at),
                    pushed_soal_count = VALUES(pushed_soal_count),
                    pushed_siswa_count = VALUES(pushed_siswa_count)
            ")) {
                $stSync->bind_param('issii', $id_quiz, $tok, $nowStr, $cntSoal, $cntSiswa);
                $stSync->execute();
                $stSync->close();
            }
        }
        return $resp;
    }
}

if (!function_exists('exam_node_get_monitoring')) {
    function exam_node_get_monitoring(mysqli $conn, int $id_quiz): array
    {
        $cfg = exam_node_get_config($conn);
        return exam_node_http_request($cfg, 'monitoring.php', ['id_quiz' => $id_quiz], 'GET', 15);
    }
}

if (!function_exists('exam_node_send_action')) {
    function exam_node_send_action(mysqli $conn, int $id_quiz, string $act, int $id_siswa = 0): array
    {
        $cfg = exam_node_get_config($conn);
        return exam_node_http_request($cfg, 'action.php', [
            'id_quiz'  => $id_quiz,
            'act'      => $act,
            'id_siswa' => $id_siswa,
        ], 'POST', 15);
    }
}

if (!function_exists('exam_node_pull_results')) {
    function exam_node_pull_results(mysqli $conn, int $id_quiz): array
    {
        exam_node_ensure_tables($conn);
        evaluasi_ensure_tables($conn);
        $cfg = exam_node_get_config($conn);

        $resp = exam_node_http_request($cfg, 'pull_results.php', ['id_quiz' => $id_quiz], 'GET', 45);
        if (empty($resp['ok'])) {
            return $resp;
        }

        $results = $resp['results'] ?? [];
        if (!is_array($results)) $results = [];

        $syncedCount = 0;
        if (!empty($results)) {
            $conn->begin_transaction();
            try {
                $stUp = $conn->prepare("
                    INSERT INTO evaluasi_hasil
                        (id_quiz, id_siswa, id_kelas, nama_siswa, nis, jumlah_benar, jumlah_salah, total_soal, skor_total, skor_maks, nilai, jawaban_json, mulai_at, selesai_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        id_kelas = VALUES(id_kelas),
                        nama_siswa = VALUES(nama_siswa),
                        nis = VALUES(nis),
                        jumlah_benar = VALUES(jumlah_benar),
                        jumlah_salah = VALUES(jumlah_salah),
                        total_soal = VALUES(total_soal),
                        skor_total = VALUES(skor_total),
                        skor_maks = VALUES(skor_maks),
                        nilai = VALUES(nilai),
                        jawaban_json = VALUES(jawaban_json),
                        mulai_at = VALUES(mulai_at),
                        selesai_at = VALUES(selesai_at)
                ");
                foreach ($results as $r) {
                    $qId   = $id_quiz;
                    $sId   = (int)($r['id_siswa'] ?? 0);
                    $kId   = (int)($r['id_kelas'] ?? 0);
                    if ($sId <= 0) continue;
                    $nm    = (string)($r['nama_siswa'] ?? '');
                    $nis   = (string)($r['nis'] ?? '');
                    $bnr   = (int)($r['jumlah_benar'] ?? 0);
                    $slh   = (int)($r['jumlah_salah'] ?? 0);
                    $tot   = (int)($r['total_soal'] ?? 0);
                    $skT   = (float)($r['skor_total'] ?? 0);
                    $skM   = (float)($r['skor_maks'] ?? 0);
                    $nil   = (float)($r['nilai'] ?? 0);
                    $jJson = (string)($r['jawaban_json'] ?? '{}');
                    $mAt   = !empty($r['mulai_at']) ? (string)$r['mulai_at'] : null;
                    $sAt   = !empty($r['selesai_at']) ? (string)$r['selesai_at'] : null;

                    $stUp->bind_param('iiissiiidddsss', $qId, $sId, $kId, $nm, $nis, $bnr, $slh, $tot, $skT, $skM, $nil, $jJson, $mAt, $sAt);
                    $stUp->execute();
                    $syncedCount++;
                }
                $stUp->close();
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                return ['ok' => false, 'message' => 'Gagal menyimpan hasil dari VPS ke database sekolah: ' . $e->getMessage()];
            }
        }

        $nowStr = date('Y-m-d H:i:s');
        if ($stSync = @$conn->prepare("
            INSERT INTO tb_exam_node_sync (id_quiz, last_pulled_at, pulled_hasil_count)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE last_pulled_at = VALUES(last_pulled_at), pulled_hasil_count = VALUES(pulled_hasil_count)
        ")) {
            $stSync->bind_param('isi', $id_quiz, $nowStr, $syncedCount);
            $stSync->execute();
            $stSync->close();
        }

        return [
            'ok'           => true,
            'synced_count' => $syncedCount,
            'message'      => "Berhasil menarik {$syncedCount} hasil ujian dari VPS ke E-Poin sekolah.",
        ];
    }
}
