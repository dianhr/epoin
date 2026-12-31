<?php
// =====================
// UNDUH TEMPLATE EXCEL (.xlsx) UNTUK MASING-MASING MODE
// =====================
if (isset($_GET['download_template']) && $_GET['download_template'] === '1') {
    $existing_tpl = inw_load_existing($conn, $id_kelas, $selected_tahun);
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $safeKelas = preg_replace('/[^A-Za-z0-9_-]+/', '_', $nama_kelas);
    $safeTp    = preg_replace('/[^A-Za-z0-9_-]+/', '_', $selected_tahun);

    $headStyle = [
        'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
    ];
    $cellBorder = [
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
    ];

    if ($mode === 'per_mapel') {
        $namaMapel = $valid_mapel_ids[$selected_mapel] ?? 'Mapel';
        $sheet->setTitle('Nilai Per Mapel');
        $sheet->setCellValue('A1', 'TEMPLATE INPUT NILAI PER MAPEL - KELAS ' . $nama_kelas);
        $sheet->setCellValue('A2', 'Mata Pelajaran: ' . $namaMapel . ' | Semester: ' . $selected_semester . ' | Tahun Pelajaran: ' . $selected_tahun);
        $sheet->mergeCells('A1:E1');
        $sheet->mergeCells('A2:E2');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);

        $headers = ['ID_SISWA', 'NO', 'NIS', 'NAMA_SISWA', 'NILAI'];
        $sheet->fromArray($headers, null, 'A4');
        $sheet->getStyle('A4:E4')->applyFromArray($headStyle);

        $r = 5;
        $no = 1;
        foreach ($siswa_list as $sw) {
            $sid = (int)$sw['id_siswa'];
            $val = $existing_tpl[$sid][$selected_mapel][$selected_semester] ?? '';
            $sheet->setCellValue('A' . $r, $sid);
            $sheet->setCellValue('B' . $r, $no++);
            $sheet->setCellValueExplicit('C' . $r, (string)($sw['nis'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('D' . $r, $sw['nama_siswa']);
            if ($val !== '' && $val !== null) {
                $sheet->setCellValue('E' . $r, (int)$val);
            }
            $r++;
        }
        if ($r > 5) {
            $sheet->getStyle('A4:E' . ($r - 1))->applyFromArray($cellBorder);
            $sheet->getStyle('A5:C' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('E5:E' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $sheet->getColumnDimension('A')->setWidth(12);
        $sheet->getColumnDimension('B')->setWidth(6);
        $sheet->getColumnDimension('C')->setWidth(16);
        $sheet->getColumnDimension('D')->setWidth(34);
        $sheet->getColumnDimension('E')->setWidth(12);

        $safeMapel = preg_replace('/[^A-Za-z0-9_-]+/', '_', $namaMapel);
        $filename = "Template_Nilai_PerMapel_{$safeKelas}_{$safeMapel}_Sem{$selected_semester}.xlsx";
    } elseif ($mode === 'per_siswa') {
        $namaSiswa = $valid_siswa_ids[$selected_siswa] ?? 'Siswa';
        $sheet->setTitle('Nilai Per Siswa');
        $sheet->setCellValue('A1', 'TEMPLATE INPUT NILAI PER SISWA - KELAS ' . $nama_kelas);
        $sheet->setCellValue('A2', 'Nama Siswa: ' . $namaSiswa . ' | Semester: ' . $selected_semester . ' | Tahun Pelajaran: ' . $selected_tahun);
        $sheet->mergeCells('A1:D1');
        $sheet->mergeCells('A2:D2');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);

        $headers = ['ID_MAPEL', 'NO', 'NAMA_MAPEL', 'NILAI'];
        $sheet->fromArray($headers, null, 'A4');
        $sheet->getStyle('A4:D4')->applyFromArray($headStyle);

        $r = 5;
        $no = 1;
        foreach ($mapel_list as $mp) {
            $mid = (int)$mp['id_mapel'];
            $val = $existing_tpl[$selected_siswa][$mid][$selected_semester] ?? '';
            $sheet->setCellValue('A' . $r, $mid);
            $sheet->setCellValue('B' . $r, $no++);
            $sheet->setCellValue('C' . $r, $mp['nama_mapel']);
            if ($val !== '' && $val !== null) {
                $sheet->setCellValue('D' . $r, (int)$val);
            }
            $r++;
        }
        if ($r > 5) {
            $sheet->getStyle('A4:D' . ($r - 1))->applyFromArray($cellBorder);
            $sheet->getStyle('A5:B' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('D5:D' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $sheet->getColumnDimension('A')->setWidth(12);
        $sheet->getColumnDimension('B')->setWidth(6);
        $sheet->getColumnDimension('C')->setWidth(42);
        $sheet->getColumnDimension('D')->setWidth(12);

        $safeSiswa = preg_replace('/[^A-Za-z0-9_-]+/', '_', $namaSiswa);
        $filename = "Template_Nilai_PerSiswa_{$safeKelas}_{$safeSiswa}_Sem{$selected_semester}.xlsx";
    } else {
        // Mode 3: Matriks Semua Siswa x Semua Mapel x Semester 1-6
        $sheet->setTitle('Matriks Leger Sem 1-6');
        $totalCols = 4 + (count($mapel_list) * 6);
        $lastColStr = Coordinate::stringFromColumnIndex(max(4, $totalCols));

        $sheet->setCellValue('A1', 'TEMPLATE MATRIKS NILAI SEMUA SISWA & SEMUA MAPEL (SEMESTER 1-6) - KELAS ' . $nama_kelas);
        $sheet->setCellValue('A2', 'Tahun Pelajaran: ' . $selected_tahun . ' | Jangan mengubah format kode [ID] pada header mapel maupun ID_SISWA.');
        $sheet->mergeCells('A1:' . $lastColStr . '1');
        $sheet->mergeCells('A2:' . $lastColStr . '2');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);

        $sheet->setCellValue('A4', 'ID_SISWA');
        $sheet->setCellValue('B4', 'NO');
        $sheet->setCellValue('C4', 'NIS');
        $sheet->setCellValue('D4', 'NAMA_SISWA');
        $sheet->mergeCells('A4:A5');
        $sheet->mergeCells('B4:B5');
        $sheet->mergeCells('C4:C5');
        $sheet->mergeCells('D4:D5');
        $sheet->getStyle('A4:D5')->applyFromArray($headStyle);

        $colIdx = 5;
        foreach ($mapel_list as $mIdx => $mp) {
            $startC = Coordinate::stringFromColumnIndex($colIdx);
            $endC   = Coordinate::stringFromColumnIndex($colIdx + 5);
            $sheet->setCellValue($startC . '4', '[' . (int)$mp['id_mapel'] . '] ' . $mp['nama_mapel']);
            $sheet->mergeCells($startC . '4:' . $endC . '4');

            $bgHex = ($mIdx % 2 === 0) ? '1E40AF' : '047857';
            $sheet->getStyle($startC . '4:' . $endC . '4')->applyFromArray([
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bgHex]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            ]);

            foreach ($semester_list as $sOffset => $sm) {
                $cStr = Coordinate::stringFromColumnIndex($colIdx + $sOffset);
                $sheet->setCellValue($cStr . '5', 'S' . $sm);
                $sheet->getColumnDimension($cStr)->setWidth(6.5);
            }
            $sheet->getStyle($startC . '5:' . $endC . '5')->applyFromArray([
                'font'      => ['bold' => true, 'size' => 9],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            ]);
            $colIdx += 6;
        }

        $r = 6;
        $no = 1;
        foreach ($siswa_list as $sw) {
            $sid = (int)$sw['id_siswa'];
            $sheet->setCellValue('A' . $r, $sid);
            $sheet->setCellValue('B' . $r, $no++);
            $sheet->setCellValueExplicit('C' . $r, (string)($sw['nis'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('D' . $r, $sw['nama_siswa']);

            $cIdx = 5;
            foreach ($mapel_list as $mp) {
                $mid = (int)$mp['id_mapel'];
                foreach ($semester_list as $sm) {
                    $v = $existing_tpl[$sid][$mid][$sm] ?? '';
                    if ($v !== '' && $v !== null) {
                        $sheet->setCellValue(Coordinate::stringFromColumnIndex($cIdx) . $r, (int)$v);
                    }
                    $cIdx++;
                }
            }
            $r++;
        }

        if ($r > 6) {
            $sheet->getStyle('A6:' . $lastColStr . ($r - 1))->applyFromArray($cellBorder);
            $sheet->getStyle('A6:C' . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            if ($totalCols >= 5) {
                $sheet->getStyle('E6:' . $lastColStr . ($r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
        }
        $sheet->getColumnDimension('A')->setWidth(11);
        $sheet->getColumnDimension('B')->setWidth(5);
        $sheet->getColumnDimension('C')->setWidth(15);
        $sheet->getColumnDimension('D')->setWidth(30);
        $sheet->freezePane('E6');

        $filename = "Template_Nilai_Matriks_{$safeKelas}_{$safeTp}.xlsx";
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

