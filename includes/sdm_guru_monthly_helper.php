<?php
/**
 * Helper agregasi bulanan kinerja & klaster kehadiran guru per Tahun Ajaran (Juli - Juni).
 * Digunakan oleh Dashboard SDM & Beranda Dashboard Kurikulum.
 */

if (!function_exists('sdm_get_monthly_guru_resume')) {
    function sdm_get_monthly_guru_resume(mysqli $conn, string $requestedTa = ''): array
    {
        $taList = [];
        $activeTa = '';

        // 1. Baca daftar Tahun Ajaran dari tb_tahun_ajaran
        try {
            $chkTa = @$conn->query("SHOW TABLES LIKE 'tb_tahun_ajaran'");
            if ($chkTa && $chkTa->num_rows > 0) {
                $resTa = @$conn->query("SELECT tahun_ajaran, is_active FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
                if ($resTa) {
                    while ($row = $resTa->fetch_assoc()) {
                        $ta = trim((string)($row['tahun_ajaran'] ?? ''));
                        if (preg_match('/^(\d{4})\s*\/\s*(\d{4})$/', $ta, $m)) {
                            $norm = $m[1] . '/' . $m[2];
                            $taList[$norm] = $norm;
                            if (!empty($row['is_active']) && $activeTa === '') {
                                $activeTa = $norm;
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
        }

        // 2. Tambahkan tahun ajaran yang punya data di tugas_guru
        try {
            $resY = @$conn->query("
                SELECT DISTINCT
                    CASE WHEN MONTH(tanggal) >= 7 THEN YEAR(tanggal) ELSE YEAR(tanggal) - 1 END AS start_yr
                FROM tugas_guru
                WHERE tanggal IS NOT NULL
                ORDER BY start_yr DESC
            ");
            if ($resY) {
                while ($ry = $resY->fetch_assoc()) {
                    $sy = (int)($ry['start_yr'] ?? 0);
                    if ($sy >= 2020 && $sy <= 2100) {
                        $norm = $sy . '/' . ($sy + 1);
                        $taList[$norm] = $norm;
                    }
                }
            }
        } catch (Throwable $e) {
        }

        // 3. Pastikan tahun ajaran berjalan tersedia
        $nowM = (int)date('n');
        $nowY = (int)date('Y');
        $curStart = ($nowM >= 7) ? $nowY : ($nowY - 1);
        $curNorm = $curStart . '/' . ($curStart + 1);
        $taList[$curNorm] = $curNorm;
        if ($activeTa === '') {
            $activeTa = $curNorm;
        }
        krsort($taList);
        $taOptions = array_values($taList);

        $selectedTa = trim($requestedTa);
        if (!preg_match('/^(\d{4})\/(\d{4})$/', $selectedTa, $mSel)) {
            $selectedTa = $activeTa;
            preg_match('/^(\d{4})\/(\d{4})$/', $selectedTa, $mSel);
        }
        $startYear = (int)$mSel[1];
        $endYear   = (int)$mSel[2];
        if (!in_array($selectedTa, $taOptions, true)) {
            array_unshift($taOptions, $selectedTa);
        }

        $taStartDate = sprintf('%04d-07-01', $startYear);
        $taEndDate   = sprintf('%04d-06-30', $endYear);

        $namaBulanShort = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $monthsOrder = [];
        for ($m = 7; $m <= 12; $m++) {
            $ym = sprintf('%04d-%02d', $startYear, $m);
            $monthsOrder[$ym] = [
                'ym'       => $ym,
                'label'    => $namaBulan[$m] . ' ' . $startYear,
                'short'    => $namaBulanShort[$m] . ' ' . substr((string)$startYear, 2),
                'semester' => 'Ganjil',
            ];
        }
        for ($m = 1; $m <= 6; $m++) {
            $ym = sprintf('%04d-%02d', $endYear, $m);
            $monthsOrder[$ym] = [
                'ym'       => $ym,
                'label'    => $namaBulan[$m] . ' ' . $endYear,
                'short'    => $namaBulanShort[$m] . ' ' . substr((string)$endYear, 2),
                'semester' => 'Genap',
            ];
        }

        $teachers = [];
        if ($resG = @$conn->query("SELECT id_guru, jumlah_kelas FROM guru")) {
            while ($rg = $resG->fetch_assoc()) {
                $teachers[(int)$rg['id_guru']] = (float)($rg['jumlah_kelas'] ?? 0);
            }
        }

        $hariKerjaPerBulan = [];
        if ($stHk = @$conn->prepare("
            SELECT DATE_FORMAT(tanggal, '%Y-%m') AS ym,
                   COUNT(DISTINCT DATE(tanggal)) AS hari_kerja
            FROM tugas_guru
            WHERE DATE(tanggal) BETWEEN ? AND ?
              AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6
            GROUP BY DATE_FORMAT(tanggal, '%Y-%m')
        ")) {
            $stHk->bind_param('ss', $taStartDate, $taEndDate);
            if ($stHk->execute()) {
                $resHk = $stHk->get_result();
                while ($rhk = $resHk->fetch_assoc()) {
                    $hariKerjaPerBulan[$rhk['ym']] = (int)$rhk['hari_kerja'];
                }
            }
            $stHk->close();
        }

        $realisasiPerBulanGuru = [];
        if ($stRg = @$conn->prepare("
            SELECT ym, id_guru, SUM(jml_kehadiran_harian) AS total_kehadiran
            FROM (
                SELECT DATE_FORMAT(tanggal, '%Y-%m') AS ym,
                       id_guru,
                       DATE(tanggal) AS tgl,
                       COUNT(DISTINCT CASE WHEN status_tugas IN ('Tidak Ada', 'Diberikan') THEN id_kelas END) AS jml_kehadiran_harian
                FROM tugas_guru
                WHERE DATE(tanggal) BETWEEN ? AND ?
                  AND ruangan IS NOT NULL AND ruangan != ''
                  AND DAYOFWEEK(tanggal) BETWEEN 2 AND 6
                GROUP BY DATE_FORMAT(tanggal, '%Y-%m'), id_guru, DATE(tanggal)
            ) sub
            GROUP BY ym, id_guru
        ")) {
            $stRg->bind_param('ss', $taStartDate, $taEndDate);
            if ($stRg->execute()) {
                $resRg = $stRg->get_result();
                while ($rrg = $resRg->fetch_assoc()) {
                    $realisasiPerBulanGuru[$rrg['ym']][(int)$rrg['id_guru']] = (int)$rrg['total_kehadiran'];
                }
            }
            $stRg->close();
        }

        $rows = [];
        $activeRows = [];
        foreach ($monthsOrder as $ym => $meta) {
            $hk = $hariKerjaPerBulan[$ym] ?? 0;
            $mingguPenuh = (int)floor($hk / 5);
            $sisaHari = $hk % 5;

            $guruAktif = 0;
            $totalRealisasi = 0;
            $totalTarget = 0.0;
            $sumPctAktif = 0.0;
            $cTeladan = 0;
            $cMonitoring = 0;
            $cRisiko = 0;
            $cPrioritas = 0;

            if ($hk > 0) {
                foreach ($teachers as $gid => $jmlKls) {
                    $realisasi = $realisasiPerBulanGuru[$ym][$gid] ?? 0;
                    $target = ($jmlKls * $mingguPenuh) + ($sisaHari * ($jmlKls / 5));
                    $totalRealisasi += $realisasi;
                    $totalTarget += $target;
                    $pct = ($target > 0) ? round(($realisasi / $target) * 100, 2) : 0.0;
                    if ($realisasi > 0) {
                        $guruAktif++;
                        $sumPctAktif += $pct;
                    }
                    if ($target > 0 || $realisasi > 0) {
                        if ($pct >= 85) $cTeladan++;
                        elseif ($pct >= 65) $cMonitoring++;
                        elseif ($pct >= 45) $cRisiko++;
                        else $cPrioritas++;
                    }
                }
            }

            $pctAgregat  = ($totalTarget > 0) ? round(($totalRealisasi / $totalTarget) * 100, 2) : 0.0;
            $pctRataGuru = ($guruAktif > 0) ? round($sumPctAktif / $guruAktif, 2) : 0.0;

            $item = [
                'ym'              => $ym,
                'label'           => $meta['label'],
                'short'           => $meta['short'],
                'semester'        => $meta['semester'],
                'hari_kerja'      => $hk,
                'guru_aktif'      => $guruAktif,
                'total_realisasi' => $totalRealisasi,
                'total_target'    => round($totalTarget, 1),
                'pct_agregat'     => $pctAgregat,
                'pct_rata_guru'   => $pctRataGuru,
                'teladan'         => $cTeladan,
                'monitoring'      => $cMonitoring,
                'risiko'          => $cRisiko,
                'prioritas'       => $cPrioritas,
            ];
            $rows[] = $item;
            if ($hk > 0) {
                $activeRows[] = $item;
            }
        }

        $totalRealTA = array_sum(array_map(fn($r) => $r['total_realisasi'], $activeRows));
        $totalTgtTA  = array_sum(array_map(fn($r) => $r['total_target'], $activeRows));
        $avgAgregat  = ($totalTgtTA > 0) ? round(($totalRealTA / $totalTgtTA) * 100, 1) : 0.0;

        $slope = 0.0;
        $nAct = count($activeRows);
        if ($nAct >= 2) {
            $sx = 0; $sy = 0; $sxy = 0; $sxx = 0;
            foreach ($activeRows as $i => $ar) {
                $x = $i + 1; $y = $ar['pct_agregat'];
                $sx += $x; $sy += $y; $sxy += $x * $y; $sxx += $x * $x;
            }
            $den = ($nAct * $sxx) - ($sx * $sx);
            if ($den != 0) $slope = ($nAct * $sxy - $sx * $sy) / $den;
        }
        if ($nAct < 2) {
            $trendLabel = 'Data Belum Cukup';
            $trendColor = '#64748b';
        } elseif ($slope > 0.8) {
            $trendLabel = 'Meningkat (+' . number_format($slope, 1) . '%/bln)';
            $trendColor = '#059669';
        } elseif ($slope < -0.8) {
            $trendLabel = 'Menurun (' . number_format($slope, 1) . '%/bln)';
            $trendColor = '#dc2626';
        } else {
            $trendLabel = 'Stabil (' . ($slope >= 0 ? '+' : '') . number_format($slope, 1) . '%/bln)';
            $trendColor = '#0284c7';
        }

        return [
            'selected_ta'  => $selectedTa,
            'ta_options'   => $taOptions,
            'start_year'   => $startYear,
            'end_year'     => $endYear,
            'avg_agregat'  => $avgAgregat,
            'trend_label'  => $trendLabel,
            'trend_color'  => $trendColor,
            'bulan_aktif'  => $nAct,
            'rows'         => $rows,
        ];
    }
}
