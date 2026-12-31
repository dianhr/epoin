<?php
/**
 * Aplikasi Pra-ARKAS & Mapping Mata Anggaran (SPA Modular)
 * - Tim Bidang: Input Kartu Rencana & Rincian Item tanpa menghafal kode ARKAS
 * - Operator ARKAS: Split-View Meja Kerja Mapping, Smart Mapping Kamus, Split Item, Master CSV, Ekspor CSV
 * - Approver / Bendahara: Kontrol Pagu & Arus Kas, Persetujuan & Penguncian Draf Final
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */
session_start();
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/pra_arkas_db.php';

pra_arkas_ensure_tables($conn);
$access = pra_arkas_get_access();
if (!$access['can_access']) {
    header('Location: ../../login.php');
    exit;
}
$isStaffArkas = ($access['is_operator'] || $access['is_approver']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pra-ARKAS &amp; Mapping Mata Anggaran — E-Poin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../../assets/css/pra-arkas.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/pra-arkas.css') ?: time() ?>" rel="stylesheet">
</head>
<body>
<div class="pa-topbar">
    <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center gap-2" style="max-width:1440px;">
        <div class="d-flex align-items-center gap-2">
            <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-white text-success" style="width:40px;height:40px;font-size:1.25rem;">
                <i class="bi bi-calculator-fill"></i>
            </span>
            <div>
                <div class="fw-bold" style="font-size:1.05rem;">Aplikasi Pra-ARKAS &amp; Mapping Mata Anggaran</div>
                <div class="small opacity-75">Perencanaan Usulan Bidang &rarr; Meja Mapping Operator &rarr; Siap Input ARKAS</div>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select id="paTahunSelect" class="form-select form-select-sm rounded-pill fw-bold" style="width:auto;" onchange="loadPraBootstrap(this.value)"></select>
            <span class="badge bg-white text-dark rounded-pill px-3 py-2">
                <i class="bi bi-person-badge-fill text-success me-1"></i><?= htmlspecialchars($access['nama_user']) ?> (<?= htmlspecialchars($access['role_label']) ?>)
            </span>
            <a href="<?= htmlspecialchars($access['back_url']) ?>" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3">
                <i class="bi bi-arrow-left-circle-fill me-1"></i>Kembali
            </a>
        </div>
    </div>
</div>

<div class="container-fluid py-4 px-3 px-md-4" style="max-width:1440px;">
    <div id="paToastBox" style="position:fixed; top:16px; right:16px; z-index:2050; max-width:360px;"></div>

    <?php if ($isStaffArkas): ?>
    <!-- Alert Pagu Overbudget (Khusus Operator / Approver) -->
    <div id="paOverBudgetAlert" class="alert alert-danger d-none rounded-4 shadow-sm mb-3 small fw-semibold"></div>
    <?php endif; ?>

    <!-- Navigation Pills -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <ul class="nav nav-pills pa-nav-pills gap-1" id="paMainTabs">
            <?php if ($isStaffArkas): ?>
            <li class="nav-item"><button class="nav-link active" data-pa-tab="ringkasan" onclick="switchPaTab('ringkasan')"><i class="bi bi-pie-chart-fill me-1"></i>Ringkasan &amp; Pagu</button></li>
            <?php endif; ?>
            <li class="nav-item"><button class="nav-link <?= !$isStaffArkas ? 'active' : '' ?>" data-pa-tab="usulan" onclick="switchPaTab('usulan')"><i class="bi bi-card-checklist me-1"></i><?= !$isStaffArkas ? ('Usulan ' . htmlspecialchars($access['default_bidang'])) : 'Usulan Bidang' ?></button></li>
            <?php if ($isStaffArkas): ?>
            <li class="nav-item"><button class="nav-link" data-pa-tab="mapping" onclick="switchPaTab('mapping')"><i class="bi bi-diagram-3-fill me-1"></i>Meja Kerja Mapping</button></li>
            <?php endif; ?>
            <?php if ($access['is_operator']): ?>
            <li class="nav-item"><button class="nav-link" data-pa-tab="master" onclick="switchPaTab('master')"><i class="bi bi-database-gear me-1"></i>Master Kode &amp; Kamus</button></li>
            <?php endif; ?>
        </ul>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold" onclick="openFormUsulan()">
                <i class="bi bi-plus-circle-fill me-1"></i>Buat Kartu Rencana
            </button>
            <?php if ($isStaffArkas): ?>
            <button type="button" id="btnExportFinal" onclick="exportPraExcel(true)" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold">
                <i class="bi bi-file-earmark-excel-fill me-1"></i>Ekspor Final (.xlsx)
            </button>
            <button type="button" id="btnExportAll" onclick="exportPraExcel(false)" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                <i class="bi bi-file-earmark-spreadsheet-fill me-1"></i>Ekspor Semua (.xlsx)
            </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($isStaffArkas): ?>
    <!-- TAB 1: RINGKASAN & KONTROL PAGU (KHUSUS OPERATOR / APPROVER) -->
    <div id="paPane_ringkasan" class="pa-pane">
        <div class="row g-3 mb-4" id="paKpiRow"></div>
        <div class="row g-3">
            <div class="col-lg-5">
                <div class="pa-card h-100">
                    <div class="p-3 bg-light border-bottom fw-bold text-dark"><i class="bi bi-building text-success me-1"></i>Rekap Usulan per Bidang</div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small" id="paTblBidang">
                            <thead class="table-light"><tr><th>Bidang</th><th class="text-center">Kegiatan</th><th class="text-end">Total Usulan</th><th class="text-end">Siap ARKAS</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="pa-card h-100">
                    <div class="p-3 bg-light border-bottom fw-bold text-dark"><i class="bi bi-calendar3 text-primary me-1"></i>Kontrol Arus Kas per Bulan (Jan &ndash; Des)</div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small" id="paTblBulan">
                            <thead class="table-light"><tr><th>Bulan</th><th class="text-end">BOSP Reguler</th><th class="text-end">BOPD</th><th class="text-end">Lainnya</th><th class="text-end">Total Bulan</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- TAB 2: USULAN BIDANG -->
    <div id="paPane_usulan" class="pa-pane <?= $isStaffArkas ? 'd-none' : '' ?>">
        <?php if (!$isStaffArkas): ?>
        <div class="row g-3 mb-3" id="paBidangMiniKpi"></div>
        <?php endif; ?>
        <div class="pa-card">
            <div class="p-3 bg-light border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="fw-bold text-dark"><i class="bi bi-card-checklist text-success me-1"></i>Daftar Kartu Rencana Usulan Bidang</div>
                <div class="d-flex flex-wrap gap-2">
                    <select id="paFilterStatus" class="form-select form-select-sm rounded-pill" style="width:auto;" onchange="renderUsulanList()">
                        <option value="">Semua Status</option>
                        <option value="perlu_revisi">Perlu Revisi</option>
                        <option value="menunggu_mapping">Menunggu Mapping</option>
                        <option value="menunggu_persetujuan">Menunggu Persetujuan</option>
                        <option value="siap_input_arkas">Siap Input ARKAS</option>
                        <option value="draft">Draft</option>
                    </select>
                    <input type="search" id="paCariUsulan" class="form-control form-control-sm rounded-pill px-3" style="width:210px;" placeholder="Cari kegiatan / bidang..." oninput="renderUsulanList()">
                </div>
            </div>
            <div class="p-3" id="paUsulanGrid"></div>
        </div>
    </div>

    <!-- TAB 3: MEJA KERJA MAPPING (SPLIT-VIEW OPERATOR & APPROVER) -->
    <?php if ($access['is_operator'] || $access['is_approver']): ?>
    <div id="paPane_mapping" class="pa-pane d-none">
        <div class="row g-3">
            <!-- KIRI: ANTREAN USULAN BIDANG -->
            <div class="col-lg-4">
                <div class="pa-card">
                    <div class="p-3 bg-light border-bottom fw-bold text-dark">
                        <i class="bi bi-inbox-fill text-primary me-1"></i>Antrean Usulan Bidang
                    </div>
                    <div class="p-2 pa-split-left d-flex flex-column gap-2" id="paSplitQueue"></div>
                </div>
            </div>
            <!-- KANAN: PANEL MAPPING MATA ANGGARAN -->
            <div class="col-lg-8">
                <div class="pa-card">
                    <div class="p-3 bg-light border-bottom fw-bold text-dark">
                        <i class="bi bi-diagram-3-fill text-success me-1"></i>Meja Mapping Mata Anggaran &amp; Persetujuan
                    </div>
                    <div class="p-3" id="paSplitDetail">
                        <div class="text-center text-muted py-5 small">
                            <i class="bi bi-arrow-left-circle fs-2 d-block mb-2 opacity-50"></i>
                            Pilih salah satu kartu usulan bidang di sebelah kiri untuk mulai melakukan mapping mata anggaran.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- TAB 4: MASTER DATA & KAMUS (OPERATOR) -->
    <?php if ($access['is_operator']): ?>
    <div id="paPane_master" class="pa-pane d-none">
        <div class="row g-3">
            <!-- Tahun Anggaran & Pagu -->
            <div class="col-lg-5">
                <div class="pa-card mb-3">
                    <div class="p-3 bg-light border-bottom fw-bold text-dark"><i class="bi bi-calendar-check text-success me-1"></i>Pengaturan Tahun Anggaran &amp; Pagu</div>
                    <div class="p-3">
                        <form onsubmit="return savePraTahun(this, event)" class="row g-2">
                            <div class="col-4"><label class="form-label small fw-bold">Tahun</label><input type="number" name="tahun" id="mt_tahun" class="form-control form-control-sm" value="<?= date('Y') ?>" required></div>
                            <div class="col-8"><label class="form-label small fw-bold">Pagu BOSP Reguler (Rp)</label><input type="number" name="pagu_bosp_reguler" id="mt_bosp" class="form-control form-control-sm" value="0" min="0"></div>
                            <div class="col-6"><label class="form-label small fw-bold">Pagu BOPD (Rp)</label><input type="number" name="pagu_bopd" id="mt_bopd" class="form-control form-control-sm" value="0" min="0"></div>
                            <div class="col-6"><label class="form-label small fw-bold">Pagu Lainnya (Rp)</label><input type="number" name="pagu_lainnya" id="mt_lain" class="form-control form-control-sm" value="0" min="0"></div>
                            <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                                <div class="form-check"><input type="checkbox" class="form-check-input" name="status_aktif" value="1" id="mt_aktif" checked><label class="form-check-label small" for="mt_aktif">Jadikan Tahun Aktif</label></div>
                                <button type="submit" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold">Simpan Pagu</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Impor Excel Referensi (via SheetJS CDN) -->
                <div class="pa-card">
                    <div class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center gap-2">
                        <span class="fw-bold text-dark"><i class="bi bi-file-earmark-excel-fill text-success me-1"></i>Impor Master Kode via Excel</span>
                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2 py-0" style="font-size:0.75rem;" onclick="downloadTemplateRefExcel()">
                            <i class="bi bi-download me-1"></i>Template .xlsx
                        </button>
                    </div>
                    <div class="p-3">
                        <form onsubmit="return importPraExcel(this, event)" class="row g-2">
                            <div class="col-5">
                                <select name="target" id="imp_ref_target" class="form-select form-select-sm">
                                    <option value="kegiatan">Kode Kegiatan</option>
                                    <option value="rekening">Kode Rekening</option>
                                </select>
                            </div>
                            <div class="col-7"><input type="file" name="excel_file" id="imp_ref_file" class="form-control form-control-sm" accept=".xlsx,.xls,.csv" required></div>
                            <div class="col-12 small text-muted">
                                Kolom Excel (A&ndash;D): <code>kode</code>, <code>nama</code>, <code>kategori / jenis_belanja (BARANG_JASA/MODAL)</code>, <code>sumber_dana</code>
                            </div>
                            <div class="col-12 text-end"><button type="submit" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold"><i class="bi bi-upload me-1"></i>Impor Excel</button></div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Kamus Mapping Internal -->
            <div class="col-lg-7">
                <div class="pa-card mb-3">
                    <div class="p-3 bg-light border-bottom fw-bold text-dark"><i class="bi bi-journal-bookmark-fill text-warning me-1"></i>Kamus Riwayat Mapping (Smart Suggestions)</div>
                    <div class="table-responsive" style="max-height:290px; overflow-y:auto;">
                        <table class="table table-hover align-middle mb-0 small" id="paTblKamus">
                            <thead class="table-light"><tr><th>Kata Kunci</th><th>Kode Kegiatan &amp; Rekening</th><th>Catatan Aturan</th><th></th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Ref Kegiatan & Ref Rekening -->
            <div class="col-lg-6">
                <div class="pa-card">
                    <div class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark">Master Kode Kegiatan</span>
                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-2" onclick="openFormRefKeg()">+ Tambah</button>
                    </div>
                    <div class="table-responsive" style="max-height:300px; overflow-y:auto;">
                        <table class="table table-sm table-hover align-middle mb-0 small" id="paTblRefKeg">
                            <thead class="table-light"><tr><th>Kode</th><th>Nama Kegiatan</th><th>Sumber</th><th class="text-end">Aksi</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="pa-card">
                    <div class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark">Master Kode Rekening Belanja</span>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2" onclick="openFormRefRek()">+ Tambah</button>
                    </div>
                    <div class="table-responsive" style="max-height:300px; overflow-y:auto;">
                        <table class="table table-sm table-hover align-middle mb-0 small" id="paTblRefRek">
                            <thead class="table-light"><tr><th>Kode</th><th>Nama Rekening</th><th>Jenis</th><th class="text-end">Aksi</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- MODAL KARTU RENCANA USULAN BIDANG -->
<div class="modal fade" id="paModalUsulan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 shadow rounded-4 overflow-hidden">
            <form id="paFormUsulan" onsubmit="return submitPraUsulan(event)">
                <input type="hidden" id="pu_id" value="0">
                <div class="modal-header text-white" style="background:linear-gradient(120deg,#064e3b,#0f766e);">
                    <h6 class="modal-title fw-bold" id="pu_title"><i class="bi bi-card-checklist me-2"></i>Kartu Rencana Usulan Kegiatan</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Bidang Pengusul</label>
                            <select id="pu_bidang" class="form-select form-select-sm" <?= (!$access['is_operator'] && !$access['is_approver']) ? 'disabled' : '' ?>>
                                <?php foreach (['Kurikulum', 'Kesiswaan', 'Sarpras', 'Humas / Hubinmas', 'BP / BK', 'Tata Usaha', 'Jurusan / Bengkel'] as $bd): ?>
                                    <option value="<?= $bd ?>" <?= $access['default_bidang'] === $bd ? 'selected' : '' ?>><?= $bd ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold">Nama / Judul Kegiatan <span class="text-danger">*</span></label>
                            <input type="text" id="pu_judul" class="form-control form-control-sm" placeholder="Contoh: Pelaksanaan Workshop Kurikulum Merdeka" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Jenis Kebutuhan (Bahasa Awam)</label>
                            <select id="pu_jenis" class="form-select form-select-sm">
                                <option>Habis Pakai/ATK</option>
                                <option>Jasa/Honor/Pelatihan</option>
                                <option>Langganan Daya &amp; Jasa</option>
                                <option>Perbaikan Ringan</option>
                                <option>Pembelian Aset/Inventaris</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Tautan Rapor Pendidikan / Akar Masalah PBD <span class="text-muted fw-normal">(Opsional)</span></label>
                            <input type="text" id="pu_pbd" class="form-control form-control-sm" placeholder="Contoh: D.1 Kualitas Pembelajaran — Metode pembelajaran interaktif">
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="fw-bold small text-dark"><i class="bi bi-list-ul text-success me-1"></i>Rincian Item Kebutuhan</div>
                        <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" onclick="addUsulanItemRow()"><i class="bi bi-plus-lg me-1"></i>Tambah Baris Item</button>
                    </div>
                    <div class="table-responsive border rounded-3">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width:170px;">Nama Barang / Jasa *</th>
                                    <th style="min-width:130px;">Spesifikasi</th>
                                    <th style="width:75px;">Vol</th>
                                    <th style="width:90px;">Satuan</th>
                                    <th style="width:125px;">Est. Harga (Rp)</th>
                                    <th style="width:115px;">Bulan</th>
                                    <th style="width:125px;">Sumber Dana</th>
                                    <th class="text-end" style="width:115px;">Subtotal</th>
                                    <th style="width:36px;"></th>
                                </tr>
                            </thead>
                            <tbody id="pu_items_tbody"></tbody>
                            <tfoot class="table-light">
                                <tr>
                                    <td colspan="7" class="text-end fw-bold">Total Estimasi Kegiatan:</td>
                                    <td class="text-end fw-bold text-success" id="pu_grand_total">Rp 0</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="submitPraUsulan(null, 'draft')">Simpan Draft</button>
                        <button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-semibold"><i class="bi bi-send-fill me-1"></i>Kirim ke Operator ARKAS</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL SPLIT ITEM (PECAH 1 ITEM JADI 2 MATA ANGGARAN) -->
<div class="modal fade" id="paModalSplit" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return submitSplitItem(this, event)">
                <input type="hidden" name="action" value="split_item">
                <input type="hidden" name="item_id" id="sp_item_id" value="0">
                <div class="modal-header bg-warning text-dark">
                    <h6 class="modal-title fw-bold"><i class="bi bi-scissors me-1"></i>Pecah (Split) Item Mata Anggaran</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body small">
                    <div class="alert alert-light border py-2 mb-3">Item asal: <strong id="sp_orig_name">-</strong></div>
                    <div class="row g-2">
                        <div class="col-12"><label class="form-label fw-bold">Sesuaikan Harga Satuan Item Asal (Opsional)</label><input type="number" name="harga_asal_baru" id="sp_hrg_asal" class="form-control form-control-sm" min="0"></div>
                        <div class="col-12"><label class="form-label fw-bold">Nama Item Pecahan Baru <span class="text-danger">*</span></label><input type="text" name="nama_item_baru" class="form-control form-control-sm" placeholder="Contoh: Honor Narasumber / Konsumsi Rapat" required></div>
                        <div class="col-4"><label class="form-label fw-bold">Volume</label><input type="number" name="volume_baru" class="form-control form-control-sm" value="1" step="0.01" min="0.01"></div>
                        <div class="col-4"><label class="form-label fw-bold">Satuan</label><input type="text" name="satuan_baru" class="form-control form-control-sm" value="Paket"></div>
                        <div class="col-4"><label class="form-label fw-bold">Harga Satuan</label><input type="number" name="harga_baru" class="form-control form-control-sm" value="0" min="0"></div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-warning text-dark rounded-pill px-4 fw-bold">Pecah Item</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH / EDIT REF KEGIATAN & REKENING -->
<div class="modal fade" id="paModalRefKeg" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return saveMasterRef(this, event, 'save_ref_kegiatan')">
                <input type="hidden" name="id" id="rk_id" value="0">
                <div class="modal-header bg-success text-white"><h6 class="modal-title fw-bold" id="rk_title">Tambah Kode Kegiatan ARKAS</h6><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body row g-2">
                    <div class="col-4"><label class="form-label small fw-bold">Kode *</label><input type="text" name="kode" id="rk_kode" class="form-control form-control-sm" placeholder="05.08.01" required></div>
                    <div class="col-8"><label class="form-label small fw-bold">Sumber Dana</label><select name="sumber_dana" id="rk_sd" class="form-select form-select-sm"><option>BOSP Reguler</option><option>BOPD</option><option>Lainnya</option></select></div>
                    <div class="col-12"><label class="form-label small fw-bold">Nama Kegiatan *</label><input type="text" name="nama_kegiatan" id="rk_nama" class="form-control form-control-sm" required></div>
                    <div class="col-12"><label class="form-label small fw-bold">Kategori SNP</label><input type="text" name="kategori" id="rk_kat" class="form-control form-control-sm" placeholder="Standar Sarpras / Proses"></div>
                </div>
                <div class="modal-footer bg-light"><button type="submit" class="btn btn-sm btn-success rounded-pill px-4">Simpan</button></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="paModalRefRek" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form onsubmit="return saveMasterRef(this, event, 'save_ref_rekening')">
                <input type="hidden" name="id" id="rr_id" value="0">
                <div class="modal-header bg-primary text-white"><h6 class="modal-title fw-bold" id="rr_title">Tambah Kode Rekening Belanja</h6><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body row g-2">
                    <div class="col-6"><label class="form-label small fw-bold">Kode Rekening *</label><input type="text" name="kode" id="rr_kode" class="form-control form-control-sm" placeholder="5.1.02.01.01.0024" required></div>
                    <div class="col-6"><label class="form-label small fw-bold">Jenis Belanja</label><select name="jenis_belanja" id="rr_jenis" class="form-select form-select-sm"><option value="BARANG_JASA">Barang &amp; Jasa</option><option value="MODAL">Belanja Modal (Aset)</option></select></div>
                    <div class="col-12"><label class="form-label small fw-bold">Nama Rekening *</label><input type="text" name="nama_rekening" id="rr_nama" class="form-control form-control-sm" required></div>
                    <div class="col-12"><label class="form-label small fw-bold">Sumber Dana</label><select name="sumber_dana" id="rr_sd" class="form-select form-select-sm"><option>BOSP Reguler</option><option>BOPD</option><option>Lainnya</option></select></div>
                </div>
                <div class="modal-footer bg-light"><button type="submit" class="btn btn-sm btn-primary rounded-pill px-4">Simpan</button></div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>
<script src="../../assets/js/pra-arkas.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/pra-arkas.js') ?: time() ?>"></script>
</body>
</html>
