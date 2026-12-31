<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}
include '../config/koneksi.php';

// Check if ID parameter exists
if (!isset($_GET['id'])) {
    header("Location: data_poin.php");
    exit();
}

$id_poin = $_GET['id'];

// Fetch existing data
$query = "SELECT * FROM poin WHERE id_poin = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id_poin);
$stmt->execute();
$result = $stmt->get_result();
$poin_data = $result->fetch_assoc();

if (!$poin_data) {
    header("Location: data_poin.php?error=notfound");
    exit();
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $keterangan = $_POST['keterangan'];
    $poin = $_POST['poin'];

    // Validate input
    if (!empty($keterangan) && is_numeric($poin)) {
        // Update data in database
        $update_query = "UPDATE poin SET keterangan = ?, poin = ? WHERE id_poin = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("sii", $keterangan, $poin, $id_poin);
        
        if ($update_stmt->execute()) {
            header("Location: data_poin.php?success=edit");
            exit();
        } else {
            $error = "Gagal mengupdate data: " . $conn->error;
        }
    } else {
        $error = "Harap isi semua field dengan benar!";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Edit Data Poin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .container {
            max-width: 600px;
        }
    </style>
</head>
<body>
<div class="container mt-4">
    <h3>Edit Data Poin</h3>
    
    <?php if (isset($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <form method="POST" action="">
        <div class="mb-3">
            <label for="keterangan" class="form-label">Keterangan</label>
            <input type="text" class="form-control" id="keterangan" name="keterangan" 
                   value="<?= htmlspecialchars($poin_data['keterangan']) ?>" required>
        </div>
        <div class="mb-3">
            <label for="poin" class="form-label">Poin</label>
            <input type="number" class="form-control" id="poin" name="poin" 
                   value="<?= htmlspecialchars($poin_data['poin']) ?>" required>
        </div>
        
        <div class="d-flex justify-content-between">
            <button type="submit" class="btn btn-primary">Update</button>
            <a href="data_poin.php" class="btn btn-secondary">Kembali</a>
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>