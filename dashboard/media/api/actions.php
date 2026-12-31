<?php
/**
 * Handler Aksi POST Dashboard Media:
 * 1. Reset / hapus foto siswa
 * 2. Upload foto siswa dari webcam (resize 480x720 + kompresi JPEG 82%)
 */

// 1. Proses reset/hapus foto siswa
if (isset($_POST['reset_foto_siswa'])) {
    $reset_id_siswa = filter_input(INPUT_POST, 'reset_id_siswa', FILTER_VALIDATE_INT);
    $return_filter_kelas = isset($_POST['return_filter_kelas']) && is_string($_POST['return_filter_kelas'])
        ? trim($_POST['return_filter_kelas'])
        : '';

    if ($reset_id_siswa && $reset_id_siswa > 0) {
        $stGet = $conn->prepare("SELECT id_siswa, nama_siswa, foto_siswa FROM tb_siswa WHERE id_siswa = ? LIMIT 1");
        if ($stGet) {
            $stGet->bind_param('i', $reset_id_siswa);
            $stGet->execute();
            $rowReset = $stGet->get_result()->fetch_assoc();
            $stGet->close();

            if ($rowReset) {
                $old_rel = ltrim(str_replace('\\', '/', trim((string)($rowReset['foto_siswa'] ?? ''))), '/');
                $project_root = realpath(__DIR__ . '/../../..');
                $allowed_dirs = array_filter([
                    realpath(__DIR__ . '/../../../assets/img/foto_siswa'),
                    realpath(__DIR__ . '/../../../uploads/foto_siswa'),
                    realpath(__DIR__ . '/../../../uploads/siswa'),
                    realpath(__DIR__ . '/../../../assets/foto_siswa'),
                ]);

                if ($old_rel !== '' && $project_root) {
                    $candidates = [$project_root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $old_rel)];
                    $base = basename($old_rel);
                    if ($base !== '') {
                        foreach ($allowed_dirs as $adir) {
                            $candidates[] = $adir . DIRECTORY_SEPARATOR . $base;
                        }
                    }
                    foreach (array_unique($candidates) as $cand) {
                        $realCand = realpath($cand);
                        if (!$realCand || !is_file($realCand)) continue;
                        foreach ($allowed_dirs as $adir) {
                            $prefix = rtrim($adir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
                            if (strncasecmp($realCand, $prefix, strlen($prefix)) === 0) {
                                @unlink($realCand);
                                break;
                            }
                        }
                    }
                }

                $stUpd = $conn->prepare("UPDATE tb_siswa SET foto_siswa = '' WHERE id_siswa = ?");
                if ($stUpd) {
                    $stUpd->bind_param('i', $reset_id_siswa);
                    if ($stUpd->execute()) {
                        $stUpd->close();
                        $redirect_params = ['tab' => 'daftar_foto', 'reset_success' => 1];
                        if ($return_filter_kelas !== '') {
                            $redirect_params['filter_kelas'] = $return_filter_kelas;
                        }
                        header('Location: index.php?' . http_build_query($redirect_params));
                        exit;
                    }
                    $stUpd->close();
                }
                $message = 'Gagal mereset foto siswa di database.';
                $message_type = 'danger';
            } else {
                $message = 'Data siswa tidak ditemukan.';
                $message_type = 'danger';
            }
        }
    }
    $active_tab = 'daftar_foto';
    return;
}

// 2. Proses upload foto dari webcam
if (!empty($_POST['webcam_capture'])) {
    $nis = trim((string)($_POST['nis'] ?? ''));
    $id_siswa = filter_input(INPUT_POST, 'id_siswa', FILTER_VALIDATE_INT);
    $return_filter_kelas = isset($_POST['return_filter_kelas']) && is_string($_POST['return_filter_kelas'])
        ? trim($_POST['return_filter_kelas'])
        : '';

    $siswa = null;
    $sel_nisn_col = $has_tb_siswa_nisn ? 's.nisn' : "'' AS nisn";
    $dp_nisn_cond = $has_tb_siswa_nisn ? "OR (s.nisn IS NOT NULL AND s.nisn != '' AND d.nisn = s.nisn)" : "";
    $dp_nisn_case = $has_tb_siswa_nisn ? "WHEN s.nisn IS NOT NULL AND s.nisn != '' AND d.nisn = s.nisn THEN 1" : "";
    $cek_siswa = $conn->prepare("
        SELECT s.id_siswa, s.nis, $sel_nisn_col, s.foto_siswa,
               (
                   SELECT d.nisn
                   FROM dapodik_siswa d
                   WHERE d.nipd = s.nis
                      $dp_nisn_cond
                      OR LOWER(TRIM(d.nama)) = LOWER(TRIM(s.nama_siswa))
                   ORDER BY CASE
                       WHEN d.nipd = s.nis THEN 0
                       $dp_nisn_case
                       ELSE 2
                   END
                   LIMIT 1
               ) AS dapodik_nisn
        FROM tb_siswa s
        WHERE s.id_siswa = ? AND s.nis = ?
        LIMIT 1
    ");
    if (!$cek_siswa) {
        $message = 'Gagal memeriksa data siswa! ' . $conn->error;
        $message_type = 'danger';
    } elseif (!$id_siswa) {
        $message = 'Siswa tidak ditemukan!';
        $message_type = 'danger';
    } elseif (!$cek_siswa->bind_param('is', $id_siswa, $nis) || !$cek_siswa->execute()) {
        $message = 'Gagal memeriksa data siswa! ' . $cek_siswa->error;
        $message_type = 'danger';
    } else {
        $siswa = $cek_siswa->get_result()->fetch_assoc();
        if (!$siswa) {
            $message = 'Siswa tidak ditemukan!';
            $message_type = 'danger';
        }
    }
    if ($cek_siswa) {
        $cek_siswa->close();
    }

    if ($siswa) {
        $target_dir = __DIR__ . '/../../../assets/img/foto_siswa/';
        if (!file_exists($target_dir)) {
            @mkdir($target_dir, 0777, true);
        }
        if (!is_writable($target_dir)) {
            $message = 'Error: Folder foto_siswa tidak bisa ditulis! Izin folder tidak benar.';
            $message_type = 'danger';
        }

        $imageDataRaw = (string)($_POST['webcam_capture'] ?? '');
        $imageData = false;
        $isValidImage = false;
        $fallbackExt = 'jpg';

        if (strpos($imageDataRaw, 'data:image/jpeg;base64,') === 0 || strpos($imageDataRaw, 'data:image/jpg;base64,') === 0) {
            $commaPos = strpos($imageDataRaw, ',');
            $imageData = base64_decode(substr($imageDataRaw, $commaPos + 1), true);
            $isValidImage = ($imageData !== false && substr($imageData, 0, 3) === "\xFF\xD8\xFF");
            $fallbackExt = 'jpg';
        } elseif (strpos($imageDataRaw, 'data:image/png;base64,') === 0) {
            $imageData = base64_decode(substr($imageDataRaw, strlen('data:image/png;base64,')), true);
            $isValidImage = ($imageData !== false && substr($imageData, 0, 8) === "\x89PNG\r\n\x1a\n");
            $fallbackExt = 'png';
        }

        if ($isValidImage && is_writable($target_dir)) {
            $nisn = trim((string)($siswa['dapodik_nisn'] ?? ''));
            if ($nisn === '') {
                $nisn = trim((string)($siswa['nisn'] ?? ''));
            }
            if ($nisn === '' || !preg_match('/^\d+$/', $nisn)) {
                $message = 'NISN siswa tidak ditemukan atau tidak valid. Foto tidak disimpan.';
                $message_type = 'danger';
            } else {
                $useGd = function_exists('imagecreatefromstring') && function_exists('imagejpeg');
                $new_filename = $nisn . '.' . ($useGd ? 'jpg' : $fallbackExt);
                $target_file = $target_dir . $new_filename;
                $path_foto = 'assets/img/foto_siswa/' . $new_filename;

                $simpan_file = false;
                if ($useGd) {
                    $srcImg = @imagecreatefromstring($imageData);
                    if ($srcImg !== false) {
                        $srcW = imagesx($srcImg);
                        $srcH = imagesy($srcImg);
                        $maxW = 480;
                        $maxH = 720;
                        $scale = min(1.0, $maxW / max(1, $srcW), $maxH / max(1, $srcH));
                        $dstW = max(1, (int)round($srcW * $scale));
                        $dstH = max(1, (int)round($srcH * $scale));

                        $dstImg = imagecreatetruecolor($dstW, $dstH);
                        $white = imagecolorallocate($dstImg, 255, 255, 255);
                        imagefill($dstImg, 0, 0, $white);
                        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
                        $simpan_file = @imagejpeg($dstImg, $target_file, 82);
                        imagedestroy($dstImg);
                        imagedestroy($srcImg);
                    }
                }
                if ($simpan_file === false) {
                    $simpan_file = file_put_contents($target_file, $imageData);
                }

                if ($simpan_file === false) {
                    $message = 'Gagal menyimpan file foto! Cek izin folder assets/img/foto_siswa.';
                    $message_type = 'danger';
                } else {
                    $update = $conn->prepare("UPDATE tb_siswa SET foto_siswa = ? WHERE id_siswa = ?");
                    if ($update) {
                        $update->bind_param('si', $path_foto, $id_siswa);
                    }
                    if ($update && $update->execute()) {
                        $update->close();
                        $old_photo_path = str_replace('\\', '/', (string)($siswa['foto_siswa'] ?? ''));
                        $old_photo_prefix = 'assets/img/foto_siswa/';
                        if (strpos($old_photo_path, $old_photo_prefix) === 0) {
                            $old_photo_file = realpath(__DIR__ . '/../../../' . $old_photo_path);
                            $photo_directory = realpath($target_dir);
                            $photo_directory_prefix = $photo_directory . DIRECTORY_SEPARATOR;
                            if (
                                $old_photo_file && $photo_directory && is_file($old_photo_file)
                                && strncasecmp($old_photo_file, $photo_directory_prefix, strlen($photo_directory_prefix)) === 0
                                && $old_photo_file !== realpath($target_file)
                            ) {
                                @unlink($old_photo_file);
                            }
                        }

                        $redirect_params = [
                            'tab'            => 'daftar_foto',
                            'upload_success' => 1,
                            'student_id'     => (int)$id_siswa,
                        ];
                        if ($return_filter_kelas !== '') {
                            $redirect_params['filter_kelas'] = $return_filter_kelas;
                        }
                        header('Location: index.php?' . http_build_query($redirect_params));
                        exit;
                    } else {
                        $message = 'Gagal mengupdate data siswa! ' . ($update ? $update->error : $conn->error);
                        $message_type = 'danger';
                        if ($update) $update->close();
                    }
                }
            }
        } else {
            $message = 'Gagal memproses gambar webcam! Gambar tidak valid atau folder tidak bisa ditulis.';
            $message_type = 'danger';
        }
    }
    $active_tab = 'upload';
}
