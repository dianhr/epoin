<?php
/**
 * Helper bersama untuk halaman rapor (dashboard/rapor/index.php & cetak.php).
 * Berisi:
 *  - get_semester_dates()   : rentang tanggal semester (tahan format tahun pelajaran)
 *  - format_capaian_text()  : menyusun kalimat capaian kompetensi
 *  - hitung_absensi_kelas() : agregasi absensi satu kelas (override + harian) dalam 1 query
 */

if (!function_exists('get_semester_dates')) {
    /**
     * Hitung rentang tanggal semester dari tahun pelajaran.
     * Mendukung format "2025/2026", "2025-2026", atau "2025 2026".
     * Bila format tidak dikenal, jatuh kembali ke tahun berjalan agar tidak error.
     *
     * @param string $tahun_pelajaran contoh "2025/2026"
     * @param int    $semester        1 atau 2
     * @return array{start:string,end:string} tanggal YYYY-MM-DD
     */
    function get_semester_dates($tahun_pelajaran, $semester) {
        $tahun_pelajaran = trim((string) $tahun_pelajaran);
        $parts = array_values(array_filter(
            preg_split('/[\/\-\s]+/', $tahun_pelajaran),
            function ($p) { return $p !== ''; }
        ));

        if (count($parts) >= 2) {
            $tahun_awal  = (int) $parts[0];
            $tahun_akhir = (int) $parts[1];
        } else {
            // Format tidak valid -> pakai tahun berjalan sebagai fallback aman
            $tahun_awal  = (int) date('Y');
            $tahun_akhir = $tahun_awal + 1;
        }

        // Semester ganjil (1, 3, 5): Juli - Desember (tahun awal)
        // Semester genap (2, 4, 6): Januari - Juni (tahun akhir)
        if (((int) $semester % 2) === 1) {
            return [
                'start' => sprintf('%04d-07-01', $tahun_awal),
                'end'   => sprintf('%04d-12-31', $tahun_awal),
            ];
        }

        // Semester genap: Januari - Juni (tahun akhir)
        return [
            'start' => sprintf('%04d-01-01', $tahun_akhir),
            'end'   => sprintf('%04d-06-30', $tahun_akhir),
        ];
    }
}

if (!function_exists('format_capaian_text')) {
    /**
     * Menyusun kalimat capaian kompetensi dari baris-baris mapel_capaian_kompetensi.
     * Nilai keterangan sudah di-escape dengan htmlspecialchars.
     *
     * @param array $capaian_rows daftar baris ['kategori' => ..., 'keterangan' => ...]
     * @return string kalimat capaian, atau '' bila tidak ada data
     */
    function format_capaian_text(array $capaian_rows, $nilai = null) {
        if (empty($capaian_rows)) {
            return '';
        }

        $capaian_mencapai = [];
        $capaian_perlu_peningkatan = [];
        foreach ($capaian_rows as $capaian) {
            if (($capaian['kategori'] ?? '') === 'mencapai') {
                $capaian_mencapai[] = $capaian['keterangan'];
            } else {
                $capaian_perlu_peningkatan[] = $capaian['keterangan'];
            }
        }

        // Tentukan kalimat pembuka berdasarkan nilai siswa
        $pembuka = 'Murid ';
        if ($nilai !== null) {
            if ($nilai >= 90) {
                $pembuka .= 'sangat menguasai materi dengan sangat baik, ';
            } elseif ($nilai >= 80) {
                $pembuka .= 'menunjukkan penguasaan yang baik dalam ';
            } elseif ($nilai >= 70) {
                $pembuka .= 'cukup menguasai materi, namun perlu ditingkatkan lagi dalam ';
            } else {
                $pembuka .= 'perlu peningkatan pemahaman yang mendalam dalam ';
            }
        } else {
            // Fallback jika nilai tidak tersedia
            if (!empty($capaian_mencapai)) {
                $pembuka .= 'menunjukkan penguasaan yang baik dalam ';
            } else {
                $pembuka .= 'perlu peningkatan pemahaman dalam ';
            }
        }

        $teks_capaian = $pembuka;
        // Tambahkan daftar capaian (TAMPILKAN UNTUK SEMUA NILAI)
        if (!empty($capaian_mencapai)) {
            $teks_capaian .= implode(', ', array_map('htmlspecialchars', $capaian_mencapai));
        }
        if (!empty($capaian_perlu_peningkatan)) {
            // Jika ada capaian yang dicapai, tambahkan kata penghubung
            if (!empty($capaian_mencapai)) {
                $teks_capaian .= ', namun perlu peningkatan pemahaman dalam ';
            }
            $teks_capaian .= implode(', ', array_map('htmlspecialchars', $capaian_perlu_peningkatan));
        } elseif (!empty($capaian_mencapai)) {
            // Hanya ada capaian yang mencapai, tidak perlu tambahan
        }

        return $teks_capaian . '.';
    }
}

if (!function_exists('hitung_absensi_kelas')) {
    /**
     * Hitung total Sakit/Izin/Alfa per siswa untuk satu kelas.
     * Menggabungkan data override (absensi_override) dengan agregat absensi harian.
     * Override menang bila ada. Semua siswa dihitung dengan satu query agregat (bukan N+1).
     *
     * @param mysqli $conn
     * @param array  $siswa_list  daftar siswa minimal berisi key 'id_siswa'
     * @param string $tahun_pelajaran
     * @param int    $semester
     * @return array<int,array{sakit:int,izin:int,alfa:int}> keyed by id_siswa
     */
    function hitung_absensi_kelas(mysqli $conn, array $siswa_list, $tahun_pelajaran, $semester) {
        $hasil = [];

        $ids = [];
        foreach ($siswa_list as $siswa) {
            $id = (int) ($siswa['id_siswa'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (empty($ids) || trim((string) $tahun_pelajaran) === '') {
            return $hasil;
        }
        $ids = array_values($ids);

        // 1) Data override (manual) untuk tahun + semester ini
        // Dukung baik semester aktual (1..6) maupun semester paritas (1/2) agar selalu sinkron antara index.php & cetak.php
        $override = [];
        $semester = (int) $semester;
        $semester_parity = ($semester % 2 === 1) ? 1 : 2;
        $override_stmt = $conn->prepare(
            "SELECT id_siswa, semester, sakit, izin, alfa
             FROM absensi_override
             WHERE tahun_pelajaran = ? AND semester IN (?, ?)
             ORDER BY (semester = ?) ASC"
        );
        if ($override_stmt) {
            $override_stmt->bind_param('siii', $tahun_pelajaran, $semester, $semester_parity, $semester);
            $override_stmt->execute();
            $override_result = $override_stmt->get_result();
            while ($row = $override_result->fetch_assoc()) {
                $override[(int) $row['id_siswa']] = [
                    'sakit' => (int) $row['sakit'],
                    'izin'  => (int) $row['izin'],
                    'alfa'  => (int) $row['alfa'],
                ];
            }
            $override_stmt->close();
        }

        // 2) Agregat absensi harian untuk seluruh siswa sekaligus (1 query)
        $harian = [];
        $dates = get_semester_dates($tahun_pelajaran, $semester);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids)) . 'ss';
        $params = $ids;
        $params[] = $dates['start'];
        $params[] = $dates['end'];

        $sql = "SELECT id_siswa,
                    SUM(CASE WHEN LOWER(TRIM(status)) = 'sakit' THEN 1 ELSE 0 END) AS total_sakit,
                    SUM(CASE WHEN LOWER(TRIM(status)) = 'izin' THEN 1 ELSE 0 END) AS total_izin,
                    SUM(CASE WHEN LOWER(TRIM(status)) IN ('alfa', 'alpa') THEN 1 ELSE 0 END) AS total_alfa
                FROM absensi
                WHERE id_siswa IN ($placeholders) AND tanggal BETWEEN ? AND ?
                GROUP BY id_siswa";
        $count_stmt = $conn->prepare($sql);
        if ($count_stmt) {
            $count_stmt->bind_param($types, ...$params);
            $count_stmt->execute();
            $count_result = $count_stmt->get_result();
            while ($row = $count_result->fetch_assoc()) {
                $harian[(int) $row['id_siswa']] = [
                    'sakit' => (int) ($row['total_sakit'] ?? 0),
                    'izin'  => (int) ($row['total_izin'] ?? 0),
                    'alfa'  => (int) ($row['total_alfa'] ?? 0),
                ];
            }
            $count_stmt->close();
        }

        // 3) Gabungkan: override menang bila bernilai > 0, namun jika override 0 semua padahal harian ada datanya, gunakan harian
        foreach ($ids as $id) {
            $hasOverride = isset($override[$id]);
            $hasHarian   = isset($harian[$id]);
            $ovSum = $hasOverride ? ($override[$id]['sakit'] + $override[$id]['izin'] + $override[$id]['alfa']) : 0;
            $hrSum = $hasHarian   ? ($harian[$id]['sakit'] + $harian[$id]['izin'] + $harian[$id]['alfa']) : 0;

            if ($hasOverride && ($ovSum > 0 || $hrSum === 0)) {
                $hasil[$id] = $override[$id];
            } elseif ($hasHarian) {
                $hasil[$id] = $harian[$id];
            } else {
                $hasil[$id] = ['sakit' => 0, 'izin' => 0, 'alfa' => 0];
            }
        }

        return $hasil;
    }
}