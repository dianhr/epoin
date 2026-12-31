<?php
session_start();
include '../../config/koneksi.php';

if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

$id_guru = (int)$_SESSION['id_guru'];

// Ambil daftar mata pelajaran yang diampu oleh guru yang sedang login (dari guru_mapel & guru_mapel_kelas)
$daftar_mapel_guru = [];
$allowed_mapel_ids = [];
$stMapel = $conn->prepare("
    SELECT DISTINCT
        m.id_mapel,
        m.nama_mapel,
        j.nama_jurusan
    FROM mapel m
    LEFT JOIN jurusan j
        ON m.id_jurusan = j.id_jurusan
    WHERE m.id_mapel IN (
        SELECT id_mapel FROM guru_mapel WHERE id_guru = ?
        UNION
        SELECT id_mapel FROM guru_mapel_kelas WHERE id_guru = ?
    )
    ORDER BY m.nama_mapel ASC
");
if ($stMapel) {
    $stMapel->bind_param("ii", $id_guru, $id_guru);
    if ($stMapel->execute()) {
        $resMapel = $stMapel->get_result();
        while ($rowM = $resMapel->fetch_assoc()) {
            $daftar_mapel_guru[] = $rowM;
            $allowed_mapel_ids[(int)$rowM['id_mapel']] = true;
        }
    }
    $stMapel->close();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $id_mapel   = intval($_POST['id_mapel']);
    $nama_paket = trim($_POST['nama_paket']);
    $deskripsi  = trim($_POST['deskripsi']);
    $semester   = intval($_POST['semester']);
    $status     = $_POST['status'];

    if ($id_mapel <= 0 || !isset($allowed_mapel_ids[$id_mapel])) {
        $error = "Pilih mata pelajaran yang sesuai dengan mata pelajaran yang Anda ampu.";
    } elseif ($nama_paket == '') {
        $error = "Nama paket harus diisi";
    } else {

        $stmt = $conn->prepare("
            INSERT INTO paket_soal
            (
                id_mapel,
                id_guru,
                nama_paket,
                deskripsi,
                semester,
                status
            )
            VALUES
            (
                ?, ?, ?, ?, ?, ?
            )
        ");

        $stmt->bind_param(
            "iissis",
            $id_mapel,
            $id_guru,
            $nama_paket,
            $deskripsi,
            $semester,
            $status
        );

        if ($stmt->execute()) {

            echo "
            <script>
                alert('Paket soal berhasil dibuat');
                window.location='index.php';
            </script>
            ";
            exit;
        } else {
            $error = "Gagal menyimpan data";
        }
    }
}

require_once __DIR__ . '/_layout.php';
banksoal_render_layout_start($conn, 'Tambah Paket Soal');
?>

    <div class="card shadow-sm">

        <div class="card-header bg-primary text-white">

            <h4 class="mb-0">
                <i class="fas fa-folder-plus"></i>
                Tambah Paket Soal
            </h4>

        </div>

        <div class="card-body">

            <?php if(isset($error)) : ?>
                <div class="alert alert-danger">
                    <?= $error; ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <div class="mb-3">

                    <label class="form-label">
                        Mata Pelajaran
                    </label>

                    <select
                        name="id_mapel"
                        class="form-select"
                        required>

                        <option value="">
                            -- Pilih Mapel --
                        </option>

                        <?php foreach ($daftar_mapel_guru as $m) : ?>

                            <option
                                value="<?= (int)$m['id_mapel']; ?>">

                                <?= htmlspecialchars($m['nama_mapel']); ?>

                                <?php
                                if (!empty($m['nama_jurusan'])) {
                                    echo " - " . htmlspecialchars($m['nama_jurusan']);
                                }
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>
                    <?php if (empty($daftar_mapel_guru)) : ?>
                        <div class="form-text text-danger">
                            Belum ada mata pelajaran yang diampu untuk akun Anda. Hubungi Admin/Kurikulum untuk mapping pengampu.
                        </div>
                    <?php endif; ?>

                </div>

                <div class="mb-3">

                    <label class="form-label">
                        Nama Paket
                    </label>

                    <input
                        type="text"
                        name="nama_paket"
                        class="form-control"
                        required>

                </div>

                <div class="mb-3">

                    <label class="form-label">
                        Deskripsi
                    </label>

                    <textarea
                        name="deskripsi"
                        rows="4"
                        class="form-control"></textarea>

                </div>

                <div class="row">

                    <div class="col-md-6">

                        <div class="mb-3">

                            <label class="form-label">
                                Semester
                            </label>

                            <select
                                name="semester"
                                class="form-select">

                                <?php for($i=1;$i<=6;$i++) : ?>

                                    <option value="<?= $i; ?>">
                                        Semester <?= $i; ?>
                                    </option>

                                <?php endfor; ?>

                            </select>

                        </div>

                    </div>

                    <div class="col-md-6">

                        <div class="mb-3">

                            <label class="form-label">
                                Status
                            </label>

                            <select
                                name="status"
                                class="form-select">

                                <option value="draft">
                                    Draft
                                </option>

                                <option value="aktif">
                                    Aktif
                                </option>

                            </select>

                        </div>

                    </div>

                </div>

                <div class="d-flex justify-content-between">

                    <a href="index.php"
                       class="btn btn-secondary">

                        <i class="fas fa-arrow-left"></i>
                        Kembali

                    </a>

                    <button
                        type="submit"
                        class="btn btn-primary">

                        <i class="fas fa-save"></i>
                        Simpan Paket

                    </button>

                </div>

            </form>

        </div>

    </div>

<?php banksoal_render_layout_end(); ?>