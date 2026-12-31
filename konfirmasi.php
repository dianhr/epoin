<?php
session_start();
require_once 'config/koneksi.php';

// Hanya user yang sudah login (admin / guru / walas) yang diizinkan
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru', 'walas'], true)) {
    header('Location: login.php');
    exit;
}

$action_msg = '';
$allowedFields = [
    'nama_siswa'    => 'nama_siswa',
    'nis'           => 'nis',
    'nisn'          => 'nisn',
    'tempat_lahir'  => 'tempat_lahir',
    'tanggal_lahir' => 'ok_tanggal_lahir',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $field    = trim((string)($_POST['field'] ?? ''));
    $status   = trim((string)($_POST['status'] ?? ''));

    if ($id_siswa > 0 && isset($allowedFields[$field])) {
        $target_field = $allowedFields[$field];

        $current_value = '';
        $stmtGet = $conn->prepare("SELECT `$target_field` FROM tb_siswa WHERE id_siswa = ?");
        $stmtGet->bind_param("i", $id_siswa);
        $stmtGet->execute();
        if ($row = $stmtGet->get_result()->fetch_assoc()) {
            $current_value = $row[$target_field] ?? '';
        }
        $stmtGet->close();

        if ($status === 'ok') {
            $new_value = $current_value . ' [OK-' . date('Y-m-d H:i') . ']';
        } else {
            $suggestion = trim((string)($_POST['suggestion'] ?? ''));
            if ($suggestion !== '') {
                $new_value = $current_value . ' [SUG-' . date('Y-m-d H:i') . ']: ' . $suggestion;
            } else {
                $new_value = $current_value;
            }
        }

        $stmt = $conn->prepare("UPDATE tb_siswa SET `$target_field` = ? WHERE id_siswa = ?");
        $stmt->bind_param("si", $new_value, $id_siswa);
        if ($stmt->execute()) {
            $action_msg = '<div class="success">✅ Data ' . htmlspecialchars($field) . ' (' . htmlspecialchars($target_field) . ') updated: ' . htmlspecialchars(substr($new_value, 0, 50)) . '...</div>';
        }
        $stmt->close();
    } else {
        $action_msg = '<div class="error">❌ Field atau ID siswa tidak valid.</div>';
    }
}

// Fetch siswa with new fields
$nis_search = trim($_GET['nis'] ?? '');
if (empty($nis_search)) {
    $result = $conn->query("SELECT COUNT(*) as total FROM tb_siswa WHERE nisn IS NOT NULL OR tempat_lahir IS NOT NULL OR tanggal_lahir IS NOT NULL OR ok_tanggal_lahir IS NOT NULL");
    $total = $result->fetch_assoc()['total'];
    die('<h2>Konfirmasi Data Siswa</h2><p>Total data baru: ' . $total . '</p><form><input name="nis" placeholder="Cari NIS..." style="padding:10px;width:300px;"><button>Cari</button></form>');
}
$result = $conn->prepare("
    SELECT id_siswa, nama_siswa, nis, nisn, tempat_lahir, tanggal_lahir, ok_tanggal_lahir 
    FROM tb_siswa 
    WHERE nis LIKE ? OR nisn IS NOT NULL OR tempat_lahir IS NOT NULL OR tanggal_lahir IS NOT NULL OR ok_tanggal_lahir IS NOT NULL
    ORDER BY id_siswa DESC 
    LIMIT 50
");
$search_param = "%$nis_search%";
$result->bind_param("s", $search_param);
$result->execute();
$result = $result->get_result();

$siswa_list = [];
while ($row = $result->fetch_assoc()) {
    $siswa_list[] = $row;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfirmasi Data Siswa</title>
<style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, sans-serif; margin: 0; padding: 10px; line-height: 1.5; }
        .container { max-width: 100%; margin: 0 auto; }
        h1 { font-size: 1.4rem; margin-bottom: 15px; color: #333; }
        .search-box { margin-bottom: 15px; }
        .search-box input { width: 100%; padding: 12px; font-size: 16px; border: 1px solid #ddd; border-radius: 8px; }
        .search-box button { width: 100%; padding: 12px; background: #007cba; color: white; border: none; border-radius: 8px; font-size: 16px; margin-top: 8px; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { padding: 12px 8px; text-align: left; border-bottom: 1px solid #eee; }
        th { background: #f8f9fa; font-weight: 600; position: sticky; top: 0; }
        tr { background: white; }
        tr.new-data { background: #fff3cd; }
        .actions { white-space: nowrap; font-size: 12px; }
        button { padding: 6px 10px; margin: 0 2px 4px 0; border: none; border-radius: 4px; cursor: pointer; font-size: 12px; min-width: 50px; }
        .btn-ok { background: #28a745; color: white; }
        .btn-edit { background: #007bff; color: white; }
        .suggestion { display: none; margin-top: 5px; }
        .suggestion input { width: 100%; padding: 6px; margin-bottom: 4px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; }
        .success { background: #d4edda; color: #155724; padding: 12px; border-radius: 8px; margin-bottom: 15px; border-left: 4px solid #28a745; }
        @media (max-width: 768px) {
            table, thead, tbody, th, td, tr { display: block; }
            thead tr { position: absolute; top: -9999px; left: -9999px; }
            tr { border: 1px solid #ccc; margin-bottom: 10px; border-radius: 8px; padding: 10px; }
            td { border: none; position: relative; padding-left: 50%; }
            td:before { content: attr(data-label); position: absolute; left: 6px; width: 45%; font-weight: 600; color: #666; }
            .actions { display: flex; flex-wrap: wrap; gap: 4px; }
            button { flex: 1; min-width: unset; }
        }
    </style>
    <script>
        function toggleSuggestion(prefix, rowId) {
            const sug = document.getElementById('sug-' + prefix + '-' + rowId);
            if (sug && sug.style) {
                if (sug.style.display === 'block') {
                    sug.style.display = 'none';
                } else {
                    sug.style.display = 'block';
                    const input = sug.querySelector('input');
                    if (input) input.focus();
                }
            }
        }
        function submitSuggestion(rowId) {
            document.getElementById('form-' + rowId).submit();
        }
    </script>
</head>
<body>
    <h1>✅ Konfirmasi Data Siswa Baru (Fixed)</h1>
    <p>Tampilkan siswa dengan NISN/tempat_lahir/tgl_lahir terisi. Status: [OK-date] atau [SUG-date]: suggestion</p>
    
    <?php echo $action_msg; ?>
    
    <div class="filter">
        <input type="text" id="search" placeholder="Cari nama/NIS/NISN..." onkeyup="filterTable()">
        <button onclick="location.reload()">Refresh</button>
    </div>
    
    <table id="dataTable">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nama</th>
                <th>NIS</th>
                <th>NISN</th>
                <th>Tempat Lahir</th>
                <th>Tgl Lahir</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($siswa_list as $siswa): ?>
            <tr class="new-data">
                <td><?php echo $siswa['id_siswa']; ?></td>
                <td><?php echo htmlspecialchars($siswa['nama_siswa']); ?></td>
                <td><?php echo htmlspecialchars($siswa['nis']); ?></td>
                <td><?php echo htmlspecialchars($siswa['nisn']); ?></td>
                <td><?php echo htmlspecialchars($siswa['tempat_lahir']); ?></td>
                <td><?php 
$date_str = $siswa['tanggal_lahir'] ? date('d/m/Y', strtotime($siswa['tanggal_lahir'])) : '';
$status_str = $siswa['ok_tanggal_lahir'] ? '<br><small style="color:green;">' . htmlspecialchars($siswa['ok_tanggal_lahir']) . '</small>' : '';
echo $date_str . $status_str; 
?></td>
                <td data-label="Aksi" class="actions">
                    <!-- NISN -->
                    <form method="POST" style="display: inline-block; margin-bottom: 4px;">
                        <input type="hidden" name="id_siswa" value="<?php echo $siswa['id_siswa']; ?>">
                        <input type="hidden" name="field" value="nisn">
                        <button type="submit" name="status" value="ok" class="btn-ok" onclick="return confirm('OK NISN?')">NISN OK</button>
                    </form>
                    <button class="btn-edit" onclick="toggleSuggestion('nisn', '<?php echo $siswa['id_siswa']; ?>')">NISN Edit</button>
                    <button class="btn-edit" onclick="toggleSuggestion('tempat', '<?php echo $siswa['id_siswa']; ?>')">Tempat Edit</button>
                    <button class="btn-edit" onclick="toggleSuggestion('tgl', '<?php echo $siswa['id_siswa']; ?>')">Tgl Edit</button>
                </td>
                <td data-label="Suggestion" colspan="1" style="display: none;">
                    <div id="sug-nisn-<?php echo $siswa['id_siswa']; ?>" class="suggestion">
                        <form id="form-nisn-<?php echo $siswa['id_siswa']; ?>" method="POST">
                            <input type="hidden" name="id_siswa" value="<?php echo $siswa['id_siswa']; ?>">
                            <input type="hidden" name="field" value="nisn">
                            <input type="text" name="suggestion" placeholder="Usul NISN...">
                            <button type="submit" name="status" value="suggestion" class="btn-ok">Kirim</button>
                        </form>
                    </div>
                    <div id="sug-tempat-<?php echo $siswa['id_siswa']; ?>" class="suggestion">
                        <form id="form-tempat-<?php echo $siswa['id_siswa']; ?>" method="POST">
                            <input type="hidden" name="id_siswa" value="<?php echo $siswa['id_siswa']; ?>">
                            <input type="hidden" name="field" value="tempat_lahir">
                            <input type="text" name="suggestion" placeholder="Usul tempat lahir...">
                            <button type="submit" name="status" value="suggestion" class="btn-ok">Kirim</button>
                        </form>
                    </div>
                    <div id="sug-tgl-<?php echo $siswa['id_siswa']; ?>" class="suggestion">
                        <form id="form-tgl-<?php echo $siswa['id_siswa']; ?>" method="POST">
                            <input type="hidden" name="id_siswa" value="<?php echo $siswa['id_siswa']; ?>">
                            <input type="hidden" name="field" value="tanggal_lahir">
                            <input type="text" name="suggestion" placeholder="Usul tgl lahir...">
                            <button type="submit" name="status" value="suggestion" class="btn-ok">Kirim</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <script>
        function filterTable() {
            const input = document.getElementById('search');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('dataTable');
            const tr = table.getElementsByTagName('tr');
            
            for (let i = 1; i < tr.length; i++) {
                const td = tr[i].getElementsByTagName('td');
                let match = false;
                for (let j = 0; j < td.length - 1; j++) {
                    if (td[j].textContent.toLowerCase().indexOf(filter) > -1) {
                        match = true;
                        break;
                    }
                }
                tr[i].style.display = match ? '' : 'none';
            }
        }
    </script>
</body>
</html>
