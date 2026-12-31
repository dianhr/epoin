<?php
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
include 'config/koneksi.php';

// ================= SECURITY HEADERS =================
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// ================= RATE LIMITING =================
$max_attempts = 5;
$lockout_time = 900; // 15 minutes
$error = null;
$is_locked_out = false;

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['last_attempt'] = time();
}

if ($_SESSION['login_attempts'] >= $max_attempts) {
    if (time() - $_SESSION['last_attempt'] < $lockout_time) {
        $remaining_time = $lockout_time - (time() - $_SESSION['last_attempt']);
        $error = "Terlalu banyak percobaan login. Coba lagi dalam " . ceil($remaining_time / 60) . " menit.";
        $is_locked_out = true;
    } else {
        $_SESSION['login_attempts'] = 0;
    }
}

// ================= CSRF PROTECTION =================
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ================= FUNCTION BUAT CAPTCHA =================
function generateCaptcha() {
    $a   = random_int(1, 9);
    $b   = random_int(1, 9);
    $ops = ['+', '-'];
    $op  = $ops[random_int(0, count($ops)-1)];

    if ($op === '-' && $b > $a) {
        [$a, $b] = [$b, $a];
    }
    $ans = ($op === '+') ? ($a + $b) : ($a - $b);

    $_SESSION['captcha_question'] = "$a $op $b = ";
    $_SESSION['captcha_answer']   = $ans;
}

// ================= CAPTCHA AJAX REQUEST =================
if (isset($_GET['refresh_captcha'])) {
    generateCaptcha();
    header('Content-Type: application/json');
    echo json_encode(["question" => $_SESSION['captcha_question']]);
    exit;
}

// ================= LOGIN PROSES =================
// generate captcha awal jika belum ada
if (!isset($_SESSION['captcha_question'])) {
    generateCaptcha();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$is_locked_out) {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? trim($_POST['password']) : '';
    $captcha  = isset($_POST['captcha']) ? trim($_POST['captcha']) : '';
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';

    // Validate CSRF token
    if (!validateCSRFToken($csrf_token)) {
        $error = "Token keamanan tidak valid.";
        generateCaptcha();
    } elseif (!empty($username) && !empty($password) && !empty($captcha)) {
        // cek captcha dulu
        if ((int)$captcha !== (int)$_SESSION['captcha_answer']) {
            $error = "Captcha salah.";
            $_SESSION['login_attempts']++;
            $_SESSION['last_attempt'] = time();
            generateCaptcha(); // ganti soal otomatis
        } else {
            $stmt = $conn->prepare("SELECT * FROM tb_user WHERE username = ?");
            if ($stmt) {
                $stmt->bind_param("s", $username);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($user = $result->fetch_assoc()) {
                    // --- PERBAIKAN: Gunakan password_verify untuk mencocokkan hash ---
                    if (password_verify($password, $user['password'])) {
                        // Multi-role support: baca role utama (tb_user.level) + role tambahan (tb_user_roles)
                        $user_level = strtolower(trim((string)$user['level']));
                        $normalized_levels = $user_level !== '' ? [$user_level] : [];
                        if ($stUR = @$conn->prepare("SELECT nama_role FROM tb_user_roles WHERE id_user = ? ORDER BY id ASC")) {
                            $uidLogin = (int)$user['id_user'];
                            $stUR->bind_param("i", $uidLogin);
                            if ($stUR->execute()) {
                                $resUR = $stUR->get_result();
                                while ($rur = $resUR->fetch_assoc()) {
                                    $rn = strtolower(trim((string)$rur['nama_role']));
                                    if ($rn !== '' && !in_array($rn, $normalized_levels, true)) {
                                        $normalized_levels[] = $rn;
                                    }
                                }
                            }
                            $stUR->close();
                        }
                        if ($user_level === '' && !empty($normalized_levels)) {
                            $user_level = $normalized_levels[0];
                        }
                        $_SESSION['level'] = $user_level;
                        $_SESSION['roles'] = $normalized_levels;

                        $siswa = null;
                        if (array_intersect($normalized_levels, ['siswa', 'km'])) {
                            $idSiswa = (int)($user['id_siswa'] ?? 0);
                            if ($idSiswa > 0) {
                                $stmtSiswa = $conn->prepare("SELECT id_siswa, nama_siswa, nis, id_kelas FROM tb_siswa WHERE id_siswa = ?");
                                if ($stmtSiswa) {
                                    $stmtSiswa->bind_param("i", $idSiswa);
                                    $stmtSiswa->execute();
                                    $siswa = $stmtSiswa->get_result()->fetch_assoc();
                                    $stmtSiswa->close();
                                } else {
                                    $error = "Kesalahan sistem. Coba lagi nanti.";
                                }
                            }
                            if (!$siswa && $error === null) {
                                $error = "Akun siswa belum terhubung dengan data siswa.";
                            }
                        }

                        if ($error === null) {
                            session_regenerate_id(true);
                            unset($_SESSION['login_siswa'], $_SESSION['student_login_verified'], $_SESSION['siswa_id'], $_SESSION['nama_siswa'], $_SESSION['nis'], $_SESSION['login_time']);

                            $_SESSION['id_user']  = $user['id_user'];
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['nama_user'] = $user['nama_user'];
                            $_SESSION['id_siswa'] = $user['id_siswa'];
                            $_SESSION['id_guru'] = $user['id_guru'];
                            $_SESSION['id_kelas'] = $user['id_kelas'];
                            // Jangan timpa $_SESSION['level'] dengan array, biarkan sebagai string

                            if ($siswa) {
                                $_SESSION['login_siswa'] = true;
                                $_SESSION['student_login_verified'] = true;
                                $_SESSION['siswa_id'] = $siswa['id_siswa'];
                                $_SESSION['nama_siswa'] = $siswa['nama_siswa'];
                                $_SESSION['nis'] = $siswa['nis'];
                                $_SESSION['id_kelas'] = $siswa['id_kelas'];
                                $_SESSION['login_time'] = time();
                            }

                            $_SESSION['login_attempts'] = 0;

                            // Catat user langsung sebagai online saat login berhasil
                            if (is_file(__DIR__ . '/includes/online_users.php')) {
                                require_once __DIR__ . '/includes/online_users.php';
                                if (function_exists('epoin_touch_online_user')) {
                                    epoin_touch_online_user($conn, true);
                                }
                            }

                            // Jika user memiliki lebih dari 1 role aktif, arahkan ke halaman pilih role
                            if (count($normalized_levels) > 1) {
                                header("Location: pilih_role.php");
                                exit;
                            }

                            $redirect_map = [
                                'admin' => 'dashboard/admin.php',
                                'kajur' => 'dashboard/kajur/index.php',
                                'piket' => 'dashboard/piket.php',
                                'km' => 'pages/osis/dashboard.php',
                                'siswa' => 'pages/osis/dashboard.php',
                                'guru' => 'guru/index.php',
                                'walas' => 'guru/index.php',
                                'bk' => 'dashboard/bp/index.php',
                                'kesiswaan' => 'dashboard/kesiswaan/index.php',
                                'wakasek_kesiswaan' => 'dashboard/kesiswaan/index.php',
                                'wakasek kesiswaan' => 'dashboard/kesiswaan/index.php',
                                'waka_kesiswaan' => 'dashboard/kesiswaan/index.php',
                                'kurikulum' => 'dashboard/kurikulum/index.php',
                                'wakasek_kurikulum' => 'dashboard/kurikulum/index.php',
                                'wakasek kurikulum' => 'dashboard/kurikulum/index.php',
                                'waka_kurikulum' => 'dashboard/kurikulum/index.php',
                                'sarpras' => 'dashboard/sarpras/index.php',
                                'wakasek_sarpras' => 'dashboard/sarpras/index.php',
                                'wakasek sarpras' => 'dashboard/sarpras/index.php',
                                'waka_sarpras' => 'dashboard/sarpras/index.php',
                                'operator_arkas' => 'dashboard/pra_arkas/index.php',
                                'bendahara' => 'dashboard/pra_arkas/index.php',
                                'hubin' => 'hubin/index.php',
                                'media' => 'dashboard/media/index.php',
                                'sdm' => 'dashboard/sdm/index.php',
                                'wakasek_sdm' => 'dashboard/sdm/index.php',
                                'wakasek sdm' => 'dashboard/sdm/index.php',
                                'waka_sdm' => 'dashboard/sdm/index.php',
                                'staf_sdm' => 'dashboard/sdm/index.php',
                                'staff_sdm' => 'dashboard/sdm/index.php',
                                'admin_sdm' => 'dashboard/sdm/index.php',
                                'perpus' => 'perpus/index.php',
                                'pustakawan' => 'perpus/index.php',
                                'admin_perpus' => 'perpus/index.php',
                                'tu' => 'dashboard/tu/index.php',
                                'tata_usaha' => 'dashboard/tu/index.php',
                                'tata usaha' => 'dashboard/tu/index.php',
                                'petugas_tu' => 'dashboard/tu/index.php',
                                'staf_tu' => 'dashboard/tu/index.php',
                                'staff_tu' => 'dashboard/tu/index.php',
                                'admin_tu' => 'dashboard/tu/index.php',
                                'token tk' => 'dashboard/tu/index.php',
                                'token_tk' => 'dashboard/tu/index.php',
                                'tk' => 'dashboard/tu/index.php',
                                'tendik' => 'dashboard/tu/index.php',
                                'admin_osis' => 'pages/osis/admin_dashboard.php'
                            ];
                            $redirected = false;
                            foreach ($redirect_map as $role => $url) {
                                if (in_array($role, $normalized_levels)) {
                                    if ($role === 'admin' && $user['username'] === 'admin_osis') {
                                        header("Location: pages/osis/admin_dashboard.php");
                                    } else {
                                        header("Location: $url");
                                    }
                                    $redirected = true;
                                    exit;
                                }
                            }
                            if (!$redirected) {
                                $error = "Role '" . htmlspecialchars(implode(', ', $normalized_levels)) . "' tidak dikenali.";
                                unset($_SESSION['level'], $_SESSION['id_user'], $_SESSION['username'], $_SESSION['nama_user'], $_SESSION['id_siswa'], $_SESSION['id_guru'], $_SESSION['id_kelas']);
                                generateCaptcha();
                            }
                        }
                    } else {
                        $error = "Username atau password salah.";
                        $_SESSION['login_attempts']++;
                        $_SESSION['last_attempt'] = time();
                        generateCaptcha(); // ganti soal otomatis
                    }
                } else {
                    $error = "Username atau password salah.";
                    $_SESSION['login_attempts']++;
                    $_SESSION['last_attempt'] = time();
                    generateCaptcha(); // ganti soal otomatis
                }
                $stmt->close();
            } else {
                $error = "Kesalahan sistem. Coba lagi nanti.";
                generateCaptcha(); // ganti soal otomatis
            }
        }
    } else {
        $error = "Semua field harus diisi.";
        generateCaptcha(); // ganti soal otomatis
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login E-Poin &mdash; SMKN 1 Cikampek (Gapura Pancawaluya)</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.min.css">
  <style>
    :root {
        --pw-dark: #04332a;
        --pw-emerald: #065f46;
        --pw-teal: #0f766e;
        --pw-gold: #d97706;
        --pw-gold-light: #fbbf24;
        --pw-ivory: #f4f6f0;
    }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        min-height: 100vh;
        min-height: 100dvh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px 14px;
        font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
        background-color: var(--pw-ivory);
        background-image:
            radial-gradient(circle at 12% 18%, rgba(6, 95, 70, 0.08), transparent 42%),
            radial-gradient(circle at 88% 82%, rgba(217, 119, 6, 0.09), transparent 42%),
            url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='72' height='72' viewBox='0 0 64 64'%3E%3Cg fill='none' stroke='%23065f46' stroke-opacity='0.055' stroke-width='1.2'%3E%3Ccircle cx='32' cy='16' r='12'/%3E%3Ccircle cx='32' cy='48' r='12'/%3E%3Ccircle cx='16' cy='32' r='12'/%3E%3Ccircle cx='48' cy='32' r='12'/%3E%3C/g%3E%3C/svg%3E");
        color: #0f172a;
    }

    .pw-login-shell {
        width: 100%;
        max-width: 1000px;
        background: #fff;
        border-radius: 26px;
        overflow: hidden;
        box-shadow: 0 24px 60px rgba(4, 51, 42, 0.14);
        border: 1px solid #e4e8de;
        display: grid;
        grid-template-columns: 1.15fr 1fr;
        min-height: 570px;
    }

    /* Panel Kiri: Foto Sekolah + Nuansa Pancawaluya */
    .pw-visual {
        position: relative;
        background-color: var(--pw-dark);
        background-image: url('assets/login.jpeg');
        background-size: cover;
        background-position: center 42%;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding: 24px;
        color: #fff;
        overflow: hidden;
    }
    .pw-visual::before {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(
            180deg,
            rgba(4, 51, 42, 0.42) 0%,
            rgba(4, 51, 42, 0.06) 36%,
            rgba(4, 51, 42, 0.14) 58%,
            rgba(4, 51, 42, 0.92) 100%
        );
        z-index: 0;
    }
    .pw-visual > * {
        position: relative;
        z-index: 1;
    }
    .pw-badge-top {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        align-self: flex-start;
        background: rgba(4, 51, 42, 0.72);
        backdrop-filter: blur(8px);
        border: 1px solid rgba(251, 191, 36, 0.45);
        border-radius: 999px;
        padding: 5px 13px 5px 6px;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #fef3c7;
    }
    .pw-badge-top img {
        width: 24px;
        height: 24px;
        object-fit: contain;
        background: #fff;
        border-radius: 50%;
        padding: 2px;
    }
    .pw-visual-foot h2 {
        font-size: 1.45rem;
        font-weight: 800;
        margin: 0 0 4px 0;
        letter-spacing: -0.01em;
    }
    .pw-visual-foot p {
        font-size: 0.82rem;
        color: rgba(236, 253, 245, 0.88);
        margin: 0 0 12px 0;
        line-height: 1.45;
    }
    .pw-pillar-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }
    .pw-pillar-tag {
        font-size: 11px;
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(251, 191, 36, 0.35);
        color: #fef3c7;
        backdrop-filter: blur(4px);
    }

    /* Panel Kanan: Form Login Bersih */
    .pw-form-panel {
        padding: 34px 36px 28px;
        display: flex;
        flex-direction: column;
        justify-content: center;
        position: relative;
    }
    .pw-form-panel::before {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: linear-gradient(90deg, #f59e0b 0%, #fbbf24 35%, #10b981 75%, #0ea5e9 100%);
    }
    .pw-top-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 18px;
    }
    .pw-home-link {
        font-size: 12px;
        font-weight: 600;
        color: #065f46;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 11px;
        border-radius: 999px;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        transition: all .15s ease;
    }
    .pw-home-link:hover {
        background: #065f46;
        color: #fff;
        border-color: #065f46;
    }
    .login-title {
        font-size: 1.5rem;
        font-weight: 800;
        color: #04332a;
        margin: 0 0 4px 0;
        letter-spacing: -0.02em;
    }
    .login-sub {
        font-size: 0.84rem;
        color: #64748b;
        margin: 0 0 22px 0;
    }
    .field-group {
        margin-bottom: 14px;
    }
    .input-label {
        display: block;
        color: #334155;
        font-weight: 700;
        font-size: 0.78rem;
        margin-bottom: 5px;
    }
    .login-field {
        display: flex;
        align-items: center;
        gap: 9px;
        min-height: 46px;
        padding: 0 13px;
        border-radius: 12px;
        border: 1.5px solid #dce2d8;
        background: #f9faf7;
        transition: border-color .18s, background .18s, box-shadow .18s;
    }
    .login-field:focus-within {
        border-color: #059669;
        background: #fff;
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.15);
    }
    .login-field .field-icon {
        color: #059669;
        font-size: 1.05rem;
        flex-shrink: 0;
    }
    .pw-form-panel .form-control {
        color: #0f172a;
        background: transparent !important;
        border: 0;
        border-radius: 0;
        padding: 10px 0;
        font-size: 0.95rem;
        box-shadow: none !important;
        flex: 1;
        min-width: 0;
    }
    .pw-form-panel .form-control::placeholder {
        color: #94a3b8;
    }
    .toggle-btn {
        background: transparent;
        border: 0;
        color: #64748b;
        padding: 4px;
        font-size: 1.1rem;
        cursor: pointer;
        line-height: 1;
    }
    .toggle-btn:hover { color: #065f46; }
    .captcha-row {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .captcha-badge {
        flex-shrink: 0;
        padding: 10px 14px;
        border-radius: 12px;
        background: #fffbeb;
        border: 1.5px solid #fcd34d;
        color: #92400e;
        font-weight: 800;
        font-size: 0.98rem;
        letter-spacing: 0.5px;
        white-space: nowrap;
    }
    .btn-refresh-captcha {
        flex-shrink: 0;
        width: 46px;
        height: 46px;
        border-radius: 12px;
        border: 1.5px solid #dce2d8;
        background: #f9faf7;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        cursor: pointer;
        transition: all .18s;
    }
    .btn-refresh-captcha:hover {
        background: #ecfdf5;
        border-color: #6ee7b7;
        color: #065f46;
    }
    .btn-login-submit {
        min-height: 48px;
        border: 0;
        border-radius: 13px;
        font-size: 0.95rem;
        font-weight: 800;
        letter-spacing: 0.5px;
        background: linear-gradient(125deg, #04332a 0%, #065f46 55%, #0f766e 100%);
        color: #fff;
        box-shadow: 0 10px 22px rgba(6, 95, 70, 0.28);
        transition: transform .15s ease, box-shadow .18s ease, filter .18s ease;
    }
    .btn-login-submit:hover {
        filter: brightness(1.07);
        color: #fff;
        box-shadow: 0 12px 26px rgba(6, 95, 70, 0.36);
    }
    .btn-login-submit:active { transform: scale(0.985); }
    .login-alert {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
        border-radius: 12px;
        padding: 11px 13px;
        font-size: 0.85rem;
        font-weight: 600;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .pw-foot-note {
        margin-top: 20px;
        padding-top: 14px;
        border-top: 1px solid #eef0e8;
        text-align: center;
        font-size: 11.5px;
        color: #64748b;
    }

    @media (max-width: 899.98px) {
        body { padding: 12px; }
        .pw-login-shell {
            grid-template-columns: 1fr;
            max-width: 440px;
            min-height: auto;
            border-radius: 22px;
        }
        .pw-visual {
            min-height: 225px;
            background-position: center 44%;
            padding: 16px;
        }
        .pw-visual-foot h2 { font-size: 1.15rem; }
        .pw-visual-foot p { display: none; }
        .pw-form-panel { padding: 24px 22px 20px; }
    }
  </style>
</head>
<body>

<div class="pw-login-shell">
  <!-- Panel Visual Kiri -->
  <div class="pw-visual">
    <div class="pw-badge-top">
      <?php if (file_exists(__DIR__ . '/assets/jabar.png')): ?>
        <img src="assets/jabar.png" alt="Jawa Barat">
      <?php endif; ?>
      <?php if (file_exists(__DIR__ . '/assets/logo.png')): ?>
        <img src="assets/logo.png" alt="SMKN 1 Cikampek">
      <?php endif; ?>
      <span>Gapura Pancawaluya &bull; Jabar</span>
    </div>

    <div class="pw-visual-foot">
      <h2>Wilujeng Sumping</h2>
      <p>Sistem Informasi Akademik, Poin Karakter, dan Layanan Digital <strong>SMK Negeri 1 Cikampek</strong>.</p>
      <div class="pw-pillar-tags">
        <span class="pw-pillar-tag">Cageur</span>
        <span class="pw-pillar-tag">Bageur</span>
        <span class="pw-pillar-tag">Bener</span>
        <span class="pw-pillar-tag">Pinter</span>
        <span class="pw-pillar-tag">Singer</span>
      </div>
    </div>
  </div>

  <!-- Panel Form Kanan -->
  <div class="pw-form-panel">
    <div class="pw-top-row">
      <span class="badge rounded-pill" style="background:#fffbeb; color:#92400e; border:1px solid #fde68a; font-size:11px; padding:6px 11px;">
        <i class="bi bi-shield-lock-fill me-1"></i>Portal Resmi Sekolah
      </span>
      <a href="index.php" class="pw-home-link">
        <i class="bi bi-arrow-left"></i> Beranda
      </a>
    </div>

    <h1 class="login-title">Masuk E-Poin</h1>
    <p class="login-sub">Silakan masuk menggunakan akun Guru, Siswa, TU, atau Admin.</p>

    <?php if ($error): ?>
      <div class="login-alert" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span><?php echo htmlspecialchars($error); ?></span>
      </div>
      <script>
        fetch("login.php?refresh_captcha=1")
          .then(res => res.json())
          .then(data => {
              document.getElementById("captcha-text").textContent = data.question;
          });
      </script>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">

      <div class="field-group">
        <label for="usernameInput" class="input-label">Username</label>
        <div class="login-field">
          <i class="bi bi-person-fill field-icon"></i>
          <input type="text" name="username" id="usernameInput" class="form-control" placeholder="Username / NIS / NIP" autocomplete="username" autocapitalize="none" required autofocus>
        </div>
      </div>

      <div class="field-group">
        <label for="passwordInput" class="input-label">Password</label>
        <div class="login-field">
          <i class="bi bi-lock-fill field-icon"></i>
          <input type="password" name="password" id="passwordInput" class="form-control" placeholder="Masukkan password" autocomplete="current-password" required>
          <button type="button" class="toggle-btn" id="togglePasswordBtn" aria-label="Tampilkan atau sembunyikan password">
            <i class="bi bi-eye-slash" id="togglePassword"></i>
          </button>
        </div>
      </div>

      <div class="field-group mb-4">
        <label for="captchaInput" class="input-label">Verifikasi Captcha</label>
        <div class="captcha-row">
          <span id="captcha-text" class="captcha-badge">
            <?php echo $_SESSION['captcha_question']; ?>
          </span>
          <div class="login-field flex-grow-1">
            <input type="number" id="captchaInput" name="captcha" inputmode="numeric" class="form-control" placeholder="Hasil" required>
          </div>
          <button type="button" id="refreshCaptcha" class="btn-refresh-captcha" title="Ganti Captcha" aria-label="Ganti Captcha">
            <i class="bi bi-arrow-clockwise"></i>
          </button>
        </div>
      </div>

      <button type="submit" class="btn btn-login-submit w-100">
        <i class="bi bi-box-arrow-in-right me-1"></i> MASUK KE PORTAL
      </button>
    </form>

    <div class="pw-foot-note">
      &copy; <?php echo date('Y'); ?> <strong>SMKN 1 Cikampek</strong> &bull; Gapura Pancawaluya Jawa Barat
    </div>
  </div>
</div>

<script>
document.getElementById("refreshCaptcha").addEventListener("click", function() {
    fetch("login.php?refresh_captcha=1")
      .then(res => res.json())
      .then(data => {
          document.getElementById("captcha-text").textContent = data.question;
      });
});

document.getElementById("togglePasswordBtn").addEventListener("click", function() {
    const passwordInput = document.getElementById("passwordInput");
    const toggleIcon = document.getElementById("togglePassword");
    if (passwordInput.type === "password") {
        passwordInput.type = "text";
        toggleIcon.classList.remove("bi-eye-slash");
        toggleIcon.classList.add("bi-eye");
    } else {
        passwordInput.type = "password";
        toggleIcon.classList.remove("bi-eye");
        toggleIcon.classList.add("bi-eye-slash");
    }
});
</script>
</body>
</html>