<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

include_once '../config/koneksi.php';

$message = '';
$message_type = '';
$table_analysis = null;

// Handle form actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Handle Table Analysis
    if (isset($_POST['action']) && $_POST['action'] === 'analyze') {
        if (isset($_FILES['analyze_file']) && $_FILES['analyze_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['analyze_file'];
            $filename = $file['name'];
            $ext = pathinfo($filename, PATHINFO_EXTENSION);
            
            if (strtolower($ext) !== 'sql') {
                $message = 'File harus berekstensi .sql';
                $message_type = 'danger';
            } else {
                $sql_content = file_get_contents($file['tmp_name']);
                
                // Get existing tables from database
                $existing_tables = [];
                $result = $conn->query("SHOW TABLES");
                while ($row = $result->fetch_row()) {
                    $existing_tables[] = $row[0];
                }
                
                // Extract table names from SQL file
                preg_match_all('/CREATE TABLE.*?`?(\w+)`?\s*\(/i', $sql_content, $matches);
                $import_tables = $matches[1] ?? [];
                
                // Find new tables (in import but not in database)
                $new_tables = array_diff($import_tables, $existing_tables);
                
                // Find missing tables (in database but not in import)
                $missing_tables = array_diff($existing_tables, $import_tables);
                
                // Common tables - analyze columns
                $common_tables = array_intersect($import_tables, $existing_tables);
                $column_differences = [];
                
                foreach ($common_tables as $table) {
                    // Get columns from existing table
                    $existing_cols = [];
                    $result = $conn->query("SHOW COLUMNS FROM `$table`");
                    while ($row = $result->fetch_assoc()) {
                        $existing_cols[$row['Field']] = $row['Type'];
                    }
                    
                    // Extract columns from CREATE TABLE in SQL
                    preg_match('/CREATE TABLE.*?' . preg_quote($table, '/') . '.*?\((.*?)\);/is', $sql_content, $col_match);
                    $import_cols = [];
                    if (isset($col_match[1])) {
                        $col_str = $col_match[1];
                        // Remove PRIMARY KEY, FOREIGN KEY, etc.
                        $col_str = preg_replace('/PRIMARY KEY.*?(,|$)/i', '', $col_str);
                        $col_str = preg_replace('/FOREIGN KEY.*?(,|$)/i', '', $col_str);
                        $col_str = preg_replace('/UNIQUE KEY.*?(,|$)/i', '', $col_str);
                        $col_str = preg_replace('/KEY.*?(,|$)/i', '', $col_str);
                        $col_str = preg_replace('/CONSTRAINT.*?(,|$)/i', '', $col_str);
                        
                        preg_match_all('/`?(\w+)`?\s+([\w()]+)/', $col_str, $col_matches);
                        if (!empty($col_matches[1])) {
                            foreach ($col_matches[1] as $idx => $col_name) {
                                $import_cols[$col_name] = $col_matches[2][$idx] ?? 'unknown';
                            }
                        }
                    }
                    
                    // Find new columns
                    $new_cols = array_diff(array_keys($import_cols), array_keys($existing_cols));
                    
                    // Find missing columns
                    $missing_cols = array_diff(array_keys($existing_cols), array_keys($import_cols));
                    
                    if (!empty($new_cols) || !empty($missing_cols)) {
                        $column_differences[$table] = [
                            'new' => $new_cols,
                            'missing' => $missing_cols
                        ];
                    }
                }
                
                $table_analysis = [
                    'existing_count' => count($existing_tables),
                    'import_count' => count($import_tables),
                    'new_tables' => $new_tables,
                    'missing_tables' => $missing_tables,
                    'common_tables' => $common_tables,
                    'column_differences' => $column_differences
                ];
            }
        } else {
            $message = 'Gagal upload file';
            $message_type = 'danger';
        }
    }
    
    // Handle Import Database
    if (isset($_POST['action']) && $_POST['action'] === 'import') {
        if (isset($_FILES['sql_file']) && $_FILES['sql_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['sql_file'];
            $filename = $file['name'];
            $ext = pathinfo($filename, PATHINFO_EXTENSION);
            
            // Get import options
            $import_mode = $_POST['import_mode'] ?? 'add';
            $drop_tables = isset($_POST['drop_tables']) && $_POST['drop_tables'] == 1;
            
            if (strtolower($ext) !== 'sql') {
                $message = 'File harus berekstensi .sql';
                $message_type = 'danger';
            } else {
                $sql_content = file_get_contents($file['tmp_name']);
                
                // Remove comments and split by semicolon
                $sql_content = preg_replace('/--.*$/m', '', $sql_content);
                $sql_content = preg_replace('/\/\*.*?\*\//s', '', $sql_content);
                
                // Modify INSERT statements based on mode
                if ($import_mode === 'replace') {
                    $sql_content = preg_replace('/INSERT INTO/i', 'REPLACE INTO', $sql_content);
                } elseif ($import_mode === 'ignore') {
                    $sql_content = preg_replace('/INSERT INTO/i', 'INSERT IGNORE INTO', $sql_content);
                }
                
                // Add DROP TABLE statements if requested
                if ($drop_tables) {
                    // Find all CREATE TABLE statements and add DROP TABLE before them
                    $sql_content = preg_replace_callback(
                        '/CREATE TABLE.*?`?(\w+)`?.*?\(/i',
                        function($matches) {
                            return "DROP TABLE IF EXISTS `{$matches[1]}`;\nCREATE TABLE";
                        },
                        $sql_content
                    );
                }
                
                // Split by semicolon but be careful with INSERT statements
                $queries = [];
                $current_query = '';
                $in_string = false;
                $string_char = '';
                
                for ($i = 0; $i < strlen($sql_content); $i++) {
                    $char = $sql_content[$i];
                    
                    if (($char === '"' || $char === "'") && $char === $string_char && ($i === 0 || $sql_content[$i-1] !== '\\')) {
                        $in_string = !$in_string;
                    } elseif (!$in_string && $char === ';') {
                        $query = trim($current_query);
                        if (!empty($query)) {
                            $queries[] = $query;
                        }
                        $current_query = '';
                        continue;
                    }
                    
                    $current_query .= $char;
                }
                
                // Add last query if exists
                $query = trim($current_query);
                if (!empty($query)) {
                    $queries[] = $query;
                }
                
                $success_count = 0;
                $error_count = 0;
                $errors = [];
                
                $conn->begin_transaction();
                
                foreach ($queries as $q) {
                    $q = trim($q);
                    if (empty($q)) continue;
                    
                    if ($conn->query($q)) {
                        $success_count++;
                    } else {
                        $error_count++;
                        $errors[] = $conn->error;
                    }
                }
                
                // Get mode description
                $mode_desc = [
                    'add' => 'Tambah Data (ADD)',
                    'replace' => 'Ganti Data (REPLACE)', 
                    'ignore' => 'Abaikan Jika Ada (IGNORE)'
                ];
                $mode_text = $mode_desc[$import_mode] ?? 'Tambah Data';
                $drop_text = $drop_tables ? ' dengan DROP TABLE' : '';
                
                if ($error_count === 0) {
                    $conn->commit();
                    $message = "Import berhasil! $success_count query berhasil dieksekusi. (Mode: $mode_text$drop_text)";
                    $message_type = 'success';
                } else {
                    $conn->rollback();
                    $message = "Import selesai dengan kesalahan: $success_count berhasil, $error_count gagal. (Mode: $mode_text$drop_text)";
                    $message_type = 'warning';
                }
            }
        } else {
            $message = 'Gagal upload file';
            $message_type = 'danger';
        }
    }

    // Handle Export Database
    if (isset($_POST['action']) && $_POST['action'] === 'export') {
        $tables = $_POST['tables'] ?? [];
        
        if (empty($tables)) {
            $message = 'Pilih setidaknya satu tabel untuk di-export';
            $message_type = 'danger';
        } else {
            // Generate SQL dump
            $sql_dump = "-- Database Export epoin2025\n";
            $sql_dump .= "-- Date: " . date('Y-m-d H:i:s') . "\n\n";
            $sql_dump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
            
            foreach ($tables as $table) {
                // Get CREATE TABLE statement
                $result = $conn->query("SHOW CREATE TABLE `$table`");
                if ($result && $row = $result->fetch_assoc()) {
                    $sql_dump .= "-- Table: $table\n";
                    $sql_dump .= "DROP TABLE IF EXISTS `$table`;\n";
                    $sql_dump .= $row['Create Table'] . ";\n\n";
                }
                
                // Get data
                $result = $conn->query("SELECT * FROM `$table`");
                if ($result) {
                    while ($row = $result->fetch_assoc()) {
                        $values = array_map(function($val) use ($conn) {
                            if ($val === null) return 'NULL';
                            return "'" . $conn->real_escape_string($val) . "'";
                        }, $row);
                        
                        $sql_dump .= "INSERT INTO `$table` (`" . implode('`, `', array_keys($row)) . "`) VALUES (" . implode(', ', $values) . ");\n";
                    }
                    $sql_dump .= "\n";
                }
            }
            
            $sql_dump .= "SET FOREIGN_KEY_CHECKS=1;\n";
            
            // Download file
            $filename = 'epoin2025_export_' . date('Y-m-d_His') . '.sql';
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($sql_dump));
            echo $sql_dump;
            exit;
        }
    }

    // Handle Truncate Table
    if (isset($_POST['action']) && $_POST['action'] === 'truncate') {
        $tables_to_truncate = $_POST['tables_truncate'] ?? [];
        
        if (empty($tables_to_truncate)) {
            $message = 'Pilih setidaknya satu tabel untuk dihapus isinya!';
            $message_type = 'danger';
        } else {
            $conn->begin_transaction();
            $success_count = 0;
            $error_count = 0;
            $errors = [];
            
            foreach ($tables_to_truncate as $table) {
                $result = $conn->query("SHOW TABLES LIKE '$table'");
                if ($result->num_rows > 0) {
                    if ($conn->query("TRUNCATE TABLE `$table`")) {
                        $success_count++;
                    } else {
                        $error_count++;
                        $errors[] = $conn->error;
                    }
                } else {
                    $error_count++;
                }
            }
            
            if ($error_count === 0) {
                $conn->commit();
                $message = "Berhasil menghapus isi $success_count tabel!";
                $message_type = 'success';
            } else {
                $conn->rollback();
                $message = "Gagal: $success_count berhasil, $error_count gagal.";
                $message_type = 'warning';
            }
        }
    }

    // Handle Drop Table (Delete Table Permanently)
    if (isset($_POST['action']) && $_POST['action'] === 'drop') {
        $tables_to_drop = $_POST['tables_drop'] ?? [];
        
        if (empty($tables_to_drop)) {
            $message = 'Pilih setidaknya satu tabel untuk dihapus!';
            $message_type = 'danger';
        } else {
            $conn->begin_transaction();
            $success_count = 0;
            $error_count = 0;
            $errors = [];
            
            foreach ($tables_to_drop as $table) {
                $result = $conn->query("SHOW TABLES LIKE '$table'");
                if ($result->num_rows > 0) {
                    // Drop the table
                    if ($conn->query("DROP TABLE IF EXISTS `$table`")) {
                        $success_count++;
                    } else {
                        $error_count++;
                        $errors[] = $conn->error;
                    }
                } else {
                    $error_count++;
                }
            }
            
            if ($error_count === 0) {
                $conn->commit();
                $message = "Berhasil menghapus $success_count tabel secara permanen!";
                $message_type = 'success';
            } else {
                $conn->rollback();
                $message = "Gagal: $success_count berhasil, $error_count gagal.";
                $message_type = 'warning';
            }
        }
    }
}

// Get list of tables
$tables_result = $conn->query("SHOW TABLES");
$tables = [];
while ($row = $tables_result->fetch_row()) {
    $tables[] = $row[0];
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kelola Database - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background-color: #f0f2f5;
        }
        .card {
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .nav-tabs .nav-link {
            border: none;
            color: #495057;
            font-weight: 500;
            padding: 12px 24px;
        }
        .nav-tabs .nav-link.active {
            border: none;
            border-bottom: 3px solid #4e73df;
            color: #4e73df;
            background: transparent;
        }
        .nav-tabs .nav-link:hover {
            border: none;
            border-bottom: 3px solid #e9ecef;
        }
        .table-list {
            max-height: 300px;
            overflow-y: auto;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <a href="../dashboard/admin.php" class="btn btn-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> Kembali
                </a>
                <h2 class="d-inline-block ms-2 mb-0">Kelola Database</h2>
            </div>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
            <?= $message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <ul class="nav nav-tabs" id="dbTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="analyze-tab" data-bs-toggle="tab" data-bs-target="#analyze" type="button">
                    <i class="bi bi-clipboard-data"></i> Analisa Tabel
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="update-tab" data-bs-toggle="tab" data-bs-target="#update" type="button">
                    <i class="bi bi-arrow-repeat"></i> Update Database
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="import-tab" data-bs-toggle="tab" data-bs-target="#import" type="button">
                    <i class="bi bi-upload"></i> Import Database
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="export-tab" data-bs-toggle="tab" data-bs-target="#export" type="button">
                    <i class="bi bi-download"></i> Export Database
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="truncate-tab" data-bs-toggle="tab" data-bs-target="#truncate" type="button">
                    <i class="bi bi-trash"></i> Hapus Isi Tabel
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="drop-tab" data-bs-toggle="tab" data-bs-target="#drop" type="button">
                    <i class="bi bi-x-circle"></i> Hapus Tabel
                </button>
            </li>
        </ul>

        <div class="tab-content p-4 bg-white border border-top-0 rounded-bottom">
            
            <!-- ANALYZE TAB -->
            <div class="tab-pane fade" id="analyze" role="tabpanel">
                <h4><i class="bi bi-clipboard-data"></i> Analisa Tabel</h4>
                <p class="text-muted">Upload file .sql untuk melihat perbedaan antara tabel di database dengan tabel yang akan di-import.</p>
                
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="analyze">
                    
                    <div class="mb-3">
                        <label for="analyze_file" class="form-label">Pilih File SQL untuk Dianalisa</label>
                        <input type="file" class="form-control" id="analyze_file" name="analyze_file" accept=".sql" required>
                    </div>
                    
                    <button type="submit" class="btn btn-info">
                        <i class="bi bi-search"></i> Analisa Tabel
                    </button>
                </form>
                
                <?php if ($table_analysis): ?>
                <hr>
                <h5>Hasil Analisa:</h5>
                
                <div class="row mb-3">
                    <div class="col-md-4">
                        <div class="card text-center">
                            <div class="card-body">
                                <h3 class="text-primary"><?= $table_analysis['existing_count'] ?></h3>
                                <p class="mb-0">Tabel di Database</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-center">
                            <div class="card-body">
                                <h3 class="text-info"><?= $table_analysis['import_count'] ?></h3>
                                <p class="mb-0">Tabel di File SQL</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-center">
                            <div class="card-body">
                                <h3 class="text-secondary"><?= count($table_analysis['common_tables']) ?></h3>
                                <p class="mb-0">Tabel Sama</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <?php if (!empty($table_analysis['new_tables'])): ?>
                <div class="alert alert-success">
                    <h5><i class="bi bi-plus-circle"></i> Tabel Baru (akan ditambahkan):</h5>
                    <ul class="mb-0">
                        <?php foreach ($table_analysis['new_tables'] as $table): ?>
                        <li><strong><?= $table ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
                
                <?php if (!empty($table_analysis['missing_tables'])): ?>
                <div class="alert alert-warning">
                    <h5><i class="bi bi-dash-circle"></i> Tabel Tidak Ada di File (tidak akan diubah):</h5>
                    <ul class="mb-0">
                        <?php foreach ($table_analysis['missing_tables'] as $table): ?>
                        <li><strong><?= $table ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
                
                <?php if (!empty($table_analysis['column_differences'])): ?>
                <div class="alert alert-info">
                    <h5><i class="bi bi-columns"></i> Perbedaan Kolom:</h5>
                    <?php foreach ($table_analysis['column_differences'] as $table => $diff): ?>
                    <div class="mt-2">
                        <strong><?= $table ?></strong>:
                        <?php if (!empty($diff['new'])): ?>
                        <span class="text-success">+<?= implode(', ', $diff['new']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($diff['new']) && !empty($diff['missing'])): ?>, <?php endif; ?>
                        <?php if (!empty($diff['missing'])): ?>
                        <span class="text-danger">-<?= implode(', ', $diff['missing']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <?php if (empty($table_analysis['new_tables']) && empty($table_analysis['missing_tables']) && empty($table_analysis['column_differences'])): ?>
                <div class="alert alert-success">
                    <h5><i class="bi bi-check-circle"></i> Semua tabel dan kolom sudah sama!</h5>
                    <p class="mb-0">Tidak ada perbedaan antara database dan file SQL.</p>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- UPDATE TAB -->
            <div class="tab-pane fade show active" id="update" role="tabpanel">
                <h4><i class="bi bi-arrow-repeat"></i> Update Database</h4>
                <p class="text-muted">Jalankan script SQL untuk memperbarui struktur database.</p>
                
                <div class="card mb-3">
                    <div class="card-body">
                        <h5 class="card-title">Update Otomatis</h5>
                        <p class="card-text">Klik tombol di bawah untuk menjalankan semua update yang tersedia.</p>
                        <a href="leger/update_database.php" class="btn btn-primary" target="_blank">
                            <i class="bi bi-play-fill"></i> Jalankan Update Database
                        </a>
                    </div>
                </div>

                <div class="alert alert-info">
                    <h5><i class="bi bi-info-circle"></i> Catatan:</h5>
                    <ul class="mb-0">
                        <li>Update database akan menambahkan kolom/tabel yang belum ada</li>
                        <li>Data yang ada tidak akan dihapus</li>
                        <li>Jika terjadi kesalahan, segera hubungi developer</li>
                    </ul>
                </div>
            </div>

            <!-- IMPORT TAB -->
            <div class="tab-pane fade" id="import" role="tabpanel">
                <h4><i class="bi bi-upload"></i> Import Database</h4>
                <p class="text-muted">Upload file .sql untuk mengimpor data ke database.</p>
                
                <form method="POST" enctype="multipart/form-data" id="importForm">
                    <input type="hidden" name="action" value="import">
                    
                    <div class="mb-3">
                        <label for="sql_file" class="form-label">Pilih File SQL</label>
                        <input type="file" class="form-control" id="sql_file" name="sql_file" accept=".sql" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Mode Import:</label>
                        <div class="card">
                            <div class="card-body">
                                <div class="form-check mb-2">
                                    <input class="form-check-input import-mode" type="radio" name="import_mode" id="mode_add" value="add" checked>
                                    <label class="form-check-label" for="mode_add">
                                        <strong>Tambah Data (ADD)</strong>
                                        <br><small class="text-muted">Menambahkan data baru. Jika PRIMARY KEY sama, akan error. (Default)</small>
                                    </label>
                                </div>
                                <div class="form-check mb-2">
                                    <input class="form-check-input import-mode" type="radio" name="import_mode" id="mode_replace" value="replace">
                                    <label class="form-check-label" for="mode_replace">
                                        <strong>Ganti Data (REPLACE)</strong>
                                        <br><small class="text-muted">Mengganti data jika PRIMARY KEY sudah ada.</small>
                                    </label>
                                </div>
                                <div class="form-check mb-2">
                                    <input class="form-check-input import-mode" type="radio" name="import_mode" id="mode_ignore" value="ignore">
                                    <label class="form-check-label" for="mode_ignore">
                                        <strong>Abaikan Jika Ada (IGNORE)</strong>
                                        <br><small class="text-muted">Mengabaikan data jika PRIMARY KEY sudah ada.</small>
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="drop_tables" id="drop_tables" value="1">
                                    <label class="form-check-label" for="drop_tables">
                                        <strong>Hapus Tabel terlebih dahulu (DROP)</strong>
                                        <br><small class="text-muted">Menghapus tabel sebelum import. <span class="text-danger">Berpotensi menghapus semua data!</span></small>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="alert alert-warning">
                        <h5><i class="bi bi-exclamation-triangle"></i> Peringatan:</h5>
                        <ul class="mb-0">
                            <li><strong>ADD</strong>: Menambahkan data, tidak menghapus yang sudah ada</li>
                            <li><strong>REPLACE</strong>: Mengganti data yang sama berdasarkan PRIMARY KEY</li>
                            <li><strong>IGNORE</strong>: Mengabaikan data yang sudah ada</li>
                            <li><strong>DROP</strong>: <span class="text-danger">Menghapus tabel terlebih dahulu!</span></li>
                        </ul>
                    </div>
                    
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-upload"></i> Import Data
                    </button>
                </form>
            </div>

            <!-- EXPORT TAB -->
            <div class="tab-pane fade" id="export" role="tabpanel">
                <h4><i class="bi bi-download"></i> Export Database</h4>
                <p class="text-muted">Pilih tabel yang ingin di-export lalu klik tombol download.</p>
                
                <form method="POST" id="exportForm">
                    <input type="hidden" name="action" value="export">
                    
                    <div class="mb-3">
                        <label class="form-label">Pilih Tabel:</label>
                        <div class="card">
                            <div class="card-body table-list">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="selectAll">
                                    <label class="form-check-label fw-bold" for="selectAll">
                                        Pilih Semua
                                    </label>
                                </div>
                                <hr>
                                <?php foreach ($tables as $table): ?>
                                <div class="form-check">
                                    <input class="form-check-input table-checkbox" type="checkbox" name="tables[]" value="<?= $table ?>" id="table_<?= $table ?>">
                                    <label class="form-check-label" for="table_<?= $table ?>">
                                        <?= $table ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-download"></i> Download SQL
                    </button>
                    <button type="button" class="btn btn-secondary" id="selectAllBtn">
                        Pilih Semua
                    </button>
                </form>
            </div>

            <!-- TRUNCATE TAB -->
            <div class="tab-pane fade" id="truncate" role="tabpanel">
                <h4><i class="bi bi-trash"></i> Hapus Isi Tabel</h4>
                <p class="text-muted">Pilih tabel yang ingin dihapus isinya (data akan dihapus, struktur tabel tetap).</p>
                
                <div class="alert alert-danger">
                    <h5><i class="bi bi-exclamation-triangle"></i> Peringatan:</h5>
                    <ul class="mb-0">
                        <li>Aksi ini akan menghapus <strong>semua data</strong> di tabel yang dipilih</li>
                        <li>Struktur tabel dan kolom <strong>tidak akan berubah</strong></li>
                        <li>Data yang dihapus <strong>tidak dapat dikembalikan</strong>!</li>
                    </ul>
                </div>
                
                <form method="POST" id="truncateForm">
                    <input type="hidden" name="action" value="truncate">
                    
                    <div class="mb-3">
                        <label class="form-label">Pilih Tabel:</label>
                        <div class="card">
                            <div class="card-body table-list">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="selectAllTruncate">
                                    <label class="form-check-label fw-bold" for="selectAllTruncate">
                                        Pilih Semua
                                    </label>
                                </div>
                                <hr>
                                <?php foreach ($tables as $table): ?>
                                <div class="form-check">
                                    <input class="form-check-input table-checkbox-truncate" type="checkbox" name="tables_truncate[]" value="<?= $table ?>" id="truncate_<?= $table ?>">
                                    <label class="form-check-label" for="truncate_<?= $table ?>">
                                        <?= $table ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-danger" onclick="return confirm('Apakah Anda yakin ingin menghapus isi tabel yang dipilih? Tindakan ini tidak dapat dibatalkan!')">
                        <i class="bi bi-trash"></i> Hapus Isi Tabel
                    </button>
                    <button type="button" class="btn btn-secondary" id="selectAllTruncateBtn">
                        Pilih Semua
                    </button>
                </form>
            </div>

            <!-- DROP TABLE TAB -->
            <div class="tab-pane fade" id="drop" role="tabpanel">
                <h4><i class="bi bi-x-circle"></i> Hapus Tabel</h4>
                <p class="text-muted">Pilih tabel yang ingin dihapus secara permanen (tabel dan semua data akan dihapus).</p>
                
                <div class="alert alert-danger">
                    <h5><i class="bi bi-exclamation-triangle"></i> PERINGATAN KRITIS:</h5>
                    <ul class="mb-0">
                        <li>Aksi ini akan menghapus <strong>tabel secara permanen</strong> dari database!</li>
                        <li><strong>Semua data</strong> di dalam tabel akan hilang selamanya!</li>
                        <li>Struktur tabel <strong>tidak dapat dikembalikan</strong> setelah dihapus!</li>
                        <li>Pastikan Anda sudah melakukan <strong>export</strong> jika masih membutuhkan data!</li>
                    </ul>
                </div>
                
                <form method="POST" id="dropForm">
                    <input type="hidden" name="action" value="drop">
                    
                    <div class="mb-3">
                        <label class="form-label">Pilih Tabel:</label>
                        <div class="card">
                            <div class="card-body table-list">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="selectAllDrop">
                                    <label class="form-check-label fw-bold text-danger" for="selectAllDrop">
                                        Pilih Semua
                                    </label>
                                </div>
                                <hr>
                                <?php foreach ($tables as $table): ?>
                                <div class="form-check">
                                    <input class="form-check-input table-checkbox-drop" type="checkbox" name="tables_drop[]" value="<?= $table ?>" id="drop_<?= $table ?>">
                                    <label class="form-check-label" for="drop_<?= $table ?>">
                                        <?= $table ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-danger" onclick="return confirm('Apakah Anda YAKIN ingin menghapus tabel yang dipilih? Tindakan ini PERMANEN dan tidak dapat dibatalkan!')">
                        <i class="bi bi-x-circle"></i> Hapus Tabel
                    </button>
                    <button type="button" class="btn btn-secondary" id="selectAllDropBtn">
                        Pilih Semua
                    </button>
                </form>
            </div>
        </div>

        <div class="mt-3 text-muted text-center">
            <small>Database: epoin2025 | Total Tabel: <?= count($tables) ?></small>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Select all functionality for Export
        document.getElementById('selectAll').addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('.table-checkbox');
            checkboxes.forEach(cb => cb.checked = this.checked);
        });

        document.getElementById('selectAllBtn').addEventListener('click', function() {
            const checkboxes = document.querySelectorAll('.table-checkbox');
            const allChecked = Array.from(checkboxes).every(cb => cb.checked);
            
            checkboxes.forEach(cb => cb.checked = !allChecked);
            document.getElementById('selectAll').checked = !allChecked;
        });

        // Form validation for export
        document.getElementById('exportForm').addEventListener('submit', function(e) {
            const checkboxes = document.querySelectorAll('.table-checkbox:checked');
            if (checkboxes.length === 0) {
                e.preventDefault();
                alert('Pilih setidaknya satu tabel untuk di-export!');
            }
        });

        // Select all functionality for Truncate
        document.getElementById('selectAllTruncate').addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('.table-checkbox-truncate');
            checkboxes.forEach(cb => cb.checked = this.checked);
        });

        document.getElementById('selectAllTruncateBtn').addEventListener('click', function() {
            const checkboxes = document.querySelectorAll('.table-checkbox-truncate');
            const allChecked = Array.from(checkboxes).every(cb => cb.checked);
            
            checkboxes.forEach(cb => cb.checked = !allChecked);
            document.getElementById('selectAllTruncate').checked = !allChecked;
        });

        // Form validation for truncate
        document.getElementById('truncateForm').addEventListener('submit', function(e) {
            const checkboxes = document.querySelectorAll('.table-checkbox-truncate:checked');
            if (checkboxes.length === 0) {
                e.preventDefault();
                alert('Pilih setidaknya satu tabel untuk dihapus isinya!');
            }
        });

        // Select all functionality for Drop
        document.getElementById('selectAllDrop').addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('.table-checkbox-drop');
            checkboxes.forEach(cb => cb.checked = this.checked);
        });

        document.getElementById('selectAllDropBtn').addEventListener('click', function() {
            const checkboxes = document.querySelectorAll('.table-checkbox-drop');
            const allChecked = Array.from(checkboxes).every(cb => cb.checked);
            
            checkboxes.forEach(cb => cb.checked = !allChecked);
            document.getElementById('selectAllDrop').checked = !allChecked;
        });

        // Form validation for drop table
        document.getElementById('dropForm').addEventListener('submit', function(e) {
            const checkboxes = document.querySelectorAll('.table-checkbox-drop:checked');
            if (checkboxes.length === 0) {
                e.preventDefault();
                alert('Pilih setidaknya satu tabel untuk dihapus!');
            }
        });
    </script>

</body>
</html>
