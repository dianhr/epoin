<?php
/**
 * Endpoint AJAX untuk menyimpan skor 7 Dimensi ABM ke tb_nilai_abm
 * serta mendaftar PDF ABM terunggah yang belum diekstrak skornya.
 * Kompatibel penuh dengan PHP 7.4 & PHP 8.1+.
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
    if (!$access['can_analytics']) {
        $sendJson(['ok' => false, 'message' => 'Akses ditolak.'], 403);
    }

    $action = trim((string)($_GET['action'] ?? ''));

    // Daftar PDF ABM yang sudah diunggah tetapi belum punya skor di tb_nilai_abm
    if ($action === 'pending_pdfs') {
        $list = [];
        $sql = "
            SELECT h.id AS doc_id, h.id_siswa, COALESCE(h.id_kelas, s.id_kelas) AS id_kelas,
                   h.tahun_ajaran, h.nama_file_asli, s.nama_siswa
            FROM tb_hasil_tka_abm h
            JOIN tb_siswa s ON s.id_siswa = h.id_siswa
            LEFT JOIN tb_nilai_abm a ON a.id_siswa = h.id_siswa
            WHERE h.jenis = 'ABM' AND h.id_siswa IS NOT NULL AND a.id IS NULL
            ORDER BY h.id ASC
        ";
        if ($res = @$conn->query($sql)) {
            while ($r = $res->fetch_assoc()) {
                $list[] = [
                    'doc_id'       => (int)$r['doc_id'],
                    'id_siswa'     => (int)$r['id_siswa'],
                    'id_kelas'     => (int)$r['id_kelas'],
                    'tahun_ajaran' => (string)$r['tahun_ajaran'],
                    'nama_siswa'   => (string)$r['nama_siswa'],
                    'file'         => (string)$r['nama_file_asli'],
                ];
            }
        }
        $sendJson(['ok' => true, 'items' => $list]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $sendJson(['ok' => false, 'message' => 'Metode tidak diizinkan.'], 405);
    }

    $payload = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($payload) || empty($payload['rows']) || !is_array($payload['rows'])) {
        $sendJson(['ok' => false, 'message' => 'Payload skor ABM kosong.']);
    }

    $defaultTa = (date('n') >= 7) ? (date('Y') . '/' . (date('Y') + 1)) : ((date('Y') - 1) . '/' . date('Y'));
    $index = null;

    $sql = "
        INSERT INTO tb_nilai_abm (
            id_siswa, id_kelas, tahun_ajaran,
            klerikal, mekanik, verbal, spasial, kuantitatif, penggunaan_bahasa, penalaran,
            bakat_1, bakat_2, bakat_3, tanggal_tes
        ) VALUES (?, NULLIF(?, 0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            id_kelas          = COALESCE(VALUES(id_kelas), id_kelas),
            klerikal          = VALUES(klerikal),
            mekanik           = VALUES(mekanik),
            verbal            = VALUES(verbal),
            spasial           = VALUES(spasial),
            kuantitatif       = VALUES(kuantitatif),
            penggunaan_bahasa = VALUES(penggunaan_bahasa),
            penalaran         = VALUES(penalaran),
            bakat_1           = VALUES(bakat_1),
            bakat_2           = VALUES(bakat_2),
            bakat_3           = VALUES(bakat_3),
            tanggal_tes       = VALUES(tanggal_tes),
            updated_at        = NOW()
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $sendJson(['ok' => false, 'message' => 'Gagal menyiapkan query: ' . $conn->error]);
    }

    $saved = 0;
    foreach ($payload['rows'] as $row) {
        if (!is_array($row)) continue;
        $idSiswa = (int)($row['id_siswa'] ?? 0);
        $idKelas = (int)($row['id_kelas'] ?? 0);

        if ($idSiswa <= 0 && !empty($row['orig_name'])) {
            if ($index === null) $index = tka_abm_build_student_index($conn);
            $m = tka_abm_match_student((string)$row['orig_name'], $index, 'ABM');
            if ($m) {
                $idSiswa = (int)$m['student']['id_siswa'];
                $idKelas = (int)$m['student']['id_kelas'];
            }
        }
        if ($idSiswa <= 0) continue;

        $ta = trim((string)($row['tahun_ajaran'] ?? $payload['tahun_ajaran'] ?? $defaultTa));
        if ($ta === '') $ta = $defaultTa;

        $kler = (float)($row['klerikal'] ?? 0);
        $mek  = (float)($row['mekanik'] ?? 0);
        $verb = (float)($row['verbal'] ?? 0);
        $spas = (float)($row['spasial'] ?? 0);
        $kuan = (float)($row['kuantitatif'] ?? 0);
        $bhs  = (float)($row['penggunaan_bahasa'] ?? 0);
        $pen  = (float)($row['penalaran'] ?? 0);

        $b1 = substr(trim((string)($row['bakat_1'] ?? '')), 0, 60);
        $b2 = substr(trim((string)($row['bakat_2'] ?? '')), 0, 60);
        $b3 = substr(trim((string)($row['bakat_3'] ?? '')), 0, 60);
        $tgl = substr(trim((string)($row['tanggal_tes'] ?? '')), 0, 60);

        $stmt->bind_param('iisdddddddssss', $idSiswa, $idKelas, $ta, $kler, $mek, $verb, $spas, $kuan, $bhs, $pen, $b1, $b2, $b3, $tgl);
        if ($stmt->execute()) {
            $saved++;
        }
    }
    $stmt->close();

    $sendJson(['ok' => true, 'saved' => $saved, 'message' => "Berhasil menyimpan {$saved} profil skor 7 dimensi ABM."]);
} catch (Throwable $e) {
    $sendJson(['ok' => false, 'message' => 'Error server: ' . $e->getMessage()], 500);
}
