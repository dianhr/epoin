<?php
// AJAX & Export Excel Data Siswa (Nama, NIS, NISN, Kelas, Wali Kelas)
if (isset($_GET['ajax_data_siswa']) && $_GET['ajax_data_siswa'] === '1') {
    $ds_q       = trim((string)($_GET['q'] ?? ''));
    $ds_tingkat = strtoupper(trim((string)($_GET['tingkat'] ?? '')));
    if (!in_array($ds_tingkat, ['X', 'XI', 'XII'], true)) $ds_tingkat = '';
    $ds_jurusan = isset($_GET['jurusan']) ? (int)$_GET['jurusan'] : 0;
    $ds_kelas   = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
    $ds_export  = (isset($_GET['export_excel']) && $_GET['export_excel'] === '1')
               || (isset($_GET['export_csv']) && $_GET['export_csv'] === '1');
    $ds_page    = max(1, (int)($_GET['page'] ?? 1));
    $ds_limit   = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
    if (!in_array($ds_limit, [0, 25, 50, 100, 250], true)) $ds_limit = 50;

    $has_nisn_col = false;
    $rColNisn = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'nisn'");
    if ($rColNisn && $rColNisn->num_rows > 0) $has_nisn_col = true;
    $nisn_select = $has_nisn_col ? "s.nisn AS nisn_siswa" : "'' AS nisn_siswa";

    $where = [];
    $params = [];
    $types = '';

    if ($ds_kelas > 0) {
        $where[] = "s.id_kelas = ?";
        $params[] = $ds_kelas;
        $types .= 'i';
    } elseif ($ds_jurusan > 0) {
        $where[] = "k.id_jurusan = ?";
        $params[] = $ds_jurusan;
        $types .= 'i';
    }

    if ($ds_tingkat !== '') {
        $where[] = "(k.nama_kelas = ? OR k.nama_kelas LIKE ? OR k.nama_kelas LIKE ?)";
        $params[] = $ds_tingkat;
        $params[] = $ds_tingkat . ' %';
        $params[] = $ds_tingkat . '-%';
        $types .= 'sss';
    }

    if ($ds_q !== '') {
        $like = '%' . $ds_q . '%';
        if ($has_nisn_col) {
            $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ? OR k.nama_kelas LIKE ? OR g.nama_guru LIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= 'sssss';
        } else {
            $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR k.nama_kelas LIKE ? OR g.nama_guru LIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= 'ssss';
        }
    }

    $where_sql = !empty($where) ? (' WHERE ' . implode(' AND ', $where)) : '';
    $base_from = "FROM tb_siswa s
                  LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
                  LEFT JOIN tb_walas w ON w.id_kelas = k.id_kelas
                  LEFT JOIN guru g ON g.id_guru = w.id_guru";

    // Hitung total
    $total_rows = 0;
    $stCnt = $conn->prepare("SELECT COUNT(DISTINCT s.id_siswa) AS total $base_from $where_sql");
    if ($stCnt) {
        if (!empty($params)) $stCnt->bind_param($types, ...$params);
        $stCnt->execute();
        $total_rows = (int)($stCnt->get_result()->fetch_assoc()['total'] ?? 0);
        $stCnt->close();
    }

    $eff_limit = ($ds_export || $ds_limit === 0) ? 5000 : $ds_limit;
    $total_pages = ($ds_limit === 0) ? 1 : max(1, (int)ceil($total_rows / $eff_limit));
    if ($ds_page > $total_pages) $ds_page = $total_pages;
    $offset = ($ds_export || $ds_limit === 0) ? 0 : (($ds_page - 1) * $eff_limit);

    $sql_ds = "SELECT s.id_siswa, s.nama_siswa, s.nis, $nisn_select,
                      MAX(k.nama_kelas) AS nama_kelas,
                      GROUP_CONCAT(DISTINCT g.nama_guru ORDER BY g.nama_guru SEPARATOR ', ') AS nama_walas
               $base_from
               $where_sql
               GROUP BY s.id_siswa, s.nama_siswa, s.nis" . ($has_nisn_col ? ", s.nisn" : "") . "
               ORDER BY nama_kelas ASC, s.nama_siswa ASC
               LIMIT ? OFFSET ?";
    $stDs = $conn->prepare($sql_ds);
    $rows = [];
    $nis_need_dp = [];
    if ($stDs) {
        $p2 = $params;
        $p2[] = $eff_limit;
        $p2[] = $offset;
        $t2 = $types . 'ii';
        $stDs->bind_param($t2, ...$p2);
        $stDs->execute();
        $resDs = $stDs->get_result();
        while ($r = $resDs->fetch_assoc()) {
            $nisn_val = trim((string)($r['nisn_siswa'] ?? ''));
            $nis_val  = trim((string)($r['nis'] ?? ''));
            if ($nisn_val === '' && $nis_val !== '') {
                $nis_need_dp[] = $nis_val;
            }
            $rows[] = [
                'id_siswa'   => (int)$r['id_siswa'],
                'nama_siswa' => (string)($r['nama_siswa'] ?? ''),
                'nis'        => $nis_val,
                'nisn'       => $nisn_val,
                'nama_kelas' => (string)($r['nama_kelas'] ?? ''),
                'nama_walas' => (string)($r['nama_walas'] ?? ''),
            ];
        }
        $stDs->close();
    }

    // Fallback NISN dari dapodik_siswa jika belum terisi di tb_siswa
    $nis_need_dp = array_values(array_unique($nis_need_dp));
    if (!empty($nis_need_dp)) {
        $esc = array_map(function ($v) use ($conn) {
            return "'" . $conn->real_escape_string($v) . "'";
        }, $nis_need_dp);
        $in_nis = implode(',', $esc);
        $dp_map = [];
        if ($rDp = @$conn->query("SELECT nipd, nisn FROM dapodik_siswa WHERE nipd IN ($in_nis) AND nisn IS NOT NULL AND nisn != '' ORDER BY updated_at DESC, id_dapodik DESC")) {
            while ($rd = $rDp->fetch_assoc()) {
                $k = trim((string)$rd['nipd']);
                if (!isset($dp_map[$k])) $dp_map[$k] = trim((string)$rd['nisn']);
            }
        }
        if (!empty($dp_map)) {
            foreach ($rows as &$rw) {
                if ($rw['nisn'] === '' && $rw['nis'] !== '' && isset($dp_map[$rw['nis']])) {
                    $rw['nisn'] = $dp_map[$rw['nis']];
                }
            }
            unset($rw);
        }
    }

    if ($ds_export) {
        $vendor_autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';
        $filename_base = 'Data-Siswa-Kurikulum-' . date('Ymd-His');
        if (file_exists($vendor_autoload)) {
            require_once $vendor_autoload;
            if (class_exists('\\PhpOffice\\PhpSpreadsheet\\Spreadsheet')) {
                $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('Data Siswa');

                // Judul
                $sheet->mergeCells('A1:F1');
                $sheet->setCellValue('A1', 'DATA SISWA, KELAS & WALI KELAS — SMKN 1 CIKAMPEK');
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

                $sheet->mergeCells('A2:F2');
                $sheet->setCellValue('A2', 'Diekspor: ' . date('d/m/Y H:i') . ' | Total: ' . count($rows) . ' siswa');
                $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);
                $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

                // Header tabel
                $headers = ['No', 'Nama Siswa', 'NIS', 'NISN', 'Kelas', 'Wali Kelas'];
                $colLetters = ['A', 'B', 'C', 'D', 'E', 'F'];
                foreach ($headers as $idxH => $labelH) {
                    $sheet->setCellValue($colLetters[$idxH] . '4', $labelH);
                }
                $sheet->getStyle('A4:F4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => [
                        'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '065F46'],
                    ],
                    'alignment' => [
                        'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                        'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                    ],
                ]);
                $sheet->getRowDimension(4)->setRowHeight(24);

                // Isi data
                $rowNum = 5;
                $no_x = 1;
                foreach ($rows as $rw) {
                    $sheet->setCellValue('A' . $rowNum, $no_x++);
                    $sheet->setCellValue('B' . $rowNum, $rw['nama_siswa']);
                    $sheet->setCellValueExplicit('C' . $rowNum, $rw['nis'] !== '' ? $rw['nis'] : '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit('D' . $rowNum, $rw['nisn'] !== '' ? $rw['nisn'] : '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->setCellValue('E' . $rowNum, $rw['nama_kelas'] !== '' ? $rw['nama_kelas'] : '-');
                    $sheet->setCellValue('F' . $rowNum, $rw['nama_walas'] !== '' ? $rw['nama_walas'] : '-');
                    $sheet->getStyle('A' . $rowNum)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle('C' . $rowNum . ':E' . $rowNum)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                    $rowNum++;
                }

                $lastRow = max(4, $rowNum - 1);
                $sheet->getStyle('A4:F' . $lastRow)->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                            'color' => ['rgb' => 'CBD5E1'],
                        ],
                    ],
                ]);

                $sheet->getColumnDimension('A')->setWidth(6);
                $sheet->getColumnDimension('B')->setWidth(34);
                $sheet->getColumnDimension('C')->setWidth(16);
                $sheet->getColumnDimension('D')->setWidth(18);
                $sheet->getColumnDimension('E')->setWidth(18);
                $sheet->getColumnDimension('F')->setWidth(32);

                if (ob_get_length()) ob_end_clean();
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename="' . $filename_base . '.xlsx"');
                header('Cache-Control: max-age=0');
                $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save('php://output');
                exit;
            }
        }

        // Fallback .xls bila PhpSpreadsheet tidak tersedia
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename_base . '.xls"');
        echo "<meta charset='UTF-8'><table border='1'><thead><tr><th>No</th><th>Nama Siswa</th><th>NIS</th><th>NISN</th><th>Kelas</th><th>Wali Kelas</th></tr></thead><tbody>";
        $no_c = 1;
        foreach ($rows as $rw) {
            echo "<tr><td>" . ($no_c++) . "</td><td>" . htmlspecialchars($rw['nama_siswa']) . "</td><td style='mso-number-format:\"@\"'>" . htmlspecialchars($rw['nis'] !== '' ? $rw['nis'] : '-') . "</td><td style='mso-number-format:\"@\"'>" . htmlspecialchars($rw['nisn'] !== '' ? $rw['nisn'] : '-') . "</td><td>" . htmlspecialchars($rw['nama_kelas'] !== '' ? $rw['nama_kelas'] : '-') . "</td><td>" . htmlspecialchars($rw['nama_walas'] !== '' ? $rw['nama_walas'] : '-') . "</td></tr>";
        }
        echo "</tbody></table>";
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok'          => true,
        'total'       => $total_rows,
        'page'        => $ds_page,
        'limit'       => $ds_limit,
        'total_pages' => $total_pages,
        'offset'      => $offset,
        'rows'        => $rows,
    ]);
    exit;
}
