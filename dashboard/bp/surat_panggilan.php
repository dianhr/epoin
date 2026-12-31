<?php
session_start();
include '../../config/koneksi.php';

// Proteksi role: hanya BK atau Admin
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['bk', 'admin'])) {
    header("Location: ../../login.php");
    exit;
}

$nama_user = $_SESSION['nama_user'] ?? 'Pengguna';

// Data untuk form
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$selected_siswa_id = isset($_GET['id_siswa']) ? (int)$_GET['id_siswa'] : 0;
$search_results = [];
$selected_siswa_data = null;

// Jika ada query pencarian
if (!empty($search_query)) {
    $sql = "SELECT s.id_siswa, s.nama_siswa,
                   (SELECT k.nama_kelas FROM tb_kelas k WHERE k.id_kelas = s.id_kelas) AS nama_kelas 
            FROM tb_siswa s 
            WHERE s.nama_siswa LIKE ? OR s.nis LIKE ? LIMIT 10";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $search_param = "%$search_query%";
        $stmt->bind_param("ss", $search_param, $search_param);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $search_results[] = $row;
        }
        $stmt->close();
    } else {
        // For debugging, you can uncomment the line below to see the SQL error
        // die("Prepare failed: " . $conn->error);
    }
}

// Jika ada siswa yang dipilih
if ($selected_siswa_id > 0) {
    $stmt = $conn->prepare("SELECT s.id_siswa, s.nama_siswa, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE s.id_siswa = ?");
    if ($stmt) {
        $stmt->bind_param("i", $selected_siswa_id);
        $stmt->execute();
        $selected_siswa_data = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

// Helper untuk mendapatkan nama bulan dalam Bahasa Indonesia
function getNamaBulan($nomor_bulan) {
    $bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    return $bulan[(int)$nomor_bulan] ?? '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Buat Surat Panggilan</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../../assets/css/bk-dashboard.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/bk-dashboard.css') ?: time() ?>" rel="stylesheet">
    <style>
        .letterhead {
            text-align: center;
            border-bottom: 4px double #000;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        .letter-body {
            line-height: 1.8;
            text-align: justify;
        }
        .signature {
            margin-top: 80px;
        }
        @media print {
            .no-print { display: none !important; }
            .print-area {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
            }
            body, .container {
                background-color: #fff !important;
                padding: 0 !important;
                margin: 0 !important;
            }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/_layout.php'; bk_render_shell_start('surat_panggilan.php', 'Buat Surat Panggilan'); ?>

<div class="container-fluid px-0">
    <div class="card shadow-sm">
        <div class="card-header no-print">
            <h4 class="mb-0"><i class="bi bi-envelope-paper-fill"></i> Buat Surat Panggilan Orang Tua/Wali</h4>
        </div>
        <div class="card-body">
            <!-- Search Form -->
            <form method="GET" class="mb-4 no-print">
                <label for="search" class="form-label"><strong>1. Cari Siswa</strong></label>
                <div class="input-group">
                    <input type="text" name="search" id="search" class="form-control" placeholder="Ketik nama atau NIS siswa..." value="<?= htmlspecialchars($search_query) ?>" required>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Cari</button>
                </div>
            </form>

            <!-- Search Results -->
            <?php if (!empty($search_query) && empty($selected_siswa_data)): ?>
                <div class="no-print">
                    <h5 class="mb-3">Hasil Pencarian:</h5>
                    <?php if (empty($search_results)): ?>
                        <div class="alert alert-warning">Siswa dengan nama atau NIS "<?= htmlspecialchars($search_query) ?>" tidak ditemukan.</div>
                    <?php else: ?>
                        <ul class="list-group">
                            <?php foreach ($search_results as $siswa): ?>
                                <a href="?id_siswa=<?= $siswa['id_siswa'] ?>" class="list-group-item list-group-item-action">
                                    <strong><?= htmlspecialchars($siswa['nama_siswa']) ?></strong> - <?= htmlspecialchars($siswa['nama_kelas'] ?? 'Belum ada kelas') ?>
                                </a>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($selected_siswa_data): ?>
                <!-- Form Detail Surat -->
                <div class="no-print">
                    <hr>
                    <h5 class="mb-3"><strong>2. Isi Detail Surat</strong> untuk Orang Tua/Wali dari <strong><?= htmlspecialchars($selected_siswa_data['nama_siswa']) ?></strong></h5>
                    <div class="row">
                        <div class="col-md-4 mb-3"><label class="form-label">Nomor Surat</label><input type="text" id="form_nomor" class="form-control" value=".../BK/SMKN1CKP/<?= date('Y') ?>"></div>
                        <div class="col-md-4 mb-3"><label class="form-label">Lampiran</label><input type="text" id="form_lampiran" class="form-control" value="-"></div>
                        <div class="col-md-4 mb-3"><label class="form-label">Perihal</label><input type="text" id="form_perihal" class="form-control" value="Panggilan Orang Tua/Wali Murid"></div>
                        <div class="col-md-4 mb-3"><label class="form-label">Hari Pertemuan</label><input type="text" id="form_hari" class="form-control" placeholder="Senin"></div>
                        <div class="col-md-4 mb-3"><label class="form-label">Tanggal Pertemuan</label><input type="date" id="form_tanggal" class="form-control"></div>
                        <div class="col-md-4 mb-3"><label class="form-label">Waktu Pertemuan</label><input type="time" id="form_waktu" class="form-control"></div>
                        <div class="col-md-12 mb-3"><label class="form-label">Keperluan</label><textarea id="form_keperluan" class="form-control" rows="2">Membicarakan perkembangan Ananda di sekolah.</textarea></div>
                    </div>
                    <button onclick="window.print()" class="btn btn-success"><i class="bi bi-printer-fill"></i> Cetak Surat</button>
                    <a href="surat_panggilan.php" class="btn btn-secondary">Buat untuk Siswa Lain</a>
                    <hr class="my-4">
                </div>

                <!-- Area Cetak Surat -->
                <div class="print-area">
                    <div class="letterhead">
                        <!-- Ganti dengan Kop Surat resmi sekolah Anda -->
                        <img src="https://smkn1cikampek.sch.id/wp-content/uploads/2023/01/logo-smkn-1-cikampek-web.png" alt="Logo Sekolah" style="width: 80px; float: left; margin-right: 20px;">
                        <h5 class="mb-0">PEMERINTAH DAERAH PROVINSI JAWA BARAT</h5>
                        <h5 class="mb-0">DINAS PENDIDIKAN</h5>
                        <h4 class="mb-0">CABANG DINAS PENDIDIKAN WILAYAH IV</h4>
                        <h3 class="mb-0 fw-bold">SMK NEGERI 1 CIKAMPEK</h3>
                        <p class="mb-0" style="font-size: 12px;">Jl. Jend. A. Yani No. 98 Dawuan Barat Cikampek 41373 Telp/Fax (0264) 316131<br>
                        Website: www.smkn1cikampek.sch.id Email: info@smkn1cikampek.sch.id</p>
                    </div>

                    <div class="row mb-3">
                        <div class="col-8">
                            <table>
                                <tr><td style="width: 80px;">Nomor</td><td>: <span id="preview_nomor">.../BK/SMKN1CKP/<?= date('Y') ?></span></td></tr>
                                <tr><td>Lamp.</td><td>: <span id="preview_lampiran">-</span></td></tr>
                                <tr><td>Perihal</td><td>: <span id="preview_perihal">Panggilan Orang Tua/Wali Murid</span></td></tr>
                            </table>
                        </div>
                        <div class="col-4 text-end">
                            Cikampek, <?= date('d') . ' ' . getNamaBulan(date('m')) . ' ' . date('Y') ?>
                        </div>
                    </div>

                    <div class="letter-body">
                        <p>Kepada Yth.<br>
                        Bapak/Ibu Orang Tua/Wali dari <strong><?= htmlspecialchars($selected_siswa_data['nama_siswa']) ?></strong><br>
                        Kelas: <strong><?= htmlspecialchars($selected_siswa_data['nama_kelas']) ?></strong><br>
                        di<br>
                        Tempat</p>

                        <p>Dengan hormat,<br>
                        Sehubungan dengan kegiatan Bimbingan dan Konseling di sekolah, kami mengharap kehadiran Bapak/Ibu Orang Tua/Wali Murid untuk dapat hadir pada:</p>

                        <table class="ms-5">
                            <tr><td style="width: 100px;">Hari/Tanggal</td><td>: <strong id="preview_hari_tanggal">...</strong></td></tr>
                            <tr><td>Waktu</td><td>: <strong id="preview_waktu">...</strong> WIB</td></tr>
                            <tr><td>Tempat</td><td>: Ruang Bimbingan Konseling (BK) SMKN 1 Cikampek</td></tr>
                            <tr><td>Keperluan</td><td>: <strong id="preview_keperluan">...</strong></td></tr>
                        </table>

                        <p>Mengingat pentingnya acara tersebut, kami sangat mengharapkan kehadiran Bapak/Ibu tepat pada waktunya. Atas perhatian dan kerja sama Bapak/Ibu, kami ucapkan terima kasih.</p>
                    </div>

                    <div class="row signature">
                        <div class="col-7"></div>
                        <div class="col-5 text-center">
                            <p>Hormat kami,<br>Guru Bimbingan Konseling</p>
                            <br><br><br>
                            <p class="mb-0"><strong><u><?= htmlspecialchars($nama_user) ?></u></strong></p>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-info text-center no-print">
                    <i class="bi bi-info-circle-fill h4"></i><br>
                    Silakan cari dan pilih siswa terlebih dahulu untuk membuat surat panggilan.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Fungsi untuk mengupdate preview surat
    function updatePreview() {
        // Update Nomor, Lampiran, Perihal
        document.getElementById('preview_nomor').textContent = document.getElementById('form_nomor').value;
        document.getElementById('preview_lampiran').textContent = document.getElementById('form_lampiran').value;
        document.getElementById('preview_perihal').textContent = document.getElementById('form_perihal').value;

        // Gabungkan Hari dan Tanggal
        const hari = document.getElementById('form_hari').value;
        const tanggalInput = document.getElementById('form_tanggal').value;
        let tanggalFormatted = '...';
        if (tanggalInput) {
            const date = new Date(tanggalInput);
            const options = { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Jakarta' };
            tanggalFormatted = date.toLocaleDateString('id-ID', options);
        }
        document.getElementById('preview_hari_tanggal').textContent = `${hari}, ${tanggalFormatted}`;

        // Update Waktu
        document.getElementById('preview_waktu').textContent = document.getElementById('form_waktu').value || '...';

        // Update Keperluan
        document.getElementById('preview_keperluan').textContent = document.getElementById('form_keperluan').value;
    }

    // Tambahkan event listener ke setiap input form
    const formInputs = document.querySelectorAll('#form_nomor, #form_lampiran, #form_perihal, #form_hari, #form_tanggal, #form_waktu, #form_keperluan');
    formInputs.forEach(input => {
        input.addEventListener('input', updatePreview);
    });

    // Panggil sekali saat halaman dimuat untuk inisialisasi
    if (document.getElementById('form_nomor')) {
        updatePreview();
    }
});
</script>
<?php bk_render_shell_end(); ?>
</body>
</html>