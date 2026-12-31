<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}
include '../../config/koneksi.php';

// Handle save
$message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Collect items
    $item_names = [];
    foreach ($_POST as $key => $value) {
        if (preg_match('/^item_names\[(\d+)\]$/', $key, $matches)) {
            $index = intval($matches[1]);
            $item_names[$index] = trim($value);
        }
    }

    if (!empty($item_names)) {
        $items = array_values(array_filter($item_names, fn($name) => !empty(trim($name))));
        if (count($items) >= 1 && count($items) <= 10) {
            $items_json = json_encode($items);
            $mapel_id = intval($_POST['id_mapel']);
            
            // Ensure table
            $conn->query("CREATE TABLE IF NOT EXISTS mapel_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                id_mapel INT NOT NULL,
                items_json TEXT NOT NULL,
                created_by INT NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY unique_mapel (id_mapel)
            )");
            
            $stmt = $conn->prepare("REPLACE INTO mapel_items (id_mapel, items_json, created_by) VALUES (?, ?, 1)");
            $stmt->bind_param("is", $mapel_id, $items_json);
            if ($stmt->execute()) {
                $message = '<div class="alert alert-success">Items berhasil disimpan (' . count($items) . ' items)!</div>';
            } else {
                $message = '<div class="alert alert-danger">Error: ' . $conn->error . '</div>';
            }
        } else {
            $message = '<div class="alert alert-warning">1-10 items required.</div>';
        }
    }
}

// Get mapels
$mapels = [];
$res = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel");
while ($row = $res->fetch_assoc()) $mapels[] = $row;

$selected_mapel = isset($_GET['mapel']) ? intval($_GET['mapel']) : 0;
$custom_items = [];
if ($selected_mapel) {
    $res = $conn->query("SELECT items_json FROM mapel_items WHERE id_mapel = $selected_mapel");
    if ($row = $res->fetch_assoc()) {
        $custom_items = json_decode($row['items_json'], true) ?: [];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Kelola Items Ujian Praktek - Admin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-gear-fill text-warning"></i> Kelola Items Ujian Praktek</h2>
        <a href="index.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>

    <?= $message ?>

    <div class="row">
        <div class="col-md-4">
            <label class="form-label fw-bold">Pilih Mapel:</label>
            <select name="mapel" class="form-select" onchange="location.href='?mapel='+this.value">
                <option value="0">Semua Mapel</option>
                <?php foreach ($mapels as $m): ?>
                <option value="<?= $m['id_mapel'] ?>" <?= $selected_mapel == $m['id_mapel'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($m['nama_mapel']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <?php if ($selected_mapel): 
        $mapel_name = '';
        foreach ($mapels as $m) if ($m['id_mapel'] == $selected_mapel) $mapel_name = $m['nama_mapel'];
    ?>
    <div class="card mt-4">
        <div class="card-header bg-primary text-white">
            <h5>Items untuk "<?= htmlspecialchars($mapel_name) ?>" (<?= count($custom_items) ?> items)</h5>
        </div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="id_mapel" value="<?= $selected_mapel ?>">
                <div id="items-container">
                    <?php $items = $custom_items ?: ['Teknik Pelaksanaan', 'Keselamatan Kerja', 'Efisiensi Waktu', 'Kreativitas Solusi', 'Kualitas Hasil'];
                    foreach ($items as $i => $item): ?>
                    <div class="input-group mb-2 item-row">
                        <span class="input-group-text"><?= $i+1 ?></span>
                        <input type="text" name="item_names[<?= $i ?>]" class="form-control" value="<?= htmlspecialchars($item) ?>" required>
                        <button type="button" class="btn btn-outline-danger" onclick="removeItem(this)">Hapus</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="mt-3">
                    <button type="button" class="btn btn-success me-2" onclick="addItem()">Tambah Item</button>
                    <button type="submit" class="btn btn-primary">Simpan Items</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="mt-4 p-3 bg-light rounded">
        <h6><i class="bi bi-info-circle"></i> Petunjuk:</h6>
        <ul>
            <li>Pilih mapel → edit items (max 10, min 1)</li>
            <li>Data tersimpan di tabel <code>mapel_items</code> (JSON array per mapel)</li>
            <li>Otomatis digunakan di input nilai guru</li>
            <li>Default 5 items jika belum ada</li>
        </ul>
    </div>
</div>

<script>
let itemIndex = <?= count($items ?? []) ?>;

function addItem() {
    if (itemIndex >= 10) return alert('Max 10 items!');
    const container = document.getElementById('items-container');
    const div = document.createElement('div');
    div.className = 'input-group mb-2 item-row';
    div.innerHTML = `
        <span class="input-group-text">${itemIndex + 1}</span>
        <input type="text" name="item_names[${itemIndex}]" class="form-control" required>
        <button type="button" class="btn btn-outline-danger" onclick="removeItem(this)">Hapus</button>
    `;
    container.appendChild(div);
    itemIndex++;
    renumberItems();
}

function removeItem(btn) {
    if (document.querySelectorAll('.item-row').length <= 1) return alert('Min 1 item!');
    btn.closest('.item-row').remove();
    renumberItems();
}

function renumberItems() {
    document.querySelectorAll('.item-row .input-group-text').forEach((span, idx) => span.textContent = idx + 1);
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

