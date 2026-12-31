<?php
/**
 * Helper Cek Plagiarisme Internal untuk Laporan PKL Siswa (DOCX / PDF / DOC)
 * Membandingkan kemiripan teks berbasis N-gram Shingling (5 kata) antar seluruh
 * berkas laporan PKL siswa yang tersimpan di server E-Poin (offline, gratis, tanpa API).
 */

if (!function_exists('pkl_read_docx_xml_fallback')) {
    /**
     * Pembaca ZIP murni PHP (tanpa ekstensi ZipArchive) khusus untuk mengekstrak word/document.xml dari DOCX.
     */
    function pkl_read_docx_xml_fallback(string $absPath): string
    {
        $data = @file_get_contents($absPath);
        if ($data === false || strlen($data) < 30) {
            return '';
        }
        $len = strlen($data);
        $offset = 0;
        while ($offset + 30 < $len) {
            $pos = strpos($data, "PK\x03\x04", $offset);
            if ($pos === false || $pos + 30 > $len) break;
            $hdr = unpack('vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($data, $pos + 4, 26));
            if (!$hdr) break;
            $nameStart = $pos + 30;
            $nameLen = (int)$hdr['namelen'];
            $extraLen = (int)$hdr['extralen'];
            $compSize = (int)$hdr['csize'];
            $method = (int)$hdr['method'];
            $name = substr($data, $nameStart, $nameLen);
            $dataStart = $nameStart + $nameLen + $extraLen;

            if ($name === 'word/document.xml') {
                // Jika data descriptor (bit 3) aktif dan csize == 0, cari signature lokal berikutnya
                if ($compSize === 0 && ($hdr['flag'] & 0x08)) {
                    $nextPk = strpos($data, "PK\x03\x04", $dataStart);
                    $nextCd = strpos($data, "PK\x01\x02", $dataStart);
                    $endPos = $nextPk !== false ? $nextPk : ($nextCd !== false ? $nextCd : $len);
                    $compData = substr($data, $dataStart, max(0, $endPos - $dataStart));
                } else {
                    $compData = substr($data, $dataStart, $compSize);
                }
                if ($method === 0) {
                    return $compData;
                }
                if ($method === 8 && function_exists('gzinflate')) {
                    $out = @gzinflate($compData);
                    if ($out !== false) return $out;
                }
                return '';
            }
            $offset = $dataStart + max(1, $compSize);
        }
        return '';
    }
}

if (!function_exists('pkl_decode_pdf_literal')) {
    function pkl_decode_pdf_literal(string $s): string
    {
        $s = str_replace(['\\n', '\\r', '\\t', '\\(', '\\)', '\\\\'], ["\n", "\r", "\t", '(', ')', '\\'], $s);
        $s = preg_replace_callback('/\\\\([0-7]{1,3})/', function ($m) {
            return chr(octdec($m[1]) & 0xFF);
        }, $s);
        return $s;
    }
}

if (!function_exists('pkl_extract_text_from_pdf_pure')) {
    /**
     * Ekstraktor teks PDF murni PHP (mendukung FlateDecode + blok BT..ET Tj/TJ).
     */
    function pkl_extract_text_from_pdf_pure(string $absPath): string
    {
        $raw = @file_get_contents($absPath);
        if ($raw === false || $raw === '') {
            return '';
        }

        $chunks = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $matches)) {
            foreach ($matches[1] as $stream) {
                $decoded = $stream;
                if (function_exists('gzuncompress')) {
                    $try = @gzuncompress($stream);
                    if ($try !== false) {
                        $decoded = $try;
                    } elseif (function_exists('gzinflate')) {
                        $try2 = @gzinflate(substr($stream, 2));
                        if ($try2 !== false) $decoded = $try2;
                    }
                }
                if (strpos($decoded, 'Tj') === false && strpos($decoded, 'TJ') === false) {
                    continue;
                }
                if (preg_match_all('/BT(.*?)ET/s', $decoded, $btBlocks)) {
                    foreach ($btBlocks[1] as $bt) {
                        // Array TJ: [(teks) -15 (lanjut)] TJ
                        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $bt, $tjArrs)) {
                            foreach ($tjArrs[1] as $arrContent) {
                                $line = '';
                                if (preg_match_all('/\(((?:\\\\.|[^\\\\()])*)\)/s', $arrContent, $litParts)) {
                                    foreach ($litParts[1] as $lp) {
                                        $line .= pkl_decode_pdf_literal($lp);
                                    }
                                }
                                if (trim($line) !== '') $chunks[] = $line;
                            }
                        }
                        // Literal Tj: (teks) Tj
                        if (preg_match_all('/\(((?:\\\\.|[^\\\\()])*)\)\s*Tj/s', $bt, $tjLits)) {
                            foreach ($tjLits[1] as $lit) {
                                $t = pkl_decode_pdf_literal($lit);
                                if (trim($t) !== '') $chunks[] = $t;
                            }
                        }
                    }
                }
            }
        }

        $text = implode(' ', $chunks);
        // Bersihkan karakter kontrol non-cetak
        $text = preg_replace('/[^\P{C}\n\t ]+/u', ' ', $text);
        return trim((string)$text);
    }
}

if (!function_exists('pkl_extract_text_from_file')) {
    function pkl_extract_text_from_file(string $absPath, string $ext = ''): string
    {
        if (!is_file($absPath) || !is_readable($absPath)) {
            return '';
        }
        $ext = strtolower($ext !== '' ? $ext : pathinfo($absPath, PATHINFO_EXTENSION));

        if ($ext === 'docx') {
            $xml = '';
            if (class_exists('ZipArchive')) {
                $zip = new ZipArchive();
                if ($zip->open($absPath) === true) {
                    $xml = (string)$zip->getFromName('word/document.xml');
                    $zip->close();
                }
            }
            if ($xml === '') {
                $xml = pkl_read_docx_xml_fallback($absPath);
            }
            if ($xml === '') return '';
            $xml = str_replace(['</w:p>', '</w:tr>', '<w:br/>', '<w:tab/>'], ["\n", "\n", "\n", ' '], $xml);
            $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
            return trim($text);
        }

        if ($ext === 'pdf') {
            // 1. Coba pdftotext jika tersedia di sistem (biasanya lebih akurat di Linux server)
            if (function_exists('shell_exec')) {
                $disabled = (string)ini_get('disable_functions');
                if (stripos($disabled, 'shell_exec') === false) {
                    $cmd = 'pdftotext -enc UTF-8 ' . escapeshellarg($absPath) . ' - 2>' . (stripos(PHP_OS, 'WIN') === 0 ? 'NUL' : '/dev/null');
                    $out = @shell_exec($cmd);
                    if (is_string($out) && mb_strlen(trim($out), 'UTF-8') >= 30) {
                        return trim($out);
                    }
                }
            }
            // 2. Fallback pure-PHP PDF extractor
            return pkl_extract_text_from_pdf_pure($absPath);
        }

        if ($ext === 'doc') {
            $raw = @file_get_contents($absPath);
            if ($raw === false) return '';
            // Ambil rentang teks terbaca dari file DOC biner
            if (preg_match_all('/[A-Za-z0-9][A-Za-z0-9 ,.\-\/\(\)\:\;\n\r]{12,}/', $raw, $m)) {
                return trim(implode(' ', $m[0]));
            }
            return '';
        }

        return '';
    }
}

if (!function_exists('pkl_normalize_words')) {
    function pkl_normalize_words(string $text): array
    {
        $t = mb_strtolower($text, 'UTF-8');
        $t = preg_replace('/[^a-z0-9]+/u', ' ', $t);
        $t = trim((string)$t);
        if ($t === '') return [];
        $words = preg_split('/\s+/', $t);
        return is_array($words) ? $words : [];
    }
}

if (!function_exists('pkl_build_shingles')) {
    /**
     * Bangun peta hash -> frasa (N-gram 5 kata), abaikan frasa template sampul umum.
     */
    function pkl_build_shingles(array $words, int $k = 5): array
    {
        $n = count($words);
        if ($n < $k) return [];

        $boilerplate = [
            'laporan praktik kerja lapangan',
            'laporan praktek kerja lapangan',
            'praktik kerja lapangan pkl',
            'smk negeri 1 cikampek',
            'smkn 1 cikampek',
            'dinas pendidikan provinsi jawa barat',
            'tahun pelajaran',
            'lembar pengesahan',
            'kata pengantar',
            'daftar isi',
            'daftar gambar',
            'daftar tabel',
            'daftar lampiran',
            'disusun untuk memenuhi',
            'puji syukur kehadirat',
        ];

        $shingles = [];
        for ($i = 0; $i <= $n - $k; $i++) {
            $phrase = implode(' ', array_slice($words, $i, $k));
            $skip = false;
            foreach ($boilerplate as $bp) {
                if (strpos($phrase, $bp) !== false) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) continue;
            $hash = md5($phrase);
            if (!isset($shingles[$hash])) {
                $shingles[$hash] = $phrase;
            }
        }
        return $shingles;
    }
}

if (!function_exists('pkl_merge_matched_passages')) {
    /**
     * Gabungkan shingle 5-kata yang saling berurutan menjadi potongan kalimat utuh yang mudah dibaca.
     */
    function pkl_merge_matched_passages(array $targetWords, array $matchedHashes, int $k = 5, int $maxPassages = 12): array
    {
        $n = count($targetWords);
        if ($n < $k || empty($matchedHashes)) return [];

        $wordHit = array_fill(0, $n, false);
        for ($i = 0; $i <= $n - $k; $i++) {
            $phrase = implode(' ', array_slice($targetWords, $i, $k));
            if (isset($matchedHashes[md5($phrase)])) {
                for ($j = 0; $j < $k; $j++) {
                    $wordHit[$i + $j] = true;
                }
            }
        }

        $passages = [];
        $seen = [];
        $i = 0;
        while ($i < $n && count($passages) < $maxPassages) {
            if (!$wordHit[$i]) {
                $i++;
                continue;
            }
            $start = $i;
            while ($i < $n && $wordHit[$i]) {
                $i++;
            }
            $len = $i - $start;
            if ($len >= $k) {
                $slice = array_slice($targetWords, $start, min($len, 45));
                $text = implode(' ', $slice) . ($len > 45 ? ' ...' : '');
                $key = md5($text);
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $passages[] = [
                        'text' => $text,
                        'word_count' => $len,
                        'start_word' => $start + 1,
                    ];
                }
            }
        }
        return $passages;
    }
}

if (!function_exists('pkl_id_stopwords')) {
    function pkl_id_stopwords(): array
    {
        static $map = null;
        if ($map !== null) return $map;
        $words = [
            'yang','dan','di','ke','dari','pada','untuk','dengan','adalah','ini','itu','dalam','sebagai','atau',
            'oleh','karena','agar','dapat','juga','tidak','telah','akan','serta','bagi','para','saat','sehingga',
            'bahwa','bisa','lebih','sangat','hanya','sudah','belum','masih','antara','melalui','terhadap','secara',
            'tentang','seperti','maupun','namun','tetapi','tapi','jika','bila','apabila','ketika','selama','setelah',
            'sebelum','harus','perlu','ada','adalah','ialah','merupakan','yaitu','yakni','kami','kita','saya','penulis',
            'anda','mereka','nya','pun','lah','kah','tersebut','lain','lainnya','semua','setiap','suatu','satu','dua',
            'tiga','empat','lima','bab','laporan','pkl','praktik','praktek','kerja','lapangan','smkn','smk','negeri',
            'cikampek','siswa','sekolah','perusahaan','industri','dudi','tahun','bulan','hari','tanggal','halaman',
        ];
        $map = array_fill_keys($words, true);
        return $map;
    }
}

if (!function_exists('pkl_filter_ml_tokens')) {
    /**
     * Ekstrak token bermakna untuk ML TF-IDF (hapus stopwords, angka murni, & token < 3 huruf).
     */
    function pkl_filter_ml_tokens(array $words, array $excludeTokens = []): array
    {
        $stop = pkl_id_stopwords();
        $out = [];
        foreach ($words as $w) {
            if (strlen($w) < 3 || ctype_digit($w)) continue;
            if (isset($stop[$w]) || isset($excludeTokens[$w])) continue;
            $out[] = $w;
        }
        return $out;
    }
}

if (!function_exists('pkl_compute_tfidf_cosine')) {
    /**
     * Hitung ML TF-IDF (Sublinear TF + Smooth IDF ala scikit-learn) & Cosine Similarity
     * antara dokumen target (indeks 0) terhadap seluruh dokumen pembanding (indeks 1..N).
     */
    function pkl_compute_tfidf_cosine(array $targetTokens, array $otherDocsTokens): array
    {
        $docCount = 1 + count($otherDocsTokens);
        if (empty($targetTokens) || empty($otherDocsTokens)) {
            return [];
        }

        // Hitung TF per dokumen dan DF global
        $tfTarget = array_count_values($targetTokens);
        $df = [];
        foreach (array_keys($tfTarget) as $term) {
            $df[$term] = 1;
        }
        $tfOthers = [];
        foreach ($otherDocsTokens as $key => $toks) {
            $tf = array_count_values($toks);
            $tfOthers[$key] = $tf;
            foreach (array_keys($tf) as $term) {
                $df[$term] = ($df[$term] ?? 0) + 1;
            }
        }

        // Smooth IDF: log((1 + N) / (1 + df)) + 1
        $idf = [];
        foreach ($df as $term => $freq) {
            $idf[$term] = log((1.0 + $docCount) / (1.0 + $freq)) + 1.0;
        }

        // Vektor TF-IDF target & L2 norm
        $vecTarget = [];
        $normTargetSq = 0.0;
        foreach ($tfTarget as $term => $cnt) {
            $w = (1.0 + log((float)$cnt)) * $idf[$term];
            $vecTarget[$term] = $w;
            $normTargetSq += $w * $w;
        }
        $normTarget = sqrt($normTargetSq);
        if ($normTarget <= 0.0) return [];

        // Cosine Similarity terhadap masing-masing dokumen pembanding
        $results = [];
        foreach ($tfOthers as $key => $tf) {
            $dot = 0.0;
            $normOthSq = 0.0;
            $sharedWeights = [];
            foreach ($tf as $term => $cnt) {
                $w = (1.0 + log((float)$cnt)) * $idf[$term];
                $normOthSq += $w * $w;
                if (isset($vecTarget[$term])) {
                    $prod = $vecTarget[$term] * $w;
                    $dot += $prod;
                    $sharedWeights[$term] = $prod;
                }
            }
            $normOth = sqrt($normOthSq);
            $cos = ($normOth > 0.0) ? ($dot / ($normTarget * $normOth)) : 0.0;
            $cosPct = round(min(100.0, max(0.0, $cos * 100.0)), 1);
            arsort($sharedWeights);
            $results[$key] = [
                'cosine_pct' => $cosPct,
                'top_terms' => array_slice(array_keys($sharedWeights), 0, 6),
            ];
        }
        return $results;
    }
}

if (!function_exists('pkl_check_laporan_plagiarism')) {
    /**
     * Cek kemiripan 1 laporan PKL terhadap seluruh laporan PKL siswa lain di database.
     */
    function pkl_check_laporan_plagiarism(mysqli $conn, int $id_laporan): array
    {
        $rootDir = dirname(__DIR__);
        $st = $conn->prepare("
            SELECT pl.*, s.nama_siswa, k.nama_kelas
            FROM pkl_laporan pl
            LEFT JOIN tb_siswa s ON s.id_siswa = pl.id_siswa
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE pl.id_laporan = ?
            LIMIT 1
        ");
        if (!$st) {
            return ['status' => 'error', 'message' => 'Gagal menyiapkan query laporan.'];
        }
        $st->bind_param('i', $id_laporan);
        $st->execute();
        $target = $st->get_result()->fetch_assoc();
        $st->close();

        if (!$target) {
            return ['status' => 'error', 'message' => 'Data laporan tidak ditemukan.'];
        }

        $targetPath = $rootDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim((string)$target['file_path'], '/\\'));
        if (!is_file($targetPath)) {
            return ['status' => 'error', 'message' => 'File laporan tidak ditemukan di server.'];
        }

        $targetText = pkl_extract_text_from_file($targetPath, (string)$target['file_ext']);
        $targetWords = pkl_normalize_words($targetText);
        $targetWordCount = count($targetWords);

        if ($targetWordCount < 15) {
            return [
                'status' => 'unreadable',
                'message' => 'Teks di dalam file laporan terlalu sedikit atau tidak terbaca (kemungkinan PDF berupa hasil scan gambar tanpa teks). Gunakan PDF hasil ekspor langsung dari Word/Google Docs atau file DOCX.',
                'target' => [
                    'id_laporan' => (int)$target['id_laporan'],
                    'judul_laporan' => (string)$target['judul_laporan'],
                    'nama_siswa' => (string)($target['nama_siswa'] ?? '-'),
                    'nama_kelas' => (string)($target['nama_kelas'] ?? '-'),
                    'file_ext' => strtoupper((string)$target['file_ext']),
                    'word_count' => $targetWordCount,
                ],
            ];
        }

        $targetShingles = pkl_build_shingles($targetWords, 5);
        if (empty($targetShingles)) {
            return [
                'status' => 'unreadable',
                'message' => 'Jumlah frasa unik di laporan terlalu sedikit untuk dianalisis.',
            ];
        }

        // Cek & terapkan Template Laporan PKL Resmi Sekolah (jika aktif di Hubin)
        $templateCheck = [
            'has_template' => false,
            'nama_template' => '',
            'file_name' => '',
            'file_path' => '',
            'compliance_pct' => 0.0,
            'found_count' => 0,
            'total_sections' => 0,
            'whitelisted_phrases' => 0,
            'sections' => [],
        ];
        if (function_exists('pkl_get_active_template')) {
            $activeTpl = pkl_get_active_template($conn);
            if ($activeTpl) {
                $templateCheck['has_template'] = true;
                $templateCheck['nama_template'] = (string)($activeTpl['nama_template'] ?? 'Template Resmi Sekolah');
                $templateCheck['file_name'] = (string)($activeTpl['file_name'] ?? '');
                $templateCheck['file_path'] = (string)($activeTpl['file_path'] ?? '');

                // 1. Whitelist frasa bawaan dari file template sekolah agar tidak dianggap plagiat antar siswa
                $tplAbsPath = $rootDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim((string)$activeTpl['file_path'], '/\\'));
                if (is_file($tplAbsPath)) {
                    $tplText = pkl_extract_text_from_file($tplAbsPath, (string)$activeTpl['file_ext']);
                    $tplWords = pkl_normalize_words($tplText);
                    if (count($tplWords) >= 5) {
                        $tplShingles = pkl_build_shingles($tplWords, 5);
                        if (!empty($tplShingles)) {
                            $beforeCnt = count($targetShingles);
                            $filtered = array_diff_key($targetShingles, $tplShingles);
                            // Jaga agar jika laporan 100% identik dengan template kosong, tetap ada frasa untuk dianalisis
                            if (!empty($filtered)) {
                                $templateCheck['whitelisted_phrases'] = $beforeCnt - count($filtered);
                                $targetShingles = $filtered;
                            }
                        }
                    }
                }

                // 2. Cek kelengkapan bagian / bab wajib sesuai template sekolah
                $rawBagian = trim((string)($activeTpl['bagian_wajib'] ?? ''));
                $bagianList = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $rawBagian))));
                if (empty($bagianList) && function_exists('pkl_default_bagian_wajib')) {
                    $bagianList = pkl_default_bagian_wajib();
                }

                $normTargetStr = ' ' . implode(' ', $targetWords) . ' ';
                $foundCnt = 0;
                $secResults = [];
                foreach ($bagianList as $secName) {
                    $secWords = pkl_normalize_words($secName);
                    $secNorm = implode(' ', $secWords);
                    $isFound = ($secNorm !== '' && strpos($normTargetStr, ' ' . $secNorm . ' ') !== false);
                    if ($isFound) $foundCnt++;
                    $secResults[] = [
                        'name' => $secName,
                        'found' => $isFound,
                    ];
                }
                $totSec = count($secResults);
                $templateCheck['sections'] = $secResults;
                $templateCheck['found_count'] = $foundCnt;
                $templateCheck['total_sections'] = $totSec;
                $templateCheck['compliance_pct'] = $totSec > 0 ? round(($foundCnt / $totSec) * 100, 1) : 100.0;
            }
        }

        $totalTargetShingles = count($targetShingles);

        // Ambil semua laporan PKL siswa lain sebagai pembanding
        $targetSiswaId = (int)$target['id_siswa'];
        $others = [];
        $stO = $conn->prepare("
            SELECT pl.id_laporan, pl.id_siswa, pl.judul_laporan, pl.file_path, pl.file_name, pl.file_ext, pl.created_at,
                   s.nama_siswa, k.nama_kelas,
                   (SELECT p.nama_perusahaan FROM data_pkl dp LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan WHERE dp.id_siswa = pl.id_siswa ORDER BY dp.id_pkl DESC LIMIT 1) AS nama_perusahaan
            FROM pkl_laporan pl
            LEFT JOIN tb_siswa s ON s.id_siswa = pl.id_siswa
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE pl.id_siswa != ?
            ORDER BY pl.created_at DESC
            LIMIT 250
        ");
        if ($stO) {
            $stO->bind_param('i', $targetSiswaId);
            if ($stO->execute()) {
                $resO = $stO->get_result();
                while ($ro = $resO->fetch_assoc()) {
                    $others[] = $ro;
                }
            }
            $stO->close();
        }

        $unionMatchedHashes = [];
        $hashToSources = [];
        $matches = [];
        $comparedCount = 0;

        // Kumpulkan teks & token ML dari dokumen pembanding untuk TF-IDF korpus
        $parsedOthers = [];
        $otherMlTokens = [];
        foreach ($others as $idxO => $oth) {
            $othPath = $rootDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim((string)$oth['file_path'], '/\\'));
            if (!is_file($othPath)) continue;

            $othText = pkl_extract_text_from_file($othPath, (string)$oth['file_ext']);
            $othWords = pkl_normalize_words($othText);
            if (count($othWords) < 15) continue;

            $comparedCount++;
            $parsedOthers[$idxO] = [
                'row' => $oth,
                'words' => $othWords,
            ];
            $otherMlTokens[$idxO] = pkl_filter_ml_tokens($othWords);
        }

        // Hitung skor ML TF-IDF Cosine Similarity pada seluruh korpus pembanding
        $targetMlTokens = pkl_filter_ml_tokens($targetWords);
        $mlScoresByIdx = pkl_compute_tfidf_cosine($targetMlTokens, $otherMlTokens);
        $mlMaxCosine = 0.0;

        foreach ($parsedOthers as $idxO => $pOth) {
            $oth = $pOth['row'];
            $othWords = $pOth['words'];
            $othShingles = pkl_build_shingles($othWords, 5);

            $common = !empty($othShingles) ? array_intersect_key($targetShingles, $othShingles) : [];
            $commonCount = count($common);
            $exactSimPct = $commonCount > 0 ? round(($commonCount / $totalTargetShingles) * 100, 1) : 0.0;

            $mlCosPct = (float)($mlScoresByIdx[$idxO]['cosine_pct'] ?? 0.0);
            $topTerms = $mlScoresByIdx[$idxO]['top_terms'] ?? [];
            if ($mlCosPct > $mlMaxCosine) {
                $mlMaxCosine = $mlCosPct;
            }

            if ($commonCount > 0) {
                $srcLabel = trim((string)($oth['nama_siswa'] ?: '-')) . (!empty($oth['nama_kelas']) ? ' (' . $oth['nama_kelas'] . ')' : '');
                foreach ($common as $h => $_p) {
                    $unionMatchedHashes[$h] = true;
                    if (!isset($hashToSources[$h])) $hashToSources[$h] = [];
                    if (!in_array($srcLabel, $hashToSources[$h], true)) {
                        $hashToSources[$h][] = $srcLabel;
                    }
                }
            }

            // Gabungan Hybrid per dokumen (Exact Copy + ML Parafrase TF-IDF)
            $hybridDocPct = round(max($exactSimPct, ($exactSimPct * 0.6) + ($mlCosPct * 0.4)), 1);

            if ($exactSimPct >= 1.0 || $mlCosPct >= 20.0) {
                $mergedPassages = $commonCount > 0 ? pkl_merge_matched_passages($targetWords, $common, 5, 12) : [];
                $samples = !empty($mergedPassages)
                    ? array_map(function ($p) { return $p['text']; }, array_slice($mergedPassages, 0, 4))
                    : array_values(array_slice($common, 0, 4));
                $matches[] = [
                    'id_laporan' => (int)$oth['id_laporan'],
                    'nama_siswa' => (string)($oth['nama_siswa'] ?: '-'),
                    'nama_kelas' => (string)($oth['nama_kelas'] ?: '-'),
                    'nama_perusahaan' => (string)($oth['nama_perusahaan'] ?: '-'),
                    'judul_laporan' => (string)$oth['judul_laporan'],
                    'file_path' => (string)$oth['file_path'],
                    'created_at' => (string)$oth['created_at'],
                    'similarity' => $hybridDocPct,
                    'exact_similarity' => $exactSimPct,
                    'ml_cosine' => $mlCosPct,
                    'top_terms' => $topTerms,
                    'matched_phrases' => $commonCount,
                    'samples' => $samples,
                    'passages' => $mergedPassages,
                ];
            }
        }

        // Bangun ringkasan seluruh potongan kalimat identik lintas dokumen beserta sumber pemiliknya
        $overallPassagesRaw = pkl_merge_matched_passages($targetWords, $unionMatchedHashes, 5, 20);
        $overallPassages = [];
        foreach ($overallPassagesRaw as $op) {
            $opWords = explode(' ', str_replace(' ...', '', $op['text']));
            $srcs = [];
            for ($wi = 0; $wi <= count($opWords) - 5; $wi++) {
                $h = md5(implode(' ', array_slice($opWords, $wi, 5)));
                if (!empty($hashToSources[$h])) {
                    foreach ($hashToSources[$h] as $sn) {
                        if (!in_array($sn, $srcs, true)) $srcs[] = $sn;
                    }
                }
            }
            $overallPassages[] = [
                'text' => $op['text'],
                'word_count' => $op['word_count'],
                'start_word' => $op['start_word'],
                'sources' => array_slice($srcs, 0, 5),
            ];
        }

        usort($matches, function ($a, $b) {
            return $b['similarity'] <=> $a['similarity'];
        });
        $matches = array_slice($matches, 0, 10);

        $exactOverallScore = round((count($unionMatchedHashes) / $totalTargetShingles) * 100, 1);
        $mlMaxCosine = round($mlMaxCosine, 1);
        // Skor Hybrid akhir: menjaga exact copy 100% tetap 100%, sekaligus mengangkat deteksi parafrase dari ML TF-IDF Cosine
        $overallScore = round(max($exactOverallScore, ($exactOverallScore * 0.6) + ($mlMaxCosine * 0.4)), 1);
        $now = date('Y-m-d H:i:s');

        // Simpan skor hasil pengecekan ke tabel pkl_laporan
        if ($stUpd = @$conn->prepare("UPDATE pkl_laporan SET plagiarisme_skor = ?, plagiarisme_checked_at = ? WHERE id_laporan = ?")) {
            $stUpd->bind_param('dsi', $overallScore, $now, $id_laporan);
            $stUpd->execute();
            $stUpd->close();
        }

        $kategori = $overallScore > 35.0
            ? ['label' => 'Indikasi Plagiarisme Tinggi', 'level' => 'danger']
            : ($overallScore > 15.0
                ? ['label' => 'Waspada (Kemiripan Sedang)', 'level' => 'warning']
                : ['label' => 'Aman / Orisinal', 'level' => 'success']);

        $targetExtLower = strtolower((string)$target['file_ext']);
        $extractorMethod = 'Dokumen Teks';
        if ($targetExtLower === 'docx') {
            $extractorMethod = class_exists('ZipArchive') ? 'DOCX XML Parser (ZipArchive)' : 'DOCX XML Parser (Pure-PHP ZIP)';
        } elseif ($targetExtLower === 'pdf') {
            $hasPdfToText = false;
            if (function_exists('shell_exec') && stripos((string)ini_get('disable_functions'), 'shell_exec') === false) {
                $cmdTest = 'pdftotext -v 2>&1';
                $vOut = @shell_exec($cmdTest);
                if (is_string($vOut) && stripos($vOut, 'pdftotext') !== false) {
                    $hasPdfToText = true;
                }
            }
            $extractorMethod = $hasPdfToText ? 'PDF Text Extractor (pdftotext)' : 'PDF Text Extractor (Pure-PHP FlateDecode)';
        } elseif ($targetExtLower === 'doc') {
            $extractorMethod = 'DOC Binary Text Extractor';
        }

        return [
            'status' => 'success',
            'overall_score' => $overallScore,
            'exact_score' => $exactOverallScore,
            'ml_cosine_score' => $mlMaxCosine,
            'kategori' => $kategori,
            'checked_at' => $now,
            'compared_count' => $comparedCount,
            'methodology' => [
                'sistem' => 'Mesin Cek Plagiarisme Hybrid ML Internal E-Poin (Server-Side PHP, Offline/Lokal)',
                'algoritma' => 'Hybrid: N-Gram Shingling (5 Kata) + Machine Learning TF-IDF & Cosine Similarity',
                'ekstraktor' => $extractorMethod,
                'basis_pembanding' => 'Seluruh laporan PKL siswa lain di database E-Poin (maks. 250 dokumen terbaru)',
                'filter_whitelist' => 'Stopwords Bahasa Indonesia + normalisasi teks + pengecualian frasa sampul umum & Template Resmi Sekolah',
                'ambang_batas' => '≤15% Aman/Orisinal | 15,1%–35% Waspada | >35% Indikasi Plagiarisme Tinggi',
            ],
            'target' => [
                'id_laporan' => (int)$target['id_laporan'],
                'judul_laporan' => (string)$target['judul_laporan'],
                'nama_siswa' => (string)($target['nama_siswa'] ?? '-'),
                'nama_kelas' => (string)($target['nama_kelas'] ?? '-'),
                'file_ext' => strtoupper((string)$target['file_ext']),
                'word_count' => $targetWordCount,
                'total_phrases' => $totalTargetShingles,
            ],
            'matches' => $matches,
            'overall_passages' => $overallPassages,
            'template_check' => $templateCheck,
        ];
    }
}
