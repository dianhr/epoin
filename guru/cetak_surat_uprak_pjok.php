<?php
session_start();
include '../config/koneksi.php';
require_once '../includes/fisik_riwayat_helper.php';
fisik_riwayat_ensure_table($conn);

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'], true)) {
    header('Location: ../login.php');
    exit;
}

$id_guru         = (int)($_SESSION['id_guru'] ?? 0);
$id_siswa        = (int)($_GET['id_siswa'] ?? 0);
$id_mapel        = (int)($_GET['id_mapel'] ?? 0);
$semester        = (int)($_GET['semester'] ?? 1);
$tahun_pelajaran = trim((string)($_GET['tahun_pelajaran'] ?? ''));

if ($id_siswa <= 0 || $id_mapel <= 0) {
    die('Parameter siswa atau mata pelajaran tidak valid.');
}

// Data sekolah
$sekolah = [
    'nama_sekolah' => 'SMK NEGERI 1 CIKAMPEK',
    'alamat'       => 'Jalan Sukamanah Timur, Cikampek, Kabupaten Karawang',
    'telp'         => '(0264) 301849',
    'website'      => 'www.smkn1cikampek.sch.id',
];
try {
    $resSek = $conn->query("SELECT * FROM tb_sekolah LIMIT 1");
    if ($resSek && ($rSek = $resSek->fetch_assoc())) {
        if (!empty($rSek['nama_sekolah'])) $sekolah['nama_sekolah'] = $rSek['nama_sekolah'];
        if (!empty($rSek['alamat']))       $sekolah['alamat']       = $rSek['alamat'];
        if (!empty($rSek['telp']))         $sekolah['telp']         = $rSek['telp'];
        if (!empty($rSek['website']))      $sekolah['website']      = $rSek['website'];
    }
} catch (Throwable $e) {}

// Data Kepala Sekolah dari tb_setting_rapor
$kepsek_nama = '';
$kepsek_nip  = '';
try {
    $resKep = $conn->query("SELECT kepala_sekolah, nip_kepala FROM tb_setting_rapor LIMIT 1");
    if ($resKep && ($rKep = $resKep->fetch_assoc())) {
        $kepsek_nama = trim((string)($rKep['kepala_sekolah'] ?? ''));
        $kepsek_nip  = trim((string)($rKep['nip_kepala'] ?? ''));
    }
} catch (Throwable $e) {}

// Data Guru PJOK
$guru = ['nama_guru' => $_SESSION['nama_user'] ?? '-', 'nip' => ''];
if ($id_guru > 0) {
    $stmtG = $conn->prepare("SELECT nama_guru, nip FROM guru WHERE id_guru = ? LIMIT 1");
    $stmtG->bind_param('i', $id_guru);
    $stmtG->execute();
    if ($rG = $stmtG->get_result()->fetch_assoc()) $guru = $rG;
    $stmtG->close();
}

// Data Siswa
$stmtS = $conn->prepare("
    SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, k.nama_kelas
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    WHERE s.id_siswa = ?
    LIMIT 1
");
$stmtS->bind_param('i', $id_siswa);
$stmtS->execute();
$siswa = $stmtS->get_result()->fetch_assoc();
$stmtS->close();
if (!$siswa) {
    die('Data siswa tidak ditemukan.');
}

// Data Mapel
$mapel_nama = 'Pendidikan Jasmani, Olahraga, dan Kesehatan';
$stmtM = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ? LIMIT 1");
$stmtM->bind_param('i', $id_mapel);
$stmtM->execute();
if ($rM = $stmtM->get_result()->fetch_assoc()) {
    $mapel_nama = $rM['nama_mapel'];
}
$stmtM->close();

// Nama item dinamis (default 5 item PJOK bila belum diatur di mapel_items)
$dynamic_items = ['Vertical Jump', 'SitUp', 'Pull Up / Gantung Siku', 'Lari', 'Sprint'];
try {
    $stmtItems = $conn->prepare("SELECT items_json FROM mapel_items WHERE id_mapel = ? LIMIT 1");
    if ($stmtItems) {
        $stmtItems->bind_param('i', $id_mapel);
        $stmtItems->execute();
        if ($rIt = $stmtItems->get_result()->fetch_assoc()) {
            $decoded = json_decode($rIt['items_json'], true);
            if (is_array($decoded) && !empty($decoded)) {
                $dynamic_items = $decoded;
            }
        }
        $stmtItems->close();
    }
} catch (Throwable $e) {}

// Helper hitung rata-rata dari baris tb_ujian_praktek
$calc_uprak_avg = function ($row) use ($dynamic_items) {
    if (!$row) return 0.0;
    if (isset($row['total_nilai']) && (float)$row['total_nilai'] > 0) {
        return (float)$row['total_nilai'];
    }
    $s = 0.0;
    $c = 0;
    foreach ($dynamic_items as $i => $lbl) {
        $col = 'item' . ($i + 1) . '_score';
        if (isset($row[$col]) && $row[$col] !== '' && $row[$col] !== null) {
            $s += (float)$row[$col];
            $c++;
        }
    }
    return $c > 0 ? round($s / $c, 2) : 0.0;
};

// Helper kunci kronologis (tahun_pelajaran + semester)
$period_rank = function ($tp, $sem) {
    $yr = 0;
    if (preg_match('/(\d{4})/', (string)$tp, $m)) {
        $yr = (int)$m[1];
    }
    return $yr * 100 + (int)$sem;
};

$curr_rank = $period_rank($tahun_pelajaran, $semester);

// Ambil seluruh riwayat Ujian Praktek siswa untuk mapel ini (lintas semester & tahun)
$all_uprak_rows = [];
try {
    $stmtAll = $conn->prepare("
        SELECT * FROM tb_ujian_praktek
        WHERE id_siswa = ? AND id_mapel = ?
        ORDER BY tahun_pelajaran ASC, semester ASC
    ");
    if ($stmtAll) {
        $stmtAll->bind_param('ii', $id_siswa, $id_mapel);
        $stmtAll->execute();
        $resAll = $stmtAll->get_result();
        while ($ru = $resAll->fetch_assoc()) {
            $all_uprak_rows[] = $ru;
        }
        $stmtAll->close();
    }
} catch (Throwable $e) {}

// Urutkan kronologis dan pisahkan: semester ini, semester lalu (terdekat sebelumnya), dan tren riwayat
usort($all_uprak_rows, function ($a, $b) use ($period_rank) {
    return $period_rank($a['tahun_pelajaran'] ?? '', $a['semester'] ?? 0)
        <=> $period_rank($b['tahun_pelajaran'] ?? '', $b['semester'] ?? 0);
});

$uprak         = null;
$prev_uprak    = null;
$history_uprak = [];

foreach ($all_uprak_rows as $ru) {
    $rk = $period_rank($ru['tahun_pelajaran'] ?? '', $ru['semester'] ?? 0);
    if ((string)($ru['tahun_pelajaran'] ?? '') === $tahun_pelajaran && (int)($ru['semester'] ?? 0) === $semester) {
        $uprak = $ru;
    } elseif ($rk < $curr_rank) {
        $prev_uprak = $ru;
    }
    if ($rk <= $curr_rank) {
        $history_uprak[] = [
            'tahun_pelajaran' => (string)($ru['tahun_pelajaran'] ?? ''),
            'semester'        => (int)($ru['semester'] ?? 0),
            'label'           => (string)($ru['tahun_pelajaran'] ?? '') . ' S' . (int)($ru['semester'] ?? 0),
            'avg'             => $calc_uprak_avg($ru),
            'is_current'      => ((string)($ru['tahun_pelajaran'] ?? '') === $tahun_pelajaran && (int)($ru['semester'] ?? 0) === $semester),
        ];
    }
}

// Data Fisik & Status IMT (prioritas riwayat semester ini, fallback fisik_siswa + simpan snapshot)
$fisik = null;
$fisik_latest = null;
$prev_fisik = null;

try {
    $stmtF = $conn->prepare("SELECT tempat_lahir, tanggal_lahir, umur, tinggi_badan, berat_badan, imt, kategori_imt, keterangan FROM fisik_siswa WHERE id_siswa = ? LIMIT 1");
    if ($stmtF) {
        $stmtF->bind_param('i', $id_siswa);
        $stmtF->execute();
        $fisik_latest = $stmtF->get_result()->fetch_assoc();
        $stmtF->close();
    }
} catch (Throwable $e) {}

try {
    $stmtFR = $conn->prepare("
        SELECT * FROM fisik_siswa_riwayat
        WHERE id_siswa = ?
        ORDER BY tahun_pelajaran ASC, semester ASC
    ");
    if ($stmtFR) {
        $stmtFR->bind_param('i', $id_siswa);
        $stmtFR->execute();
        $resFR = $stmtFR->get_result();
        while ($rf = $resFR->fetch_assoc()) {
            $rk = $period_rank($rf['tahun_pelajaran'] ?? '', $rf['semester'] ?? 0);
            if ((string)($rf['tahun_pelajaran'] ?? '') === $tahun_pelajaran && (int)($rf['semester'] ?? 0) === $semester) {
                $fisik = $rf;
            } elseif ($rk < $curr_rank) {
                $prev_fisik = $rf;
            }
        }
        $stmtFR->close();
    }
} catch (Throwable $e) {}

if (!$fisik && $fisik_latest) {
    $fisik = $fisik_latest;
    if ($tahun_pelajaran !== '' && !empty($fisik_latest['tinggi_badan']) && !empty($fisik_latest['berat_badan'])) {
        fisik_riwayat_save_snapshot(
            $conn,
            $id_siswa,
            $fisik_latest['tinggi_badan'],
            $fisik_latest['berat_badan'],
            $fisik_latest['imt'] ?? null,
            $fisik_latest['kategori_imt'] ?? '',
            $fisik_latest['keterangan'] ?? '',
            $id_guru,
            $tahun_pelajaran,
            $semester
        );
    }
}

$bulan_id = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$tgl_cetak = date('j') . ' ' . $bulan_id[(int)date('n')] . ' ' . date('Y');

$nilai_items = [];
$sum = 0.0;
$cnt = 0;
foreach ($dynamic_items as $i => $label) {
    $col = 'item' . ($i + 1) . '_score';
    $val = ($uprak && isset($uprak[$col]) && $uprak[$col] !== '' && $uprak[$col] !== null) ? (float)$uprak[$col] : null;
    $prev_val = ($prev_uprak && isset($prev_uprak[$col]) && $prev_uprak[$col] !== '' && $prev_uprak[$col] !== null) ? (float)$prev_uprak[$col] : null;
    if ($val !== null) {
        $sum += $val;
        $cnt++;
    }
    $nilai_items[] = [
        'label' => $label,
        'nilai' => $val,
        'prev'  => $prev_val,
        'diff'  => ($val !== null && $prev_val !== null) ? round($val - $prev_val, 1) : null,
    ];
}
$rata_rata      = $calc_uprak_avg($uprak);
$prev_rata_rata = $prev_uprak ? $calc_uprak_avg($prev_uprak) : null;
$diff_rata_rata = ($prev_rata_rata !== null) ? round($rata_rata - $prev_rata_rata, 1) : null;
$prev_label     = $prev_uprak ? ('Sem. ' . (int)$prev_uprak['semester'] . ' ' . (string)$prev_uprak['tahun_pelajaran']) : '';

$status_imt_text = ($fisik && !empty($fisik['kategori_imt']) && $fisik['imt'] !== null)
    ? $fisik['kategori_imt'] . ' (' . number_format((float)$fisik['imt'], 2) . ')'
    : 'Belum tersedia';

// ===== ANALISIS MACHINE LEARNING & KATEGORI STANDAR KEBUGARAN NASIONAL (TKJI) =====
$tkji_max_scale = 20.0;
foreach ($nilai_items as $it_s) {
    if ($it_s['nilai'] !== null && $it_s['nilai'] > 20.0) {
        $tkji_max_scale = 100.0;
        break;
    }
}
$tkji_has_data = ($cnt > 0);
$tkji_index100 = $tkji_has_data ? max(0.0, min(100.0, ($rata_rata / $tkji_max_scale) * 100.0)) : 0.0;

if (!$tkji_has_data) {
    $tkji_cat = ['code' => '-', 'label' => 'Belum Dinilai', 'color' => '#64748b', 'bg' => '#f1f5f9', 'desc' => 'Data nilai ujian praktek belum tersedia untuk diklasifikasikan.'];
} elseif ($tkji_index100 >= 88.0) {
    $tkji_cat = ['code' => 'BS', 'label' => 'Baik Sekali', 'color' => '#047857', 'bg' => '#d1fae5', 'desc' => 'Tingkat kebugaran jasmani sangat optimal di hampir seluruh aspek TKJI dan berpotensi untuk pembinaan prestasi olahraga (O2SN).'];
} elseif ($tkji_index100 >= 72.0) {
    $tkji_cat = ['code' => 'B', 'label' => 'Baik', 'color' => '#0369a1', 'bg' => '#e0f2fe', 'desc' => 'Tingkat kebugaran jasmani sudah baik dan berada di atas standar nasional; dianjurkan mempertahankan pola latihan rutin terstruktur.'];
} elseif ($tkji_index100 >= 56.0) {
    $tkji_cat = ['code' => 'S', 'label' => 'Sedang', 'color' => '#b45309', 'bg' => '#fef3c7', 'desc' => 'Tingkat kebugaran jasmani cukup, namun masih terdapat komponen kebugaran tertentu yang perlu penguatan agar mencapai kategori Baik.'];
} elseif ($tkji_index100 >= 40.0) {
    $tkji_cat = ['code' => 'K', 'label' => 'Kurang', 'color' => '#c2410c', 'bg' => '#ffedd5', 'desc' => 'Tingkat kebugaran jasmani masih di bawah standar nasional dan memerlukan program latihan jasmani bertahap serta pemantauan rutin.'];
} else {
    $tkji_cat = ['code' => 'KS', 'label' => 'Kurang Sekali', 'color' => '#991b1b', 'bg' => '#fee2e2', 'desc' => 'Tingkat kebugaran jasmani memerlukan pembinaan intensif bertahap serta evaluasi pola aktivitas fisik dan kesehatan siswa.'];
}

// Identifikasi aspek terkuat & aspek yang perlu ditingkatkan
$tkji_strong_label = '-';
$tkji_strong_val   = null;
$tkji_weak_label   = '-';
$tkji_weak_val     = null;
foreach ($nilai_items as $it_a) {
    if ($it_a['nilai'] === null) continue;
    if ($tkji_strong_val === null || $it_a['nilai'] > $tkji_strong_val) {
        $tkji_strong_val   = $it_a['nilai'];
        $tkji_strong_label = $it_a['label'];
    }
    if ($tkji_weak_val === null || $it_a['nilai'] < $tkji_weak_val) {
        $tkji_weak_val   = $it_a['nilai'];
        $tkji_weak_label = $it_a['label'];
    }
}

// Rekomendasi latihan spesifik berdasarkan aspek terlemah TKJI + Status IMT
$tkji_rekomendasi = '';
if ($tkji_has_data) {
    $wl = strtolower($tkji_weak_label);
    if (strpos($wl, 'vertical') !== false || strpos($wl, 'loncat') !== false) {
        $tkji_rekomendasi = 'Tingkatkan daya ledak otot tungkai melalui latihan pliometrik (squat jump, skipping, box jump) 3 kali per minggu.';
    } elseif (strpos($wl, 'sit') !== false || strpos($wl, 'perut') !== false) {
        $tkji_rekomendasi = 'Perkuat otot inti (core) melalui plank 3×45 detik, crunch progresif, dan leg raise 3 kali per minggu.';
    } elseif (strpos($wl, 'pull') !== false || strpos($wl, 'gantung') !== false || strpos($wl, 'siku') !== false) {
        $tkji_rekomendasi = 'Tingkatkan kekuatan otot lengan dan bahu melalui push-up bertahap, inverted row, dan latihan gantung aktif 3 kali per minggu.';
    } elseif (strpos($wl, 'sprint') !== false || strpos($wl, 'cepat') !== false || strpos($wl, '60') !== false) {
        $tkji_rekomendasi = 'Latih kecepatan dan akselerasi melalui drill lari 30–60 meter, high knees, dan latihan reaksi start 2–3 kali per minggu.';
    } elseif (strpos($wl, 'lari') !== false || strpos($wl, 'daya tahan') !== false || strpos($wl, '1200') !== false || strpos($wl, '1000') !== false) {
        $tkji_rekomendasi = 'Tingkatkan daya tahan kardiorespirasi melalui jogging zona aerobik 20–30 menit dan latihan interval ringan 3 kali per minggu.';
    } else {
        $tkji_rekomendasi = 'Tingkatkan latihan jasmani terukur pada komponen ' . $tkji_weak_label . ' secara konsisten minimal 3 kali per minggu.';
    }

    $imt_kat_str = (string)($fisik['kategori_imt'] ?? '');
    if (preg_match('/obesitas|berlebih/i', $imt_kat_str)) {
        $tkji_rekomendasi .= ' Kombinasikan dengan aktivitas kardio low-impact dan pengaturan pola makan seimbang (Status IMT: ' . $imt_kat_str . ').';
    } elseif (preg_match('/kurang/i', $imt_kat_str)) {
        $tkji_rekomendasi .= ' Dukung dengan asupan nutrisi bergizi tinggi protein serta latihan beban tubuh bertahap (Status IMT: ' . $imt_kat_str . ').';
    }
}

// Perbandingan spesifik dengan semester lalu (peningkatan / penurunan indeks, kategori & aspek)
$tkji_compare_text = '';
if ($tkji_has_data && $prev_uprak && $prev_rata_rata !== null) {
    $prev_idx100 = max(0.0, min(100.0, ($prev_rata_rata / $tkji_max_scale) * 100.0));
    $prev_cat_lbl = $prev_idx100 >= 88.0 ? 'Baik Sekali (BS)'
        : ($prev_idx100 >= 72.0 ? 'Baik (B)'
        : ($prev_idx100 >= 56.0 ? 'Sedang (S)'
        : ($prev_idx100 >= 40.0 ? 'Kurang (K)' : 'Kurang Sekali (KS)')));
    $delta_idx = round($tkji_index100 - $prev_idx100, 1);

    if ($delta_idx > 0) {
        $status_ubah = 'mengalami PENINGKATAN sebesar +' . number_format($delta_idx, 1) . ' poin';
    } elseif ($delta_idx < 0) {
        $status_ubah = 'mengalami PENURUNAN sebesar ' . number_format($delta_idx, 1) . ' poin';
    } else {
        $status_ubah = 'STABIL (0,0 poin)';
    }

    $best_gain_lbl = ''; $best_gain_val = 0.0;
    $worst_drop_lbl = ''; $worst_drop_val = 0.0;
    foreach ($nilai_items as $it_c) {
        if ($it_c['diff'] === null) continue;
        if ($it_c['diff'] > $best_gain_val) {
            $best_gain_val = $it_c['diff'];
            $best_gain_lbl = $it_c['label'];
        }
        if ($it_c['diff'] < $worst_drop_val) {
            $worst_drop_val = $it_c['diff'];
            $worst_drop_lbl = $it_c['label'];
        }
    }

    $tkji_compare_text = 'Dibandingkan ' . $prev_label . ' (' . $prev_cat_lbl . ' • ' . number_format($prev_idx100, 1) . '/100), kebugaran peserta didik ' . $status_ubah . '.';
    if ($best_gain_lbl !== '') {
        $tkji_compare_text .= ' Peningkatan tertinggi pada ' . $best_gain_lbl . ' (+' . number_format($best_gain_val, 1) . ').';
    }
    if ($worst_drop_lbl !== '') {
        $tkji_compare_text .= ' Penurunan tercatat pada ' . $worst_drop_lbl . ' (' . number_format($worst_drop_val, 1) . ').';
    }
}

// Prediksi tren (Regresi Linear sederhana) bila sudah ada >= 2 semester
$tkji_prediksi_text = '';
if (count($history_uprak) >= 2) {
    $hn = count($history_uprak);
    $sx = 0.0; $sy = 0.0; $sxy = 0.0; $sxx = 0.0;
    foreach ($history_uprak as $hi => $hu) {
        $x = $hi + 1;
        $y = (float)$hu['avg'];
        $sx += $x; $sy += $y; $sxy += $x * $y; $sxx += $x * $x;
    }
    $den = ($hn * $sxx) - ($sx * $sx);
    if ($den != 0.0) {
        $slope = (($hn * $sxy) - ($sx * $sy)) / $den;
        $intercept = ($sy - $slope * $sx) / $hn;
        $pred = max(0.0, min($tkji_max_scale, $intercept + $slope * ($hn + 1)));
        $arah = $slope > 0.05 ? 'meningkat' : ($slope < -0.05 ? 'menurun' : 'stabil');
        $tkji_prediksi_text = 'Tren performa lintas semester cenderung ' . $arah . ' dengan proyeksi nilai rata-rata semester berikutnya sekitar ' . number_format($pred, 1) . '.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Surat Keterangan Hasil Ujian Praktek PJOK - <?= htmlspecialchars($siswa['nama_siswa']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f3f6fb; font-family: "Times New Roman", serif; color: #000; }
        .sheet {
            width: 215mm;
            max-width: 100%;
            min-height: 330mm;
            margin: 14px auto;
            background: #fff;
            padding: 10mm 14mm;
            box-shadow: 0 4px 18px rgba(0,0,0,.08);
            box-sizing: border-box;
        }
        .kop {
            border-bottom: 3px double #000;
            padding-bottom: 6px;
            margin-bottom: 10px;
            text-align: center;
        }
        .kop h4 { margin: 0; font-weight: 700; text-transform: uppercase; font-size: 14.5pt; }
        .kop p { margin: 1px 0 0; font-size: 9.5pt; }
        .judul-surat { text-align: center; margin-bottom: 10px; }
        .judul-surat h5 { margin: 0; font-weight: 700; text-decoration: underline; text-transform: uppercase; font-size: 12pt; }
        .judul-surat small { font-size: 9.5pt; }
        .intro-p { font-size: 10.5pt; text-align: justify; margin: 0 0 7px; line-height: 1.35; }
        table.identitas { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 10.5pt; }
        table.identitas td { padding: 1.5px 4px; vertical-align: top; }
        table.identitas td.lbl { width: 26%; }
        table.identitas td.sep { width: 3%; text-align: center; }
        table.nilai { width: 100%; border-collapse: collapse; margin: 6px 0 9px; font-size: 10pt; }
        table.nilai th, table.nilai td { border: 1px solid #000; padding: 4px 7px; }
        table.nilai th { background: #f1f5f9; text-align: center; }
        .imt-box {
            border: 1px solid #000;
            padding: 7px 11px;
            margin-bottom: 9px;
            font-size: 10pt;
            background: #fafafa;
            line-height: 1.35;
        }
        .tkji-box {
            border: 1px solid #000;
            padding: 7px 11px;
            margin-bottom: 9px;
            font-size: 9.8pt;
            background: #f8fafc;
            line-height: 1.35;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .tkji-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
            padding-bottom: 4px;
            margin-bottom: 5px;
            border-bottom: 1px dashed #94a3b8;
        }
        .tkji-pill {
            display: inline-block;
            padding: 1px 9px;
            border-radius: 999px;
            font-size: 9pt;
            font-weight: 700;
            border: 1px solid currentColor;
        }
        .chart-box {
            border: 1px solid #000;
            padding: 7px 10px;
            margin-bottom: 9px;
            background: #fff;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .chart-title {
            font-size: 9.8pt;
            font-weight: 700;
            margin-bottom: 4px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
        }
        .chart-legend {
            font-size: 8.5pt;
            font-weight: 400;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        .leg-dot {
            display: inline-block;
            width: 9px;
            height: 9px;
            border-radius: 2px;
            margin-right: 4px;
            vertical-align: middle;
        }
        .diff-up { color: #15803d; font-weight: 700; }
        .diff-down { color: #b91c1c; font-weight: 700; }
        .diff-flat { color: #475569; }
        .ttd-wrap { margin-top: 10px; width: 100%; font-size: 10.2pt; page-break-inside: avoid; break-inside: avoid; }
        .ttd-wrap td { width: 50%; vertical-align: top; text-align: center; padding: 0 10px; }
        .ttd-space { height: 48px; }
        @media print {
            @page { size: 215mm 330mm; margin: 9mm 14mm; }
            html, body { width: 215mm; height: 330mm; margin: 0; padding: 0; background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .no-print { display: none !important; }
            .sheet { width: 100%; max-width: 100%; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="no-print bg-dark text-white py-2 px-3 sticky-top">
        <div class="container d-flex justify-content-between align-items-center">
            <span class="small">Surat Keterangan Hasil Ujian Praktek PJOK — <?= htmlspecialchars($siswa['nama_siswa']) ?> &bull; <span class="badge bg-success">1 Lembar F4 (215×330 mm)</span></span>
            <div class="d-flex gap-2">
                <button onclick="window.print()" class="btn btn-primary btn-sm">Cetak F4 / Simpan PDF</button>
                <button onclick="window.close()" class="btn btn-outline-light btn-sm">Tutup</button>
            </div>
        </div>
    </div>

    <div class="sheet">
        <div class="kop">
            <h4><?= htmlspecialchars($sekolah['nama_sekolah']) ?></h4>
            <p><?= htmlspecialchars($sekolah['alamat']) ?></p>
            <p>Telp. <?= htmlspecialchars($sekolah['telp']) ?> | Website: <?= htmlspecialchars($sekolah['website']) ?></p>
        </div>

        <div class="judul-surat">
            <h5>SURAT KETERANGAN HASIL UJIAN PRAKTEK PJOK</h5>
            <small>Tahun Pelajaran <?= htmlspecialchars($tahun_pelajaran ?: '-') ?> &bull; Semester <?= $semester ?> (<?= ($semester % 2 === 0) ? 'Genap' : 'Ganjil' ?>)</small>
        </div>

        <p class="intro-p">
            Yang bertanda tangan di bawah ini, Guru Mata Pelajaran <?= htmlspecialchars($mapel_nama) ?> <?= htmlspecialchars($sekolah['nama_sekolah']) ?>, menerangkan bahwa peserta didik berikut:
        </p>

        <table class="identitas">
            <tr>
                <td class="lbl">Nama Peserta Didik</td><td class="sep">:</td>
                <td><strong><?= htmlspecialchars($siswa['nama_siswa']) ?></strong></td>
            </tr>
            <tr>
                <td class="lbl">NIS / NISN</td><td class="sep">:</td>
                <td><?= htmlspecialchars($siswa['nis'] ?: '-') ?> / <?= htmlspecialchars($siswa['nisn'] ?: '-') ?></td>
            </tr>
            <tr>
                <td class="lbl">Kelas</td><td class="sep">:</td>
                <td><?= htmlspecialchars($siswa['nama_kelas'] ?: '-') ?></td>
            </tr>
            <tr>
                <td class="lbl">Mata Pelajaran</td><td class="sep">:</td>
                <td><?= htmlspecialchars($mapel_nama) ?></td>
            </tr>
        </table>

        <p class="intro-p" style="margin-bottom:4px;">
            Telah mengikuti Ujian Praktek Kebugaran Jasmani dengan perolehan hasil sebagai berikut:
        </p>

        <table class="nilai">
            <thead>
                <tr>
                    <th style="width:42px;">No</th>
                    <th>Komponen / Aspek Ujian Praktek</th>
                    <?php if ($prev_uprak): ?>
                    <th style="width:105px;">Sem. Lalu<br><span style="font-size:8.5pt; font-weight:normal;">(<?= htmlspecialchars($prev_label) ?>)</span></th>
                    <th style="width:95px;">Sem. Ini</th>
                    <th style="width:100px;">Perkembangan</th>
                    <?php else: ?>
                    <th style="width:120px;">Nilai</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($nilai_items as $idx => $it): ?>
                <tr>
                    <td style="text-align:center;"><?= $idx + 1 ?></td>
                    <td><?= htmlspecialchars($it['label']) ?></td>
                    <?php if ($prev_uprak): ?>
                    <td style="text-align:center; color:#475569;"><?= $it['prev'] !== null ? number_format($it['prev'], 1) : '-' ?></td>
                    <td style="text-align:center; font-weight:bold;"><?= $it['nilai'] !== null ? number_format($it['nilai'], 1) : '-' ?></td>
                    <td style="text-align:center;">
                        <?php if ($it['diff'] === null): ?>
                            <span class="diff-flat">-</span>
                        <?php elseif ($it['diff'] > 0): ?>
                            <span class="diff-up">&#9650; +<?= number_format($it['diff'], 1) ?></span>
                        <?php elseif ($it['diff'] < 0): ?>
                            <span class="diff-down">&#9660; <?= number_format($it['diff'], 1) ?></span>
                        <?php else: ?>
                            <span class="diff-flat">= 0.0</span>
                        <?php endif; ?>
                    </td>
                    <?php else: ?>
                    <td style="text-align:center; font-weight:bold;"><?= $it['nilai'] !== null ? number_format($it['nilai'], 1) : '-' ?></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
                <tr style="background:#f8fafc;">
                    <td colspan="2" style="text-align:right; font-weight:bold;">Nilai Rata-Rata</td>
                    <?php if ($prev_uprak): ?>
                    <td style="text-align:center; font-weight:bold; color:#475569;"><?= number_format((float)$prev_rata_rata, 1) ?></td>
                    <td style="text-align:center; font-weight:bold;"><?= number_format($rata_rata, 1) ?></td>
                    <td style="text-align:center;">
                        <?php if ($diff_rata_rata > 0): ?>
                            <span class="diff-up">&#9650; +<?= number_format($diff_rata_rata, 1) ?></span>
                        <?php elseif ($diff_rata_rata < 0): ?>
                            <span class="diff-down">&#9660; <?= number_format($diff_rata_rata, 1) ?></span>
                        <?php else: ?>
                            <span class="diff-flat">= 0.0</span>
                        <?php endif; ?>
                    </td>
                    <?php else: ?>
                    <td style="text-align:center; font-weight:bold;"><?= number_format($rata_rata, 1) ?></td>
                    <?php endif; ?>
                </tr>
            </tbody>
        </table>

        <?php
            $has_any_curr_score = false;
            foreach ($nilai_items as $it) {
                if ($it['nilai'] !== null) {
                    $has_any_curr_score = true;
                    break;
                }
            }
            // Selalu tampilkan kotak grafik agar langsung terlihat pada surat
            $max_bar_val = 20.0;
            foreach ($nilai_items as $it) {
                if ($it['nilai'] !== null && $it['nilai'] > $max_bar_val) $max_bar_val = $it['nilai'];
                if ($it['prev'] !== null && $it['prev'] > $max_bar_val) $max_bar_val = $it['prev'];
            }
            $max_bar_val = ($max_bar_val <= 20) ? 20.0 : (($max_bar_val <= 100) ? 100.0 : ceil($max_bar_val / 10) * 10);

            $svgW = 640;
            $svgH = 195;
            $padL = 36;
            $padR = 16;
            $padT = 22;
            $padB = 42;
            $plotW = $svgW - $padL - $padR;
            $plotH = $svgH - $padT - $padB;
            $nItems = max(1, count($nilai_items));
            $groupW = $plotW / $nItems;
            $barW = $prev_uprak
                ? min(26, max(12, ($groupW * 0.34)))
                : min(38, max(18, ($groupW * 0.44)));
        ?>
        <div class="chart-box">
            <div class="chart-title">
                <span>
                    <?php if ($prev_uprak): ?>
                        Grafik Perbandingan Nilai Per Aspek (<?= htmlspecialchars($prev_label) ?> vs Sem. <?= $semester ?>)
                    <?php else: ?>
                        Grafik Capaian Nilai Ujian Praktek (Sem. <?= $semester ?> <?= htmlspecialchars($tahun_pelajaran ?: '') ?>)
                    <?php endif; ?>
                </span>
                <span class="chart-legend">
                    <?php if ($prev_uprak): ?>
                    <span><span class="leg-dot" style="background:#94a3b8;"></span>Sem. Lalu</span>
                    <?php endif; ?>
                    <span><span class="leg-dot" style="background:#065f46;"></span>Sem. Ini</span>
                </span>
            </div>
            <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" width="100%" style="display:block; max-height:145px; font-family: Arial, sans-serif;">
                <?php for ($g = 0; $g <= 4; $g++):
                    $gv = ($max_bar_val / 4) * $g;
                    $gy = $padT + $plotH - ($plotH * ($g / 4));
                ?>
                <line x1="<?= $padL ?>" y1="<?= round($gy, 1) ?>" x2="<?= $svgW - $padR ?>" y2="<?= round($gy, 1) ?>" stroke="#e2e8f0" stroke-width="1" />
                <text x="<?= $padL - 5 ?>" y="<?= round($gy + 3, 1) ?>" text-anchor="end" font-size="9" fill="#64748b"><?= number_format($gv, 0) ?></text>
                <?php endfor; ?>

                <line x1="<?= $padL ?>" y1="<?= $padT + $plotH ?>" x2="<?= $svgW - $padR ?>" y2="<?= $padT + $plotH ?>" stroke="#64748b" stroke-width="1.2" />

                <?php foreach ($nilai_items as $idx => $it):
                    $cx = $padL + ($idx + 0.5) * $groupW;
                    $vPrev = $it['prev'] !== null ? max(0, (float)$it['prev']) : 0;
                    $vCurr = $it['nilai'] !== null ? max(0, (float)$it['nilai']) : 0;
                    $hPrev = ($vPrev / $max_bar_val) * $plotH;
                    $hCurr = ($vCurr / $max_bar_val) * $plotH;
                    $xPrev = $cx - $barW - 2;
                    $xCurr = $prev_uprak ? ($cx + 2) : ($cx - ($barW / 2));
                    $yPrev = $padT + $plotH - $hPrev;
                    $yCurr = $padT + $plotH - $hCurr;
                    $shortLbl = mb_strlen($it['label']) > 16 ? (mb_substr($it['label'], 0, 15) . '…') : $it['label'];
                ?>
                <?php if ($prev_uprak): ?>
                <rect x="<?= round($xPrev, 1) ?>" y="<?= round($yPrev, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round($hPrev, 1) ?>" rx="2" fill="#94a3b8" />
                <?php if ($it['prev'] !== null): ?>
                <text x="<?= round($xPrev + $barW / 2, 1) ?>" y="<?= round($yPrev - 4, 1) ?>" text-anchor="middle" font-size="8.5" fill="#475569"><?= number_format($vPrev, 1) ?></text>
                <?php endif; ?>
                <?php endif; ?>

                <rect x="<?= round($xCurr, 1) ?>" y="<?= round($yCurr, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round($hCurr, 1) ?>" rx="2" fill="#065f46" />
                <?php if ($it['nilai'] !== null): ?>
                <text x="<?= round($xCurr + $barW / 2, 1) ?>" y="<?= round($yCurr - 4, 1) ?>" text-anchor="middle" font-size="8.5" font-weight="bold" fill="#065f46"><?= number_format($vCurr, 1) ?></text>
                <?php endif; ?>

                <text x="<?= round($cx, 1) ?>" y="<?= $padT + $plotH + 15 ?>" text-anchor="middle" font-size="9" fill="#1e293b"><?= htmlspecialchars($shortLbl) ?></text>
                <?php endforeach; ?>
            </svg>

            <?php if (!$has_any_curr_score && !$prev_uprak): ?>
            <div style="font-size:8.8pt; color:#64748b; margin-top:4px; font-style:italic; text-align:center;">
                * Nilai ujian praktek belum diisi untuk semester ini. Setelah nilai disimpan, batang grafik akan terisi otomatis.
            </div>
            <?php elseif (!$prev_uprak): ?>
            <div style="font-size:8.8pt; color:#64748b; margin-top:4px; font-style:italic; text-align:center;">
                * Pembanding semester lalu belum tersedia; grafik perbandingan &amp; tren lintas semester akan tampil otomatis mulai semester berikutnya.
            </div>
            <?php endif; ?>

            <?php if (count($history_uprak) >= 2):
                $tW = 640; $tH = 115; $tpL = 36; $tpR = 24; $tpT = 18; $tpB = 26;
                $tPlotW = $tW - $tpL - $tpR;
                $tPlotH = $tH - $tpT - $tpB;
                $tMax = $max_bar_val;
                foreach ($history_uprak as $hu) {
                    if ($hu['avg'] > $tMax) $tMax = ceil($hu['avg'] / 10) * 10;
                }
                $pts = [];
                $hCount = count($history_uprak);
                foreach ($history_uprak as $hi => $hu) {
                    $px = $tpL + ($hCount > 1 ? ($tPlotW * ($hi / ($hCount - 1))) : ($tPlotW / 2));
                    $py = $tpT + $tPlotH - (($hu['avg'] / max(1, $tMax)) * $tPlotH);
                    $pts[] = ['x' => $px, 'y' => $py, 'hu' => $hu];
                }
                $poly = implode(' ', array_map(function ($p) { return round($p['x'], 1) . ',' . round($p['y'], 1); }, $pts));
            ?>
            <div style="border-top:1px dashed #cbd5e1; margin-top:8px; padding-top:6px;">
                <div style="font-size:9.5pt; font-weight:700; margin-bottom:2px;">Tren Nilai Rata-Rata Lintas Semester</div>
                <svg viewBox="0 0 <?= $tW ?> <?= $tH ?>" width="100%" style="display:block; max-height:85px; font-family: Arial, sans-serif;">
                    <line x1="<?= $tpL ?>" y1="<?= $tpT + $tPlotH ?>" x2="<?= $tW - $tpR ?>" y2="<?= $tpT + $tPlotH ?>" stroke="#cbd5e1" stroke-width="1" />
                    <polyline fill="none" stroke="#0284c7" stroke-width="2.2" points="<?= $poly ?>" />
                    <?php foreach ($pts as $p): ?>
                    <circle cx="<?= round($p['x'], 1) ?>" cy="<?= round($p['y'], 1) ?>" r="<?= $p['hu']['is_current'] ? '4.5' : '3.5' ?>" fill="<?= $p['hu']['is_current'] ? '#065f46' : '#0284c7' ?>" stroke="#fff" stroke-width="1.2" />
                    <text x="<?= round($p['x'], 1) ?>" y="<?= round($p['y'] - 7, 1) ?>" text-anchor="middle" font-size="8.5" font-weight="bold" fill="#0f172a"><?= number_format($p['hu']['avg'], 1) ?></text>
                    <text x="<?= round($p['x'], 1) ?>" y="<?= $tpT + $tPlotH + 15 ?>" text-anchor="middle" font-size="8.5" fill="#475569"><?= htmlspecialchars($p['hu']['label']) ?></text>
                    <?php endforeach; ?>
                </svg>
            </div>
            <?php endif; ?>
        </div>

        <div class="imt-box">
            <div><strong>Status IMT:</strong> <?= htmlspecialchars($status_imt_text) ?></div>
            <?php if ($fisik):
                $tb_now = (float)($fisik['tinggi_badan'] ?? 0);
                $bb_now = (float)($fisik['berat_badan'] ?? 0);
                $tb_diff = ($prev_fisik && !empty($prev_fisik['tinggi_badan']) && $tb_now > 0) ? round($tb_now - (float)$prev_fisik['tinggi_badan'], 1) : null;
                $bb_diff = ($prev_fisik && !empty($prev_fisik['berat_badan']) && $bb_now > 0) ? round($bb_now - (float)$prev_fisik['berat_badan'], 1) : null;
            ?>
            <div style="margin-top:4px; font-size:10.5pt;">
                Tinggi Badan: <strong><?= $tb_now > 0 ? htmlspecialchars((string)$fisik['tinggi_badan']) . ' cm' : '-' ?></strong><?= $tb_diff !== null ? ' <span style="font-size:9.5pt; color:#475569;">(' . ($tb_diff >= 0 ? '+' : '') . $tb_diff . ' cm)</span>' : '' ?> &nbsp;|&nbsp;
                Berat Badan: <strong><?= $bb_now > 0 ? htmlspecialchars((string)$fisik['berat_badan']) . ' kg' : '-' ?></strong><?= $bb_diff !== null ? ' <span style="font-size:9.5pt; color:#475569;">(' . ($bb_diff >= 0 ? '+' : '') . $bb_diff . ' kg)</span>' : '' ?>
                <?php if ($prev_fisik): ?>
                    <span style="font-size:9pt; color:#64748b;">[vs Sem. <?= (int)$prev_fisik['semester'] ?> <?= htmlspecialchars((string)$prev_fisik['tahun_pelajaran']) ?>]</span>
                <?php endif; ?>
                <?php if (!empty($fisik['keterangan'])): ?>
                    <br>Keterangan Fisik: <?= htmlspecialchars($fisik['keterangan']) ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($uprak['catatan'])): ?>
            <div style="margin-top:4px; font-size:10.5pt;">
                Catatan Ujian Praktek: <?= htmlspecialchars($uprak['catatan']) ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Hasil Analisis Machine Learning & Kategori Kebugaran Nasional (TKJI) -->
        <div class="tkji-box">
            <div class="tkji-head">
                <strong>Hasil Analisis Machine Learning &amp; Standar Kebugaran Nasional (TKJI)</strong>
                <span class="tkji-pill" style="color:<?= $tkji_cat['color'] ?>; background:<?= $tkji_cat['bg'] ?>;">
                    Kategori TKJI: <?= htmlspecialchars($tkji_cat['label']) ?><?= $tkji_has_data ? ' (' . $tkji_cat['code'] . ' &bull; ' . number_format($tkji_index100, 1) . '/100)' : '' ?>
                </span>
            </div>
            <?php if ($tkji_has_data): ?>
            <p style="margin:0 0 6px; text-align:justify; line-height:1.45;">
                Berdasarkan pemetaan norma <strong>Tes Kebugaran Jasmani Indonesia (TKJI) Usia 16–19 Tahun</strong>, peserta didik memperoleh indeks kebugaran <strong><?= number_format($tkji_index100, 1) ?>/100</strong> dengan kategori <strong><?= htmlspecialchars($tkji_cat['label']) ?> (<?= htmlspecialchars($tkji_cat['code']) ?>)</strong>. <?= htmlspecialchars($tkji_cat['desc']) ?>
            </p>
            <div style="margin-bottom:5px;">
                <strong>Keunggulan Fisik:</strong> <?= htmlspecialchars($tkji_strong_label) ?> (<?= number_format((float)$tkji_strong_val, 1) ?>) &nbsp;|&nbsp;
                <strong>Aspek Perlu Ditingkatkan:</strong> <?= htmlspecialchars($tkji_weak_label) ?> (<?= number_format((float)$tkji_weak_val, 1) ?>)
            </div>
            <?php if ($tkji_compare_text !== ''): ?>
            <div style="margin-bottom:4px;">
                <strong>Perbandingan Semester Lalu:</strong> <?= htmlspecialchars($tkji_compare_text) ?>
            </div>
            <?php endif; ?>
            <?php if ($tkji_prediksi_text !== ''): ?>
            <div style="margin-bottom:4px;">
                <strong>Analisis Tren:</strong> <?= htmlspecialchars($tkji_prediksi_text) ?>
            </div>
            <?php endif; ?>
            <div style="margin-top:4px; padding-top:5px; border-top:1px dotted #cbd5e1;">
                <strong>Rekomendasi Latihan:</strong> <?= htmlspecialchars($tkji_rekomendasi) ?>
            </div>
            <?php else: ?>
            <p style="margin:0; color:#475569; font-style:italic;">
                Nilai ujian praktek belum diinput pada semester ini, sehingga klasifikasi kategori TKJI dan rekomendasi latihan otomatis belum dapat dihitung.
            </p>
            <?php endif; ?>
        </div>

        <p class="intro-p" style="margin-bottom:6px;">
            Demikian surat keterangan hasil ujian praktek ini dibuat dengan sebenar-benarnya untuk dapat dipergunakan sebagaimana mestinya.
        </p>

        <table class="ttd-wrap">
            <tr>
                <td>
                    Mengetahui,<br>
                    Kepala Satuan Pendidikan
                    <div class="ttd-space"></div>
                    <strong><u><?= htmlspecialchars($kepsek_nama ?: '........................................') ?></u></strong><br>
                    <?= $kepsek_nip !== '' ? 'NIP. ' . htmlspecialchars($kepsek_nip) : '' ?>
                </td>
                <td>
                    Cikampek, <?= htmlspecialchars($tgl_cetak) ?><br>
                    Guru Mata Pelajaran PJOK,
                    <div class="ttd-space"></div>
                    <strong><u><?= htmlspecialchars($guru['nama_guru'] ?: '-') ?></u></strong><br>
                    <?= !empty($guru['nip']) ? 'NIP. ' . htmlspecialchars($guru['nip']) : '' ?>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
