<?php
if (isset($_GET['ajax_detail_absen']) && $_GET['ajax_detail_absen'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $req_siswa  = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
    $req_status = strtolower(trim((string)($_GET['status'] ?? '')));
    $req_tahun  = trim((string)($_GET['tahun_pelajaran'] ?? ''));
    $req_sem    = isset($_GET['semester']) ? (int)$_GET['semester'] : 1;

    if ($req_siswa <= 0 || !in_array($req_status, ['sakit', 'izin', 'alfa'], true)) {
        echo json_encode(['ok' => false, 'error' => 'Parameter tidak valid.']);
        exit;
    }

    $range = get_semester_dates($req_tahun, $req_sem);
    $start_d = $range['start'];
    $end_d   = $range['end'];

    $nama_sw = '';
    if ($stN = $conn->prepare("SELECT nama_siswa FROM tb_siswa WHERE id_siswa = ? LIMIT 1")) {
        $stN->bind_param('i', $req_siswa);
        if ($stN->execute() && ($rn = $stN->get_result()->fetch_assoc())) {
            $nama_sw = $rn['nama_siswa'];
        }
        $stN->close();
    }

    $hari_id  = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
    $bulan_id = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $fmt_tgl = function ($ymd) use ($hari_id, $bulan_id) {
        $ts = strtotime((string)$ymd);
        if (!$ts) return (string)$ymd;
        return $hari_id[(int)date('w', $ts)] . ', ' . date('d', $ts) . ' ' . ($bulan_id[(int)date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
    };

    $dates = [];
    if ($req_status === 'alfa') {
        $sqlA = "SELECT DISTINCT tanggal FROM absensi WHERE id_siswa = ? AND LOWER(TRIM(status)) IN ('alfa','alpha','alpa') AND tanggal BETWEEN ? AND ? ORDER BY tanggal ASC";
        $stA = $conn->prepare($sqlA);
        if ($stA) {
            $stA->bind_param('iss', $req_siswa, $start_d, $end_d);
            if ($stA->execute()) {
                $resA = $stA->get_result();
                while ($ra = $resA->fetch_assoc()) {
                    $dates[] = ['raw' => $ra['tanggal'], 'label' => $fmt_tgl($ra['tanggal'])];
                }
            }
            $stA->close();
        }
    } else {
        $sqlA = "SELECT DISTINCT tanggal FROM absensi WHERE id_siswa = ? AND LOWER(TRIM(status)) = ? AND tanggal BETWEEN ? AND ? ORDER BY tanggal ASC";
        $stA = $conn->prepare($sqlA);
        if ($stA) {
            $stA->bind_param('isss', $req_siswa, $req_status, $start_d, $end_d);
            if ($stA->execute()) {
                $resA = $stA->get_result();
                while ($ra = $resA->fetch_assoc()) {
                    $dates[] = ['raw' => $ra['tanggal'], 'label' => $fmt_tgl($ra['tanggal'])];
                }
            }
            $stA->close();
        }
    }

    $status_labels = ['sakit' => 'Sakit', 'izin' => 'Izin', 'alfa' => 'Alfa (Tanpa Keterangan)'];
    echo json_encode([
        'ok'           => true,
        'nama_siswa'   => $nama_sw,
        'status'       => $req_status,
        'status_label' => $status_labels[$req_status],
        'periode'      => $fmt_tgl($start_d) . ' s.d. ' . $fmt_tgl($end_d),
        'total'        => count($dates),
        'dates'        => $dates,
    ]);
    exit;
}
