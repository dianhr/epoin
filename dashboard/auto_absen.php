<?php
// cron/auto_absen.php

// Set timezone
date_default_timezone_set('Asia/Jakarta');

// Include koneksi.php, adjust path as needed
// Assuming cron/ is at the same level as dashboard/, pages/, etc.
include __DIR__ . '/../config/koneksi.php';

// --- SCRIPT CONFIGURATION ---
$tanggal_absensi = date('Y-m-d');
$status_default = 'Hadir';
$log_file = __DIR__ . '/auto_absen_log.txt';

// Function to log messages
function log_message($message) {
    global $log_file;
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($log_file, "[$timestamp] " . $message . PHP_EOL, FILE_APPEND);
}

log_message("--- Cron Job Started ---");

// 1. Get all active classes that should have attendance
$sql_all_classes = "SELECT id_kelas, nama_kelas FROM tb_kelas";
$result_all_classes = $conn->query($sql_all_classes);

if (!$result_all_classes) {
    log_message("ERROR: Could not query tb_kelas. " . $conn->error);
    exit;
}

$all_classes = [];
while ($row = $result_all_classes->fetch_assoc()) {
    $all_classes[] = $row;
}

if (empty($all_classes)) {
    log_message("INFO: No classes found in tb_kelas. Exiting.");
    exit;
}

log_message("INFO: Found " . count($all_classes) . " total classes.");

// 2. Get classes that have already submitted attendance for today
$sql_submitted_classes = "SELECT DISTINCT s.id_kelas
                          FROM absensi a
                          JOIN tb_siswa s ON a.id_siswa = s.id_siswa
                          WHERE a.tanggal = ?";
$stmt_submitted = $conn->prepare($sql_submitted_classes);
$stmt_submitted->bind_param("s", $tanggal_absensi);
$stmt_submitted->execute();
$result_submitted = $stmt_submitted->get_result();

$submitted_class_ids = [];
while ($row = $result_submitted->fetch_assoc()) {
    $submitted_class_ids[] = $row['id_kelas'];
}
$stmt_submitted->close();

log_message("INFO: Found " . count($submitted_class_ids) . " classes that have already submitted attendance.");

// 3. Find classes that have NOT submitted attendance
$classes_to_process = [];
foreach ($all_classes as $class) {
    if (!in_array($class['id_kelas'], $submitted_class_ids)) {
        $classes_to_process[] = $class;
    }
}

if (empty($classes_to_process)) {
    log_message("INFO: All classes have submitted attendance. No action needed. Exiting.");
    exit;
}

log_message("INFO: Found " . count($classes_to_process) . " classes to process: " . implode(', ', array_column($classes_to_process, 'nama_kelas')));

// 4. For each missing class, get all students and insert default attendance
$total_students_processed = 0;
$conn->begin_transaction();

try {
    foreach ($classes_to_process as $class) {
        $id_kelas = $class['id_kelas'];
        
        // Get all students in this class
        $sql_students = "SELECT id_siswa FROM tb_siswa WHERE id_kelas = ?";
        $stmt_students = $conn->prepare($sql_students);
        $stmt_students->bind_param("i", $id_kelas);
        $stmt_students->execute();
        $result_students = $stmt_students->get_result();
        
        $students_in_class = [];
        while ($row = $result_students->fetch_assoc()) {
            $students_in_class[] = $row['id_siswa'];
        }
        $stmt_students->close();

        if (empty($students_in_class)) {
            log_message("WARNING: Class '{$class['nama_kelas']}' (ID: $id_kelas) has no students. Skipping.");
            continue;
        }

        // Prepare statement for inserting attendance
        $stmt_insert = $conn->prepare(
            "INSERT INTO absensi (id_siswa, tanggal, status) VALUES (?, ?, ?)"
        );

        foreach ($students_in_class as $id_siswa) {
            // Insert default status for each student
            $stmt_insert->bind_param("iss", $id_siswa, $tanggal_absensi, $status_default);
            $stmt_insert->execute();
            $total_students_processed++;
        }
        $stmt_insert->close();
        log_message("SUCCESS: Processed class '{$class['nama_kelas']}' (ID: $id_kelas) for " . count($students_in_class) . " students.");
    }

    $conn->commit();
    log_message("--- Cron Job Finished Successfully. Total students processed: $total_students_processed ---");
    echo "Auto-attendance process finished. Processed $total_students_processed students in " . count($classes_to_process) . " classes.";

} catch (Exception $e) {
    $conn->rollback();
    log_message("FATAL ERROR: Transaction rolled back. " . $e->getMessage());
    echo "An error occurred: " . $e->getMessage();
}

$conn->close();
?>