<?php
require_once __DIR__ . '/_auth.php';

if (!function_exists('hubin_h')) {
    function hubin_h($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('hubin_tgl_indo')) {
    function hubin_tgl_indo(?string $tgl): string
    {
        if (!$tgl || $tgl === '0000-00-00') return '-';
        $ts = strtotime($tgl);
        if (!$ts) return '-';
        $bln = [1=>'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
        return date('d', $ts) . ' ' . $bln[(int)date('n', $ts)] . ' ' . date('Y', $ts);
    }
}

function hubin_render_layout_start(string $pageTitle = 'Dashboard Hubin', string $activeFile = 'index.php', string $extraHead = ''): void
{
    $nama_user       = $_SESSION['nama_user'] ?? ($_SESSION['username'] ?? 'Staf Hubin');
    $has_multi_roles = hubin_has_multi_roles();
    $is_admin        = (strtolower(trim((string)($_SESSION['level'] ?? ''))) === 'admin');
    $today           = date('Y-m-d');
    $has_logo_jabar  = is_file(__DIR__ . '/../assets/jabar.png');
    $has_logo_smk    = is_file(__DIR__ . '/../assets/logo.png');

    // Badge angka dinamis untuk sidebar (ringan)
    $sb_cnt_pkl     = 0;
    $sb_cnt_dudi    = 0;
    $sb_cnt_low     = 0;
    $sb_cnt_pencari = 0;
    $sb_cnt_alumni  = 0;
    $sb_cnt_saran   = 0;
    $sb_cnt_absen_today = 0;
    $sb_cnt_lap_pkl = 0;
    if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
        $cDb = $GLOBALS['conn'];
        if ($r1 = @$cDb->query("SELECT COUNT(*) AS c FROM data_pkl")) {
            $sb_cnt_pkl = (int)($r1->fetch_assoc()['c'] ?? 0);
        }
        if ($r2 = @$cDb->query("SELECT COUNT(*) AS c FROM perusahaan")) {
            $sb_cnt_dudi = (int)($r2->fetch_assoc()['c'] ?? 0);
        }
        if ($r3 = @$cDb->query("SELECT COUNT(*) AS c FROM bkk_lowongan WHERE status = 'aktif'")) {
            $sb_cnt_low = (int)($r3->fetch_assoc()['c'] ?? 0);
        }
        if ($r4 = @$cDb->query("SELECT COUNT(*) AS c FROM bkk_pencari_kerja")) {
            $sb_cnt_pencari = (int)($r4->fetch_assoc()['c'] ?? 0);
        }
        if ($r5 = @$cDb->query("SELECT COUNT(*) AS c FROM tracer_alumni")) {
            $sb_cnt_alumni = (int)($r5->fetch_assoc()['c'] ?? 0);
        }
        if ($r6 = @$cDb->query("SELECT COUNT(*) AS c FROM pkl_absensi WHERE tanggal = '" . $cDb->real_escape_string($today) . "'")) {
            $sb_cnt_absen_today = (int)($r6->fetch_assoc()['c'] ?? 0);
        }
        if ($r7 = @$cDb->query("SELECT COUNT(*) AS c FROM pkl_laporan")) {
            $sb_cnt_lap_pkl = (int)($r7->fetch_assoc()['c'] ?? 0);
        }
        require_once __DIR__ . '/../includes/bk_kotak_saran_db.php';
        bk_kotak_saran_ensure_tables($cDb);
        $sb_cnt_saran = bk_saran_count_unit_new($cDb, 'hubin');
    }

    // Definisi struktur grup menu dinamis
    $menu_groups = [
        'pkl' => [
            'label' => 'Manajemen PKL & DUDI',
            'icon'  => 'bi-briefcase-fill',
            'items' => [
                ['file' => 'mapingsiswa.php',    'label' => 'Distribusi Siswa PKL',    'icon' => 'bi-people-fill',          'badge' => ''],
                ['file' => 'prosesPKL.php',      'label' => 'Proses & Monitoring PKL', 'icon' => 'bi-kanban-fill',          'badge' => $sb_cnt_pkl > 0 ? (string)$sb_cnt_pkl : ''],
                ['file' => 'perusahaan.php',        'label' => 'Perusahaan / DUDI Mitra', 'icon' => 'bi-building-fill-check',  'badge' => $sb_cnt_dudi > 0 ? (string)$sb_cnt_dudi : ''],
                ['file' => 'mapping_perusahaan.php','label' => 'Mapping Perusahaan',      'icon' => 'bi-building-add',         'badge' => ''],
                ['file' => 'bimbingan_guru.php',    'label' => 'Bimbingan Guru PKL',      'icon' => 'bi-person-workspace',     'badge' => ''],
                ['file' => 'template_laporan.php','label' => 'Template Laporan PKL',    'icon' => 'bi-file-earmark-richtext-fill', 'badge' => ''],
                ['file' => 'kotak_saran.php',     'label' => 'Kotak Saran Siswa',       'icon' => 'bi-chat-heart-fill',      'badge' => $sb_cnt_saran > 0 ? (string)$sb_cnt_saran : ''],
                ['file' => '../dashboard/pra_arkas/index.php', 'label' => 'Pra-ARKAS (Anggaran)', 'icon' => 'bi-calculator-fill', 'badge' => ''],
                ['file' => '../dashboard/pengumuman_kegiatan.php', 'label' => 'Pengumuman Kegiatan', 'icon' => 'bi-megaphone-fill', 'badge' => ''],
            ],
        ],
        'laporan_pkl' => [
            'label' => 'Laporan PKL',
            'icon'  => 'bi-clipboard2-data-fill',
            'items' => [
                ['file' => 'laporan_kehadiran_pkl.php', 'label' => 'Resume Kehadiran (GPS & Selfie)', 'icon' => 'bi-geo-alt-fill',     'badge' => $sb_cnt_absen_today > 0 ? (string)$sb_cnt_absen_today : ''],
                ['file' => 'laporan_jurnal_pkl.php',    'label' => 'Resume Jurnal, Foto & Laporan',   'icon' => 'bi-journal-richtext', 'badge' => $sb_cnt_lap_pkl > 0 ? (string)$sb_cnt_lap_pkl : ''],
            ],
        ],
        'bkk' => [
            'label' => 'Bursa Kerja Khusus (BKK)',
            'icon'  => 'bi-megaphone-fill',
            'items' => [
                ['file' => 'bkk.php?tab=lowongan',   'label' => 'Pendataan Lowongan',  'icon' => 'bi-briefcase-fill',       'badge' => $sb_cnt_low > 0 ? (string)$sb_cnt_low : ''],
                ['file' => 'bkk.php?tab=rekrutmen',  'label' => 'Informasi Rekrutmen', 'icon' => 'bi-calendar-event-fill',  'badge' => ''],
                ['file' => 'bkk.php?tab=pencari',    'label' => 'Data Pencari Kerja',  'icon' => 'bi-person-badge-fill',    'badge' => $sb_cnt_pencari > 0 ? (string)$sb_cnt_pencari : ''],
                ['file' => 'bkk.php?tab=penempatan', 'label' => 'Penempatan Lulusan',  'icon' => 'bi-award-fill',           'badge' => ''],
            ],
        ],
        'tracer' => [
            'label' => 'Tracer Study',
            'icon'  => 'bi-mortarboard-fill',
            'items' => [
                ['file' => 'tracer_study.php?tab=alumni',      'label' => 'Pendataan Alumni',     'icon' => 'bi-people-fill',          'badge' => $sb_cnt_alumni > 0 ? (string)$sb_cnt_alumni : ''],
                ['file' => 'tracer_study.php?tab=kuesioner',   'label' => 'Kuesioner Lulusan',    'icon' => 'bi-clipboard2-check-fill','badge' => ''],
                ['file' => 'tracer_study.php?tab=masa_tunggu', 'label' => 'Masa Tunggu Kerja',    'icon' => 'bi-hourglass-split',      'badge' => ''],
                ['file' => 'tracer_study.php?tab=bekerja',     'label' => 'Data Alumni Bekerja',  'icon' => 'bi-building-check',       'badge' => ''],
                ['file' => 'tracer_study.php?tab=umpan_balik', 'label' => 'Umpan Balik Lulusan',  'icon' => 'bi-chat-quote-fill',      'badge' => ''],
            ],
        ],
        'laporan' => [
            'label' => 'Data & Laporan',
            'icon'  => 'bi-file-earmark-bar-graph-fill',
            'items' => [
                ['file' => 'import_pkl.php',        'label' => 'Import Data PKL',    'icon' => 'bi-file-earmark-arrow-up-fill',  'badge' => ''],
                ['file' => 'contoh_import_pkl.php', 'label' => 'Template Excel PKL', 'icon' => 'bi-file-earmark-spreadsheet-fill','badge' => ''],
                ['file' => 'export_excel.php',      'label' => 'Export Excel PKL',   'icon' => 'bi-file-earmark-excel-fill',     'badge' => ''],
            ],
        ],
    ];

    if ($has_multi_roles || $is_admin) {
        $navItems = [];
        if ($has_multi_roles) {
            $navItems[] = ['file' => '../pilih_role.php', 'label' => 'Ganti Role Aktif', 'icon' => 'bi-arrow-left-right', 'badge' => ''];
        }
        if ($is_admin) {
            $navItems[] = ['file' => '../dashboard/admin.php', 'label' => 'Dashboard Admin', 'icon' => 'bi-shield-lock-fill', 'badge' => ''];
        }
        $menu_groups['role'] = [
            'label' => 'Navigasi Role',
            'icon'  => 'bi-compass-fill',
            'items' => $navItems,
        ];
    }
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= hubin_h($pageTitle) ?> — Portal Hubin Pancawaluya 5.0</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --pw-forest: #043326;
            --pw-emerald: #065f46;
            --pw-teal: #0f766e;
            --i5-cyan: #0284c7;
            --pw-gold: #f59e0b;
            --pw-bg: #f3f6f4;
            --pw-surface: #ffffff;
            --pw-ink: #0f172a;
            --pw-muted: #64748b;
            --pw-border: #e2e8e4;
            --sb-width: 242px;
            --sb-mini: 72px;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif;
            background:
                radial-gradient(circle at 0% 0%, rgba(16, 185, 129, 0.08), transparent 34%),
                radial-gradient(circle at 100% 0%, rgba(2, 132, 199, 0.09), transparent 36%),
                var(--pw-bg);
            color: var(--pw-ink);
            margin: 0;
            min-height: 100vh;
            overflow-x: hidden;
        }
        .pw-ribbon {
            position: fixed;
            top: 0; left: 0; right: 0;
            height: 4px;
            background: linear-gradient(90deg, #065f46 0%, #10b981 30%, #f59e0b 60%, #0284c7 100%);
            z-index: 1060;
        }

        /* Dynamic Sidebar */
        .hubin-sidebar {
            position: fixed;
            top: 4px;
            left: 0;
            bottom: 0;
            width: var(--sb-width);
            background: linear-gradient(180deg, #04281f 0%, #063f32 52%, #083344 100%);
            color: #e2e8f0;
            display: flex;
            flex-direction: column;
            z-index: 1050;
            transition: width 0.24s cubic-bezier(.4,0,.2,1), transform 0.24s cubic-bezier(.4,0,.2,1);
            box-shadow: 6px 0 28px rgba(4, 40, 31, 0.16);
            overflow: hidden;
        }
        .hubin-sb-brand {
            padding: 16px 15px 13px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.09);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            min-height: 66px;
        }
        .hubin-sb-brand-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .hubin-sb-logos {
            display: flex;
            align-items: center;
            gap: 5px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.16);
            padding: 5px 7px;
            border-radius: 12px;
            flex-shrink: 0;
        }
        .hubin-sb-logos img { height: 24px; width: auto; object-fit: contain; }
        .hubin-sb-title { font-weight: 800; font-size: 0.95rem; color: #fff; line-height: 1.15; }
        .hubin-sb-sub { font-size: 0.65rem; font-weight: 700; color: #fcd34d; letter-spacing: 0.06em; text-transform: uppercase; }

        /* Search box di sidebar */
        .hubin-sb-search {
            padding: 10px 12px 4px;
        }
        .hubin-sb-search-input {
            width: 100%;
            background: rgba(255, 255, 255, 0.09);
            border: 1px solid rgba(255, 255, 255, 0.16);
            color: #fff;
            border-radius: 10px;
            padding: 6px 10px 6px 30px;
            font-size: 0.8rem;
            outline: none;
            transition: background 0.16s ease, border-color 0.16s ease;
        }
        .hubin-sb-search-input::placeholder { color: rgba(226, 232, 240, 0.58); }
        .hubin-sb-search-input:focus {
            background: rgba(255, 255, 255, 0.15);
            border-color: rgba(110, 231, 183, 0.55);
        }
        .hubin-sb-search-wrap { position: relative; }
        .hubin-sb-search-wrap i {
            position: absolute;
            left: 10px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(226, 232, 240, 0.6);
            font-size: 0.8rem;
            pointer-events: none;
        }

        .hubin-sb-nav { flex: 1 1 auto; overflow-y: auto; padding: 8px 10px 16px; }
        .hubin-sb-nav::-webkit-scrollbar { width: 5px; }
        .hubin-sb-nav::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.18); border-radius: 8px; }

        /* Accordion Group Button */
        .hubin-sb-acc-btn {
            width: 100%;
            background: transparent;
            border: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 9px 10px 6px;
            margin-top: 6px;
            color: rgba(203, 213, 225, 0.68);
            font-size: 0.69rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.07em;
            cursor: pointer;
            border-radius: 8px;
            transition: color 0.15s ease, background 0.15s ease;
        }
        .hubin-sb-acc-btn:hover {
            color: #fff;
            background: rgba(255, 255, 255, 0.06);
        }
        .hubin-sb-acc-chevron {
            font-size: 0.72rem;
            transition: transform 0.2s ease;
        }
        .hubin-sb-group-wrap.is-closed .hubin-sb-acc-chevron {
            transform: rotate(-90deg);
        }
        .hubin-sb-group-items {
            overflow: hidden;
            transition: max-height 0.22s ease, opacity 0.18s ease;
            max-height: 500px;
            opacity: 1;
        }
        .hubin-sb-group-wrap.is-closed .hubin-sb-group-items {
            max-height: 0;
            opacity: 0;
        }

        .hubin-sb-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 11px;
            border-radius: 11px;
            color: rgba(241, 245, 249, 0.86);
            text-decoration: none;
            font-size: 0.86rem;
            font-weight: 600;
            margin-bottom: 3px;
            transition: all 0.16s ease;
            white-space: nowrap;
        }
        .hubin-sb-link i { font-size: 1.05rem; width: 22px; text-align: center; color: #6ee7b7; flex-shrink: 0; }
        .hubin-sb-link:hover { background: rgba(255, 255, 255, 0.1); color: #fff; transform: translateX(2px); }
        .hubin-sb-link.active {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.3), rgba(2, 132, 199, 0.3));
            border: 1px solid rgba(110, 231, 183, 0.38);
            color: #fff;
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.18);
        }
        .hubin-sb-link.active i { color: #fbbf24; }
        .hubin-sb-badge {
            margin-left: auto;
            font-size: 0.68rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            color: #fde68a;
        }
        .hubin-sb-footer { padding: 12px; border-top: 1px solid rgba(255, 255, 255, 0.1); background: rgba(0, 0, 0, 0.16); }

        .hubin-main {
            margin-left: var(--sb-width);
            padding-top: 4px;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            transition: margin-left 0.24s cubic-bezier(.4,0,.2,1);
        }

        /* Desktop Mini-Rail Mode (Sidebar Dinamis) */
        @media (min-width: 992px) {
            body.sb-mini .hubin-sidebar { width: var(--sb-mini); }
            body.sb-mini .hubin-main { margin-left: var(--sb-mini); }
            body.sb-mini .hubin-sb-brand { justify-content: center; padding: 14px 8px; }
            body.sb-mini .hubin-sb-brand-text,
            body.sb-mini .hubin-sb-search,
            body.sb-mini .hubin-sb-acc-btn,
            body.sb-mini .hubin-sb-link-text,
            body.sb-mini .hubin-sb-badge,
            body.sb-mini .hubin-sb-user-info { display: none !important; }
            body.sb-mini .hubin-sb-logos img:nth-child(2) { display: none; }
            body.sb-mini .hubin-sb-group-wrap.is-closed .hubin-sb-group-items {
                max-height: 500px;
                opacity: 1;
            }
            body.sb-mini .hubin-sb-link {
                justify-content: center;
                padding: 10px 0;
            }
            body.sb-mini .hubin-sb-link:hover { transform: none; }
            body.sb-mini .hubin-sb-footer > div { justify-content: center !important; }
        }

        .hubin-topbar {
            position: sticky;
            top: 4px;
            z-index: 1030;
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--pw-border);
            padding: 10px 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .hubin-content {
            padding: 16px 18px 32px;
            max-width: 100%;
            width: 100%;
            margin: 0;
            flex: 1;
        }
        .hubin-hero {
            position: relative;
            overflow: hidden;
            background: linear-gradient(125deg, #042f24 0%, #065f46 42%, #0e7490 78%, #0369a1 100%);
            color: #fff;
            border-radius: 22px;
            padding: 24px 28px;
            margin-bottom: 22px;
            box-shadow: 0 18px 38px -14px rgba(4, 47, 36, 0.32);
            border: 1px solid rgba(255, 255, 255, 0.14);
        }
        .hubin-hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image:
                radial-gradient(circle at 86% 18%, rgba(251, 191, 36, 0.26), transparent 34%),
                radial-gradient(circle at 15% 88%, rgba(56, 189, 248, 0.24), transparent 36%),
                linear-gradient(rgba(255,255,255,0.04) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,0.04) 1px, transparent 1px);
            background-size: auto, auto, 28px 28px, 28px 28px;
            pointer-events: none;
        }
        .hubin-hero-inner { position: relative; z-index: 1; }
        .pw-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 4px 12px;
            border-radius: 999px;
            background: rgba(251, 191, 36, 0.18);
            border: 1px solid rgba(251, 191, 36, 0.45);
            color: #fde68a;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        .pillar-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: #f0fdfa;
            font-size: 0.73rem;
            font-weight: 600;
        }
        .pillar-chip.i5 {
            background: rgba(56, 189, 248, 0.18);
            border-color: rgba(125, 211, 252, 0.35);
            color: #e0f2fe;
        }
        .btn-pw-gold {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: #fff;
            border: 0;
            box-shadow: 0 8px 18px rgba(217, 119, 6, 0.28);
        }
        .btn-pw-gold:hover { background: linear-gradient(135deg, #d97706, #b45309); color: #fff; }
        .hubin-kpi {
            background: var(--pw-surface);
            border: 1px solid var(--pw-border);
            border-top: 3px solid var(--pw-emerald);
            border-radius: 18px;
            padding: 18px 20px;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            text-decoration: none;
            color: inherit;
            box-shadow: 0 8px 22px rgba(6, 78, 59, 0.045);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .hubin-kpi:hover { transform: translateY(-3px); box-shadow: 0 14px 28px rgba(6, 78, 59, 0.1); color: inherit; }
        .hubin-kpi.kpi-cyan { border-top-color: #0284c7; }
        .hubin-kpi.kpi-gold { border-top-color: #f59e0b; }
        .hubin-kpi.kpi-teal { border-top-color: #0d9488; }
        .hubin-kpi-ico { width: 48px; height: 48px; border-radius: 14px; display: grid; place-items: center; font-size: 1.3rem; flex-shrink: 0; }
        .hubin-card, .hubin-panel, .hubin-content .card {
            background: var(--pw-surface);
            border: 1px solid var(--pw-border);
            border-radius: 18px;
            box-shadow: 0 8px 24px rgba(6, 78, 59, 0.045);
            overflow: hidden;
        }
        .hubin-card-head, .hubin-panel-head {
            padding: 15px 20px;
            background: #fafbf9;
            border-bottom: 1px solid #eaefe9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .hubin-panel-head h5 { margin: 0; font-size: 0.96rem; font-weight: 800; color: var(--pw-forest); }
        .hubin-table thead th, .hubin-content .table thead th {
            background: #f4f8f6;
            color: #475569;
            font-size: 0.74rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: 11px 13px;
        }
        .hubin-table tbody td { padding: 12px 14px; border-color: #eef3ef; vertical-align: middle; }
        .sb-overlay { display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); z-index: 1045; }
        @media (max-width: 991.98px) {
            .hubin-sidebar { transform: translateX(-100%); width: var(--sb-width); }
            .hubin-main { margin-left: 0; }
            body.sb-mobile-open .hubin-sidebar { transform: translateX(0); }
            body.sb-mobile-open .sb-overlay { display: block; }
        }
        @media print {
            .pw-ribbon, .hubin-sidebar, .hubin-topbar, .sb-overlay, footer.hubin-footer { display: none !important; }
            .hubin-main { margin-left: 0 !important; padding-top: 0 !important; }
        }
    </style>
    <?= $extraHead ?>
</head>
<body>
<script>
// Pulihkan mode mini-rail sebelum render agar tidak berkedip
if (window.innerWidth >= 992 && localStorage.getItem('hubin_sb_mini') === '1') {
    document.body.classList.add('sb-mini');
}
</script>
<div class="pw-ribbon"></div>
<div class="sb-overlay" id="sbOverlay" onclick="closeMobileSidebar()"></div>

<aside class="hubin-sidebar" id="hubinSidebar">
    <div class="hubin-sb-brand">
        <div class="hubin-sb-brand-left">
            <div class="hubin-sb-logos">
                <?php if ($has_logo_jabar): ?><img src="../assets/jabar.png" alt="Jabar"><?php endif; ?>
                <?php if ($has_logo_smk): ?><img src="../assets/logo.png" alt="SMKN 1 Cikampek"><?php endif; ?>
                <?php if (!$has_logo_jabar && !$has_logo_smk): ?><i class="bi bi-briefcase-fill text-warning fs-5"></i><?php endif; ?>
            </div>
            <div class="hubin-sb-brand-text min-w-0">
                <div class="hubin-sb-title text-truncate">Portal Hubin</div>
                <div class="hubin-sb-sub">Pancawaluya &bull; 5.0</div>
            </div>
        </div>
    </div>

    <!-- Pencarian Cepat Menu Sidebar -->
    <div class="hubin-sb-search">
        <div class="hubin-sb-search-wrap">
            <i class="bi bi-search"></i>
            <input type="search" id="hubinSbSearch" class="hubin-sb-search-input" placeholder="Cari menu Hubin..." oninput="filterHubinSidebar(this.value)">
        </div>
    </div>

    <nav class="hubin-sb-nav" id="hubinSbNav">
        <a href="index.php" class="hubin-sb-link<?= $activeFile === 'index.php' ? ' active' : '' ?>" title="Dashboard Hubin">
            <i class="bi bi-grid-1x2-fill"></i>
            <span class="hubin-sb-link-text">Dashboard Hubin</span>
        </a>

        <?php foreach ($menu_groups as $gKey => $grp):
            $hasActiveChild = false;
            foreach ($grp['items'] as $it) {
                if ($it['file'] === $activeFile) {
                    $hasActiveChild = true;
                    break;
                }
            }
        ?>
        <div class="hubin-sb-group-wrap" data-group-key="<?= hubin_h($gKey) ?>" data-has-active="<?= $hasActiveChild ? '1' : '0' ?>">
            <button type="button" class="hubin-sb-acc-btn" onclick="toggleHubinGroup('<?= hubin_h($gKey) ?>')">
                <span><?= hubin_h($grp['label']) ?></span>
                <i class="bi bi-chevron-down hubin-sb-acc-chevron"></i>
            </button>
            <div class="hubin-sb-group-items">
                <?php foreach ($grp['items'] as $it):
                    $isAct = ($it['file'] === $activeFile);
                ?>
                <a href="<?= hubin_h($it['file']) ?>"
                   class="hubin-sb-link<?= $isAct ? ' active' : '' ?>"
                   data-sb-label="<?= hubin_h(strtolower($it['label'])) ?>"
                   title="<?= hubin_h($it['label']) ?>">
                    <i class="bi <?= hubin_h($it['icon']) ?>"></i>
                    <span class="hubin-sb-link-text"><?= hubin_h($it['label']) ?></span>
                    <?php if ($it['badge'] !== ''): ?>
                        <span class="hubin-sb-badge"><?= hubin_h($it['badge']) ?></span>
                    <?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </nav>

    <div class="hubin-sb-footer">
        <div class="d-flex align-items-center justify-content-between gap-2">
            <div class="hubin-sb-user-info min-w-0">
                <div class="small fw-bold text-white text-truncate"><?= hubin_h($nama_user) ?></div>
                <div style="font-size:0.7rem; color:#94a3b8;">Role: Hubin (PKL / DUDI)</div>
            </div>
            <a href="../logout.php" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-1" title="Logout">
                <i class="bi bi-box-arrow-right"></i>
            </a>
        </div>
    </div>
</aside>

<div class="hubin-main">
    <header class="hubin-topbar">
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-light border btn-sm rounded-3 px-2 py-1" id="btnToggleHubinSb" onclick="toggleHubinSidebar()" title="Perkecil / Perbesar Sidebar">
                <i class="bi bi-layout-sidebar-inset fs-5" id="icoToggleHubinSb"></i>
            </button>
            <div>
                <div class="fw-bold lh-sm" style="font-size:0.95rem;"><?= hubin_h($pageTitle) ?></div>
                <div class="text-muted" style="font-size:0.73rem;">SMKN 1 Cikampek &bull; <?= hubin_tgl_indo($today) ?></div>
            </div>
        </div>
        <?php
            global $conn;
            if (isset($conn) && $conn) {
                require_once __DIR__ . '/../includes/pengumuman_kegiatan_db.php';
                echo pengumuman_kegiatan_render_topbar_widget($conn, 'hubin', '../dashboard/pengumuman_kegiatan.php');
            }
        ?>
        <div class="d-flex align-items-center gap-2">
            <span class="badge rounded-pill d-none d-md-inline-flex align-items-center gap-1 px-3 py-2" style="background:#e0f2fe; color:#0369a1; border:1px solid #bae6fd;">
                <i class="bi bi-cpu-fill"></i> Era Industri 5.0
            </span>
            <?php if ($has_multi_roles): ?>
                <a href="../pilih_role.php" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold">
                    <i class="bi bi-arrow-left-right me-1"></i>Ganti Role
                </a>
            <?php endif; ?>
        </div>
    </header>

    <main class="hubin-content">
    <?php
}

function hubin_render_layout_end(string $extraScripts = ''): void
{
    ?>
    </main>

    <footer class="hubin-footer bg-white border-top text-center text-muted small py-3 px-3">
        &copy; <?= date('Y') ?> Portal Hubin SMKN 1 Cikampek &bull; Gapura Pancawaluya Jawa Barat &times; Era Industri 5.0
    </footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleHubinSidebar() {
    if (window.innerWidth < 992) {
        document.body.classList.toggle('sb-mobile-open');
    } else {
        const isMini = document.body.classList.toggle('sb-mini');
        try { localStorage.setItem('hubin_sb_mini', isMini ? '1' : '0'); } catch (e) {}
    }
}
function closeMobileSidebar() {
    document.body.classList.remove('sb-mobile-open');
}

function getStoredGroups() {
    try { return JSON.parse(localStorage.getItem('hubin_sb_groups') || '{}'); } catch (e) { return {}; }
}
function saveStoredGroups(obj) {
    try { localStorage.setItem('hubin_sb_groups', JSON.stringify(obj)); } catch (e) {}
}

function toggleHubinGroup(key) {
    const wrap = document.querySelector('.hubin-sb-group-wrap[data-group-key="' + key + '"]');
    if (!wrap) return;
    const closed = wrap.classList.toggle('is-closed');
    const st = getStoredGroups();
    st[key] = closed ? 0 : 1;
    saveStoredGroups(st);
}

function filterHubinSidebar(q) {
    const term = String(q || '').trim().toLowerCase();
    document.querySelectorAll('#hubinSbNav .hubin-sb-group-wrap').forEach(function (wrap) {
        let visibleInGroup = 0;
        wrap.querySelectorAll('.hubin-sb-link').forEach(function (a) {
            const lbl = a.getAttribute('data-sb-label') || a.textContent.toLowerCase();
            const match = (!term || lbl.includes(term));
            a.style.display = match ? '' : 'none';
            if (match) visibleInGroup++;
        });
        if (term) {
            wrap.style.display = visibleInGroup > 0 ? '' : 'none';
            if (visibleInGroup > 0) wrap.classList.remove('is-closed');
        } else {
            wrap.style.display = '';
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    const st = getStoredGroups();
    document.querySelectorAll('#hubinSbNav .hubin-sb-group-wrap').forEach(function (wrap) {
        const key = wrap.getAttribute('data-group-key');
        const hasActive = wrap.getAttribute('data-has-active') === '1';
        if (!hasActive && st[key] === 0) {
            wrap.classList.add('is-closed');
        }
    });
});
</script>
<?= $extraScripts ?>
</body>
</html>
    <?php
}
