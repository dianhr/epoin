<?php
session_start();
include '../../config/koneksi.php';
include __DIR__ . '/_init.php';

header('Content-Type: application/json; charset=utf-8');

if (!kurikulum_is_authorized()) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Khusus Wakasek Kurikulum atau Admin.']);
    exit;
}

kurikulum_ensure_tables($conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Metode permintaan tidak valid.']);
    exit;
}

$action = $_POST['action'] ?? 'generate';
$tahun_ajaran = trim((string)($_POST['tahun_ajaran'] ?? kurikulum_get_tahun_aktif($conn)));
$semester = (int)($_POST['semester'] ?? 1);
if (!in_array($semester, [1, 2], true)) $semester = 1;
$target_kelas = (int)($_POST['target_kelas'] ?? 0);

if ($action === 'reset') {
    if ($target_kelas > 0) {
        $st = $conn->prepare("DELETE FROM kurikulum_jadwal WHERE tahun_ajaran = ? AND semester = ? AND id_kelas = ?");
        $st->bind_param('sii', $tahun_ajaran, $semester, $target_kelas);
    } else {
        $st = $conn->prepare("DELETE FROM kurikulum_jadwal WHERE tahun_ajaran = ? AND semester = ?");
        $st->bind_param('si', $tahun_ajaran, $semester);
    }
    if ($st && $st->execute()) {
        $deleted = $st->affected_rows;
        $st->close();
        echo json_encode(['status' => 'success', 'message' => "Jadwal berhasil direset ($deleted slot dihapus)."]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal mereset jadwal.']);
    }
    exit;
}

// Parameter generator
$allowed_days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$hari_input = isset($_POST['hari_aktif']) && is_array($_POST['hari_aktif']) ? $_POST['hari_aktif'] : ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];
$hari_aktif = array_values(array_intersect($allowed_days, $hari_input));
if (empty($hari_aktif)) {
    $hari_aktif = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];
}

$jam_per_hari = max(4, min(14, (int)($_POST['jam_per_hari'] ?? 10)));
$jam_jumat = max(2, min($jam_per_hari, (int)($_POST['jam_jumat'] ?? 6)));

$max_jam_hari = [];
foreach ($hari_aktif as $h) {
    $max_jam_hari[$h] = ($h === 'Jumat') ? $jam_jumat : $jam_per_hari;
}

// Ambil data mapping pengampu (guru_mapel_kelas) + JP/minggu
$sql_assign = "
    SELECT gmk.id_guru, gmk.id_kelas, gmk.id_mapel,
           g.nama_guru, k.nama_kelas, m.nama_mapel,
           COALESCE(kmj.jp_per_minggu, 2) AS jp_per_minggu
    FROM guru_mapel_kelas gmk
    INNER JOIN guru g ON g.id_guru = gmk.id_guru
    INNER JOIN tb_kelas k ON k.id_kelas = gmk.id_kelas
    INNER JOIN mapel m ON m.id_mapel = gmk.id_mapel
    LEFT JOIN kurikulum_mapel_jp kmj ON kmj.id_mapel = gmk.id_mapel
";
if ($target_kelas > 0) {
    $sql_assign .= " WHERE gmk.id_kelas = " . (int)$target_kelas;
}
$sql_assign .= " ORDER BY k.nama_kelas ASC, m.nama_mapel ASC";

$assignments = [];
$res_a = $conn->query($sql_assign);
if ($res_a) {
    $seen_pair = [];
    while ($r = $res_a->fetch_assoc()) {
        $pair_key = $r['id_kelas'] . '_' . $r['id_mapel'];
        if (isset($seen_pair[$pair_key])) {
            continue; // Hindari duplikasi mapel di kelas yang sama
        }
        $seen_pair[$pair_key] = true;
        $assignments[] = [
            'id_guru' => (int)$r['id_guru'],
            'id_kelas' => (int)$r['id_kelas'],
            'id_mapel' => (int)$r['id_mapel'],
            'nama_guru' => $r['nama_guru'],
            'nama_kelas' => $r['nama_kelas'],
            'nama_mapel' => $r['nama_mapel'],
            'jp' => max(1, min(12, (int)$r['jp_per_minggu'])),
        ];
    }
}

if (empty($assignments)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Belum ada data Mapping Pengampu (Guru - Mapel - Kelas). Silakan isi Tab Mapping Pengampu terlebih dahulu.'
    ]);
    exit;
}

// Jika hanya generate 1 kelas, kunci slot guru yang sudah dipakai di kelas lain
$base_guru_busy = [];
if ($target_kelas > 0) {
    $st_ex = $conn->prepare("
        SELECT hari, jam_ke, id_guru
        FROM kurikulum_jadwal
        WHERE tahun_ajaran = ? AND semester = ? AND id_kelas != ?
    ");
    if ($st_ex) {
        $st_ex->bind_param('sii', $tahun_ajaran, $semester, $target_kelas);
        $st_ex->execute();
        $res_ex = $st_ex->get_result();
        while ($ex = $res_ex->fetch_assoc()) {
            $base_guru_busy[$ex['hari']][(int)$ex['jam_ke']][(int)$ex['id_guru']] = true;
        }
        $st_ex->close();
    }
}

// Hitung beban JP per guru & pecah menjadi blok (2 JP + sisa 1 JP)
$guru_load = [];
$blocks_template = [];
foreach ($assignments as $a) {
    $gid = $a['id_guru'];
    $guru_load[$gid] = ($guru_load[$gid] ?? 0) + $a['jp'];

    $rem = $a['jp'];
    while ($rem > 0) {
        $len = ($rem >= 2) ? 2 : 1;
        $blocks_template[] = [
            'id_guru' => $a['id_guru'],
            'id_kelas' => $a['id_kelas'],
            'id_mapel' => $a['id_mapel'],
            'nama_guru' => $a['nama_guru'],
            'nama_kelas' => $a['nama_kelas'],
            'nama_mapel' => $a['nama_mapel'],
            'len' => $len,
        ];
        $rem -= $len;
    }
}

// Jalankan hingga 6 percobaan randomized-greedy untuk hasil optimal bebas bentrok
$best_placed = [];
$best_unplaced = null;

for ($attempt = 0; $attempt < 6; $attempt++) {
    $blocks = $blocks_template;
    // Tambahkan sedikit variasi acak antar percobaan untuk tie-breaking
    foreach ($blocks as &$b) {
        $b['_rand'] = mt_rand(1, 1000);
        $b['_load'] = $guru_load[$b['id_guru']] ?? 0;
    }
    unset($b);

    usort($blocks, function ($x, $y) {
        if ($x['_load'] !== $y['_load']) return $y['_load'] <=> $x['_load'];
        if ($x['len'] !== $y['len']) return $y['len'] <=> $x['len'];
        return $x['_rand'] <=> $y['_rand'];
    });

    $guru_busy = $base_guru_busy;
    $kelas_busy = [];
    $kelas_mapel_hari = [];
    $kelas_day_count = [];
    $placed = [];
    $unplaced = [];

    $try_place = function ($blk, $len) use (&$guru_busy, &$kelas_busy, &$kelas_mapel_hari, &$kelas_day_count, &$placed, $hari_aktif, $max_jam_hari) {
        $gid = $blk['id_guru'];
        $kid = $blk['id_kelas'];
        $mid = $blk['id_mapel'];

        $best_cand = null;
        $best_score = PHP_INT_MAX;

        foreach ($hari_aktif as $h) {
            $max_j = $max_jam_hari[$h];
            for ($start = 1; $start <= $max_j - $len + 1; $start++) {
                $ok = true;
                for ($k = 0; $k < $len; $k++) {
                    $j = $start + $k;
                    if (!empty($guru_busy[$h][$j][$gid]) || !empty($kelas_busy[$h][$j][$kid])) {
                        $ok = false;
                        break;
                    }
                }
                if (!$ok) continue;

                // Skor penalti: hindari mapel sama di hari sama + seimbangkan beban harian kelas
                $same_day_penalty = !empty($kelas_mapel_hari[$kid][$mid][$h]) ? 50 : 0;
                $day_load = $kelas_day_count[$kid][$h] ?? 0;
                $score = $same_day_penalty + ($day_load * 5) + $start + mt_rand(0, 2);

                if ($score < $best_score) {
                    $best_score = $score;
                    $best_cand = [$h, $start];
                }
            }
        }

        if ($best_cand === null) {
            return false;
        }

        list($chosen_h, $chosen_start) = $best_cand;
        for ($k = 0; $k < $len; $k++) {
            $j = $chosen_start + $k;
            $guru_busy[$chosen_h][$j][$gid] = true;
            $kelas_busy[$chosen_h][$j][$kid] = true;
            $placed[] = [
                'hari' => $chosen_h,
                'jam_ke' => $j,
                'id_kelas' => $kid,
                'id_mapel' => $mid,
                'id_guru' => $gid,
            ];
        }
        $kelas_mapel_hari[$kid][$mid][$chosen_h] = true;
        $kelas_day_count[$kid][$chosen_h] = ($kelas_day_count[$kid][$chosen_h] ?? 0) + $len;
        return true;
    };

    foreach ($blocks as $blk) {
        if ($try_place($blk, $blk['len'])) {
            continue;
        }
        // Fallback: pecah blok 2 JP menjadi 1+1 JP jika tidak ada slot berurutan
        if ($blk['len'] === 2) {
            $p1 = $try_place($blk, 1);
            $p2 = $try_place($blk, 1);
            if ($p1 && $p2) {
                continue;
            }
            $rem_fail = (!$p1 && !$p2) ? 2 : 1;
            $unplaced[] = $blk['nama_kelas'] . ' — ' . $blk['nama_mapel'] . ' (' . $blk['nama_guru'] . ', ' . $rem_fail . ' JP)';
        } else {
            $unplaced[] = $blk['nama_kelas'] . ' — ' . $blk['nama_mapel'] . ' (' . $blk['nama_guru'] . ', 1 JP)';
        }
    }

    if ($best_unplaced === null || count($unplaced) < count($best_unplaced)) {
        $best_placed = $placed;
        $best_unplaced = $unplaced;
        if (count($best_unplaced) === 0) {
            break; // Sempurna: 0 konflik & 0 slot gagal
        }
    }
}

// Simpan hasil jadwal ke database secara transaksional
$conn->begin_transaction();
try {
    if ($target_kelas > 0) {
        $stDel = $conn->prepare("DELETE FROM kurikulum_jadwal WHERE tahun_ajaran = ? AND semester = ? AND id_kelas = ?");
        $stDel->bind_param('sii', $tahun_ajaran, $semester, $target_kelas);
    } else {
        $stDel = $conn->prepare("DELETE FROM kurikulum_jadwal WHERE tahun_ajaran = ? AND semester = ?");
        $stDel->bind_param('si', $tahun_ajaran, $semester);
    }
    $stDel->execute();
    $stDel->close();

    $stIns = $conn->prepare("
        INSERT INTO kurikulum_jadwal (tahun_ajaran, semester, hari, jam_ke, id_kelas, id_mapel, id_guru)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    foreach ($best_placed as $slot) {
        $stIns->bind_param(
            'sisiiii',
            $tahun_ajaran,
            $semester,
            $slot['hari'],
            $slot['jam_ke'],
            $slot['id_kelas'],
            $slot['id_mapel'],
            $slot['id_guru']
        );
        $stIns->execute();
    }
    $stIns->close();
    $conn->commit();

    $unplaced_cnt = count($best_unplaced);
    $msg = $unplaced_cnt === 0
        ? 'Jadwal berhasil di-generate sempurna! ' . count($best_placed) . ' slot JP terpasang dengan 0 bentrok guru maupun kelas.'
        : 'Jadwal selesai di-generate (' . count($best_placed) . ' slot terpasang, 0 bentrok). Terdapat ' . $unplaced_cnt . ' blok yang belum muat karena kapasitas jam/beban guru penuh.';

    echo json_encode([
        'status' => 'success',
        'message' => $msg,
        'placed_slots' => count($best_placed),
        'unplaced_count' => $unplaced_cnt,
        'unplaced_details' => array_slice($best_unplaced, 0, 15),
    ]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan jadwal: ' . $e->getMessage()]);
}
