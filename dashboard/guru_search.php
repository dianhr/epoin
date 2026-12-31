<?php
include '../config/koneksi.php';

if (isset($_GET['term'])) {
    $term = '%' . $_GET['term'] . '%';

    // Siapkan query dengan prepared statement untuk keamanan
    $stmt = $conn->prepare("SELECT id_guru, nama_guru FROM guru WHERE nama_guru LIKE ? LIMIT 10");
    $stmt->bind_param("s", $term);
    $stmt->execute();
    $result = $stmt->get_result();

    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = [
            'label' => $row['nama_guru'], // ditampilkan di autocomplete
            'value' => $row['id_guru']    // disimpan di input hidden
        ];
    }

    echo json_encode($data);
}
?>
