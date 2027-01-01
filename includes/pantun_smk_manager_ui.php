<?php
/**
 * Shared UI Manajemen Pantun Penyemangat Anak SMK
 * Digunakan bersama oleh Dashboard Kesiswaan & Dashboard Kurikulum.
 *
 * Variabel yang diharapkan dari pemanggil:
 * - $conn (mysqli)
 * - $pantun_form_action (string, mis. 'index.php?tab=pantun')
 * - $pantun_role_badge (string, mis. 'Kesiswaan' atau 'Kurikulum')
 */
require_once __DIR__ . '/pantun_smk_helper.php';
pantun_smk_ensure_table($conn);

$pantun_days = pantun_smk_days_map();
$pantun_themes = pantun_smk_default_themes();
$today_key = pantun_smk_today_key();

$pantun_rows = [];
$resP = @$conn->query("SELECT * FROM tb_pantun_smk ORDER BY aktif DESC, FIELD(hari_target, 'senin','selasa','rabu','kamis','jumat','sabtu','semua'), id_pantun DESC");
if ($resP) {
    while ($r = $resP->fetch_assoc()) {
        $pantun_rows[] = $r;
        if (!empty($r['tema']) && !in_array($r['tema'], $pantun_themes, true)) {
            $pantun_themes[] = $r['tema'];
        }
    }
}

$p_total = count($pantun_rows);
$p_aktif = count(array_filter($pantun_rows, function ($r) { return (int)$r['aktif'] === 1; }));
$p_hari_ini = count(array_filter($pantun_rows, function ($r) use ($today_key) {
    return (int)$r['aktif'] === 1 && ($r['hari_target'] === $today_key || $r['hari_target'] === 'semua');
}));
$form_action = $pantun_form_action ?? 'index.php?tab=pantun';
?>

<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header bg-white border-bottom py-3 px-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h5 class="mb-0 fw-bold text-dark">
                <i class="bi bi-emoji-smile-fill text-warning me-2"></i>Manajemen Pantun Penyemangat Anak SMK
            </h5>
            <div class="small text-muted">
                Tampil acak di modal konfirmasi absen Ketua Murid (KM) sesuai hari &amp; tema &bull; Dikelola bersama Kesiswaan &amp; Kurikulum
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2">Total: <?= $p_total ?></span>
            <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2">Aktif: <?= $p_aktif ?></span>
            <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-3 py-2">
                Tayang Hari Ini (<?= htmlspecialchars($pantun_days[$today_key] ?? 'Semua') ?>): <?= $p_hari_ini ?>
            </span>
        </div>
    </div>

    <div class="card-body p-4">
        <!-- Form Tambah Pantun -->
        <div class="rounded-4 p-3 p-md-4 mb-4" style="background: #fffbeb; border: 1px dashed #f59e0b;">
            <div class="d-flex align-items-center gap-3 mb-3">
                <img src="../../api/media_thumb.php?f=assets/lucu.png&w=96" alt="Ikon Lucu" width="48" height="48"
                     style="width:48px;height:48px;object-fit:contain;border-radius:10px;"
                     onerror="this.onerror=null;this.src='../../assets/lucu.png';">
                <div>
                    <div class="fw-bold text-dark">Tambah Pantun Baru</div>
                    <div class="small text-muted">Tulis 4 baris pantun yang lucu &amp; memotivasi siswa SMK. Cache HP KM otomatis terbarui.</div>
                </div>
            </div>

            <form method="POST" action="<?= htmlspecialchars($form_action) ?>">
                <input type="hidden" name="action" value="pantun_add">
                <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <label class="form-label small fw-bold text-dark">Isi Pantun (4 baris disarankan)</label>
                        <textarea name="isi_pantun" class="form-control" rows="4" required
                                  placeholder="Baris 1 (sampiran)...&#10;Baris 2 (sampiran)...&#10;Baris 3 (isi penyemangat)...&#10;Baris 4 (isi penyemangat)..."></textarea>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="row g-2">
                            <div class="col-12 col-sm-6">
                                <label class="form-label small fw-bold text-dark">Target Hari Tayang</label>
                                <select name="hari_target" class="form-select">
                                    <?php foreach ($pantun_days as $dk => $dl): ?>
                                        <option value="<?= htmlspecialchars($dk) ?>"><?= htmlspecialchars($dl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text" style="font-size:0.74rem;">Hari khusus diprioritaskan tayang pada hari tersebut.</div>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label class="form-label small fw-bold text-dark">Tema Pantun</label>
                                <select name="tema" class="form-select" onchange="var c=this.closest('.row').querySelector('.pantun-tema-custom'); if(c) c.classList.toggle('d-none', this.value!=='__custom__');">
                                    <?php foreach ($pantun_themes as $tm): ?>
                                        <option value="<?= htmlspecialchars($tm) ?>"><?= htmlspecialchars($tm) ?></option>
                                    <?php endforeach; ?>
                                    <option value="__custom__">+ Tulis Tema Baru...</option>
                                </select>
                                <input type="text" name="tema_custom" class="form-control form-control-sm mt-2 d-none pantun-tema-custom" placeholder="Contoh: Ramadhan, HUT RI, Ujian Praktik">
                            </div>
                            <div class="col-12 d-flex align-items-center justify-content-between flex-wrap gap-2 mt-2">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="aktif" id="pantunAddAktif" checked>
                                    <label class="form-check-label small fw-semibold" for="pantunAddAktif">Langsung Tayang (Aktif)</label>
                                </div>
                                <button type="submit" class="btn btn-warning text-dark fw-bold rounded-pill px-4">
                                    <i class="bi bi-plus-circle-fill me-1"></i>Simpan Pantun
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Filter Pencarian Pantun -->
        <div class="row g-2 mb-3 align-items-center">
            <div class="col-12 col-md-5">
                <input type="search" id="pantunFilterQ" class="form-control form-control-sm" placeholder="Cari teks pantun atau tema..." oninput="window.filterPantunTable && window.filterPantunTable()">
            </div>
            <div class="col-6 col-md-3">
                <select id="pantunFilterHari" class="form-select form-select-sm" onchange="window.filterPantunTable && window.filterPantunTable()">
                    <option value="">Semua Target Hari</option>
                    <?php foreach ($pantun_days as $dk => $dl): ?>
                        <option value="<?= htmlspecialchars($dk) ?>"><?= htmlspecialchars($dl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-4">
                <select id="pantunFilterTema" class="form-select form-select-sm" onchange="window.filterPantunTable && window.filterPantunTable()">
                    <option value="">Semua Tema</option>
                    <?php foreach ($pantun_themes as $tm): ?>
                        <option value="<?= htmlspecialchars(strtolower($tm)) ?>"><?= htmlspecialchars($tm) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Daftar Pantun -->
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="tblPantunSmk">
                <thead class="table-light">
                    <tr>
                        <th style="width:45px;">#</th>
                        <th>Isi Pantun</th>
                        <th style="width:140px;">Target Hari</th>
                        <th style="width:150px;">Tema</th>
                        <th style="width:100px;" class="text-center">Status</th>
                        <th style="width:185px;" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pantun_rows)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada pantun tersimpan.</td></tr>
                    <?php else: ?>
                        <?php $noP = 1; foreach ($pantun_rows as $pr):
                            $pid = (int)$pr['id_pantun'];
                            $isAkt = (int)$pr['aktif'] === 1;
                            $hKey = (string)$pr['hari_target'];
                            $hLabel = $pantun_days[$hKey] ?? ucfirst($hKey);
                            $isTodayMatch = ($hKey === $today_key);
                        ?>
                        <tr class="pantun-row"
                            data-hari="<?= htmlspecialchars($hKey) ?>"
                            data-tema="<?= htmlspecialchars(strtolower($pr['tema'])) ?>"
                            data-q="<?= htmlspecialchars(strtolower($pr['isi_pantun'] . ' ' . $pr['tema'] . ' ' . $hLabel)) ?>">
                            <td class="text-muted small fw-semibold"><?= $noP++ ?></td>
                            <td>
                                <div style="white-space: pre-line; font-size:0.86rem; line-height:1.45;" class="text-dark"><?= htmlspecialchars($pr['isi_pantun']) ?></div>
                                <div class="text-muted mt-1" style="font-size:0.72rem;">
                                    Oleh: <?= htmlspecialchars($pr['dibuat_oleh'] ?: 'Sistem') ?>
                                    <?php if (!empty($pr['dibuat_role'])): ?>
                                        <span class="badge bg-light text-secondary border ms-1"><?= htmlspecialchars($pr['dibuat_role']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= $isTodayMatch ? 'bg-warning text-dark' : ($hKey === 'semua' ? 'bg-secondary-subtle text-secondary' : 'bg-info-subtle text-info-emphasis') ?> rounded-pill px-2.5 py-1">
                                    <?= htmlspecialchars($hLabel) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border rounded-pill px-2.5 py-1"><?= htmlspecialchars($pr['tema']) ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= $isAkt ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?> rounded-pill">
                                    <?= $isAkt ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5"
                                        onclick='window.openEditPantunModal(<?= json_encode([
                                            "id" => $pid,
                                            "isi" => $pr["isi_pantun"],
                                            "tema" => $pr["tema"],
                                            "hari" => $hKey,
                                            "aktif" => $isAkt ? 1 : 0,
                                        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                    <i class="bi bi-pencil-square"></i> Edit
                                </button>
                                <form method="POST" action="<?= htmlspecialchars($form_action) ?>" class="d-inline">
                                    <input type="hidden" name="action" value="pantun_toggle">
                                    <input type="hidden" name="id_pantun" value="<?= $pid ?>">
                                    <button type="submit" class="btn btn-sm <?= $isAkt ? 'btn-outline-secondary' : 'btn-outline-success' ?> rounded-pill px-2" title="<?= $isAkt ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                        <i class="bi <?= $isAkt ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                    </button>
                                </form>
                                <form method="POST" action="<?= htmlspecialchars($form_action) ?>" class="d-inline" onsubmit="return confirm('Hapus pantun ini?');">
                                    <input type="hidden" name="action" value="pantun_delete">
                                    <input type="hidden" name="id_pantun" value="<?= $pid ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2" title="Hapus">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Edit Pantun -->
<div class="modal fade" id="modalEditPantunSmk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-warning-subtle">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-pencil-square me-1"></i>Edit Pantun Semangat</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="<?= htmlspecialchars($form_action) ?>">
                <input type="hidden" name="action" value="pantun_edit">
                <input type="hidden" name="id_pantun" id="editPantunId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Isi Pantun</label>
                        <textarea name="isi_pantun" id="editPantunIsi" class="form-control" rows="4" required></textarea>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Target Hari</label>
                            <select name="hari_target" id="editPantunHari" class="form-select">
                                <?php foreach ($pantun_days as $dk => $dl): ?>
                                    <option value="<?= htmlspecialchars($dk) ?>"><?= htmlspecialchars($dl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Tema</label>
                            <input type="text" name="tema" id="editPantunTema" class="form-control" list="editPantunTemaList" required>
                            <datalist id="editPantunTemaList">
                                <?php foreach ($pantun_themes as $tm): ?>
                                    <option value="<?= htmlspecialchars($tm) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>
                    <div class="form-check form-switch mt-3">
                        <input class="form-check-input" type="checkbox" name="aktif" id="editPantunAktif">
                        <label class="form-check-label small fw-semibold" for="editPantunAktif">Aktif (Tayang di Modal KM)</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
window.filterPantunTable = function () {
    const q = (document.getElementById('pantunFilterQ')?.value || '').trim().toLowerCase();
    const hari = (document.getElementById('pantunFilterHari')?.value || '').trim().toLowerCase();
    const tema = (document.getElementById('pantunFilterTema')?.value || '').trim().toLowerCase();
    document.querySelectorAll('#tblPantunSmk tbody tr.pantun-row').forEach(function (tr) {
        const okQ = !q || (tr.dataset.q || '').indexOf(q) !== -1;
        const okH = !hari || (tr.dataset.hari || '') === hari;
        const okT = !tema || (tr.dataset.tema || '') === tema;
        tr.style.display = (okQ && okH && okT) ? '' : 'none';
    });
};

window.openEditPantunModal = function (data) {
    document.getElementById('editPantunId').value = data.id || '';
    document.getElementById('editPantunIsi').value = data.isi || '';
    document.getElementById('editPantunHari').value = data.hari || 'semua';
    document.getElementById('editPantunTema').value = data.tema || 'Umum';
    document.getElementById('editPantunAktif').checked = !!data.aktif;
    const modalEl = document.getElementById('modalEditPantunSmk');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
};
</script>
