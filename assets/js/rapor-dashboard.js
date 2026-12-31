/**
 * Modular JS untuk Dashboard e-Rapor (Walas / Admin)
 */
async function lihatDetailAbsenRapor(btn) {
    const cfg     = window.RAPOR_CONFIG || {};
    const idSiswa = btn.dataset.idSiswa || '';
    const nama    = btn.dataset.nama || 'Siswa';
    const status  = btn.dataset.status || 'alfa';
    const tahun   = cfg.selectedTahun || '';
    const sem     = cfg.semesterAktual || 1;

    const titleEl   = document.getElementById('modalDetailAbsenRaporLabel');
    const subEl     = document.getElementById('modalDetailAbsenSub');
    const headEl    = document.getElementById('modalDetailAbsenHead');
    const loadEl    = document.getElementById('detailAbsenLoading');
    const contentEl = document.getElementById('detailAbsenContent');
    const periodeEl = document.getElementById('detailAbsenPeriode');
    const listEl    = document.getElementById('detailAbsenList');

    const headColors = {
        sakit: 'linear-gradient(135deg, #92400e, #d97706)',
        izin:  'linear-gradient(135deg, #075985, #0284c7)',
        alfa:  'linear-gradient(135deg, #991b1b, #dc2626)'
    };
    const labelMap = {
        sakit: 'Rincian Tanggal Sakit',
        izin:  'Rincian Tanggal Izin',
        alfa:  'Rincian Tanggal Alfa'
    };

    if (headEl) headEl.style.background = headColors[status] || headColors.alfa;
    if (titleEl) titleEl.textContent = labelMap[status] || 'Rincian Kehadiran';
    if (subEl) subEl.textContent = nama;
    if (loadEl) loadEl.classList.remove('d-none');
    if (contentEl) contentEl.classList.add('d-none');

    const modalEl = document.getElementById('modalDetailAbsenRapor');
    if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();

    try {
        const url = 'index.php?ajax_detail_absen=1'
            + '&id_siswa=' + encodeURIComponent(idSiswa)
            + '&status=' + encodeURIComponent(status)
            + '&tahun_pelajaran=' + encodeURIComponent(tahun)
            + '&semester=' + encodeURIComponent(sem);
        const resp = await fetch(url, { credentials: 'same-origin' });
        const res = await resp.json();
        if (loadEl) loadEl.classList.add('d-none');
        if (contentEl) contentEl.classList.remove('d-none');

        if (!res || !res.ok) {
            if (listEl) listEl.innerHTML = '<div class="alert alert-danger small mb-0">' + (res && res.error ? res.error : 'Gagal memuat data.') + '</div>';
            return;
        }
        if (periodeEl) {
            periodeEl.innerHTML = '<i class="bi bi-calendar-range me-1"></i>Periode: <strong>' + res.periode + '</strong> &bull; Total: <strong>' + res.total + ' hari</strong>';
        }
        if (!res.dates || res.dates.length === 0) {
            if (listEl) listEl.innerHTML = '<div class="alert alert-light border text-center text-muted small mb-0"><i class="bi bi-check-circle text-success me-1"></i>Tidak ada catatan ' + res.status_label + ' pada periode ini.</div>';
        } else {
            const itemsHtml = res.dates.map(function (d, idx) {
                return '<li class="list-group-item d-flex justify-content-between align-items-center py-2 small">'
                    + '<span><span class="badge rounded-pill text-bg-light border text-dark me-2">' + (idx + 1) + '</span>' + d.label + '</span>'
                    + '<code class="text-muted">' + d.raw + '</code>'
                    + '</li>';
            }).join('');
            if (listEl) listEl.innerHTML = '<ul class="list-group list-group-flush border rounded-3">' + itemsHtml + '</ul>';
        }
    } catch (err) {
        if (loadEl) loadEl.classList.add('d-none');
        if (contentEl) contentEl.classList.remove('d-none');
        if (listEl) listEl.innerHTML = '<div class="alert alert-danger small mb-0">Terjadi kesalahan jaringan saat mengambil rincian tanggal.</div>';
    }
}

(function initRaporSearchFilters() {
    const searchRapor = document.getElementById('cariSiswaRapor');
    if (searchRapor) {
        searchRapor.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('#tabelSiswaRapor tbody tr.row-siswa-rapor').forEach(function (tr) {
                tr.style.display = (!q || tr.textContent.toLowerCase().includes(q)) ? '' : 'none';
            });
        });
    }

    const searchPeringkat = document.getElementById('cariSiswaPeringkat');
    if (searchPeringkat) {
        searchPeringkat.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('#tabelLegerPeringkatWalas tbody tr.row-peringkat-walas').forEach(function (tr) {
                tr.style.display = (!q || tr.textContent.toLowerCase().includes(q)) ? '' : 'none';
            });
        });
    }
})();
