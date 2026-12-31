<?php
// ============================================================
// Data dropdown
// ============================================================
$list_tahun = $conn->query("SELECT DISTINCT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
if ($is_admin_role) {
    $list_kelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");
} elseif (!empty($walas_kelas_ids)) {
    $in_ids     = implode(',', array_map('intval', $walas_kelas_ids));
    $list_kelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas WHERE id_kelas IN ($in_ids) ORDER BY nama_kelas");
} else {
    $list_kelas = false;
}

// Tahun ajaran aktif bila belum dipilih
if ($selected_tahun === '') {
    $tahun_aktif = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
    if ($tahun_aktif && $tahun_aktif->num_rows > 0) {
        $selected_tahun = $tahun_aktif->fetch_assoc()['tahun_ajaran'];
    }
}

// ============================================================
// Data halaman
// ============================================================
$siswa_list           = [];
$mapel_list           = [];
$filtered_mapel_list  = [];
$capaian_mapel        = [];
$absensi_list         = [];
$nama_kelas_terpilih  = '';
$tingkat_kelas        = '';
$group_key            = '';

$tampilkan = isset($_GET['tampil']) && $selected_kelas > 0 && $selected_tahun !== '';

if ($tampilkan) {
    // 1) Nama kelas + tingkat + group_key (SATU query saja)
    $kelas_stmt = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
    $kelas_stmt->bind_param("i", $selected_kelas);
    $kelas_stmt->execute();
    $kelas_row = $kelas_stmt->get_result()->fetch_assoc();
    $kelas_stmt->close();

    $semester_aktual = $selected_semester; // Default untuk X
    if ($kelas_row) {
        $nama_kelas_terpilih = $kelas_row['nama_kelas'];
        if (preg_match('/^(X|XI|XII)-([A-Z]+)/i', $nama_kelas_terpilih, $matches)) {
            $tingkat_kelas = strtoupper($matches[1]);          // X, XI, XII
            $group_key     = $tingkat_kelas . '-' . strtoupper($matches[2]); // contoh: XI-TE
            
            // Hitung semester aktual untuk query database (X=1-2, XI=3-4, XII=5-6)
            if ($tingkat_kelas === 'X') {
                $semester_aktual = $selected_semester; // X: 1, 2
            } elseif ($tingkat_kelas === 'XI') {
                $semester_aktual = $selected_semester + 2; // XI: 3, 4
            } elseif ($tingkat_kelas === 'XII') {
                $semester_aktual = $selected_semester + 4; // XII: 5, 6
            }
        }
    }

    // 2) Daftar mapel sesuai group_key (hanya mapel yang sudah di-mapping di mapel_tingkat_jurusan)
    $mapel_list = []; // Pastikan selalu diinisialisasi
    if ($group_key !== '') {
        $mapel_stmt = $conn->prepare(
            "SELECT m.id_mapel, m.nama_mapel
             FROM mapel_tingkat_jurusan mtj
             JOIN mapel m ON mtj.id_mapel = m.id_mapel
             WHERE mtj.group_key = ?
             ORDER BY mtj.urutan ASC, m.nama_mapel"
        );
        if ($mapel_stmt) { // Tambahkan pengecekan jika prepare berhasil
            $mapel_stmt->bind_param("s", $group_key);
            $mapel_stmt->execute();
            $mapel_result = $mapel_stmt->get_result();
            while ($row = $mapel_result->fetch_assoc()) {
                $mapel_list[] = $row;
            }
            $mapel_stmt->close();
        }
    }

    // 3) Capaian kompetensi sesuai tingkat DAN semester_aktual (1 query, dikelompokkan per id_mapel)
    if ($tingkat_kelas !== '') {
        $capaian_stmt = $conn->prepare(
            "SELECT id_mapel, kategori, keterangan
             FROM mapel_capaian_kompetensi
             WHERE tingkat_kelas = ? AND semester_aktual = ?
             ORDER BY id_mapel, kategori ASC, urutan ASC"
        );
        $capaian_stmt->bind_param("si", $tingkat_kelas, $semester_aktual);
        $capaian_stmt->execute();
        $capaian_result = $capaian_stmt->get_result();
        while ($row = $capaian_result->fetch_assoc()) {
            $capaian_mapel[$row['id_mapel']][] = $row;
        }
        $capaian_stmt->close();
    }

    // Inisialisasi array filtered_mapel_list agar selalu terdefinisi
    $filtered_mapel_list = [];
    // 4) Filter mapel yang ditampilkan bila dipilih dari dropdown
    if ($selected_id_mapel > 0 && !empty($mapel_list)) {
        foreach ($mapel_list as $mapel) {
            if ((int) $mapel['id_mapel'] === $selected_id_mapel) {
                $filtered_mapel_list[] = $mapel;
                break;
            }
        }
    }

    // 5) Daftar siswa kelas (sekalian ambil NIS agar tidak query N+1 di dalam loop)
    $query_siswa = $conn->prepare("SELECT id_siswa, nama_siswa, nis FROM tb_siswa WHERE id_kelas = ? ORDER BY nama_siswa");
    $query_siswa->bind_param("i", $selected_kelas);
    $query_siswa->execute();
    $result_siswa = $query_siswa->get_result();
    while ($row = $result_siswa->fetch_assoc()) {
        $siswa_list[] = $row;
    }
    $query_siswa->close();

    // 6) Absensi (override + harian) dalam satu agregasi
    $absensi_list = hitung_absensi_kelas($conn, $siswa_list, $selected_tahun, $semester_aktual);
    
    // 7) Ambil nilai spesifik untuk mapel yang dipilih di filter
         $nilai_siswa = [];
         if (!empty($filtered_mapel_list) && $selected_tahun !== '' && $semester_aktual > 0) {
             $id_mapel_filter = $filtered_mapel_list[0]['id_mapel'];
             $nilai_stmt = $conn->prepare(
                 "SELECT id_siswa, nilai 
                  FROM tb_leger_nilai 
                  WHERE id_pelajaran = ? 
                    AND tahun_pelajaran = ? 
                    AND semester = ?"
             );
             if ($nilai_stmt) {
                 $nilai_stmt->bind_param("isi", $id_mapel_filter, $selected_tahun, $semester_aktual);
                 $nilai_stmt->execute();
                 $nilai_result = $nilai_stmt->get_result();
                 while ($row = $nilai_result->fetch_assoc()) {
                     $nilai_siswa[$row['id_siswa']] = $row['nilai'];
                 }
                 $nilai_stmt->close();
             }
         }

    // 8) LEGER & DETAIL PERINGKAT 1 SEMESTER AKTIF (BISA DIPILIH SEMESTER 1-6)
    $active_view = (isset($_GET['view']) && $_GET['view'] === 'peringkat') ? 'peringkat' : 'rapor';
    $leger_sem_pilihan = (isset($_GET['leger_sem']) && (int)$_GET['leger_sem'] >= 1 && (int)$_GET['leger_sem'] <= 6)
        ? (int)$_GET['leger_sem']
        : max(1, min(6, (int)$semester_aktual));

    $peringkat_mapel_cols = [];
    $seen_mp_ids = [];
    foreach ($mapel_list as $mp) {
        $mid = (int)$mp['id_mapel'];
        if ($mid > 0 && !isset($seen_mp_ids[$mid])) {
            $seen_mp_ids[$mid] = true;
            $peringkat_mapel_cols[] = ['id_mapel' => $mid, 'nama_mapel' => (string)$mp['nama_mapel']];
        }
    }

    $leger_scores_by_siswa = [];
    $stLg = $conn->prepare("
        SELECT ln.id_siswa, ln.id_pelajaran, ln.nilai, m.nama_mapel
        FROM tb_leger_nilai ln
        INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
        LEFT JOIN mapel m ON m.id_mapel = ln.id_pelajaran
        WHERE s.id_kelas = ?
          AND TRIM(ln.tahun_pelajaran) = ?
          AND ln.semester = ?
          AND ln.nilai IS NOT NULL
          AND ln.nilai > 0
    ");
    if ($stLg) {
        $stLg->bind_param('isi', $selected_kelas, $selected_tahun, $leger_sem_pilihan);
        if ($stLg->execute()) {
            $resLg = $stLg->get_result();
            while ($rl = $resLg->fetch_assoc()) {
                $sid = (int)$rl['id_siswa'];
                $mid = (int)$rl['id_pelajaran'];
                $val = (float)$rl['nilai'];
                $leger_scores_by_siswa[$sid][$mid] = $val;
                if ($mid > 0 && !isset($seen_mp_ids[$mid])) {
                    $seen_mp_ids[$mid] = true;
                    $peringkat_mapel_cols[] = [
                        'id_mapel'   => $mid,
                        'nama_mapel' => (string)($rl['nama_mapel'] ?: ('Mapel #' . $mid)),
                    ];
                }
            }
        }
        $stLg->close();
    }

    $peringkat_rows = [];
    $pr_sum_avg = 0.0;
    $pr_siswa_ternilai = 0;
    foreach ($siswa_list as $sw) {
        $sid = (int)$sw['id_siswa'];
        $scMap = $leger_scores_by_siswa[$sid] ?? [];
        $jmlNilai = 0.0;
        $jmlMapel = 0;
        foreach ($scMap as $vSc) {
            $jmlNilai += $vSc;
            $jmlMapel++;
        }
        $avgVal = $jmlMapel > 0 ? round($jmlNilai / $jmlMapel, 2) : 0.0;
        if ($jmlMapel > 0) {
            $pr_sum_avg += $avgVal;
            $pr_siswa_ternilai++;
        }
        $peringkat_rows[] = [
            'id_siswa'   => $sid,
            'nis'        => (string)($sw['nis'] ?? ''),
            'nama_siswa' => (string)($sw['nama_siswa'] ?? ''),
            'scores'     => $scMap,
            'jml_nilai'  => $jmlNilai,
            'jml_mapel'  => $jmlMapel,
            'rata_rata'  => $avgVal,
            'peringkat'  => 0,
        ];
    }

    usort($peringkat_rows, function ($a, $b) {
        if ($b['rata_rata'] != $a['rata_rata']) return ($b['rata_rata'] <=> $a['rata_rata']);
        if ($b['jml_nilai'] != $a['jml_nilai']) return ($b['jml_nilai'] <=> $a['jml_nilai']);
        return strcmp($a['nama_siswa'], $b['nama_siswa']);
    });

    $rank_no = 0;
    foreach ($peringkat_rows as $idxP => &$pr) {
        if ($pr['jml_mapel'] > 0) {
            $rank_no++;
            $pr['peringkat'] = $rank_no;
        } else {
            $pr['peringkat'] = 0;
        }
    }
    unset($pr);

    $pr_avg_kelas = $pr_siswa_ternilai > 0 ? round($pr_sum_avg / $pr_siswa_ternilai, 2) : 0.0;
    $pr_top1      = (!empty($peringkat_rows) && $peringkat_rows[0]['jml_mapel'] > 0) ? $peringkat_rows[0] : null;
    $pr_max_avg   = $pr_top1 ? $pr_top1['rata_rata'] : 0.0;
    $pr_min_avg   = 0.0;
    for ($iMin = count($peringkat_rows) - 1; $iMin >= 0; $iMin--) {
        if ($peringkat_rows[$iMin]['jml_mapel'] > 0) {
            $pr_min_avg = $peringkat_rows[$iMin]['rata_rata'];
            break;
        }
    }

    // Export Excel Leger Peringkat 1 Semester
    if (isset($_GET['export_peringkat_excel']) && $_GET['export_peringkat_excel'] === '1') {
        $vendor_autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
        $safe_kls = preg_replace('/[^A-Za-z0-9_-]/', '_', $nama_kelas_terpilih ?: 'Kelas');
        $safe_tp  = preg_replace('/[^A-Za-z0-9_-]/', '_', $selected_tahun);
        $fname_base = "Leger-Peringkat-{$safe_kls}-Sem{$leger_sem_pilihan}-{$safe_tp}";
        if (file_exists($vendor_autoload)) {
            require_once $vendor_autoload;
            if (class_exists('\\PhpOffice\\PhpSpreadsheet\\Spreadsheet')) {
                $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('Peringkat Sem ' . $leger_sem_pilihan);

                $totalCols = 3 + count($peringkat_mapel_cols) + 2;
                $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($totalCols);

                $sheet->mergeCells("A1:{$lastColLetter}1");
                $sheet->setCellValue('A1', "LEGER & PERINGKAT KELAS {$nama_kelas_terpilih} — SEMESTER {$leger_sem_pilihan} (TP {$selected_tahun})");
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

                $sheet->mergeCells("A2:{$lastColLetter}2");
                $sheet->setCellValue('A2', "Rata-rata Kelas: " . number_format($pr_avg_kelas, 2) . " | Siswa Ternilai: {$pr_siswa_ternilai} / " . count($peringkat_rows));
                $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);
                $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

                $colIdx = 1;
                $setH = function ($label) use (&$colIdx, $sheet) {
                    $c = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx++);
                    $sheet->setCellValue($c . '4', $label);
                };
                $setH('Peringkat');
                $setH('NIS');
                $setH('Nama Siswa');
                foreach ($peringkat_mapel_cols as $mc) {
                    $setH($mc['nama_mapel']);
                }
                $setH('Jumlah');
                $setH('Rata-Rata');

                $sheet->getStyle("A4:{$lastColLetter}4")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '065F46']],
                    'alignment' => [
                        'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                        'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                        'wrapText'   => true,
                    ],
                ]);
                $sheet->getRowDimension(4)->setRowHeight(30);

                $rNum = 5;
                foreach ($peringkat_rows as $pr) {
                    $cIdx = 1;
                    $sheet->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx++) . $rNum, $pr['peringkat'] > 0 ? $pr['peringkat'] : '-');
                    $sheet->setCellValueExplicit(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx++) . $rNum, $pr['nis'] ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx++) . $rNum, $pr['nama_siswa']);
                    foreach ($peringkat_mapel_cols as $mc) {
                        $v = $pr['scores'][$mc['id_mapel']] ?? null;
                        $sheet->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx++) . $rNum, $v !== null ? $v : '-');
                    }
                    $sheet->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx++) . $rNum, $pr['jml_mapel'] > 0 ? $pr['jml_nilai'] : '-');
                    $sheet->setCellValue(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx++) . $rNum, $pr['jml_mapel'] > 0 ? $pr['rata_rata'] : '-');
                    $rNum++;
                }

                $lastRow = max(4, $rNum - 1);
                $sheet->getStyle("A4:{$lastColLetter}{$lastRow}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                ]);
                $sheet->getColumnDimension('A')->setWidth(11);
                $sheet->getColumnDimension('B')->setWidth(14);
                $sheet->getColumnDimension('C')->setWidth(30);
                for ($ci = 4; $ci <= $totalCols; $ci++) {
                    $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci))->setWidth(12);
                }

                if (ob_get_length()) ob_end_clean();
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename="' . $fname_base . '.xlsx"');
                header('Cache-Control: max-age=0');
                $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save('php://output');
                exit;
            }
        }
    }
} // Tutup blok if ($tampilkan) yang dimulai di baris 135

// Jumlah kolom capaian yang benar-benar tampil (maks 1 mapel terfilter, else 1 placeholder)
$jumlah_kolom_capaian = !empty($filtered_mapel_list) ? count($filtered_mapel_list) : 1;
// No, Nama, Sakit, Izin, Alfa (5) + capaian + Rerata (1) + Aksi (1)
$jumlah_kolom_total = 7 + $jumlah_kolom_capaian;

$is_walas_view = in_array($_SESSION['level'] ?? '', ['walas', 'guru'], true);
$currentPage   = 'rapor_index';
$guruBase      = '../../guru/';
$rootBase      = '../../';
$nama_nav_user = $_SESSION['nama_user'] ?? 'Wali Kelas';
if ($is_walas_view && !empty($_SESSION['id_guru'])) {
    $stGN = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1");
    if ($stGN) {
        $stGN->bind_param("i", $_SESSION['id_guru']);
        $stGN->execute();
        if ($rGN = $stGN->get_result()->fetch_assoc()) $nama_nav_user = $rGN['nama_guru'];
        $stGN->close();
    }
}
