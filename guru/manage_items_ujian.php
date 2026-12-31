<?php
session_start();
include '../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'guru') {
    header("Location: ../login.php");
    exit;
}

$id_guru = $_SESSION['id_guru'];

// Handle save custom items
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id_mapel = intval($_POST['id_mapel']);
    $items_json = json_encode($_POST['item_names'] ?? []);
    
    // Save to mapel_items table (create if not exists)
    $conn->query("CREATE TABLE IF NOT EXISTS mapel_items (
        id int AUTO_INCREMENT PRIMARY KEY,
        id_mapel int NOT NULL,
        items_json TEXT NOT NULL,
        created_by int NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_mapel (id_mapel)
    )");
    
    $stmt = $conn->prepare("REPLACE INTO mapel_items (id_mapel, items_json, created_by) VALUES (?, ?, ?)");
    $stmt->bind_param("isi", $id_mapel, $items_json, $id_guru);
    if ($stmt->execute()) {
        $message = "Item uji berhasil disimpan untuk mapel ini!";
    }
}

// Get mapel list
$mapel_list = [];
$mapel_result = $conn->query("SELECT * FROM mapel ORDER BY nama_mapel");
while ($row = $mapel_result->fetch_assoc()) {
    $mapel_list[] = $row;
}

// Get custom items for selected mapel
$custom_items = [];
$filter_mapel = isset($_GET['mapel']) ? intval($_GET['mapel']) : 0;
if ($filter_mapel > 0) {
    $items_result = $conn->query("SELECT items_json FROM mapel_items WHERE id_mapel = $filter_mapel");
    if ($items_result && $row = $items_result->fetch_assoc()) {
        $custom_items = json_decode($row['items_json'], true) ?: [];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Item Ujian Praktek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-cogs"></i> Kelola Item Ujian Praktek</h2>
        <a href="input_ujian_praktek.php" class="btn btn-primary">← Input Nilai</a>
    </div>

    <?php if (isset($message)): ?>
    <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="row">
        <div class="col-md-4">
            <label class="form-label fw-bold">Pilih Mapel:</label>
            <select class="form-select" onchange="location.href='?mapel='+this.value">
                <option value="0">-- Semua Mapel --</option>
                <?php foreach ($mapel_list as $mapel): ?>
                <option value="<?= $mapel['id_mapel'] ?>" <?= $filter_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($mapel['nama_mapel']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <?php if ($filter_mapel > 0): ?>
    <?php 
    $mapel_name = '';
    foreach ($mapel_list as $m) {
        if ($m['id_mapel'] == $filter_mapel) {
            $mapel_name = $m['nama_mapel'];
            break;
        }
    }
    ?>
    <div class="card mt-4">
        <div class="card-header bg-primary text-white">
            <h5>Edit Item Uji untuk "<?= htmlspecialchars($mapel_name) ?>"</h5>
        </div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="id_mapel" value="<?= $filter_mapel ?>">
                <div id="items-container">
                    <?php 
                    $current_items = $custom_items ?: ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil'];
                    foreach ($current_items as $index => $item_name):
                    ?>
                    <div class="input-group mb-2 item-row">
                        <span class="input-group-text"><?= $index + 1 ?></span>
                        <input type="text" name="item_names[<?= $index ?>]" class="form-control" 
                               value="<?= htmlspecialchars($item_name) ?>" placeholder="Nama item uji (max skor 20)" required>
                        <button type="button" class="btn btn-danger" onclick="removeItem(this)">Hapus</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="mt-3">
                    <button type="button" class="btn btn-success me-2" onclick="addItem()">
                        <i class="fas fa-plus"></i> Tambah Item
                    </button>
                    <button type="submit" class="btn btn-primary">Simpan Items</button>
                </div>
            </form>
        </div>
    </div>

    <div class="alert alert-info mt-3">
        <strong>Catatan:</strong> 
        - Item disimpan per-mapel di tabel `mapel_items`
        - Max 10 items per mapel
        - Di halaman input, items otomatis dimuat dari sini
        - Default 5 items jika belum diset
    </div>
    <?php endif; ?>
</div>

<script>
let itemIndex = <?= count($custom_items ?: []) ?>;

function addItem() {
    if (itemIndex >= 10) {
        alert('Max 10 items!');
        return;
    }
    const container = document.getElementById('items-container');
    const div = document.createElement('div');
    div.className = 'input-group mb-2 item-row';
    div.innerHTML = `
        <span class="input-group-text">${itemIndex + 1}</span>
        <input type="text" name="item_names[${itemIndex}]" class="form-control" placeholder="Nama item uji (max skor 20)" required>
        <button type="button" class="btn btn-danger" onclick="removeItem(this)">Hapus</button>
    `;
    container.appendChild(div);
    itemIndex++;
}

function removeItem(button) {
    if (document.querySelectorAll('.item-row').length <= 1) {
        alert('Minimal 1 item!');
        return;
    }
    button.closest('.item-row').remove();
    // Re-number
    document.querySelectorAll('.item-row .input-group-text').forEach((span, idx) => {
        span.textContent = idx + 1;
    });
}
</script>
</body>
</html>

