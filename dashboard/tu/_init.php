<?php
/**
 * Inisialisasi & shared layout untuk Dashboard Petugas Tata Usaha (TU).
 * Role diizinkan: 'tu' dan 'admin'.
 */

function tu_require_auth(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $lvl = strtolower(trim((string)($_SESSION['level'] ?? '')));
    $allowed = ['tu', 'tata_usaha', 'tata usaha', 'petugas_tu', 'staf_tu', 'staff_tu', 'admin_tu', 'token tk', 'token_tk', 'tk', 'tendik', 'admin'];
    if ($lvl === '' || !in_array($lvl, $allowed, true)) {
        header('Location: ../../login.php');
        exit;
    }
}

function tu_ensure_tables(mysqli $conn): void
{
    // Tabel agenda surat masuk/keluar & layanan surat siswa
    $conn->query("
        CREATE TABLE IF NOT EXISTS tu_surat (
            id_surat INT AUTO_INCREMENT PRIMARY KEY,
            jenis_agenda ENUM('layanan_siswa','keluar','masuk') NOT NULL DEFAULT 'layanan_siswa',
            jenis_surat VARCHAR(100) NOT NULL DEFAULT '',
            nomor_surat VARCHAR(120) NOT NULL DEFAULT '',
            tanggal_surat DATE NOT NULL,
            tujuan_asal VARCHAR(200) NOT NULL DEFAULT '',
            perihal VARCHAR(255) NOT NULL DEFAULT '',
            id_siswa INT NULL DEFAULT NULL,
            keterangan TEXT NULL,
            created_by INT NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_agenda (jenis_agenda),
            KEY idx_tanggal (tanggal_surat),
            KEY idx_siswa (id_siswa)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Pastikan role 'tu' terdaftar di tb_role agar admin bisa memilihnya di Manajemen User
    $chkRole = @$conn->query("SELECT 1 FROM tb_role WHERE nama_role = 'tu' LIMIT 1");
    if ($chkRole instanceof mysqli_result && $chkRole->num_rows === 0) {
        @$conn->query("INSERT INTO tb_role (nama_role, label_role) VALUES ('tu', 'Tata Usaha (TU)')");
    }

    // Tabel master Jenis Surat dinamis untuk layanan surat siswa
    $conn->query("
        CREATE TABLE IF NOT EXISTS tu_jenis_surat (
            id_jenis INT AUTO_INCREMENT PRIMARY KEY,
            nama_jenis VARCHAR(120) NOT NULL,
            kode_nomor VARCHAR(30) NOT NULL DEFAULT '421.5',
            template_isi TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_nama_jenis (nama_jenis)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $chkJs = @$conn->query("SELECT COUNT(*) AS c FROM tu_jenis_surat");
    if ($chkJs instanceof mysqli_result && (int)($chkJs->fetch_assoc()['c'] ?? 0) === 0) {
        $defaults = [
            ['Surat Keterangan Aktif Siswa', '421.5', 'Adalah benar peserta didik aktif yang terdaftar dan mengikuti kegiatan belajar mengajar di SMK Negeri 1 Cikampek pada Tahun Pelajaran {tahun_ajaran}.'],
            ['Surat Keterangan Kelakuan Baik', '421.5', 'Adalah benar peserta didik aktif SMK Negeri 1 Cikampek dan selama mengikuti pendidikan di sekolah kami berkelakuan baik serta tidak pernah terlibat pelanggaran berat tata tertib sekolah (catatan poin pelanggaran: {poin} poin).'],
            ['Surat Keterangan Pindah / Mutasi', '422.1', 'Adalah benar peserta didik SMK Negeri 1 Cikampek yang mengajukan permohonan pindah / mutasi sekolah sesuai permintaan orang tua/wali peserta didik yang bersangkutan.'],
            ['Surat Pengantar PKL', '423.4', 'Adalah benar peserta didik SMK Negeri 1 Cikampek yang ditugaskan untuk melaksanakan kegiatan Praktik Kerja Lapangan (PKL) pada dunia usaha/dunia industri mitra sekolah.'],
        ];
        $stSeed = @$conn->prepare("INSERT IGNORE INTO tu_jenis_surat (nama_jenis, kode_nomor, template_isi) VALUES (?, ?, ?)");
        if ($stSeed) {
            foreach ($defaults as $d) {
                $stSeed->bind_param('sss', $d[0], $d[1], $d[2]);
                $stSeed->execute();
            }
            $stSeed->close();
        }
    }

    // Tabel Self-Assessment Kinerja Pegawai TU (Tolok Ukur Kepegawaian Prov. Jawa Barat)
    $conn->query("
        CREATE TABLE IF NOT EXISTS tu_self_assessment (
            id_assessment INT AUTO_INCREMENT PRIMARY KEY,
            id_user INT NOT NULL,
            nama_pegawai VARCHAR(150) NOT NULL,
            nip_pegawai VARCHAR(60) NOT NULL DEFAULT '',
            jabatan VARCHAR(120) NOT NULL DEFAULT 'Staf Tata Usaha',
            periode_bulan CHAR(7) NOT NULL,
            skor_skp DECIMAL(5,2) NOT NULL DEFAULT 0,
            skor_berakhlak DECIMAL(5,2) NOT NULL DEFAULT 0,
            skor_disiplin DECIMAL(5,2) NOT NULL DEFAULT 0,
            nilai_akhir DECIMAL(5,2) NOT NULL DEFAULT 0,
            ekspektasi_hasil VARCHAR(40) NOT NULL DEFAULT '',
            ekspektasi_perilaku VARCHAR(40) NOT NULL DEFAULT '',
            predikat VARCHAR(40) NOT NULL DEFAULT '',
            detail_json LONGTEXT NOT NULL,
            capaian_utama TEXT NULL,
            kendala TEXT NULL,
            rencana_perbaikan TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_user_periode (id_user, periode_bulan),
            KEY idx_periode (periode_bulan)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function tu_sa_indicators(): array
{
    return [
        'skp' => [
            'label' => 'A. Hasil Kerja / Sasaran Kinerja Pegawai (SKP)',
            'bobot' => 50,
            'desc'  => 'Mengacu pada evaluasi capaian SKP & TRK / Kinerja Jabar (PermenPANRB No. 6 Tahun 2022).',
            'items' => [
                'skp_kualitas'  => ['label' => 'Kualitas Hasil Kerja', 'desc' => 'Output layanan administrasi, persuratan, dan pengolahan data memenuhi standar mutu & SOP tanpa kesalahan berulang.'],
                'skp_kuantitas' => ['label' => 'Kuantitas / Target Output', 'desc' => 'Volume penyelesaian pekerjaan/dokumen/layanan bulanan mencapai atau melampaui target rencana kerja.'],
                'skp_waktu'     => ['label' => 'Ketepatan Waktu Penyelesaian', 'desc' => 'Tugas rutin maupun insidental diselesaikan tepat waktu sesuai tenggat/jadwal yang ditetapkan pimpinan.'],
                'skp_evidence'  => ['label' => 'Kelengkapan Bukti Dukung (Evidence)', 'desc' => 'Setiap aktivitas kerja terdokumentasi rapi dengan arsip fisik/digital sebagai bukti dukung kinerja (TRK/Kinerja Jabar).'],
            ],
        ],
        'berakhlak' => [
            'label' => 'B. Perilaku Kerja (Core Values ASN BerAKHLAK)',
            'bobot' => 35,
            'desc'  => 'Standar perilaku kerja ASN Pemerintah Daerah Provinsi Jawa Barat.',
            'items' => [
                'bh_pelayanan'  => ['label' => 'Berorientasi Pelayanan', 'desc' => 'Ramah, cekatan, solutif, dan dapat diandalkan dalam melayani siswa, guru, orang tua, serta tamu sekolah.'],
                'bh_akuntabel'  => ['label' => 'Akuntabel', 'desc' => 'Melaksanakan tugas dengan jujur, bertanggung jawab, cermat, transparan, dan tidak menyalahgunakan kewenangan.'],
                'bh_kompeten'   => ['label' => 'Kompeten', 'desc' => 'Terus belajar mengembangkan kompetensi administrasi/aplikasi digital dan memberikan kualitas kerja terbaik.'],
                'bh_harmonis'   => ['label' => 'Harmonis', 'desc' => 'Menghargai rekan kerja dan seluruh warga sekolah, suka menolong, serta menjaga lingkungan kerja kondusif.'],
                'bh_loyal'      => ['label' => 'Loyal', 'desc' => 'Menjaga nama baik sekolah, pimpinan, dan Pemprov Jawa Barat serta patuh pada kebijakan kedinasan.'],
                'bh_adaptif'    => ['label' => 'Adaptif', 'desc' => 'Cepat menyesuaikan diri terhadap perubahan regulasi/sistem digital dan proaktif melakukan inovasi layanan TU.'],
                'bh_kolaboratif'=> ['label' => 'Kolaboratif', 'desc' => 'Terbuka bekerja sama lintas unit (Guru, Wali Kelas, Kajur, Waka, Dinas) untuk mencapai target bersama.'],
            ],
        ],
        'disiplin' => [
            'label' => 'C. Disiplin & Aktivitas Harian (TRK / Kinerja Jabar)',
            'bobot' => 15,
            'desc'  => 'Unsur kedisiplinan presensi dan pelaporan aktivitas harian sesuai ketentuan BKD Provinsi Jawa Barat.',
            'items' => [
                'ds_presensi'   => ['label' => 'Disiplin Kehadiran & Presensi', 'desc' => 'Hadir tepat waktu, mematuhi jam masuk/pulang kerja, dan tertib melakukan presensi elektronik/harian.'],
                'ds_logbook'    => ['label' => 'Ketertiban Logbook / Aktivitas Harian', 'desc' => 'Rutin mencatat dan melaporkan rincian aktivitas pekerjaan harian secara jujur dan terukur.'],
                'ds_atribut'    => ['label' => 'Kepatuhan Tata Tertib & Pakaian Dinas', 'desc' => 'Mematuhi ketentuan pakaian dinas Pemprov Jabar, atribut kerja, serta etika kedinasan di lingkungan sekolah.'],
            ],
        ],
    ];
}

function tu_sa_ekspektasi(float $skor): string
{
    if ($skor >= 90) return 'Di Atas Ekspektasi';
    if ($skor >= 75) return 'Sesuai Ekspektasi';
    return 'Di Bawah Ekspektasi';
}

function tu_sa_predikat(float $nilaiAkhir): array
{
    if ($nilaiAkhir >= 90) return ['label' => 'Sangat Baik', 'badge' => 'success'];
    if ($nilaiAkhir >= 75) return ['label' => 'Baik', 'badge' => 'primary'];
    if ($nilaiAkhir >= 60) return ['label' => 'Butuh Perbaikan', 'badge' => 'warning'];
    if ($nilaiAkhir >= 45) return ['label' => 'Kurang', 'badge' => 'danger'];
    return ['label' => 'Sangat Kurang', 'badge' => 'dark'];
}

function tu_bulan_indo(string $ym): string
{
    if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) return $ym;
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return ($bulan[(int)$m[2]] ?? $m[2]) . ' ' . $m[1];
}

function tu_romawi_bulan(int $bulan): string
{
    $map = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
    return $map[$bulan] ?? 'I';
}

function tu_generate_nomor_surat(mysqli $conn, string $kode = '421.5'): string
{
    $tahun = date('Y');
    $bulanRom = tu_romawi_bulan((int)date('n'));
    $nextNo = 1;
    $st = @$conn->prepare("SELECT COUNT(*) AS c FROM tu_surat WHERE YEAR(tanggal_surat) = ? AND jenis_agenda IN ('layanan_siswa', 'keluar')");
    if ($st) {
        $st->bind_param('s', $tahun);
        if ($st->execute()) {
            $nextNo = (int)($st->get_result()->fetch_assoc()['c'] ?? 0) + 1;
        }
        $st->close();
    }
    return sprintf('%s/%03d-SMKN1CKP/%s/%s', $kode, $nextNo, $bulanRom, $tahun);
}

function tu_tgl_indo(?string $tgl): string
{
    if (empty($tgl)) return '-';
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $ts = strtotime($tgl);
    if (!$ts) return $tgl;
    return date('d', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

function tu_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function tu_render_layout_start(string $title, string $activeMenu = 'dashboard', string $extraHead = ''): void
{
    $nama = $_SESSION['nama_user'] ?? 'Petugas TU';
    $level = $_SESSION['level'] ?? 'tu';
    $roleLabel = ($level === 'admin') ? 'Administrator' : 'Tata Usaha (TU)';
    $initials = strtoupper(substr(trim($nama), 0, 2));

    $menus = [
        ['key' => 'dashboard',       'label' => 'Dashboard TU',          'icon' => 'bi-grid-1x2-fill',       'href' => 'index.php'],
        ['key' => 'surat',           'label' => 'Persuratan & Arsip',    'icon' => 'bi-envelope-paper-fill', 'href' => 'surat.php'],
        ['key' => 'data_induk',      'label' => 'Buku Induk Siswa',      'icon' => 'bi-people-fill',         'href' => 'data_induk.php'],
        ['key' => 'rekap_absensi',   'label' => 'Rekap Absensi & Poin',  'icon' => 'bi-calendar2-check-fill','href' => 'rekap_absensi.php'],
        ['key' => 'data_pkl',        'label' => 'Data PKL Siswa',        'icon' => 'bi-briefcase-fill',      'href' => 'data_pkl.php'],
        ['key' => 'kepegawaian',     'label' => 'Data Kepegawaian',      'icon' => 'bi-person-badge-fill',   'href' => 'kepegawaian.php'],
        ['key' => 'self_assessment', 'label' => 'Self-Assessment Jabar', 'icon' => 'bi-clipboard2-check-fill','href' => 'self_assessment.php'],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= tu_h($title) ?> - Tata Usaha SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --tu-navy: #04332a;
            --tu-accent: #059669;
            --tu-amber: #d97706;
            --tu-bg: #f6f7f2;
            --tu-border: #e5e7df;
        }
        * { box-sizing: border-box; }
        body.tu-app {
            margin: 0;
            min-height: 100vh;
            background: var(--tu-bg);
            color: #0f172a;
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            overflow-x: hidden;
        }
        .tu-shell { display: flex; min-height: 100vh; }
        .tu-sidebar {
            width: 264px;
            flex-shrink: 0;
            background: linear-gradient(180deg, #04332a 0%, #064e3b 60%, #053b2f 100%);
            color: #e2e8f0;
            display: flex;
            flex-direction: column;
            position: sticky;
            top: 0;
            height: 100vh;
            z-index: 1040;
            transition: transform .25s ease;
            border-right: 1px solid rgba(251, 191, 36, .16);
        }
        .tu-brand-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 18px 16px;
            border-bottom: 1px solid rgba(148, 163, 184, .14);
        }
        .tu-brand-link {
            display: flex;
            align-items: center;
            gap: 11px;
            text-decoration: none;
            color: #fff;
        }
        .tu-logo {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: rgba(255, 255, 255, .96);
            padding: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .tu-logo img { width: 100%; height: 100%; object-fit: contain; }
        .tu-brand-title { font-size: 14.5px; font-weight: 800; line-height: 1.2; }
        .tu-brand-title span { color: #fbbf24; }
        .tu-brand-sub { font-size: 11px; color: #94a3b8; }
        .tu-close-btn {
            display: none;
            background: rgba(255, 255, 255, .1);
            border: 0;
            color: #fff;
            width: 34px;
            height: 34px;
            border-radius: 8px;
            font-size: 18px;
            cursor: pointer;
        }
        .tu-nav { flex: 1; overflow-y: auto; padding: 14px 12px; }
        .tu-nav-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
            padding: 10px 12px 6px;
        }
        .tu-nav-link {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 10px 13px;
            margin-bottom: 4px;
            border-radius: 12px;
            color: #cbd5e1;
            text-decoration: none;
            font-size: 13.5px;
            font-weight: 500;
            border-left: 3px solid transparent;
            transition: all .18s ease;
        }
        .tu-nav-link i {
            width: 28px;
            height: 28px;
            border-radius: 8px;
            background: rgba(148, 163, 184, .12);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            color: #94a3b8;
        }
        .tu-nav-link:hover { background: rgba(255, 255, 255, .07); color: #fff; }
        .tu-nav-link.active {
            background: linear-gradient(90deg, rgba(16, 185, 129, .92), rgba(15, 118, 110, .82));
            color: #fff;
            font-weight: 700;
            border-left-color: #fbbf24;
            box-shadow: 0 4px 12px rgba(5, 150, 105, .32);
        }
        .tu-nav-link.active i { background: rgba(255, 255, 255, .2); color: #fff; }
        .tu-sidebar-footer {
            padding: 12px 16px;
            border-top: 1px solid rgba(251, 191, 36, .16);
            font-size: 11.5px;
            color: #a7f3d0;
            text-align: center;
        }
        .tu-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .tu-topbar {
            position: sticky;
            top: 0;
            z-index: 1020;
            background: rgba(255, 255, 255, .94);
            backdrop-filter: blur(10px);
            border-bottom: 2px solid rgba(217, 119, 6, .22);
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }
        .tu-menu-btn {
            display: none;
            width: 40px;
            height: 40px;
            border-radius: 10px;
            border: 1px solid var(--tu-border);
            background: #fff;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .tu-logout-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 14px;
            border-radius: 999px;
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: all .18s ease;
        }
        .tu-logout-btn:hover { background: #dc2626; color: #fff; border-color: #dc2626; }
        .tu-content {
            padding: 22px 24px 36px;
            max-width: 1440px;
            width: 100%;
            margin: 0 auto;
        }
        .tu-hero {
            position: relative;
            background: linear-gradient(125deg, #04332a 0%, #065f46 54%, #0f766e 100%);
            color: #fff;
            border-radius: 20px;
            padding: 24px 26px;
            margin-bottom: 18px;
            overflow: hidden;
            border: 1px solid rgba(251, 191, 36, .28);
            box-shadow: 0 14px 30px rgba(4, 51, 42, .16);
        }
        .tu-hero::before {
            content: "";
            position: absolute;
            inset: 0;
            opacity: .08;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='64' height='64' viewBox='0 0 64 64'%3E%3Cg fill='none' stroke='%23fbbf24' stroke-width='1.4'%3E%3Ccircle cx='32' cy='16' r='12'/%3E%3Ccircle cx='32' cy='48' r='12'/%3E%3Ccircle cx='16' cy='32' r='12'/%3E%3Ccircle cx='48' cy='32' r='12'/%3E%3Ccircle cx='32' cy='32' r='4' fill='%23fbbf24'/%3E%3C/g%3E%3C/svg%3E");
            background-size: 64px 64px;
            pointer-events: none;
        }
        .tu-hero::after {
            content: "";
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #f59e0b 0%, #fbbf24 35%, #34d399 70%, #38bdf8 100%);
        }
        .tu-hero > * { position: relative; z-index: 2; }
        .pw-emblem-bar {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, .12);
            border: 1px solid rgba(251, 191, 36, .35);
            border-radius: 999px;
            padding: 4px 12px 4px 6px;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #fef3c7;
            margin-bottom: 10px;
        }
        .pw-emblem-bar img {
            width: 22px;
            height: 22px;
            object-fit: contain;
            background: #fff;
            border-radius: 50%;
            padding: 2px;
        }
        .pw-pillars {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 10px;
            margin-bottom: 18px;
        }
        .pw-pillar {
            background: #fff;
            border: 1px solid var(--tu-border);
            border-radius: 15px;
            padding: 11px 13px;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 2px 8px rgba(4, 51, 42, .04);
            transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease;
        }
        .pw-pillar:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(4, 51, 42, .09);
            border-color: rgba(217, 119, 6, .45);
        }
        .pw-pillar-ico {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            flex-shrink: 0;
        }
        .pw-pillar-name { font-size: 13.5px; font-weight: 800; color: #0f172a; line-height: 1.15; }
        .pw-pillar-sub { font-size: 11px; color: #64748b; line-height: 1.2; }
        @media (max-width: 1199.98px) {
            .pw-pillars { grid-template-columns: repeat(3, 1fr); }
        }
        @media (max-width: 767.98px) {
            .pw-pillars { grid-template-columns: repeat(2, 1fr); gap: 8px; }
            .pw-pillars .pw-pillar:last-child { grid-column: span 2; }
        }
        .tu-stat-card {
            background: #fff;
            border: 1px solid var(--tu-border);
            border-radius: 16px;
            padding: 18px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
        }
        .tu-stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            flex-shrink: 0;
        }
        .tu-card {
            background: #fff;
            border: 1px solid var(--tu-border);
            border-radius: 16px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, .04);
            overflow: hidden;
        }
        .tu-card-header {
            background: #fff;
            border-bottom: 1px solid #eef2f6;
            padding: 15px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .tu-table th {
            background: #f8fafc !important;
            color: #475569 !important;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 2px solid var(--tu-border) !important;
            padding: 11px 14px;
            white-space: nowrap;
        }
        .tu-table td {
            padding: 11px 14px;
            vertical-align: middle;
            border-color: #eef2f6;
            font-size: 13.5px;
        }
        .tu-table tbody tr:hover { background: #f8fafc; }
        .tu-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, .55);
            z-index: 1035;
        }
        .tu-overlay.show { display: block; }
        @media (max-width: 991.98px) {
            .tu-sidebar { position: fixed; top: 0; left: 0; bottom: 0; transform: translateX(-100%); }
            .tu-sidebar.open { transform: translateX(0); }
            .tu-close-btn, .tu-menu-btn { display: inline-flex; }
            .tu-topbar { padding: 12px 16px; }
            .tu-content { padding: 16px 14px 28px; }
        }
        @media print {
            .tu-sidebar, .tu-topbar, .tu-overlay, .no-print { display: none !important; }
            .tu-content { padding: 0 !important; max-width: 100% !important; }
            body.tu-app { background: #fff !important; }
        }
    </style>
    <?= $extraHead ?>
</head>
<body class="tu-app">
<div class="tu-overlay" id="tuOverlay" onclick="tuCloseSidebar()"></div>
<div class="tu-shell">
    <aside class="tu-sidebar" id="tuSidebar">
        <div class="tu-brand-box">
            <a href="index.php" class="tu-brand-link">
                <div class="tu-logo"><img src="../../assets/logo.png" alt="Logo"></div>
                <div>
                    <div class="tu-brand-title">PORTAL <span>TU</span></div>
                    <div class="tu-brand-sub">SMKN 1 Cikampek</div>
                </div>
            </a>
            <button type="button" class="tu-close-btn" onclick="tuCloseSidebar()" aria-label="Tutup">&times;</button>
        </div>

        <nav class="tu-nav">
            <div class="tu-nav-label">Menu Tata Usaha</div>
            <?php foreach ($menus as $m): ?>
                <a href="<?= $m['href'] ?>" class="tu-nav-link <?= $activeMenu === $m['key'] ? 'active' : '' ?>">
                    <i class="bi <?= $m['icon'] ?>"></i>
                    <span><?= tu_h($m['label']) ?></span>
                </a>
            <?php endforeach; ?>

            <div class="tu-nav-label mt-3">Pintasan Cepat</div>
            <a href="surat.php?tab=buat" class="tu-nav-link">
                <i class="bi bi-file-earmark-plus-fill"></i>
                <span>Buat Surat Siswa</span>
            </a>
            <?php if ($level === 'admin'): ?>
                <a href="../admin.php" class="tu-nav-link">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard Admin</span>
                </a>
            <?php endif; ?>
        </nav>

        <div class="tu-sidebar-footer">
            <i class="bi bi-building-check text-warning me-1"></i> Administrasi &amp; Tata Usaha
        </div>
    </aside>

    <div class="tu-main">
        <header class="tu-topbar">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <button type="button" class="tu-menu-btn" onclick="tuOpenSidebar()" aria-label="Menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h1 class="h6 fw-bold mb-0"><?= tu_h($title) ?></h1>
                    <div class="small text-muted d-none d-sm-block">Tata Usaha SMKN 1 Cikampek &bull; <?= date('d M Y') ?></div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="d-none d-md-flex align-items-center gap-2 px-3 py-1 rounded-pill bg-light border">
                    <span class="badge bg-primary rounded-circle" style="width:26px;height:26px;display:inline-flex;align-items:center;justify-content:center;"><?= tu_h($initials) ?></span>
                    <div style="line-height:1.15;">
                        <div class="small fw-bold"><?= tu_h($nama) ?></div>
                        <div style="font-size:11px;" class="text-muted"><?= tu_h($roleLabel) ?></div>
                    </div>
                </div>
                <a href="../../logout.php" class="tu-logout-btn" onclick="return confirm('Yakin ingin keluar?')">
                    <i class="bi bi-box-arrow-right"></i>
                    <span class="d-none d-sm-inline">Keluar</span>
                </a>
            </div>
        </header>

        <main class="tu-content">
    <?php
}

function tu_render_layout_end(string $extraScripts = ''): void
{
    ?>
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function tuOpenSidebar() {
    document.getElementById('tuSidebar')?.classList.add('open');
    document.getElementById('tuOverlay')?.classList.add('show');
}
function tuCloseSidebar() {
    document.getElementById('tuSidebar')?.classList.remove('open');
    document.getElementById('tuOverlay')?.classList.remove('show');
}
</script>
<?= $extraScripts ?>
</body>
</html>
    <?php
}
