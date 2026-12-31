<?php
// Set header sebagai JSON
header('Content-Type: application/json');

// Coba koneksi ke database
try {
    include '../../config/koneksi.php';
} catch (Exception $e) {
    echo json_encode(['error' => 'Koneksi database gagal: ' . $e->getMessage()]);
    exit;
}

$search = isset($_GET['term']) ? trim($_GET['term']) : '';
$guru_list = [];

if (!empty($search)) {
    // Pastikan tb_guru ada dan kolom nama_guru ada
    $stmt = $conn->prepare("SELECT nama_guru FROM guru WHERE nama_guru LIKE ? ORDER BY nama_guru ASC LIMIT 10");
    
    if ($stmt) {
        $searchTerm = "%" . $search . "%";
        $stmt->bind_param("s", $searchTerm);
        
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                // Menggunakan 'label' dan 'value' untuk kompatibilitas yang lebih baik
                $guru_list[] = ['label' => $row['nama_guru'], 'value' => $row['nama_guru']];
            }
        } else {
            // Jika query gagal dieksekusi
            echo json_encode(['error' => 'Query execution failed: ' . $stmt->error]);
            exit;
        }
        $stmt->close();
    } else {
        // Jika prepare statement gagal
        echo json_encode(['error' => 'Prepare statement failed: ' . $conn->error]);
        exit;
    }
}

echo json_encode($guru_list);
?>