<?php
/**
 * Pelacak User Online ringan berbasis tabel tb_user_online.
 * Aman dipanggil dari koneksi.php, login.php, logout.php, maupun dashboard/admin.php.
 */

if (!function_exists('epoin_ensure_online_table')) {
    function epoin_ensure_online_table(mysqli $conn): bool
    {
        static $ensured = false;
        if ($ensured) return true;
        $ok = @$conn->query("
            CREATE TABLE IF NOT EXISTS tb_user_online (
                session_id VARCHAR(128) NOT NULL PRIMARY KEY,
                id_user INT NOT NULL DEFAULT 0,
                username VARCHAR(100) NOT NULL DEFAULT '',
                nama_user VARCHAR(150) NOT NULL DEFAULT '',
                level VARCHAR(50) NOT NULL DEFAULT '',
                last_page VARCHAR(255) NOT NULL DEFAULT '',
                ip_address VARCHAR(64) NOT NULL DEFAULT '',
                last_activity DATETIME NOT NULL,
                KEY idx_last_activity (last_activity),
                KEY idx_id_user (id_user)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        if ($ok) $ensured = true;
        return (bool)$ok;
    }
}

if (!function_exists('epoin_touch_online_user')) {
    function epoin_touch_online_user(mysqli $conn, bool $force = false): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return;
        $idUser   = (int)($_SESSION['id_user'] ?? 0);
        $username = trim((string)($_SESSION['username'] ?? ''));
        $level    = strtolower(trim((string)($_SESSION['level'] ?? '')));
        if ($idUser <= 0 && $username === '') return;

        $nowTs = time();
        $lastTouch = (int)($_SESSION['_last_online_touch'] ?? 0);
        if (!$force && ($nowTs - $lastTouch) < 20) {
            return;
        }
        $_SESSION['_last_online_touch'] = $nowTs;

        if (!epoin_ensure_online_table($conn)) return;

        $sid      = session_id();
        $namaUser = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['nama_siswa'] ?? $username)));
        $page     = substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 250);
        $ip       = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);

        if ($st = @$conn->prepare("
            INSERT INTO tb_user_online (session_id, id_user, username, nama_user, level, last_page, ip_address, last_activity)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                id_user = VALUES(id_user),
                username = VALUES(username),
                nama_user = VALUES(nama_user),
                level = VALUES(level),
                last_page = VALUES(last_page),
                ip_address = VALUES(ip_address),
                last_activity = NOW()
        ")) {
            $st->bind_param('sisssss', $sid, $idUser, $username, $namaUser, $level, $page, $ip);
            @$st->execute();
            $st->close();
        }

        // Bersihkan sesi tidak aktif (> 10 menit) secara berkala (1 dari 10 request atau saat force)
        if ($force || ($nowTs % 10 === 0)) {
            @$conn->query("DELETE FROM tb_user_online WHERE last_activity < DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
        }
    }
}

if (!function_exists('epoin_remove_online_user')) {
    function epoin_remove_online_user(mysqli $conn): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return;
        $sid = session_id();
        if ($sid === '') return;
        if (!epoin_ensure_online_table($conn)) return;
        if ($st = @$conn->prepare("DELETE FROM tb_user_online WHERE session_id = ?")) {
            $st->bind_param('s', $sid);
            @$st->execute();
            $st->close();
        }
    }
}

if (!function_exists('epoin_get_online_summary')) {
    function epoin_get_online_summary(mysqli $conn, int $windowMinutes = 5): array
    {
        $summary = [
            'total'   => 0,
            'by_role' => [],
            'users'   => [],
            'window'  => $windowMinutes,
            'checked' => date('H:i:s'),
        ];
        if (!epoin_ensure_online_table($conn)) return $summary;

        $win = max(1, min(60, $windowMinutes));
        // Bersihkan sesi kadaluarsa > 15 menit
        @$conn->query("DELETE FROM tb_user_online WHERE last_activity < DATE_SUB(NOW(), INTERVAL 15 MINUTE)");

        // Hitung user unik berdasarkan id_user/username yang aktif dalam $win menit terakhir
        $sql = "
            SELECT session_id, id_user, username, nama_user, level, last_page, ip_address, last_activity
            FROM tb_user_online
            WHERE last_activity >= DATE_SUB(NOW(), INTERVAL $win MINUTE)
            ORDER BY last_activity DESC
        ";
        $seen = [];
        if ($res = @$conn->query($sql)) {
            while ($row = $res->fetch_assoc()) {
                $uniqKey = ((int)$row['id_user'] > 0)
                    ? ('u_' . (int)$row['id_user'])
                    : ('s_' . $row['session_id']);
                if (isset($seen[$uniqKey])) continue;
                $seen[$uniqKey] = true;

                $lvl = strtolower(trim((string)($row['level'] ?? 'user'))) ?: 'user';
                if (!isset($summary['by_role'][$lvl])) {
                    $summary['by_role'][$lvl] = 0;
                }
                $summary['by_role'][$lvl]++;
                $summary['users'][] = [
                    'id_user'       => (int)$row['id_user'],
                    'username'      => $row['username'],
                    'nama_user'     => $row['nama_user'] ?: $row['username'],
                    'level'         => $lvl,
                    'last_page'     => $row['last_page'],
                    'ip_address'    => $row['ip_address'],
                    'last_activity' => date('H:i:s', strtotime($row['last_activity'])),
                ];
            }
        }
        arsort($summary['by_role']);
        $summary['total'] = count($summary['users']);
        return $summary;
    }
}
