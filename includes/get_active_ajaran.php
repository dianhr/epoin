<?php
// Fungsi untuk mendapatkan tahun ajaran yang aktif
function getActiveTahunAjaran($conn) {
    $result = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran WHERE is_active = 1 LIMIT 1");
    if ($result && $row = $result->fetch_assoc()) {
        return $row['tahun_ajaran'];
    }
    return "Tidak ada tahun ajaran aktif";
}

// Fungsi untuk mendapatkan semua ruangan
function getAllRuangan($conn) {
    $ruangan_list = [];
    $result = $conn->query("SELECT * FROM tb_ruangan WHERE is_active = 1 ORDER BY nama_ruangan ASC");
    while ($row = $result->fetch_assoc()) {
        $ruangan_list[] = $row;
    }
    return $ruangan_list;
}
?>