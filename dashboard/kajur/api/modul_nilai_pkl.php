<?php
/**
 * Modul SPA: Input Nilai & Rapor PKL + Handler Simpan AJAX
 */
function kajur_handle_simpan_nilai_pkl(mysqli $conn, array $ctx): array
{
    $id_jurusan   = (int)$ctx['id_jurusan'];
    $schema_error = kajur_ensure_pkl_columns($conn);
    if ($schema_error !== '') {
        return ['status' => 'error', 'message' => $schema_error];
    }

    $id_pkl        = filter_var($_POST['id_pkl'] ?? '', FILTER_VALIDATE_INT);
    $id_siswa      = filter_var($_POST['id_siswa'] ?? '', FILTER_VALIDATE_INT);
    $id_guru       = filter_var($_POST['id_guru'] ?? '', FILTER_VALIDATE_INT);
    $id_perusahaan = filter_var($_POST['id_perusahaan'] ?? '', FILTER_VALIDATE_INT);
    $mulai         = (string)($_POST['mulai'] ?? '');
    $akhir         = (string)($_POST['akhir'] ?? '');
    $nilai         = $_POST['nilai'] ?? '';
    $catatan       = trim((string)($_POST['catatan'] ?? ''));

    if ($id_pkl === false || $id_siswa === false || $id_guru === false || $id_perusahaan === false || !is_numeric($nilai) || (float)$nilai < 0 || (float)$nilai > 100) {
        return ['status' => 'error', 'message' => 'ID PKL atau nilai tidak valid. Nilai harus antara 0 dan 100.'];
    }

    try {
        $update_stmt = $conn->prepare("
            UPDATE data_pkl dp
            JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
            JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            SET dp.nilai_pkl = ?, dp.catatan_pkl = ?
            WHERE dp.id_pkl = ? AND dp.id_siswa = ? AND dp.id_guru = ?
              AND dp.id_perusahaan = ? AND dp.mulai <=> ? AND dp.akhir <=> ?
              AND k.id_jurusan = ?
        ");
        if (!$update_stmt) {
            throw new mysqli_sql_exception($conn->error);
        }
        $update_stmt->bind_param("ssiiiissi", $nilai, $catatan, $id_pkl, $id_siswa, $id_guru, $id_perusahaan, $mulai, $akhir, $id_jurusan);
        if (!$update_stmt->execute()) {
            $err = $update_stmt->error;
            $update_stmt->close();
            return ['status' => 'error', 'message' => 'Gagal menyimpan nilai: ' . $err];
        }
        $affected = $update_stmt->affected_rows;
        $update_stmt->close();

        if ($affected > 0) {
            return [
                'status'  => 'success',
                'message' => 'Nilai PKL berhasil disimpan!',
                'nilai'   => number_format((float)$nilai, 1),
                'nilai_2' => number_format((float)$nilai, 2),
                'catatan' => $catatan,
            ];
        }

        $check_stmt = $conn->prepare("
            SELECT dp.id_pkl
            FROM data_pkl dp
            JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
            JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            WHERE dp.id_pkl = ? AND dp.id_siswa = ? AND dp.id_guru = ?
              AND dp.id_perusahaan = ? AND dp.mulai <=> ? AND dp.akhir <=> ?
              AND k.id_jurusan = ?
        ");
        $check_stmt->bind_param("iiiissi", $id_pkl, $id_siswa, $id_guru, $id_perusahaan, $mulai, $akhir, $id_jurusan);
        $check_stmt->execute();
        $record_exists = $check_stmt->get_result()->num_rows > 0;
        $check_stmt->close();

        if ($record_exists) {
            return [
                'status'  => 'success',
                'message' => 'Nilai PKL tersimpan; tidak ada perubahan dari nilai sebelumnya.',
                'nilai'   => number_format((float)$nilai, 1),
                'nilai_2' => number_format((float)$nilai, 2),
                'catatan' => $catatan,
            ];
        }
        return ['status' => 'error', 'message' => 'Data PKL tidak ditemukan pada jurusan ini.'];
    } catch (mysqli_sql_exception $e) {
        return ['status' => 'error', 'message' => 'Gagal menyimpan nilai PKL: ' . $e->getMessage()];
    }
}

function kajur_render_modul_nilai_pkl(mysqli $conn, array $ctx): array
{
    $id_jurusan   = (int)$ctx['id_jurusan'];
    $nama_jurusan = (string)$ctx['nama_jurusan'];
    $schema_error = kajur_ensure_pkl_columns($conn);

    $pkl_data = [];
    if ($id_jurusan > 0 && $schema_error === '') {
        $pkl_query = $conn->prepare("
            SELECT dp.id_pkl, dp.id_siswa, dp.id_guru, dp.id_perusahaan, dp.mulai, dp.akhir,
                   s.nis, s.nama_siswa, p.nama_perusahaan, dp.nilai_pkl, dp.catatan_pkl, k.nama_kelas
            FROM data_pkl dp
            JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
            JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
            WHERE k.id_jurusan = ?
            ORDER BY k.nama_kelas, s.nama_siswa
        ");
        if ($pkl_query) {
            $pkl_query->bind_param("i", $id_jurusan);
            $pkl_query->execute();
            $pkl_result = $pkl_query->get_result();
            while ($row = $pkl_result->fetch_assoc()) {
                $pkl_data[] = $row;
            }
            $pkl_query->close();
        }
    }

    $kelas_pkl = array_values(array_unique(array_column($pkl_data, 'nama_kelas')));
    sort($kelas_pkl, SORT_NATURAL | SORT_FLAG_CASE);

    ob_start();
    ?>
    <section id="nilai-pkl" class="mb-5">
        <div id="kjPklAlertHost">
            <?php if ($schema_error !== ''): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($schema_error) ?></div>
            <?php endif; ?>
        </div>

        <div class="kj-card">
            <div class="kj-card-header">
                <div>
                    <h5 class="mb-0 fw-bold"><i class="bi bi-journal-check text-success me-2"></i>Input Nilai &amp; Rapor PKL</h5>
                    <div class="small text-muted">Kelola nilai, catatan, dan cetak rapor PKL siswa per kelas (simpan instan tanpa reload)</div>
                </div>
                <?php if (!empty($pkl_data)): ?>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <input type="search" id="search-siswa-pkl" class="form-control form-control-sm rounded-pill px-3" style="width: 200px;" placeholder="Cari siswa / perusahaan...">
                    <select id="filter-kelas-pkl" class="form-select form-select-sm rounded-pill px-3" style="width: auto;">
                        <option value="">Semua Kelas</option>
                        <?php foreach ($kelas_pkl as $kelas): ?>
                        <option value="<?= htmlspecialchars($kelas, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($kelas) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <a href="cetak_rapor_pkl.php?id_jurusan=<?= (int)$id_jurusan ?>" id="btn-cetak-massal-pkl" data-base-href="cetak_rapor_pkl.php?id_jurusan=<?= (int)$id_jurusan ?>" target="_blank" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                        <i class="bi bi-printer-fill me-1"></i>Cetak Rapor PKL
                    </a>
                </div>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <?php if (!empty($pkl_data)): ?>
                <table class="table kj-table mb-0">
                    <thead>
                        <tr>
                            <th style="width:50px">No</th>
                            <th>Kelas</th>
                            <th>Nama Siswa</th>
                            <th>Perusahaan</th>
                            <th class="text-center">Nilai</th>
                            <th style="min-width: 390px;">Input Nilai &amp; Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; foreach ($pkl_data as $row):
                            $hasNilai  = ($row['nilai_pkl'] !== null && $row['nilai_pkl'] !== '');
                            $searchTxt = strtolower(($row['nama_siswa'] ?? '') . ' ' . ($row['nama_perusahaan'] ?? '') . ' ' . ($row['nama_kelas'] ?? ''));
                            $idPklInt  = (int)$row['id_pkl'];
                        ?>
                        <tr data-kelas="<?= htmlspecialchars($row['nama_kelas'], ENT_QUOTES, 'UTF-8') ?>" data-search="<?= htmlspecialchars($searchTxt, ENT_QUOTES, 'UTF-8') ?>">
                            <td class="text-muted fw-semibold"><?= $no++ ?></td>
                            <td><span class="badge bg-secondary-subtle text-dark border rounded-pill"><?= htmlspecialchars($row['nama_kelas']) ?></span></td>
                            <td class="fw-semibold"><?= htmlspecialchars($row['nama_siswa']) ?></td>
                            <td class="text-muted"><?= htmlspecialchars($row['nama_perusahaan']) ?></td>
                            <td class="text-center" id="pklNilaiCell_<?= $idPklInt ?>">
                                <?php if ($hasNilai): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 fs-6"><?= number_format((float)$row['nilai_pkl'], 1) ?></span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border rounded-pill">Belum</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="POST" class="d-flex flex-nowrap align-items-center gap-1 kj-pkl-save-form" data-id-pkl="<?= $idPklInt ?>">
                                    <input type="hidden" name="simpan_nilai" value="1">
                                    <input type="hidden" name="id_pkl" value="<?= $idPklInt ?>">
                                    <input type="hidden" name="id_siswa" value="<?= (int)$row['id_siswa'] ?>">
                                    <input type="hidden" name="id_guru" value="<?= (int)$row['id_guru'] ?>">
                                    <input type="hidden" name="id_perusahaan" value="<?= (int)$row['id_perusahaan'] ?>">
                                    <input type="hidden" name="mulai" value="<?= htmlspecialchars((string)($row['mulai'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="akhir" value="<?= htmlspecialchars((string)($row['akhir'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="pilih_jurusan" value="<?= (int)$id_jurusan ?>">
                                    <input type="number" name="nilai" class="form-control form-control-sm" style="width:82px;" min="0" max="100" step="0.01" value="<?= htmlspecialchars((string)($row['nilai_pkl'] ?? '')) ?>" placeholder="0-100" required>
                                    <input type="text" name="catatan" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($row['catatan_pkl'] ?? '')) ?>" placeholder="Catatan PKL...">
                                    <button type="button" class="btn btn-outline-info btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#detailModal<?= $idPklInt ?>" title="Detail">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <a href="cetak_rapor_pkl.php?id_pkl=<?= $idPklInt ?>" target="_blank" class="btn btn-outline-success btn-sm text-nowrap" title="Cetak Rapor PKL">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                    <button type="submit" class="btn btn-primary btn-sm text-nowrap px-3 fw-semibold">
                                        <i class="bi bi-save me-1"></i>Simpan
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <tr id="tidak-ada-hasil-filter" class="d-none">
                            <td colspan="6" class="text-center text-muted py-4">Tidak ada siswa PKL yang sesuai filter.</td>
                        </tr>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="text-center text-muted py-5">
                    <i class="bi bi-briefcase fs-2 d-block mb-2 opacity-50"></i>
                    Belum ada siswa PKL yang terdaftar di jurusan ini.
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Modal Detail PKL -->
        <?php foreach ($pkl_data as $row):
            $idPklInt = (int)$row['id_pkl'];
        ?>
        <div class="modal fade" id="detailModal<?= $idPklInt ?>" tabindex="-1" aria-labelledby="detailModalLabel<?= $idPklInt ?>" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title fw-bold" id="detailModalLabel<?= $idPklInt ?>">
                            <i class="bi bi-info-circle me-2"></i>Detail PKL &mdash; <?= htmlspecialchars($row['nama_siswa']) ?>
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 bg-light border h-100">
                                    <h6 class="fw-bold text-primary mb-2"><i class="bi bi-person-badge me-1"></i>Data Siswa</h6>
                                    <p class="mb-1 small"><strong>NIS:</strong> <?= htmlspecialchars((string)($row['nis'] ?? '-')) ?></p>
                                    <p class="mb-1 small"><strong>Nama:</strong> <?= htmlspecialchars($row['nama_siswa']) ?></p>
                                    <p class="mb-1 small"><strong>Kelas:</strong> <?= htmlspecialchars($row['nama_kelas'] ?? '-') ?></p>
                                    <p class="mb-0 small"><strong>Jurusan:</strong> <?= htmlspecialchars($nama_jurusan ?: '-') ?></p>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 bg-light border h-100">
                                    <h6 class="fw-bold text-primary mb-2"><i class="bi bi-building me-1"></i>Perusahaan &amp; Periode</h6>
                                    <p class="mb-1 small"><strong>Perusahaan:</strong> <?= htmlspecialchars($row['nama_perusahaan'] ?? '-') ?></p>
                                    <p class="mb-1 small"><strong>Mulai:</strong> <?= !empty($row['mulai']) ? date('d/m/Y', strtotime($row['mulai'])) : '-' ?></p>
                                    <p class="mb-0 small"><strong>Selesai:</strong> <?= !empty($row['akhir']) ? date('d/m/Y', strtotime($row['akhir'])) : '-' ?></p>
                                </div>
                            </div>
                        </div>
                        <div class="p-3 rounded-3 bg-success-subtle border border-success-subtle">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <strong class="text-success-emphasis">Nilai PKL</strong>
                                <span class="badge bg-success fs-6 px-3 rounded-pill" id="pklModalNilai_<?= $idPklInt ?>">
                                    <?= ($row['nilai_pkl'] !== null && $row['nilai_pkl'] !== '') ? number_format((float)$row['nilai_pkl'], 2) : 'Belum dinilai' ?>
                                </span>
                            </div>
                            <div class="small text-dark"><strong>Catatan:</strong> <span id="pklModalCatatan_<?= $idPklInt ?>"><?= htmlspecialchars((string)($row['catatan_pkl'] ?? '-')) ?></span></div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </section>
    <?php
    return [
        'html' => ob_get_clean(),
        'meta' => [
            'badges' => ['pkl' => count($pkl_data)],
        ],
    ];
}
