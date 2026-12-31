<?php
/**
 * Pure-PHP .xlsx Reader (tanpa ekstensi ext-zip / ZipArchive).
 * Menggunakan Central Directory ZIP + gzinflate (zlib bawaan PHP) + SimpleXML.
 * Mendukung path worksheet dinamis (case-insensitive, xl/worksheets/sheet*.xml, workbook.xml.rels).
 */

if (!function_exists('simple_xlsx_col_to_index')) {
    function simple_xlsx_col_to_index(string $letters): int
    {
        $letters = strtoupper($letters);
        $idx = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $idx - 1);
    }
}

if (!function_exists('simple_xlsx_extract_all_xml')) {
    /**
     * Ekstrak entry XML yang relevan dari arsip ZIP (.xlsx) via Central Directory.
     * @param string $filepath
     * @return array<string,string> map [normalized_lowercase_path => xml_content]
     */
    function simple_xlsx_extract_all_xml(string $filepath): array
    {
        $data = @file_get_contents($filepath);
        if ($data === false || strlen($data) < 22) {
            throw new RuntimeException('File Excel tidak dapat dibaca atau kosong.');
        }

        // Cari End of Central Directory (PK\x05\x06) dari belakang
        $len = strlen($data);
        $searchStart = max(0, $len - 65557);
        $eocdPos = strrpos($data, "PK\x05\x06", $searchStart);
        if ($eocdPos === false) {
            throw new RuntimeException('Format file .xlsx tidak valid (bukan arsip ZIP).');
        }

        $eocd = unpack('vtotalEntries/VcdSize/VcdOffset', substr($data, $eocdPos + 10, 10));
        $cdOffset = (int)$eocd['cdOffset'];
        $cdEnd = $cdOffset + (int)$eocd['cdSize'];

        $found = [];
        $pos = $cdOffset;
        while ($pos + 46 <= $cdEnd && $pos + 46 <= $len) {
            if (substr($data, $pos, 4) !== "PK\x01\x02") {
                break;
            }
            $hdr = unpack('vmethod/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen', substr($data, $pos + 10, 24));
            $lhOffsetArr = unpack('Voffset', substr($data, $pos + 42, 4));
            $lhOffset = (int)$lhOffsetArr['offset'];
            $nameLen = (int)$hdr['nameLen'];
            $extraLen = (int)$hdr['extraLen'];
            $commentLen = (int)$hdr['commentLen'];

            $rawName = substr($data, $pos + 46, $nameLen);
            $normName = strtolower(ltrim(str_replace('\\', '/', $rawName), '/'));

            $isRelevant = (
                $normName === 'xl/sharedstrings.xml'
                || $normName === 'xl/workbook.xml'
                || $normName === 'xl/_rels/workbook.xml.rels'
                || (strpos($normName, 'xl/worksheets/') === 0 && substr($normName, -4) === '.xml')
            );

            if ($isRelevant && $lhOffset + 30 <= $len && substr($data, $lhOffset, 4) === "PK\x03\x04") {
                $lh = unpack('vnameLen/vextraLen', substr($data, $lhOffset + 26, 4));
                $dataStart = $lhOffset + 30 + (int)$lh['nameLen'] + (int)$lh['extraLen'];
                $compSize = (int)$hdr['compSize'];
                $raw = substr($data, $dataStart, $compSize);
                $method = (int)$hdr['method'];

                if ($method === 0) {
                    $found[$normName] = $raw;
                } elseif ($method === 8) {
                    if (!function_exists('gzinflate')) {
                        throw new RuntimeException('Ekstensi zlib (gzinflate) tidak tersedia di PHP.');
                    }
                    $inflated = @gzinflate($raw);
                    if ($inflated !== false) {
                        $found[$normName] = $inflated;
                    }
                }
            }

            $pos += 46 + $nameLen + $extraLen + $commentLen;
        }

        return $found;
    }
}

if (!function_exists('simple_xlsx_resolve_first_sheet')) {
    /**
     * Tentukan path worksheet pertama dari workbook.xml + workbook.xml.rels, atau fallback ke sheet pertama yang ditemukan.
     * @param array<string,string> $entries
     * @return string|null
     */
    function simple_xlsx_resolve_first_sheet(array $entries): ?string
    {
        if (isset($entries['xl/worksheets/sheet1.xml'])) {
            return 'xl/worksheets/sheet1.xml';
        }

        // Coba resolusi resmi lewat workbook.xml & workbook.xml.rels
        if (!empty($entries['xl/workbook.xml']) && !empty($entries['xl/_rels/workbook.xml.rels'])) {
            $wb = @simplexml_load_string($entries['xl/workbook.xml']);
            $rels = @simplexml_load_string($entries['xl/_rels/workbook.xml.rels']);
            if ($wb && $rels && isset($wb->sheets->sheet[0])) {
                $rNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
                $rAttrs = $wb->sheets->sheet[0]->attributes($rNs);
                $rId = isset($rAttrs['id']) ? (string)$rAttrs['id'] : '';
                if ($rId !== '') {
                    foreach ($rels->Relationship as $rel) {
                        if ((string)$rel['Id'] === $rId) {
                            $target = strtolower(ltrim(str_replace('\\', '/', (string)$rel['Target']), '/'));
                            if (strpos($target, 'xl/') !== 0) {
                                $target = 'xl/' . ltrim($target, '/');
                            }
                            if (isset($entries[$target])) {
                                return $target;
                            }
                        }
                    }
                }
            }
        }

        // Fallback: ambil file worksheet pertama secara natural sort
        $sheets = [];
        foreach (array_keys($entries) as $k) {
            if (strpos($k, 'xl/worksheets/') === 0 && substr($k, -4) === '.xml') {
                $sheets[] = $k;
            }
        }
        if (!empty($sheets)) {
            natsort($sheets);
            return reset($sheets);
        }

        return null;
    }
}

if (!function_exists('simple_xlsx_read_rows')) {
    /**
     * Membaca sheet pertama dari file .xlsx menjadi array 1-indexed [rowNum => [colIdx0 => value]].
     * @param string $filepath
     * @return array<int,array<int,string>>
     */
    function simple_xlsx_read_rows(string $filepath): array
    {
        $entries = simple_xlsx_extract_all_xml($filepath);
        $sheetKey = simple_xlsx_resolve_first_sheet($entries);

        if ($sheetKey === null || empty($entries[$sheetKey])) {
            throw new RuntimeException('Worksheet tidak ditemukan dalam file .xlsx. Coba simpan ulang sebagai .xls atau .csv lalu upload kembali.');
        }

        $sharedStrings = [];
        if (!empty($entries['xl/sharedstrings.xml'])) {
            $ssXml = @simplexml_load_string($entries['xl/sharedstrings.xml']);
            if ($ssXml) {
                foreach ($ssXml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string)$si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $run) {
                            $text .= (string)($run->t ?? '');
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXml = @simplexml_load_string($entries[$sheetKey]);
        if (!$sheetXml || !isset($sheetXml->sheetData)) {
            throw new RuntimeException('Gagal mem-parsing XML isi worksheet .xlsx.');
        }

        $rows = [];
        foreach ($sheetXml->sheetData->row as $rowEl) {
            $rNum = (int)($rowEl['r'] ?? (count($rows) + 1));
            $rowVals = [];
            $colAuto = 0;
            foreach ($rowEl->c as $c) {
                $ref = (string)($c['r'] ?? '');
                if ($ref !== '' && preg_match('/^([A-Z]+)(\d+)$/i', $ref, $m)) {
                    $colIdx = simple_xlsx_col_to_index($m[1]);
                } else {
                    $colIdx = $colAuto;
                }
                $colAuto = $colIdx + 1;

                $type = (string)($c['t'] ?? '');
                $val = '';
                if ($type === 's') {
                    $ssIdx = (int)($c->v ?? -1);
                    $val = $sharedStrings[$ssIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($c->is->t)) {
                        $val = (string)$c->is->t;
                    } elseif (isset($c->is->r)) {
                        foreach ($c->is->r as $run) {
                            $val .= (string)($run->t ?? '');
                        }
                    }
                } else {
                    $val = isset($c->v) ? (string)$c->v : '';
                }
                $rowVals[$colIdx] = $val;
            }
            if (!empty($rowVals)) {
                $maxCol = max(array_keys($rowVals));
                $dense = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $dense[$i] = $rowVals[$i] ?? '';
                }
                $rows[$rNum] = $dense;
            }
        }

        ksort($rows);
        return $rows;
    }
}
