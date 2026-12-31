<?php
session_start();
include '../../config/koneksi.php';

if (!isset($_SESSION['login_siswa'])) {
    header("Location: ../../login_siswa.php");
    exit;
}

$id_siswa = $_SESSION['siswa_id'];

// Jangan izinkan akses langsung ke halaman pemilihan sebelum form fisik diisi.
$stmt_fisik = $conn->prepare("SELECT id_fisik FROM fisik_siswa WHERE id_siswa = ? LIMIT 1");
$stmt_fisik->bind_param("i", $id_siswa);
$stmt_fisik->execute();
if ($stmt_fisik->get_result()->num_rows === 0) {
    header("Location: cek_fisik.php");
    exit;
}

$success = "";
$selected_kategori = strtoupper($_GET['kategori'] ?? 'OSIS');
$allowed_kategori = ['OSIS', 'MPK', 'SATGAS'];
if (!in_array($selected_kategori, $allowed_kategori)) {
    $selected_kategori = 'OSIS';
}
$selected_column = strtolower($selected_kategori);

$stmt = $conn->prepare("SELECT osis, mpk, satgas FROM tb_pemilihan WHERE id_siswa = ?");
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$pemilihan_osis = $row['osis'] ?? '';
$pemilihan_mpk = $row['mpk'] ?? '';
$pemilihan_satgas = $row['satgas'] ?? '';
$already_voted = !empty($row[$selected_column] ?? '');

$kandidat_query = $conn->prepare("SELECT * FROM tb_kandidat WHERE kategori = ? ORDER BY nama_kandidat");
$kandidat_query->bind_param("s", $selected_kategori);
$kandidat_query->execute();
$kandidat_result = $kandidat_query->get_result();

function kandidatFotoUrl($foto) {
    $foto = trim((string) $foto);
    if ($foto === '') {
        return '';
    }

    // Path foto pada database disimpan dari root proyek, misalnya uploads/kandidat/foto.jpg.
    return preg_match('#^(?:https?:)?//#i', $foto) ? $foto : '../../' . ltrim($foto, '/');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pilihan'])) {
    $pilihan = trim($_POST['pilihan']);
    if ($pilihan !== '') {
        $row_exists = $result->num_rows > 0;
        if ($row_exists) {
            $sql = "UPDATE tb_pemilihan SET `{$selected_column}` = ? WHERE id_siswa = ?";
            $stmt_update = $conn->prepare($sql);
            $stmt_update->bind_param("si", $pilihan, $id_siswa);
        } else {
            $sql = "INSERT INTO tb_pemilihan (id_siswa, `{$selected_column}`) VALUES (?, ?)";
            $stmt_update = $conn->prepare($sql);
            $stmt_update->bind_param("is", $id_siswa, $pilihan);
        }

        if ($stmt_update->execute()) {
            $success = "Pilihan {$selected_kategori} berhasil disimpan!";
            $already_voted = true;
            ${'pemilihan_' . $selected_column} = $pilihan;
        } else {
            $success = "❌ Gagal menyimpan pilihan {$selected_kategori}: " . $conn->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pemilihan <?= htmlspecialchars($selected_kategori) ?></title>
<style>
* { box-sizing: border-box; margin:0; padding:0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
body { background: #e0f2f1; padding: 20px 0; display: flex; justify-content: center; }
.container { width: 98%; max-width: 100%; background: #fff; border-radius: 16px; padding: 25px; box-shadow: 0 6px 20px rgba(0,0,0,0.15); }
h2 { text-align: center; margin-bottom: 25px; color: #00796b; }
.success { color: green; text-align: center; margin-bottom: 20px; font-weight: bold; }
.grid { display: flex; flex-wrap: nowrap; justify-content: center; gap: 35px; overflow-x: auto; padding-bottom: 15px; }
.kandidat { background: #f1f8e9; border-radius: 16px; padding: 25px; text-align: center; transition: transform 0.3s, box-shadow 0.3s; width: 320px; flex-shrink: 0; }
.kandidat:hover { transform: translateY(-5px); box-shadow: 0 8px 20px rgba(0,0,0,0.2); }
.kandidat img { width: 270px; height: 270px; border-radius: 50%; object-fit: cover; margin-bottom: 18px; display: block; margin-left:auto; margin-right:auto; }
.kandidat .ketua { font-size: 17px; font-weight: 600; display: block; color: #004d40; white-space: nowrap; }
.kandidat .wakil { font-size: 16px; font-weight: 500; display: block; color: #00665a; margin-top: 5px; white-space: nowrap; }
.kandidat input[type="radio"] { margin-top: 12px; transform: scale(1.3); cursor: pointer; }
button { width: 100%; padding: 14px; background: #00796b; color: #fff; border: none; border-radius: 12px; font-size: 17px; margin-top: 20px; cursor: pointer; transition: background 0.3s; }
button:hover { background: #004d40; }
button:disabled { opacity: 0.6; cursor: not-allowed; }
.nav-links { display: flex; justify-content: center; gap: 12px; flex-wrap: wrap; margin-bottom: 24px; }
.nav-links a { text-decoration: none; color: #0a4d46; background: #e6f7f2; padding: 10px 14px; border-radius: 10px; font-weight: 600; }
.nav-links a.active { background: #0a4d46; color: #fff; }
/* Styling scrollbar untuk grid horizontal */
.grid::-webkit-scrollbar { height: 8px; }
.grid::-webkit-scrollbar-track { background: #e0f2f1; border-radius: 4px; }
.grid::-webkit-scrollbar-thumb { background: #00796b; border-radius: 4px; }
.grid::-webkit-scrollbar-thumb:hover { background: #004d40; }
@media (max-width: 480px) { .kandidat { width: 260px; } .kandidat img { width: 220px; height: 220px; } .kandidat .ketua { font-size: 15px; } .kandidat .wakil { font-size: 14px; } }
</style>
</head>
<body>
<div class="container">
    <h2>Pemilihan <?= htmlspecialchars($selected_kategori) ?></h2>

    <div class="status-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 24px;">
        <div class="status-card" style="background: #fff; border-radius: 12px; padding: 16px; text-align: center; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
            <div style="font-size: 0.9rem; color: #5b6b6a; margin-bottom: 8px;">Pemilihan Ketua OSIS</div>
            <div style="font-size: 1.5rem; font-weight: 700; color: #0d544d; margin-bottom: 8px;">OSIS</div>
            <span style="display: inline-block; padding: 6px 12px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; <?= !empty($pemilihan_osis) ? 'background: #d4edda; color: #155724;' : 'background: #fff3cd; color: #8a6d3b;' ?>">
                <?= !empty($pemilihan_osis) ? 'Sudah memilih' : 'Belum memilih' ?>
            </span>
        </div>
        <div class="status-card" style="background: #fff; border-radius: 12px; padding: 16px; text-align: center; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
            <div style="font-size: 0.9rem; color: #5b6b6a; margin-bottom: 8px;">Pemilihan MPK</div>
            <div style="font-size: 1.5rem; font-weight: 700; color: #0d544d; margin-bottom: 8px;">MPK</div>
            <span style="display: inline-block; padding: 6px 12px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; <?= !empty($pemilihan_mpk) ? 'background: #d4edda; color: #155724;' : 'background: #fff3cd; color: #8a6d3b;' ?>">
                <?= !empty($pemilihan_mpk) ? 'Sudah memilih' : 'Belum memilih' ?>
            </span>
        </div>
        <div class="status-card" style="background: #fff; border-radius: 12px; padding: 16px; text-align: center; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
            <div style="font-size: 0.9rem; color: #5b6b6a; margin-bottom: 8px;">Pemilihan Satgas</div>
            <div style="font-size: 1.5rem; font-weight: 700; color: #0d544d; margin-bottom: 8px;">SATGAS</div>
            <span style="display: inline-block; padding: 6px 12px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; <?= !empty($pemilihan_satgas) ? 'background: #d4edda; color: #155724;' : 'background: #fff3cd; color: #8a6d3b;' ?>">
                <?= !empty($pemilihan_satgas) ? 'Sudah memilih' : 'Belum memilih' ?>
            </span>
        </div>
    </div>

    <div class="nav-links">
        <a href="pemilihan.php?kategori=osis" class="<?= $selected_kategori === 'OSIS' ? 'active' : '' ?>">OSIS</a>
        <a href="pemilihan.php?kategori=mpk" class="<?= $selected_kategori === 'MPK' ? 'active' : '' ?>">MPK</a>
        <a href="pemilihan.php?kategori=satgas" class="<?= $selected_kategori === 'SATGAS' ? 'active' : '' ?>">SATGAS</a>
    </div>

    <?php if($success) echo "<p class='success'>$success</p>"; ?>
    <?php if($already_voted) echo "<p style='text-align:center; color:red; margin-bottom:16px;'>Anda sudah melakukan voting untuk kategori ini.</p>"; ?>

    <form method="POST">
        <div class="grid">
            <?php if ($kandidat_result && $kandidat_result->num_rows > 0): ?>
                <?php while($k = $kandidat_result->fetch_assoc()): ?>
                    <div class="kandidat">
                        <?php if (!empty($k['foto'])): ?>
                            <img src="<?= htmlspecialchars(kandidatFotoUrl($k['foto'])) ?>" alt="<?= htmlspecialchars($k['nama_kandidat']) ?>">
                        <?php endif; ?>
                        <label style="cursor: pointer;">
                            <?php
                            // Pisahkan nama ketua dan wakil yang dipisahkan dengan "&" atau "dan"
                            $nama_lengkap = $k['nama_kandidat'];
                            $pemisah = strpos($nama_lengkap, '&') !== false ? '&' : (strpos(strtolower($nama_lengkap), ' dan ') !== false ? ' dan ' : null);
                            
                            if ($pemisah) {
                                list($ketua, $wakil) = array_map('trim', explode($pemisah, $nama_lengkap, 2));
                                echo '<span class="ketua">Ketua: ' . htmlspecialchars($ketua) . '</span>';
                                echo '<span class="wakil">Wakil: ' . htmlspecialchars($wakil) . '</span>';
                            } else {
                                // Jika tidak ada pemisah, tampilkan sebagai satu nama
                                echo '<span class="ketua">' . htmlspecialchars($nama_lengkap) . '</span>';
                            }
                            ?>
                            <input type="radio" name="pilihan" value="<?= htmlspecialchars($k['nama_kandidat']) ?>"
                            <?= (($row[$selected_column] ?? '') == $k['nama_kandidat']) ? 'checked' : '' ?>
                            <?= $already_voted ? 'disabled' : 'required' ?>>
                        </label>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p style="text-align:center; color:#666;">Belum ada kandidat untuk <?= htmlspecialchars($selected_kategori) ?>.</p>
            <?php endif; ?>
        </div>
        <button type="submit" <?= $already_voted ? 'disabled' : '' ?>>Simpan Pilihan</button>
    </form>

    <p style="text-align:center; margin-top:25px;"><a href="../../dashboard_siswa.php">Kembali ke Dashboard</a></p>
</div>
</body>
</html>