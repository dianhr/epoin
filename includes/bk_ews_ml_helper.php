<?php
/**
 * Early Warning System (EWS) Machine Learning Engine — Level 1 (Pure PHP Trained ML)
 * Metode:
 *   - Supervised Logistic Regression (Batch Gradient Descent + L2 Regularization + Class Balancing)
 *     yang dilatih langsung dari data historis sekolah (absensi, poin, konseling) & disimpan di MySQL (ml_ews_models).
 *   - Statistical Anomaly Detection (Z-Score) & Time-Series Trend + Consecutive Alfa Streak.
 *   - Otomatis fallback ke bobot baseline jika model belum pernah dilatih.
 * Murni PHP + MySQL (tanpa Python, Composer, atau GPU).
 */

if (!function_exists('bk_ews_detect_col')) {
    function bk_ews_detect_col(mysqli $conn, string $table, array $candidates): ?string
    {
        $cols = [];
        if ($res = @$conn->query("SHOW COLUMNS FROM `{$table}`")) {
            while ($r = $res->fetch_assoc()) {
                $cols[strtolower($r['Field'])] = $r['Field'];
            }
        }
        foreach ($candidates as $cand) {
            $k = strtolower($cand);
            if (isset($cols[$k])) {
                return $cols[$k];
            }
        }
        return null;
    }
}

if (!function_exists('bk_ews_table_exists')) {
    function bk_ews_table_exists(mysqli $conn, string $table): bool
    {
        $t = $conn->real_escape_string($table);
        $res = @$conn->query("SHOW TABLES LIKE '{$t}'");
        return ($res && $res->num_rows > 0);
    }
}

if (!function_exists('bk_ews_sigmoid')) {
    function bk_ews_sigmoid(float $z): float
    {
        if ($z > 20.0) return 1.0;
        if ($z < -20.0) return 0.0;
        return 1.0 / (1.0 + exp(-$z));
    }
}

if (!function_exists('bk_ews_mean_std')) {
    /**
     * Hitung mean dan standard deviation populasi.
     * @param float[] $values
     * @return array{mean:float,std:float}
     */
    function bk_ews_mean_std(array $values): array
    {
        $n = count($values);
        if ($n === 0) return ['mean' => 0.0, 'std' => 0.0];
        $mean = array_sum($values) / $n;
        $sumSq = 0.0;
        foreach ($values as $v) {
            $d = $v - $mean;
            $sumSq += $d * $d;
        }
        $std = sqrt($sumSq / $n);
        return ['mean' => $mean, 'std' => $std];
    }
}

if (!function_exists('bk_ews_ensure_model_table')) {
    function bk_ews_ensure_model_table(mysqli $conn): bool
    {
        $sql = "
            CREATE TABLE IF NOT EXISTS ml_ews_models (
                id_model INT AUTO_INCREMENT PRIMARY KEY,
                model_key VARCHAR(64) NOT NULL DEFAULT 'ews_logreg_v1',
                algorithm VARCHAR(120) NOT NULL,
                features_json TEXT NOT NULL,
                weights_json TEXT NOT NULL,
                bias DOUBLE NOT NULL DEFAULT 0,
                scaler_json TEXT NOT NULL,
                metrics_json TEXT NOT NULL,
                sample_total INT NOT NULL DEFAULT 0,
                sample_pos INT NOT NULL DEFAULT 0,
                sample_neg INT NOT NULL DEFAULT 0,
                trained_by VARCHAR(120) NOT NULL DEFAULT 'Sistem',
                trained_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                INDEX idx_active_key (model_key, is_active, id_model)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        return (bool)@$conn->query($sql);
    }
}

if (!function_exists('bk_ews_get_active_model')) {
    /**
     * Mengambil model terlatih aktif terbaru dari tabel ml_ews_models.
     */
    function bk_ews_get_active_model(mysqli $conn): ?array
    {
        if (!bk_ews_table_exists($conn, 'ml_ews_models')) {
            return null;
        }
        $res = @$conn->query("
            SELECT * FROM ml_ews_models
            WHERE model_key = 'ews_logreg_v1' AND is_active = 1
            ORDER BY id_model DESC
            LIMIT 1
        ");
        if (!$res || !($row = $res->fetch_assoc())) {
            return null;
        }
        $features = json_decode((string)$row['features_json'], true);
        $weights  = json_decode((string)$row['weights_json'], true);
        $scaler   = json_decode((string)$row['scaler_json'], true);
        $metrics  = json_decode((string)$row['metrics_json'], true);
        if (!is_array($features) || !is_array($weights) || !is_array($scaler)) {
            return null;
        }
        return [
            'id_model'     => (int)$row['id_model'],
            'algorithm'    => (string)$row['algorithm'],
            'features'     => $features,
            'weights'      => $weights,
            'bias'         => (float)$row['bias'],
            'scaler'       => $scaler,
            'metrics'      => is_array($metrics) ? $metrics : [],
            'sample_total' => (int)$row['sample_total'],
            'sample_pos'   => (int)$row['sample_pos'],
            'sample_neg'   => (int)$row['sample_neg'],
            'trained_by'   => (string)$row['trained_by'],
            'trained_at'   => (string)$row['trained_at'],
        ];
    }
}

if (!function_exists('bk_ews_collect_features')) {
    /**
     * Mengumpulkan vektor fitur mentah untuk seluruh siswa aktif (atau 1 kelas).
     * @return array{students:array,poin_date_aware:bool}
     */
    function bk_ews_collect_features(mysqli $conn, int $idKelasFilter = 0): array
    {
        $hasTbWalas   = bk_ews_table_exists($conn, 'tb_walas');
        $hasAbsensi   = bk_ews_table_exists($conn, 'absensi');
        $hasPoin      = bk_ews_table_exists($conn, 'poin');
        $hasKonseling = bk_ews_table_exists($conn, 'konseling');

        $poinDateCol = $hasPoin
            ? bk_ews_detect_col($conn, 'poin', ['tanggal', 'tgl', 'created_at', 'waktu', 'tgl_poin'])
            : null;
        $konsDateCol = $hasKonseling
            ? bk_ews_detect_col($conn, 'konseling', ['tanggal', 'tgl', 'created_at'])
            : null;

        $students = [];
        $walasJoin = $hasTbWalas
            ? "LEFT JOIN tb_walas w ON k.id_kelas = w.id_kelas LEFT JOIN guru g ON w.id_guru = g.id_guru LEFT JOIN guru g2 ON g2.id_kelas = k.id_kelas"
            : "LEFT JOIN guru g2 ON g2.id_kelas = k.id_kelas";
        $walasSel = $hasTbWalas
            ? "COALESCE(g.nama_guru, g2.nama_guru) AS nama_walas"
            : "g2.nama_guru AS nama_walas";

        $whereKelas = $idKelasFilter > 0 ? ("WHERE s.id_kelas = " . $idKelasFilter) : '';
        $sqlSiswa = "
            SELECT s.id_siswa, s.nama_siswa, s.nis, s.id_kelas,
                   k.nama_kelas, j.nama_jurusan, {$walasSel}
            FROM tb_siswa s
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
            {$walasJoin}
            {$whereKelas}
            ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
        ";
        if ($rs = @$conn->query($sqlSiswa)) {
            while ($r = $rs->fetch_assoc()) {
                $sid = (int)$r['id_siswa'];
                $students[$sid] = [
                    'id_siswa'        => $sid,
                    'nama_siswa'      => $r['nama_siswa'] ?? '-',
                    'nis'             => $r['nis'] ?? '-',
                    'id_kelas'        => (int)($r['id_kelas'] ?? 0),
                    'nama_kelas'      => $r['nama_kelas'] ?? '-',
                    'nama_jurusan'    => $r['nama_jurusan'] ?? '-',
                    'nama_walas'      => $r['nama_walas'] ?? '-',
                    // Fitur Kehadiran
                    'alfa_14d'        => 0,
                    'alfa_prev30d'    => 0,
                    'alfa_total'      => 0,
                    'izin_14d'        => 0,
                    'sakit_14d'       => 0,
                    'hadir_30d'       => 0,
                    'total_30d'       => 0,
                    'max_alfa_streak' => 0,
                    // Fitur Poin
                    'poin_total'      => 0,
                    'poin_30d'        => 0,
                    'frek_poin_30d'   => 0,
                    // Fitur Konseling
                    'kasus_aktif'     => 0,
                    'konseling_60d'   => 0,
                    'konseling_total' => 0,
                ];
            }
        }

        if (empty($students)) {
            return ['students' => [], 'poin_date_aware' => ($poinDateCol !== null)];
        }

        // Agregasi Absensi (Time-Series 14d vs prev 30d + total + streak)
        if ($hasAbsensi) {
            $sqlAbs = "
                SELECT id_siswa,
                       SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') THEN 1 ELSE 0 END) AS alfa_total,
                       SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) THEN 1 ELSE 0 END) AS alfa_14d,
                       SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') AND tanggal < DATE_SUB(CURDATE(), INTERVAL 14 DAY) AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 44 DAY) THEN 1 ELSE 0 END) AS alfa_prev30d,
                       SUM(CASE WHEN LOWER(status) = 'izin' AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) THEN 1 ELSE 0 END) AS izin_14d,
                       SUM(CASE WHEN LOWER(status) = 'sakit' AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) THEN 1 ELSE 0 END) AS sakit_14d,
                       SUM(CASE WHEN LOWER(status) = 'hadir' AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS hadir_30d,
                       SUM(CASE WHEN tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS total_30d
                FROM absensi
                GROUP BY id_siswa
            ";
            if ($ra = @$conn->query($sqlAbs)) {
                while ($row = $ra->fetch_assoc()) {
                    $sid = (int)$row['id_siswa'];
                    if (!isset($students[$sid])) continue;
                    $students[$sid]['alfa_total']   = (int)$row['alfa_total'];
                    $students[$sid]['alfa_14d']     = (int)$row['alfa_14d'];
                    $students[$sid]['alfa_prev30d'] = (int)$row['alfa_prev30d'];
                    $students[$sid]['izin_14d']     = (int)$row['izin_14d'];
                    $students[$sid]['sakit_14d']    = (int)$row['sakit_14d'];
                    $students[$sid]['hadir_30d']    = (int)$row['hadir_30d'];
                    $students[$sid]['total_30d']    = (int)$row['total_30d'];
                }
            }

            $sqlStreak = "
                SELECT id_siswa, tanggal, LOWER(status) AS st
                FROM absensi
                WHERE tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                ORDER BY id_siswa ASC, tanggal ASC
            ";
            if ($rst = @$conn->query($sqlStreak)) {
                $curSid = -1;
                $curStreak = 0;
                $maxStreak = 0;
                while ($row = $rst->fetch_assoc()) {
                    $sid = (int)$row['id_siswa'];
                    if (!isset($students[$sid])) continue;
                    if ($sid !== $curSid) {
                        if ($curSid > 0 && isset($students[$curSid])) {
                            $students[$curSid]['max_alfa_streak'] = $maxStreak;
                        }
                        $curSid = $sid;
                        $curStreak = 0;
                        $maxStreak = 0;
                    }
                    $st = (string)$row['st'];
                    if ($st === 'alfa' || $st === 'alpa') {
                        $curStreak++;
                        if ($curStreak > $maxStreak) $maxStreak = $curStreak;
                    } else {
                        $curStreak = 0;
                    }
                }
                if ($curSid > 0 && isset($students[$curSid])) {
                    $students[$curSid]['max_alfa_streak'] = $maxStreak;
                }
            }
        }

        // Agregasi Poin Pelanggaran
        if ($hasPoin) {
            if ($poinDateCol !== null) {
                $sqlPoin = "
                    SELECT id_siswa,
                           COALESCE(SUM(poin), 0) AS poin_total,
                           COALESCE(SUM(CASE WHEN `{$poinDateCol}` >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN poin ELSE 0 END), 0) AS poin_30d,
                           SUM(CASE WHEN `{$poinDateCol}` >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS frek_poin_30d
                    FROM poin
                    GROUP BY id_siswa
                ";
            } else {
                $sqlPoin = "
                    SELECT id_siswa,
                           COALESCE(SUM(poin), 0) AS poin_total,
                           0 AS poin_30d,
                           COUNT(*) AS frek_poin_30d
                    FROM poin
                    GROUP BY id_siswa
                ";
            }
            if ($rp = @$conn->query($sqlPoin)) {
                while ($row = $rp->fetch_assoc()) {
                    $sid = (int)$row['id_siswa'];
                    if (!isset($students[$sid])) continue;
                    $students[$sid]['poin_total']    = (int)$row['poin_total'];
                    $students[$sid]['poin_30d']      = (int)$row['poin_30d'];
                    $students[$sid]['frek_poin_30d'] = (int)$row['frek_poin_30d'];
                }
            }
        }

        // Agregasi Konseling
        if ($hasKonseling) {
            $sqlKons = $konsDateCol !== null
                ? "SELECT id_siswa,
                          COUNT(*) AS konseling_total,
                          SUM(CASE WHEN LOWER(status) IN ('proses','panggil') THEN 1 ELSE 0 END) AS kasus_aktif,
                          SUM(CASE WHEN `{$konsDateCol}` >= DATE_SUB(CURDATE(), INTERVAL 60 DAY) THEN 1 ELSE 0 END) AS konseling_60d
                   FROM konseling
                   GROUP BY id_siswa"
                : "SELECT id_siswa,
                          COUNT(*) AS konseling_total,
                          SUM(CASE WHEN LOWER(status) IN ('proses','panggil') THEN 1 ELSE 0 END) AS kasus_aktif,
                          COUNT(*) AS konseling_60d
                   FROM konseling
                   GROUP BY id_siswa";
            if ($rk = @$conn->query($sqlKons)) {
                while ($row = $rk->fetch_assoc()) {
                    $sid = (int)$row['id_siswa'];
                    if (!isset($students[$sid])) continue;
                    $students[$sid]['konseling_total'] = (int)$row['konseling_total'];
                    $students[$sid]['kasus_aktif']     = (int)$row['kasus_aktif'];
                    $students[$sid]['konseling_60d']   = (int)$row['konseling_60d'];
                }
            }
        }

        return [
            'students'        => $students,
            'poin_date_aware' => ($poinDateCol !== null),
        ];
    }
}

if (!function_exists('bk_ews_feature_vector')) {
    /**
     * Ekstrak 7 fitur numerik terstruktur untuk Logistic Regression terlatih.
     * @return float[]
     */
    function bk_ews_feature_vector(array $st): array
    {
        $alfa14     = (float)$st['alfa_14d'];
        $alfaPrev30 = (float)$st['alfa_prev30d'];
        $expected14 = ($alfaPrev30 / 30.0) * 14.0;
        $alfaTrend  = max(0.0, $alfa14 - $expected14);

        return [
            min($alfa14, 14.0),                                         // 0: alfa_14d
            min((float)$st['max_alfa_streak'], 10.0),                   // 1: max_alfa_streak
            min($alfaTrend, 10.0),                                      // 2: alfa_trend
            min((float)$st['alfa_total'], 30.0),                        // 3: alfa_total
            min((float)$st['poin_30d'], 60.0),                          // 4: poin_30d
            min((float)$st['poin_total'], 100.0),                       // 5: poin_total
            min((float)((int)$st['izin_14d'] + (int)$st['sakit_14d']), 14.0), // 6: izin_sakit_14d
        ];
    }
}

if (!function_exists('bk_ews_train_model')) {
    /**
     * Melatih Supervised Logistic Regression (Batch Gradient Descent + L2 + Class Balancing)
     * langsung dari data historis sekolah dan menyimpannya ke tabel ml_ews_models.
     */
    function bk_ews_train_model(mysqli $conn, string $trainedBy = 'Sistem'): array
    {
        if (!bk_ews_ensure_model_table($conn)) {
            return ['status' => 'error', 'message' => 'Gagal menyiapkan tabel penyimpanan model ml_ews_models.'];
        }

        $collected = bk_ews_collect_features($conn, 0);
        $students  = $collected['students'];
        $nTotal    = count($students);

        if ($nTotal < 15) {
            return ['status' => 'error', 'message' => 'Jumlah data siswa terlalu sedikit untuk training (minimal 15 siswa).'];
        }

        $featureNames = [
            'alfa_14d',
            'max_alfa_streak',
            'alfa_trend',
            'alfa_total',
            'poin_30d',
            'poin_total',
            'izin_sakit_14d',
        ];
        $nFeat = count($featureNames);

        // 1. Bangun dataset (X, y) dari label historis sekolah
        $posRows = [];
        $negRows = [];
        foreach ($students as $st) {
            $x = bk_ews_feature_vector($st);
            $poinGabungan = (int)$st['poin_total'] + ((int)$st['alfa_total'] * 2);
            $isPositive = (
                (int)$st['konseling_total'] > 0
                || $poinGabungan >= 25
                || (int)$st['alfa_14d'] >= 3
                || (int)$st['max_alfa_streak'] >= 3
            );
            $rec = ['id' => (int)$st['id_siswa'], 'x' => $x, 'y' => $isPositive ? 1 : 0];
            if ($isPositive) $posRows[] = $rec;
            else $negRows[] = $rec;
        }

        $nPos = count($posRows);
        $nNeg = count($negRows);
        if ($nPos < 5 || $nNeg < 5) {
            return [
                'status'  => 'error',
                'message' => "Data historis belum cukup seimbang untuk training (ditemukan {$nPos} kasus bermasalah & {$nNeg} normal; minimal masing-masing 5 siswa). Sistem tetap berjalan menggunakan mode Baseline.",
            ];
        }

        // 2. Stratified 80/20 Train-Test Split (deterministik via hash id_siswa)
        $sortHash = static function ($a, $b) {
            return strcmp(md5('ews_' . $a['id']), md5('ews_' . $b['id']));
        };
        usort($posRows, $sortHash);
        usort($negRows, $sortHash);

        $posTrainCnt = max(4, (int)round($nPos * 0.8));
        $negTrainCnt = max(4, (int)round($nNeg * 0.8));

        $trainSet = array_merge(array_slice($posRows, 0, $posTrainCnt), array_slice($negRows, 0, $negTrainCnt));
        $testSet  = array_merge(array_slice($posRows, $posTrainCnt), array_slice($negRows, $negTrainCnt));
        if (count($testSet) < 4) {
            $testSet = $trainSet; // fallback evaluasi jika dataset sangat kecil
        }

        // 3. Z-Score Standardization pada Train Set
        $means = array_fill(0, $nFeat, 0.0);
        $stds  = array_fill(0, $nFeat, 1.0);
        $nTrain = count($trainSet);
        for ($j = 0; $j < $nFeat; $j++) {
            $col = [];
            foreach ($trainSet as $row) $col[] = $row['x'][$j];
            $ms = bk_ews_mean_std($col);
            $means[$j] = $ms['mean'];
            $stds[$j]  = ($ms['std'] > 0.0001) ? $ms['std'] : 1.0;
        }

        $scaleVec = static function (array $x) use ($means, $stds, $nFeat): array {
            $out = [];
            for ($j = 0; $j < $nFeat; $j++) {
                $out[$j] = ($x[$j] - $means[$j]) / $stds[$j];
            }
            return $out;
        };

        $Xtrain = [];
        $ytrain = [];
        foreach ($trainSet as $row) {
            $Xtrain[] = $scaleVec($row['x']);
            $ytrain[] = (int)$row['y'];
        }

        // 4. Class Balancing + Batch Gradient Descent + L2 Regularization
        $posWeight = min(6.0, $nTrain / (2.0 * max(1, $posTrainCnt)));
        $negWeight = $nTrain / (2.0 * max(1, $negTrainCnt));

        $weights = array_fill(0, $nFeat, 0.0);
        $bias    = 0.0;
        $lr      = 0.08;
        $lambda  = 0.05;
        $epochs  = 450;

        for ($ep = 0; $ep < $epochs; $ep++) {
            $gradW = array_fill(0, $nFeat, 0.0);
            $gradB = 0.0;

            for ($i = 0; $i < $nTrain; $i++) {
                $z = $bias;
                for ($j = 0; $j < $nFeat; $j++) {
                    $z += $weights[$j] * $Xtrain[$i][$j];
                }
                $pred = bk_ews_sigmoid($z);
                $cw   = ($ytrain[$i] === 1) ? $posWeight : $negWeight;
                $err  = $cw * ($pred - $ytrain[$i]);

                $gradB += $err;
                for ($j = 0; $j < $nFeat; $j++) {
                    $gradW[$j] += $err * $Xtrain[$i][$j];
                }
            }

            $bias -= $lr * ($gradB / $nTrain);
            for ($j = 0; $j < $nFeat; $j++) {
                $weights[$j] -= $lr * (($gradW[$j] / $nTrain) + ($lambda * $weights[$j]));
            }
        }

        // 5. Evaluasi pada Hold-out Test Set (20%)
        $tp = 0; $fp = 0; $tn = 0; $fn = 0;
        foreach ($testSet as $row) {
            $xs = $scaleVec($row['x']);
            $z  = $bias;
            for ($j = 0; $j < $nFeat; $j++) $z += $weights[$j] * $xs[$j];
            $predLabel = (bk_ews_sigmoid($z) >= 0.5) ? 1 : 0;
            $actual    = (int)$row['y'];
            if ($predLabel === 1 && $actual === 1) $tp++;
            elseif ($predLabel === 1 && $actual === 0) $fp++;
            elseif ($predLabel === 0 && $actual === 0) $tn++;
            else $fn++;
        }

        $nTest     = max(1, $tp + $fp + $tn + $fn);
        $accuracy  = round((($tp + $tn) / $nTest) * 100, 1);
        $precision = ($tp + $fp) > 0 ? round(($tp / ($tp + $fp)) * 100, 1) : 0.0;
        $recall    = ($tp + $fn) > 0 ? round(($tp / ($tp + $fn)) * 100, 1) : 0.0;
        $f1        = ($precision + $recall) > 0 ? round((2 * $precision * $recall) / ($precision + $recall), 1) : 0.0;

        $metrics = [
            'accuracy'  => $accuracy,
            'precision' => $precision,
            'recall'    => $recall,
            'f1_score'  => $f1,
            'test_size' => $nTest,
            'tp' => $tp, 'fp' => $fp, 'tn' => $tn, 'fn' => $fn,
        ];
        $scaler = ['mean' => $means, 'std' => $stds];

        // 6. Simpan ke MySQL ml_ews_models
        @$conn->query("UPDATE ml_ews_models SET is_active = 0 WHERE model_key = 'ews_logreg_v1'");

        $algo       = 'Trained Logistic Regression (GD+L2) + Z-Score Anomaly';
        $featJson   = json_encode($featureNames);
        $wJson      = json_encode($weights);
        $scalerJson = json_encode($scaler);
        $metJson    = json_encode($metrics);
        $nowStr     = date('Y-m-d H:i:s');

        $stIns = $conn->prepare("
            INSERT INTO ml_ews_models
                (model_key, algorithm, features_json, weights_json, bias, scaler_json, metrics_json, sample_total, sample_pos, sample_neg, trained_by, trained_at, is_active)
            VALUES ('ews_logreg_v1', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");
        if (!$stIns) {
            return ['status' => 'error', 'message' => 'Gagal menyimpan model terlatih: ' . $conn->error];
        }
        $stIns->bind_param('sssdssiiiss', $algo, $featJson, $wJson, $bias, $scalerJson, $metJson, $nTotal, $nPos, $nNeg, $trainedBy, $nowStr);
        $ok = $stIns->execute();
        $err = $stIns->error;
        $stIns->close();

        if (!$ok) {
            return ['status' => 'error', 'message' => 'Gagal menyimpan model terlatih: ' . $err];
        }

        return [
            'status'  => 'success',
            'message' => "Model ML berhasil dilatih dari {$nTotal} siswa ({$nPos} kasus historis). Akurasi: {$accuracy}%, F1-Score: {$f1}%.",
            'metrics' => $metrics,
            'sample_total' => $nTotal,
            'sample_pos'   => $nPos,
            'trained_at'   => date('d/m/Y H:i', strtotime($nowStr)),
        ];
    }
}

if (!function_exists('bk_ews_maybe_auto_train')) {
    /**
     * Auto-retrain mingguan setiap hari Minggu (tanpa perlu cron job).
     * - Jika belum ada model aktif, otomatis mencoba melatih sekali (dengan cooldown harian bila data belum cukup).
     * - Jika model terakhir dilatih sebelum hari Minggu terbaru (00:00), otomatis melatih ulang.
     */
    function bk_ews_maybe_auto_train(mysqli $conn, ?array $activeModel): ?array
    {
        $todayKey = date('Y-m-d');
        if (isset($_SESSION['_ews_autotrain_skip_date']) && $_SESSION['_ews_autotrain_skip_date'] === $todayKey) {
            return $activeModel;
        }

        $lastSundayTs = ((int)date('w') === 0)
            ? strtotime('today 00:00:00')
            : strtotime('last sunday 00:00:00');

        $needTrain = false;
        if ($activeModel === null) {
            $needTrain = true;
        } else {
            $trainedTs = strtotime((string)($activeModel['trained_at'] ?? ''));
            if (!$trainedTs || $trainedTs < $lastSundayTs) {
                $needTrain = true;
            }
        }

        if (!$needTrain) {
            return $activeModel;
        }

        $res = bk_ews_train_model($conn, 'Auto-Train Mingguan (Minggu)');
        if (($res['status'] ?? '') === 'success') {
            $fresh = bk_ews_get_active_model($conn);
            return $fresh ?: $activeModel;
        }

        // Jika gagal karena data historis belum mencukupi, jangan ulangi terus di hari yang sama
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_ews_autotrain_skip_date'] = $todayKey;
        }
        return $activeModel;
    }
}

if (!function_exists('bk_ews_analyze')) {
    /**
     * Menjalankan analisis EWS ML untuk seluruh siswa aktif (atau 1 kelas).
     * Otomatis menggunakan model terlatih (ml_ews_models) jika tersedia,
     * otomatis melatih ulang setiap hari Minggu, atau fallback ke bobot baseline jika data belum cukup.
     *
     * @param mysqli $conn
     * @param array  $opts ['id_kelas' => 0]
     * @return array
     */
    function bk_ews_analyze(mysqli $conn, array $opts = []): array
    {
        $idKelasFilter = isset($opts['id_kelas']) ? (int)$opts['id_kelas'] : 0;
        $trainedModel  = bk_ews_get_active_model($conn);
        $trainedModel  = bk_ews_maybe_auto_train($conn, $trainedModel);
        $collected     = bk_ews_collect_features($conn, $idKelasFilter);
        $students      = $collected['students'];
        $poinDateAware = $collected['poin_date_aware'];

        $nextSundayTs  = strtotime('next sunday');
        $nextAutoTrain = 'Minggu, ' . date('d/m/Y', $nextSundayTs);

        $totalSiswa = count($students);
        $modelInfo = $trainedModel ? [
            'mode'            => 'trained',
            'label'           => 'Model Terlatih (Data Sekolah)',
            'algorithm'       => $trainedModel['algorithm'],
            'trained_at'      => date('d/m/Y H:i', strtotime($trainedModel['trained_at'])),
            'trained_by'      => $trainedModel['trained_by'],
            'sample_total'    => $trainedModel['sample_total'],
            'sample_pos'      => $trainedModel['sample_pos'],
            'metrics'         => $trainedModel['metrics'],
            'auto_schedule'   => 'Setiap Minggu',
            'next_auto_train' => $nextAutoTrain,
        ] : [
            'mode'            => 'baseline',
            'label'           => 'Mode Baseline (Belum Dilatih)',
            'algorithm'       => 'Hybrid Logistic Risk Scoring + Z-Score Anomaly',
            'trained_at'      => '-',
            'trained_by'      => '-',
            'sample_total'    => 0,
            'sample_pos'      => 0,
            'metrics'         => [],
            'auto_schedule'   => 'Setiap Minggu',
            'next_auto_train' => $nextAutoTrain,
        ];

        if ($totalSiswa === 0) {
            return [
                'summary' => [
                    'total_dianalisis' => 0,
                    'risiko_tinggi'    => 0,
                    'risiko_sedang'    => 0,
                    'risiko_rendah'    => 0,
                    'anomali_count'    => 0,
                    'aman'             => 0,
                    'poin_date_aware'  => $poinDateAware,
                    'mean_alfa'        => 0,
                    'std_alfa'         => 0,
                    'mean_poin'        => 0,
                    'std_poin'         => 0,
                    'model_mode'       => $modelInfo['mode'],
                    'model_info'       => $modelInfo,
                    'generated_at'     => date('d/m/Y H:i'),
                ],
                'items' => [],
            ];
        }

        // Statistik Populasi untuk Z-Score Anomaly Detection
        $vecAlfaTotal  = [];
        $vecAlfaRecent = [];
        $vecPoinTotal  = [];
        foreach ($students as $st) {
            $vecAlfaTotal[]  = (float)$st['alfa_total'];
            $vecAlfaRecent[] = (float)$st['alfa_14d'];
            $vecPoinTotal[]  = (float)$st['poin_total'];
        }
        $statAlfaTotal  = bk_ews_mean_std($vecAlfaTotal);
        $statAlfaRecent = bk_ews_mean_std($vecAlfaRecent);
        $statPoinTotal  = bk_ews_mean_std($vecPoinTotal);

        $items = [];
        $summary = [
            'total_dianalisis' => $totalSiswa,
            'risiko_tinggi'    => 0,
            'risiko_sedang'    => 0,
            'risiko_rendah'    => 0,
            'anomali_count'    => 0,
            'aman'             => 0,
            'poin_date_aware'  => $poinDateAware,
            'mean_alfa'        => round($statAlfaTotal['mean'], 2),
            'std_alfa'         => round($statAlfaTotal['std'], 2),
            'mean_poin'        => round($statPoinTotal['mean'], 2),
            'std_poin'         => round($statPoinTotal['std'], 2),
            'model_mode'       => $modelInfo['mode'],
            'model_info'       => $modelInfo,
            'generated_at'     => date('d/m/Y H:i'),
        ];

        foreach ($students as $st) {
            $alfa14      = (int)$st['alfa_14d'];
            $alfaPrev30  = (int)$st['alfa_prev30d'];
            $alfaTotal   = (int)$st['alfa_total'];
            $izin14      = (int)$st['izin_14d'];
            $sakit14     = (int)$st['sakit_14d'];
            $streak      = (int)$st['max_alfa_streak'];
            $poinTotal   = (int)$st['poin_total'];
            $poin30      = (int)$st['poin_30d'];
            $kasusAktif  = (int)$st['kasus_aktif'];
            $kons60      = (int)$st['konseling_60d'];

            // Siswa tanpa sinyal risiko sama sekali -> Aman (0%)
            $hasAnySignal = ($alfaTotal > 0 || $poinTotal > 0 || $kasusAktif > 0 || ($izin14 + $sakit14) >= 4);
            if (!$hasAnySignal) {
                $summary['aman']++;
                continue;
            }

            // A. Time-Series Trend
            $expected14FromPrev = ($alfaPrev30 / 30.0) * 14.0;
            $alfaTrendDelta = max(0.0, $alfa14 - $expected14FromPrev);

            $nonHadirPct30 = $st['total_30d'] > 0
                ? round((($st['total_30d'] - $st['hadir_30d']) / $st['total_30d']) * 100, 1)
                : 0.0;

            // B. Statistical Anomaly Detection (Z-Score)
            $zAlfaTotal  = ($statAlfaTotal['std'] > 0.0001)  ? (($alfaTotal - $statAlfaTotal['mean']) / $statAlfaTotal['std']) : 0.0;
            $zAlfaRecent = ($statAlfaRecent['std'] > 0.0001) ? (($alfa14 - $statAlfaRecent['mean']) / $statAlfaRecent['std']) : 0.0;
            $zPoinTotal  = ($statPoinTotal['std'] > 0.0001)  ? (($poinTotal - $statPoinTotal['mean']) / $statPoinTotal['std']) : 0.0;
            $maxZ        = max($zAlfaTotal, $zAlfaRecent, $zPoinTotal);
            $isAnomaly   = ($maxZ >= 1.5);

            // C. Risk Scoring: Gunakan Model Terlatih jika ada, atau fallback ke Baseline
            if ($trainedModel !== null) {
                $xVec   = bk_ews_feature_vector($st);
                $means  = $trainedModel['scaler']['mean'] ?? [];
                $stds   = $trainedModel['scaler']['std'] ?? [];
                $wArr   = $trainedModel['weights'] ?? [];
                $logit  = (float)$trainedModel['bias'];
                $nFeat  = count($xVec);
                for ($j = 0; $j < $nFeat; $j++) {
                    $m = isset($means[$j]) ? (float)$means[$j] : 0.0;
                    $s = (isset($stds[$j]) && (float)$stds[$j] > 0.0001) ? (float)$stds[$j] : 1.0;
                    $w = isset($wArr[$j]) ? (float)$wArr[$j] : 0.0;
                    $logit += $w * (($xVec[$j] - $m) / $s);
                }
                // Tambahkan sinyal anomali Z-Score & kasus konseling aktif secara terkontrol
                if ($maxZ >= 1.5) $logit += 0.35 * min($maxZ - 1.0, 3.0);
                if ($kasusAktif > 0) $logit += 0.50 * min($kasusAktif, 2);
            } else {
                $logit = -2.55
                    + (0.72 * min($alfa14, 8))
                    + (0.65 * max(0, min($streak - 1, 5)))
                    + (0.48 * min($alfaTrendDelta, 6.0))
                    + (0.14 * min($alfaTotal, 15))
                    + (0.09 * min($poin30, 40))
                    + (0.045 * min($poinTotal, 60))
                    + (0.55 * max(0.0, min($maxZ - 1.0, 3.5)))
                    + (0.70 * min($kasusAktif, 3))
                    + (0.18 * max(0, min(($izin14 + $sakit14) - 3, 5)));
            }

            $riskScore = (int)round(bk_ews_sigmoid($logit) * 100);
            if ($riskScore < 1) $riskScore = 1;
            if ($riskScore > 99) $riskScore = 99;

            if ($riskScore >= 70) {
                $level = 'tinggi';
                $levelLabel = 'Risiko Tinggi';
                $summary['risiko_tinggi']++;
            } elseif ($riskScore >= 40) {
                $level = 'sedang';
                $levelLabel = 'Waspada (EWS)';
                $summary['risiko_sedang']++;
            } elseif ($riskScore >= 20) {
                $level = 'rendah';
                $levelLabel = 'Pantau Ringan';
                $summary['risiko_rendah']++;
            } else {
                $summary['aman']++;
                continue;
            }

            if ($isAnomaly) {
                $summary['anomali_count']++;
            }

            // D. Explainable AI: Fokus Masalah & Faktor Penyebab
            $attScore = ($alfa14 * 3.0) + ($streak * 2.5) + ($alfaTotal * 0.8) + ($alfaTrendDelta * 2.0);
            $poiScore = ($poin30 * 0.4) + ($poinTotal * 0.25);
            if ($attScore > 0 && $poiScore > 0 && min($attScore, $poiScore) >= 0.35 * max($attScore, $poiScore)) {
                $fokus = 'kombinasi';
                $fokusLabel = 'Poin & Kehadiran';
            } elseif ($attScore >= $poiScore) {
                $fokus = 'kehadiran';
                $fokusLabel = 'Kehadiran';
            } else {
                $fokus = 'poin';
                $fokusLabel = 'Poin Pelanggaran';
            }

            $reasons = [];
            if ($alfa14 >= 2) {
                $reasons[] = "Alfa {$alfa14}x dalam 14 hari terakhir";
            } elseif ($alfa14 === 1) {
                $reasons[] = "Alfa 1x dalam 14 hari terakhir";
            }
            if ($streak >= 2) {
                $reasons[] = "Alfa beruntun {$streak} hari";
            }
            if ($alfaTrendDelta >= 1.2) {
                $reasons[] = "Tren ketidakhadiran memburuk (+" . round($alfaTrendDelta, 1) . ")";
            }
            if ($poin30 >= 10) {
                $reasons[] = "Laju poin +{$poin30} dalam 30 hari";
            }
            if ($poinTotal >= 20) {
                $reasons[] = "Total poin pelanggaran {$poinTotal}";
            } elseif ($poinTotal > 0 && $poin30 < 10) {
                $reasons[] = "Memiliki {$poinTotal} poin pelanggaran";
            }
            if ($isAnomaly) {
                $reasons[] = "Anomali statistik (Z = +" . number_format($maxZ, 1) . "σ)";
            }
            if ($kasusAktif > 0) {
                $reasons[] = "{$kasusAktif} kasus konseling masih aktif";
            }
            if (($izin14 + $sakit14) >= 4) {
                $reasons[] = "Izin/Sakit " . ($izin14 + $sakit14) . "x dalam 14 hari";
            }
            if (empty($reasons) && $alfaTotal > 0) {
                $reasons[] = "Akumulasi {$alfaTotal} hari alfa";
            }

            if ($level === 'tinggi') {
                $rekomendasi = ($streak >= 2 || $alfa14 >= 3)
                    ? 'Segera jadwalkan Home Visit & hubungi orang tua'
                    : 'Panggil siswa untuk konseling intensif & koordinasi orang tua';
            } elseif ($level === 'sedang') {
                $rekomendasi = 'Jadwalkan konseling preventif & konfirmasi ke Wali Kelas';
            } else {
                $rekomendasi = 'Pantau perkembangan kehadiran/poin 2 minggu ke depan';
            }

            $items[] = [
                'id_siswa'        => $st['id_siswa'],
                'nama_siswa'      => $st['nama_siswa'],
                'nis'             => $st['nis'],
                'id_kelas'        => $st['id_kelas'],
                'nama_kelas'      => $st['nama_kelas'],
                'nama_jurusan'    => $st['nama_jurusan'],
                'nama_walas'      => $st['nama_walas'],
                'risk_score'      => $riskScore,
                'level'           => $level,
                'level_label'     => $levelLabel,
                'fokus'           => $fokus,
                'fokus_label'     => $fokusLabel,
                'is_anomaly'      => $isAnomaly,
                'max_z'           => round($maxZ, 2),
                'alfa_14d'        => $alfa14,
                'alfa_total'      => $alfaTotal,
                'max_alfa_streak' => $streak,
                'non_hadir_pct30' => $nonHadirPct30,
                'poin_total'      => $poinTotal,
                'poin_30d'        => $poin30,
                'kasus_aktif'     => $kasusAktif,
                'konseling_60d'   => $kons60,
                'reasons'         => array_slice($reasons, 0, 4),
                'rekomendasi'     => $rekomendasi,
            ];
        }

        usort($items, static function ($a, $b) {
            if ($b['risk_score'] !== $a['risk_score']) return $b['risk_score'] <=> $a['risk_score'];
            if ($b['max_z'] !== $a['max_z']) return $b['max_z'] <=> $a['max_z'];
            return ($b['poin_total'] + $b['alfa_total'] * 2) <=> ($a['poin_total'] + $a['alfa_total'] * 2);
        });

        // Catat snapshot mingguan otomatis untuk analisis sekolah (bukan filter 1 kelas)
        if ($idKelasFilter === 0 && function_exists('bk_ews_record_weekly_snapshot')) {
            bk_ews_record_weekly_snapshot($conn, $summary);
        }

        return [
            'summary' => $summary,
            'items'   => $items,
        ];
    }
}

if (!function_exists('bk_ews_ensure_weekly_table')) {
    function bk_ews_ensure_weekly_table(mysqli $conn): bool
    {
        $sql = "
            CREATE TABLE IF NOT EXISTS ml_ews_weekly_snapshots (
                id_snapshot INT AUTO_INCREMENT PRIMARY KEY,
                week_key VARCHAR(12) NOT NULL UNIQUE,
                week_start DATE NOT NULL,
                week_end DATE NOT NULL,
                risiko_tinggi INT NOT NULL DEFAULT 0,
                risiko_sedang INT NOT NULL DEFAULT 0,
                anomali_count INT NOT NULL DEFAULT 0,
                total_dianalisis INT NOT NULL DEFAULT 0,
                source VARCHAR(24) NOT NULL DEFAULT 'live',
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_week_start (week_start)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        return (bool)@$conn->query($sql);
    }
}

if (!function_exists('bk_ews_record_weekly_snapshot')) {
    function bk_ews_record_weekly_snapshot(mysqli $conn, array $summary): void
    {
        if (!bk_ews_ensure_weekly_table($conn)) return;

        $dt = new DateTimeImmutable('today');
        $dow = (int)$dt->format('N'); // 1=Mon .. 7=Sun
        $weekStart = $dt->modify('-' . ($dow - 1) . ' days');
        $weekEnd   = $weekStart->modify('+6 days');
        $weekKey   = $weekStart->format('o-\WW');
        $wsStr     = $weekStart->format('Y-m-d');
        $weStr     = $weekEnd->format('Y-m-d');

        $rTinggi = (int)($summary['risiko_tinggi'] ?? 0);
        $rSedang = (int)($summary['risiko_sedang'] ?? 0);
        $anomali = (int)($summary['anomali_count'] ?? 0);
        $total   = (int)($summary['total_dianalisis'] ?? 0);

        $st = @$conn->prepare("
            INSERT INTO ml_ews_weekly_snapshots
                (week_key, week_start, week_end, risiko_tinggi, risiko_sedang, anomali_count, total_dianalisis, source, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'live', NOW())
            ON DUPLICATE KEY UPDATE
                week_start = VALUES(week_start),
                week_end = VALUES(week_end),
                risiko_tinggi = VALUES(risiko_tinggi),
                risiko_sedang = VALUES(risiko_sedang),
                anomali_count = VALUES(anomali_count),
                total_dianalisis = VALUES(total_dianalisis),
                source = 'live',
                updated_at = NOW()
        ");
        if ($st) {
            $st->bind_param('sssiiii', $weekKey, $wsStr, $weStr, $rTinggi, $rSedang, $anomali, $total);
            @$st->execute();
            $st->close();
        }
    }
}

if (!function_exists('bk_ews_compute_historical_week_summary')) {
    /**
     * Rekonstruksi cepat ringkasan EWS per tanggal historis ($asOfDate) untuk backfill grafik mingguan.
     */
    function bk_ews_compute_historical_week_summary(mysqli $conn, string $asOfDate, ?array $trainedModel): array
    {
        $asOfEsc = $conn->real_escape_string($asOfDate);
        $hasAbsensi   = bk_ews_table_exists($conn, 'absensi');
        $hasPoin      = bk_ews_table_exists($conn, 'poin');
        $hasKonseling = bk_ews_table_exists($conn, 'konseling');
        $poinDateCol  = $hasPoin ? bk_ews_detect_col($conn, 'poin', ['tanggal', 'tgl', 'created_at', 'waktu', 'tgl_poin']) : null;
        $konsDateCol  = $hasKonseling ? bk_ews_detect_col($conn, 'konseling', ['tanggal', 'tgl', 'created_at']) : null;

        $students = [];
        if ($rs = @$conn->query("SELECT id_siswa FROM tb_siswa")) {
            while ($r = $rs->fetch_assoc()) {
                $sid = (int)$r['id_siswa'];
                $students[$sid] = [
                    'alfa_14d' => 0, 'alfa_prev30d' => 0, 'alfa_total' => 0,
                    'izin_14d' => 0, 'sakit_14d' => 0, 'hadir_30d' => 0, 'total_30d' => 0,
                    'max_alfa_streak' => 0, 'poin_total' => 0, 'poin_30d' => 0,
                    'frek_poin_30d' => 0, 'kasus_aktif' => 0, 'konseling_60d' => 0, 'konseling_total' => 0,
                ];
            }
        }
        $totalSiswa = count($students);
        if ($totalSiswa === 0) {
            return ['risiko_tinggi' => 0, 'risiko_sedang' => 0, 'anomali_count' => 0, 'total_dianalisis' => 0];
        }

        if ($hasAbsensi) {
            $sqlAbs = "
                SELECT id_siswa,
                       SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') THEN 1 ELSE 0 END) AS alfa_total,
                       SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') AND tanggal > DATE_SUB('{$asOfEsc}', INTERVAL 14 DAY) THEN 1 ELSE 0 END) AS alfa_14d,
                       SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') AND tanggal <= DATE_SUB('{$asOfEsc}', INTERVAL 14 DAY) AND tanggal > DATE_SUB('{$asOfEsc}', INTERVAL 44 DAY) THEN 1 ELSE 0 END) AS alfa_prev30d,
                       SUM(CASE WHEN LOWER(status) = 'izin' AND tanggal > DATE_SUB('{$asOfEsc}', INTERVAL 14 DAY) THEN 1 ELSE 0 END) AS izin_14d,
                       SUM(CASE WHEN LOWER(status) = 'sakit' AND tanggal > DATE_SUB('{$asOfEsc}', INTERVAL 14 DAY) THEN 1 ELSE 0 END) AS sakit_14d,
                       SUM(CASE WHEN LOWER(status) = 'hadir' AND tanggal > DATE_SUB('{$asOfEsc}', INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS hadir_30d,
                       SUM(CASE WHEN tanggal > DATE_SUB('{$asOfEsc}', INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS total_30d
                FROM absensi
                WHERE tanggal <= '{$asOfEsc}'
                GROUP BY id_siswa
            ";
            if ($ra = @$conn->query($sqlAbs)) {
                while ($row = $ra->fetch_assoc()) {
                    $sid = (int)$row['id_siswa'];
                    if (!isset($students[$sid])) continue;
                    $students[$sid]['alfa_total']   = (int)$row['alfa_total'];
                    $students[$sid]['alfa_14d']     = (int)$row['alfa_14d'];
                    $students[$sid]['alfa_prev30d'] = (int)$row['alfa_prev30d'];
                    $students[$sid]['izin_14d']     = (int)$row['izin_14d'];
                    $students[$sid]['sakit_14d']    = (int)$row['sakit_14d'];
                    $students[$sid]['hadir_30d']    = (int)$row['hadir_30d'];
                    $students[$sid]['total_30d']    = (int)$row['total_30d'];
                }
            }

            $sqlStreak = "
                SELECT id_siswa, LOWER(status) AS st
                FROM absensi
                WHERE tanggal <= '{$asOfEsc}' AND tanggal > DATE_SUB('{$asOfEsc}', INTERVAL 30 DAY)
                ORDER BY id_siswa ASC, tanggal ASC
            ";
            if ($rst = @$conn->query($sqlStreak)) {
                $curSid = -1; $curStreak = 0; $maxStreak = 0;
                while ($row = $rst->fetch_assoc()) {
                    $sid = (int)$row['id_siswa'];
                    if (!isset($students[$sid])) continue;
                    if ($sid !== $curSid) {
                        if ($curSid > 0 && isset($students[$curSid])) $students[$curSid]['max_alfa_streak'] = $maxStreak;
                        $curSid = $sid; $curStreak = 0; $maxStreak = 0;
                    }
                    if ($row['st'] === 'alfa' || $row['st'] === 'alpa') {
                        $curStreak++;
                        if ($curStreak > $maxStreak) $maxStreak = $curStreak;
                    } else {
                        $curStreak = 0;
                    }
                }
                if ($curSid > 0 && isset($students[$curSid])) $students[$curSid]['max_alfa_streak'] = $maxStreak;
            }
        }

        if ($hasPoin) {
            if ($poinDateCol !== null) {
                $sqlPoin = "
                    SELECT id_siswa,
                           COALESCE(SUM(poin), 0) AS poin_total,
                           COALESCE(SUM(CASE WHEN `{$poinDateCol}` > DATE_SUB('{$asOfEsc}', INTERVAL 30 DAY) THEN poin ELSE 0 END), 0) AS poin_30d
                    FROM poin
                    WHERE `{$poinDateCol}` <= '{$asOfEsc}'
                    GROUP BY id_siswa
                ";
            } else {
                $sqlPoin = "SELECT id_siswa, COALESCE(SUM(poin), 0) AS poin_total, 0 AS poin_30d FROM poin GROUP BY id_siswa";
            }
            if ($rp = @$conn->query($sqlPoin)) {
                while ($row = $rp->fetch_assoc()) {
                    $sid = (int)$row['id_siswa'];
                    if (!isset($students[$sid])) continue;
                    $students[$sid]['poin_total'] = (int)$row['poin_total'];
                    $students[$sid]['poin_30d']   = (int)$row['poin_30d'];
                }
            }
        }

        if ($hasKonseling) {
            $whereK = $konsDateCol ? "WHERE `{$konsDateCol}` <= '{$asOfEsc}'" : '';
            $sel60  = $konsDateCol
                ? "SUM(CASE WHEN `{$konsDateCol}` > DATE_SUB('{$asOfEsc}', INTERVAL 60 DAY) THEN 1 ELSE 0 END) AS kons60"
                : "COUNT(*) AS kons60";
            $sqlK = "
                SELECT id_siswa,
                       SUM(CASE WHEN LOWER(COALESCE(status,'')) NOT IN ('selesai','closed','tuntas') THEN 1 ELSE 0 END) AS kasus_aktif,
                       {$sel60}
                FROM konseling
                {$whereK}
                GROUP BY id_siswa
            ";
            if ($rk = @$conn->query($sqlK)) {
                while ($row = $rk->fetch_assoc()) {
                    $sid = (int)$row['id_siswa'];
                    if (!isset($students[$sid])) continue;
                    $students[$sid]['kasus_aktif']   = (int)$row['kasus_aktif'];
                    $students[$sid]['konseling_60d'] = (int)$row['kons60'];
                }
            }
        }

        $alfaStats = bk_ews_mean_std(array_column($students, 'alfa_total'));
        $poinStats = bk_ews_mean_std(array_column($students, 'poin_total'));

        $rTinggi = 0; $rSedang = 0; $anomali = 0;
        foreach ($students as $st) {
            $alfaTotal = $st['alfa_total'];
            $poinTotal = $st['poin_total'];
            $zAlfa = ($alfaStats['std'] > 0.0001) ? (($alfaTotal - $alfaStats['mean']) / $alfaStats['std']) : 0.0;
            $zPoin = ($poinStats['std'] > 0.0001) ? (($poinTotal - $poinStats['mean']) / $poinStats['std']) : 0.0;
            $maxZ  = max($zAlfa, $zPoin);
            $isAnomaly = ($maxZ >= 1.5 && ($alfaTotal >= 2 || $poinTotal >= 15));

            if ($trainedModel !== null && count($trainedModel['weights']) === 7) {
                $xRaw = bk_ews_feature_vector($st);
                $zLin = (float)$trainedModel['bias'];
                for ($j = 0; $j < 7; $j++) {
                    $m = (float)($trainedModel['scaler']['means'][$j] ?? 0.0);
                    $sd = (float)($trainedModel['scaler']['stds'][$j] ?? 1.0);
                    $xs = ($sd > 1e-6) ? (($xRaw[$j] - $m) / $sd) : 0.0;
                    $zLin += ((float)$trainedModel['weights'][$j]) * $xs;
                }
                $prob = bk_ews_sigmoid($zLin);
            } else {
                $alfaRate14 = $st['alfa_14d'] / 14.0;
                $alfaRatePrev = $st['alfa_prev30d'] / 30.0;
                $trendSlope = max(0.0, ($alfaRate14 - $alfaRatePrev) * 14.0);
                $nonHadirPct = ($st['total_30d'] > 0) ? (1.0 - ($st['hadir_30d'] / $st['total_30d'])) : 0.0;
                $zLin = -2.85
                    + 0.72 * min(6, $st['alfa_14d'])
                    + 0.55 * min(5, $st['max_alfa_streak'])
                    + 0.50 * min(4.0, $trendSlope)
                    + 0.14 * min(15, $alfaTotal)
                    + 1.35 * $nonHadirPct
                    + 0.045 * min(120, $poinTotal)
                    + 0.035 * min(60, $st['poin_30d'])
                    + 0.55 * min(3, $st['kasus_aktif'])
                    + 0.35 * max(0.0, min(4.0, $maxZ - 1.0));
                $prob = bk_ews_sigmoid($zLin);
            }

            if ($alfaTotal === 0 && $poinTotal === 0 && $st['kasus_aktif'] === 0 && $st['konseling_60d'] === 0) {
                $prob = min($prob, 0.04);
            }
            $riskScore = (int)round($prob * 100);
            if ($isAnomaly) $anomali++;
            if ($riskScore >= 70) $rTinggi++;
            elseif ($riskScore >= 40) $rSedang++;
        }

        return [
            'risiko_tinggi'    => $rTinggi,
            'risiko_sedang'    => $rSedang,
            'anomali_count'    => $anomali,
            'total_dianalisis' => $totalSiswa,
        ];
    }
}

if (!function_exists('bk_ews_get_weekly_history')) {
    /**
     * Mengambil tren mingguan EWS selama $weeks minggu terakhir (default 8 minggu).
     * Otomatis melakukan backfill sekali untuk minggu lampau yang belum tersimpan.
     */
    function bk_ews_get_weekly_history(mysqli $conn, int $weeks = 8): array
    {
        $weeks = max(4, min(16, $weeks));
        if (!bk_ews_ensure_weekly_table($conn)) {
            return [];
        }

        $dt = new DateTimeImmutable('today');
        $dow = (int)$dt->format('N');
        $curWeekStart = $dt->modify('-' . ($dow - 1) . ' days');

        $expectedWeeks = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $ws = $curWeekStart->modify('-' . ($i * 7) . ' days');
            $we = $ws->modify('+6 days');
            $wk = $ws->format('o-\WW');
            $expectedWeeks[$wk] = [
                'week_key'   => $wk,
                'week_start' => $ws->format('Y-m-d'),
                'week_end'   => $we->format('Y-m-d'),
                'is_current' => ($i === 0),
            ];
        }

        $existing = [];
        $keys = array_keys($expectedWeeks);
        $inList = "'" . implode("','", array_map([$conn, 'real_escape_string'], $keys)) . "'";
        if ($res = @$conn->query("SELECT week_key, week_start, week_end, risiko_tinggi, risiko_sedang, anomali_count, total_dianalisis, source FROM ml_ews_weekly_snapshots WHERE week_key IN ({$inList})")) {
            while ($r = $res->fetch_assoc()) {
                $existing[$r['week_key']] = $r;
            }
        }

        // Backfill minggu lampau yang belum ada di tabel snapshot
        $trainedModel = null;
        $modelLoaded = false;
        foreach ($expectedWeeks as $wk => $meta) {
            if (isset($existing[$wk]) || $meta['is_current']) {
                continue;
            }
            if (!$modelLoaded) {
                $trainedModel = bk_ews_get_active_model($conn);
                $modelLoaded = true;
            }
            $hist = bk_ews_compute_historical_week_summary($conn, $meta['week_end'], $trainedModel);
            $st = @$conn->prepare("
                INSERT IGNORE INTO ml_ews_weekly_snapshots
                    (week_key, week_start, week_end, risiko_tinggi, risiko_sedang, anomali_count, total_dianalisis, source, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'backfill', NOW())
            ");
            if ($st) {
                $st->bind_param(
                    'sssiiii',
                    $wk,
                    $meta['week_start'],
                    $meta['week_end'],
                    $hist['risiko_tinggi'],
                    $hist['risiko_sedang'],
                    $hist['anomali_count'],
                    $hist['total_dianalisis']
                );
                @$st->execute();
                $st->close();
            }
            $existing[$wk] = [
                'week_key'         => $wk,
                'week_start'       => $meta['week_start'],
                'week_end'         => $meta['week_end'],
                'risiko_tinggi'    => $hist['risiko_tinggi'],
                'risiko_sedang'    => $hist['risiko_sedang'],
                'anomali_count'    => $hist['anomali_count'],
                'total_dianalisis' => $hist['total_dianalisis'],
                'source'           => 'backfill',
            ];
        }

        $bulanShort = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $out = [];
        $prev = null;
        foreach ($expectedWeeks as $wk => $meta) {
            $row = $existing[$wk] ?? [
                'risiko_tinggi' => 0, 'risiko_sedang' => 0, 'anomali_count' => 0, 'total_dianalisis' => 0, 'source' => 'live',
            ];
            $tsS = strtotime($meta['week_start']);
            $tsE = strtotime($meta['week_end']);
            $bS = $bulanShort[(int)date('n', $tsS)] ?? date('M', $tsS);
            $bE = $bulanShort[(int)date('n', $tsE)] ?? date('M', $tsE);
            $rangeLbl = ($bS === $bE)
                ? (date('j', $tsS) . '-' . date('j', $tsE) . ' ' . $bE)
                : (date('j', $tsS) . ' ' . $bS . '-' . date('j', $tsE) . ' ' . $bE);
            $wNum = substr($wk, -2);

            $cur = [
                'week_key'         => $wk,
                'label'            => 'M' . $wNum . ' (' . $rangeLbl . ')',
                'short_label'      => $rangeLbl,
                'week_start'       => $meta['week_start'],
                'week_end'         => $meta['week_end'],
                'is_current'       => $meta['is_current'],
                'risiko_tinggi'    => (int)$row['risiko_tinggi'],
                'risiko_sedang'    => (int)$row['risiko_sedang'],
                'anomali_count'    => (int)$row['anomali_count'],
                'total_dianalisis' => (int)$row['total_dianalisis'],
                'delta_tinggi'     => $prev !== null ? ((int)$row['risiko_tinggi'] - $prev['risiko_tinggi']) : null,
                'delta_sedang'     => $prev !== null ? ((int)$row['risiko_sedang'] - $prev['risiko_sedang']) : null,
                'delta_anomali'    => $prev !== null ? ((int)$row['anomali_count'] - $prev['anomali_count']) : null,
            ];
            $out[] = $cur;
            $prev = $cur;
        }

        return $out;
    }
}
