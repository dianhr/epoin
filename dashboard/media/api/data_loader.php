<?php
/**
 * Modular Data Loader — Dashboard Media
 * Hanya memuat query untuk tab yang diminta ($md_load_tabs) agar ringan & cepat.
 */
$md_load_tabs = isset($md_load_tabs) && is_array($md_load_tabs) ? $md_load_tabs : ['shell', $active_tab];
$needShell   = in_array('shell', $md_load_tabs, true);
$needBeranda = in_array('beranda', $md_load_tabs, true);
$needUpload  = in_array('upload', $md_load_tabs, true);
$needDaftar  = in_array('daftar_foto', $md_load_tabs, true);

// 1. KPI Ringkas (sangat ringan, 1 query agregat)
$total_siswa_all  = 0;
$total_sudah_foto = 0;
$total_belum_foto = 0;
$persen_foto      = 0;
if ($needShell || $needBeranda || $needDaftar) {
    if ($rCnt = @$conn->query("SELECT COUNT(*) AS total, SUM(CASE WHEN foto_siswa IS NOT NULL AND TRIM(foto_siswa) != '' THEN 1 ELSE 0 END) AS sudah FROM tb_siswa")) {
        $rowCnt = $rCnt->fetch_assoc();
        $total_siswa_all  = (int)($rowCnt['total'] ?? 0);
        $total_sudah_foto = (int)($rowCnt['sudah'] ?? 0);
        $total_belum_foto = max(0, $total_siswa_all - $total_sudah_foto);
        $persen_foto      = $total_siswa_all > 0 ? round(($total_sudah_foto / $total_siswa_all) * 100, 1) : 0;
    }
}

// 2. Daftar Kelas & Jurusan (menggunakan tabel `jurusan` + `tb_kelas.id_jurusan`, fallback ke ekstraksi nama_kelas)
$semua_kelas = [];
$kelas_to_jurusan = [];
$jurusan_label_map = [];
$daftar_jurusan = [];
$selected_filter_jurusan = '';
if ($needBeranda || $needUpload || $needDaftar) {
    $has_jurusan_table = false;
    if ($rJt = @$conn->query("SHOW TABLES LIKE 'jurusan'")) {
        $has_jurusan_table = ($rJt->num_rows > 0);
    }
    $has_id_jurusan_col = false;
    if ($rIjc = @$conn->query("SHOW COLUMNS FROM tb_kelas LIKE 'id_jurusan'")) {
        $has_id_jurusan_col = ($rIjc->num_rows > 0);
    }

    $jurusan_counts = [];
    if ($has_jurusan_table && $has_id_jurusan_col) {
        $sqlK = "
            SELECT k.id_kelas, k.nama_kelas, k.id_jurusan, j.nama_jurusan
            FROM tb_kelas k
            LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
            ORDER BY k.nama_kelas ASC
        ";
        if ($kelas_list = @$conn->query($sqlK)) {
            while ($k = $kelas_list->fetch_assoc()) {
                $idJ = (int)($k['id_jurusan'] ?? 0);
                $nmJ = trim((string)($k['nama_jurusan'] ?? ''));
                if ($idJ > 0 && $nmJ !== '') {
                    $kode_j = (string)$idJ;
                    $jurusan_label_map[$kode_j] = $nmJ;
                } else {
                    $kode_j = media_extract_jurusan($k['nama_kelas'] ?? '');
                    $jurusan_label_map[$kode_j] = media_label_jurusan($kode_j);
                }
                $k['jurusan_kode'] = $kode_j;
                $k['nama_jurusan'] = $jurusan_label_map[$kode_j];
                $semua_kelas[] = $k;
                $kelas_to_jurusan[$k['nama_kelas']] = $kode_j;
                $jurusan_counts[$kode_j] = ($jurusan_counts[$kode_j] ?? 0) + 1;
            }
        }
    } else {
        $sel_kelas_jurusan = $has_kelas_jurusan_col ? ', jurusan' : '';
        if ($kelas_list = @$conn->query("SELECT id_kelas, nama_kelas $sel_kelas_jurusan FROM tb_kelas ORDER BY nama_kelas ASC")) {
            while ($k = $kelas_list->fetch_assoc()) {
                $kode_j = media_extract_jurusan($k['nama_kelas'] ?? '', $k['jurusan'] ?? '');
                $jurusan_label_map[$kode_j] = media_label_jurusan($kode_j);
                $k['jurusan_kode'] = $kode_j;
                $k['nama_jurusan'] = $jurusan_label_map[$kode_j];
                $semua_kelas[] = $k;
                $kelas_to_jurusan[$k['nama_kelas']] = $kode_j;
                $jurusan_counts[$kode_j] = ($jurusan_counts[$kode_j] ?? 0) + 1;
            }
        }
    }

    foreach ($jurusan_counts as $kode_j => $jml_k) {
        $daftar_jurusan[] = [
            'kode'         => (string)$kode_j,
            'label'        => $jurusan_label_map[$kode_j] ?? media_label_jurusan($kode_j),
            'jumlah_kelas' => $jml_k,
        ];
    }
    usort($daftar_jurusan, static function ($a, $b) {
        return strcmp($a['label'], $b['label']);
    });
    $selected_filter_jurusan = ($selected_filter_kelas !== '' && isset($kelas_to_jurusan[$selected_filter_kelas]))
        ? $kelas_to_jurusan[$selected_filter_kelas]
        : '';
}

// 3. Rekap Kelengkapan Foto Per Jurusan (khusus tab Beranda)
$rekap_jurusan_foto = [];
if ($needBeranda) {
    $sqlRekap = "
        SELECT k.nama_kelas,
               COUNT(s.id_siswa) AS total_siswa,
               SUM(CASE WHEN s.foto_siswa IS NOT NULL AND TRIM(s.foto_siswa) != '' THEN 1 ELSE 0 END) AS sudah_foto
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        GROUP BY k.id_kelas, k.nama_kelas
    ";
    if ($rRek = @$conn->query($sqlRekap)) {
        while ($rw = $rRek->fetch_assoc()) {
            $nmK = (string)($rw['nama_kelas'] ?? '');
            $kode = $kelas_to_jurusan[$nmK] ?? media_extract_jurusan($nmK);
            if (!isset($rekap_jurusan_foto[$kode])) {
                $rekap_jurusan_foto[$kode] = [
                    'kode'  => $kode,
                    'label' => $jurusan_label_map[$kode] ?? media_label_jurusan($kode),
                    'total' => 0,
                    'sudah' => 0,
                ];
            }
            $rekap_jurusan_foto[$kode]['total'] += (int)$rw['total_siswa'];
            $rekap_jurusan_foto[$kode]['sudah'] += (int)$rw['sudah_foto'];
        }
    }
    uasort($rekap_jurusan_foto, static function ($a, $b) {
        return strcmp($a['label'], $b['label']);
    });
    foreach ($rekap_jurusan_foto as &$rj) {
        $rj['belum']  = max(0, $rj['total'] - $rj['sudah']);
        $rj['persen'] = $rj['total'] > 0 ? round(($rj['sudah'] / $rj['total']) * 100, 1) : 0;
    }
    unset($rj);
}

// 4. Data Siswa + Dapodik (HANYA dimuat saat tab Upload dibuka)
$semua_siswa_full = [];
if ($needUpload) {
    $dp_by_nisn = [];
    $dp_by_nipd = [];
    $dp_by_nama = [];
    if (!empty($dp_cols) && ($resDpAll = @$conn->query("SELECT * FROM dapodik_siswa $dp_order_sql"))) {
        while ($dp = $resDpAll->fetch_assoc()) {
            $kNisn = trim((string)($dp['nisn'] ?? ''));
            $kNipd = trim((string)($dp['nipd'] ?? ''));
            $kNama = strtolower(trim((string)($dp['nama'] ?? '')));
            if ($kNisn !== '' && !isset($dp_by_nisn[$kNisn])) $dp_by_nisn[$kNisn] = $dp;
            if ($kNipd !== '' && !isset($dp_by_nipd[$kNipd])) $dp_by_nipd[$kNipd] = $dp;
            if ($kNama !== '' && !isset($dp_by_nama[$kNama])) $dp_by_nama[$kNama] = $dp;
        }
    }

    $sel_nisn_tb = $has_tb_siswa_nisn ? 's.nisn AS nisn_tb' : "'' AS nisn_tb";
    $siswa_list = @$conn->query("SELECT s.id_siswa, s.nis, $sel_nisn_tb, s.nama_siswa, s.foto_siswa, k.nama_kelas AS kelas
                                 FROM tb_siswa s
                                 LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                                 ORDER BY s.nama_siswa ASC");
    if ($siswa_list) {
        while ($s = $siswa_list->fetch_assoc()) {
            $kNisn = trim((string)($s['nisn_tb'] ?? ''));
            $kNipd = trim((string)($s['nis'] ?? ''));
            $kNama = strtolower(trim((string)($s['nama_siswa'] ?? '')));
            $dpMatch = [];
            if ($kNisn !== '' && isset($dp_by_nisn[$kNisn])) {
                $dpMatch = $dp_by_nisn[$kNisn];
            } elseif ($kNipd !== '' && isset($dp_by_nipd[$kNipd])) {
                $dpMatch = $dp_by_nipd[$kNipd];
            } elseif ($kNama !== '' && isset($dp_by_nama[$kNama])) {
                $dpMatch = $dp_by_nama[$kNama];
            }
            $fotoRel = ltrim(str_replace('\\', '/', trim((string)($s['foto_siswa'] ?? ''))), '/');
            $fullImgPath = media_resolve_foto_url($fotoRel);
            $merged = array_merge($dpMatch, [
                'id_siswa'      => $s['id_siswa'],
                'nis'           => $s['nis'],
                'nama_siswa'    => $s['nama_siswa'],
                'kelas'         => $s['kelas'],
                'jurusan'       => $kelas_to_jurusan[$s['kelas']] ?? media_extract_jurusan($s['kelas'] ?? ''),
                'foto_siswa'    => $fotoRel,
                'full_img_path' => $fullImgPath,
            ]);
            if (empty($merged['nama'])) $merged['nama'] = $s['nama_siswa'];
            if (empty($merged['nipd'])) $merged['nipd'] = $s['nis'];
            if (empty($merged['nisn'])) $merged['nisn'] = $s['nisn_tb'];
            $semua_siswa_full[] = $merged;
        }
    }
}

// 5. Daftar Foto Siswa Tersimpan (HANYA dimuat saat tab Daftar Foto dibuka)
$all_siswa_foto = [];
if ($needDaftar) {
    $dp_nisn_cond_tbl = $has_tb_siswa_nisn ? "OR (s.nisn IS NOT NULL AND s.nisn != '' AND d.nisn = s.nisn)" : "";
    $dp_nisn_case_tbl = $has_tb_siswa_nisn ? "WHEN s.nisn IS NOT NULL AND s.nisn != '' AND d.nisn = s.nisn THEN 1" : "";
    $siswa_foto = @$conn->query("SELECT s.id_siswa, s.nis,
                              (SELECT d.nisn
                               FROM dapodik_siswa d
                              WHERE d.nipd = s.nis
                                 $dp_nisn_cond_tbl
                                 OR LOWER(TRIM(d.nama)) = LOWER(TRIM(s.nama_siswa))
                              ORDER BY CASE
                                  WHEN d.nipd = s.nis THEN 0
                                  $dp_nisn_case_tbl
                                  ELSE 2
                               END
                               LIMIT 1) AS nisn,
                              s.nama_siswa, k.nama_kelas AS kelas, s.foto_siswa
                              FROM tb_siswa s
                              LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                              WHERE s.foto_siswa != '' AND s.foto_siswa IS NOT NULL
                              ORDER BY s.nama_siswa ASC");
    if ($siswa_foto) {
        while ($s = $siswa_foto->fetch_assoc()) {
            $resolvedUrl = media_resolve_foto_url($s['foto_siswa'] ?? '');
            if ($resolvedUrl === '') continue;
            $fotoRelClean = ltrim(str_replace('\\', '/', trim((string)($s['foto_siswa'] ?? ''))), '/');
            $s['jurusan'] = $kelas_to_jurusan[$s['kelas']] ?? media_extract_jurusan($s['kelas'] ?? '');
            $s['full_img_path'] = $resolvedUrl;
            $s['thumb_img_path'] = '../../pages/api/siswa_thumb.php?f=' . rawurlencode($fotoRelClean);
            $all_siswa_foto[] = $s;
        }
    }
}
