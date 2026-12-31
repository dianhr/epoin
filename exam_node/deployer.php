<?php
/**
 * Hybrid Exam Node Deployer:
 * 1. Generator Paket Worker (.zip) siap-ekstrak + setup_vps.sh (bekerja dengan/tanpa ext-zip)
 * 2. Installer 1-klik library murni-PHP phpseclib/phpseclib via Composer
 * 3. Auto-Deploy langsung ke VPS via SSH/SFTP menggunakan phpseclib3 (password tidak disimpan di DB)
 */

if (!function_exists('exam_node_autoload_vendor')) {
    function exam_node_autoload_vendor(): void
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }
}

if (!function_exists('exam_node_has_phpseclib')) {
    function exam_node_has_phpseclib(): bool
    {
        exam_node_autoload_vendor();
        return class_exists('\\phpseclib3\\Net\\SFTP') && class_exists('\\phpseclib3\\Net\\SSH2');
    }
}

if (!function_exists('exam_node_install_phpseclib')) {
    function exam_node_install_phpseclib(): array
    {
        if (exam_node_has_phpseclib()) {
            return ['ok' => true, 'message' => 'Library phpseclib/phpseclib sudah terpasang dan siap digunakan.', 'output' => ''];
        }
        if (!function_exists('exec')) {
            return [
                'ok'      => false,
                'message' => 'Fungsi PHP exec() dinonaktifkan oleh server. Jalankan manual di terminal server: composer require phpseclib/phpseclib:^3.0',
                'output'  => '',
            ];
        }

        $rootDir = dirname(__DIR__);
        $composerCmd = '';

        // Cari composer.phar lokal atau binary composer global
        if (is_file($rootDir . '/composer.phar')) {
            $phpBin = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : 'php';
            $composerCmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($rootDir . '/composer.phar');
        } else {
            $outCheck = [];
            $codeCheck = 1;
            @exec('composer --version 2>&1', $outCheck, $codeCheck);
            if ($codeCheck === 0) {
                $composerCmd = 'composer';
            }
        }

        if ($composerCmd === '') {
            return [
                'ok'      => false,
                'message' => 'Composer tidak ditemukan di PATH server. Install Composer terlebih dahulu atau jalankan manual: composer require phpseclib/phpseclib:^3.0',
                'output'  => '',
            ];
        }

        $homeDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'composer_home_epoin';
        if (!is_dir($homeDir)) @mkdir($homeDir, 0755, true);

        $isWin = (stripos(PHP_OS, 'WIN') === 0);
        if ($isWin) {
            $cmd = 'cd /d ' . escapeshellarg($rootDir) . ' && set COMPOSER_HOME=' . escapeshellarg($homeDir) . ' && ' . $composerCmd . ' require phpseclib/phpseclib:^3.0 --no-interaction 2>&1';
        } else {
            $cmd = 'cd ' . escapeshellarg($rootDir) . ' && COMPOSER_HOME=' . escapeshellarg($homeDir) . ' ' . $composerCmd . ' require phpseclib/phpseclib:^3.0 --no-interaction 2>&1';
        }

        @set_time_limit(180);
        $lines = [];
        $retCode = 1;
        @exec($cmd, $lines, $retCode);
        $outStr = implode("\n", $lines);

        if ($retCode === 0) {
            return [
                'ok'      => true,
                'message' => 'Berhasil menginstall phpseclib/phpseclib! Fitur Deploy Otomatis via SSH/SFTP kini aktif.',
                'output'  => $outStr,
            ];
        }

        return [
            'ok'      => false,
            'message' => 'Instalasi via Composer gagal (kode ' . $retCode . '). Cek log di bawah atau jalankan manual di terminal.',
            'output'  => $outStr,
        ];
    }
}

if (!function_exists('exam_node_build_worker_files')) {
    function exam_node_build_worker_files(array $opts): array
    {
        $rootDir   = dirname(__DIR__);
        $apiSecret = trim((string)($opts['api_secret'] ?? ''));
        $allowIps  = trim((string)($opts['allowed_ips'] ?? ''));
        $dbHost    = trim((string)($opts['db_host'] ?? 'localhost'));
        $dbUser    = trim((string)($opts['db_user'] ?? 'root'));
        $dbPass    = (string)($opts['db_pass'] ?? '');
        $dbName    = trim((string)($opts['db_name'] ?? 'db_ujian_vps'));
        $vpsDomain = trim((string)($opts['vps_domain'] ?? 'ujian.kur2021.my.id'));
        $remoteDir = rtrim(trim((string)($opts['remote_dir'] ?? '/var/www/ujian')), '/');
        if ($remoteDir === '') $remoteDir = '/var/www/ujian';

        $sourceFiles = [
            'quiz.php',
            'guru/evaluasi/_init.php',
            'guru/banksoal/_akses.php',
            'exam_node/config.php',
            'exam_node/client.php',
            'exam_node/api/_auth.php',
            'exam_node/api/health.php',
            'exam_node/api/push_quiz.php',
            'exam_node/api/monitoring.php',
            'exam_node/api/action.php',
            'exam_node/api/pull_results.php',
            'exam_node/README_DEPLOY_VPS.md',
        ];

        $bundle = [];
        foreach ($sourceFiles as $rel) {
            $full = $rootDir . '/' . $rel;
            if (is_file($full)) {
                $content = @file_get_contents($full);
                if ($content !== false) {
                    $bundle[$rel] = $content;
                }
            }
        }

        // 1. Generate exam_node/node_role.php (kunci mode Worker + API Secret)
        $ipsExport = '[]';
        if ($allowIps !== '') {
            $ipArr = array_values(array_filter(array_map('trim', explode(',', $allowIps))));
            $ipsExport = var_export($ipArr, true);
        }
        $bundle['exam_node/node_role.php'] = "<?php\n"
            . "// Auto-generated by E-Poin Hybrid Exam Node Deployer (" . date('Y-m-d H:i:s') . ")\n"
            . "return [\n"
            . "    'role'        => 'worker',\n"
            . "    'api_secret'  => " . var_export($apiSecret, true) . ",\n"
            . "    'allowed_ips' => " . $ipsExport . ",\n"
            . "];\n";

        // 2. Generate config/koneksi.php khusus DB lokal VPS
        $bundle['config/koneksi.php'] = "<?php\n"
            . "// Auto-generated koneksi DB lokal VPS Exam Worker\n"
            . "\$host = " . var_export($dbHost, true) . ";\n"
            . "\$user = " . var_export($dbUser, true) . ";\n"
            . "\$pass = " . var_export($dbPass, true) . ";\n"
            . "\$db   = " . var_export($dbName, true) . ";\n"
            . "\$conn = mysqli_connect(\$host, \$user, \$pass, \$db);\n"
            . "if (!\$conn) {\n"
            . "    http_response_code(500);\n"
            . "    die('Koneksi database VPS gagal: ' . mysqli_connect_error());\n"
            . "}\n"
            . "mysqli_set_charset(\$conn, 'utf8mb4');\n";

        // 3. Placeholder folder gambar soal agar direktori terbentuk otomatis saat ekstrak
        $bundle['assets/uploads/soal/.gitkeep'] = "";

        // 4. Generate setup_vps.sh untuk kemudahan setup permission & info Nginx di VPS Linux
        $bundle['setup_vps.sh'] = "#!/usr/bin/env bash\n"
            . "set -e\n"
            . "APP_DIR=\"" . str_replace('"', '', $remoteDir) . "\"\n"
            . "echo \"=== Setup E-Poin Hybrid Exam Worker di \$APP_DIR ===\"\n"
            . "mkdir -p \"\$APP_DIR/assets/uploads/soal\"\n"
            . "chmod -R 755 \"\$APP_DIR\"\n"
            . "chmod -R 775 \"\$APP_DIR/assets/uploads/soal\"\n"
            . "if id www-data >/dev/null 2>&1; then\n"
            . "  chown -R www-data:www-data \"\$APP_DIR\"\n"
            . "fi\n"
            . "echo \"Selesai! Pastikan database '" . str_replace('"', '', $dbName) . "' sudah dibuat di MySQL/MariaDB lokal VPS.\"\n"
            . "echo \"Lalu uji koneksi dari E-Poin Sekolah -> exam_node/panel.php -> Test Koneksi VPS (https://" . str_replace('"', '', $vpsDomain) . ")\"\n";

        return $bundle;
    }
}

/**
 * Pure-PHP ZIP builder (tidak bergantung ext-zip, 100% jalan di semua konfigurasi PHP/XAMPP/Linux)
 */
if (!function_exists('exam_node_create_zip_bytes')) {
    function exam_node_create_zip_bytes(array $files): string
    {
        $data = '';
        $ctrl = '';
        $offset = 0;
        $count = 0;

        foreach ($files as $name => $content) {
            $name = ltrim(str_replace('\\', '/', (string)$name), '/');
            $content = (string)$content;
            $uncLen = strlen($content);
            $crc = crc32($content);
            $zdata = function_exists('gzdeflate') ? gzdeflate($content, 6) : false;
            if ($zdata === false) {
                $method = 0;
                $zdata = $content;
            } else {
                $method = 8;
            }
            $cLen = strlen($zdata);
            $nLen = strlen($name);

            // Local file header
            $lh = "\x50\x4b\x03\x04"
                . "\x14\x00\x00\x00"
                . pack('v', $method)
                . "\x00\x00\x21\x00"
                . pack('V', $crc)
                . pack('V', $cLen)
                . pack('V', $uncLen)
                . pack('v', $nLen)
                . pack('v', 0)
                . $name
                . $zdata;

            // Central directory header
            $cd = "\x50\x4b\x01\x02"
                . "\x14\x00\x14\x00\x00\x00"
                . pack('v', $method)
                . "\x00\x00\x21\x00"
                . pack('V', $crc)
                . pack('V', $cLen)
                . pack('V', $uncLen)
                . pack('v', $nLen)
                . pack('v', 0)
                . pack('v', 0)
                . pack('v', 0)
                . pack('v', 0)
                . pack('V', 32)
                . pack('V', $offset)
                . $name;

            $data .= $lh;
            $ctrl .= $cd;
            $offset += strlen($lh);
            $count++;
        }

        $eocd = "\x50\x4b\x05\x06"
            . "\x00\x00\x00\x00"
            . pack('v', $count)
            . pack('v', $count)
            . pack('V', strlen($ctrl))
            . pack('V', strlen($data))
            . "\x00\x00";

        return $data . $ctrl . $eocd;
    }
}

if (!function_exists('exam_node_deploy_via_ssh')) {
    function exam_node_deploy_via_ssh(array $sshOpts, array $workerOpts): array
    {
        if (!exam_node_has_phpseclib()) {
            return ['ok' => false, 'message' => 'Library phpseclib/phpseclib belum terpasang. Klik tombol "Install phpseclib/phpseclib" terlebih dahulu.'];
        }

        $host      = trim((string)($sshOpts['ssh_host'] ?? ''));
        $port      = max(1, min(65535, (int)($sshOpts['ssh_port'] ?? 22)));
        $user      = trim((string)($sshOpts['ssh_user'] ?? ''));
        $pass      = (string)($sshOpts['ssh_pass'] ?? '');
        $remoteDir = rtrim(trim((string)($sshOpts['remote_dir'] ?? '/var/www/ujian')), '/');

        if ($host === '' || $user === '' || $pass === '' || $remoteDir === '') {
            return ['ok' => false, 'message' => 'Host SSH, Username, Password SSH, dan Path Webroot VPS wajib diisi.'];
        }

        $workerOpts['remote_dir'] = $remoteDir;
        $files = exam_node_build_worker_files($workerOpts);
        $log = [];

        try {
            @set_time_limit(180);
            $sftp = new \phpseclib3\Net\SFTP($host, $port, 20);
            if (!$sftp->login($user, $pass)) {
                return ['ok' => false, 'message' => 'Login SSH/SFTP ke ' . $host . ':' . $port . ' gagal. Periksa username & password SSH.'];
            }
            $log[] = "Terhubung SFTP ke {$user}@{$host}:{$port}";

            // Buat direktori utama & subdirektori yang diperlukan
            $dirs = [
                $remoteDir,
                $remoteDir . '/config',
                $remoteDir . '/exam_node',
                $remoteDir . '/exam_node/api',
                $remoteDir . '/guru',
                $remoteDir . '/guru/evaluasi',
                $remoteDir . '/guru/banksoal',
                $remoteDir . '/assets',
                $remoteDir . '/assets/uploads',
                $remoteDir . '/assets/uploads/soal',
            ];
            foreach ($dirs as $d) {
                if (!$sftp->is_dir($d)) {
                    $sftp->mkdir($d, 0755, true);
                }
            }

            $uploaded = 0;
            foreach ($files as $rel => $content) {
                $targetPath = $remoteDir . '/' . ltrim($rel, '/');
                if ($sftp->put($targetPath, $content)) {
                    $uploaded++;
                    $log[] = "OK: {$rel} (" . strlen($content) . " bytes)";
                } else {
                    $log[] = "GAGAL: {$rel}";
                }
            }

            // Jalankan setup permission via SSH
            $ssh = new \phpseclib3\Net\SSH2($host, $port, 20);
            if ($ssh->login($user, $pass)) {
                $cmdPerm = 'chmod +x ' . escapeshellarg($remoteDir . '/setup_vps.sh')
                    . ' && chmod -R 755 ' . escapeshellarg($remoteDir)
                    . ' && chmod -R 775 ' . escapeshellarg($remoteDir . '/assets/uploads/soal')
                    . ' && (id www-data >/dev/null 2>&1 && chown -R www-data:www-data ' . escapeshellarg($remoteDir) . ' || true)';
                $sshOut = trim((string)$ssh->exec($cmdPerm));
                if ($sshOut !== '') $log[] = 'SSH: ' . $sshOut;
                $log[] = 'Izin folder (chmod/chown) selesai diatur.';
            }

            return [
                'ok'       => ($uploaded > 0),
                'uploaded' => $uploaded,
                'total'    => count($files),
                'message'  => "Deploy SSH/SFTP selesai! {$uploaded}/" . count($files) . " file berhasil disalin ke {$host}:{$remoteDir}.",
                'log'      => $log,
            ];
        } catch (Throwable $e) {
            return [
                'ok'      => false,
                'message' => 'Error SSH/SFTP: ' . $e->getMessage(),
                'log'     => $log,
            ];
        }
    }
}
