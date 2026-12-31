<?php
// ============================================================
// Proses simpan absensi (POST)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_absensi'])) {
    // Validasi CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        header('Location: index.php?msg=' . urlencode('Sesi tidak valid, silakan coba lagi.') . '&msg_type=danger');
        exit;
    }

    $tahun_pelajaran  = isset($_POST['tahun_pelajaran']) ? trim($_POST['tahun_pelajaran']) : '';
    $semester         = isset($_POST['semester']) ? (int) $_POST['semester'] : 0;
    $semester_simpan  = isset($_POST['semester_aktual']) && (int)$_POST['semester_aktual'] > 0
        ? (int) $_POST['semester_aktual']
        : $semester;
    $kelas           = isset($_POST['kelas']) ? (int) $_POST['kelas'] : 0;
    if (!$is_admin_role && !in_array($kelas, $walas_kelas_ids, true)) {
        $kelas = !empty($walas_kelas_ids) ? $walas_kelas_ids[0] : 0;
    }
    $id_mapel_kirim  = isset($_POST['id_mapel']) ? (int) $_POST['id_mapel'] : 0;
    $sakit_list      = isset($_POST['sakit']) && is_array($_POST['sakit']) ? $_POST['sakit'] : [];
    $izin_list       = isset($_POST['izin']) && is_array($_POST['izin']) ? $_POST['izin'] : [];
    $alfa_list       = isset($_POST['alfa']) && is_array($_POST['alfa']) ? $_POST['alfa'] : [];

    $pesan   = 'Data tidak lengkap, absensi tidak disimpan.';
    $tipe    = 'danger';

    if ($tahun_pelajaran !== '' && $semester > 0 && $kelas > 0 && !empty($sakit_list)) {
        $gagal = 0;
        $conn->begin_transaction();
        foreach ($sakit_list as $id_siswa => $nilai_sakit) {
            $id_siswa = (int) $id_siswa;
            if ($id_siswa <= 0) {
                continue;
            }
            $sakit = max(0, (int) $nilai_sakit);
            $izin  = isset($izin_list[$id_siswa]) ? max(0, (int) $izin_list[$id_siswa]) : 0;
            $alfa  = isset($alfa_list[$id_siswa]) ? max(0, (int) $alfa_list[$id_siswa]) : 0;

            // INSERT ... ON DUPLICATE KEY UPDATE memakai UNIQUE KEY
            // (id_siswa, tahun_pelajaran, semester) -> tidak perlu cek-then-insert
            $stmt = $conn->prepare(
                "INSERT INTO absensi_override (id_siswa, tahun_pelajaran, semester, sakit, izin, alfa)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE sakit = VALUES(sakit), izin = VALUES(izin), alfa = VALUES(alfa)"
            );
            if (!$stmt) {
                $gagal++;
                continue;
            }
            $stmt->bind_param('isiiii', $id_siswa, $tahun_pelajaran, $semester_simpan, $sakit, $izin, $alfa);
            if (!$stmt->execute()) {
                $gagal++;
            }
            $stmt->close();
        }

        if ($gagal === 0) {
            $conn->commit();
            $pesan = 'Semua absensi berhasil disimpan.';
            $tipe  = 'success';
        } else {
            $conn->rollback();
            $pesan = "Gagal menyimpan $gagal data absensi. Perubahan dibatalkan.";
            $tipe  = 'danger';
        }
    }

    $redirect_params = [
        'tampil'          => 1,
        'tahun_pelajaran' => $tahun_pelajaran,
        'semester'        => $semester,
        'kelas'           => $kelas,
        'msg'             => $pesan,
        'msg_type'        => $tipe,
    ];
    if ($id_mapel_kirim > 0) {
        $redirect_params['id_mapel'] = $id_mapel_kirim;
    }
    header('Location: index.php?' . http_build_query($redirect_params));
    exit;
}
