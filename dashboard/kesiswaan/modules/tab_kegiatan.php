<div class="ks-panel">
    <div class="ks-panel-head">
        <div>
            <h5><i class="bi bi-calendar-event-fill text-success me-2"></i>Kelola Semua Kegiatan Kesiswaan</h5>
            <small class="text-muted">Agenda OSIS, MPK, Satgas, Ekstrakurikuler, Upacara &amp; Karakter, serta Lomba/Prestasi.</small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <select id="filterKegKat" class="form-select form-select-sm" style="width:auto;">
                <option value="">Semua Kategori</option>
                <option>OSIS</option><option>MPK</option><option>Satgas</option>
                <option>Ekstrakurikuler</option><option>Upacara &amp; Karakter</option>
                <option>Lomba &amp; Prestasi</option><option>Umum</option>
            </select>
            <select id="filterKegSt" class="form-select form-select-sm" style="width:auto;">
                <option value="">Semua Status</option>
                <option value="direncanakan">Direncanakan</option>
                <option value="berlangsung">Berlangsung</option>
                <option value="selesai">Selesai</option>
                <option value="dibatalkan">Dibatalkan</option>
            </select>
            <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold" onclick="openModalKegiatan()">
                <i class="bi bi-plus-lg me-1"></i>Tambah Kegiatan
            </button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="tabelKegiatanKs">
            <thead class="table-light small text-uppercase">
                <tr>
                    <th>Tanggal</th>
                    <th>Nama Kegiatan &amp; Deskripsi</th>
                    <th>Kategori</th>
                    <th>Lokasi &amp; PJ</th>
                    <th>Status</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_kegiatan)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada kegiatan kesiswaan terdaftar. Klik "Tambah Kegiatan" untuk memulai.</td></tr>
                <?php else: foreach ($daftar_kegiatan as $kg):
                    $kst = $kg['status'];
                    $kcls = $kst === 'selesai' ? 'success' : ($kst === 'berlangsung' ? 'primary' : ($kst === 'dibatalkan' ? 'secondary' : 'warning'));
                    $kg_json = htmlspecialchars(json_encode($kg), ENT_QUOTES, 'UTF-8');
                ?>
                    <tr data-kat="<?= htmlspecialchars($kg['kategori']) ?>" data-st="<?= htmlspecialchars($kst) ?>">
                        <td class="text-nowrap small">
                            <strong><?= date('d M Y', strtotime($kg['tanggal_mulai'])) ?></strong>
                            <?php if (!empty($kg['tanggal_selesai']) && $kg['tanggal_selesai'] !== $kg['tanggal_mulai']): ?>
                                <div class="text-muted">s.d. <?= date('d M Y', strtotime($kg['tanggal_selesai'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="max-width:320px;">
                            <strong><?= htmlspecialchars($kg['nama_kegiatan']) ?></strong>
                            <?php if (!empty($kg['target_peserta'])): ?>
                                <div class="small text-success"><i class="bi bi-people me-1"></i><?= htmlspecialchars($kg['target_peserta']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($kg['deskripsi'])): ?>
                                <div class="small text-muted"><?= htmlspecialchars(mb_strimwidth($kg['deskripsi'], 0, 110, '...')) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-success-subtle text-success"><?= htmlspecialchars($kg['kategori']) ?></span></td>
                        <td class="small">
                            <div><i class="bi bi-geo-alt text-danger me-1"></i><?= htmlspecialchars($kg['lokasi'] ?: '-') ?></div>
                            <div class="text-muted"><i class="bi bi-person me-1"></i><?= htmlspecialchars($kg['penanggung_jawab'] ?: '-') ?></div>
                        </td>
                        <td><span class="badge text-bg-<?= $kcls ?>"><?= ucfirst($kst) ?></span></td>
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary" data-keg="<?= $kg_json ?>" onclick="editKegiatan(this)" title="Edit">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Hapus kegiatan ini?');">
                                <input type="hidden" name="action" value="hapus_kegiatan">
                                <input type="hidden" name="id_kegiatan" value="<?= (int)$kg['id_kegiatan'] ?>">
                                <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
