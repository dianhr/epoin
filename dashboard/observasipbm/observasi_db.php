<?php
/**
 * Helper database fitur Supervisi Guru & Observasi Pembelajaran Mendalam (PM).
 * - obs_ensure_tables() : membuat tabel otomatis bila belum ada (aman dipanggil berulang).
 * - obs_save/get/list/delete : operasi data.
 * Kompatibel PHP 7.4, memakai prepared statement.
 */

const OBS_COUNTS = ['perencanaan' => 16, 'proses' => 48, 'penilaian' => 10, 'pm' => 23];
const OBS_MAX    = ['perencanaan' => 64, 'proses' => 192, 'penilaian' => 40];

function obs_ensure_tables(mysqli $conn): void
{
    $sqlHeader = "CREATE TABLE IF NOT EXISTS `observasi_pbm` (
      `id_observasi`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `sekolah`             VARCHAR(150) NOT NULL DEFAULT '',
      `tahun_pelajaran`     VARCHAR(20)  NOT NULL DEFAULT '',
      `tanggal_observasi`   VARCHAR(100) NOT NULL DEFAULT '',
      `tanggal_sort`        DATE NULL DEFAULT NULL,
      `nama_guru`           VARCHAR(150) NOT NULL DEFAULT '',
      `nip_guru`            VARCHAR(50)  NOT NULL DEFAULT '',
      `kelas_fase_semester` VARCHAR(100) NOT NULL DEFAULT '',
      `mapel`               VARCHAR(150) NOT NULL DEFAULT '',
      `supervisor`          VARCHAR(150) NOT NULL DEFAULT '',
      `nip_supervisor`      VARCHAR(50)  NOT NULL DEFAULT '',
      `kepsek`              VARCHAR(150) NOT NULL DEFAULT '',
      `nip_kepsek`          VARCHAR(50)  NOT NULL DEFAULT '',
      `sp_perencanaan`      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
      `nilai_perencanaan`   DECIMAL(5,2) NOT NULL DEFAULT 0.00,
      `sp_proses`           SMALLINT UNSIGNED NOT NULL DEFAULT 0,
      `nilai_proses`        DECIMAL(5,2) NOT NULL DEFAULT 0.00,
      `sp_penilaian`        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
      `nilai_penilaian`     DECIMAL(5,2) NOT NULL DEFAULT 0.00,
      `nilai_rata`          DECIMAL(5,2) NOT NULL DEFAULT 0.00,
      `predikat`            VARCHAR(2)   NOT NULL DEFAULT '',
      `catatan_umum`        TEXT NULL,
      `tindak_lanjut`       TEXT NULL,
      `jenis`               ENUM('observasi','self_assessment') NOT NULL DEFAULT 'observasi',
      `id_guru`             INT UNSIGNED NULL DEFAULT NULL,
      `created_by`          INT UNSIGNED NULL DEFAULT NULL,
      `created_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at`          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id_observasi`),
      KEY `idx_tp` (`tahun_pelajaran`),
      KEY `idx_guru` (`nip_guru`),
      KEY `idx_id_guru` (`id_guru`),
      KEY `idx_jenis` (`jenis`),
      KEY `idx_tanggal` (`tanggal_sort`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    $sqlDetail = "CREATE TABLE IF NOT EXISTS `observasi_pbm_detail` (
      `id_detail`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `id_observasi` INT UNSIGNED NOT NULL,
      `domain`       ENUM('perencanaan','proses','penilaian','pm') NOT NULL,
      `no_butir`     TINYINT UNSIGNED NOT NULL,
      `skor`         TINYINT UNSIGNED NOT NULL DEFAULT 0,
      `bukti`        TEXT NULL,
      `catatan`      TEXT NULL,
      PRIMARY KEY (`id_detail`),
      UNIQUE KEY `uk_observasi_butir` (`id_observasi`,`domain`,`no_butir`),
      CONSTRAINT `fk_obs_detail_header` FOREIGN KEY (`id_observasi`)
        REFERENCES `observasi_pbm` (`id_observasi`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    foreach ([$sqlHeader, $sqlDetail] as $sql) {
        if (!$conn->query($sql)) {
            throw new RuntimeException('Gagal membuat tabel: ' . $conn->error);
        }
    }

    // Auto-migrasi kolom jenis & id_guru bila tabel sudah dibuat sebelum fitur self-assessment
    $chkJenis = @$conn->query("SHOW COLUMNS FROM `observasi_pbm` LIKE 'jenis'");
    if ($chkJenis instanceof mysqli_result && $chkJenis->num_rows === 0) {
        @$conn->query("ALTER TABLE `observasi_pbm` ADD COLUMN `jenis` ENUM('observasi','self_assessment') NOT NULL DEFAULT 'observasi' AFTER `tindak_lanjut`, ADD KEY `idx_jenis` (`jenis`)");
    }
    $chkGuru = @$conn->query("SHOW COLUMNS FROM `observasi_pbm` LIKE 'id_guru'");
    if ($chkGuru instanceof mysqli_result && $chkGuru->num_rows === 0) {
        @$conn->query("ALTER TABLE `observasi_pbm` ADD COLUMN `id_guru` INT UNSIGNED NULL DEFAULT NULL AFTER `jenis`, ADD KEY `idx_id_guru` (`id_guru`)");
    }

    // Tabel mapping Asesor (Supervisor) <-> Asesi (Guru yang diobservasi)
    $conn->query("CREATE TABLE IF NOT EXISTS `observasi_asesor_mapping` (
      `id_mapping` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `id_asesor`  INT UNSIGNED NOT NULL,
      `id_asesi`   INT UNSIGNED NOT NULL,
      `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id_mapping`),
      UNIQUE KEY `uk_asesor_asesi` (`id_asesor`, `id_asesi`),
      KEY `idx_asesor` (`id_asesor`),
      KEY `idx_asesi` (`id_asesi`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

function obs_predikat(float $nilai): string
{
    if ($nilai >= 86.0) return 'A';
    if ($nilai >= 70.0) return 'B';
    if ($nilai >= 55.0) return 'C';
    return 'D';
}

/** Coba ubah teks "Senin, 23 November 2026" menjadi Y-m-d (null bila gagal). */
function obs_parse_tanggal(string $teks): ?string
{
    $bulan = ['januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6,
              'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12];
    if (preg_match('/(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/', $teks, $m)) {
        $b = $bulan[strtolower($m[2])] ?? 0;
        if ($b && checkdate($b, (int)$m[1], (int)$m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $b, $m[1]);
        }
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($teks), $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return trim($teks);
    }
    return null;
}

function obs_str($v, int $max = 0): string
{
    $s = trim((string)($v ?? ''));
    if ($max > 0 && function_exists('mb_substr')) {
        $s = mb_substr($s, 0, $max, 'UTF-8');
    }
    return $s;
}

/** Simpan (insert/update). Mengembalikan id_observasi. */
function obs_save(mysqli $conn, array $data, ?int $userId, string $jenis = 'observasi', ?int $lockedIdGuru = null): int
{
    $jenis = ($jenis === 'self_assessment') ? 'self_assessment' : 'observasi';
    $id  = isset($data['id']) ? (int)$data['id'] : 0;
    $idn = is_array($data['identity'] ?? null) ? $data['identity'] : [];
    $rek = is_array($data['rekap'] ?? null) ? $data['rekap'] : [];

    // Normalisasi detail
    $detail = [];
    $sp = ['perencanaan' => 0, 'proses' => 0, 'penilaian' => 0];
    foreach (OBS_COUNTS as $domain => $n) {
        $rows = is_array($data[$domain] ?? null) ? array_values($data[$domain]) : [];
        for ($i = 0; $i < $n; $i++) {
            $r = is_array($rows[$i] ?? null) ? $rows[$i] : [];
            if ($domain === 'pm') {
                $skor = 0;
                $bukti = obs_str($r['bukti'] ?? '');
                $cat = obs_str($r['catatan'] ?? '');
            } else {
                $skor = (int)($r['score'] ?? 0);
                if ($skor < 0 || $skor > 4) $skor = 0;
                $bukti = null;
                $cat = obs_str($r['note'] ?? '');
                $sp[$domain] += $skor;
            }
            $detail[] = [$domain, $i + 1, $skor, $bukti, $cat];
        }
    }

    $nilaiP = $sp['perencanaan'] / OBS_MAX['perencanaan'] * 100;
    $nilaiS = $sp['proses'] / OBS_MAX['proses'] * 100;
    $nilaiN = $sp['penilaian'] / OBS_MAX['penilaian'] * 100;
    $rata   = ($nilaiP + $nilaiS + $nilaiN) / 3;
    $pred   = obs_predikat($rata);

    $tanggal = obs_str($idn['tanggal'] ?? '', 100);
    $f = [
        obs_str($idn['sekolah'] ?? '', 150), obs_str($idn['tp'] ?? '', 20), $tanggal, obs_parse_tanggal($tanggal),
        obs_str($idn['namaGuru'] ?? '', 150), obs_str($idn['nipGuru'] ?? '', 50), obs_str($idn['kelas'] ?? '', 100),
        obs_str($idn['mapel'] ?? '', 150), obs_str($idn['supervisor'] ?? '', 150), obs_str($idn['nipSupervisor'] ?? '', 50),
        obs_str($idn['kepsek'] ?? '', 150), obs_str($idn['nipKepsek'] ?? '', 50),
    ];
    $catUmum = obs_str($rek['catatanUmum'] ?? '');

    // Identitas yang bersumber dari master database tidak dipercaya dari klien
    $master = obs_master($conn);
    $nipByName = [];
    $idByName  = [];
    $guruById  = [];
    foreach ($master['guru'] as $g) {
        $nipByName[$g['nama_guru']] = (string)($g['nip'] ?? '');
        $idByName[$g['nama_guru']]  = (int)$g['id_guru'];
        $guruById[(int)$g['id_guru']] = $g;
    }
    if ($master['sekolah'] !== '') $f[0] = obs_str($master['sekolah'], 150);
    if ($lockedIdGuru !== null && isset($guruById[$lockedIdGuru])) {
        $f[4] = obs_str($guruById[$lockedIdGuru]['nama_guru'], 150);
        $f[5] = obs_str($guruById[$lockedIdGuru]['nip'] ?? '', 50);
    } elseif (isset($nipByName[$f[4]])) {
        $f[5] = obs_str($nipByName[$f[4]], 50);
    }
    $resolvedIdGuru = $lockedIdGuru ?? ($idByName[$f[4]] ?? null);
    if (isset($nipByName[$f[8]])) $f[9] = obs_str($nipByName[$f[8]], 50);
    if ($master['kepsek']['nama'] !== '') {
        $f[10] = obs_str($master['kepsek']['nama'], 150);
        $f[11] = obs_str($master['kepsek']['nip'], 50);
    }
    $tindak  = obs_str($rek['tindakLanjut'] ?? '');

    $conn->begin_transaction();
    try {
        if ($id > 0) {
            if ($lockedIdGuru !== null) {
                $chk = $conn->prepare('SELECT 1 FROM observasi_pbm WHERE id_observasi = ? AND jenis = ? AND id_guru = ?');
                $chk->bind_param('isi', $id, $jenis, $lockedIdGuru);
            } else {
                $chk = $conn->prepare('SELECT 1 FROM observasi_pbm WHERE id_observasi = ?');
                $chk->bind_param('i', $id);
            }
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();
            if (!$exists) $id = 0; // data sudah dihapus atau bukan miliknya -> simpan sebagai baru
        }

        if ($id > 0) {
            $sql = 'UPDATE observasi_pbm SET sekolah=?, tahun_pelajaran=?, tanggal_observasi=?, tanggal_sort=?, nama_guru=?, nip_guru=?,
                    kelas_fase_semester=?, mapel=?, supervisor=?, nip_supervisor=?, kepsek=?, nip_kepsek=?,
                    sp_perencanaan=?, nilai_perencanaan=?, sp_proses=?, nilai_proses=?, sp_penilaian=?, nilai_penilaian=?,
                    nilai_rata=?, predikat=?, catatan_umum=?, tindak_lanjut=?, id_guru=? WHERE id_observasi=?';
            $st = $conn->prepare($sql);
            if (!$st) throw new RuntimeException($conn->error);
            $st->bind_param('ssssssssssss' . 'idididd' . 'sss' . 'ii',
                $f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6], $f[7], $f[8], $f[9], $f[10], $f[11],
                $sp['perencanaan'], $nilaiP, $sp['proses'], $nilaiS, $sp['penilaian'], $nilaiN,
                $rata, $pred, $catUmum, $tindak, $resolvedIdGuru, $id);
        } else {
            $sql = 'INSERT INTO observasi_pbm (sekolah, tahun_pelajaran, tanggal_observasi, tanggal_sort, nama_guru, nip_guru,
                    kelas_fase_semester, mapel, supervisor, nip_supervisor, kepsek, nip_kepsek,
                    sp_perencanaan, nilai_perencanaan, sp_proses, nilai_proses, sp_penilaian, nilai_penilaian,
                    nilai_rata, predikat, catatan_umum, tindak_lanjut, jenis, id_guru, created_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
            $st = $conn->prepare($sql);
            if (!$st) throw new RuntimeException($conn->error);
            $st->bind_param('ssssssssssss' . 'idididd' . 'ssss' . 'ii',
                $f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6], $f[7], $f[8], $f[9], $f[10], $f[11],
                $sp['perencanaan'], $nilaiP, $sp['proses'], $nilaiS, $sp['penilaian'], $nilaiN,
                $rata, $pred, $catUmum, $tindak, $jenis, $resolvedIdGuru, $userId);
        }
        if (!$st->execute()) throw new RuntimeException($st->error);
        if ($id === 0) $id = (int)$conn->insert_id;
        $st->close();

        $del = $conn->prepare('DELETE FROM observasi_pbm_detail WHERE id_observasi = ?');
        $del->bind_param('i', $id);
        $del->execute();
        $del->close();

        $ins = $conn->prepare('INSERT INTO observasi_pbm_detail (id_observasi, domain, no_butir, skor, bukti, catatan) VALUES (?,?,?,?,?,?)');
        if (!$ins) throw new RuntimeException($conn->error);
        foreach ($detail as $d) {
            $ins->bind_param('isiiss', $id, $d[0], $d[1], $d[2], $d[3], $d[4]);
            if (!$ins->execute()) throw new RuntimeException($ins->error);
        }
        $ins->close();

        $conn->commit();
        return $id;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

/** Ambil satu observasi dalam format "state" yang dipakai JS. */
function obs_get(mysqli $conn, int $id, ?string $onlyJenis = null, ?int $onlyIdGuru = null, ?array $allowedGuruIds = null): ?array
{
    $st = $conn->prepare('SELECT * FROM observasi_pbm WHERE id_observasi = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $h = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$h) return null;
    if ($onlyJenis !== null && ($h['jenis'] ?? 'observasi') !== $onlyJenis) return null;
    if ($onlyIdGuru !== null && (int)($h['id_guru'] ?? 0) !== $onlyIdGuru) return null;
    if ($allowedGuruIds !== null && !in_array((int)($h['id_guru'] ?? 0), $allowedGuruIds, true)) return null;

    $out = [
        'id' => (int)$h['id_observasi'],
        'jenis' => (string)($h['jenis'] ?? 'observasi'),
        'identity' => [
            'sekolah' => $h['sekolah'], 'tp' => $h['tahun_pelajaran'], 'tanggal' => $h['tanggal_observasi'],
            'namaGuru' => $h['nama_guru'], 'nipGuru' => $h['nip_guru'], 'kelas' => $h['kelas_fase_semester'],
            'mapel' => $h['mapel'], 'supervisor' => $h['supervisor'], 'nipSupervisor' => $h['nip_supervisor'],
            'kepsek' => $h['kepsek'], 'nipKepsek' => $h['nip_kepsek'],
        ],
        'perencanaan' => array_fill(0, OBS_COUNTS['perencanaan'], ['score' => 0, 'note' => '']),
        'proses'      => array_fill(0, OBS_COUNTS['proses'], ['score' => 0, 'note' => '']),
        'penilaian'   => array_fill(0, OBS_COUNTS['penilaian'], ['score' => 0, 'note' => '']),
        'pm'          => array_fill(0, OBS_COUNTS['pm'], ['bukti' => '', 'catatan' => '']),
        'rekap' => ['catatanUmum' => (string)$h['catatan_umum'], 'tindakLanjut' => (string)$h['tindak_lanjut']],
    ];

    $st = $conn->prepare('SELECT domain, no_butir, skor, bukti, catatan FROM observasi_pbm_detail WHERE id_observasi = ? ORDER BY domain, no_butir');
    $st->bind_param('i', $id);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $d = $r['domain'];
        $i = (int)$r['no_butir'] - 1;
        if (!isset($out[$d][$i])) continue;
        $out[$d][$i] = ($d === 'pm')
            ? ['bukti' => (string)$r['bukti'], 'catatan' => (string)$r['catatan']]
            : ['score' => (int)$r['skor'], 'note' => (string)$r['catatan']];
    }
    $st->close();
    return $out;
}

function obs_list(mysqli $conn, int $limit = 200, ?string $onlyJenis = null, ?int $onlyIdGuru = null, ?array $allowedGuruIds = null): array
{
    $limit = max(1, min(500, $limit));
    $where = [];
    $types = '';
    $vals  = [];
    if ($onlyJenis !== null) {
        $where[] = 'jenis = ?';
        $types  .= 's';
        $vals[]  = $onlyJenis;
    }
    if ($onlyIdGuru !== null) {
        $where[] = 'id_guru = ?';
        $types  .= 'i';
        $vals[]  = $onlyIdGuru;
    }
    if ($allowedGuruIds !== null) {
        $cleanIds = array_values(array_filter(array_map('intval', $allowedGuruIds), function ($v) { return $v > 0; }));
        if (empty($cleanIds)) return [];
        $where[] = 'id_guru IN (' . implode(',', $cleanIds) . ')';
    }
    $sql = 'SELECT id_observasi, nama_guru, mapel, tahun_pelajaran, tanggal_observasi, nilai_rata, predikat, jenis, id_guru, updated_at
            FROM observasi_pbm'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY updated_at DESC, id_observasi DESC LIMIT $limit";
    $rows = [];
    if ($types !== '') {
        $st = $conn->prepare($sql);
        if ($st) {
            $st->bind_param($types, ...$vals);
            $st->execute();
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) $rows[] = $r;
            $st->close();
        }
    } else {
        $res = $conn->query($sql);
        if ($res) {
            while ($r = $res->fetch_assoc()) $rows[] = $r;
        }
    }
    return $rows;
}

function obs_delete(mysqli $conn, int $id, ?string $onlyJenis = null, ?int $onlyIdGuru = null, ?array $allowedGuruIds = null): bool
{
    if ($onlyJenis !== null && $onlyIdGuru !== null) {
        $st = $conn->prepare('DELETE FROM observasi_pbm WHERE id_observasi = ? AND jenis = ? AND id_guru = ?');
        $st->bind_param('isi', $id, $onlyJenis, $onlyIdGuru);
    } elseif ($allowedGuruIds !== null) {
        $cleanIds = array_values(array_filter(array_map('intval', $allowedGuruIds), function ($v) { return $v > 0; }));
        if (empty($cleanIds)) return false;
        $in = implode(',', $cleanIds);
        if ($onlyJenis !== null) {
            $st = $conn->prepare("DELETE FROM observasi_pbm WHERE id_observasi = ? AND jenis = ? AND id_guru IN ($in)");
            $st->bind_param('is', $id, $onlyJenis);
        } else {
            $st = $conn->prepare("DELETE FROM observasi_pbm WHERE id_observasi = ? AND id_guru IN ($in)");
            $st->bind_param('i', $id);
        }
    } else {
        $st = $conn->prepare('DELETE FROM observasi_pbm WHERE id_observasi = ?');
        $st->bind_param('i', $id);
    }
    $ok = $st->execute();
    $aff = $st->affected_rows;
    $st->close();
    return $ok && $aff > 0;
}

/**
 * Data master untuk kolom Identitas (semua dari database):
 * sekolah (tb_sekolah), tahun pelajaran (tb_tahun_ajaran), kepala sekolah (tb_setting_rapor),
 * guru (guru), kelas (tb_kelas), mapel (mapel), relasi guru-mapel-kelas (guru_mapel_kelas).
 * Query dibuat toleran: bila tabel/kolom belum ada, hasilnya kosong (tidak fatal).
 */
function obs_master(mysqli $conn): array
{
    $q = function (string $sql) use ($conn): array {
        $out = [];
        $r = @$conn->query($sql);
        if ($r instanceof mysqli_result) {
            while ($x = $r->fetch_assoc()) $out[] = $x;
        }
        return $out;
    };

    $sek = $q('SELECT * FROM tb_sekolah LIMIT 1')[0] ?? [];
    $set = $q('SELECT kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1')[0] ?? [];

    $tahunList = [];
    $tahunAktif = '';
    foreach ($q('SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC') as $t) {
        $tahunList[] = $t['tahun_ajaran'];
        if ((int)$t['is_active'] === 1 && $tahunAktif === '') $tahunAktif = $t['tahun_ajaran'];
    }
    if ($tahunAktif === '' && $tahunList) $tahunAktif = $tahunList[0];

    return [
        'sekolah'    => trim((string)($sek['nama_sekolah'] ?? '')) ?: 'SMK Negeri 1 Cikampek',
        'tahunList'  => $tahunList,
        'tahunAktif' => $tahunAktif,
        'kepsek'     => ['nama' => trim((string)($set['kepala_sekolah'] ?? '')), 'nip' => trim((string)($set['nip_kepala'] ?? ''))],
        'guru'       => $q('SELECT id_guru, nama_guru, nip, mapel FROM guru ORDER BY nama_guru'),
        'kelas'      => $q('SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas'),
        'mapel'      => $q('SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel'),
        'gmk'        => $q('SELECT id_guru, id_kelas, id_mapel FROM guru_mapel_kelas'),
    ];
}

/**
 * Rekap status pengisian observasi seluruh guru (khusus Admin).
 * Mencocokkan berdasarkan id_guru, nip_guru, atau nama_guru agar data observasi admin
 * maupun self-assessment guru sama-sama terdeteksi akurat.
 */
function obs_monitoring_guru(mysqli $conn): array
{
    $guruList = [];
    $resG = @$conn->query("SELECT id_guru, nama_guru, nip, mapel FROM guru ORDER BY nama_guru ASC");
    if ($resG instanceof mysqli_result) {
        while ($g = $resG->fetch_assoc()) {
            $guruList[] = $g;
        }
    }

    $obsRows = [];
    $resO = @$conn->query("
        SELECT id_observasi, id_guru, nama_guru, nip_guru, mapel, tanggal_observasi,
               nilai_rata, predikat, jenis, updated_at
        FROM observasi_pbm
        ORDER BY updated_at DESC, id_observasi DESC
    ");
    if ($resO instanceof mysqli_result) {
        while ($o = $resO->fetch_assoc()) {
            $obsRows[] = $o;
        }
    }

    $items = [];
    $sudahCount = 0;
    $belumCount = 0;
    $selfCount = 0;
    $obsAdminCount = 0;

    foreach ($guruList as $g) {
        $gid   = (int)$g['id_guru'];
        $gNama = trim((string)($g['nama_guru'] ?? ''));
        $gNip  = trim((string)($g['nip'] ?? ''));
        $gNamaLow = strtolower($gNama);

        $jmlObs = 0;
        $jmlSelf = 0;
        $last = null;

        foreach ($obsRows as $o) {
            $oGid  = (int)($o['id_guru'] ?? 0);
            $oNip  = trim((string)($o['nip_guru'] ?? ''));
            $oNama = strtolower(trim((string)($o['nama_guru'] ?? '')));

            $match = ($oGid > 0 && $oGid === $gid)
                  || ($gNip !== '' && $oNip !== '' && $oNip === $gNip)
                  || ($gNamaLow !== '' && $oNama !== '' && $oNama === $gNamaLow);

            if (!$match) continue;

            if (($o['jenis'] ?? 'observasi') === 'self_assessment') {
                $jmlSelf++;
            } else {
                $jmlObs++;
            }

            if ($last === null) {
                $last = $o;
            }
        }

        $totalIsi = $jmlObs + $jmlSelf;
        $sudahIsi = $totalIsi > 0;
        if ($sudahIsi) $sudahCount++; else $belumCount++;
        if ($jmlSelf > 0) $selfCount++;
        if ($jmlObs > 0) $obsAdminCount++;

        $items[] = [
            'kategori'          => 'guru',
            'id_guru'           => $gid,
            'id_user'           => 0,
            'nama_guru'         => $gNama,
            'nip'               => $gNip,
            'mapel'             => trim((string)($g['mapel'] ?? '')),
            'jml_observasi'     => $jmlObs,
            'jml_self'          => $jmlSelf,
            'total_isi'         => $totalIsi,
            'sudah_isi'         => $sudahIsi,
            'last_id_observasi' => $last ? (int)$last['id_observasi'] : 0,
            'last_id_tu_sa'     => 0,
            'last_tanggal'      => $last ? (string)($last['tanggal_observasi'] ?? '') : '',
            'last_nilai'        => $last ? (float)($last['nilai_rata'] ?? 0) : 0.0,
            'last_predikat'     => $last ? (string)($last['predikat'] ?? '') : '',
            'last_jenis'        => $last ? (string)($last['jenis'] ?? '') : '',
        ];
    }

    // Tambahkan semua akun dengan role TU + status Self-Assessment (tu_self_assessment)
    $tuRolesSql = "'tu','tata_usaha','tata usaha','petugas_tu','staf_tu','staff_tu','admin_tu','token tk','token_tk','tk','tendik'";
    $tuUsers = [];
    $resTu = @$conn->query("
        SELECT id_user, username, nama_user, level
        FROM tb_user
        WHERE LOWER(TRIM(level)) IN ($tuRolesSql)
        ORDER BY nama_user ASC, username ASC
    ");
    if ($resTu instanceof mysqli_result) {
        while ($tu = $resTu->fetch_assoc()) {
            $tuUsers[] = $tu;
        }
    }

    $tuSaByUser = [];
    $resSa = @$conn->query("
        SELECT id_assessment, id_user, nama_pegawai, nip_pegawai, jabatan, periode_bulan, nilai_akhir, predikat, updated_at
        FROM tu_self_assessment
        ORDER BY periode_bulan DESC, updated_at DESC, id_assessment DESC
    ");
    if ($resSa instanceof mysqli_result) {
        while ($sa = $resSa->fetch_assoc()) {
            $uid = (int)($sa['id_user'] ?? 0);
            if ($uid > 0) {
                $tuSaByUser[$uid][] = $sa;
            }
        }
    }

    foreach ($tuUsers as $tu) {
        $uid   = (int)$tu['id_user'];
        $uNama = trim((string)($tu['nama_user'] ?? ''));
        if ($uNama === '') $uNama = trim((string)($tu['username'] ?? 'Petugas TU'));
        $saList = $tuSaByUser[$uid] ?? [];
        $jmlSelfTu = count($saList);
        $lastSa = $jmlSelfTu > 0 ? $saList[0] : null;
        $sudahIsiTu = $jmlSelfTu > 0;

        if ($sudahIsiTu) {
            $sudahCount++;
            $selfCount++;
        } else {
            $belumCount++;
        }

        $items[] = [
            'kategori'          => 'tu',
            'id_guru'           => 0,
            'id_user'           => $uid,
            'nama_guru'         => $lastSa && trim((string)$lastSa['nama_pegawai']) !== '' ? trim((string)$lastSa['nama_pegawai']) : $uNama,
            'nip'               => $lastSa && trim((string)$lastSa['nip_pegawai']) !== '' ? trim((string)$lastSa['nip_pegawai']) : ('Akun: ' . trim((string)$tu['username'])),
            'mapel'             => $lastSa && trim((string)$lastSa['jabatan']) !== '' ? trim((string)$lastSa['jabatan']) : 'Tata Usaha (' . trim((string)$tu['level']) . ')',
            'jml_observasi'     => 0,
            'jml_self'          => $jmlSelfTu,
            'total_isi'         => $jmlSelfTu,
            'sudah_isi'         => $sudahIsiTu,
            'last_id_observasi' => 0,
            'last_id_tu_sa'     => $lastSa ? (int)$lastSa['id_assessment'] : 0,
            'last_tanggal'      => $lastSa ? ('Periode ' . (string)$lastSa['periode_bulan']) : '',
            'last_nilai'        => $lastSa ? (float)$lastSa['nilai_akhir'] : 0.0,
            'last_predikat'     => $lastSa ? (string)$lastSa['predikat'] : '',
            'last_jenis'        => $lastSa ? 'self_assessment_tu' : '',
        ];
    }

    $totalGuru = count($items);
    return [
        'summary' => [
            'total_guru'     => $totalGuru,
            'sudah_isi'      => $sudahCount,
            'belum_isi'      => $belumCount,
            'sudah_self'     => $selfCount,
            'sudah_obs'      => $obsAdminCount,
            'persentase'     => $totalGuru > 0 ? round(($sudahCount / $totalGuru) * 100, 1) : 0,
        ],
        'items' => $items,
    ];
}

// =========================================================================
// MAPPING ASESOR (SUPERVISOR) <-> ASESI (GURU YANG DIOBSERVASI)
// =========================================================================

function obs_asesor_list_mappings(mysqli $conn): array
{
    $rows = [];
    $res = @$conn->query("
        SELECT m.id_mapping, m.id_asesor, m.id_asesi, m.created_at,
               ga.nama_guru AS nama_asesor, ga.nip AS nip_asesor,
               gs.nama_guru AS nama_asesi, gs.nip AS nip_asesi, gs.mapel AS mapel_asesi
        FROM observasi_asesor_mapping m
        JOIN guru ga ON ga.id_guru = m.id_asesor
        JOIN guru gs ON gs.id_guru = m.id_asesi
        ORDER BY ga.nama_guru ASC, gs.nama_guru ASC
    ");
    if ($res instanceof mysqli_result) {
        while ($r = $res->fetch_assoc()) $rows[] = $r;
    }
    return $rows;
}

function obs_asesor_save_mapping(mysqli $conn, int $idAsesor, array $asesiIds): int
{
    if ($idAsesor <= 0) return 0;
    $saved = 0;
    $st = $conn->prepare("INSERT IGNORE INTO observasi_asesor_mapping (id_asesor, id_asesi) VALUES (?, ?)");
    if (!$st) return 0;
    foreach ($asesiIds as $aid) {
        $aid = (int)$aid;
        if ($aid <= 0 || $aid === $idAsesor) continue;
        $st->bind_param('ii', $idAsesor, $aid);
        if ($st->execute() && $st->affected_rows > 0) {
            $saved++;
        }
    }
    $st->close();
    return $saved;
}

function obs_asesor_delete_mapping(mysqli $conn, int $idMapping): bool
{
    if ($idMapping <= 0) return false;
    $st = $conn->prepare("DELETE FROM observasi_asesor_mapping WHERE id_mapping = ?");
    if (!$st) return false;
    $st->bind_param('i', $idMapping);
    $ok = $st->execute();
    $aff = $st->affected_rows;
    $st->close();
    return $ok && $aff > 0;
}

function obs_asesor_get_asesi_ids(mysqli $conn, int $idAsesor): array
{
    $ids = [];
    if ($idAsesor <= 0) return $ids;
    $st = @$conn->prepare("SELECT id_asesi FROM observasi_asesor_mapping WHERE id_asesor = ?");
    if ($st) {
        $st->bind_param('i', $idAsesor);
        if ($st->execute()) {
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) {
                $ids[] = (int)$r['id_asesi'];
            }
        }
        $st->close();
    }
    return $ids;
}

/**
 * Daftar Asesi untuk ditampilkan di dashboard guru (guru/index.php) bagi guru yang berperan sebagai Asesor.
 */
function obs_asesor_dashboard_list(mysqli $conn, int $idAsesor): array
{
    if ($idAsesor <= 0) return [];
    $list = [];
    $st = @$conn->prepare("
        SELECT m.id_mapping, gs.id_guru, gs.nama_guru, gs.nip, gs.mapel
        FROM observasi_asesor_mapping m
        JOIN guru gs ON gs.id_guru = m.id_asesi
        WHERE m.id_asesor = ?
        ORDER BY gs.nama_guru ASC
    ");
    if (!$st) return [];
    $st->bind_param('i', $idAsesor);
    if ($st->execute()) {
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) $list[] = $r;
    }
    $st->close();

    if (empty($list)) return [];

    // Ambil data observasi & self-assessment terbaru untuk semua asesi tersebut
    $asesiIds = array_map(function ($x) { return (int)$x['id_guru']; }, $list);
    $in = implode(',', $asesiIds);
    $obsByGuru = [];
    $selfByGuru = [];
    if ($resO = @$conn->query("
        SELECT id_observasi, id_guru, jenis, tanggal_observasi, nilai_rata, predikat, mapel, updated_at
        FROM observasi_pbm
        WHERE id_guru IN ($in)
        ORDER BY updated_at DESC, id_observasi DESC
    ")) {
        while ($o = $resO->fetch_assoc()) {
            $gid = (int)$o['id_guru'];
            if (($o['jenis'] ?? 'observasi') === 'self_assessment') {
                if (!isset($selfByGuru[$gid])) $selfByGuru[$gid] = $o;
            } else {
                if (!isset($obsByGuru[$gid])) $obsByGuru[$gid] = $o;
            }
        }
    }

    foreach ($list as &$item) {
        $gid = (int)$item['id_guru'];
        $item['self_last'] = $selfByGuru[$gid] ?? null;
        $item['obs_last']  = $obsByGuru[$gid] ?? null;
    }
    unset($item);

    return $list;
}
