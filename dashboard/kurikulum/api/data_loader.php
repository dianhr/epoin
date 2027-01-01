<?php
/**
 * Data Loader Modular untuk Dashboard Kurikulum.
 * Hanya menjalankan query untuk tab yang diminta di $kr_load_tabs.
 */
$kr_need = static function (array $tabs) use ($kr_load_tabs): bool {
    if (!isset($kr_load_tabs) || !is_array($kr_load_tabs)) return true;
    return !empty(array_intersect($tabs, $kr_load_tabs));
};

// Master Jurusan, Guru, Mapel, Kelas
$daftar_jurusan = [];
$rj = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan ASC");
if ($rj) while ($r = $rj->fetch_assoc()) $daftar_jurusan[] = $r;

$daftar_guru = [];
$rg = $conn->query("SELECT id_guru, nama_guru, nip FROM guru ORDER BY nama_guru ASC");
if ($rg) while ($r = $rg->fetch_assoc()) $daftar_guru[] = $r;

$daftar_mapel = [];
$rm = $conn->query("
    SELECT m.id_mapel, m.nama_mapel, COALESCE(kmj.jp_per_minggu, 2) AS jp_per_minggu,
           (SELECT COUNT(*) FROM guru_mapel_kelas gmk WHERE gmk.id_mapel = m.id_mapel) AS jml_pengampu
    FROM mapel m
    LEFT JOIN kurikulum_mapel_jp kmj ON kmj.id_mapel = m.id_mapel
    ORDER BY m.nama_mapel ASC
");
if ($rm) while ($r = $rm->fetch_assoc()) $daftar_mapel[] = $r;

$daftar_kelas = [];
$rk = $conn->query("
    SELECT k.id_kelas, k.nama_kelas, k.id_jurusan, j.nama_jurusan,
           w.id_guru AS id_walas, g.nama_guru AS nama_walas,
           (SELECT COUNT(*) FROM tb_siswa s WHERE s.id_kelas = k.id_kelas) AS jml_siswa
    FROM tb_kelas k
    LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
    LEFT JOIN tb_walas w ON w.id_kelas = k.id_kelas
    LEFT JOIN guru g ON g.id_guru = w.id_guru
    ORDER BY k.nama_kelas ASC
");
if ($rk) while ($r = $rk->fetch_assoc()) $daftar_kelas[] = $r;

$daftar_spmi = []; $spmi_siklus_count = array_fill_keys($siklus_ppepp_list, 0); $spmi_total_capaian = 0; $spmi_per_snp = [];
foreach ($standar_snp_list as $_snp) { $spmi_per_snp[$_snp] = ["total"=>0,"tercapai"=>0,"proses"=>0,"tindak_lanjut"=>0,"belum"=>0,"sum_capaian"=>0,"avg_capaian"=>0]; }
if ($kr_need(["shell", "spmi", "rapor", "rkas"])) {
// 1. Data SPMI
$daftar_spmi = [];
$spmi_siklus_count = array_fill_keys($siklus_ppepp_list, 0);
$spmi_total_capaian = 0;
$rs = $conn->query("SELECT * FROM kurikulum_spmi ORDER BY FIELD(siklus_ppepp,'Penetapan','Pelaksanaan','Evaluasi','Pengendalian','Peningkatan'), id_spmi DESC");
if ($rs) {
    while ($r = $rs->fetch_assoc()) {
        $daftar_spmi[] = $r;
        if (isset($spmi_siklus_count[$r['siklus_ppepp']])) $spmi_siklus_count[$r['siklus_ppepp']]++;
        $spmi_total_capaian += (int)$r['capaian_persen'];
    }
}
$spmi_avg_capaian = count($daftar_spmi) > 0 ? round($spmi_total_capaian / count($daftar_spmi), 1) : 0;

// Rekap perolehan per 8 Standar Nasional Pendidikan (SNP) dari data SPMI yang sudah diolah
$spmi_per_snp = [];
foreach ($standar_snp_list as $snp_nm) {
    $spmi_per_snp[$snp_nm] = [
        'total'         => 0,
        'sum_capaian'   => 0,
        'avg_capaian'   => 0,
        'tercapai'      => 0,
        'proses'        => 0,
        'tindak_lanjut' => 0,
        'belum'         => 0,
    ];
}
foreach ($daftar_spmi as $sp_row) {
    $snp_k = trim((string)($sp_row['standar_snp'] ?? ''));
    if (!isset($spmi_per_snp[$snp_k])) {
        continue;
    }
    $spmi_per_snp[$snp_k]['total']++;
    $spmi_per_snp[$snp_k]['sum_capaian'] += (int)($sp_row['capaian_persen'] ?? 0);
    $st_sp = strtolower(trim((string)($sp_row['status'] ?? 'proses')));
    if (isset($spmi_per_snp[$snp_k][$st_sp])) {
        $spmi_per_snp[$snp_k][$st_sp]++;
    }
}
$spmi_snp_terolah_count = 0;
foreach ($spmi_per_snp as $snp_k => &$snp_v) {
    if ($snp_v['total'] > 0) {
        $snp_v['avg_capaian'] = round($snp_v['sum_capaian'] / $snp_v['total'], 1);
        $spmi_snp_terolah_count++;
    }
}
unset($snp_v);
}

$filter_kelas_asal = isset($_GET["kelas_asal"]) ? (int)$_GET["kelas_asal"] : -1;
$daftar_siswa_mapping = [];
if ($kr_need(["mapping_kelas"])) {
// 4. Siswa untuk Mapping Kelas
$filter_kelas_asal = isset($_GET['kelas_asal']) ? (int)$_GET['kelas_asal'] : -1;
$daftar_siswa_mapping = [];
if ($filter_kelas_asal === 0) {
    $rsm = $conn->query("SELECT id_siswa, nama_siswa, nis, id_kelas FROM tb_siswa WHERE id_kelas IS NULL OR id_kelas = 0 ORDER BY nama_siswa ASC LIMIT 120");
} elseif ($filter_kelas_asal > 0) {
    $rsm = $conn->query("SELECT id_siswa, nama_siswa, nis, id_kelas FROM tb_siswa WHERE id_kelas = $filter_kelas_asal ORDER BY nama_siswa ASC LIMIT 120");
} else {
    $rsm = $conn->query("SELECT s.id_siswa, s.nama_siswa, s.nis, s.id_kelas, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas ORDER BY k.nama_kelas ASC, s.nama_siswa ASC LIMIT 60");
}
if ($rsm) while ($r = $rsm->fetch_assoc()) $daftar_siswa_mapping[] = $r;
}

$daftar_pengampu = []; $beban_guru_jp = [];
if ($kr_need(["shell", "pengampu", "jadwal", "eval_monitoring"])) {
// 5. Data Mapping Pengampu
$daftar_pengampu = [];
$beban_guru_jp = [];
$rp = $conn->query("
    SELECT gmk.id, gmk.id_guru, gmk.id_kelas, gmk.id_mapel,
           g.nama_guru, k.nama_kelas, m.nama_mapel,
           COALESCE(kmj.jp_per_minggu, 2) AS jp_per_minggu
    FROM guru_mapel_kelas gmk
    INNER JOIN guru g ON g.id_guru = gmk.id_guru
    INNER JOIN tb_kelas k ON k.id_kelas = gmk.id_kelas
    INNER JOIN mapel m ON m.id_mapel = gmk.id_mapel
    LEFT JOIN kurikulum_mapel_jp kmj ON kmj.id_mapel = gmk.id_mapel
    ORDER BY g.nama_guru ASC, k.nama_kelas ASC, m.nama_mapel ASC
");
if ($rp) {
    while ($r = $rp->fetch_assoc()) {
        $daftar_pengampu[] = $r;
        $gid = (int)$r['id_guru'];
        $beban_guru_jp[$gid] = ($beban_guru_jp[$gid] ?? 0) + (int)$r['jp_per_minggu'];
    }
}
}

$mtj_available = false; $mtj_mapel_to_kelas = []; $tingkat_jurusan_groups = []; $mtj_mapel_by_group = [];
if ($kr_need(["shell", "mapel_tingkat", "pengampu", "kategori_mapel"])) {
// 5b. Integrasi Data Mapping Mapel per Tingkat-Jurusan dari pages/data_pelajaran.php (tabel mapel_tingkat_jurusan)
$mtj_available      = false;
$mtj_mapel_to_kelas = []; // [id_mapel => [id_kelas, ...]]
$mtj_belum_diampu   = []; // slot (kelas + mapel) dari data_pelajaran.php yang belum ada guru di guru_mapel_kelas
$mtj_total_slot     = 0;
$mtj_sudah_diampu   = 0;

$assigned_kelas_mapel = [];
foreach ($daftar_pengampu as $pg_chk) {
    $assigned_kelas_mapel[(int)$pg_chk['id_kelas'] . '_' . (int)$pg_chk['id_mapel']] = true;
}

// Kelompokkan kelas berdasarkan group_key (pola sama persis dengan pages/data_pelajaran.php)
$kelas_by_group_key = [];
$tingkat_jurusan_groups = [];
foreach ($daftar_kelas as $kl_item) {
    $nk = trim((string)($kl_item['nama_kelas'] ?? ''));
    if (preg_match('/^(X|XI|XII)-([A-Z]+)/i', $nk, $m_kl)) {
        $tingkat_k = strtoupper($m_kl[1]);
        $kode_jur_k = strtoupper($m_kl[2]);
        $gkey = $tingkat_k . '-' . $kode_jur_k;
        if (!isset($kelas_by_group_key[$gkey])) {
            $kelas_by_group_key[$gkey] = [];
        }
        $kelas_by_group_key[$gkey][] = $kl_item;

        if (!empty($kl_item['id_jurusan'])) {
            if (!isset($tingkat_jurusan_groups[$gkey])) {
                $tingkat_jurusan_groups[$gkey] = [
                    'tingkat'      => $tingkat_k,
                    'kode_jurusan' => $kode_jur_k,
                    'id_jurusan'   => (int)$kl_item['id_jurusan'],
                    'kelas_list'   => [],
                ];
            }
            $tingkat_jurusan_groups[$gkey]['kelas_list'][] = $nk;
        }
    }
}

// Kategorikan seluruh mapel (Umum / Jurusan / Pilihan) untuk tab Mapel per Tingkat Kelas
$all_mapel_mtj = [];
$rmAllMtj = @$conn->query("SELECT * FROM mapel ORDER BY nama_mapel ASC");
if ($rmAllMtj) {
    while ($rowM = $rmAllMtj->fetch_assoc()) {
        $all_mapel_mtj[] = $rowM;
    }
}
$kat_semua_umum    = [];
$kat_semua_jurusan = [];
$kat_semua_pilihan = [];
$kategori_by_id    = [];
foreach ($all_mapel_mtj as $m_item) {
    $k_item = kategori_mapel_row($m_item);
    $kategori_by_id[(int)$m_item['id_mapel']] = $k_item;
    if ($k_item === 'jurusan') {
        $kat_semua_jurusan[] = $m_item;
    } elseif ($k_item === 'pilihan') {
        $kat_semua_pilihan[] = $m_item;
    } else {
        $kat_semua_umum[] = $m_item;
    }
}

$mtj_selected_by_group = [];
$cekMtj = @$conn->query("SHOW TABLES LIKE 'mapel_tingkat_jurusan'");
if ($cekMtj && $cekMtj->num_rows > 0) {
    $mtj_available = true;
    $rMtj = @$conn->query("
        SELECT mtj.group_key, mtj.id_mapel, mtj.urutan, m.nama_mapel,
               COALESCE(kmj.jp_per_minggu, 2) AS jp_per_minggu
        FROM mapel_tingkat_jurusan mtj
        INNER JOIN mapel m ON m.id_mapel = mtj.id_mapel
        LEFT JOIN kurikulum_mapel_jp kmj ON kmj.id_mapel = mtj.id_mapel
        ORDER BY mtj.group_key ASC, mtj.urutan ASC, m.nama_mapel ASC
    ");
    if ($rMtj) {
        $seen_slot = [];
        while ($rowMtj = $rMtj->fetch_assoc()) {
            $gkey = strtoupper(trim((string)$rowMtj['group_key']));
            $mid  = (int)$rowMtj['id_mapel'];
            if (!isset($mtj_selected_by_group[$gkey])) {
                $mtj_selected_by_group[$gkey] = [];
            }
            $mtj_selected_by_group[$gkey][] = [
                'id_mapel'   => $mid,
                'nama_mapel' => $rowMtj['nama_mapel'],
                'urutan'     => (int)$rowMtj['urutan'],
            ];
            if (!isset($kelas_by_group_key[$gkey])) {
                continue;
            }
            foreach ($kelas_by_group_key[$gkey] as $kl_item) {
                $kid = (int)$kl_item['id_kelas'];
                $slotKey = $kid . '_' . $mid;
                if (isset($seen_slot[$slotKey])) {
                    continue;
                }
                $seen_slot[$slotKey] = true;
                $mtj_total_slot++;

                if (!isset($mtj_mapel_to_kelas[$mid])) {
                    $mtj_mapel_to_kelas[$mid] = [];
                }
                $mtj_mapel_to_kelas[$mid][] = $kid;

                if (isset($assigned_kelas_mapel[$slotKey])) {
                    $mtj_sudah_diampu++;
                } else {
                    $mtj_belum_diampu[] = [
                        'id_kelas'      => $kid,
                        'nama_kelas'    => $kl_item['nama_kelas'],
                        'group_key'     => $gkey,
                        'id_mapel'      => $mid,
                        'nama_mapel'    => $rowMtj['nama_mapel'],
                        'jp_per_minggu' => (int)$rowMtj['jp_per_minggu'],
                    ];
                }
            }
        }
    }
}
}

$jadwal_ta = trim((string)($_GET["j_ta"] ?? $tahun_aktif));
$jadwal_sem = isset($_GET["j_sem"]) && in_array((int)$_GET["j_sem"], [1, 2], true) ? (int)$_GET["j_sem"] : 1;
$jadwal_kelas = isset($_GET["j_kelas"]) ? (int)$_GET["j_kelas"] : 0;
$daftar_jadwal = []; $jadwal_grid = [];
$total_slot_jadwal = 0;
if ($kr_need(["shell", "jadwal"])) {
    $stTotJ = @$conn->prepare("SELECT COUNT(*) AS c FROM kurikulum_jadwal WHERE tahun_ajaran = ? AND semester = ?");
    if ($stTotJ) {
        $stTotJ->bind_param('si', $jadwal_ta, $jadwal_sem);
        if ($stTotJ->execute()) {
            $total_slot_jadwal = (int)($stTotJ->get_result()->fetch_assoc()['c'] ?? 0);
        }
        $stTotJ->close();
    }
}
if ($kr_need(["jadwal"])) {
// 6. Data Jadwal Pelajaran
$jadwal_ta = trim((string)($_GET['j_ta'] ?? $tahun_aktif));
$jadwal_sem = isset($_GET['j_sem']) && in_array((int)$_GET['j_sem'], [1, 2], true) ? (int)$_GET['j_sem'] : 1;
$jadwal_mode = (isset($_GET['j_mode']) && $_GET['j_mode'] === 'guru') ? 'guru' : 'kelas';
$jadwal_kelas_id = isset($_GET['j_kelas']) ? (int)$_GET['j_kelas'] : (!empty($daftar_kelas) ? (int)$daftar_kelas[0]['id_kelas'] : 0);
$jadwal_guru_id = isset($_GET['j_guru']) ? (int)$_GET['j_guru'] : (!empty($daftar_guru) ? (int)$daftar_guru[0]['id_guru'] : 0);

$jadwal_matrix = [];
$jadwal_max_jam = 10;
$jadwal_days_used = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];
if ($jadwal_mode === 'guru' && $jadwal_guru_id > 0) {
    $stJm = $conn->prepare("
        SELECT kj.hari, kj.jam_ke, m.nama_mapel, k.nama_kelas AS sub_label
        FROM kurikulum_jadwal kj
        LEFT JOIN mapel m ON m.id_mapel = kj.id_mapel
        LEFT JOIN tb_kelas k ON k.id_kelas = kj.id_kelas
        WHERE kj.tahun_ajaran = ? AND kj.semester = ? AND kj.id_guru = ?
        ORDER BY kj.jam_ke ASC
    ");
    if ($stJm) {
        $stJm->bind_param('sii', $jadwal_ta, $jadwal_sem, $jadwal_guru_id);
        $stJm->execute();
        $resJm = $stJm->get_result();
        while ($rowJ = $resJm->fetch_assoc()) {
            $jadwal_matrix[$rowJ['hari']][(int)$rowJ['jam_ke']] = $rowJ;
            if ((int)$rowJ['jam_ke'] > $jadwal_max_jam) $jadwal_max_jam = (int)$rowJ['jam_ke'];
            if ($rowJ['hari'] === 'Sabtu' && !in_array('Sabtu', $jadwal_days_used, true)) $jadwal_days_used[] = 'Sabtu';
        }
        $stJm->close();
    }
} elseif ($jadwal_kelas_id > 0) {
    $stJm = $conn->prepare("
        SELECT kj.hari, kj.jam_ke, m.nama_mapel, g.nama_guru AS sub_label
        FROM kurikulum_jadwal kj
        LEFT JOIN mapel m ON m.id_mapel = kj.id_mapel
        LEFT JOIN guru g ON g.id_guru = kj.id_guru
        WHERE kj.tahun_ajaran = ? AND kj.semester = ? AND kj.id_kelas = ?
        ORDER BY kj.jam_ke ASC
    ");
    if ($stJm) {
        $stJm->bind_param('sii', $jadwal_ta, $jadwal_sem, $jadwal_kelas_id);
        $stJm->execute();
        $resJm = $stJm->get_result();
        while ($rowJ = $resJm->fetch_assoc()) {
            $jadwal_matrix[$rowJ['hari']][(int)$rowJ['jam_ke']] = $rowJ;
            if ((int)$rowJ['jam_ke'] > $jadwal_max_jam) $jadwal_max_jam = (int)$rowJ['jam_ke'];
            if ($rowJ['hari'] === 'Sabtu' && !in_array('Sabtu', $jadwal_days_used, true)) $jadwal_days_used[] = 'Sabtu';
        }
        $stJm->close();
    }
}
}

$rp_years = []; $selected_rp_year = date("Y"); $daftar_rapor_indikator = []; $daftar_rapor_rek = []; $rp_stat = ["total"=>0,"baik"=>0,"sedang"=>0,"kurang"=>0,"avg"=>0]; $snp_rapor_map = [];
if ($kr_need(["shell", "rapor", "spmi", "rkas"])) {
// 7. Data Rapor Pendidikan & Rekomendasi Prioritas (PBD)
$rp_years = [];
$res_ry = @$conn->query("
    SELECT DISTINCT tahun_rapor FROM (
        SELECT tahun_rapor FROM kurikulum_rapor_pendidikan
        UNION
        SELECT tahun_rapor FROM kurikulum_rapor_rekomendasi
    ) t ORDER BY tahun_rapor DESC
");
if ($res_ry) {
    while ($ry = $res_ry->fetch_assoc()) $rp_years[] = $ry['tahun_rapor'];
}
$selected_rp_year = isset($_GET['rp_tahun']) && preg_match('/^\d{4}$/', $_GET['rp_tahun'])
    ? $_GET['rp_tahun']
    : (!empty($rp_years) ? $rp_years[0] : date('Y'));

$daftar_rapor_indikator = [];
$rp_stat = ['total' => 0, 'baik' => 0, 'sedang' => 0, 'kurang' => 0, 'turun' => 0];
$st_rp = @$conn->prepare("SELECT * FROM kurikulum_rapor_pendidikan WHERE tahun_rapor = ? ORDER BY id_rapor ASC");
if ($st_rp) {
    $st_rp->bind_param('s', $selected_rp_year);
    $st_rp->execute();
    $res_rp = $st_rp->get_result();
    while ($rrp = $res_rp->fetch_assoc()) {
        $daftar_rapor_indikator[] = $rrp;
        $rp_stat['total']++;
        if ($rrp['kategori_capaian'] === 'Baik') $rp_stat['baik']++;
        elseif ($rrp['kategori_capaian'] === 'Sedang') $rp_stat['sedang']++;
        elseif ($rrp['kategori_capaian'] === 'Kurang') $rp_stat['kurang']++;
        if ($rrp['arah_perubahan'] === 'Turun') $rp_stat['turun']++;
    }
    $st_rp->close();
}

$daftar_rapor_rek = [];
$st_rk2 = @$conn->prepare("SELECT * FROM kurikulum_rapor_rekomendasi WHERE tahun_rapor = ? ORDER BY no_urut ASC, id_rek ASC");
if ($st_rk2) {
    $st_rk2->bind_param('s', $selected_rp_year);
    $st_rk2->execute();
    $res_rk2 = $st_rk2->get_result();
    while ($rrk = $res_rk2->fetch_assoc()) $daftar_rapor_rek[] = $rrk;
    $st_rk2->close();
}

// Bangun Mapping 8 SNP <-> Indikator Rapor Pendidikan untuk Tab 2 (SPMI)
$spmi_existing_codes = [];
foreach ($daftar_spmi as $sp_ex) {
    if (preg_match('/^\[([A-Z]\.\d+(?:\.[0-9a-zA-Z]+)*)\]/', $sp_ex['indikator'], $mc)) {
        $spmi_existing_codes[$mc[1]] = true;
    }
}
$snp_rapor_map = [];
foreach ($standar_snp_list as $snp_name) {
    $snp_rapor_map[$snp_name] = [
        'items' => [],
        'sum_skor' => 0,
        'cnt_skor' => 0,
        'kurang' => 0,
        'sedang' => 0,
        'baik' => 0,
        'mapped_spmi' => 0,
    ];
}
foreach ($daftar_rapor_indikator as $ri) {
    $snp_target = kurikulum_map_kode_ke_snp($ri['kode_indikator']);
    if (!isset($snp_rapor_map[$snp_target])) {
        $snp_target = 'Standar Pengelolaan';
    }
    $snp_rapor_map[$snp_target]['items'][] = $ri;
    if ($ri['skor_numerik'] !== null) {
        $snp_rapor_map[$snp_target]['sum_skor'] += (float)$ri['skor_numerik'];
        $snp_rapor_map[$snp_target]['cnt_skor']++;
    }
    if ($ri['kategori_capaian'] === 'Kurang') $snp_rapor_map[$snp_target]['kurang']++;
    elseif ($ri['kategori_capaian'] === 'Sedang') $snp_rapor_map[$snp_target]['sedang']++;
    elseif ($ri['kategori_capaian'] === 'Baik') $snp_rapor_map[$snp_target]['baik']++;
    if (isset($spmi_existing_codes[$ri['kode_indikator']])) {
        $snp_rapor_map[$snp_target]['mapped_spmi']++;
    }
}
}

$eval_rekap_semester = []; $eval_us_list = []; $eval_praktek_list = []; $eval_leger_rows = []; $eval_leger_mapel = []; $eval_rapor_kelas = [];
if ($kr_need(["eval_semester", "eval_us", "eval_praktek", "eval_leger", "eval_rapor"])) {
// 8. Data Modul Evaluasi (Nilai Semester, US, Praktek, Leger, Rapor)
$eval_rekap_semester = [];
$res_es = @$conn->query("
    SELECT k.id_kelas, k.nama_kelas,
           COUNT(DISTINCT s.id_siswa) AS jml_siswa,
           COUNT(DISTINCT ln.id_siswa) AS siswa_bernilai,
           COUNT(DISTINCT ln.id_pelajaran) AS mapel_terisi,
           ROUND(AVG(ln.nilai), 2) AS rata_nilai
    FROM tb_kelas k
    LEFT JOIN tb_siswa s ON s.id_kelas = k.id_kelas
    LEFT JOIN tb_leger_nilai ln ON ln.id_siswa = s.id_siswa AND ln.nilai IS NOT NULL AND ln.nilai > 0
    GROUP BY k.id_kelas, k.nama_kelas
    ORDER BY k.nama_kelas ASC
");
if ($res_es) while ($r = $res_es->fetch_assoc()) $eval_rekap_semester[] = $r;

$eval_quiz_us = [];
$res_us = @$conn->query("
    SELECT q.id_quiz, q.judul_quiz, q.status, q.created_at, m.nama_mapel, g.nama_guru,
           COUNT(h.id_hasil) AS peserta_selesai,
           ROUND(AVG(h.nilai), 1) AS rata_nilai
    FROM evaluasi_quiz q
    LEFT JOIN paket_soal ps ON ps.id_paket = q.id_paket
    LEFT JOIN mapel m ON m.id_mapel = ps.id_mapel
    LEFT JOIN guru g ON g.id_guru = q.id_guru
    LEFT JOIN evaluasi_hasil h ON h.id_quiz = q.id_quiz
    GROUP BY q.id_quiz
    ORDER BY q.created_at DESC
    LIMIT 25
");
if ($res_us) while ($r = $res_us->fetch_assoc()) $eval_quiz_us[] = $r;

$eval_leger_kelas = isset($_GET['leger_kelas']) ? (int)$_GET['leger_kelas'] : (!empty($daftar_kelas) ? (int)$daftar_kelas[0]['id_kelas'] : 0);
$eval_leger_sem = isset($_GET['leger_sem']) && (int)$_GET['leger_sem'] >= 1 && (int)$_GET['leger_sem'] <= 6 ? (int)$_GET['leger_sem'] : 1;
$eval_pkl_sem_target = function_exists('pkl_get_leger_semester') ? pkl_get_leger_semester($conn) : 5;
$eval_pkl_mapel_id = function_exists('pkl_get_mapel_id') ? pkl_get_mapel_id($conn) : 0;
if ($eval_pkl_mapel_id <= 0) {
    if ($rPm = @$conn->query("SELECT id_mapel FROM mapel WHERE LOWER(nama_mapel) LIKE '%pkl%' OR LOWER(nama_mapel) LIKE '%praktik kerja%' OR LOWER(nama_mapel) LIKE '%praktek kerja%' LIMIT 1")) {
        if ($rpmRow = $rPm->fetch_assoc()) $eval_pkl_mapel_id = (int)$rpmRow['id_mapel'];
    }
}
$eval_leger_rows = [];
if ($eval_leger_kelas > 0) {
    // 1. Ambil daftar siswa pada kelas terpilih
    $siswa_leger_map = [];
    if ($stSw = @$conn->prepare("SELECT id_siswa, nama_siswa, nis FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa ASC")) {
        $stSw->bind_param('i', $eval_leger_kelas);
        if ($stSw->execute()) {
            $resSw = $stSw->get_result();
            while ($rs = $resSw->fetch_assoc()) {
                $sid = (int)$rs['id_siswa'];
                $siswa_leger_map[$sid] = [
                    'id_siswa' => $sid,
                    'nama_siswa' => (string)$rs['nama_siswa'],
                    'nis' => (string)($rs['nis'] ?? ''),
                    'mapel_vals' => [],
                    'nilai_pkl' => null,
                ];
            }
        }
        $stSw->close();
    }

    if (!empty($siswa_leger_map)) {
        $sidsIn = implode(',', array_map('intval', array_keys($siswa_leger_map)));

        // 2. Ambil nilai dari tb_leger_nilai untuk semester terpilih (MAX per mapel agar sinkron dengan pages/leger/index.php)
        if ($stLn = @$conn->prepare("
            SELECT id_siswa, id_pelajaran, MAX(nilai) AS nilai_max
            FROM tb_leger_nilai
            WHERE semester = ? AND id_siswa IN ({$sidsIn}) AND nilai IS NOT NULL AND nilai > 0
            GROUP BY id_siswa, id_pelajaran
        ")) {
            $stLn->bind_param('i', $eval_leger_sem);
            if ($stLn->execute()) {
                $resLn = $stLn->get_result();
                while ($rln = $resLn->fetch_assoc()) {
                    $sid = (int)$rln['id_siswa'];
                    $mid = (int)$rln['id_pelajaran'];
                    $val = (float)$rln['nilai_max'];
                    if (isset($siswa_leger_map[$sid]) && $val > 0) {
                        $siswa_leger_map[$sid]['mapel_vals'][$mid] = $val;
                        if ($eval_pkl_mapel_id > 0 && $mid === $eval_pkl_mapel_id) {
                            $siswa_leger_map[$sid]['nilai_pkl'] = $val;
                        }
                    }
                }
            }
            $stLn->close();
        }

        // 3. Jika semester ini adalah semester target PKL (default Sem 5), gabungkan juga nilai PKL dari data_pkl / pkl_nilai_capaian
        //    agar 100% sinkron dengan pages/leger/index.php meskipun belum disinkron massal ke tb_leger_nilai
        if ($eval_leger_sem === $eval_pkl_sem_target) {
            $resPklLg = @$conn->query("
                SELECT dp.id_siswa,
                       dp.nilai_pkl,
                       (SELECT AVG(pnc.nilai) FROM pkl_nilai_capaian pnc WHERE pnc.id_pkl = dp.id_pkl AND pnc.nilai IS NOT NULL) AS avg_cap
                FROM data_pkl dp
                WHERE dp.id_siswa IN ({$sidsIn})
            ");
            if ($resPklLg) {
                while ($rp = $resPklLg->fetch_assoc()) {
                    $sid = (int)$rp['id_siswa'];
                    if (!isset($siswa_leger_map[$sid])) continue;
                    $pklVal = null;
                    if ($rp['nilai_pkl'] !== null && $rp['nilai_pkl'] !== '' && is_numeric($rp['nilai_pkl']) && (float)$rp['nilai_pkl'] > 0) {
                        $pklVal = (float)$rp['nilai_pkl'];
                    } elseif ($rp['avg_cap'] !== null && is_numeric($rp['avg_cap']) && (float)$rp['avg_cap'] > 0) {
                        $pklVal = round((float)$rp['avg_cap'], 2);
                    }
                    if ($pklVal !== null && $pklVal > 0) {
                        $pklKey = $eval_pkl_mapel_id > 0 ? $eval_pkl_mapel_id : -9999;
                        if (!isset($siswa_leger_map[$sid]['mapel_vals'][$pklKey]) || $siswa_leger_map[$sid]['mapel_vals'][$pklKey] <= 0) {
                            $siswa_leger_map[$sid]['mapel_vals'][$pklKey] = $pklVal;
                        }
                        if ($siswa_leger_map[$sid]['nilai_pkl'] === null || $siswa_leger_map[$sid]['nilai_pkl'] <= 0) {
                            $siswa_leger_map[$sid]['nilai_pkl'] = $pklVal;
                        }
                    }
                }
            }
        }

        // 4. Hitung ringkasan, hitung ranking berdasarkan rata-rata, namun tampilkan tabel urut abjad A -> Z
        foreach ($siswa_leger_map as $smRow) {
            $vals = array_values($smRow['mapel_vals']);
            $cnt = count($vals);
            $tot = $cnt > 0 ? round(array_sum($vals), 1) : null;
            $avg = $cnt > 0 ? round(array_sum($vals) / $cnt, 2) : null;
            $eval_leger_rows[] = [
                'id_siswa' => $smRow['id_siswa'],
                'nama_siswa' => $smRow['nama_siswa'],
                'nis' => $smRow['nis'],
                'jml_mapel' => $cnt,
                'nilai_pkl' => $smRow['nilai_pkl'],
                'total_nilai' => $tot,
                'rata_rata' => $avg,
                'rank' => null,
            ];
        }

        // Hitung peringkat (Rank) berdasarkan rata-rata tertinggi (hanya untuk siswa yang punya nilai)
        $rank_pool = array_filter($eval_leger_rows, function ($r) {
            return $r['rata_rata'] !== null;
        });
        usort($rank_pool, function ($a, $b) {
            if ($a['rata_rata'] !== $b['rata_rata']) return $b['rata_rata'] <=> $a['rata_rata'];
            if (($a['total_nilai'] ?? 0) !== ($b['total_nilai'] ?? 0)) return ($b['total_nilai'] ?? 0) <=> ($a['total_nilai'] ?? 0);
            return strcasecmp($a['nama_siswa'], $b['nama_siswa']);
        });
        $rank_by_siswa = [];
        $rk_pos = 1;
        foreach ($rank_pool as $rpItem) {
            $rank_by_siswa[$rpItem['id_siswa']] = $rk_pos++;
        }
        foreach ($eval_leger_rows as &$erRow) {
            $erRow['rank'] = $rank_by_siswa[$erRow['id_siswa']] ?? null;
        }
        unset($erRow);

        // Urutkan tampilan tabel selalu konsisten A -> Z di semua semester
        usort($eval_leger_rows, function ($a, $b) {
            return strcasecmp($a['nama_siswa'], $b['nama_siswa']);
        });
    }
}
}

$mon_tahun_options = []; $mon_rows = []; $mon_stat = ["total"=>0,"lengkap"=>0,"sebagian"=>0,"belum"=>0];
if ($kr_need(["shell", "eval_monitoring"])) {
// 8B. Monitoring Mapping Guru di Kelas & Keterisian Nilai (Evaluasi -> Monitoring Nilai)
$mon_tahun_options = [];
if ($resTaM = @$conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC")) {
    while ($rtm = $resTaM->fetch_assoc()) {
        $tv = trim((string)$rtm['tahun_ajaran']);
        if ($tv !== '' && !in_array($tv, $mon_tahun_options, true)) $mon_tahun_options[] = $tv;
    }
}
if ($resTaL = @$conn->query("SELECT DISTINCT TRIM(tahun_pelajaran) AS tp FROM tb_leger_nilai WHERE tahun_pelajaran IS NOT NULL AND TRIM(tahun_pelajaran) <> '' ORDER BY tp DESC")) {
    while ($rtl = $resTaL->fetch_assoc()) {
        $tv = trim((string)$rtl['tp']);
        if ($tv !== '' && !in_array($tv, $mon_tahun_options, true)) $mon_tahun_options[] = $tv;
    }
}
$mon_tahun_now = (int)date('Y');
for ($ty = $mon_tahun_now - 2; $ty <= $mon_tahun_now + 1; $ty++) {
    $tp_v = $ty . '/' . ($ty + 1);
    if (!in_array($tp_v, $mon_tahun_options, true)) $mon_tahun_options[] = $tp_v;
}
if (!in_array($tahun_aktif, $mon_tahun_options, true)) {
    array_unshift($mon_tahun_options, $tahun_aktif);
}

$mon_ta = (isset($_GET['mon_ta']) && ($_GET['mon_ta'] === 'all' || in_array($_GET['mon_ta'], $mon_tahun_options, true)))
    ? (string)$_GET['mon_ta']
    : $tahun_aktif;
$allowed_mon_sem = ['all', 'ganjil', 'genap', '1', '2', '3', '4', '5', '6'];
$mon_sem = isset($_GET['mon_sem']) && in_array((string)$_GET['mon_sem'], $allowed_mon_sem, true) ? (string)$_GET['mon_sem'] : 'all';
$mon_kelas = isset($_GET['mon_kelas']) ? (int)$_GET['mon_kelas'] : 0;

$mon_sem_labels = [
    'all' => 'All Semester (1–6)',
    'ganjil' => 'Ganjil (X:1, XI:3, XII:5)',
    'genap' => 'Genap (X:2, XI:4, XII:6)',
    '1' => 'Semester 1',
    '2' => 'Semester 2',
    '3' => 'Semester 3',
    '4' => 'Semester 4',
    '5' => 'Semester 5',
    '6' => 'Semester 6',
];
$mon_sem_label_aktif = $mon_sem_labels[$mon_sem] ?? ('Smt ' . $mon_sem);

$mon_siswa_per_kelas = [];
foreach ($daftar_kelas as $dk_m) {
    $mon_siswa_per_kelas[(int)$dk_m['id_kelas']] = (int)$dk_m['jml_siswa'];
}

$mon_nilai_stats = [];
$mon_sem_where = '';
if ($mon_sem === 'ganjil') {
    $mon_sem_where = " AND ln.semester IN (1, 3, 5)";
} elseif ($mon_sem === 'genap') {
    $mon_sem_where = " AND ln.semester IN (2, 4, 6)";
} elseif (in_array($mon_sem, ['1', '2', '3', '4', '5', '6'], true)) {
    $mon_sem_where = " AND ln.semester = " . (int)$mon_sem;
}

$mon_ta_where = ($mon_ta !== 'all') ? " AND TRIM(ln.tahun_pelajaran) = ?" : "";
$stMonN = @$conn->prepare("
    SELECT s.id_kelas, ln.id_pelajaran,
           COUNT(DISTINCT ln.id_siswa) AS jml_terisi,
           ROUND(AVG(ln.nilai), 1) AS rata_nilai,
           GROUP_CONCAT(DISTINCT ln.semester ORDER BY ln.semester ASC SEPARATOR ', ') AS sem_terisi
    FROM tb_leger_nilai ln
    INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
    WHERE ln.nilai IS NOT NULL
      AND ln.nilai > 0
      $mon_ta_where
      $mon_sem_where
    GROUP BY s.id_kelas, ln.id_pelajaran
");
if ($stMonN) {
    if ($mon_ta !== 'all') {
        $stMonN->bind_param('s', $mon_ta);
    }
    if ($stMonN->execute()) {
        $resMonN = $stMonN->get_result();
        while ($rmn = $resMonN->fetch_assoc()) {
            $mon_nilai_stats[(int)$rmn['id_kelas']][(int)$rmn['id_pelajaran']] = [
                'jml_terisi' => (int)$rmn['jml_terisi'],
                'rata_nilai' => $rmn['rata_nilai'] !== null ? (float)$rmn['rata_nilai'] : null,
                'sem_terisi' => (string)($rmn['sem_terisi'] ?? ''),
            ];
        }
    }
    $stMonN->close();
}

$mon_rows = [];
$mon_stat = ['total' => 0, 'lengkap' => 0, 'sebagian' => 0, 'belum' => 0];
foreach ($daftar_pengampu as $pg_m) {
    $kid_m = (int)$pg_m['id_kelas'];
    $mid_m = (int)$pg_m['id_mapel'];
    if ($mon_kelas > 0 && $kid_m !== $mon_kelas) continue;
    $tot_sw = $mon_siswa_per_kelas[$kid_m] ?? 0;
    $st_cell = $mon_nilai_stats[$kid_m][$mid_m] ?? ['jml_terisi' => 0, 'rata_nilai' => null, 'sem_terisi' => ''];
    $terisi_m = $st_cell['jml_terisi'];
    if ($terisi_m <= 0) {
        $st_kirim = 'belum';
        $mon_stat['belum']++;
    } elseif ($tot_sw > 0 && $terisi_m >= $tot_sw) {
        $st_kirim = 'lengkap';
        $mon_stat['lengkap']++;
    } else {
        $st_kirim = 'sebagian';
        $mon_stat['sebagian']++;
    }
    $mon_stat['total']++;
    $mon_rows[] = [
        'nama_kelas' => $pg_m['nama_kelas'],
        'nama_mapel' => $pg_m['nama_mapel'],
        'nama_guru' => $pg_m['nama_guru'],
        'jml_terisi' => $terisi_m,
        'jml_siswa' => $tot_sw,
        'rata_nilai' => $st_cell['rata_nilai'],
        'sem_terisi' => $st_cell['sem_terisi'],
        'status_kirim' => $st_kirim,
    ];
}
usort($mon_rows, function ($a, $b) {
    $c = strcmp($a['nama_kelas'], $b['nama_kelas']);
    return $c !== 0 ? $c : strcmp($a['nama_mapel'], $b['nama_mapel']);
});
}

$tab_titles = [
    'beranda' => 'Beranda — Dashboard Kurikulum',
    'rapor' => 'Rapor Pendidikan — Input & PBD',
    'spmi' => 'Rapor Pendidikan — Analisis SPMI (PPEPP)',
    'rkas' => 'Rapor Pendidikan — Rencana RKAS (PBD & ARKAS)',
    'mapel' => 'Manajemen Pelajaran — Mata Pelajaran',
    'mapel_tingkat' => 'Manajemen Pelajaran — Mapel per Tingkat Kelas',
    'kategori_mapel' => 'Manajemen Pelajaran — Kategori Pelajaran',
    'kelas' => 'Manajemen Pelajaran — Data Kelas',
    'mapping_kelas' => 'Manajemen Pelajaran — Mapping Kelas & Walas',
    'pengampu' => 'Manajemen Pelajaran — Mapping Pengampu',
    'jadwal' => 'Manajemen Pelajaran — Generate Jadwal',
    'eval_monitoring' => 'Evaluasi — Monitoring Mapping Guru & Keterisian Nilai',
    'eval_semester' => 'Evaluasi — Manajemen Nilai Semester',
    'eval_us' => 'Evaluasi — Ujian Sekolah (US)',
    'eval_praktek' => 'Evaluasi — Ujian Praktek',
    'eval_leger' => 'Evaluasi — Leger Nilai',
    'eval_kunci_walas' => 'Evaluasi — Kunci Pengiriman Nilai Walas',
    'eval_kunci_guru' => 'Evaluasi — Kunci Pengiriman Nilai Guru',
    'kokurikuler' => 'Kokurikuler — Manajemen Kegiatan Kokurikuler',
    'data_siswa' => 'Data Siswa — Daftar Siswa, Kelas & Wali Kelas',
    'guru_favorit' => 'Guru Favorit Bulan Ini — Rekap Pilihan Siswa',
    'kotak_saran'  => 'Kotak Saran Siswa — Bidang Kurikulum',
    'pantun'       => 'Manajemen Pantun Penyemangat SMK',
    'ews'          => 'Deteksi Presensi Siswa (ML / EWS)',
    'eval_rapor' => 'Evaluasi — Manajemen Rapor',
];

$gf_bulan_aktif = date("Y-m"); $gf_bulan = isset($_GET["gf_bulan"]) ? trim((string)$_GET["gf_bulan"]) : $gf_bulan_aktif;
$gf_bulan_opts = [$gf_bulan_aktif]; $gf_ranking = []; $gf_recent_votes = []; $gf_total_suara = 0;
if ($kr_need(["guru_favorit"])) {
// Rekap Guru Favorit Bulan Ini (dari Kotak Saran Siswa)
$gf_bulan_aktif = date('Y-m');
$gf_bulan = isset($_GET['gf_bulan']) ? trim((string)$_GET['gf_bulan']) : $gf_bulan_aktif;
if ($gf_bulan !== 'all' && !preg_match('/^\d{4}-\d{2}$/', $gf_bulan)) {
    $gf_bulan = $gf_bulan_aktif;
}
$gf_bulan_opts = [$gf_bulan_aktif];
if ($r_gfb = @$conn->query("
    SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') AS ym
    FROM bk_kotak_saran
    WHERE id_guru_favorit IS NOT NULL AND id_guru_favorit > 0
    ORDER BY ym DESC
")) {
    while ($row_b = $r_gfb->fetch_assoc()) {
        $ym = (string)($row_b['ym'] ?? '');
        if ($ym !== '' && !in_array($ym, $gf_bulan_opts, true)) {
            $gf_bulan_opts[] = $ym;
        }
    }
}
rsort($gf_bulan_opts);

$gf_nama_bulan_id = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
];
$gf_fmt_bulan = function (string $ym) use ($gf_nama_bulan_id): string {
    if ($ym === 'all') return 'Semua Bulan';
    $parts = explode('-', $ym);
    if (count($parts) === 2) {
        $bln = $gf_nama_bulan_id[$parts[1]] ?? $parts[1];
        return $bln . ' ' . $parts[0];
    }
    return $ym;
};
$gf_periode_label = $gf_fmt_bulan($gf_bulan);

$gf_rekap_rows = [];
$gf_total_suara = 0;
$gf_total_siswa_unik = 0;
$gf_where_period = ($gf_bulan === 'all') ? '' : " AND DATE_FORMAT(ks.created_at, '%Y-%m') = ? ";

$sql_gf_rekap = "
    SELECT
        ks.id_guru_favorit AS id_guru,
        COALESCE(NULLIF(TRIM(g.nama_guru), ''), ks.nama_guru_favorit, CONCAT('Guru #', ks.id_guru_favorit)) AS nama_guru,
        COUNT(*) AS total_suara,
        COUNT(DISTINCT ks.id_siswa) AS siswa_unik,
        COUNT(DISTINCT CASE WHEN ks.id_kelas > 0 THEN ks.id_kelas END) AS jml_kelas,
        ROUND(AVG((ks.skor_kelas_aman + ks.skor_tanpa_hukuman + ks.skor_berani_bertanya + ks.skor_respon_guru) / 4), 2) AS avg_kenyamanan,
        MAX(ks.created_at) AS terakhir_dipilih
    FROM bk_kotak_saran ks
    LEFT JOIN guru g ON g.id_guru = ks.id_guru_favorit
    WHERE ks.id_guru_favorit IS NOT NULL AND ks.id_guru_favorit > 0
    {$gf_where_period}
    GROUP BY ks.id_guru_favorit, nama_guru
    ORDER BY total_suara DESC, siswa_unik DESC, nama_guru ASC
";
if ($st_gf = @$conn->prepare($sql_gf_rekap)) {
    if ($gf_bulan !== 'all') {
        $st_gf->bind_param('s', $gf_bulan);
    }
    if ($st_gf->execute()) {
        $res_gf_r = $st_gf->get_result();
        while ($rg = $res_gf_r->fetch_assoc()) {
            $gf_rekap_rows[] = $rg;
            $gf_total_suara += (int)$rg['total_suara'];
        }
    }
    $st_gf->close();
}

$sql_gf_unik = "
    SELECT COUNT(DISTINCT ks.id_siswa) AS c
    FROM bk_kotak_saran ks
    WHERE ks.id_guru_favorit IS NOT NULL AND ks.id_guru_favorit > 0
    {$gf_where_period}
";
if ($st_gfu = @$conn->prepare($sql_gf_unik)) {
    if ($gf_bulan !== 'all') {
        $st_gfu->bind_param('s', $gf_bulan);
    }
    if ($st_gfu->execute() && ($ru = $st_gfu->get_result()->fetch_assoc())) {
        $gf_total_siswa_unik = (int)($ru['c'] ?? 0);
    }
    $st_gfu->close();
}

$gf_recent_votes = [];
$sql_gf_recent = "
    SELECT
        ks.id_saran, ks.is_anonim, ks.mapel_terkait, ks.saran_masukan, ks.created_at,
        COALESCE(NULLIF(TRIM(g.nama_guru), ''), ks.nama_guru_favorit, CONCAT('Guru #', ks.id_guru_favorit)) AS nama_guru,
        s.nama_siswa, k.nama_kelas
    FROM bk_kotak_saran ks
    LEFT JOIN guru g ON g.id_guru = ks.id_guru_favorit
    LEFT JOIN tb_siswa s ON s.id_siswa = ks.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = COALESCE(NULLIF(ks.id_kelas, 0), s.id_kelas)
    WHERE ks.id_guru_favorit IS NOT NULL AND ks.id_guru_favorit > 0
    {$gf_where_period}
    ORDER BY ks.created_at DESC
    LIMIT 25
";
if ($st_gfr = @$conn->prepare($sql_gf_recent)) {
    if ($gf_bulan !== 'all') {
        $st_gfr->bind_param('s', $gf_bulan);
    }
    if ($st_gfr->execute()) {
        $res_gfr = $st_gfr->get_result();
        while ($rr = $res_gfr->fetch_assoc()) {
            $gf_recent_votes[] = $rr;
        }
    }
    $st_gfr->close();
}
} elseif ($kr_need(["shell"])) {
    try {
        $ymEsc = $conn->real_escape_string($gf_bulan_aktif);
        if ($rGfC = $conn->query("SELECT COUNT(*) AS c FROM bk_kotak_saran WHERE id_guru_favorit IS NOT NULL AND id_guru_favorit > 0 AND DATE_FORMAT(created_at, '%Y-%m') = '{$ymEsc}'")) {
            $gf_total_suara = (int)($rGfC->fetch_assoc()['c'] ?? 0);
        }
    } catch (Throwable $e) {
        $gf_total_suara = 0;
    }
}

$kr_saran_baru_count = 0;
if ($kr_need(["shell", "kotak_saran"])) {
    $kr_saran_baru_count = bk_saran_count_unit_new($conn, 'kurikulum');
}

$ews_result = ['summary' => [], 'items' => []];
$daftar_kelas_ews = [];
$ews_weekly_history = [];
if ($kr_need(["ews"])) {
    require_once dirname(__DIR__, 3) . '/includes/bk_ews_ml_helper.php';
    $ews_result = bk_ews_analyze($conn);
    $daftar_kelas_ews = $daftar_kelas;
    $ews_weekly_history = bk_ews_get_weekly_history($conn, 8);
} elseif ($kr_need(["beranda"])) {
    require_once dirname(__DIR__, 3) . '/includes/bk_ews_ml_helper.php';
    $ews_weekly_history = bk_ews_get_weekly_history($conn, 8);
    $lastWkKr = !empty($ews_weekly_history) ? $ews_weekly_history[count($ews_weekly_history) - 1] : null;
    if (!$lastWkKr || (int)($lastWkKr['total_dianalisis'] ?? 0) === 0) {
        bk_ews_analyze($conn);
        $ews_weekly_history = bk_ews_get_weekly_history($conn, 8);
    }
}

$kr_guru_monthly = ['selected_ta' => '', 'ta_options' => [], 'rows' => [], 'avg_agregat' => 0, 'trend_label' => '-', 'trend_color' => '#64748b', 'bulan_aktif' => 0];
$kr_print_signatories = ['kepsek_nama' => '', 'kepsek_nip' => '', 'pelapor_nama' => '', 'pelapor_nip' => ''];
if ($kr_need(["beranda"])) {
    require_once dirname(__DIR__, 3) . '/includes/sdm_guru_monthly_helper.php';
    $kr_guru_monthly = sdm_get_monthly_guru_resume($conn, trim((string)($_GET['kr_ta_guru'] ?? '')));

    // Ambil Kepala Sekolah aktif & identitas pelapor Kurikulum yang login untuk fitur Cetak Grafik Beranda
    try {
        $chkSrKr = @$conn->query("SHOW TABLES LIKE 'tb_setting_rapor'");
        if ($chkSrKr && $chkSrKr->num_rows > 0) {
            $resSrKr = @$conn->query("SELECT kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1");
            if ($resSrKr && ($rowSrKr = $resSrKr->fetch_assoc())) {
                $kr_print_signatories['kepsek_nama'] = trim((string)($rowSrKr['kepala_sekolah'] ?? ''));
                $kr_print_signatories['kepsek_nip']  = trim((string)($rowSrKr['nip_kepala'] ?? ''));
            }
        }
    } catch (Throwable $e) {
    }
    $kr_print_signatories['pelapor_nama'] = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['username'] ?? 'Wakasek Kurikulum')));
    $idGuruKr = (int)($_SESSION['id_guru'] ?? 0);
    if ($idGuruKr > 0 && ($stGK = @$conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1"))) {
        $stGK->bind_param('i', $idGuruKr);
        if ($stGK->execute() && ($rgk = $stGK->get_result()->fetch_assoc())) {
            if (!empty(trim((string)($rgk['nama_guru'] ?? '')))) {
                $kr_print_signatories['pelapor_nama'] = trim((string)$rgk['nama_guru']);
            }
            $nipK = trim((string)($rgk['nip'] ?? ''));
            if ($nipK !== '' && strpos($nipK, '@') === false) {
                $kr_print_signatories['pelapor_nip'] = $nipK;
            }
        }
        $stGK->close();
    }
}

$daftar_kokurikuler = kokurikuler_get_list($conn, false);
$kunci_walas_cfg = kunci_nilai_walas_get_config($conn);
$kunci_walas_mode = $kunci_walas_cfg['mode'];
$kunci_walas_allowed_ids = $kunci_walas_cfg['allowed_ids'];
if ($kunci_walas_mode === 'dikunci_semua') {
    $kunci_walas_locked_count = count($daftar_kelas);
} elseif ($kunci_walas_mode === 'tertentu') {
    $kunci_walas_locked_count = 0;
    foreach ($daftar_kelas as $kl_lk) {
        if (!in_array((int)$kl_lk['id_kelas'], $kunci_walas_allowed_ids, true)) {
            $kunci_walas_locked_count++;
        }
    }
} else {
    $kunci_walas_locked_count = 0;
}
$kunci_guru_cfg = kunci_nilai_guru_get_config($conn);
$kunci_guru_mode = $kunci_guru_cfg['mode'];
$pkl_leger_semester_cfg = pkl_get_leger_semester_setting($conn);
$kunci_guru_allowed_ids = $kunci_guru_cfg['allowed_ids'];
if ($kunci_guru_mode === 'dikunci_semua') {
    $kunci_guru_locked_count = count($daftar_guru);
} elseif ($kunci_guru_mode === 'tertentu') {
    $kunci_guru_locked_count = 0;
    foreach ($daftar_guru as $gr_lk) {
        if (!in_array((int)$gr_lk['id_guru'], $kunci_guru_allowed_ids, true)) {
            $kunci_guru_locked_count++;
        }
    }
} else {
    $kunci_guru_locked_count = 0;
}
$kr_total_siswa = 0;
if ($rTotSw = @$conn->query("SELECT COUNT(*) AS c FROM tb_siswa")) {
    $kr_total_siswa = (int)($rTotSw->fetch_assoc()['c'] ?? 0);
}

$br_siswa_avg = []; $br_avg_sekolah = 0.0; $br_top_sekolah = []; $br_per_angkatan = []; $br_per_jurusan = []; $br_per_kelas = []; $br_leger_tahun_label = "";
if ($kr_need(["beranda"])) {
// =========================================================================
// DATA BERANDA KURIKULUM: SISWA TERBAIK PER SEKOLAH, PER ANGKATAN, PER JURUSAN & PER KELAS
// =========================================================================
$br_tp_req = isset($_GET['br_tp']) ? trim((string)$_GET['br_tp']) : $tahun_aktif;
if ($br_tp_req !== 'all' && $br_tp_req !== '' && !in_array($br_tp_req, $mon_tahun_options, true)) {
    $br_tp_req = $tahun_aktif;
}
$br_sem_req = isset($_GET['br_sem']) ? trim((string)$_GET['br_sem']) : 'all';
if (!in_array($br_sem_req, ['all', '1', '2', '3', '4', '5', '6'], true)) {
    $br_sem_req = 'all';
}

$br_kelas_walas_map = [];
foreach ($daftar_kelas as $kl_w) {
    $br_kelas_walas_map[(int)$kl_w['id_kelas']] = trim((string)($kl_w['nama_walas'] ?? ''));
}

$br_run_ranking = function (string $tpFilter, string $semFilter) use ($conn): array {
    $out = [];
    $w = ["ln.nilai IS NOT NULL", "ln.nilai > 0"];
    $p = [];
    $t = '';
    if ($tpFilter !== '' && $tpFilter !== 'all') {
        $w[] = "TRIM(ln.tahun_pelajaran) = ?";
        $p[] = $tpFilter;
        $t .= 's';
    }
    if ($semFilter !== '' && $semFilter !== 'all') {
        $w[] = "ln.semester = ?";
        $p[] = (int)$semFilter;
        $t .= 'i';
    }
    $sql = "
        SELECT
            s.id_siswa,
            s.nama_siswa,
            s.nis,
            k.id_kelas,
            k.nama_kelas,
            COALESCE(k.id_jurusan, 0) AS id_jurusan,
            COALESCE(j.nama_jurusan, 'Lainnya') AS nama_jurusan,
            ROUND(AVG(ln.nilai), 2) AS rata_nilai,
            COUNT(ln.id_leger) AS jml_nilai
        FROM tb_leger_nilai ln
        INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
        INNER JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
        WHERE " . implode(' AND ', $w) . "
        GROUP BY s.id_siswa, s.nama_siswa, s.nis, k.id_kelas, k.nama_kelas, k.id_jurusan, j.nama_jurusan
        ORDER BY rata_nilai DESC, jml_nilai DESC, s.nama_siswa ASC
    ";
    $st = @$conn->prepare($sql);
    if ($st) {
        if (!empty($p)) $st->bind_param($t, ...$p);
        if ($st->execute()) {
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) $out[] = $r;
        }
        $st->close();
    }
    return $out;
};

$br_siswa_avg = $br_run_ranking($br_tp_req, $br_sem_req);
$br_tp_label = ($br_tp_req === 'all' || $br_tp_req === '') ? 'Semua Tahun Pelajaran' : ('TP ' . $br_tp_req);
if (empty($br_siswa_avg) && !isset($_GET['br_tp']) && $br_tp_req !== 'all') {
    // Fallback otomatis ke semua tahun jika tahun aktif belum memiliki nilai leger
    $br_siswa_avg = $br_run_ranking('all', $br_sem_req);
    if (!empty($br_siswa_avg)) {
        $br_tp_req = 'all';
        $br_tp_label = 'Semua Tahun Pelajaran';
    }
}
$br_sem_label = $br_sem_req === 'all' ? 'Semua Semester' : ('Semester ' . $br_sem_req);

$br_avg_sekolah = 0.0;
$br_best_sekolah = array_slice($br_siswa_avg, 0, 5);
$br_best_angkatan = [
    'X'   => ['sum' => 0.0, 'cnt' => 0, 'avg' => 0.0, 'best' => null],
    'XI'  => ['sum' => 0.0, 'cnt' => 0, 'avg' => 0.0, 'best' => null],
    'XII' => ['sum' => 0.0, 'cnt' => 0, 'avg' => 0.0, 'best' => null],
];
$br_best_jurusan = [];
$br_best_kelas   = [];

if (!empty($br_siswa_avg)) {
    $sumSek = 0.0;
    foreach ($br_siswa_avg as $sr) {
        $val = (float)$sr['rata_nilai'];
        $sumSek += $val;

        $nk = trim((string)$sr['nama_kelas']);
        $angk = '';
        if (preg_match('/^(XII|XI|X)\b/i', $nk, $ma)) {
            $angk = strtoupper($ma[1]);
        } elseif (preg_match('/^(12|11|10)\b/', $nk, $ma2)) {
            $mapA = ['10' => 'X', '11' => 'XI', '12' => 'XII'];
            $angk = $mapA[$ma2[1]] ?? '';
        }
        if ($angk !== '' && isset($br_best_angkatan[$angk])) {
            $br_best_angkatan[$angk]['sum'] += $val;
            $br_best_angkatan[$angk]['cnt']++;
            if ($br_best_angkatan[$angk]['best'] === null) {
                $br_best_angkatan[$angk]['best'] = $sr;
            }
        }

        // Per Jurusan
        $idj = (int)$sr['id_jurusan'];
        $nmj = trim((string)$sr['nama_jurusan']) ?: 'Lainnya';
        if (!isset($br_best_jurusan[$idj])) {
            $br_best_jurusan[$idj] = [
                'id_jurusan'   => $idj,
                'nama_jurusan' => $nmj,
                'sum'          => 0.0,
                'cnt'          => 0,
                'avg'          => 0.0,
                'top3'         => [],
            ];
        }
        $br_best_jurusan[$idj]['sum'] += $val;
        $br_best_jurusan[$idj]['cnt']++;
        if (count($br_best_jurusan[$idj]['top3']) < 3) {
            $br_best_jurusan[$idj]['top3'][] = $sr;
        }

        // Per Kelas
        $idk = (int)$sr['id_kelas'];
        if (!isset($br_best_kelas[$idk])) {
            $br_best_kelas[$idk] = [
                'id_kelas'     => $idk,
                'nama_kelas'   => $nk,
                'tingkat'      => $angk,
                'id_jurusan'   => $idj,
                'nama_jurusan' => $nmj,
                'nama_walas'   => $br_kelas_walas_map[$idk] ?? '',
                'sum'          => 0.0,
                'cnt'          => 0,
                'avg'          => 0.0,
                'best'         => $sr,
            ];
        }
        $br_best_kelas[$idk]['sum'] += $val;
        $br_best_kelas[$idk]['cnt']++;
    }

    $br_avg_sekolah = round($sumSek / count($br_siswa_avg), 2);
    foreach ($br_best_angkatan as $ak => $ad) {
        if ($ad['cnt'] > 0) $br_best_angkatan[$ak]['avg'] = round($ad['sum'] / $ad['cnt'], 2);
    }
    foreach ($br_best_jurusan as $idj => $jd) {
        if ($jd['cnt'] > 0) $br_best_jurusan[$idj]['avg'] = round($jd['sum'] / $jd['cnt'], 2);
    }
    uasort($br_best_jurusan, function ($a, $b) {
        return strcmp($a['nama_jurusan'], $b['nama_jurusan']);
    });
    foreach ($br_best_kelas as $idk => $kd) {
        if ($kd['cnt'] > 0) $br_best_kelas[$idk]['avg'] = round($kd['sum'] / $kd['cnt'], 2);
    }
    uasort($br_best_kelas, function ($a, $b) {
        return strnatcasecmp($a['nama_kelas'], $b['nama_kelas']);
    });
}
}

$br_abs_range = isset($_GET["br_abs"]) ? trim((string)$_GET["br_abs"]) : "30"; $abs_kelas_data = []; $abs_kelas_top = null; $abs_kelas_low = null;
if ($kr_need(["beranda"])) {
// Data Grafik Kelas Paling Rajin Kirim Absen (dari tabel absensi)
$br_abs_range = isset($_GET['br_abs']) ? trim((string)$_GET['br_abs']) : '30';
if (!in_array($br_abs_range, ['7', '30', '90', 'all'], true)) {
    $br_abs_range = '30';
}
$br_abs_labels = [
    '7'   => '7 Hari Terakhir',
    '30'  => '30 Hari Terakhir',
    '90'  => '90 Hari Terakhir',
    'all' => 'Semua Waktu',
];
$br_abs_label = $br_abs_labels[$br_abs_range] ?? '30 Hari Terakhir';
$br_abs_rows  = [];

$runAbsenRajin = function (string $range) use ($conn, $br_kelas_walas_map): array {
    $out = [];
    $dateCond = '';
    $sinceDate = '';
    if ($range !== 'all') {
        $days = max(1, (int)$range);
        $sinceDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $dateCond = " AND a.tanggal >= ?";
    }
    $sql = "
        SELECT
            k.id_kelas,
            k.nama_kelas,
            COALESCE(j.nama_jurusan, 'Lainnya') AS nama_jurusan,
            COUNT(DISTINCT a.tanggal) AS jml_hari,
            MAX(a.tanggal) AS terakhir_kirim
        FROM tb_kelas k
        LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
        LEFT JOIN tb_siswa s ON s.id_kelas = k.id_kelas
        LEFT JOIN absensi a ON a.id_siswa = s.id_siswa $dateCond
        GROUP BY k.id_kelas, k.nama_kelas, j.nama_jurusan
        ORDER BY jml_hari DESC, terakhir_kirim DESC, k.nama_kelas ASC
    ";
    $st = @$conn->prepare($sql);
    if ($st) {
        if ($sinceDate !== '') $st->bind_param('s', $sinceDate);
        if ($st->execute()) {
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) {
                $idk = (int)$r['id_kelas'];
                $r['jml_hari']   = (int)$r['jml_hari'];
                $r['nama_walas'] = $br_kelas_walas_map[$idk] ?? '';
                $out[] = $r;
            }
        }
        $st->close();
    }
    return $out;
};

$br_abs_rows = $runAbsenRajin($br_abs_range);
$br_abs_active_rows = array_values(array_filter($br_abs_rows, function ($r) {
    return (int)$r['jml_hari'] > 0;
}));
if (empty($br_abs_active_rows) && !isset($_GET['br_abs']) && $br_abs_range !== 'all') {
    $br_abs_all_try = $runAbsenRajin('all');
    $br_abs_all_act = array_values(array_filter($br_abs_all_try, function ($r) {
        return (int)$r['jml_hari'] > 0;
    }));
    if (!empty($br_abs_all_act)) {
        $br_abs_rows        = $br_abs_all_try;
        $br_abs_active_rows = $br_abs_all_act;
        $br_abs_range       = 'all';
        $br_abs_label       = $br_abs_labels['all'];
    }
}
$br_abs_top_chart = $br_abs_rows;
$br_abs_top5      = array_slice($br_abs_active_rows, 0, 5);
$br_abs_total_kls = count($br_abs_active_rows);
$br_abs_max_hari  = !empty($br_abs_active_rows) ? (int)$br_abs_active_rows[0]['jml_hari'] : 0;

}
$current_page_title = $tab_titles[$active_tab] ?? "Dashboard Kurikulum";

$rapor_kat_by_kode = []; $daftar_rkas = []; $rkas_stat = ["total_item"=>0,"total_anggaran"=>0,"bos_reguler"=>0,"disetujui"=>0];
if ($kr_need(["rkas"])) {
// Peta cepat kategori capaian Rapor Pendidikan per kode indikator (untuk pewarnaan & filter di RKAS)
$rapor_kat_by_kode = [];
foreach ($daftar_rapor_indikator as $ri_map) {
    $kd_u = strtoupper(trim((string)$ri_map['kode_indikator']));
    if ($kd_u !== '') {
        $rapor_kat_by_kode[$kd_u] = [
            'kategori' => $ri_map['kategori_capaian'] ?: 'Lainnya',
            'skor' => $ri_map['skor_sekarang'] ?: '-',
        ];
    }
}

// 9. Data Rencana RKAS Berbasis Rapor Pendidikan
$daftar_rkas = [];
$rkas_stat = ['total_item' => 0, 'total_anggaran' => 0, 'bos_reguler' => 0, 'disetujui' => 0];
$stRkas = $conn->prepare("SELECT * FROM kurikulum_rkas WHERE tahun_rapor = ? ORDER BY FIELD(triwulan,'TW 1','TW 2','TW 3','TW 4','TW 1-4'), id_rkas ASC");
if ($stRkas) {
    $stRkas->bind_param('s', $selected_rp_year);
    $stRkas->execute();
    $resRkas = $stRkas->get_result();
    while ($rkRow = $resRkas->fetch_assoc()) {
        $daftar_rkas[] = $rkRow;
        $rkas_stat['total_item']++;
        $rkas_stat['total_anggaran'] += (int)$rkRow['total_anggaran'];
        if (stripos($rkRow['sumber_dana'], 'BOS Reguler') !== false) {
            $rkas_stat['bos_reguler'] += (int)$rkRow['total_anggaran'];
        }
        if (in_array($rkRow['status'], ['disetujui', 'terealisasi'], true)) {
            $rkas_stat['disetujui']++;
        }
    }
    $stRkas->close();
}
} elseif ($kr_need(["shell"])) {
    try {
        $yrEsc = $conn->real_escape_string((string)$selected_rp_year);
        if ($rRkC = $conn->query("SELECT COUNT(*) AS c FROM kurikulum_rkas WHERE tahun_rapor = '{$yrEsc}'")) {
            $rkas_stat['total_item'] = (int)($rRkC->fetch_assoc()['c'] ?? 0);
        }
    } catch (Throwable $e) {
        $rkas_stat['total_item'] = 0;
    }
}
