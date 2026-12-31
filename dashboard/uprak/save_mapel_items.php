<?php
header('Content-Type: application/json');
include '../../config/koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method']);
    exit;
}

// Ensure table exists
$conn->query("CREATE TABLE IF NOT EXISTS mapel_items (
    id int AUTO_INCREMENT PRIMARY KEY,
    id_mapel int NOT NULL,
    items_json TEXT NOT NULL,
    created_by int NOT NULL DEFAULT 1, -- admin
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_mapel (id_mapel)
)");

// Collect items
$item_names = [];
foreach ($_POST as $key => $value) {
    if (preg_match('/^item_names\[(\d+)\]$/', $key, $matches)) {
        $index = intval($matches[1]);
        $item_names[$index] = trim($value);
    }
}

if (empty($item_names)) {
    echo json_encode(['success' => false, 'message' => 'No items found']);
    exit;
}

// Reindex and filter empty
$items = array_values(array_filter($item_names, function($name) {
    return !empty(trim($name));
}));

if (empty($items)) {
    echo json_encode(['success' => false, 'message' => 'All items empty']);
    exit;
}

if (count($items) > 10) {
    echo json_encode(['success' => false, 'message' => 'Maximum 10 items allowed']);
    exit;
}

$items_json = json_encode($items);

$stmt = $conn->prepare("REPLACE INTO mapel_items (id_mapel, items_json, created_by) VALUES (?, ?, 1)");
$stmt->bind_param("is", $_POST['mapel_id'] ?? 0, $items_json);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Items saved successfully for ' . count($items) . ' items']);
} else {
    echo json_encode(['success' => false, 'message' => $conn->error]);
}
?>

