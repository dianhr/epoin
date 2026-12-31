<?php
/**
 * Kategori mata pelajaran (bersama untuk pages/data_pelajaran.php dan dashboard/rapor/cetak.php).
 * Kategori: 'umum' | 'jurusan' | 'pilihan'
 * - Mapel yang masuk $jurusan_list  -> 'jurusan'
 * - Mapel yang masuk $pilihan_list  -> 'pilihan'
 * - Sisanya                          -> 'umum'
 */

// Flag global: apakah kolom `kategori` tersedia di tabel mapel (didesak dari halaman pemanggil
// setelah SHOW COLUMNS; default true agar perilaku tetap sama bila tidak diset).
if (!isset($GLOBALS['has_kategori_col'])) {
    $GLOBALS['has_kategori_col'] = true;
}


$umum_list = [
    'Bahasa indonesia', 'Bahasa Inggris', 'Bahasa Sunda', 'Informatika', 'Matematika',
    'Pendidikan Agama Islam dan Budi Pekerti', 'Pendidikan Agama Kristen dan Budi Pekerti',
    'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Pendidikan Kewirausahaan',
    'Pendidikan Pancasila', 'Praktek Kerja Lapangan', 'Projek Ilmu Pengetahuan Alam dan Sosial',
    'Sejarah', 'Seni Budaya'
];

$jurusan_list = [
    'Dasar Dasar Agribisnis Tanaman', 'Dasar Dasar Ketenagalistrikan', 'Dasar Dasar kimia analisis',
    'Dasar Dasar Teknik Elektronika', 'Dasar Dasar Teknik Mesin', 'Dasar Dasar Teknik Otomotif',
    'Dasar Ototronik dan Body Repair', 'Sistem Kontrol Elektropneumatik', 'Teknik Elektronika Industri',
    'Teknik Instalasi Tenaga Listrik', 'Teknik Kendaraan Ringan', 'Teknik Otomasi Industri',
    'Teknik Pemesinan', 'Teknik Pengelasan', 'Teknologi Terapan', 'Urban Farming'
];

$pilihan_list = [
    'Analisis Mikrobiologi', 'Analisis Pengujian Laboratorium', 'Bahasa Jepang', 'Bahasa Jepang Lanjutan',
    'Kimia Organik'
];

if (!function_exists('kategori_mapel')) {
    function kategori_mapel($nama_mapel) {
        global $umum_list, $jurusan_list, $pilihan_list;
        if (in_array($nama_mapel, $jurusan_list)) return 'jurusan';
        if (in_array($nama_mapel, $pilihan_list)) return 'pilihan';
        return 'umum';
    }
}

if (!function_exists('kategori_mapel_row')) {
    /**
     * Menentukan kategori sebuah baris mapel.
     * Prioritas: kolom `kategori` dari DB (jika valid & kolom tersedia) -> fallback pencocokan nama.
     */
    function kategori_mapel_row($mapel_row) {
        if ($GLOBALS['has_kategori_col'] && isset($mapel_row['kategori']) && in_array($mapel_row['kategori'], ['umum', 'jurusan', 'pilihan'], true)) {
            return $mapel_row['kategori'];
        }
        return kategori_mapel($mapel_row['nama_mapel']);
    }
}
