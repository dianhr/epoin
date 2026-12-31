<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_akses.php';

if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

$id_guru = (int)$_SESSION['id_guru'];
$id_paket = intval($_GET['id'] ?? 0);

if (!banksoal_can_access_paket($conn, $id_paket, $id_guru)) {
    header("Location: index.php");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM paket_soal WHERE id_paket = ?");
$stmt->bind_param("i", $id_paket);
$stmt->execute();
$result = $stmt->get_result();
$paket = $result->fetch_assoc();

if (!$paket) {
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $id_mapel   = intval($_POST['id_mapel']);
    $nama_paket = trim($_POST['nama_paket']);
    $deskripsi  = trim($_POST['deskripsi']);
    $semester   = intval($_POST['semester']);
    $status     = $_POST['status'];

    if ($nama_paket == '') {
        $error = "Nama paket harus diisi";
    } else {

        $stmt = $conn->prepare("
            UPDATE paket_soal
            SET id_mapel = ?, nama_paket = ?, deskripsi = ?, semester = ?, status = ?
            WHERE id_paket = ?
        ");

        $stmt->bind_param(
            "issisi",
            $id_mapel,
            $nama_paket,
            $deskripsi,
            $semester,
            $status,
            $id_paket
        );

        if ($stmt->execute()) {

            echo "
            <script>
                alert('Paket soal berhasil diupdate');
                window.location='index.php';
            </script>
            ";
            exit;
        } else {
            $error = "Gagal menyimpan data";
        }
    }
}

$qMapel = mysqli_query($conn, "
    SELECT
        m.id_mapel,
        m.nama_mapel,
        j.nama_jurusan
   FROM mapel m
    LEFT JOIN jurusan j
        ON m.id_jurusan = j.id_jurusan
  
    ORDER BY m.nama_mapel ASC
");

require_once __DIR__ . '/_layout.php';
banksoal_render_layout_start($conn, 'Edit Paket Soal');
?>

    <div class="card shadow-sm">

        <div class="card-header bg-primary text-white">

            <h4 class="mb-0">
                <i class="fas fa-folder-edit"></i>
                Edit Paket Soal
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

                        <?php while($m = mysqli_fetch_assoc($qMapel)) : ?>

                            <option
                                value="<?= $m['id_mapel']; ?>"
                                <?= $paket['id_mapel'] == $m['id_mapel'] ? 'selected' : '' ?>>

                                <?= $m['nama_mapel']; ?>

                                <?php
                                if(!empty($m['nama_jurusan']))
                                {
                                    echo " - ".$m['nama_jurusan'];
                                }
                                ?>

                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>

                <div class="mb-3">

                    <label class="form-label">
                        Nama Paket
                    </label>

                    <input
                        type="text"
                        name="nama_paket"
                        class="form-control"
                        required
                        value="<?= htmlspecialchars($paket['nama_paket']) ?>">

                </div>

                <div class="mb-3">

                    <label class="form-label">
                        Deskripsi
                    </label>

                    <textarea
                        name="deskripsi"
                        rows="4"
                        class="form-control"><?= htmlspecialchars($paket['deskripsi']) ?></textarea>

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

                                    <option value="<?= $i; ?>"
                                        <?= $paket['semester'] == $i ? 'selected' : '' ?>>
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

                                <option value="draft"
                                    <?= $paket['status'] == 'draft' ? 'selected' : '' ?>>
                                    Draft
                                </option>

                                <option value="aktif"
                                    <?= $paket['status'] == 'aktif' ? 'selected' : '' ?>>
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
                        Update Paket

                    </button>

                </div>

            </form>

        </div>

    </div>

<?php banksoal_render_layout_end(); ?>