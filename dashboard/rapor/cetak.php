
<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/capaian_helper.php';

// === Muat helper kategori (tahan banting: tidak 500 bila file hilang di server) ===
$km_path = '../../config/kategori_mapel.php';
if (file_exists($km_path)) {
    require_once $km_path;
} else {
    $GLOBALS['has_kategori_col'] = true;
    if (!function_exists('kategori_mapel')) {
        function kategori_mapel($nama_mapel) { return 'umum'; }
    }
    if (!function_exists('kategori_mapel_row')) {
        function kategori_mapel_row($mapel_row) {
            if (isset($mapel_row['kategori']) && in_array($mapel_row['kategori'], ['umum', 'jurusan', 'pilihan'], true)) {
                return $mapel_row['kategori'];
            }
            return kategori_mapel($mapel_row['nama_mapel']);
        }
    }
}

// === Deteksi kolom `kategori` (kompatibilitas server yang belum menjalankan migrasi) ===
$res_kol = $conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'");
$GLOBALS['has_kategori_col'] = ($res_kol && $res_kol->num_rows > 0);

// Cek login dan role (hanya walas dan admin yang bisa cetak)
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['walas', 'admin'])) {
    header('Location: ../../login.php');
    exit;
}

// Ambil tahun ajaran aktif dari tb_tahun_ajaran
$tahun_aktif = $conn->query("SELECT tahun_ajaran AS tahun_pelajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
$tahun_aktif_data = $tahun_aktif ? $tahun_aktif->fetch_assoc() : null;
$selected_tahun = isset($_GET['tahun_pelajaran']) ? $_GET['tahun_pelajaran'] : (is_array($tahun_aktif_data) && isset($tahun_aktif_data['tahun_pelajaran']) ? $tahun_aktif_data['tahun_pelajaran'] : '');
$selected_semester = isset($_GET['semester']) ? (int)$_GET['semester'] : 1;
$selected_kelas = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$selected_id_siswa = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
$is_rapor_tengah_semester = ($_GET['jenis_rapor'] ?? '') === 'tengah_semester';

// Ambil data sekolah (untuk kop surat). Fallback dipakai bila tabel belum tersedia.
$sekolah_result = $conn->query("SELECT * FROM tb_sekolah LIMIT 1");
$sekolah = $sekolah_result ? $sekolah_result->fetch_assoc() : null;

// --- Identitas sekolah (fallback bila tabel tb_sekolah belum tersedia / kosong) ---
$nama_sekolah   = ($sekolah && !empty($sekolah['nama_sekolah'])) ? $sekolah['nama_sekolah'] : 'SMKN 1 CIKAMPEK';
$alamat_sekolah = ($sekolah && !empty($sekolah['alamat'])) ? $sekolah['alamat'] : 'Jl. Sukamanah Timur , Cikampek Barat';
$nama_kepala    = 'Jaka Slamet Riyadi, S.Pd, M.Pd';
$nip_kepala     = '196701191990031005';
$jabatan_kepala = 'Kepala SMKN 1 Cikampek';

// --- Wali Kelas untuk kelas yang dipilih (untuk blok tanda tangan) ---
$walas_nama = '';
$walas_nip  = '';
if ($selected_kelas > 0) {
    $walas_stmt = $conn->prepare("SELECT g.nama_guru, g.nip FROM tb_walas w JOIN guru g ON w.id_guru = g.id_guru WHERE w.id_kelas = ? LIMIT 1");
    if ($walas_stmt) {
        $walas_stmt->bind_param('i', $selected_kelas);
        $walas_stmt->execute();
        $walas_row = $walas_stmt->get_result()->fetch_assoc();
        $walas_stmt->close();
        if ($walas_row) {
            $walas_nama = $walas_row['nama_guru'];
            $walas_nip  = !empty($walas_row['nip']) ? $walas_row['nip'] : '';
        }
    }
}

// --- Helper: fase kurikulum merdeka (X = E, XI/XII = F) ---
function fase_siswa($nama_kelas) {
    $nk = strtolower(preg_replace('/\s+/', '', (string)$nama_kelas));
    if (strpos($nk, 'xii') === 0) return 'F';
    if (strpos($nk, 'xi') === 0) return 'F';
    if (strpos($nk, 'x') === 0) return 'E';
    return 'F'; // Default
}
// --- Helper: tanggal dalam bahasa Indonesia (contoh: 24 Juni 2026) ---
// Menerima tanggal DB opsional (YYYY-MM-DD); jika kosong memakai tanggal hari ini.
function tanggal_id($tgl_db = null) {
    static $bulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    if ($tgl_db && ($t = strtotime($tgl_db))) {
        $j = (int)date('j', $t);
        $n = (int)date('n', $t);
        $y = date('Y', $t);
    } else {
        $j = (int)date('j');
        $n = (int)date('n');
        $y = date('Y');
    }
    return $j . ' ' . $bulan[$n] . ' ' . $y;
}

// --- Tanggal titi mangsa rapor (dari tb_setting_rapor; fallback tanggal hari ini) ---
$tanggal_rapor_db = null;
$res_tgl_rapor = $conn->query("SELECT tanggal_rapor FROM tb_setting_rapor LIMIT 1");
if ($res_tgl_rapor) {
    $row_tgl_rapor = $res_tgl_rapor->fetch_assoc();
    if ($row_tgl_rapor && !empty($row_tgl_rapor['tanggal_rapor'])) {
        $tanggal_rapor_db = $row_tgl_rapor['tanggal_rapor'];
    }
}
// --- Helper: format nilai akhir (selalu bulat dengan round) ---
function format_nilai($nilai) {
    if ($nilai === null || trim((string) $nilai) === '' || trim((string) $nilai) === '-' || !is_numeric($nilai)) return '-';
    $v = (float) $nilai;
    return number_format(round($v), 0, '.', '');
}
// --- Helper: predikat (predikat sederhana sebagai pengganti capaian kompetensi verbal) ---
function predikat_rapor($nilai) {
    if ($nilai === null || $nilai === '') return '-';
    if ($nilai >= 90) return 'A';
    if ($nilai >= 80) return 'B+';
    if ($nilai >= 70) return 'B';
    if ($nilai >= 60) return 'C+';
    if ($nilai >= 50) return 'C';
    return 'D';
}
// --- Helper: format nama menjadi Title Case (awal tiap kata huruf besar, lainnya kecil) ---
// Bagian gelar setelah koma dipertahankan bila sudah campuran huruf besar/kecil (mis. S.Pd., M.Pd., S.ST.)
function format_nama_title($nama) {
    $nama = trim((string) $nama);
    if ($nama === '') return '';
    $toTitle = function ($text) {
        $lower = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        return preg_replace_callback('/(?<=^|[\s.\-\/])\p{L}/u', function ($m) {
            return function_exists('mb_strtoupper') ? mb_strtoupper($m[0], 'UTF-8') : strtoupper($m[0]);
        }, $lower);
    };
    $commaPos = strpos($nama, ',');
    if ($commaPos === false) {
        return $toTitle($nama);
    }
    $bagianNama  = substr($nama, 0, $commaPos);
    $bagianGelar = substr($nama, $commaPos);
    $hasLower    = preg_match('/[a-z]/', $bagianGelar) === 1;
    $gelarFinal  = $hasLower ? $bagianGelar : $toTitle($bagianGelar);
    return $toTitle($bagianNama) . $gelarFinal;
}

// Query data rapor
$where = [];
// Dapatkan group_key dan hitung semester_aktual terlebih dahulu sebelum buat query
$group_key = '';
$semester_aktual = $selected_semester; // Default
if ($selected_kelas) {
    $kelas_stmt = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
    $kelas_stmt->bind_param("i", $selected_kelas);
    $kelas_stmt->execute();
    $kelas_result = $kelas_stmt->get_result();
    $kelas_data = $kelas_result->fetch_assoc();
    $kelas_stmt->close();
    
    $semester_aktual = $selected_semester; // Default: sama dengan semester yang dipilih (untuk kelas X)
    $tingkat_kelas = ''; // Inisialisasi variabel untuk digunakan nanti
    if ($kelas_data && preg_match('/^(X|XI|XII)-([A-Z]+)/i', $kelas_data['nama_kelas'], $matches)) {
          $tingkat = strtoupper($matches[1]);
          $kode_jurusan = strtoupper($matches[2]);
          $group_key = $tingkat . '-' . $kode_jurusan;
          $tingkat_kelas = $tingkat; // Assign ke variabel yang akan dipakai untuk capaian
          
          // Hitung semester aktual untuk query database (X=1-2, XI=3-4, XII=5-6)
          if ($tingkat === 'X') {
              $semester_aktual = $selected_semester; // X: 1, 2
          } elseif ($tingkat === 'XI') {
              $semester_aktual = $selected_semester + 2; // XI: 3, 4
          } elseif ($tingkat === 'XII') {
              $semester_aktual = $selected_semester + 4; // XII: 5, 6
          }
      }
}

// Sekarang buat parameter query dengan semester_aktual yang benar
$where = [];
$params = [];
$types = '';
$types = '';

if ($selected_tahun) {
    $where[] = "ln.tahun_pelajaran = ?";
    $params[] = $selected_tahun;
    $types .= 's';
}
if ($semester_aktual) {
    $where[] = "ln.semester = ?";
    $params[] = $semester_aktual;
    $types .= 'i';
}
if ($selected_kelas) {
    $where[] = "s.id_kelas = ?";
    $params[] = $selected_kelas;
    $types .= 'i';
}
if ($selected_id_siswa > 0) {
    $where[] = "s.id_siswa = ?";
    $params[] = $selected_id_siswa;
    $types .= 'i';
}

$where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Query untuk mendapatkan semua siswa di kelas yang dipilih
$siswa_sql = "SELECT 
                s.id_siswa,
                s.nama_siswa,
                s.nis,
                COALESCE(
                    NULLIF(TRIM(s.nisn), ''),
                    (SELECT NULLIF(TRIM(d.nisn), '')
                     FROM dapodik_siswa d
                     WHERE (s.nis IS NOT NULL AND TRIM(s.nis) != '' AND TRIM(d.nipd) = TRIM(s.nis))
                        OR LOWER(TRIM(d.nama)) = LOWER(TRIM(s.nama_siswa))
                        OR REPLACE(REPLACE(REPLACE(REPLACE(LOWER(TRIM(d.nama)), '`', ''), '''', ''), '’', ''), ' ', '')
                           = REPLACE(REPLACE(REPLACE(REPLACE(LOWER(TRIM(s.nama_siswa)), '`', ''), '''', ''), '’', ''), ' ', '')
                     ORDER BY CASE
                         WHEN (s.nis IS NOT NULL AND TRIM(s.nis) != '' AND TRIM(d.nipd) = TRIM(s.nis)) THEN 0
                         WHEN LOWER(TRIM(d.nama)) = LOWER(TRIM(s.nama_siswa)) THEN 1
                         ELSE 2
                     END
                     LIMIT 1),
                    ''
                ) AS nisn,
                s.catatan_walas,
                s.agama,
                k.nama_kelas
              FROM tb_siswa s
              JOIN tb_kelas k ON s.id_kelas = k.id_kelas";

// Gunakan LEFT JOIN agar siswa tetap muncul meskipun belum punya nilai di tb_leger_nilai
// Filter tahun dan semester dimasukkan langsung di LEFT JOIN, bukan di WHERE
$siswa_where = [];
$siswa_params = [];
$siswa_types = '';
if ($selected_tahun) {
    $siswa_sql .= " LEFT JOIN tb_leger_nilai ln ON ln.id_siswa = s.id_siswa AND ln.tahun_pelajaran = ?";
    $siswa_params[] = $selected_tahun;
    $siswa_types .= 's';
}
if ($semester_aktual) {
    // Jika sudah ada LEFT JOIN sebelumnya, tambahkan kondisi, jika tidak buat baru
    if (strpos($siswa_sql, "LEFT JOIN tb_leger_nilai") !== false) {
        $siswa_sql = str_replace("AND ln.tahun_pelajaran = ?", "AND ln.tahun_pelajaran = ? AND ln.semester = ?", $siswa_sql);
        $siswa_params[] = $semester_aktual;
        $siswa_types .= 'i';
    } else {
        $siswa_sql .= " LEFT JOIN tb_leger_nilai ln ON ln.id_siswa = s.id_siswa AND ln.semester = ?";
        $siswa_params[] = $semester_aktual;
        $siswa_types .= 'i';
    }
}

// Tambahkan kondisi id_kelas ke WHERE query siswa (karena ini kondisi dari tabel tb_kelas, bukan tb_leger_nilai)
if ($selected_kelas > 0) {
    $siswa_where[] = "k.id_kelas = ?";
    $siswa_params[] = $selected_kelas;
    $siswa_types .= 'i';
}
if ($selected_id_siswa > 0) {
    $siswa_where[] = "s.id_siswa = ?";
    $siswa_params[] = $selected_id_siswa;
    $siswa_types .= 'i';
}

// Gabungkan where clause untuk query siswa
$siswa_where_clause = !empty($siswa_where) ? "WHERE " . implode(" AND ", $siswa_where) : "";
$siswa_sql .= " " . $siswa_where_clause . " GROUP BY s.id_siswa ORDER BY k.nama_kelas, s.nama_siswa";

// Eksekusi query siswa dengan parameter yang benar
$siswa_stmt = $conn->prepare($siswa_sql);
if (!$siswa_stmt) {
    die("Gagal menyiapkan query siswa: " . $conn->error . "<br>SQL: " . htmlspecialchars($siswa_sql));
}
if (!empty($siswa_params)) {
    $siswa_stmt->bind_param($siswa_types, ...$siswa_params);
}
$siswa_stmt->execute();
$siswa_result = $siswa_stmt->get_result();
$siswa_list = [];
while ($row = $siswa_result->fetch_assoc()) {
    $siswa_list[] = $row;
}
$siswa_stmt->close();
// Hentikan eksekusi kode lama setelah ini, karena kita sudah menulis ulang seluruh query siswa
// Kode lama yang memproses $siswa_sql akan dilewati
goto lanjut_proses_mapel;
lanjut_proses_mapel:

// Query untuk mendapatkan semua mapel yang harus ditampilkan untuk grup ini (dengan urutan)
$mapel_list = [];
if (!empty($group_key)) {
    // Kolom kategori hanya di-SELECT jika memang tersedia di DB server ini
    $sel_kategori = $GLOBALS['has_kategori_col'] ? "\n                    m.kategori," : "";
    $mapel_sql = "SELECT 
                    m.id_mapel,
                    m.nama_mapel,{$sel_kategori}
                    mtj.urutan
                  FROM mapel m
                  JOIN mapel_tingkat_jurusan mtj ON m.id_mapel = mtj.id_mapel
                  WHERE mtj.group_key = ?
                  ORDER BY mtj.urutan ASC, m.nama_mapel";
    $mapel_stmt = $conn->prepare($mapel_sql);
    if ($mapel_stmt) {
        $mapel_stmt->bind_param("s", $group_key);
        $mapel_stmt->execute();
        $mapel_result = $mapel_stmt->get_result();
        while ($row = $mapel_result->fetch_assoc()) {
            $mapel_list[] = $row;
        }
        $mapel_stmt->close();
    }
}

// Mapping agama siswa ke id mapel agama yang sesuai
$agama_mapel_map = [
    'islam' => ['nama_kata_kunci' => 'agama islam', 'id_mapel' => null],
    'kristen' => ['nama_kata_kunci' => 'agama kristen', 'id_mapel' => null],
    'katolik' => ['nama_kata_kunci' => 'agama katolik', 'id_mapel' => null],
    'hindu' => ['nama_kata_kunci' => 'agama hindu', 'id_mapel' => null],
    'budha' => ['nama_kata_kunci' => 'agama budha', 'id_mapel' => null]
];

// Cari id mapel untuk setiap agama dari daftar mapel yang ada
foreach ($mapel_list as $mapel) {
    $nama_mapel_lower = strtolower($mapel['nama_mapel']);
    foreach ($agama_mapel_map as $agama => $info) {
        if (strpos($nama_mapel_lower, $info['nama_kata_kunci']) !== false) {
            $agama_mapel_map[$agama]['id_mapel'] = $mapel['id_mapel'];
            break;
        }
    }
}

// Daftar mapel HANYA mengikuti settingan "Mapel Per Tingkat Kelas" di pages/data_pelajaran.php.
// Jika grup (tingkat-jurusan) dari kelas belum di-setting di mapel_tingkat_jurusan,
// maka mapel_list tetap kosong sehingga tidak ada mapel yang muncul sampai grup di-setting.
// (Tidak ada fallback ke semua mapel.)

// Ambil tingkat dari kelas yang dipilih untuk mengambil capaian yang sesuai
$tingkat_kelas = '';
if ($selected_kelas) {
    // Query nama kelas untuk menghitung $tingkat_kelas dengan benar
    $kelas_stmt = $conn->prepare("SELECT nama_kelas FROM tb_kelas WHERE id_kelas = ?");
    $kelas_stmt->bind_param("i", $selected_kelas);
    $kelas_stmt->execute();
    $kelas_row = $kelas_stmt->get_result()->fetch_assoc();
    $kelas_stmt->close();
    
    if ($kelas_row && preg_match('/^(X|XI|XII)-([A-Z]+)/i', $kelas_row['nama_kelas'], $matches)) {
        $tingkat_kelas = strtoupper($matches[1]); // X, XI, XII
    }
}

// Ambil semua data capaian dari database yang sesuai dengan tingkat kelas DAN semester_aktual (sama seperti index.php)
$capaian_mapel = [];
if (!empty($tingkat_kelas) && !empty($semester_aktual)) {
    $capaian_stmt = $conn->prepare("SELECT id_mapel, kategori, keterangan FROM mapel_capaian_kompetensi WHERE tingkat_kelas = ? AND semester_aktual = ? ORDER BY id_mapel, kategori ASC, urutan ASC");
    $capaian_stmt->bind_param("si", $tingkat_kelas, $semester_aktual);
    $capaian_stmt->execute();
    $capaian_result = $capaian_stmt->get_result();
    while ($row = $capaian_result->fetch_assoc()) {
        $capaian_mapel[$row['id_mapel']][] = $row;
    }
    $capaian_stmt->close();
}

// Query untuk mendapatkan semua nilai yang ada
$nilai_sql = "SELECT 
                ln.id_siswa,
                ln.id_pelajaran,
                ln.nilai
              FROM tb_leger_nilai ln
              LEFT JOIN tb_siswa s ON ln.id_siswa = s.id_siswa
              $where_clause";
$nilai_stmt = $conn->prepare($nilai_sql);
if (!$nilai_stmt) {
    die("Gagal menyiapkan query nilai: " . $conn->error . "<br>SQL: " . htmlspecialchars($nilai_sql));
}
if (!empty($params)) {
    // Query nilai memakai seluruh kondisi parameter yang sama (tahun, semester, kelas).
    $nilai_stmt->bind_param($types, ...$params);
}
$nilai_stmt->execute();
$nilai_result = $nilai_stmt->get_result();
$nilai_list = [];
while ($row = $nilai_result->fetch_assoc()) {
    $nilai_list[$row['id_siswa']][$row['id_pelajaran']] = $row['nilai'];
}
$nilai_stmt->close();

// Ambil data absensi (override + agregat harian) untuk seluruh siswa via helper bersama.
// Memakai $selected_semester agar konsisten dengan input di index.php. (1 query agregat, bukan N+1)
$absensi_list = hitung_absensi_kelas($conn, $siswa_list, $selected_tahun, $semester_aktual);

// Setelah mengambil $siswa_list, kita tambahkan mapel dan nilai untuk setiap siswa
foreach ($siswa_list as &$siswa) {
    $siswa['mapel'] = [];
    // Ambil agama siswa, default ke 'islam' jika kolom belum ada atau null
    $agama_siswa = strtolower($siswa['agama'] ?? 'islam');
    
    // Daftar id mapel agama yang harus ditampilkan untuk siswa ini
    $allowed_agama_mapel_ids = [];
    if (isset($agama_mapel_map[$agama_siswa]) && $agama_mapel_map[$agama_siswa]['id_mapel'] !== null) {
        $allowed_agama_mapel_ids[] = $agama_mapel_map[$agama_siswa]['id_mapel'];
    }
    
    // Inisialisasi mapel, TAPI filter mapel agama yang tidak sesuai
    foreach ($mapel_list as $mapel) {
        // Cek apakah mapel ini adalah mapel agama yang tidak diizinkan untuk siswa ini
        $is_agama_mapel = false;
        foreach ($agama_mapel_map as $agama => $info) {
            if ($mapel['id_mapel'] == $info['id_mapel']) {
                $is_agama_mapel = true;
                // Jika ini mapel agama, cek apakah diizinkan
                if (!in_array($mapel['id_mapel'], $allowed_agama_mapel_ids)) {
                    // Lewati mapel agama yang tidak sesuai
                    continue 2; // Lanjut ke mapel berikutnya di loop utama
                }
                break;
            }
        }
        
        // Jika bukan mapel agama, atau mapel agama yang diizinkan, tambahkan ke daftar
        $siswa['mapel'][$mapel['id_mapel']] = [
            'id_mapel' => $mapel['id_mapel'],
            'nama_mapel' => $mapel['nama_mapel'],
            'urut' => $mapel['urutan'],
            'kategori' => kategori_mapel_row($mapel),
            'nilai' => null
        ];
    }
    // Isi nilai dari database jika ada
    if (!empty($nilai_list[$siswa['id_siswa']])) {
        foreach ($nilai_list[$siswa['id_siswa']] as $id_mapel => $nilai) {
            if (isset($siswa['mapel'][$id_mapel])) {
                $siswa['mapel'][$id_mapel]['nilai'] = $nilai;
            }
        }
    }
    // Tambahkan data absensi - PASTIKAN SELALU TERSEDIA!
    if (isset($absensi_list[$siswa['id_siswa']])) {
        $siswa['absensi'] = $absensi_list[$siswa['id_siswa']];
    } else {
        // Jika tidak ada data absensi sama sekali, set default 0
        $siswa['absensi'] = [
            'sakit' => 0,
            'izin' => 0,
            'alfa' => 0
        ];
    }
    // Ubah dari associative array ke indexed array agar bisa di-loop dengan urutan yang benar
    $siswa['mapel'] = array_values($siswa['mapel']);
    // Urutkan berdasarkan urutan mapel
    usort($siswa['mapel'], function($a, $b) {
        return $a['urut'] - $b['urut'];
    });
}
unset($siswa);

// Susun data rapor dengan semua mapel (termasuk yang belum punya nilai)
$data_rapor = [];
foreach ($siswa_list as $siswa) {
    $data_rapor[$siswa['id_siswa']]['data_siswa'] = [
        'nama_siswa' => $siswa['nama_siswa'],
        'nis' => $siswa['nis'],
        'nisn' => $siswa['nisn'],
        'nama_kelas' => $siswa['nama_kelas'],
        'catatan_walas' => $siswa['catatan_walas'] ?? ''
    ];
    $data_rapor[$siswa['id_siswa']]['mapel'] = $siswa['mapel'];
    $data_rapor[$siswa['id_siswa']]['ekstrakurikuler'] = [];
    $data_rapor[$siswa['id_siswa']]['kokurikuler'] = [];
    // TAMBAHKAN DATA ABSENSI KE DALAM $data_rapor!
    $data_rapor[$siswa['id_siswa']]['absensi'] = $siswa['absensi'];
}

// Tampilkan nilai ekstrakurikuler hanya untuk periode rapor yang dipilih.
$id_siswa_rapor = array_map('intval', array_keys($data_rapor));
if ($selected_tahun !== '' && !empty($id_siswa_rapor)) {
    $placeholders = implode(',', array_fill(0, count($id_siswa_rapor), '?'));
    $ekskul_sql = "SELECT se.id_siswa, se.id_ekstrakurikuler, e.nama_ekstra,
                          se.nilai,
                          COALESCE(NULLIF(TRIM(se.deskripsi), ''), e.deskripsi, '') AS deskripsi
                   FROM siswa_ekstrakurikuler se
                   JOIN tb_ekstrakurikuler e ON e.id = se.id_ekstrakurikuler
                   WHERE se.tahun_pelajaran = ? AND se.semester = ?
                     AND se.id_siswa IN ($placeholders)
                   ORDER BY se.id_siswa, e.nama_ekstra";
    $ekskul_stmt = $conn->prepare($ekskul_sql);
    if (!$ekskul_stmt) {
        die("Gagal menyiapkan query ekstrakurikuler: " . $conn->error);
    }

    $ekskul_params = array_merge([$selected_tahun, $selected_semester], $id_siswa_rapor);
    $ekskul_types = 'si' . str_repeat('i', count($id_siswa_rapor));
    $ekskul_stmt->bind_param($ekskul_types, ...$ekskul_params);
    if (!$ekskul_stmt->execute()) {
        die("Gagal mengambil nilai ekstrakurikuler: " . $ekskul_stmt->error);
    }

    $ekskul_result = $ekskul_stmt->get_result();
    while ($row = $ekskul_result->fetch_assoc()) {
        $data_rapor[$row['id_siswa']]['ekstrakurikuler'][] = $row;
    }
    $ekskul_stmt->close();

    // Ambil data Kokurikuler siswa untuk periode rapor yang dipilih (mendukung semester 1-6 maupun paritas Ganjil=1 / Genap=2)
    require_once __DIR__ . '/../../includes/kokurikuler_db.php';
    kokurikuler_ensure_tables($conn);
    $koku_sem_parity = (((int)$selected_semester % 2) === 1) ? 1 : 2;
    $koku_sql = "SELECT sk.id_siswa, sk.id_kokurikuler, tk.nama_kegiatan,
                        COALESCE(NULLIF(TRIM(sk.keterangan), ''), tk.deskripsi_default, '') AS keterangan
                 FROM siswa_kokurikuler sk
                 JOIN tb_kokurikuler tk ON tk.id = sk.id_kokurikuler
                 WHERE sk.tahun_pelajaran = ?
                   AND (sk.semester = ? OR sk.semester = ?)
                   AND sk.id_siswa IN ($placeholders)
                 ORDER BY sk.id_siswa, tk.nama_kegiatan ASC";
    $koku_stmt = @$conn->prepare($koku_sql);
    if ($koku_stmt) {
        $koku_params = array_merge([$selected_tahun, (int)$selected_semester, $koku_sem_parity], $id_siswa_rapor);
        $koku_types = 'sii' . str_repeat('i', count($id_siswa_rapor));
        $koku_stmt->bind_param($koku_types, ...$koku_params);
        if ($koku_stmt->execute()) {
            $koku_result = $koku_stmt->get_result();
            $koku_seen = [];
            while ($rk = $koku_result->fetch_assoc()) {
                $kkey = $rk['id_siswa'] . '_' . $rk['id_kokurikuler'];
                if (!isset($koku_seen[$kkey])) {
                    $koku_seen[$kkey] = true;
                    $data_rapor[$rk['id_siswa']]['kokurikuler'][] = $rk;
                }
            }
        }
        $koku_stmt->close();
    }
}

// Hentikan eksekusi query lama karena kita sudah ambil data dengan cara baru
$stmt = null;

// Logika pengambilan data sudah diperbarui di atas untuk menampilkan semua mapel termasuk yang belum punya nilai
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?= $is_rapor_tengah_semester ? 'Rapor Tengah Semester' : 'Cetak Rapor' ?> - <?= htmlspecialchars($selected_tahun) ?> Semester <?= $selected_semester ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @page {
            size: 215mm 330mm; /* Ukuran kertas F4 (Folio) */
            margin: 10mm 10mm 22mm 10mm;
            @bottom-right {
                content: "Halaman " counter(page);
                font: 11px 'Times New Roman', serif;
            }
        }
        .footer-rapor {
            position: fixed;
            bottom: 0mm;
            left: 10mm;
            right: 45mm;
            padding-top: 2mm;
            background: #fff;
            font-size: 11px;
            text-align: left;
            font-family: 'Times New Roman', serif;
            z-index: 2;
        }
        .watermark-rapor {
            position: fixed;
            top: 50%;
            left: 50%;
            width: 115mm;
            height: auto;
            transform: translate(-50%, -50%);
            opacity: 0.14;
            mix-blend-mode: multiply;
            pointer-events: none;
            z-index: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        /* Kontainer rapor melebar penuh sesuai area cetak F4 (215mm - 2x10mm = 195mm) */
        .rapor-container { position: relative; z-index: 1; max-width: 195mm; padding: 1mm 2mm 10mm 2mm; margin: 0 auto; }
        * { box-sizing: border-box; }
        body { font-family: 'Times New Roman', serif; color: #000; background: #fff; margin: 0; padding: 0; }
        .no-print { display: block; }

        .rapor-siswa { page-break-after: always; }
        .rapor-siswa:last-child { page-break-after: auto; }

        .judul-rapor { text-align: center; font-size: 18px; font-weight: bold; letter-spacing: 1.5px; margin: -6px 0 6px 0; }
        .kop-rapor {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 6px;
            margin-bottom: 10px;
            border-bottom: 3px solid #000;
            position: relative;
        }
        .kop-rapor::after {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            bottom: -5px;
            border-bottom: 1px solid #000;
        }
        .kop-rapor-spacer {
            width: 82px;
            flex-shrink: 0;
        }
        .kop-rapor-logo {
            width: 82px;
            height: 82px;
            object-fit: contain;
            flex-shrink: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .kop-rapor-text {
            flex: 1;
            text-align: center;
            line-height: 1.25;
        }
        .kop-rapor-sekolah {
            font-size: 16pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }
        .kop-rapor-judul {
            font-size: 16pt;
            font-weight: bold;
            letter-spacing: 0.8px;
            margin-top: 1px;
        }
        .kop-rapor-ta {
            font-size: 13pt;
            font-weight: normal;
            margin-top: 1px;
        }

        table.info { width: 100%; border-collapse: collapse; margin: 0 auto 6px auto; font-size: 13px; }
        table.info td { padding: 1px 4px; vertical-align: top; }
        table.info td.kiri { width: 70px; }
        table.info td.kolom { width: 13px; text-align: center; }
        table.info td.kanan { width: 24%; }
        table.info td.isi { width: 26%; }

        table.rapor-table { width: 100%; border-collapse: collapse; font-size: 11.5px; margin-bottom: 6mm; }
        table.rapor-table thead { display: table-header-group; }
        table.rapor-table tr, table.ekskul tr { page-break-inside: avoid; break-inside: avoid; }
        table.rapor-table th, table.rapor-table td { border: 1px solid #000; padding: 3px 6px; vertical-align: top; }
        table.rapor-table th { font-weight: bold; text-align: center; }
        table.rapor-table td.no { width: 3%; text-align: center; }
        table.rapor-table td.mapelcol { width: 20%; text-align: left; }
        table.rapor-table td.nilai { width: 7%; text-align: center; }
        table.rapor-table td.capaian { width: 70%; text-align: justify; }
        .group-baris td { font-weight: bold; padding: 1px 7px; font-size: 12px; }
        table.ekskul th, table.ekskul td { border: 1px solid #000; padding: 3px 6px; vertical-align: top; }

        .seksi-h2 { font-size: 14px; font-weight: bold; text-align: center; margin: 14px 0 6px 0; }

        .kokurikuler { margin-top: 16px; }
        table.ekskul { width: 70%; border-collapse: collapse; font-size: 13px; margin: 4px auto 0 0; }
        table.ekskul th, table.ekskul td { border: 1px solid #000; padding: 5px 7px; text-align: left; }
        table.ekskul td.no { width: 8%; text-align: center; }

        .catatan { margin-top: 14px; font-size: 13px; }
        .catatan table { width: 100%; border-collapse: collapse; }
        .catatan table td { padding: 2px 4px; vertical-align: top; }
        .hadir-l { width: 58%; }
        .label-catatan { font-weight: bold; border-bottom: 1px solid #000; padding-bottom: 1px; }
        .kotak-catatan { border: 1px solid #000; min-height: 64px; padding: 6px 8px; }
        .kotak-catatan-kecil { border: 1px solid #000; min-height: 34px; padding: 4px 8px; }

        .ttd { margin-top: 26px; font-size: 13px; page-break-inside: avoid; break-inside: avoid; }
        .ttd .kolom { display: table; width: 100%; table-layout: fixed; }
        .ttd .kolom .isi-ttd { display: table-cell; width: 50%; text-align: center; vertical-align: top; padding: 0 12px; }
        .ttd .kolom .isi-ttd .atas { text-align: center; margin-bottom: 4px; }
        .ttd .kolom .isi-ttd .jabatan { text-align: center; font-weight: bold; }
        /* Nama (ttd) tetap satu baris walau panjang */
        .ttd .kolom .isi-ttd .nama { margin-top: 78px; font-weight: bold; text-decoration: underline; white-space: nowrap; }
        .ttd .kolom .isi-ttd .nip { margin-top: 2px; white-space: nowrap; }
        .ttd .ttd-kepsek-row {
            margin-top: 24px;
            text-align: center;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .ttd .ttd-kepsek-row .atas { margin-bottom: 4px; }
        .ttd .ttd-kepsek-row .jabatan { font-weight: bold; }
        .ttd .ttd-kepsek-row .nama { margin-top: 78px; font-weight: bold; text-decoration: underline; white-space: nowrap; }
        .ttd .ttd-kepsek-row .nip { margin-top: 2px; white-space: nowrap; }

        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body>
        <img class="watermark-rapor" src="../../assets/logosmknrapor.jpg" alt="" aria-hidden="true">
        <!-- Navbar Seragam untuk Semua Halaman Rapor - hanya muncul di layar, tidak saat dicetak -->
        <nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4 no-print">
            <div class="container">
                <a class="navbar-brand" href="index.php">e-Rapor</a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="navbarNav">
                    <ul class="navbar-nav ms-auto">
                        <li class="nav-item">
                            <a class="nav-link active" href="index.php">
                                <i class="bi bi-house-door"></i> Kembali ke Daftar Rapor
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
    <div class="container rapor-container">
        <?php
        // Deteksi siswa dengan rekap presensi (sakit / izin / alfa) > 5 untuk popup notifikasi
        $presensi_over_5 = [];
        $presensi_cetak_all = [];
        foreach ($data_rapor as $pid_s => $p_item) {
            $p_abs = $p_item['absensi'] ?? ['sakit' => 0, 'izin' => 0, 'alfa' => 0];
            $p_sakit = (int)($p_abs['sakit'] ?? 0);
            $p_izin  = (int)($p_abs['izin'] ?? 0);
            $p_alfa  = (int)($p_abs['alfa'] ?? 0);
            $p_row = [
                'id_siswa' => (int)$pid_s,
                'nama'     => (string)($p_item['data_siswa']['nama_siswa'] ?? 'Murid'),
                'sakit'    => $p_sakit,
                'izin'     => $p_izin,
                'alfa'     => $p_alfa,
            ];
            $presensi_cetak_all[] = $p_row;
            if ($p_sakit > 5 || $p_izin > 5 || $p_alfa > 5) {
                $presensi_over_5[] = $p_row;
            }
        }
        ?>
        <!-- Tombol cetak (hanya muncul di layar) -->
        <div class="no-print mb-3" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
            <button onclick="window.print()" class="btn btn-primary"><?= $is_rapor_tengah_semester ? 'Cetak Rapor Tengah Semester' : 'Cetak Rapor' ?></button>
            <?php if (!empty($presensi_cetak_all)): ?>
                <button type="button" onclick="bukaModalEditPresensiCetak(true)" class="btn btn-warning text-dark">Edit Presensi Cetak (Sementara)</button>
            <?php endif; ?>
            <a href="index.php?<?= htmlspecialchars(http_build_query($_GET)) ?>" class="btn btn-secondary">Kembali</a>
        </div>

        <?php if (empty($data_rapor)): ?>
        <div class="alert alert-warning no-print">
            <i class="bi bi-exclamation-triangle"></i> <strong>Tidak ada data rapor yang ditemukan.</strong><br>
            Pastikan parameter <code>id_siswa</code>, <code>kelas</code>, <code>tahun_pelajaran</code>, dan <code>semester</code> benar, dan siswa tersebut terdaftar di kelas yang dipilih pada database server ini.
        </div>
        <?php endif; ?>

        <?php foreach ($data_rapor as $id_siswa => $siswa): ?>
        <?php
            // PASTIKAN DATA ABSENSI SELALU ADA, JIKA TIDAK, SET DEFAULT 0
            if (!isset($siswa['absensi'])) {
                $siswa['absensi'] = [
                    'sakit' => 0,
                    'izin' => 0,
                    'alfa' => 0
                ];
            }
            $ds   = $siswa['data_siswa'];
            $mapel_all = $siswa['mapel'];
            $fase = fase_siswa($ds['nama_kelas']);
            $ds['absensi'] = $siswa['absensi'];
        ?>
        <div class="rapor-siswa">
             <!-- Footer halaman 1 (nilai, ketidakhadiran, catatan walas) -->
              <div class="footer-rapor">e-Rapor di cetak menggunakan aplikasi epoin | <?= htmlspecialchars(format_nama_title($ds['nama_siswa'] ?? '-')) ?> | <?= htmlspecialchars(!empty($ds['nisn']) ? $ds['nisn'] : ($ds['nis'] ?? '-')) ?></div>

            <div class="kop-rapor">
                <img class="kop-rapor-logo" src="../../assets/logo.png" alt="Logo SMKN 1 Cikampek" onerror="this.style.display='none'">
                <div class="kop-rapor-text">
                    <div class="kop-rapor-sekolah"><?= htmlspecialchars($nama_sekolah) ?></div>
                    <div class="kop-rapor-judul"><?= $is_rapor_tengah_semester ? 'RAPOR TENGAH SEMESTER' : 'LAPORAN HASIL BELAJAR' ?></div>
                    <div class="kop-rapor-ta">Tahun Ajaran <?= htmlspecialchars($selected_tahun ?? '') ?></div>
                </div>
                <div class="kop-rapor-spacer" aria-hidden="true"></div>
            </div>

            <!-- Identitas murid & sekolah -->
            <table class="info">
                <tr>
                    <td class="kiri">Nama Murid</td><td class="kolom">:</td>
                    <td class="isi"><?= htmlspecialchars(format_nama_title($ds['nama_siswa'])) ?></td>
                    <td class="kanan">Sekolah</td><td class="kolom">:</td>
                    <td class="isi"><?= htmlspecialchars($nama_sekolah) ?></td>
                </tr>
                <tr>
                    <td class="kiri">NIS/NISN</td><td class="kolom">:</td>
                    <td class="isi"><?= htmlspecialchars(($ds['nis'] ?: '-')) . ' / ' . htmlspecialchars($ds['nisn'] ?: '-') ?></td>
                    <td class="kanan">Semester</td><td class="kolom">:</td>
                    <td class="isi"><?= $semester_aktual ?></td>
                </tr>
                <tr>
                    <td class="kiri">Kelas</td><td class="kolom">:</td>
                    <td class="isi"><?= htmlspecialchars($ds['nama_kelas']) ?></td>
                    <td class="kanan">Tahun Ajaran</td><td class="kolom">:</td>
                    <td class="isi"><?= htmlspecialchars($selected_tahun) ?></td>
                </tr>
                <tr>
                    <td class="kiri">Fase</td><td class="kolom">:</td>
                    <td class="isi"><?= $fase ?></td>
                    <td class="kanan">Alamat</td><td class="kolom">:</td>
                    <td class="isi"><?= htmlspecialchars($alamat_sekolah) ?></td>
                </tr>
            </table>

            <!-- Tabel nilai -->
            <table class="rapor-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Mata Pelajaran</th>
                        <th>Nilai Akhir</th>
                        <th>Capaian Kompetensi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Tampilkan mapel per grup kategori: Umum, Jurusan, Pilihan
                    // (urutan mapel tetap mengikuti settingan urutan di data_pelajaran.php)
                    $grup_tampil = [
                        'Mata Pelajaran Umum'   => 'umum',
                        'Mata Pelajaran Jurusan' => 'jurusan',
                        'Mata Pelajaran Pilihan' => 'pilihan',
                    ];
                    $no = 1;
                    foreach ($grup_tampil as $label_grup => $kategori_grup):
                        $items_grup = array_values(array_filter($mapel_all, function ($m) use ($kategori_grup) {
                            return ($m['kategori'] ?? 'umum') === $kategori_grup;
                        }));
                        if (empty($items_grup)) continue; // lewati grup yang tidak punya mapel
                    ?>
                    <tr class="group-baris">
                        <td colspan="4"><?= htmlspecialchars($label_grup) ?></td>
                    </tr>
                    <?php 
                    $counter_jurusan = 0;
                    foreach ($items_grup as $mapel_item):
                        // Tambahkan page break setelah 2 mapel pertama di grup jurusan
                        if ($kategori_grup === 'jurusan' && $counter_jurusan === 2): ?>
                            </tbody></table><div style="page-break-before: always;"></div><table class="rapor-table"><tbody><tr class="group-baris"><td colspan="4"><?= htmlspecialchars($label_grup) ?> (Lanjutan)</td></tr>
                        <?php endif;
                    ?>
                    <tr>
                        <td class="no"><?= $no++ ?></td>
                        <td class="mapelcol"><?= htmlspecialchars($mapel_item['nama_mapel']) ?></td>
                        <td class="nilai"><?= format_nilai($mapel_item['nilai']) ?></td>
                        <td class="capaian">
                            <?php
                            $nilai_mapel = $mapel_item['nilai'] ?? null;
                            $nilai_tidak_tersedia = $nilai_mapel === null
                                || trim((string) $nilai_mapel) === ''
                                || trim((string) $nilai_mapel) === '-'
                                || (is_numeric($nilai_mapel) && (float) $nilai_mapel == 0.0);

                            if ($nilai_tidak_tersedia):
                                echo '-';
                            // Tampilkan semua narasi capaian kompetensi yang sesuai dengan semester_aktual (sama seperti index.php)
                            elseif (isset($mapel_item['id_mapel']) && isset($capaian_mapel[$mapel_item['id_mapel']])):
                                $teks_capaian = format_capaian_text($capaian_mapel[$mapel_item['id_mapel']], $nilai_mapel);
                                if ($teks_capaian !== ''):
                                    echo $teks_capaian;
                                else: ?>
                                    <small class="text-muted">Belum ada data capaian</small>
                                <?php endif;
                            else: ?>
                                <small class="text-muted">Belum ada data capaian</small>
                            <?php endif;
                            ?>
                        </td>
                    </tr>
                    <?php 
                        if ($kategori_grup === 'jurusan') $counter_jurusan++;
                    endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Kokurikuler / Proyek -->
            <div class="seksi-h2">Kokurikuler</div>
            <table class="ekskul" style="width:100%; border-collapse: collapse; font-size: 11.5px;">
                <thead>
                <tr>
                    <th style="width:3%; text-align:center;">No</th>
                    <th style="width:27%; text-align:left;">Nama Kegiatan</th>
                    <th style="width:70%; text-align:left;">Keterangan</th>
                </tr>
                </thead>
                <tbody>
                    <?php if (!empty($siswa['kokurikuler'])): ?>
                        <?php foreach ($siswa['kokurikuler'] as $kIdx => $koku): ?>
                        <tr>
                            <td class="no"><?= $kIdx + 1 ?></td>
                            <td><?= htmlspecialchars($koku['nama_kegiatan'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td><?= nl2br(htmlspecialchars($koku['keterangan'] ?: '-', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td class="no">1</td><td>&nbsp;</td><td>&nbsp;</td></tr>
                        <tr><td class="no">2</td><td>&nbsp;</td><td>&nbsp;</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- Keorganisasian dan Ekstrakurikuler -->
            <div class="seksi-h2">Keorganisasian dan Ekstrakurikuler</div>
            <table class="ekskul" style="width:100%; border-collapse: collapse; font-size: 11.5px;">
                <thead>
                <tr>
                    <th style="width:3%; text-align:center;">No</th>
                    <th style="width:27%; text-align:left;">Keorganisasian / Ekstrakurikuler</th>
                    <th style="width:15%; text-align:center;">Nilai</th>
                    <th style="width:55%; text-align:left;">Keterangan</th>
                </tr>
                </thead>
                <tbody>
                    <?php if (!empty($siswa['ekstrakurikuler'])): ?>
                        <?php foreach ($siswa['ekstrakurikuler'] as $index => $ekskul): ?>
                        <tr>
                            <td class="no"><?= $index + 1 ?></td>
                            <td><?= htmlspecialchars($ekskul['nama_ekstra'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td style="text-align:center;"><?= htmlspecialchars($ekskul['nilai'] ?: '-', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                            <td><?= nl2br(htmlspecialchars($ekskul['deskripsi'] ?: '-', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td class="no">1</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
                        <tr><td class="no">2</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>



          <!-- Page break sebelum semua blok catatan dan tanda tangan - halaman 2 dimulai di sini -->
          <div style="page-break-before: always;"></div>

          <!-- Semua blok catatan dalam satu tabel di halaman 2: ketidakhadiran, catatan wali kelas, keterangan kenaikan, tanggapan ortu -->
          <table class="catatan" style="margin-top:16px;width:100%;">
              <tr>
                  <td style="width:100%;">
                      <div class="label-catatan">Ketidakhadiran</div>
                      <table style="margin-top:6px;">
                          <tr><td style="width:130px">&nbsp;&nbsp;Sakit</td><td style="width:16px;text-align:center">:</td><td>&nbsp;&nbsp;<span id="cetak_sakit_<?= (int)$id_siswa ?>"><?= (int)($ds['absensi']['sakit'] ?? 0) ?></span> &nbsp; hari</td></tr>
                          <tr><td>&nbsp;&nbsp;Izin</td><td style="text-align:center">:</td><td>&nbsp;&nbsp;<span id="cetak_izin_<?= (int)$id_siswa ?>"><?= (int)($ds['absensi']['izin'] ?? 0) ?></span> &nbsp; hari</td></tr>
                          <tr><td>&nbsp;&nbsp;Tanpa Keterangan</td><td style="text-align:center">:</td><td>&nbsp;&nbsp;<span id="cetak_alfa_<?= (int)$id_siswa ?>"><?= (int)($ds['absensi']['alfa'] ?? 0) ?></span> &nbsp; hari</td></tr>
                      </table>
                  </td>
              </tr>
              <tr>
                  <td style="padding-top:16px;width:100%;">
                      <div class="label-catatan">Catatan Wali Kelas</div>
                      <div class="kotak-catatan" style="margin-top:6px;min-height:80px;width:100%;display:block;box-sizing:border-box;"><?= nl2br(htmlspecialchars((string)($ds['catatan_walas'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?></div>
                  </td>
              </tr>
              <tr>
                  <td style="width:100%;padding-top:16px;">
                      <div class="label-catatan">Keterangan Kenaikan Kelas</div>
                      <div class="kotak-catatan" style="margin-top:6px;min-height:64px;width:100%;display:block;box-sizing:border-box;"><?= nl2br(htmlspecialchars((string)($ds['keterangan_naik_kelas'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?></div>
                  </td>
              </tr>
              <tr>
                  <td style="width:100%;padding-top:16px;">
                      <div class="label-catatan">Tanggapan Orang Tua/Wali Murid</div>
                      <div class="kotak-catatan" style="margin-top:6px;min-height:80px;width:100%;display:block;box-sizing:border-box;"><?= nl2br(htmlspecialchars((string)($ds['tanggapan_ortu'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?></div>
                  </td>
              </tr>
          </table>

          <!-- Tanda tangan - urutan mengikuti referensi cetak_pkl.php (Kepala Sekolah di tengah bawah) -->
          <div class="ttd">
                <?php if (!$is_rapor_tengah_semester): ?>
                <div class="kolom">
                    <div class="isi-ttd">
                        <div class="atas">Mengetahui,</div>
                        <div class="jabatan">Orang Tua Murid</div>
                        <div class="nama">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</div>
                    </div>
                    <div class="isi-ttd">
                        <div class="atas">Karawang, <?= tanggal_id($tanggal_rapor_db) ?></div>
                        <div class="jabatan">Wali Kelas</div>
                        <div class="nama"><?= htmlspecialchars(format_nama_title($walas_nama)) ?></div>
                        <div class="nip"><?= !empty($walas_nip) ? 'NIP. ' . htmlspecialchars($walas_nip) : '' ?></div>
                    </div>
                </div>
                <div class="ttd-kepsek-row">
                    <div class="atas">Mengetahui,</div>
                    <div class="jabatan"><?= htmlspecialchars($jabatan_kepala) ?></div>
                    <div class="nama"><?= htmlspecialchars($nama_kepala) ?></div>
                    <div class="nip">NIP. <?= htmlspecialchars($nip_kepala) ?></div>
                </div>
                <?php else: ?>
                <div class="kolom">
                    <div class="isi-ttd" style="width:100%;">
                        <div class="atas">Karawang, <?= tanggal_id($tanggal_rapor_db) ?></div>
                        <div class="jabatan">Wali Kelas</div>
                        <div class="nama"><?= htmlspecialchars(format_nama_title($walas_nama)) ?></div>
                        <div class="nip"><?= !empty($walas_nip) ? 'NIP. ' . htmlspecialchars($walas_nip) : '' ?></div>
                    </div>
                </div>
                <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($presensi_cetak_all)): ?>
    <!-- Popup Notifikasi & Edit Manual Presensi Sementara (khusus layar, tidak ikut tercetak) -->
    <style>
        .presensi-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.58);
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .presensi-modal-backdrop.open { display: flex; }
        .presensi-modal-box {
            background: #ffffff;
            border-radius: 14px;
            max-width: 620px;
            width: 100%;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.3);
            overflow: hidden;
            font-family: Arial, sans-serif;
            color: #1e293b;
        }
        .presensi-modal-head {
            background: #f59e0b;
            color: #111827;
            padding: 14px 20px;
            font-weight: 700;
            font-size: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .presensi-modal-body {
            padding: 18px 20px;
            max-height: 68vh;
            overflow-y: auto;
            font-size: 13.5px;
        }
        .presensi-modal-foot {
            padding: 12px 20px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            flex-wrap: wrap;
        }
        .presensi-mini-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            font-size: 13px;
        }
        .presensi-mini-tbl th, .presensi-mini-tbl td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
        }
        .presensi-mini-tbl th {
            background: #f1f5f9;
            text-align: center;
        }
        .presensi-over-num {
            color: #dc2626;
            font-weight: 700;
        }
        .presensi-manual-inp {
            width: 64px;
            text-align: center;
            padding: 4px 6px;
            border: 1px solid #94a3b8;
            border-radius: 6px;
            font-size: 13px;
        }
        @media print {
            .presensi-modal-backdrop { display: none !important; }
        }
    </style>

    <div class="presensi-modal-backdrop no-print" id="modalPresensiOver" role="dialog" aria-modal="true">
        <div class="presensi-modal-box">
            <div class="presensi-modal-head">
                <span id="presensiModalTitle">&#9888; Peringatan Data Presensi (&gt; 5 Hari)</span>
                <button type="button" onclick="tutupModalPresensiCetak()" style="background:none;border:0;font-size:20px;line-height:1;cursor:pointer;">&times;</button>
            </div>

            <!-- Langkah 1: Notifikasi Pilihan -->
            <div id="presensiStepNotif">
                <div class="presensi-modal-body">
                    <p style="margin:0 0 10px; font-weight:600; color:#92400e;">
                        Murid terdapat data presensi lebih dari 5, apakah akan menggunakan data ini, atau akan edit manual?
                    </p>
                    <table class="presensi-mini-tbl">
                        <thead>
                            <tr>
                                <th style="text-align:left;">Nama Murid</th>
                                <th style="width:70px;">Sakit</th>
                                <th style="width:70px;">Izin</th>
                                <th style="width:110px;">Tanpa Ket.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($presensi_over_5 as $po): ?>
                            <tr>
                                <td><?= htmlspecialchars($po['nama']) ?></td>
                                <td style="text-align:center;" class="<?= $po['sakit'] > 5 ? 'presensi-over-num' : '' ?>"><?= $po['sakit'] ?></td>
                                <td style="text-align:center;" class="<?= $po['izin'] > 5 ? 'presensi-over-num' : '' ?>"><?= $po['izin'] ?></td>
                                <td style="text-align:center;" class="<?= $po['alfa'] > 5 ? 'presensi-over-num' : '' ?>"><?= $po['alfa'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="presensi-modal-foot">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="tutupModalPresensiCetak()">Gunakan Data Ini</button>
                    <button type="button" class="btn btn-warning text-dark btn-sm fw-bold" onclick="tampilkanFormEditPresensiCetak()">Edit Manual</button>
                </div>
            </div>

            <!-- Langkah 2: Form Isian Manual (Hanya Tampil di Cetak, Tidak Disimpan ke DB) -->
            <div id="presensiStepManual" style="display:none;">
                <div class="presensi-modal-body">
                    <div style="background:#fef3c7; border:1px solid #fcd34d; color:#92400e; padding:8px 12px; border-radius:8px; font-size:12.5px; margin-bottom:10px;">
                        <strong>Catatan:</strong> Perubahan presensi manual ini <strong>hanya tampil pada halaman cetak rapor ini saja</strong> dan <strong>tidak akan tersimpan</strong> ke data atau tabel presensi database.
                    </div>
                    <table class="presensi-mini-tbl">
                        <thead>
                            <tr>
                                <th style="text-align:left;">Nama Murid</th>
                                <th style="width:85px;">Sakit</th>
                                <th style="width:85px;">Izin</th>
                                <th style="width:115px;">Tanpa Ket.</th>
                            </tr>
                        </thead>
                        <tbody id="presensiManualTbody"></tbody>
                    </table>
                </div>
                <div class="presensi-modal-foot">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="tutupModalPresensiCetak()">Batal</button>
                    <button type="button" class="btn btn-success btn-sm fw-bold" onclick="terapkanPresensiManualCetak()">Terapkan ke Halaman Cetak</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        const over5List = <?= json_encode($presensi_over_5, JSON_UNESCAPED_UNICODE) ?>;
        const allList   = <?= json_encode($presensi_cetak_all, JSON_UNESCAPED_UNICODE) ?>;
        const modalEl   = document.getElementById('modalPresensiOver');
        const stepNotif = document.getElementById('presensiStepNotif');
        const stepMan   = document.getElementById('presensiStepManual');
        const titleEl   = document.getElementById('presensiModalTitle');
        const tbodyEl   = document.getElementById('presensiManualTbody');

        function renderManualRows(listData) {
            if (!tbodyEl) return;
            tbodyEl.innerHTML = '';
            listData.forEach(item => {
                const curSakit = document.getElementById('cetak_sakit_' + item.id_siswa)?.textContent.trim() ?? item.sakit;
                const curIzin  = document.getElementById('cetak_izin_' + item.id_siswa)?.textContent.trim() ?? item.izin;
                const curAlfa  = document.getElementById('cetak_alfa_' + item.id_siswa)?.textContent.trim() ?? item.alfa;

                const tr = document.createElement('tr');
                tr.innerHTML =
                    '<td></td>' +
                    '<td style="text-align:center;"><input type="number" min="0" class="presensi-manual-inp" data-field="sakit" data-id="' + item.id_siswa + '" value="' + Number(curSakit || 0) + '"></td>' +
                    '<td style="text-align:center;"><input type="number" min="0" class="presensi-manual-inp" data-field="izin" data-id="' + item.id_siswa + '" value="' + Number(curIzin || 0) + '"></td>' +
                    '<td style="text-align:center;"><input type="number" min="0" class="presensi-manual-inp" data-field="alfa" data-id="' + item.id_siswa + '" value="' + Number(curAlfa || 0) + '"></td>';
                tr.querySelector('td:first-child').textContent = item.nama;
                tbodyEl.appendChild(tr);
            });
        }

        window.tampilkanFormEditPresensiCetak = function (showAll) {
            const targetList = showAll ? allList : (over5List.length > 0 ? over5List : allList);
            renderManualRows(targetList);
            if (titleEl) titleEl.innerHTML = '&#9998; Edit Manual Presensi Cetak (Sementara)';
            if (stepNotif) stepNotif.style.display = 'none';
            if (stepMan) stepMan.style.display = 'block';
        };

        window.bukaModalEditPresensiCetak = function (langsungManual) {
            if (!modalEl) return;
            if (langsungManual) {
                window.tampilkanFormEditPresensiCetak(true);
            } else {
                if (titleEl) titleEl.innerHTML = '&#9888; Peringatan Data Presensi (&gt; 5 Hari)';
                if (stepNotif) stepNotif.style.display = 'block';
                if (stepMan) stepMan.style.display = 'none';
            }
            modalEl.classList.add('open');
        };

        window.tutupModalPresensiCetak = function () {
            if (modalEl) modalEl.classList.remove('open');
        };

        window.terapkanPresensiManualCetak = function () {
            if (!tbodyEl) return;
            tbodyEl.querySelectorAll('input.presensi-manual-inp').forEach(inp => {
                const sid   = inp.dataset.id;
                const field = inp.dataset.field;
                const val   = Math.max(0, parseInt(inp.value, 10) || 0);
                const span  = document.getElementById('cetak_' + field + '_' + sid);
                if (span) span.textContent = String(val);
            });
            window.tutupModalPresensiCetak();
        };

        // Otomatis tampilkan popup jika ada murid dengan rekap presensi > 5
        if (over5List.length > 0) {
            window.addEventListener('DOMContentLoaded', function () {
                window.bukaModalEditPresensiCetak(false);
            });
        }
    })();
    </script>
    <?php endif; ?>
</body>
</html>