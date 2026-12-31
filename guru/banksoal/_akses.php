<?php
/**
 * Helper hak akses kolaborasi Bank Soal antar guru satu mata pelajaran.
 * Guru dapat mengakses paket soal yang dibuat sendiri ATAU paket soal
 * yang dibuat rekan guru lain dengan id_mapel yang sama.
 */

function banksoal_normalize_mapel_group(string $nama): string
{
    $n = strtolower(trim(preg_replace('/\s+/', ' ', $nama)));
    if ($n === '') {
        return '';
    }
    // Hapus akhiran tingkat opsional (mis. "Matematika X", "Bahasa Inggris - XI", "PKN 12")
    $n = preg_replace('/(?:[\s\-_\/]+(?:xii|xi|x|12|11|10))$/i', '', $n);
    return trim((string)$n);
}

function banksoal_guru_mapel_ids(mysqli $conn, int $id_guru): array
{
    $directIds = [];
    if ($id_guru <= 0) {
        return [];
    }

    // 1. Kumpulkan seluruh id_mapel yang diampu guru (guru_mapel, guru_mapel_kelas, maupun paket_soal miliknya)
    foreach (['guru_mapel', 'guru_mapel_kelas', 'paket_soal'] as $tbl) {
        $stmt = @$conn->prepare("SELECT DISTINCT id_mapel FROM `$tbl` WHERE id_guru = ?");
        if ($stmt) {
            $stmt->bind_param('i', $id_guru);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $mid = (int)($r['id_mapel'] ?? 0);
                    if ($mid > 0) {
                        $directIds[$mid] = $mid;
                    }
                }
            }
            $stmt->close();
        }
    }

    if (empty($directIds)) {
        return [];
    }

    // 2. Perluas ke seluruh id_mapel lain dalam grup mata pelajaran yang sama (nama_mapel sama lintas jurusan/tingkat)
    $allIds = $directIds;
    $groupKeys = [];
    $allMapelRows = [];
    if ($resAll = @$conn->query("SELECT id_mapel, nama_mapel FROM mapel")) {
        while ($rm = $resAll->fetch_assoc()) {
            $mid = (int)($rm['id_mapel'] ?? 0);
            if ($mid <= 0) continue;
            $key = banksoal_normalize_mapel_group((string)($rm['nama_mapel'] ?? ''));
            $allMapelRows[$mid] = $key;
            if (isset($directIds[$mid]) && $key !== '') {
                $groupKeys[$key] = true;
            }
        }
    }

    if (!empty($groupKeys)) {
        foreach ($allMapelRows as $mid => $key) {
            if ($key !== '' && isset($groupKeys[$key])) {
                $allIds[$mid] = $mid;
            }
        }
    }

    return array_values($allIds);
}

function banksoal_can_access_paket(mysqli $conn, int $id_paket, int $id_guru): bool
{
    if ($id_paket <= 0 || $id_guru <= 0) {
        return false;
    }
    $stmt = $conn->prepare("SELECT id_guru, id_mapel FROM paket_soal WHERE id_paket = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $id_paket);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return false;
    }
    if ((int)$row['id_guru'] === $id_guru) {
        return true;
    }
    $mapelIds = banksoal_guru_mapel_ids($conn, $id_guru);
    return in_array((int)$row['id_mapel'], $mapelIds, true);
}
