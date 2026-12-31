<?php
/**
 * Shared DB schema & helpers for Virtual Lab Bahasa (LMS)
 * Mendukung 5 bahasa: Inggris, Jepang, Indonesia, Sunda, Arab.
 */

if (!function_exists('lab_bahasa_languages')) {
    function lab_bahasa_languages(): array
    {
        return [
            'en-US' => [
                'kode'       => 'en-US',
                'short'      => 'EN',
                'nama'       => 'Bahasa Inggris',
                'tts_lang'   => 'en-US',
                'stt_lang'   => 'en-US',
                'dir'        => 'ltr',
                'badge_cls'  => 'bg-primary-subtle text-primary border-primary-subtle',
                'contoh'     => 'Good morning everyone. Today we will practice speaking and listening clearly.',
            ],
            'ja-JP' => [
                'kode'       => 'ja-JP',
                'short'      => 'JP',
                'nama'       => 'Bahasa Jepang',
                'tts_lang'   => 'ja-JP',
                'stt_lang'   => 'ja-JP',
                'dir'        => 'ltr',
                'badge_cls'  => 'bg-danger-subtle text-danger border-danger-subtle',
                'contoh'     => 'おはようございます。きょうは にほんご の はつおん を れんしゅう します。',
            ],
            'id-ID' => [
                'kode'       => 'id-ID',
                'short'      => 'ID',
                'nama'       => 'Bahasa Indonesia',
                'tts_lang'   => 'id-ID',
                'stt_lang'   => 'id-ID',
                'dir'        => 'ltr',
                'badge_cls'  => 'bg-success-subtle text-success border-success-subtle',
                'contoh'     => 'Selamat pagi semuanya. Hari ini kita akan berlatih menyimak dan berbicara dengan baik dan benar.',
            ],
            'su-ID' => [
                'kode'       => 'su-ID',
                'short'      => 'SU',
                'nama'       => 'Bahasa Sunda',
                'tts_lang'   => 'id-ID',
                'stt_lang'   => 'su-ID',
                'dir'        => 'ltr',
                'badge_cls'  => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
                'contoh'     => 'Wilujeng enjing sadayana. Dinten ieu urang diajar nyarios basa Sunda anu lemes sareng merenah.',
            ],
            'ar-SA' => [
                'kode'       => 'ar-SA',
                'short'      => 'AR',
                'nama'       => 'Bahasa Arab',
                'tts_lang'   => 'ar-SA',
                'stt_lang'   => 'ar-SA',
                'dir'        => 'rtl',
                'badge_cls'  => 'bg-info-subtle text-info-emphasis border-info-subtle',
                'contoh'     => 'السَّلَامُ عَلَيْكُمْ وَرَحْمَةُ اللَّهِ وَبَرَكَاتُهُ، أَهْلًا وَسَهْلًا فِي مُخْتَبَرِ اللُّغَةِ الْعَرَبِيَّةِ.',
            ],
        ];
    }
}

if (!function_exists('lab_bahasa_modes')) {
    function lab_bahasa_modes(): array
    {
        return [
            'kombinasi' => 'Kombinasi (Listening + Speaking + Dictation)',
            'speaking'  => 'Speaking & Pronunciation (Rekam Suara + Cek Ucapan)',
            'dictation' => 'Listening & Dictation (Dengar Audio/TTS + Dikte)',
            'listening' => 'Listening Comprehension (Menyimak & Membaca)',
        ];
    }
}

if (!function_exists('lab_bahasa_ensure_tables')) {
    function lab_bahasa_ensure_tables(mysqli $conn): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        @$conn->query("
            CREATE TABLE IF NOT EXISTS lms_lab_sesi (
                id_sesi INT AUTO_INCREMENT PRIMARY KEY,
                id_guru INT NOT NULL,
                id_mapel INT NOT NULL DEFAULT 0,
                judul VARCHAR(220) NOT NULL,
                bahasa VARCHAR(15) NOT NULL DEFAULT 'en-US',
                mode_latihan ENUM('kombinasi','speaking','dictation','listening') NOT NULL DEFAULT 'kombinasi',
                instruksi TEXT NULL,
                naskah_teks TEXT NOT NULL,
                terjemahan TEXT NULL,
                audio_path VARCHAR(255) NULL,
                kkm TINYINT NOT NULL DEFAULT 75,
                status ENUM('draft','aktif') NOT NULL DEFAULT 'aktif',
                share_token VARCHAR(40) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_lab_token (share_token),
                KEY idx_lab_guru (id_guru),
                KEY idx_lab_bahasa (bahasa),
                KEY idx_lab_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @$conn->query("
            CREATE TABLE IF NOT EXISTS lms_lab_sesi_kelas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_sesi INT NOT NULL,
                id_kelas INT NOT NULL,
                UNIQUE KEY uq_lab_sesi_kelas (id_sesi, id_kelas),
                KEY idx_lab_kelas (id_kelas)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @$conn->query("
            CREATE TABLE IF NOT EXISTS lms_lab_hasil (
                id_hasil INT AUTO_INCREMENT PRIMARY KEY,
                id_sesi INT NOT NULL,
                id_siswa INT NOT NULL,
                id_kelas INT NOT NULL DEFAULT 0,
                nama_siswa VARCHAR(150) NOT NULL DEFAULT '',
                nis VARCHAR(50) NULL,
                transkrip_ucapan TEXT NULL,
                jawaban_dikte TEXT NULL,
                audio_rekaman VARCHAR(255) NULL,
                skor_otomatis DECIMAL(5,2) NULL,
                nilai_guru DECIMAL(5,2) NULL,
                catatan_guru TEXT NULL,
                status_kumpul ENUM('proses','selesai','dinilai') NOT NULL DEFAULT 'selesai',
                submitted_at DATETIME NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_lab_hasil (id_sesi, id_siswa),
                KEY idx_lab_hasil_sesi (id_sesi)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Tabel Saluran Audio Realtime (WebRTC Signaling: Guru -> Siswa)
        @$conn->query("
            CREATE TABLE IF NOT EXISTS lms_lab_live_room (
                id_room INT AUTO_INCREMENT PRIMARY KEY,
                room_code VARCHAR(32) NOT NULL,
                id_guru INT NOT NULL,
                nama_guru VARCHAR(150) NOT NULL DEFAULT '',
                id_kelas INT NOT NULL DEFAULT 0,
                nama_kelas VARCHAR(100) NOT NULL DEFAULT '',
                judul VARCHAR(200) NOT NULL DEFAULT 'Siaran Audio Kelas',
                bahasa VARCHAR(15) NOT NULL DEFAULT 'en-US',
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                host_heartbeat DATETIME NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_live_room_code (room_code),
                KEY idx_live_active (is_active, id_kelas),
                KEY idx_live_guru (id_guru, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @$conn->query("
            CREATE TABLE IF NOT EXISTS lms_lab_live_peer (
                id_peer INT AUTO_INCREMENT PRIMARY KEY,
                id_room INT NOT NULL,
                peer_id VARCHAR(64) NOT NULL,
                id_siswa INT NOT NULL DEFAULT 0,
                nama_peer VARCHAR(150) NOT NULL DEFAULT 'Siswa',
                nama_kelas VARCHAR(80) NOT NULL DEFAULT '',
                hand_raised TINYINT(1) NOT NULL DEFAULT 0,
                can_speak TINYINT(1) NOT NULL DEFAULT 0,
                last_seen DATETIME NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_live_room_peer (id_room, peer_id),
                KEY idx_live_peer_seen (id_room, last_seen)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Migrasi kolom hand_raised & can_speak jika tabel sudah ada sebelumnya
        if ($chkPeerCols = @$conn->query("SHOW COLUMNS FROM lms_lab_live_peer")) {
            $pCols = [];
            while ($pc = $chkPeerCols->fetch_assoc()) $pCols[$pc['Field']] = true;
            if (!isset($pCols['hand_raised'])) {
                @$conn->query("ALTER TABLE lms_lab_live_peer ADD COLUMN hand_raised TINYINT(1) NOT NULL DEFAULT 0 AFTER nama_kelas");
            }
            if (!isset($pCols['can_speak'])) {
                @$conn->query("ALTER TABLE lms_lab_live_peer ADD COLUMN can_speak TINYINT(1) NOT NULL DEFAULT 0 AFTER hand_raised");
            }
        }

        @$conn->query("
            CREATE TABLE IF NOT EXISTS lms_lab_live_signal (
                id_signal BIGINT AUTO_INCREMENT PRIMARY KEY,
                id_room INT NOT NULL,
                from_peer VARCHAR(64) NOT NULL,
                to_peer VARCHAR(64) NOT NULL,
                sig_type ENUM('offer','answer','ice','bye') NOT NULL,
                payload MEDIUMTEXT NOT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_live_sig_lookup (id_room, to_peer, is_read, id_signal),
                KEY idx_live_sig_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('lab_bahasa_gen_token')) {
    function lab_bahasa_gen_token(): string
    {
        try {
            return bin2hex(random_bytes(8));
        } catch (Throwable $e) {
            return substr(md5(uniqid('lab_', true)), 0, 16);
        }
    }
}
