<?php
/**
 * Smart Kotak Saran Assistant — Pure PHP NLP Intent, Sentiment & Urgency Classifier
 * Mendukung 4 unit tujuan (BP/BK, Kesiswaan, Hubin, Kurikulum) serta thread percakapan 2 arah.
 */

if (!function_exists('bk_saran_analyze_and_reply')) {
    /**
     * Menganalisis teks saran + skor survei kelas aman + unit tujuan, lalu menghasilkan:
     * - kategori_ai: darurat | bullying | emosi | konflik | belajar | fasilitas | apresiasi | pkl | kesiswaan | kurikulum | umum
     * - urgensi: darurat | tinggi | normal
     * - reply: balasan empatik + pertanyaan lanjutan yang aman dan relevan sesuai unit tujuan
     */
    function bk_saran_analyze_and_reply(string $text, array $scores = [], string $mapel = '', bool $isFollowup = false, string $tujuanUnit = 'bk'): array
    {
        $low = mb_strtolower(trim($text), 'UTF-8');
        $unit = in_array($tujuanUnit, ['bk', 'kesiswaan', 'hubin', 'kurikulum'], true) ? $tujuanUnit : 'bk';

        $unitLabels = [
            'bk'        => 'Guru BK',
            'kesiswaan' => 'Staf Kesiswaan',
            'hubin'     => 'Staf Hubin',
            'kurikulum' => 'Staf Kurikulum',
        ];
        $petugasLbl = $unitLabels[$unit] ?? 'Guru BK';

        $skAman    = (int)($scores['skor_kelas_aman'] ?? 4);
        $skHukum   = (int)($scores['skor_tanpa_hukuman'] ?? 4);
        $skTanya   = (int)($scores['skor_berani_bertanya'] ?? 4);
        $skRespon  = (int)($scores['skor_respon_guru'] ?? 4);
        $minSkor   = min($skAman, $skHukum, $skTanya, $skRespon);

        $matchAny = static function (string $haystack, array $keywords): int {
            $hits = 0;
            foreach ($keywords as $kw) {
                if ($kw !== '' && mb_strpos($haystack, $kw) !== false) {
                    $hits++;
                }
            }
            return $hits;
        };

        // Kamus intent & sentimen Bahasa Indonesia (sekolah/remaja)
        $kwDarurat = [
            'bunuh diri', 'akhiri hidup', 'menyakiti diri', 'lukai diri', 'putus asa',
            'diancam', 'ancaman', 'dipukul', 'dihajar', 'dianiaya', 'pelecehan', 'kekerasan fisik',
            'takut pulang', 'tidak tahan lagi', 'ingin mati',
        ];
        $kwBullying = [
            'bully', 'buli', 'perundungan', 'dirundung', 'diejek', 'ngejek', 'dihina', 'dipalak',
            'malak', 'dikucilkan', 'diintimidasi', 'intimidasi', 'dikeroyok', 'ditindas', 'body shaming',
            'olok', 'cemooh', 'gangguan teman', 'diganggu',
        ];
        $kwEmosi = [
            'stres', 'stress', 'cemas', 'depresi', 'tertekan', 'capek mental', 'lelah mental',
            'nangis', 'menangis', 'sedih banget', 'takut banget', 'panik', 'overthinking',
            'sendirian', 'kesepian', 'tidak nyaman', 'gak nyaman', 'ga nyaman', 'insecure', 'trauma',
        ];
        $kwKonflik = [
            'dibentak', 'bentak', 'marah-marah', 'dimarahi', 'dihukum', 'hukuman', 'tidak adil',
            'pilih kasih', 'kasar', 'merendahkan', 'berantem', 'bertengkar', 'ribut', 'konflik',
            'bermasalah dengan', 'sindiran', 'disindir',
        ];
        $kwBelajar = [
            'susah paham', 'sulit paham', 'bingung', 'tidak mengerti', 'gak ngerti', 'ga ngerti',
            'kecepatan', 'terlalu cepat', 'tugas banyak', 'tugas numpuk', 'nilai turun', 'remedial',
            'takut bertanya', 'malu bertanya', 'materi sulit', 'ujian', 'ulangan', 'belajar',
            'jadwal', 'rapor', 'mapel', 'kurikulum', 'praktik', 'praktek',
        ];
        $kwPkl = [
            'pkl', 'prakerin', 'magang', 'perusahaan', 'dudi', 'industri', 'bkk', 'lowongan',
            'pembimbing', 'jurnal pkl', 'laporan pkl', 'tempat pkl', 'penempatan', 'tracer', 'alumni',
        ];
        $kwKesiswaan = [
            'osis', 'mpk', 'ekstra', 'ekstrakurikuler', 'eskul', 'satgas', 'lomba', 'kegiatan',
            'acara', 'upacara', 'poin', 'pelanggaran', 'tata tertib', 'seragam', 'izin', 'disiplin',
        ];
        $kwFasilitas = [
            'kipas', 'ac ', 'panas', 'gerah', 'proyektor', 'infocus', 'kursi', 'meja', 'papan tulis',
            'spidol', 'wifi', 'internet', 'toilet', 'wc', 'kantin', 'lab ', 'bengkel', 'ruang kelas',
            'kotor', 'bau', 'rusak', 'bocor', 'lampu',
        ];
        $kwApresiasi = [
            'terima kasih', 'makasih', 'nyaman', 'seru', 'asik', 'asyik', 'baik banget',
            'ramah', 'sabar', 'menyenangkan', 'keren', 'bagus', 'suka banget', 'alhamdulillah',
        ];

        $hDarurat    = $matchAny($low, $kwDarurat);
        $hBullying   = $matchAny($low, $kwBullying);
        $hEmosi      = $matchAny($low, $kwEmosi);
        $hKonflik    = $matchAny($low, $kwKonflik);
        $hBelajar    = $matchAny($low, $kwBelajar);
        $hPkl        = $matchAny($low, $kwPkl);
        $hKesiswaan  = $matchAny($low, $kwKesiswaan);
        $hFasilitas  = $matchAny($low, $kwFasilitas);
        $hApresiasi  = $matchAny($low, $kwApresiasi);

        // Tentukan kategori & urgensi utama
        $kategori = 'umum';
        $urgensi  = 'normal';

        if ($hDarurat > 0) {
            $kategori = 'darurat';
            $urgensi  = 'darurat';
        } elseif ($hBullying > 0) {
            $kategori = 'bullying';
            $urgensi  = ($skAman <= 2 || $skHukum <= 2 || $hBullying >= 2) ? 'darurat' : 'tinggi';
        } elseif ($unit === 'hubin' && ($hPkl > 0 || $low !== '')) {
            $kategori = 'pkl';
            $urgensi  = ($minSkor <= 2) ? 'tinggi' : 'normal';
        } elseif ($unit === 'kesiswaan' && ($hKesiswaan > 0 || $low !== '')) {
            $kategori = 'kesiswaan';
            $urgensi  = ($minSkor <= 2) ? 'tinggi' : 'normal';
        } elseif ($unit === 'kurikulum' && ($hBelajar > 0 || $low !== '')) {
            $kategori = 'kurikulum';
            $urgensi  = ($minSkor <= 2) ? 'tinggi' : 'normal';
        } elseif ($hEmosi > 0) {
            $kategori = 'emosi';
            $urgensi  = ($skAman <= 2 || $hEmosi >= 2) ? 'tinggi' : 'normal';
        } elseif ($hKonflik > 0 || $skHukum <= 2 || $skRespon <= 2) {
            $kategori = 'konflik';
            $urgensi  = ($skHukum <= 2 || $skAman <= 2) ? 'tinggi' : 'normal';
        } elseif ($hBelajar > 0 || $skTanya <= 2) {
            $kategori = 'belajar';
            $urgensi  = ($minSkor <= 2) ? 'tinggi' : 'normal';
        } elseif ($hFasilitas > 0) {
            $kategori = 'fasilitas';
            $urgensi  = 'normal';
        } elseif ($hApresiasi > 0 && $minSkor >= 4) {
            $kategori = 'apresiasi';
            $urgensi  = 'normal';
        } elseif ($minSkor <= 2) {
            $kategori = 'emosi';
            $urgensi  = 'tinggi';
        }

        // Susun balasan empatik + pertanyaan tindak lanjut
        if ($isFollowup) {
            if ($kategori === 'darurat' || $kategori === 'bullying') {
                $reply = "Terima kasih sudah menjelaskan lebih lanjut. Laporanmu sudah kami tandai sebagai prioritas tinggi agar segera ditangani {$petugasLbl} secara rahasia. Jika kamu merasa tidak aman saat ini, silakan langsung menemui Guru BK di ruang BK atau Wali Kelas ya.";
            } else {
                $reply = "Terima kasih atas tambahan informasimu! Pesan ini sudah tersimpan di percakapan ini dan akan segera dibaca oleh {$petugasLbl} untuk ditindaklanjuti. Kalau masih ada yang ingin ditanyakan atau disampaikan, silakan tulis di sini kapan saja.";
            }
            return [
                'kategori_ai' => $kategori,
                'urgensi'     => $urgensi,
                'reply'       => $reply,
            ];
        }

        $mapelCtx = $mapel !== '' ? " terkait {$mapel}" : '';

        switch ($kategori) {
            case 'darurat':
                $reply = "Terima kasih sudah berani bercerita — keselamatan dan kenyamananmu adalah prioritas utama kami. Pesanmu otomatis ditandai DARURAT agar segera dibaca {$petugasLbl} secara rahasia.\n\n"
                    . "Boleh bantu jawab singkat:\n"
                    . "1. Apakah kamu sedang dalam kondisi aman saat ini?\n"
                    . "2. Apakah kamu bersedia dijadwalkan ngobrol privat bersama Guru BK hari ini atau besok?";
                break;

            case 'bullying':
                $reply = "Terima kasih sudah berani melaporkan hal ini. Kamu tidak sendirian, dan identitasmu tetap dijaga kerahasiaannya.\n\n"
                    . "Agar {$petugasLbl} bisa membantumu lebih tepat, boleh ceritakan sedikit:\n"
                    . "1. Apakah kejadian ini masih berlangsung akhir-akhir ini?\n"
                    . "2. Apakah kamu ingin dijadwalkan konseling privat bersama Guru BK?";
                break;

            case 'pkl':
                $reply = "Terima kasih sudah menghubungi Bidang Hubin{$mapelCtx}. Pertanyaan / masukanmu sudah masuk ke antrean Staf Hubin dan akan segera dijawab.\n\n"
                    . "Agar Staf Hubin bisa membantu lebih cepat, boleh lengkapi detail berikut jika relevan:\n"
                    . "1. Nama perusahaan/DUDI atau program PKL/BKK yang dimaksud?\n"
                    . "2. Kendala atau informasi spesifik apa yang paling mendesak kamu butuhkan?";
                break;

            case 'kesiswaan':
                $reply = "Terima kasih sudah menghubungi Bidang Kesiswaan{$mapelCtx}. Pertanyaan / masukanmu sudah tercatat untuk Staf Kesiswaan.\n\n"
                    . "Agar Staf Kesiswaan dapat merespons dengan tepat, boleh bantu jelaskan sedikit:\n"
                    . "1. Kegiatan kesiswaan, organisasi (OSIS/MPK), atau ekstrakurikuler apa yang dimaksud?\n"
                    . "2. Informasi atau dukungan apa yang paling kamu harapkan?";
                break;

            case 'kurikulum':
                $reply = "Terima kasih sudah menghubungi Bidang Kurikulum{$mapelCtx}. Masukan / pertanyaanmu terkait pembelajaran sudah diteruskan ke Staf Kurikulum.\n\n"
                    . "Boleh bantu lengkapi sedikit agar lebih cepat ditindaklanjuti:\n"
                    . "1. Mata pelajaran, jadwal, atau kegiatan pembelajaran apa yang dimaksud?\n"
                    . "2. Bantuan atau kejelasan seperti apa yang kamu butuhkan?";
                break;

            case 'emosi':
                $reply = "Terima kasih sudah mau berbagi perasaanmu di sini. Wajar sekali merasa lelah atau tertekan, dan kamu tidak harus menghadapinya sendirian.\n\n"
                    . "Kalau berkenan, boleh bantu jawab:\n"
                    . "1. Hal apa yang paling membuatmu merasa tidak nyaman akhir-akhir ini?\n"
                    . "2. Dukungan seperti apa dari Guru BK atau Wali Kelas yang paling kamu butuhkan sekarang?";
                break;

            case 'konflik':
                $reply = "Terima kasih atas kejujuranmu menyampaikan situasi kelas{$mapelCtx}. Masukan ini sangat berarti agar lingkungan belajar tetap aman dan saling menghargai.\n\n"
                    . "Boleh bantu klarifikasi singkat:\n"
                    . "1. Kapan biasanya situasi kurang nyaman tersebut terjadi?\n"
                    . "2. Menurutmu, langkah perbaikan seperti apa yang paling kamu harapkan?";
                break;

            case 'belajar':
                $reply = "Terima kasih sudah menyampaikan kendala belajarmu{$mapelCtx}. Berani mengungkapkan kesulitan adalah langkah awal yang hebat!\n\n"
                    . "Boleh ceritakan sedikit agar bisa kami bantu:\n"
                    . "1. Bagian materi atau suasana belajar apa yang paling membuatmu kesulitan?\n"
                    . "2. Cara penjelasan atau bantuan belajar seperti apa yang lebih mudah kamu pahami?";
                break;

            case 'fasilitas':
                $reply = "Terima kasih atas masukanmu terkait fasilitas belajar. Laporan ini akan diteruskan untuk bahan evaluasi sekolah.\n\n"
                    . "Boleh bantu lengkapi sedikit: di ruang kelas/lab/bengkel mana tepatnya kendala ini terjadi agar lebih cepat dicek?";
                break;

            case 'apresiasi':
                $reply = "Terima kasih banyak atas apresiasi dan energi positifmu! Senang sekali mendengar suasana belajarmu terasa aman dan nyaman.\n\n"
                    . "Apakah ada ide atau harapan tambahan agar suasana kelas ke depannya bisa makin seru lagi?";
                break;

            default:
                $reply = "Terima kasih sudah mengisi Survei Kelas Aman & Kotak Saran{$mapelCtx}. Masukanmu sudah tercatat untuk {$petugasLbl}.\n\n"
                    . "Jika ada cerita tambahan atau hal spesifik yang ingin kamu diskusikan lebih lanjut bersama {$petugasLbl}, kamu bisa langsung membalas di kolom chat di bawah ini ya.";
                break;
        }

        return [
            'kategori_ai' => $kategori,
            'urgensi'     => $urgensi,
            'reply'       => $reply,
        ];
    }
}

if (!function_exists('bk_saran_kategori_meta')) {
    function bk_saran_kategori_meta(string $kat): array
    {
        $map = [
            'darurat'   => ['Darurat / Keselamatan', 'danger'],
            'bullying'  => ['Indikasi Bullying', 'danger'],
            'emosi'     => ['Kesehatan Mental / Emosi', 'warning'],
            'konflik'   => ['Konflik / Suasana Kelas', 'warning'],
            'belajar'   => ['Kendala Belajar', 'info'],
            'pkl'       => ['PKL & Hubin', 'warning'],
            'kesiswaan' => ['Kegiatan Kesiswaan', 'primary'],
            'kurikulum' => ['Pembelajaran / Kurikulum', 'info'],
            'fasilitas' => ['Fasilitas Sekolah', 'secondary'],
            'apresiasi' => ['Apresiasi Positif', 'success'],
            'umum'      => ['Saran Umum', 'secondary'],
        ];
        return $map[$kat] ?? ['Saran Umum', 'secondary'];
    }
}

if (!function_exists('bk_saran_save_message')) {
    function bk_saran_save_message(mysqli $conn, int $idSaran, string $pengirim, string $namaPengirim, string $pesan): bool
    {
        if ($idSaran <= 0 || trim($pesan) === '') return false;
        $allowedSenders = ['siswa', 'sistem', 'bk', 'kesiswaan', 'hubin', 'kurikulum'];
        if (!in_array($pengirim, $allowedSenders, true)) $pengirim = 'siswa';
        $st = @$conn->prepare("INSERT INTO bk_kotak_saran_pesan (id_saran, pengirim, nama_pengirim, pesan) VALUES (?, ?, ?, ?)");
        if (!$st) return false;
        $st->bind_param('isss', $idSaran, $pengirim, $namaPengirim, $pesan);
        $ok = $st->execute();
        $st->close();
        return (bool)$ok;
    }
}

if (!function_exists('bk_saran_get_thread')) {
    function bk_saran_get_thread(mysqli $conn, int $idSaran): array
    {
        $rows = [];
        if ($idSaran <= 0) return $rows;
        $st = @$conn->prepare("SELECT id_pesan, id_saran, pengirim, nama_pengirim, pesan, created_at FROM bk_kotak_saran_pesan WHERE id_saran = ? ORDER BY created_at ASC, id_pesan ASC");
        if ($st) {
            $st->bind_param('i', $idSaran);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($r = $res->fetch_assoc()) {
                    $rows[] = $r;
                }
            }
            $st->close();
        }
        return $rows;
    }
}
