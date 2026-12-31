<?php
/**
 * Pure-PHP Machine Learning Engine untuk Analisis & Pemetaan Hasil TKA (Kelas XII) & ABM (Kelas XI).
 * Algoritma:
 * - Z-Score Feature Standardization
 * - K-Means Clustering (deterministic K-Means++ initialization, k=4)
 * - Pearson Correlation Matrix & Variance/Gap Analysis
 * - Major-Aptitude Alignment Scoring (ABM vs Jurusan SMK)
 * - Rule + ML Hybrid Actionable Recommendations untuk BP/BK, Kurikulum, dan Kesiswaan.
 * Kompatibel penuh dengan PHP 7.4 & PHP 8.1+.
 */

if (!function_exists('ml_euclidean_sq')) {
    function ml_euclidean_sq(array $a, array $b): float
    {
        $sum = 0.0;
        $n = count($a);
        for ($i = 0; $i < $n; $i++) {
            $d = $a[$i] - $b[$i];
            $sum += $d * $d;
        }
        return $sum;
    }
}

if (!function_exists('ml_kmeans_cluster')) {
    /**
     * Deterministic K-Means++ clustering pada matriks fitur mentah.
     * Mengembalikan: ['assignments' => int[], 'centroids' => float[][], 'means' => float[], 'stds' => float[]]
     */
    function ml_kmeans_cluster(array $vectors, int $k = 4, int $maxIter = 25): array
    {
        $n = count($vectors);
        if ($n === 0) {
            return ['assignments' => [], 'centroids' => [], 'means' => [], 'stds' => []];
        }
        $dim = count($vectors[0]);
        $k = max(1, min($k, $n));

        // 1. Z-Score Standardization
        $means = array_fill(0, $dim, 0.0);
        for ($i = 0; $i < $n; $i++) {
            for ($d = 0; $d < $dim; $d++) {
                $means[$d] += (float)$vectors[$i][$d];
            }
        }
        for ($d = 0; $d < $dim; $d++) {
            $means[$d] /= $n;
        }

        $stds = array_fill(0, $dim, 0.0);
        for ($i = 0; $i < $n; $i++) {
            for ($d = 0; $d < $dim; $d++) {
                $diff = (float)$vectors[$i][$d] - $means[$d];
                $stds[$d] += $diff * $diff;
            }
        }
        for ($d = 0; $d < $dim; $d++) {
            $s = sqrt($stds[$d] / max(1, $n));
            $stds[$d] = ($s > 1e-6) ? $s : 1.0;
        }

        $norm = [];
        for ($i = 0; $i < $n; $i++) {
            $row = [];
            for ($d = 0; $d < $dim; $d++) {
                $row[$d] = ((float)$vectors[$i][$d] - $means[$d]) / $stds[$d];
            }
            $norm[$i] = $row;
        }

        // 2. Deterministic K-Means++ Initialization (pilih titik terjauh secara iteratif dari titik rata-rata tertinggi)
        $centroids = [];
        $bestFirst = 0;
        $bestFirstVal = -1e9;
        for ($i = 0; $i < $n; $i++) {
            $s = array_sum($norm[$i]);
            if ($s > $bestFirstVal) {
                $bestFirstVal = $s;
                $bestFirst = $i;
            }
        }
        $centroids[] = $norm[$bestFirst];

        while (count($centroids) < $k) {
            $farthestIdx = 0;
            $farthestDist = -1.0;
            for ($i = 0; $i < $n; $i++) {
                $minD = 1e18;
                foreach ($centroids as $c) {
                    $dist = ml_euclidean_sq($norm[$i], $c);
                    if ($dist < $minD) $minD = $dist;
                }
                if ($minD > $farthestDist) {
                    $farthestDist = $minD;
                    $farthestIdx = $i;
                }
            }
            $centroids[] = $norm[$farthestIdx];
        }

        // 3. Lloyd Iterations
        $assignments = array_fill(0, $n, 0);
        for ($iter = 0; $iter < $maxIter; $iter++) {
            $changed = false;
            for ($i = 0; $i < $n; $i++) {
                $bestC = 0;
                $bestD = 1e18;
                for ($c = 0; $c < $k; $c++) {
                    $d = ml_euclidean_sq($norm[$i], $centroids[$c]);
                    if ($d < $bestD) {
                        $bestD = $d;
                        $bestC = $c;
                    }
                }
                if ($assignments[$i] !== $bestC) {
                    $assignments[$i] = $bestC;
                    $changed = true;
                }
            }
            if (!$changed) break;

            $sums = [];
            $cnts = array_fill(0, $k, 0);
            for ($c = 0; $c < $k; $c++) {
                $sums[$c] = array_fill(0, $dim, 0.0);
            }
            for ($i = 0; $i < $n; $i++) {
                $c = $assignments[$i];
                $cnts[$c]++;
                for ($d = 0; $d < $dim; $d++) {
                    $sums[$c][$d] += $norm[$i][$d];
                }
            }
            for ($c = 0; $c < $k; $c++) {
                if ($cnts[$c] > 0) {
                    for ($d = 0; $d < $dim; $d++) {
                        $centroids[$c][$d] = $sums[$c][$d] / $cnts[$c];
                    }
                }
            }
        }

        // Kembalikan centroid dalam skala asli
        $origCentroids = [];
        for ($c = 0; $c < $k; $c++) {
            $origCentroids[$c] = [];
            for ($d = 0; $d < $dim; $d++) {
                $origCentroids[$c][$d] = round(($centroids[$c][$d] * $stds[$d]) + $means[$d], 2);
            }
        }

        return [
            'assignments' => $assignments,
            'centroids'   => $origCentroids,
            'means'       => $means,
            'stds'        => $stds,
        ];
    }
}

if (!function_exists('ml_pearson_corr')) {
    function ml_pearson_corr(array $x, array $y): float
    {
        $n = min(count($x), count($y));
        if ($n < 3) return 0.0;
        $mx = array_sum($x) / $n;
        $my = array_sum($y) / $n;
        $num = 0.0; $dx = 0.0; $dy = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $vx = $x[$i] - $mx;
            $vy = $y[$i] - $my;
            $num += $vx * $vy;
            $dx  += $vx * $vx;
            $dy  += $vy * $vy;
        }
        $den = sqrt($dx * $dy);
        return ($den > 1e-9) ? round($num / $den, 3) : 0.0;
    }
}

if (!function_exists('tka_ml_analyze')) {
    /**
     * Analisis ML lengkap untuk data TKA (Kelas XII) dari tb_nilai_tka.
     */
    function tka_ml_analyze($conn, int $filterKelas = 0, string $filterJurusan = ''): array
    {
        $where = [];
        if ($filterKelas > 0) {
            $where[] = 'COALESCE(t.id_kelas, s.id_kelas) = ' . $filterKelas;
        }
        if ($filterJurusan !== '') {
            $where[] = "j.nama_jurusan = '" . $conn->real_escape_string($filterJurusan) . "'";
        }
        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sql = "
            SELECT t.*, s.nama_siswa, k.nama_kelas, COALESCE(j.nama_jurusan, 'Lainnya') AS nama_jurusan
            FROM tb_nilai_tka t
            LEFT JOIN tb_siswa s ON s.id_siswa = t.id_siswa
            LEFT JOIN tb_kelas k ON k.id_kelas = COALESCE(t.id_kelas, s.id_kelas)
            LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
            {$whereSql}
            ORDER BY k.nama_kelas ASC, COALESCE(s.nama_siswa, t.nama_peserta) ASC
        ";

        $rows = [];
        $vectors = [];
        $validIdx = [];

        if ($res = @$conn->query($sql)) {
            while ($r = $res->fetch_assoc()) {
                $v1 = is_numeric($r['bind_nilai']) ? (float)$r['bind_nilai'] : null;
                $v2 = is_numeric($r['bing_nilai']) ? (float)$r['bing_nilai'] : null;
                $v3 = is_numeric($r['mat_nilai'])  ? (float)$r['mat_nilai']  : null;
                $v4 = is_numeric($r['pil1_nilai']) ? (float)$r['pil1_nilai'] : null;
                $v5 = is_numeric($r['pil2_nilai']) ? (float)$r['pil2_nilai'] : null;

                $nums = array_values(array_filter([$v1, $v2, $v3, $v4, $v5], static function ($v) { return $v !== null; }));
                if (count($nums) < 3) continue; // skip peserta tidak hadir

                $meanRow = array_sum($nums) / count($nums);
                $vec = [
                    $v1 !== null ? $v1 : $meanRow,
                    $v2 !== null ? $v2 : $meanRow,
                    $v3 !== null ? $v3 : $meanRow,
                    $v4 !== null ? $v4 : $meanRow,
                    $v5 !== null ? $v5 : $meanRow,
                ];
                $r['_vec'] = $vec;
                $r['_avg'] = round(array_sum($vec) / 5.0, 2);
                $rows[] = $r;
                $vectors[] = $vec;
            }
        }

        $total = count($rows);
        if ($total === 0) {
            return ['total' => 0, 'clusters' => [], 'items' => [], 'mapel_avg' => [], 'jurusan_avg' => [], 'insights' => []];
        }

        // Jalankan K-Means Clustering (k=4)
        $k = ($total >= 8) ? 4 : max(1, min(3, $total));
        $km = ml_kmeans_cluster($vectors, $k, 30);

        // Urutkan klaster berdasarkan rata-rata centroid dari tertinggi ke terendah
        $clusterOrder = [];
        for ($c = 0; $c < $k; $c++) {
            $clusterOrder[$c] = array_sum($km['centroids'][$c]) / 5.0;
        }
        arsort($clusterOrder);
        $rankMap = [];
        $rank = 0;
        foreach ($clusterOrder as $origC => $avgC) {
            $rankMap[$origC] = $rank++;
        }

        $clusterMeta = [
            0 => [
                'name'  => 'Klaster Unggul (Siap PTN & Industri Global)',
                'short' => 'Unggul',
                'color' => '#059669',
                'bg'    => '#d1fae5',
                'badge' => 'success',
                'rec_bk'        => 'Arahkan pada pemetaan PTN/SNBP/UTBK, beasiswa, dan seleksi industri multinasional.',
                'rec_kurikulum' => 'Berikan pengayaan HOTS, proyek riset, dan peran tutor sebaya di kelas.',
                'rec_kesiswaan' => 'Libatkan sebagai delegasi LKS, olimpiade akademik, dan mentor organisasi.',
            ],
            1 => [
                'name'  => 'Klaster Potensial (Kuat Kejuruan / Bahasa)',
                'short' => 'Potensial',
                'color' => '#2563eb',
                'bg'    => '#dbeafe',
                'badge' => 'primary',
                'rec_bk'        => 'Perkuat kepercayaan diri karier vokasi & jalur rekrutmen BKK sesuai keahlian.',
                'rec_kurikulum' => 'Tingkatkan literasi numerasi pada mapel umum yang masih di bawah rata-rata.',
                'rec_kesiswaan' => 'Optimalkan di ekskul kejuruan, kewirausahaan, dan klub bahasa/teknologi.',
            ],
            2 => [
                'name'  => 'Klaster Berkembang (Perlu Penguatan Terarah)',
                'short' => 'Berkembang',
                'color' => '#d97706',
                'bg'    => '#fef3c7',
                'badge' => 'warning',
                'rec_bk'        => 'Berikan bimbingan strategi belajar efektif dan manajemen waktu ujian.',
                'rec_kurikulum' => 'Adakan klinik belajar / latihan soal terstruktur pada mapel terlemah.',
                'rec_kesiswaan' => 'Arahkan pada kegiatan kolaboratif yang meningkatkan motivasi & disiplin belajar.',
            ],
            3 => [
                'name'  => 'Klaster Prioritas Intervensi & Pendampingan',
                'short' => 'Prioritas',
                'color' => '#dc2626',
                'bg'    => '#fee2e2',
                'badge' => 'danger',
                'rec_bk'        => 'Prioritas konseling individual BK untuk identifikasi hambatan belajar/emosional.',
                'rec_kurikulum' => 'Program remedial intensif & pendampingan guru mapel sebelum kelulusan.',
                'rec_kesiswaan' => 'Pantau kehadiran/disiplin bersama Wali Kelas & libatkan pembinaan karakter.',
            ],
        ];

        $clusters = [];
        for ($rIdx = 0; $rIdx < $k; $rIdx++) {
            $meta = $clusterMeta[$rIdx] ?? $clusterMeta[2];
            $clusters[$rIdx] = array_merge($meta, [
                'rank'     => $rIdx,
                'count'    => 0,
                'pct'      => 0.0,
                'centroid' => [0, 0, 0, 0, 0],
            ]);
        }
        foreach ($rankMap as $origC => $newRank) {
            $clusters[$newRank]['centroid'] = $km['centroids'][$origC];
        }

        // Agregasi per mapel, per jurusan, korelasi, & item siswa
        $mapelLabels = ['B. Indonesia', 'B. Inggris', 'Matematika', 'Pilihan 1', 'Pilihan 2'];
        $colVals = [[], [], [], [], []];
        $jurStats = [];
        $kurangPerMapel = [0, 0, 0, 0, 0];
        $items = [];

        for ($i = 0; $i < $total; $i++) {
            $row = $rows[$i];
            $vec = $row['_vec'];
            $cRank = $rankMap[$km['assignments'][$i]];
            $clusters[$cRank]['count']++;

            for ($d = 0; $d < 5; $d++) {
                $colVals[$d][] = $vec[$d];
            }
            if (strtolower((string)$row['bind_predikat']) === 'kurang') $kurangPerMapel[0]++;
            if (strtolower((string)$row['bing_predikat']) === 'kurang') $kurangPerMapel[1]++;
            if (strtolower((string)$row['mat_predikat'])  === 'kurang') $kurangPerMapel[2]++;
            if (strtolower((string)$row['pil1_predikat']) === 'kurang') $kurangPerMapel[3]++;
            if (strtolower((string)$row['pil2_predikat']) === 'kurang') $kurangPerMapel[4]++;

            $jur = (string)$row['nama_jurusan'];
            if (!isset($jurStats[$jur])) {
                $jurStats[$jur] = ['count' => 0, 'sum' => 0.0, 'sums' => [0, 0, 0, 0, 0]];
            }
            $jurStats[$jur]['count']++;
            $jurStats[$jur]['sum'] += $row['_avg'];
            for ($d = 0; $d < 5; $d++) $jurStats[$jur]['sums'][$d] += $vec[$d];

            // Deteksi kekuatan & kelemahan utama siswa
            $minIdx = 0; $maxIdx = 0;
            for ($d = 1; $d < 5; $d++) {
                if ($vec[$d] < $vec[$minIdx]) $minIdx = $d;
                if ($vec[$d] > $vec[$maxIdx]) $maxIdx = $d;
            }
            $mNames = ['B. Indonesia', 'B. Inggris', 'Matematika', $row['pil1_mapel'] ?: 'Pilihan 1', $row['pil2_mapel'] ?: 'Pilihan 2'];

            $items[] = [
                'id'            => (int)$row['id'],
                'nama'          => (string)($row['nama_siswa'] ?: $row['nama_peserta']),
                'kelas'         => (string)($row['nama_kelas'] ?: '-'),
                'jurusan'       => $jur,
                'avg'           => $row['_avg'],
                'scores'        => $vec,
                'cluster_rank'  => $cRank,
                'cluster_short' => $clusters[$cRank]['short'],
                'cluster_badge' => $clusters[$cRank]['badge'],
                'strongest'     => $mNames[$maxIdx] . ' (' . number_format($vec[$maxIdx], 1) . ')',
                'weakest'       => $mNames[$minIdx] . ' (' . number_format($vec[$minIdx], 1) . ')',
                'rec_bk'        => $clusters[$cRank]['rec_bk'],
            ];
        }

        for ($rIdx = 0; $rIdx < $k; $rIdx++) {
            $clusters[$rIdx]['pct'] = round(($clusters[$rIdx]['count'] / $total) * 100, 1);
        }

        $mapelAvg = [];
        for ($d = 0; $d < 5; $d++) {
            $avgD = round(array_sum($colVals[$d]) / $total, 2);
            $mapelAvg[] = [
                'label'      => $mapelLabels[$d],
                'avg'        => $avgD,
                'kurang_cnt' => $kurangPerMapel[$d],
                'kurang_pct' => round(($kurangPerMapel[$d] / $total) * 100, 1),
            ];
        }

        $jurusanAvg = [];
        foreach ($jurStats as $jName => $js) {
            $jurusanAvg[] = [
                'jurusan' => $jName,
                'count'   => $js['count'],
                'avg'     => round($js['sum'] / $js['count'], 2),
                'bind'    => round($js['sums'][0] / $js['count'], 1),
                'bing'    => round($js['sums'][1] / $js['count'], 1),
                'mat'     => round($js['sums'][2] / $js['count'], 1),
                'pil1'    => round($js['sums'][3] / $js['count'], 1),
                'pil2'    => round($js['sums'][4] / $js['count'], 1),
            ];
        }
        usort($jurusanAvg, static function ($a, $b) { return $b['avg'] <=> $a['avg']; });

        // Cari mapel terlemah & terkuat secara keseluruhan + korelasi Mat vs Pil1
        $sortedM = $mapelAvg;
        usort($sortedM, static function ($a, $b) { return $a['avg'] <=> $b['avg']; });
        $weakestMapel  = $sortedM[0];
        $strongestMapel = $sortedM[count($sortedM) - 1];
        $corrMatPil1   = ml_pearson_corr($colVals[2], $colVals[3]);
        $prioritasCnt  = isset($clusters[$k - 1]) ? $clusters[$k - 1]['count'] : 0;
        $unggulCnt     = isset($clusters[0]) ? $clusters[0]['count'] : 0;

        $insights = [
            'kurikulum' => [
                "Mapel dengan capaian rata-rata terendah adalah <strong>{$weakestMapel['label']}</strong> (rata-rata <strong>{$weakestMapel['avg']}</strong>, {$weakestMapel['kurang_cnt']} siswa / {$weakestMapel['kurang_pct']}% kategori Kurang) — direkomendasikan menjadi fokus penguatan PBM & bank soal.",
                "Mapel terkuat adalah <strong>{$strongestMapel['label']}</strong> (rata-rata <strong>{$strongestMapel['avg']}</strong>).",
                "Korelasi Pearson antara <strong>Matematika</strong> dan <strong>Mapel Pilihan Kejuruan (Pilihan 1)</strong> sebesar <strong>r = {$corrMatPil1}</strong> (" . ($corrMatPil1 >= 0.45 ? 'korelasi positif cukup kuat: penguatan numerasi berdampak langsung ke kompetensi kejuruan' : 'korelasi moderat/rendah: penguatan praktik kejuruan perlu pendekatan kontekstual terpisah') . ").",
            ],
            'bk' => [
                "Terdapat <strong>{$prioritasCnt} siswa</strong> di <strong>Klaster Prioritas Intervensi</strong> yang membutuhkan pendampingan konseling belajar & evaluasi kesiapan kelulusan.",
                "Terdapat <strong>{$unggulCnt} siswa</strong> di <strong>Klaster Unggul</strong> yang sangat potensial diarahkan ke SNBP/UTBK, beasiswa, dan seleksi industri tingkat lanjut.",
            ],
            'kesiswaan' => [
                "<strong>{$unggulCnt} siswa Klaster Unggul</strong> dapat dipetakan sebagai kandidat lomba akademik/LKS dan mentor belajar sebaya.",
                "Perlu sinergi pembinaan disiplin & motivasi belajar bagi <strong>{$prioritasCnt} siswa Klaster Prioritas</strong> bersama Wali Kelas dan Satgas.",
            ],
        ];

        return [
            'total'       => $total,
            'overall_avg' => round(array_sum(array_column($items, 'avg')) / $total, 2),
            'clusters'    => $clusters,
            'mapel_avg'   => $mapelAvg,
            'jurusan_avg' => $jurusanAvg,
            'corr_mat_p1' => $corrMatPil1,
            'insights'    => $insights,
            'items'       => $items,
        ];
    }
}

if (!function_exists('abm_ml_analyze')) {
    /**
     * Analisis ML lengkap untuk data ABM 7 Dimensi (Kelas XI) dari tb_nilai_abm.
     */
    function abm_ml_analyze($conn, int $filterKelas = 0, string $filterJurusan = ''): array
    {
        $where = [];
        if ($filterKelas > 0) {
            $where[] = 'COALESCE(a.id_kelas, s.id_kelas) = ' . $filterKelas;
        }
        if ($filterJurusan !== '') {
            $where[] = "j.nama_jurusan = '" . $conn->real_escape_string($filterJurusan) . "'";
        }
        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sql = "
            SELECT a.*, s.nama_siswa, k.nama_kelas, COALESCE(j.nama_jurusan, 'Lainnya') AS nama_jurusan
            FROM tb_nilai_abm a
            JOIN tb_siswa s ON s.id_siswa = a.id_siswa
            LEFT JOIN tb_kelas k ON k.id_kelas = COALESCE(a.id_kelas, s.id_kelas)
            LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
            {$whereSql}
            ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
        ";

        $dimKeys   = ['klerikal', 'mekanik', 'verbal', 'spasial', 'kuantitatif', 'penggunaan_bahasa', 'penalaran'];
        $dimLabels = ['Klerikal', 'Mekanik', 'Verbal', 'Spasial', 'Kuantitatif', 'Peng. Bahasa', 'Penalaran'];

        $rows = [];
        $vectors = [];
        if ($res = @$conn->query($sql)) {
            while ($r = $res->fetch_assoc()) {
                $vec = [];
                $hasAny = false;
                foreach ($dimKeys as $dk) {
                    if ($r[$dk] !== null && is_numeric($r[$dk])) {
                        $vec[] = (float)$r[$dk];
                        $hasAny = true;
                    } else {
                        $vec[] = 0.0;
                    }
                }
                if (!$hasAny) continue;
                $r['_vec'] = $vec;
                $r['_avg'] = round(array_sum($vec) / 7.0, 1);
                $rows[] = $r;
                $vectors[] = $vec;
            }
        }

        $total = count($rows);
        if ($total === 0) {
            return ['total' => 0, 'clusters' => [], 'dim_avg' => [], 'top_bakat' => [], 'items' => [], 'insights' => []];
        }

        $k = ($total >= 8) ? 4 : max(1, min(3, $total));
        $km = ml_kmeans_cluster($vectors, $k, 30);

        // Beri nama profil klaster secara otomatis berdasarkan dimensi dominan pada centroid-nya!
        $clusters = [];
        $palette = [
            ['#059669', '#d1fae5', 'success'],
            ['#2563eb', '#dbeafe', 'primary'],
            ['#7c3aed', '#ede9fe', 'info'],
            ['#d97706', '#fef3c7', 'warning'],
        ];

        // Urutkan klaster berdasarkan rata-rata centroid
        $cAvg = [];
        for ($c = 0; $c < $k; $c++) $cAvg[$c] = array_sum($km['centroids'][$c]) / 7.0;
        arsort($cAvg);
        $rankMap = [];
        $rk = 0;
        foreach ($cAvg as $origC => $v) $rankMap[$origC] = $rk++;

        foreach ($rankMap as $origC => $newRank) {
            $cent = $km['centroids'][$origC];
            $sortedDims = [];
            for ($d = 0; $d < 7; $d++) $sortedDims[$dimLabels[$d]] = $cent[$d];
            arsort($sortedDims);
            $top2 = array_slice(array_keys($sortedDims), 0, 2);
            $meanC = round(array_sum($cent) / 7.0, 1);

            if ($meanC >= 55) {
                $profileTitle = 'Bakat Tinggi Multi-Dimensi (' . implode(' & ', $top2) . ')';
                $short = 'Tinggi (' . $top2[0] . ')';
            } elseif (in_array('Mekanik', $top2, true) || in_array('Spasial', $top2, true)) {
                $profileTitle = 'Profil Teknik-Praktis (' . implode(' & ', $top2) . ')';
                $short = 'Teknik (' . $top2[0] . ')';
            } elseif (in_array('Kuantitatif', $top2, true) || in_array('Penalaran', $top2, true)) {
                $profileTitle = 'Profil Analitis-Logis (' . implode(' & ', $top2) . ')';
                $short = 'Analitis (' . $top2[0] . ')';
            } elseif (in_array('Verbal', $top2, true) || in_array('Peng. Bahasa', $top2, true)) {
                $profileTitle = 'Profil Komunikasi-Verbal (' . implode(' & ', $top2) . ')';
                $short = 'Verbal (' . $top2[0] . ')';
            } else {
                $profileTitle = 'Profil Administratif / Stimulasi (' . implode(' & ', $top2) . ')';
                $short = 'Stimulasi (' . $top2[0] . ')';
            }

            $pal = $palette[$newRank % count($palette)];
            $clusters[$newRank] = [
                'rank'     => $newRank,
                'name'     => $profileTitle,
                'short'    => $short,
                'color'    => $pal[0],
                'bg'       => $pal[1],
                'badge'    => $pal[2],
                'count'    => 0,
                'pct'      => 0.0,
                'mean'     => $meanC,
                'centroid' => $cent,
            ];
        }
        ksort($clusters);

        $dimSums = array_fill(0, 7, 0.0);
        $topBakatCounts = [];
        $lowFitCount = 0;
        $items = [];

        for ($i = 0; $i < $total; $i++) {
            $row = $rows[$i];
            $vec = $row['_vec'];
            $cRank = $rankMap[$km['assignments'][$i]];
            $clusters[$cRank]['count']++;

            for ($d = 0; $d < 7; $d++) $dimSums[$d] += $vec[$d];

            // Top 2 bakat siswa
            $dMap = [];
            for ($d = 0; $d < 7; $d++) $dMap[$dimLabels[$d]] = $vec[$d];
            arsort($dMap);
            $dKeys = array_keys($dMap);
            $top1 = $dKeys[0];
            $top2 = $dKeys[1];
            $topBakatCounts[$top1] = ($topBakatCounts[$top1] ?? 0) + 1;

            // Cek kesesuaian sederhana dengan jurusan (untuk sinyal BK)
            $jurLow = strtolower((string)$row['nama_jurusan']);
            $fitDims = ['Mekanik', 'Spasial'];
            if (strpos($jurLow, 'kimia') !== false) $fitDims = ['Kuantitatif', 'Penalaran', 'Klerikal'];
            elseif (strpos($jurLow, 'elektron') !== false || strpos($jurLow, 'listrik') !== false) $fitDims = ['Spasial', 'Penalaran', 'Mekanik'];
            elseif (strpos($jurLow, 'agri') !== false || strpos($jurLow, 'tanam') !== false) $fitDims = ['Penalaran', 'Klerikal', 'Spasial'];

            $fitMatch = in_array($top1, $fitDims, true) || in_array($top2, $fitDims, true);
            if (!$fitMatch && $row['_avg'] < 45) $lowFitCount++;

            // Rekomendasi ekskul/pengembangan berdasarkan bakat dominan
            $ekskulRec = 'Klub Kejuruan / LKS';
            if ($top1 === 'Verbal' || $top1 === 'Peng. Bahasa') $ekskulRec = 'OSIS/MPK, Jurnalistik, Debat/Bahasa';
            elseif ($top1 === 'Kuantitatif' || $top1 === 'Penalaran') $ekskulRec = 'KIR / Riset, Robotik, Persiapan TKA';
            elseif ($top1 === 'Klerikal') $ekskulRec = 'Administrasi Organisasi, QC / Kewirausahaan';

            $items[] = [
                'id_siswa'      => (int)$row['id_siswa'],
                'nama'          => (string)$row['nama_siswa'],
                'kelas'         => (string)($row['nama_kelas'] ?: '-'),
                'jurusan'       => (string)$row['nama_jurusan'],
                'avg'           => $row['_avg'],
                'scores'        => $vec,
                'top_bakat'     => $top1 . ' (' . round($dMap[$top1]) . '), ' . $top2 . ' (' . round($dMap[$top2]) . ')',
                'cluster_rank'  => $cRank,
                'cluster_short' => $clusters[$cRank]['short'],
                'cluster_badge' => $clusters[$cRank]['badge'],
                'fit_jurusan'   => $fitMatch ? 'Selaras' : 'Perlu Eksplorasi',
                'ekskul_rec'    => $ekskulRec,
            ];
        }

        for ($rIdx = 0; $rIdx < $k; $rIdx++) {
            $clusters[$rIdx]['pct'] = round(($clusters[$rIdx]['count'] / $total) * 100, 1);
        }

        $dimAvg = [];
        for ($d = 0; $d < 7; $d++) {
            $dimAvg[] = [
                'label' => $dimLabels[$d],
                'avg'   => round($dimSums[$d] / $total, 1),
            ];
        }
        arsort($topBakatCounts);

        $sortedDim = $dimAvg;
        usort($sortedDim, static function ($a, $b) { return $a['avg'] <=> $b['avg']; });
        $weakDim = $sortedDim[0];
        $strongDim = $sortedDim[count($sortedDim) - 1];

        $insights = [
            'bk' => [
                "Bakat terkuat rata-rata siswa Kelas XI adalah <strong>{$strongDim['label']}</strong> (rata-rata <strong>{$strongDim['avg']}</strong>), sedangkan dimensi yang paling perlu distimulasi adalah <strong>{$weakDim['label']}</strong> (<strong>{$weakDim['avg']}</strong>).",
                "Terdapat <strong>{$lowFitCount} siswa</strong> dengan profil bakat yang perlu eksplorasi lebih lanjut terhadap jurusannya — direkomendasikan layanan konseling karier & peminatan PKL.",
            ],
            'kurikulum' => [
                "Dimensi <strong>{$weakDim['label']}</strong> (rata-rata <strong>{$weakDim['avg']}</strong>) menjadi prioritas penguatan metode pembelajaran berbasis proyek (PjBL) di Kelas XI sebelum menghadapi TKA di Kelas XII.",
                "Pengelompokan K-Means menghasilkan <strong>{$k} klaster profil bakat</strong> yang bisa dimanfaatkan guru untuk pembelajaran berdiferensiasi.",
            ],
            'kesiswaan' => [
                "Pemetaan <strong>" . count($topBakatCounts) . " bakat dominan</strong> memudahkan rekrutmen pengurus OSIS/MPK, ekstrakurikuler teknik/riset, dan pembinaan bakat minat siswa secara tepat sasaran.",
            ],
        ];

        return [
            'total'       => $total,
            'overall_avg' => round(array_sum(array_column($items, 'avg')) / $total, 1),
            'clusters'    => $clusters,
            'dim_avg'     => $dimAvg,
            'top_bakat'   => $topBakatCounts,
            'insights'    => $insights,
            'items'       => $items,
        ];
    }
}
