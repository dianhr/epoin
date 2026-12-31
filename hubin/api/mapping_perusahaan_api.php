<?php
/**
 * SPA Modular JSON API untuk Mapping Perusahaan & Mapping Guru Pembimbing (Hubin)
 * Alur:
 *   1. Update data perusahaan (perusahaan.php)
 *   2. Mapping siswa ke perusahaan (checklist cepat, urut absensi terbaik, tanpa wajib guru pembimbing)
 *   3. Mapping guru pembimbing (checklist cepat khusus siswa yang SUDAH memiliki perusahaan PKL)
 */
date_default_timezone_set('Asia/Jakarta');
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../_auth.php';

if (!hubin_has_access()) {
    http_response_code(401);
    echo json_encode(['status' => 'unauthorized', 'message' => 'Sesi login berakhir atau tidak memiliki akses Hubin.']);
    exit;
}

function mp_match_tingkat_kelas(string $nama_kelas, string $tingkat): bool
{
    if ($tingkat === 'ALL' || $tingkat === '') return true;
    $clean = trim($nama_kelas);
    if ($clean !== '' && preg_match('/^(?:kelas\s+)?(XII|XI|X|12|11|10)(?:[\s\-_\.\/]|(?![IVX\d])|$)/i', $clean, $mt)) {
        $tg = strtoupper($mt[1]);
        if ($tg === '10') $tg = 'X';
        elseif ($tg === '11') $tg = 'XI';
        elseif ($tg === '12') $tg = 'XII';
        return ($tg === $tingkat);
    }
    return false;
}

function mp_id_guru_is_nullable(mysqli $conn): bool
{
    static $nullable = null;
    if ($nullable !== null) return $nullable;
    $nullable = false;
    if ($colG = @$conn->query("SHOW COLUMNS FROM data_pkl LIKE 'id_guru'")) {
        if ($row = $colG->fetch_assoc()) {
            $nullable = (strtoupper((string)($row['Null'] ?? '')) === 'YES');
        }
        $colG->free();
    }
    return $nullable;
}

$action = trim((string)($_REQUEST['action'] ?? 'init'));

// =========================================================================
// 1. INIT: Daftar Perusahaan, Jurusan, Kelas, dan Guru Pembimbing
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'init') {
    $companies = [];
    if ($rc = @$conn->query("
        SELECT p.id_perusahaan, p.nama_perusahaan, p.alamat,
               COUNT(DISTINCT dp.id_siswa) AS jml_siswa
        FROM perusahaan p
        LEFT JOIN data_pkl dp ON dp.id_perusahaan = p.id_perusahaan
        GROUP BY p.id_perusahaan, p.nama_perusahaan, p.alamat
        ORDER BY p.nama_perusahaan ASC
    ")) {
        while ($row = $rc->fetch_assoc()) {
            $companies[] = [
                'id_perusahaan'   => (int)$row['id_perusahaan'],
                'nama_perusahaan' => (string)($row['nama_perusahaan'] ?? ''),
                'alamat'          => (string)($row['alamat'] ?? ''),
                'jml_siswa'       => (int)($row['jml_siswa'] ?? 0),
            ];
        }
    }

    $jurusan = [];
    if ($rj = @$conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan ASC")) {
        while ($row = $rj->fetch_assoc()) {
            $jurusan[] = [
                'id_jurusan'   => (int)$row['id_jurusan'],
                'nama_jurusan' => (string)$row['nama_jurusan'],
            ];
        }
    }

    $kelas = [];
    if ($rk = @$conn->query("SELECT id_kelas, nama_kelas, id_jurusan FROM tb_kelas ORDER BY nama_kelas ASC")) {
        while ($row = $rk->fetch_assoc()) {
            $kelas[] = [
                'id_kelas'   => (int)$row['id_kelas'],
                'nama_kelas' => (string)$row['nama_kelas'],
                'id_jurusan' => (int)($row['id_jurusan'] ?? 0),
            ];
        }
    }

    $guru = [];
    if ($rg = @$conn->query("
        SELECT g.id_guru, g.nama_guru, g.nip,
               COUNT(DISTINCT CASE WHEN dp.id_perusahaan IS NOT NULL AND dp.id_perusahaan > 0 THEN dp.id_siswa END) AS jml_bimbingan
        FROM guru g
        LEFT JOIN data_pkl dp ON dp.id_guru = g.id_guru
        GROUP BY g.id_guru, g.nama_guru, g.nip
        ORDER BY g.nama_guru ASC
    ")) {
        while ($row = $rg->fetch_assoc()) {
            $guru[] = [
                'id_guru'       => (int)$row['id_guru'],
                'nama_guru'     => (string)$row['nama_guru'],
                'nip'           => (string)($row['nip'] ?? ''),
                'jml_bimbingan' => (int)($row['jml_bimbingan'] ?? 0),
            ];
        }
    }

    $default_start = date('n') >= 7 ? (date('Y') . '-07-01') : (date('Y') . '-01-01');
    $default_end   = date('Y-m-d');

    echo json_encode([
        'status'        => 'success',
        'companies'     => $companies,
        'jurusan'       => $jurusan,
        'kelas'         => $kelas,
        'guru'          => $guru,
        'default_start' => $default_start,
        'default_end'   => $default_end,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// =========================================================================
// 2. LOAD COMPANY: Detail Perusahaan + Daftar Siswa Terurut Absensi Terbaik
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'load_company') {
    $id_perusahaan = (int)($_GET['id_perusahaan'] ?? 0);
    if ($id_perusahaan <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID perusahaan tidak valid.']);
        exit;
    }

    $company = null;
    if ($stC = $conn->prepare("SELECT id_perusahaan, nama_perusahaan, alamat FROM perusahaan WHERE id_perusahaan = ? LIMIT 1")) {
        $stC->bind_param('i', $id_perusahaan);
        if ($stC->execute()) {
            $company = $stC->get_result()->fetch_assoc() ?: null;
        }
        $stC->close();
    }
    if (!$company) {
        echo json_encode(['status' => 'error', 'message' => 'Data perusahaan tidak ditemukan.']);
        exit;
    }

    $defaults = [
        'mulai'               => date('Y-m-d'),
        'akhir'               => date('Y-m-d', strtotime('+6 months')),
        'pembimbing_industri' => '',
    ];
    if ($stDef = @$conn->prepare("
        SELECT mulai, akhir, pembimbing_industri
        FROM data_pkl
        WHERE id_perusahaan = ?
        ORDER BY id_pkl DESC
        LIMIT 1
    ")) {
        $stDef->bind_param('i', $id_perusahaan);
        if ($stDef->execute() && ($rd = $stDef->get_result()->fetch_assoc())) {
            if (!empty($rd['mulai']) && $rd['mulai'] !== '0000-00-00') $defaults['mulai'] = (string)$rd['mulai'];
            if (!empty($rd['akhir']) && $rd['akhir'] !== '0000-00-00') $defaults['akhir'] = (string)$rd['akhir'];
            if (!empty($rd['pembimbing_industri'])) $defaults['pembimbing_industri'] = (string)$rd['pembimbing_industri'];
        }
        $stDef->close();
    }

    $default_start = date('n') >= 7 ? (date('Y') . '-07-01') : (date('Y') . '-01-01');
    $default_end   = date('Y-m-d');
    $tgl_mulai     = isset($_GET['tgl_mulai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_mulai']) ? $_GET['tgl_mulai'] : $default_start;
    $tgl_selesai   = isset($_GET['tgl_selesai']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tgl_selesai']) ? $_GET['tgl_selesai'] : $default_end;
    if ($tgl_mulai > $tgl_selesai) {
        $tmp = $tgl_mulai; $tgl_mulai = $tgl_selesai; $tgl_selesai = $tmp;
    }

    $tingkat     = strtoupper(trim((string)($_GET['tingkat'] ?? 'XII')));
    if (!in_array($tingkat, ['X', 'XI', 'XII', 'ALL'], true)) $tingkat = 'XII';
    $id_jurusan  = (int)($_GET['id_jurusan'] ?? 0);
    $id_kelas    = (int)($_GET['id_kelas'] ?? 0);
    $hanya_belum = (($_GET['hanya_belum'] ?? '0') === '1');

    $pkl_map = [];
    if ($rPm = @$conn->query("
        SELECT dp.id_siswa, dp.id_perusahaan, p.nama_perusahaan
        FROM data_pkl dp
        LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan
        ORDER BY dp.id_pkl ASC
    ")) {
        while ($rp = $rPm->fetch_assoc()) {
            $pkl_map[(int)$rp['id_siswa']] = [
                'id_perusahaan'   => (int)$rp['id_perusahaan'],
                'nama_perusahaan' => (string)($rp['nama_perusahaan'] ?? ''),
            ];
        }
    }

    $valid_kelas_ids = [];
    $sqlK = "SELECT id_kelas, nama_kelas, id_jurusan FROM tb_kelas"
        . ($id_jurusan > 0 ? " WHERE id_jurusan = " . $id_jurusan : "");
    if ($rK = @$conn->query($sqlK)) {
        while ($rk = $rK->fetch_assoc()) {
            if (mp_match_tingkat_kelas((string)$rk['nama_kelas'], $tingkat)) {
                $valid_kelas_ids[(int)$rk['id_kelas']] = true;
            }
        }
    }

    $mapped_here_ids = [];
    foreach ($pkl_map as $sid => $info) {
        if ($info['id_perusahaan'] === $id_perusahaan) {
            $mapped_here_ids[] = (int)$sid;
        }
    }

    $where_parts = [];
    if ($id_kelas > 0) {
        $where_parts[] = "s.id_kelas = " . $id_kelas;
    } elseif ($id_jurusan > 0 || $tingkat !== 'ALL') {
        $kIds = array_keys($valid_kelas_ids);
        if (!empty($kIds)) {
            $where_parts[] = "s.id_kelas IN (" . implode(',', array_map('intval', $kIds)) . ")";
        } else {
            $where_parts[] = "1 = 0";
        }
    }

    $whereSql = '';
    if (!empty($where_parts)) {
        $condFilter = '(' . implode(' AND ', $where_parts) . ')';
        if (!empty($mapped_here_ids)) {
            $inMapped = implode(',', $mapped_here_ids);
            $whereSql = "WHERE ({$condFilter} OR s.id_siswa IN ({$inMapped}))";
        } else {
            $whereSql = "WHERE {$condFilter}";
        }
    }

    $sqlSiswa = "
        SELECT
            s.id_siswa, s.nis, s.nama_siswa,
            k.id_kelas, k.nama_kelas, j.nama_jurusan,
            COALESCE(ab.hadir, 0) AS hadir,
            COALESCE(ab.sakit, 0) AS sakit,
            COALESCE(ab.izin, 0)  AS izin,
            COALESCE(ab.alfa, 0)  AS alfa
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
        LEFT JOIN (
            SELECT id_siswa,
                   SUM(CASE WHEN LOWER(TRIM(status)) IN ('h','hadir') THEN 1 ELSE 0 END) AS hadir,
                   SUM(CASE WHEN LOWER(TRIM(status)) IN ('s','sakit') THEN 1 ELSE 0 END) AS sakit,
                   SUM(CASE WHEN LOWER(TRIM(status)) IN ('i','izin')  THEN 1 ELSE 0 END) AS izin,
                   SUM(CASE WHEN LOWER(TRIM(status)) IN ('a','alfa','alpa','alpha') THEN 1 ELSE 0 END) AS alfa
            FROM absensi
            WHERE tanggal BETWEEN ? AND ?
            GROUP BY id_siswa
        ) ab ON ab.id_siswa = s.id_siswa
        {$whereSql}
    ";

    $students = [];
    if ($stS = $conn->prepare($sqlSiswa)) {
        $stS->bind_param('ss', $tgl_mulai, $tgl_selesai);
        if ($stS->execute()) {
            $resS = $stS->get_result();
            while ($r = $resS->fetch_assoc()) {
                $sid = (int)$r['id_siswa'];
                $pklInfo = $pkl_map[$sid] ?? null;
                $isMappedHere  = ($pklInfo !== null && $pklInfo['id_perusahaan'] === $id_perusahaan);
                $isMappedOther = ($pklInfo !== null && $pklInfo['id_perusahaan'] > 0 && $pklInfo['id_perusahaan'] !== $id_perusahaan);

                if ($hanya_belum && $isMappedOther) {
                    continue;
                }

                $h   = (int)$r['hadir'];
                $sk  = (int)$r['sakit'];
                $iz  = (int)$r['izin'];
                $al  = (int)$r['alfa'];
                $tot = $h + $sk + $iz + $al;
                $indeks = $tot > 0 ? round(($h / $tot) * 100, 1) : -1.0;

                if ($tot === 0) {
                    $kat_lbl = 'Belum Data';
                    $kat_cls = 'bg-secondary-subtle text-secondary';
                } elseif ($indeks >= 95 && $al === 0) {
                    $kat_lbl = 'Sangat Baik';
                    $kat_cls = 'bg-success';
                } elseif ($indeks >= 85 && $al <= 2) {
                    $kat_lbl = 'Baik';
                    $kat_cls = 'bg-primary';
                } elseif ($indeks >= 75) {
                    $kat_lbl = 'Cukup';
                    $kat_cls = 'bg-warning text-dark';
                } else {
                    $kat_lbl = 'Pembinaan';
                    $kat_cls = 'bg-danger';
                }

                $students[] = [
                    'id_siswa'        => $sid,
                    'nis'             => (string)($r['nis'] ?? ''),
                    'nama_siswa'      => (string)($r['nama_siswa'] ?? ''),
                    'nama_kelas'      => (string)($r['nama_kelas'] ?? '-'),
                    'nama_jurusan'    => (string)($r['nama_jurusan'] ?? '-'),
                    'hadir'           => $h,
                    'sakit'           => $sk,
                    'izin'            => $iz,
                    'alfa'            => $al,
                    'total_absen'     => $tot,
                    'indeks'          => $tot > 0 ? $indeks : null,
                    '_sort_indeks'    => $indeks,
                    'kat_label'       => $kat_lbl,
                    'kat_class'       => $kat_cls,
                    'is_mapped_here'  => $isMappedHere,
                    'is_mapped_other' => $isMappedOther,
                    'other_company'   => $isMappedOther ? (string)$pklInfo['nama_perusahaan'] : '',
                ];
            }
        }
        $stS->close();
    }

    // Urutkan dari absensi paling baik (Indeks DESC -> Alfa ASC -> Hadir DESC -> Nama ASC)
    usort($students, static function (array $a, array $b): int {
        if ($a['_sort_indeks'] !== $b['_sort_indeks']) {
            return $b['_sort_indeks'] <=> $a['_sort_indeks'];
        }
        if ($a['alfa'] !== $b['alfa']) {
            return $a['alfa'] <=> $b['alfa'];
        }
        if ($a['hadir'] !== $b['hadir']) {
            return $b['hadir'] <=> $a['hadir'];
        }
        return strcasecmp($a['nama_siswa'], $b['nama_siswa']);
    });

    foreach ($students as &$stItem) {
        unset($stItem['_sort_indeks']);
    }
    unset($stItem);

    echo json_encode([
        'status'     => 'success',
        'company'    => [
            'id_perusahaan'   => (int)$company['id_perusahaan'],
            'nama_perusahaan' => (string)$company['nama_perusahaan'],
            'alamat'          => (string)($company['alamat'] ?? ''),
            'mapped_count'    => count($mapped_here_ids),
        ],
        'defaults'   => $defaults,
        'mapped_ids' => $mapped_here_ids,
        'students'   => $students,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// =========================================================================
// 3. SAVE MAPPING PERUSAHAAN (POST): Tanpa Wajib Guru Pembimbing
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_mapping') {
    $id_perusahaan       = (int)($_POST['id_perusahaan'] ?? 0);
    $mulai               = trim((string)($_POST['mulai'] ?? ''));
    $akhir               = trim((string)($_POST['akhir'] ?? ''));
    $pembimbing_industri = trim((string)($_POST['pembimbing_industri'] ?? ''));

    $rawSiswaIds = $_POST['siswa_ids'] ?? [];
    $rawUnmapIds = $_POST['unmapped_ids'] ?? [];
    if (!is_array($rawSiswaIds)) $rawSiswaIds = [];
    if (!is_array($rawUnmapIds)) $rawUnmapIds = [];

    $siswa_ids = array_values(array_unique(array_filter(array_map('intval', $rawSiswaIds), static function ($v) { return $v > 0; })));
    $unmap_ids = array_values(array_unique(array_filter(array_map('intval', $rawUnmapIds), static function ($v) { return $v > 0; })));
    $unmap_ids = array_values(array_diff($unmap_ids, $siswa_ids));

    if ($id_perusahaan <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Perusahaan belum dipilih.']);
        exit;
    }
    if (!empty($siswa_ids)) {
        if ($mulai === '' || $akhir === '') {
            echo json_encode(['status' => 'error', 'message' => 'Tanggal mulai dan tanggal akhir PKL wajib diisi.']);
            exit;
        }
        if ($mulai > $akhir) {
            echo json_encode(['status' => 'error', 'message' => 'Tanggal mulai tidak boleh lebih besar dari tanggal akhir PKL.']);
            exit;
        }
    }

    $guruNullable = mp_id_guru_is_nullable($conn);
    $inserted = 0;
    $updated  = 0;
    $removed  = 0;

    $conn->begin_transaction();
    try {
        if (!empty($siswa_ids)) {
            $stCheck = $conn->prepare("SELECT id_pkl FROM data_pkl WHERE id_siswa = ? LIMIT 1");
            // Update mempertahankan id_guru yang sudah ada (jika sebelumnya sudah dimapping ke guru)
            $stUpd = $conn->prepare("UPDATE data_pkl SET id_perusahaan = ?, mulai = ?, akhir = ?, pembimbing_industri = ? WHERE id_siswa = ?");
            $sqlIns = $guruNullable
                ? "INSERT INTO data_pkl (id_siswa, id_perusahaan, id_guru, mulai, akhir, pembimbing_industri) VALUES (?, ?, NULL, ?, ?, ?)"
                : "INSERT INTO data_pkl (id_siswa, id_perusahaan, id_guru, mulai, akhir, pembimbing_industri) VALUES (?, ?, 0, ?, ?, ?)";
            $stIns = $conn->prepare($sqlIns);

            foreach ($siswa_ids as $sid) {
                $stCheck->bind_param('i', $sid);
                $stCheck->execute();
                $exists = $stCheck->get_result()->num_rows > 0;

                if ($exists) {
                    $stUpd->bind_param('isssi', $id_perusahaan, $mulai, $akhir, $pembimbing_industri, $sid);
                    $stUpd->execute();
                    $updated++;
                } else {
                    $stIns->bind_param('iisss', $sid, $id_perusahaan, $mulai, $akhir, $pembimbing_industri);
                    $stIns->execute();
                    $inserted++;
                }
            }
            $stCheck->close();
            $stUpd->close();
            $stIns->close();
        }

        if (!empty($unmap_ids)) {
            $stDel = $conn->prepare("DELETE FROM data_pkl WHERE id_siswa = ? AND id_perusahaan = ?");
            foreach ($unmap_ids as $uid) {
                $stDel->bind_param('ii', $uid, $id_perusahaan);
                $stDel->execute();
                if ($stDel->affected_rows > 0) $removed++;
            }
            $stDel->close();
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan mapping perusahaan: ' . $e->getMessage()]);
        exit;
    }

    $new_count = 0;
    if ($stCnt = $conn->prepare("SELECT COUNT(DISTINCT id_siswa) AS c FROM data_pkl WHERE id_perusahaan = ?")) {
        $stCnt->bind_param('i', $id_perusahaan);
        if ($stCnt->execute()) $new_count = (int)($stCnt->get_result()->fetch_assoc()['c'] ?? 0);
        $stCnt->close();
    }

    $parts = [];
    if ($inserted > 0) $parts[] = "{$inserted} siswa baru ditambahkan";
    if ($updated > 0)  $parts[] = "{$updated} siswa diperbarui";
    if ($removed > 0)  $parts[] = "{$removed} siswa dilepas";
    $summary = !empty($parts) ? implode(', ', $parts) : 'Tidak ada perubahan';

    echo json_encode([
        'status'    => 'success',
        'message'   => 'Mapping siswa ke perusahaan berhasil disimpan (' . $summary . '). Lanjutkan ke Tahap 3 (Mapping Guru Pembimbing).',
        'new_count' => $new_count,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// =========================================================================
// 4. LOAD GURU (TAHAP 3): Hanya Siswa yang SUDAH Punya Perusahaan PKL
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'load_guru') {
    $id_guru = (int)($_GET['id_guru'] ?? 0);
    if ($id_guru <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'ID guru tidak valid.']);
        exit;
    }

    $guru = null;
    if ($stG = $conn->prepare("SELECT id_guru, nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1")) {
        $stG->bind_param('i', $id_guru);
        if ($stG->execute()) $guru = $stG->get_result()->fetch_assoc() ?: null;
        $stG->close();
    }
    if (!$guru) {
        echo json_encode(['status' => 'error', 'message' => 'Data guru tidak ditemukan.']);
        exit;
    }

    $filter_perusahaan = (int)($_GET['id_perusahaan'] ?? 0);
    $filter_kelas      = (int)($_GET['id_kelas'] ?? 0);
    $hanya_belum_guru  = (($_GET['hanya_belum_guru'] ?? '1') === '1');

    // Ambil semua siswa yang SUDAH memiliki perusahaan PKL (dp.id_perusahaan > 0)
    $sql = "
        SELECT
            dp.id_pkl, dp.id_siswa, dp.id_perusahaan, dp.id_guru, dp.mulai, dp.akhir,
            s.nis, s.nama_siswa, k.id_kelas, k.nama_kelas,
            p.nama_perusahaan,
            g.nama_guru AS nama_pembimbing_saat_ini
        FROM data_pkl dp
        INNER JOIN tb_siswa s ON s.id_siswa = dp.id_siswa
        INNER JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN guru g ON g.id_guru = dp.id_guru
        WHERE dp.id_perusahaan IS NOT NULL AND dp.id_perusahaan > 0
        ORDER BY p.nama_perusahaan ASC, k.nama_kelas ASC, s.nama_siswa ASC
    ";

    $assigned_here_ids = [];
    $students = [];
    if ($res = @$conn->query($sql)) {
        while ($r = $res->fetch_assoc()) {
            $sid = (int)$r['id_siswa'];
            $gid = (int)($r['id_guru'] ?? 0);
            $pid = (int)$r['id_perusahaan'];
            $kid = (int)($r['id_kelas'] ?? 0);

            $isHere  = ($gid === $id_guru);
            $isOther = ($gid > 0 && $gid !== $id_guru);
            if ($isHere) {
                $assigned_here_ids[] = $sid;
            }

            // Siswa yang sudah dibimbing guru ini selalu tampil agar terlihat jelas
            if (!$isHere) {
                if ($filter_perusahaan > 0 && $pid !== $filter_perusahaan) continue;
                if ($filter_kelas > 0 && $kid !== $filter_kelas) continue;
                if ($hanya_belum_guru && $isOther) continue;
            }

            $students[] = [
                'id_siswa'           => $sid,
                'nis'                => (string)($r['nis'] ?? ''),
                'nama_siswa'         => (string)($r['nama_siswa'] ?? ''),
                'nama_kelas'         => (string)($r['nama_kelas'] ?? '-'),
                'id_perusahaan'      => $pid,
                'nama_perusahaan'    => (string)($r['nama_perusahaan'] ?? '-'),
                'mulai'              => (string)($r['mulai'] ?? ''),
                'akhir'              => (string)($r['akhir'] ?? ''),
                'is_assigned_here'   => $isHere,
                'is_assigned_other'  => $isOther,
                'other_guru_name'    => $isOther ? (string)($r['nama_pembimbing_saat_ini'] ?: ('Guru #' . $gid)) : '',
            ];
        }
    }

    echo json_encode([
        'status'       => 'success',
        'guru'         => [
            'id_guru'        => (int)$guru['id_guru'],
            'nama_guru'      => (string)$guru['nama_guru'],
            'nip'            => (string)($guru['nip'] ?? ''),
            'assigned_count' => count($assigned_here_ids),
        ],
        'assigned_ids' => $assigned_here_ids,
        'students'     => $students,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// =========================================================================
// 5. SAVE GURU MAPPING (POST): Checklist Siswa Berperusahaan -> Guru Pembimbing
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_guru_mapping') {
    $id_guru = (int)($_POST['id_guru'] ?? 0);
    if ($id_guru <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Guru pembimbing belum dipilih.']);
        exit;
    }

    $rawSiswaIds = $_POST['siswa_ids'] ?? [];
    $rawUnmapIds = $_POST['unmapped_ids'] ?? [];
    if (!is_array($rawSiswaIds)) $rawSiswaIds = [];
    if (!is_array($rawUnmapIds)) $rawUnmapIds = [];

    $siswa_ids = array_values(array_unique(array_filter(array_map('intval', $rawSiswaIds), static function ($v) { return $v > 0; })));
    $unmap_ids = array_values(array_unique(array_filter(array_map('intval', $rawUnmapIds), static function ($v) { return $v > 0; })));
    $unmap_ids = array_values(array_diff($unmap_ids, $siswa_ids));

    $guruNullable = mp_id_guru_is_nullable($conn);
    $assigned = 0;
    $unassigned = 0;

    $conn->begin_transaction();
    try {
        if (!empty($siswa_ids)) {
            $stAss = $conn->prepare("UPDATE data_pkl SET id_guru = ? WHERE id_siswa = ? AND id_perusahaan IS NOT NULL AND id_perusahaan > 0");
            foreach ($siswa_ids as $sid) {
                $stAss->bind_param('ii', $id_guru, $sid);
                $stAss->execute();
                if ($stAss->affected_rows > 0) $assigned++;
            }
            $stAss->close();

            if ($stG = $conn->prepare("UPDATE guru SET is_pembimbing = 1 WHERE id_guru = ?")) {
                $stG->bind_param('i', $id_guru);
                $stG->execute();
                $stG->close();
            }
        }

        if (!empty($unmap_ids)) {
            $sqlClr = $guruNullable
                ? "UPDATE data_pkl SET id_guru = NULL WHERE id_siswa = ? AND id_guru = ?"
                : "UPDATE data_pkl SET id_guru = 0 WHERE id_siswa = ? AND id_guru = ?";
            $stClr = $conn->prepare($sqlClr);
            foreach ($unmap_ids as $uid) {
                $stClr->bind_param('ii', $uid, $id_guru);
                $stClr->execute();
                if ($stClr->affected_rows > 0) $unassigned++;
            }
            $stClr->close();
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan mapping guru pembimbing: ' . $e->getMessage()]);
        exit;
    }

    $new_count = 0;
    if ($stCnt = $conn->prepare("SELECT COUNT(DISTINCT id_siswa) AS c FROM data_pkl WHERE id_guru = ? AND id_perusahaan IS NOT NULL AND id_perusahaan > 0")) {
        $stCnt->bind_param('i', $id_guru);
        if ($stCnt->execute()) $new_count = (int)($stCnt->get_result()->fetch_assoc()['c'] ?? 0);
        $stCnt->close();
    }

    echo json_encode([
        'status'    => 'success',
        'message'   => "Mapping guru pembimbing berhasil disimpan ({$new_count} siswa bimbingan aktif).",
        'new_count' => $new_count,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(400);
echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenal.']);
