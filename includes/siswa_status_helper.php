<?php
/**
 * Helper bersama untuk Status Aktif / Tidak Aktif siswa (dikelola TU di dashboard/tu/data_induk.php)
 * dan notifikasi otomatis di halaman-halaman input guru/walas.
 */

if (!function_exists('siswa_status_ensure_columns')) {
    function siswa_status_ensure_columns(mysqli $conn) {
        static $done = false;
        if ($done) return;
        $done = true;

        $chk1 = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'status_aktif'");
        if ($chk1 && $chk1->num_rows === 0) {
            @$conn->query("ALTER TABLE tb_siswa ADD COLUMN status_aktif TINYINT(1) NOT NULL DEFAULT 1");
        }
        $chk2 = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'keterangan_nonaktif'");
        if ($chk2 && $chk2->num_rows === 0) {
            @$conn->query("ALTER TABLE tb_siswa ADD COLUMN keterangan_nonaktif VARCHAR(255) NULL DEFAULT NULL");
        }
    }
}

if (!function_exists('siswa_status_inactive_by_kelas')) {
    /**
     * Ambil peta siswa TIDAK AKTIF pada suatu kelas (id_siswa => ['nama' => ..., 'keterangan' => ...])
     */
    function siswa_status_inactive_by_kelas(mysqli $conn, $id_kelas) {
        $id_kelas = (int)$id_kelas;
        if ($id_kelas <= 0) return [];
        siswa_status_ensure_columns($conn);

        $map = [];
        $st = @$conn->prepare("
            SELECT id_siswa, nama_siswa, COALESCE(keterangan_nonaktif, '') AS keterangan
            FROM tb_siswa
            WHERE id_kelas = ? AND status_aktif = 0
            ORDER BY nama_siswa ASC
        ");
        if ($st) {
            $st->bind_param('i', $id_kelas);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($r = $res->fetch_assoc()) {
                    $map[(int)$r['id_siswa']] = [
                        'nama'       => $r['nama_siswa'],
                        'keterangan' => trim((string)$r['keterangan']),
                    ];
                }
            }
            $st->close();
        }
        return $map;
    }
}

if (!function_exists('siswa_status_badge_html')) {
    function siswa_status_badge_html($keterangan = '') {
        $ket = trim((string)$keterangan);
        $label = 'TIDAK AKTIF' . ($ket !== '' ? ' (' . $ket . ')' : '');
        return '<span class="badge bg-danger text-white rounded-pill ms-1" style="font-size:0.7rem;" title="Status dari Tata Usaha: ' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">'
             . '<i class="bi bi-exclamation-octagon-fill me-1"></i>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
             . '</span>';
    }
}

if (!function_exists('siswa_status_banner_html')) {
    function siswa_status_banner_html(array $inactive_map) {
        if (empty($inactive_map)) return '';
        $items = [];
        foreach ($inactive_map as $info) {
            $nm = htmlspecialchars($info['nama'] ?? '', ENT_QUOTES, 'UTF-8');
            $kt = trim((string)($info['keterangan'] ?? ''));
            $items[] = '<strong>' . $nm . '</strong>' . ($kt !== '' ? ' <em>(' . htmlspecialchars($kt, ENT_QUOTES, 'UTF-8') . ')</em>' : '');
        }
        $cnt = count($inactive_map);
        return '<div class="alert alert-danger border-danger-subtle rounded-3 py-2 px-3 mb-3 small d-flex align-items-start gap-2">'
             . '<span class="fs-5 lh-1">&#9888;&#65039;</span>'
             . '<div><strong>Perhatian (Info Tata Usaha):</strong> Terdapat <strong>' . $cnt . ' siswa berstatus TIDAK AKTIF</strong> di kelas ini: '
             . implode(', ', $items)
             . '. Mohon perhatikan sebelum mengisi nilai atau presensi siswa tersebut.</div>'
             . '</div>';
    }
}
