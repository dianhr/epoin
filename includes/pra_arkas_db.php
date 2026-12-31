<?php
/**
 * Database Schema, Seed Referensi & Role Access Helper — Aplikasi Pra-ARKAS & Mapping Mata Anggaran
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */

if (!function_exists('pra_arkas_ensure_tables')) {
    function pra_arkas_ensure_tables($conn)
    {
        static $done = false;
        if ($done || !$conn) return;
        $done = true;

        // Auto-daftarkan role operator_arkas & bendahara di tb_role jika ada
        if ($chkRole = @$conn->query("SHOW TABLES LIKE 'tb_role'")) {
            if ($chkRole->num_rows > 0) {
                foreach ([
                    'operator_arkas' => 'Operator ARKAS',
                    'bendahara'      => 'Bendahara / Approver RKAS',
                ] as $rName => $rLabel) {
                    $stR = @$conn->prepare("SELECT id_role FROM tb_role WHERE LOWER(nama_role) = ? LIMIT 1");
                    if ($stR) {
                        $stR->bind_param('s', $rName);
                        $stR->execute();
                        $exists = ($stR->get_result()->num_rows > 0);
                        $stR->close();
                        if (!$exists) {
                            $stIns = @$conn->prepare("INSERT INTO tb_role (nama_role, label_role) VALUES (?, ?)");
                            if ($stIns) {
                                $stIns->bind_param('ss', $rName, $rLabel);
                                $stIns->execute();
                                $stIns->close();
                            }
                        }
                    }
                }
            }
        }

        // 1. Tahun Anggaran & Pagu
        @$conn->query("
            CREATE TABLE IF NOT EXISTS pra_tahun_anggaran (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tahun SMALLINT NOT NULL,
                pagu_bosp_reguler BIGINT NOT NULL DEFAULT 0,
                pagu_bopd BIGINT NOT NULL DEFAULT 0,
                pagu_lainnya BIGINT NOT NULL DEFAULT 0,
                status_aktif TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_pra_tahun (tahun)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 2. Master Referensi Kode Kegiatan (fleksibel per tahun & sumber dana)
        @$conn->query("
            CREATE TABLE IF NOT EXISTS pra_ref_kegiatan (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tahun_id INT NOT NULL,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                kode VARCHAR(40) NOT NULL,
                nama_kegiatan VARCHAR(220) NOT NULL,
                kategori VARCHAR(100) DEFAULT NULL,
                INDEX idx_pra_rk_tahun (tahun_id, sumber_dana),
                INDEX idx_pra_rk_kode (kode)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 3. Master Referensi Kode Rekening Belanja
        @$conn->query("
            CREATE TABLE IF NOT EXISTS pra_ref_rekening (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tahun_id INT NOT NULL,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                kode VARCHAR(50) NOT NULL,
                nama_rekening VARCHAR(220) NOT NULL,
                jenis_belanja ENUM('BARANG_JASA','MODAL') NOT NULL DEFAULT 'BARANG_JASA',
                INDEX idx_pra_rr_tahun (tahun_id, jenis_belanja),
                INDEX idx_pra_rr_kode (kode)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 4. Kamus Riwayat Mapping (Smart Mapping untuk tahun berikutnya)
        @$conn->query("
            CREATE TABLE IF NOT EXISTS pra_kamus_mapping (
                id INT AUTO_INCREMENT PRIMARY KEY,
                kata_kunci VARCHAR(180) NOT NULL,
                ref_kegiatan_id INT DEFAULT NULL,
                ref_rekening_id INT DEFAULT NULL,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                catatan_aturan VARCHAR(255) DEFAULT NULL,
                dipakai_count INT NOT NULL DEFAULT 1,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_pra_kamus_kw (kata_kunci)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 5. Header Kartu Rencana Usulan Bidang
        @$conn->query("
            CREATE TABLE IF NOT EXISTS pra_usulan_header (
                id INT AUTO_INCREMENT PRIMARY KEY,
                tahun_id INT NOT NULL,
                bidang VARCHAR(60) NOT NULL,
                judul_kegiatan VARCHAR(220) NOT NULL,
                akar_masalah_pbd VARCHAR(220) DEFAULT NULL,
                jenis_kebutuhan VARCHAR(80) NOT NULL DEFAULT 'Habis Pakai/ATK',
                target_bulan VARCHAR(100) DEFAULT NULL,
                status ENUM('draft','menunggu_mapping','perlu_revisi','menunggu_persetujuan','siap_input_arkas','ditunda') NOT NULL DEFAULT 'menunggu_mapping',
                catatan_operator TEXT DEFAULT NULL,
                catatan_approver TEXT DEFAULT NULL,
                created_by VARCHAR(120) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_pra_uh_tahun_bidang (tahun_id, bidang),
                INDEX idx_pra_uh_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // 6. Rincian Item Usulan & Hasil Mapping Mata Anggaran
        @$conn->query("
            CREATE TABLE IF NOT EXISTS pra_usulan_item (
                id INT AUTO_INCREMENT PRIMARY KEY,
                header_id INT NOT NULL,
                nama_item VARCHAR(200) NOT NULL,
                spesifikasi VARCHAR(220) DEFAULT NULL,
                volume DECIMAL(10,2) NOT NULL DEFAULT 1,
                satuan VARCHAR(40) NOT NULL DEFAULT 'Unit',
                harga_satuan BIGINT NOT NULL DEFAULT 0,
                bulan_target TINYINT NOT NULL DEFAULT 1,
                ref_kegiatan_id INT DEFAULT NULL,
                ref_rekening_id INT DEFAULT NULL,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                status_mapping ENUM('belum','terpetakan','revisi') NOT NULL DEFAULT 'belum',
                catatan_item VARCHAR(255) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_pra_ui_header (header_id),
                INDEX idx_pra_ui_bulan (bulan_target, sumber_dana),
                INDEX idx_pra_ui_status (status_mapping)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Seed Tahun Anggaran aktif & contoh referensi awal jika masih kosong
        $resT = @$conn->query("SELECT id FROM pra_tahun_anggaran ORDER BY status_aktif DESC, tahun DESC LIMIT 1");
        $tahunId = 0;
        if ($resT && ($rowT = $resT->fetch_assoc())) {
            $tahunId = (int)$rowT['id'];
        } else {
            $thnNow = (int)date('Y');
            @$conn->query("INSERT INTO pra_tahun_anggaran (tahun, pagu_bosp_reguler, pagu_bopd, pagu_lainnya, status_aktif) VALUES ({$thnNow}, 1500000000, 500000000, 0, 1)");
            $tahunId = (int)$conn->insert_id;
        }

        if ($tahunId > 0) {
            $cKeg = 0;
            if ($r = @$conn->query("SELECT COUNT(*) AS c FROM pra_ref_kegiatan WHERE tahun_id = {$tahunId}")) {
                $cKeg = (int)($r->fetch_assoc()['c'] ?? 0);
            }
            if ($cKeg === 0) {
                $seedKeg = [
                    ['02.02.01', 'Pengembangan Perpustakaan / Bahan Ajar', 'Standar Isi'],
                    ['03.01.01', 'Pelaksanaan PPDB / SPMB', 'Standar Proses'],
                    ['03.03.01', 'Pelaksanaan Kegiatan Kesiswaan & Ekstrakurikuler', 'Standar Proses'],
                    ['03.05.01', 'Pelaksanaan Praktik Kerja Lapangan (PKL) & Hubinmas', 'Standar Proses'],
                    ['04.06.01', 'Peningkatan Kompetensi Guru & Tenaga Kependidikan', 'Standar PTK'],
                    ['05.08.01', 'Pemeliharaan Sarana & Prasarana Sekolah', 'Standar Sarpras'],
                    ['05.08.02', 'Pengadaan Alat Praktik & Peralatan IT / Lab', 'Standar Sarpras'],
                    ['06.05.01', 'Penyediaan ATK, Cetak, & Operasional Perkantoran', 'Standar Pengelolaan'],
                    ['06.07.01', 'Pembayaran Langganan Daya & Jasa (Listrik/Internet)', 'Standar Pengelolaan'],
                    ['08.04.01', 'Pelaksanaan Asesmen / Ujian Sekolah / UKK', 'Standar Penilaian'],
                ];
                $stK = @$conn->prepare("INSERT INTO pra_ref_kegiatan (tahun_id, sumber_dana, kode, nama_kegiatan, kategori) VALUES (?, 'BOSP Reguler', ?, ?, ?)");
                if ($stK) {
                    foreach ($seedKeg as $sk) {
                        $stK->bind_param('isss', $tahunId, $sk[0], $sk[1], $sk[2]);
                        $stK->execute();
                    }
                    $stK->close();
                }
            }

            $cRek = 0;
            if ($r = @$conn->query("SELECT COUNT(*) AS c FROM pra_ref_rekening WHERE tahun_id = {$tahunId}")) {
                $cRek = (int)($r->fetch_assoc()['c'] ?? 0);
            }
            if ($cRek === 0) {
                $seedRek = [
                    ['5.1.02.01.01.0024', 'Belanja Alat/Bahan untuk Kegiatan Kantor - Alat Tulis Kantor (ATK)', 'BARANG_JASA'],
                    ['5.1.02.01.01.0026', 'Belanja Alat/Bahan untuk Kegiatan Kantor - Bahan Cetak & Spanduk', 'BARANG_JASA'],
                    ['5.1.02.01.01.0052', 'Belanja Makanan dan Minuman Rapat / Kegiatan', 'BARANG_JASA'],
                    ['5.1.02.02.01.0003', 'Honorarium Narasumber / Pembahas / Moderator', 'BARANG_JASA'],
                    ['5.1.02.02.01.0063', 'Belanja Kawat/Faksimili/Internet/TV Berlangganan', 'BARANG_JASA'],
                    ['5.1.02.03.02.0117', 'Belanja Pemeliharaan Alat Kantor & Rumah Tangga', 'BARANG_JASA'],
                    ['5.2.02.05.01.0005', 'Belanja Modal Alat Kantor Lainnya / Proyektor / Printer', 'MODAL'],
                    ['5.2.02.10.01.0002', 'Belanja Modal Peralatan Personal Computer / Jaringan / Switch Hub', 'MODAL'],
                ];
                $stR = @$conn->prepare("INSERT INTO pra_ref_rekening (tahun_id, sumber_dana, kode, nama_rekening, jenis_belanja) VALUES (?, 'BOSP Reguler', ?, ?, ?)");
                if ($stR) {
                    foreach ($seedRek as $sr) {
                        $stR->bind_param('isss', $tahunId, $sr[0], $sr[1], $sr[2]);
                        $stR->execute();
                    }
                    $stR->close();
                }
            }

            $cKam = 0;
            if ($r = @$conn->query("SELECT COUNT(*) AS c FROM pra_kamus_mapping")) {
                $cKam = (int)($r->fetch_assoc()['c'] ?? 0);
            }
            if ($cKam === 0) {
                // Seed beberapa kamus mapping awal berdasarkan ref_kegiatan & ref_rekening di atas
                $kMap = [];
                if ($rk = @$conn->query("SELECT id, kode FROM pra_ref_kegiatan WHERE tahun_id = {$tahunId}")) {
                    while ($w = $rk->fetch_assoc()) $kMap[$w['kode']] = (int)$w['id'];
                }
                $rMap = [];
                if ($rr = @$conn->query("SELECT id, kode FROM pra_ref_rekening WHERE tahun_id = {$tahunId}")) {
                    while ($w = $rr->fetch_assoc()) $rMap[$w['kode']] = (int)$w['id'];
                }
                $seedKamus = [
                    ['spanduk ppdb banner cetak', '03.01.01', '5.1.02.01.01.0026', 'Masuk Belanja Bahan Cetak (Barang & Jasa)'],
                    ['kertas hvs atk pulpen spidol tinta', '06.05.01', '5.1.02.01.01.0024', 'Masuk Belanja ATK rutin'],
                    ['konsumsi snack makan minum rapat pelatihan', '04.06.01', '5.1.02.01.01.0052', 'Sesuaikan SSH/SBU konsumsi daerah'],
                    ['honor narasumber pemateri workshop', '04.06.01', '5.1.02.02.01.0003', 'Wajib melampirkan surat tugas & daftar hadir'],
                    ['switch hub komputer laptop jaringan', '05.08.02', '5.2.02.10.01.0002', 'Harga >= batas kapitalisasi masuk Belanja Modal'],
                    ['proyektor printer scanner', '05.08.02', '5.2.02.05.01.0005', 'Aset tetap masuk Belanja Modal'],
                    ['service ac perbaikan ringan pemeliharaan', '05.08.01', '5.1.02.03.02.0117', 'Pemeliharaan rutin bukan menambah nilai aset'],
                ];
                $stKm = @$conn->prepare("INSERT INTO pra_kamus_mapping (kata_kunci, ref_kegiatan_id, ref_rekening_id, sumber_dana, catatan_aturan) VALUES (?, ?, ?, 'BOSP Reguler', ?)");
                if ($stKm) {
                    foreach ($seedKamus as $skm) {
                        $kid = $kMap[$skm[1]] ?? null;
                        $rid = $rMap[$skm[2]] ?? null;
                        if ($kid && $rid) {
                            $stKm->bind_param('siis', $skm[0], $kid, $rid, $skm[3]);
                            $stKm->execute();
                        }
                    }
                    $stKm->close();
                }
            }
        }
    }
}

if (!function_exists('pra_arkas_get_access')) {
    function pra_arkas_get_access()
    {
        $lvl = strtolower(trim((string)($_SESSION['level'] ?? '')));
        $roles = isset($_SESSION['roles']) && is_array($_SESSION['roles'])
            ? array_map(static function ($r) { return strtolower(trim((string)$r)); }, $_SESSION['roles'])
            : [];
        $all = array_unique(array_filter(array_merge([$lvl], $roles)));

        $isAdmin    = !empty(array_intersect($all, ['admin', 'administrator']));
        $isOperator = $isAdmin || !empty(array_intersect($all, ['operator_arkas', 'tu', 'tata_usaha', 'bendahara']));
        $isApprover = $isAdmin || !empty(array_intersect($all, ['bendahara', 'kepsek', 'kepala_sekolah']));
        $canSetPagu = $isAdmin || !empty(array_intersect($all, ['operator_arkas', 'bendahara']));

        // Tentukan bidang default dari role aktif
        $bidangMap = [
            'kurikulum'         => 'Kurikulum',
            'wakasek_kurikulum' => 'Kurikulum',
            'kesiswaan'         => 'Kesiswaan',
            'wakasek_kesiswaan' => 'Kesiswaan',
            'sarpras'           => 'Sarpras',
            'wakasek_sarpras'   => 'Sarpras',
            'hubin'             => 'Humas / Hubinmas',
            'bk'                => 'BP / BK',
            'bp'                => 'BP / BK',
            'tu'                => 'Tata Usaha',
            'kajur'             => 'Jurusan / Bengkel',
        ];
        $defaultBidang = $bidangMap[$lvl] ?? 'Kurikulum';
        $backUrl = '../admin.php';
        if (in_array($lvl, ['kurikulum', 'wakasek_kurikulum'], true)) $backUrl = '../kurikulum/index.php';
        elseif (in_array($lvl, ['kesiswaan', 'wakasek_kesiswaan'], true)) $backUrl = '../kesiswaan/index.php';
        elseif (in_array($lvl, ['sarpras', 'wakasek_sarpras'], true)) $backUrl = '../sarpras/index.php';
        elseif ($lvl === 'hubin') $backUrl = '../../hubin/index.php';
        elseif (in_array($lvl, ['bk', 'bp'], true)) $backUrl = '../bp/index.php';
        elseif (in_array($lvl, ['tu', 'tata_usaha'], true)) $backUrl = '../tu/index.php';
        elseif ($lvl === 'kajur') $backUrl = '../kajur/index.php';

        $canAccess = ($isOperator || $isApprover || isset($bidangMap[$lvl]) || !empty(array_intersect($all, array_keys($bidangMap))));

        return [
            'can_access'     => $canAccess,
            'is_operator'    => $isOperator,
            'is_approver'    => $isApprover,
            'can_set_pagu'   => $canSetPagu,
            'is_admin'       => $isAdmin,
            'default_bidang' => $defaultBidang,
            'role_label'     => $isAdmin ? 'Admin / Operator ARKAS' : ($isOperator ? 'Operator ARKAS' : ($isApprover ? 'Bendahara / Approver' : ('Tim Bidang ' . $defaultBidang))),
            'back_url'       => $backUrl,
            'nama_user'      => trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'User')),
        ];
    }
}
