<?php
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'beranda';
}

// Export CSV Rencana RKAS (Excel / ARKAS)
if (isset($_GET['export_rkas']) && $_GET['export_rkas'] === '1') {
    $exp_th = trim((string)($_GET['rp_tahun'] ?? ''));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Rencana-RKAS-Rapor-Pendidikan-' . ($exp_th !== '' ? $exp_th : 'Semua') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, [
        'No', 'Tahun Rapor', 'Tahun Anggaran', 'Standar SNP', 'Identifikasi Masalah',
        'Akar Masalah', 'Kegiatan Benahi', 'Padanan Kegiatan ARKAS', 'Uraian Belanja',
        'Sumber Dana', 'Triwulan', 'Volume', 'Satuan', 'Harga Satuan', 'Total Anggaran',
        'Penanggung Jawab', 'Status'
    ]);
    $sql_exp = "SELECT * FROM kurikulum_rkas " . ($exp_th !== '' ? "WHERE tahun_rapor = '" . $conn->real_escape_string($exp_th) . "' " : "") . "ORDER BY id_rkas ASC";
    $rexp = $conn->query($sql_exp);
    $no_e = 1;
    if ($rexp) {
        while ($row = $rexp->fetch_assoc()) {
            fputcsv($out, [
                $no_e++,
                $row['tahun_rapor'],
                $row['tahun_anggaran'],
                $row['standar_snp'],
                $row['masalah_prioritas'],
                $row['akar_masalah'],
                $row['kegiatan_benahi'],
                $row['kegiatan_arkas'],
                $row['uraian_belanja'],
                $row['sumber_dana'],
                $row['triwulan'],
                $row['volume'],
                $row['satuan'],
                $row['harga_satuan'],
                $row['total_anggaran'],
                $row['penanggung_jawab'],
                $row['status'],
            ]);
        }
    }
    fclose($out);
    exit;
}
