function toggleKrSidebar(force) {
    const sb = document.getElementById('krSidebar');
    const ov = document.getElementById('krSbOverlay');
    const willOpen = typeof force === 'boolean' ? force : !sb.classList.contains('open');
    sb.classList.toggle('open', willOpen);
    ov.classList.toggle('show', willOpen);
}

function toggleKrDesktopSidebar(forceCollapsed) {
    const isCollapsed = typeof forceCollapsed === 'boolean'
        ? forceCollapsed
        : !document.body.classList.contains('kr-sb-collapsed');
    document.body.classList.toggle('kr-sb-collapsed', isCollapsed);
    try { localStorage.setItem('kr_sb_collapsed', isCollapsed ? '1' : '0'); } catch (e) {}
}

function handleKrSidebarToggle() {
    if (window.innerWidth >= 992) {
        toggleKrDesktopSidebar();
    } else {
        toggleKrSidebar();
    }
}

function toggleKrGroup(groupKey, forceOpen) {
    // Jika sidebar desktop sedang mode mini, buka dulu agar submenu terlihat
    if (window.innerWidth >= 992 && document.body.classList.contains('kr-sb-collapsed')) {
        toggleKrDesktopSidebar(false);
        forceOpen = true;
    }
    const target = document.querySelector('.kr-sb-group[data-group="' + groupKey + '"]');
    if (!target) return;
    const willOpen = typeof forceOpen === 'boolean' ? forceOpen : !target.classList.contains('open');
    if (willOpen) {
        // Mode akordeon: tutup grup lain agar rapi dan dinamis
        document.querySelectorAll('.kr-sb-group').forEach(g => {
            if (g !== target) g.classList.remove('open');
        });
    }
    target.classList.toggle('open', willOpen);
}

function onPickKrMenu(btn) {
    document.querySelectorAll('.kr-sb-link[data-bs-toggle="tab"]').forEach(el => el.classList.remove('active'));
    btn.classList.add('active');
    const grpKey = btn.dataset.group;
    document.querySelectorAll('.kr-sb-group').forEach(g => {
        const isMe = g.dataset.group === grpKey;
        g.classList.toggle('has-active', isMe);
        if (isMe) g.classList.add('open');
    });
    const titleEl = document.getElementById('krActiveTitle');
    if (titleEl && btn.dataset.title) {
        titleEl.textContent = btn.dataset.title;
    }
    const card8Snp = document.getElementById('krCardDetail8Snp');
    if (card8Snp) {
        card8Snp.classList.toggle('d-none', grpKey !== 'rapor');
    }
    if (btn.dataset.tab && window.history && history.replaceState) {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', btn.dataset.tab);
        history.replaceState({}, '', url.toString());
    }
    toggleKrSidebar(false);
}

function switchKrTab(btnId) {
    const btn = document.getElementById(btnId);
    if (btn) {
        onPickKrMenu(btn);
        bootstrap.Tab.getOrCreateInstance(btn).show();
    }
}

// Pulihkan status mini-sidebar desktop dari localStorage
(function initKrSidebarState() {
    try {
        if (window.innerWidth >= 992 && localStorage.getItem('kr_sb_collapsed') === '1') {
            document.body.classList.add('kr-sb-collapsed');
        }
    } catch (e) {}
})();

function openModalSpmi() {
    document.getElementById('modalSpmiTitle').innerHTML = '<i class="bi bi-patch-check-fill me-2"></i>Tambah Indikator SPMI';
    document.getElementById('spmi_id').value = 0;
    document.getElementById('spmi_indikator').value = '';
    document.getElementById('spmi_target').value = '';
    document.getElementById('spmi_capaian').value = 0;
    document.getElementById('spmi_status').value = 'proses';
    document.getElementById('spmi_pj').value = '';
    document.getElementById('spmi_bukti').value = '';
    document.getElementById('spmi_catatan').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalSpmi')).show();
}

function editSpmi(btn) {
    const d = JSON.parse(btn.getAttribute('data-spmi') || '{}');
    document.getElementById('modalSpmiTitle').innerHTML = '<i class="bi bi-pencil-square me-2"></i>Edit Indikator SPMI';
    document.getElementById('spmi_id').value = d.id_spmi || 0;
    document.getElementById('spmi_snp').value = d.standar_snp || '';
    document.getElementById('spmi_siklus').value = d.siklus_ppepp || 'Penetapan';
    document.getElementById('spmi_ta').value = d.tahun_ajaran || ((window.KR_SPA_CONFIG && window.KR_SPA_CONFIG.tahunAktif) || '');
    document.getElementById('spmi_indikator').value = d.indikator || '';
    document.getElementById('spmi_target').value = d.target_mutu || '';
    document.getElementById('spmi_capaian').value = d.capaian_persen || 0;
    document.getElementById('spmi_status').value = d.status || 'proses';
    document.getElementById('spmi_pj').value = d.penanggung_jawab || '';
    document.getElementById('spmi_bukti').value = d.bukti_dokumen || '';
    document.getElementById('spmi_catatan').value = d.catatan || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalSpmi')).show();
}

function editMapel(btn) {
    const d = JSON.parse(btn.getAttribute('data-mp') || '{}');
    document.getElementById('edit_mp_id').value = d.id_mapel || 0;
    document.getElementById('edit_mp_nama').value = d.nama_mapel || '';
    document.getElementById('edit_mp_jp').value = d.jp_per_minggu || 2;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditMapel')).show();
}

function editKelas(btn) {
    const d = JSON.parse(btn.getAttribute('data-kl') || '{}');
    document.getElementById('edit_kl_id').value = d.id_kelas || 0;
    document.getElementById('edit_kl_nama').value = d.nama_kelas || '';
    document.getElementById('edit_kl_jur').value = d.id_jurusan || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditKelas')).show();
}

// Pencarian cepat tabel
function bindQuickSearch(inputId, tableId) {
    const inp = document.getElementById(inputId);
    if (!inp) return;
    inp.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('#' + tableId + ' tbody tr').forEach(tr => {
            tr.classList.toggle('d-none', q !== '' && !tr.textContent.toLowerCase().includes(q));
        });
    });
}
bindQuickSearch('cariMapelTbl', 'tabelMapelKr');
bindQuickSearch('cariKelasTbl', 'tabelKelasKr');
bindQuickSearch('cariBelumDiampuTbl', 'tabelBelumDiampu');

// Filter gabungan (pencarian + dropdown kelas) pada tabel Daftar Mapping Pengampu
(function initPengampuFilters() {
    const inpSearch = document.getElementById('cariPengampuTbl');
    const selKelas  = document.getElementById('filterKelasPengampu');
    const countEl   = document.getElementById('countPengampuVisible');
    const tbody     = document.querySelector('#tabelPengampuKr tbody');
    if (!tbody) return;

    function applyFilter() {
        const q   = inpSearch ? inpSearch.value.trim().toLowerCase() : '';
        const kid = selKelas ? selKelas.value : '';
        let vis = 0;
        tbody.querySelectorAll('tr[data-kelas-id]').forEach(tr => {
            const matchKelas = !kid || tr.dataset.kelasId === kid;
            const matchText  = !q || tr.textContent.toLowerCase().includes(q);
            const show = matchKelas && matchText;
            tr.classList.toggle('d-none', !show);
            if (show) vis++;
        });
        if (countEl) countEl.textContent = vis;
    }

    if (inpSearch) inpSearch.addEventListener('input', applyFilter);
    if (selKelas) selKelas.addEventListener('change', applyFilter);
})();

// Integrasi Mapping Mapel per Tingkat-Jurusan (pages/data_pelajaran.php) pada Form Tambah Pengampu
window.initPengampuDataPelajaran = function initPengampuDataPelajaran() {
    const mtjMapelToKelas = (window.KR_SPA_CONFIG && window.KR_SPA_CONFIG.mtjMapelToKelas) || {};
    const selGuru   = document.getElementById('pengampuSelectGuru');
    const selMapel  = document.getElementById('pengampuSelectMapel');
    const hintEl    = document.getElementById('pengampuMtjHint');
    const btnPilih  = document.getElementById('btnPilihKelasMapping');
    const btnReset  = document.getElementById('btnResetKelasMapping');
    const listWrap  = document.getElementById('pengampuKelasList');
    if (!selMapel || !listWrap) return;

    function highlightMappedClasses() {
        const mid = selMapel.value;
        const mappedIds = (mid && mtjMapelToKelas[mid]) ? mtjMapelToKelas[mid].map(String) : [];
        const mappedSet = new Set(mappedIds);

        listWrap.querySelectorAll('.pengampu-kelas-item').forEach(lbl => {
            const isMapped = mappedSet.has(lbl.dataset.kelasId);
            lbl.classList.toggle('bg-success-subtle', isMapped);
            const bdg = lbl.querySelector('.pengampu-mtj-badge');
            if (bdg) bdg.classList.toggle('d-none', !isMapped);
        });

        if (mappedIds.length > 0) {
            if (hintEl) {
                hintEl.textContent = mappedIds.length + ' kelas sesuai mapping Data Pelajaran ditandai hijau.';
                hintEl.classList.remove('d-none');
            }
            if (btnPilih) btnPilih.classList.remove('d-none');
        } else {
            if (hintEl) hintEl.classList.add('d-none');
            if (btnPilih) btnPilih.classList.add('d-none');
        }
    }

    selMapel.addEventListener('change', highlightMappedClasses);

    if (btnPilih) {
        btnPilih.addEventListener('click', function () {
            const mid = selMapel.value;
            const mappedIds = (mid && mtjMapelToKelas[mid]) ? mtjMapelToKelas[mid].map(String) : [];
            const mappedSet = new Set(mappedIds);
            listWrap.querySelectorAll('input[type="checkbox"][name="kelas_ids[]"]').forEach(cb => {
                cb.checked = mappedSet.has(cb.value);
            });
        });
    }

    if (btnReset) {
        btnReset.addEventListener('click', function () {
            listWrap.querySelectorAll('input[type="checkbox"][name="kelas_ids[]"]').forEach(cb => {
                cb.checked = false;
            });
        });
    }

    // Tombol "Tugaskan Guru" dari tabel slot yang belum ada pengampu
    document.querySelectorAll('.btn-tugaskan-slot').forEach(btn => {
        btn.addEventListener('click', function () {
            const mid = this.dataset.idMapel;
            const kid = this.dataset.idKelas;
            selMapel.value = mid;
            highlightMappedClasses();
            listWrap.querySelectorAll('input[type="checkbox"][name="kelas_ids[]"]').forEach(cb => {
                cb.checked = (cb.value === kid);
            });
            const panel = document.getElementById('panelFormPengampu');
            if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            if (selGuru) {
                setTimeout(() => selGuru.focus(), 350);
            }
        });
    });
};

// Pengaturan Interaktif Tab Mapel per Tingkat Kelas (mirip pages/data_pelajaran.php + geser urutan)
window.initKrMapelTingkat = function initKrMapelTingkat() {
    const cariGrup = document.getElementById('cariGrupTingkat');
    if (cariGrup && !cariGrup.dataset.krBound) {
        cariGrup.dataset.krBound = '1';
        cariGrup.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('.kr-mtj-acc-item').forEach(item => {
                const txt = item.dataset.search || '';
                item.classList.toggle('d-none', q !== '' && !txt.includes(q));
            });
        });
    }

    document.querySelectorAll('.kr-mtj-form').forEach(form => {
        if (form.dataset.krBound === '1') return;
        form.dataset.krBound = '1';
        function renumber() {
            let n = 0;
            form.querySelectorAll('ul.mapel-urutan li.mapel-row').forEach(li => {
                n++;
                const no = li.querySelector('.no-mapel');
                if (no) no.textContent = n + '.';
            });
        }

        function refreshOptions() {
            const used = {};
            form.querySelectorAll('li.mapel-row').forEach(li => {
                const sel = li.querySelector('.mapel-swap');
                if (sel && sel.value) used[sel.value] = true;
            });
            form.querySelectorAll('select.mapel-swap').forEach(sel => {
                sel.querySelectorAll('option').forEach(o => {
                    o.disabled = !!used[o.value] && o.value !== sel.value;
                });
            });
            form.querySelectorAll('select.mapel-add').forEach(sel => {
                sel.querySelectorAll('option').forEach(o => {
                    if (o.value !== '') o.disabled = !!used[o.value];
                });
            });
        }

        form.addEventListener('change', function (e) {
            if (!e.target.classList.contains('mapel-swap')) return;
            const li = e.target.closest('li.mapel-row');
            if (!li) return;
            li.dataset.id = e.target.value;
            const hiddenInp = li.querySelector('.mapel-order-input');
            if (hiddenInp) hiddenInp.value = e.target.value;
            refreshOptions();
        });

        form.addEventListener('click', function (e) {
            const rm = e.target.closest('.remove-mapel');
            if (rm) {
                const ul = rm.closest('ul.mapel-urutan');
                rm.closest('li.mapel-row').remove();
                if (ul && ul.querySelectorAll('li.mapel-row').length === 0) {
                    const ph = document.createElement('li');
                    ph.className = 'list-group-item text-muted small placeholder';
                    ph.textContent = 'Belum ada mapel pada grup ini. Gunakan dropdown "Tambah" di atas.';
                    ul.appendChild(ph);
                }
                renumber();
                refreshOptions();
                return;
            }

            const upBtn = e.target.closest('.move-up-mapel');
            if (upBtn) {
                const li = upBtn.closest('li.mapel-row');
                if (li && li.previousElementSibling && li.previousElementSibling.classList.contains('mapel-row')) {
                    li.parentNode.insertBefore(li, li.previousElementSibling);
                    renumber();
                }
                return;
            }

            const dnBtn = e.target.closest('.move-down-mapel');
            if (dnBtn) {
                const li = dnBtn.closest('li.mapel-row');
                if (li && li.nextElementSibling && li.nextElementSibling.classList.contains('mapel-row')) {
                    li.parentNode.insertBefore(li.nextElementSibling, li);
                    renumber();
                }
                return;
            }

            const addBtn = e.target.closest('.add-mapel-btn');
            if (addBtn) {
                const card = addBtn.closest('.card');
                const addSel = card.querySelector('select.mapel-add');
                if (!addSel || !addSel.value) {
                    if (addSel) addSel.classList.add('is-invalid');
                    return;
                }
                addSel.classList.remove('is-invalid');
                const id = addSel.value;
                const ul = card.querySelector('ul.mapel-urutan');
                const kategori = ul ? (ul.dataset.kategori || 'umum') : 'umum';

                let optsHtml = '';
                addSel.querySelectorAll('option').forEach(o => {
                    if (o.value === '') return;
                    const label = o.textContent.replace(' (sudah dipakai)', '').trim();
                    optsHtml += '<option value="' + o.value + '">' + label + '</option>';
                });

                const ph = ul.querySelector('li.placeholder');
                if (ph) ph.remove();

                const li = document.createElement('li');
                li.className = 'list-group-item px-2 py-1 mapel-row';
                li.dataset.id = id;
                li.innerHTML =
                    '<div class="d-flex align-items-center gap-2 flex-wrap">' +
                        '<span class="no-mapel fw-bold small text-secondary" style="min-width:30px;"></span>' +
                        '<input type="hidden" name="mapel_ids[]" value="' + id + '" class="mapel-order-input">' +
                        '<select class="form-select form-select-sm mapel-swap" style="max-width:360px;" data-kategori="' + kategori + '">' + optsHtml + '</select>' +
                        '<div class="btn-group btn-group-sm" role="group">' +
                            '<button type="button" class="btn btn-outline-secondary move-up-mapel" title="Geser ke atas"><i class="bi bi-arrow-up"></i></button>' +
                            '<button type="button" class="btn btn-outline-secondary move-down-mapel" title="Geser ke bawah"><i class="bi bi-arrow-down"></i></button>' +
                        '</div>' +
                        '<button type="button" class="btn btn-sm btn-outline-danger remove-mapel" data-id="' + id + '">' +
                            '<i class="bi bi-x-lg"></i> Hapus' +
                        '</button>' +
                    '</div>';
                li.querySelector('.mapel-swap').value = id;
                ul.appendChild(li);
                addSel.value = '';
                renumber();
                refreshOptions();
            }
        });

        renumber();
        refreshOptions();
    });
};

const fSiklus = document.getElementById('filterSpmiSiklus');
if (fSiklus) {
    fSiklus.addEventListener('change', function () {
        const val = this.value;
        document.querySelectorAll('#tabelSpmi tbody tr[data-siklus]').forEach(tr => {
            tr.classList.toggle('d-none', val !== '' && tr.dataset.siklus !== val);
        });
    });
}

// Generate Jadwal AJAX
const formGen = document.getElementById('formGenerateJadwal');
if (formGen) {
    formGen.addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('btnRunGenerate');
        const box = document.getElementById('genResultAlert');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyusun Jadwal...';
        box.className = 'alert d-none mt-3 mb-0 small';

        const fd = new FormData(this);
        fd.append('action', 'generate');

        fetch('generate_jadwal.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                box.className = 'alert alert-' + (res.status === 'success' ? 'success' : 'danger') + ' mt-3 mb-0 small';
                let html = '<strong>' + (res.message || 'Selesai.') + '</strong>';
                if (res.unplaced_details && res.unplaced_details.length > 0) {
                    html += '<ul class="mb-0 mt-2">' + res.unplaced_details.map(u => '<li>' + u + '</li>').join('') + '</ul>';
                }
                box.innerHTML = html;
                if (res.status === 'success') {
                    setTimeout(() => {
                        const ta = encodeURIComponent(document.getElementById('gen_ta').value);
                        const sm = encodeURIComponent(document.getElementById('gen_sem').value);
                        window.location.href = '?tab=jadwal&j_ta=' + ta + '&j_sem=' + sm;
                    }, 1300);
                }
            })
            .catch(() => {
                box.className = 'alert alert-danger mt-3 mb-0 small';
                box.textContent = 'Terjadi kesalahan saat menjalankan generator jadwal.';
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-magic me-1"></i>Generate Jadwal Otomatis';
            });
    });
}

function resetJadwal() {
    if (!confirm('Reset/hapus jadwal pelajaran untuk Tahun Ajaran & Semester yang dipilih?')) return;
    const fd = new FormData();
    fd.append('action', 'reset');
    fd.append('tahun_ajaran', document.getElementById('gen_ta').value);
    fd.append('semester', document.getElementById('gen_sem').value);
    fd.append('target_kelas', document.getElementById('gen_target_kelas').value);
    fetch('generate_jadwal.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            alert(res.message || 'Selesai.');
            if (res.status === 'success') window.location.href = '?tab=jadwal';
        });
}

// Import File Rapor Pendidikan (.xlsx / .xls / .csv)
const formImpRp = document.getElementById('formImportRapor');
if (formImpRp) {
    formImpRp.addEventListener('submit', function (e) {
        e.preventDefault();
        const btn = document.getElementById('btnImportRapor');
        const box = document.getElementById('raporImportAlert');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Memproses...';
        box.className = 'alert d-none mt-3 mb-0 small';

        const fd = new FormData(this);
        fd.append('action', 'import');

        fetch('import_rapor_pendidikan.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                box.className = 'alert alert-' + (res.status === 'success' ? 'success' : 'danger') + ' mt-3 mb-0 small';
                box.textContent = res.message || 'Selesai.';
                if (res.status === 'success') {
                    setTimeout(() => {
                        window.location.href = '?tab=rapor&rp_tahun=' + encodeURIComponent(res.tahun_rapor || '');
                    }, 1000);
                }
            })
            .catch(() => {
                box.className = 'alert alert-danger mt-3 mb-0 small';
                box.textContent = 'Gagal mengunggah atau membaca file Rapor Pendidikan.';
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-file-earmark-arrow-up-fill me-1"></i>Import Rapor Pendidikan';
            });
    });
}

function syncSatuKeSpmi(idRapor) {
    const fd = new FormData();
    fd.append('action', 'sync_spmi_one');
    fd.append('id_rapor', idRapor);
    fetch('import_rapor_pendidikan.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            alert(res.message || 'Selesai.');
            if (res.status === 'success') location.reload();
        });
}

function syncPrioritasKeSpmi(tahun) {
    if (!confirm('Sinkronkan seluruh Rekomendasi Prioritas PBD Tahun ' + tahun + ' ke Tab SPMI (PPEPP)?')) return;
    const fd = new FormData();
    fd.append('action', 'sync_spmi_prioritas');
    fd.append('tahun_rapor', tahun);
    fetch('import_rapor_pendidikan.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            alert(res.message || 'Selesai.');
            if (res.status === 'success') window.location.href = '?tab=spmi';
        });
}

function syncMappingSpmi(tahun, snp, mode) {
    const label = snp ? ('Standar "' + snp + '"') : (mode === 'kurang_sedang' ? 'semua indikator Kurang & Sedang' : 'semua indikator Rapor Pendidikan');
    if (!confirm('Petakan ' + label + ' Tahun ' + tahun + ' ke daftar SPMI (PPEPP)?')) return;
    const fd = new FormData();
    fd.append('action', 'sync_spmi_mapping');
    fd.append('tahun_rapor', tahun);
    fd.append('standar_snp', snp || '');
    fd.append('mode', mode || 'kurang_sedang');
    fetch('import_rapor_pendidikan.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            alert(res.message || 'Selesai.');
            if (res.status === 'success') window.location.href = '?tab=spmi&rp_tahun=' + encodeURIComponent(tahun);
        });
}

function isiSpmiDariRapor(sel) {
    if (!sel.value) return;
    try {
        const d = JSON.parse(sel.value);
        document.getElementById('spmi_snp').value = d.snp || '';
        document.getElementById('spmi_siklus').value = d.siklus || 'Evaluasi';
        document.getElementById('spmi_indikator').value = d.indikator || '';
        document.getElementById('spmi_target').value = d.target || '';
        document.getElementById('spmi_capaian').value = d.capaian ?? 0;
        document.getElementById('spmi_status').value = d.status || 'proses';
        document.getElementById('spmi_bukti').value = d.bukti || '';
        document.getElementById('spmi_catatan').value = d.catatan || '';
    } catch (e) {}
}

function hapusRaporTahun(tahun) {
    if (!confirm('Hapus seluruh data Rapor Pendidikan & Rekomendasi Prioritas Tahun ' + tahun + '?')) return;
    const fd = new FormData();
    fd.append('action', 'hapus_tahun');
    fd.append('tahun_rapor', tahun);
    fetch('import_rapor_pendidikan.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            alert(res.message || 'Selesai.');
            if (res.status === 'success') window.location.href = '?tab=rapor';
        });
}

function generateRekomendasiPbd(tahun) {
    const fd = new FormData();
    fd.append('action', 'generate_rekomendasi');
    fd.append('tahun_rapor', tahun);
    fetch('import_rapor_pendidikan.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            alert(res.message || 'Selesai.');
            if (res.status === 'success') window.location.href = '?tab=rapor&rp_tahun=' + encodeURIComponent(tahun);
        });
}

function filterTabelRapor() {
    const kat = document.getElementById('filterRpKat')?.value || '';
    const arah = document.getElementById('filterRpArah')?.value || '';
    const q = (document.getElementById('cariRpInput')?.value || '').trim().toLowerCase();
    document.querySelectorAll('#tabelRaporIndikator tbody tr[data-kat]').forEach(tr => {
        const ok = (!kat || tr.dataset.kat === kat)
            && (!arah || tr.dataset.arah === arah)
            && (!q || tr.textContent.toLowerCase().includes(q));
        tr.classList.toggle('d-none', !ok);
    });
}
if (document.getElementById('filterRpKat')) document.getElementById('filterRpKat').addEventListener('change', filterTabelRapor);
if (document.getElementById('filterRpArah')) document.getElementById('filterRpArah').addEventListener('change', filterTabelRapor);
if (document.getElementById('cariRpInput')) document.getElementById('cariRpInput').addEventListener('input', filterTabelRapor);

// ===== RENCANA RKAS BERBASIS RAPOR PENDIDIKAN =====
function hitungTotalRkas() {
    const vol = Math.max(1, parseInt(document.getElementById('rkas_vol')?.value || '1', 10) || 1);
    const harga = Math.max(0, parseInt(document.getElementById('rkas_harga')?.value || '0', 10) || 0);
    const total = vol * harga;
    const view = document.getElementById('rkas_total_view');
    if (view) view.value = 'Rp ' + total.toLocaleString('id-ID');
}

function openModalRkas() {
    document.getElementById('modalRkasTitle').innerHTML = '<i class="bi bi-cash-coin me-2"></i>Tambah Kegiatan Rencana RKAS';
    document.getElementById('rkas_id').value = 0;
    document.getElementById('rkas_kode').value = '';
    document.getElementById('rkas_th_rapor').value = (window.KR_SPA_CONFIG && window.KR_SPA_CONFIG.selectedRpYear) || String(new Date().getFullYear());
    document.getElementById('rkas_th_agg').value = String(Number((window.KR_SPA_CONFIG && window.KR_SPA_CONFIG.selectedRpYear) || new Date().getFullYear()) + 1);
    document.getElementById('rkas_masalah').value = '';
    document.getElementById('rkas_akar').value = '';
    document.getElementById('rkas_benahi').value = '';
    document.getElementById('rkas_arkas').value = '';
    document.getElementById('rkas_uraian').value = '';
    document.getElementById('rkas_sumber').value = 'BOS Reguler';
    document.getElementById('rkas_tw').value = 'TW 1';
    document.getElementById('rkas_status').value = 'draft';
    document.getElementById('rkas_vol').value = 1;
    document.getElementById('rkas_satuan').value = 'Kegiatan';
    document.getElementById('rkas_harga').value = 0;
    document.getElementById('rkas_pj').value = 'Wakasek Kurikulum';
    const preset = document.getElementById('rkas_preset_pbd');
    if (preset) preset.value = '';
    hitungTotalRkas();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalRkas')).show();
}

function editRkas(btn) {
    const d = JSON.parse(btn.getAttribute('data-rkas') || '{}');
    document.getElementById('modalRkasTitle').innerHTML = '<i class="bi bi-pencil-square me-2"></i>Edit Kegiatan Rencana RKAS';
    document.getElementById('rkas_id').value = d.id_rkas || 0;
    document.getElementById('rkas_kode').value = d.kode_indikator || '';
    document.getElementById('rkas_th_rapor').value = d.tahun_rapor || ((window.KR_SPA_CONFIG && window.KR_SPA_CONFIG.selectedRpYear) || String(new Date().getFullYear()));
    document.getElementById('rkas_th_agg').value = d.tahun_anggaran || String(Number((window.KR_SPA_CONFIG && window.KR_SPA_CONFIG.selectedRpYear) || new Date().getFullYear()) + 1);
    document.getElementById('rkas_snp').value = d.standar_snp || '';
    document.getElementById('rkas_masalah').value = d.masalah_prioritas || '';
    document.getElementById('rkas_akar').value = d.akar_masalah || '';
    document.getElementById('rkas_benahi').value = d.kegiatan_benahi || '';
    document.getElementById('rkas_arkas').value = d.kegiatan_arkas || '';
    document.getElementById('rkas_uraian').value = d.uraian_belanja || '';
    document.getElementById('rkas_sumber').value = d.sumber_dana || 'BOS Reguler';
    document.getElementById('rkas_tw').value = d.triwulan || 'TW 1';
    document.getElementById('rkas_status').value = d.status || 'draft';
    document.getElementById('rkas_vol').value = d.volume || 1;
    document.getElementById('rkas_satuan').value = d.satuan || 'Kegiatan';
    document.getElementById('rkas_harga').value = d.harga_satuan || 0;
    document.getElementById('rkas_pj').value = d.penanggung_jawab || '';
    hitungTotalRkas();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalRkas')).show();
}

function isiRkasDariPbd(sel) {
    if (!sel.value) return;
    try {
        const d = JSON.parse(sel.value);
        document.getElementById('rkas_kode').value = d.kode || '';
        if (d.snp) document.getElementById('rkas_snp').value = d.snp;
        document.getElementById('rkas_masalah').value = d.masalah || '';
        document.getElementById('rkas_akar').value = d.akar || '';
        document.getElementById('rkas_benahi').value = d.benahi || '';
        document.getElementById('rkas_arkas').value = d.arkas || '';
        document.getElementById('rkas_uraian').value = d.uraian || '';
    } catch (e) {}
}

function filterTabelRkas() {
    const kat = document.getElementById('filterRkasKat')?.value || '';
    const sumber = document.getElementById('filterRkasSumber')?.value || '';
    const tw = document.getElementById('filterRkasTw')?.value || '';
    const st = document.getElementById('filterRkasStatus')?.value || '';
    const q = (document.getElementById('cariRkasInput')?.value || '').trim().toLowerCase();
    document.querySelectorAll('#tabelRkasKr tbody tr[data-sumber]').forEach(tr => {
        const ok = (!kat || tr.dataset.kat === kat)
            && (!sumber || tr.dataset.sumber === sumber)
            && (!tw || tr.dataset.tw === tw)
            && (!st || tr.dataset.status === st)
            && (!q || tr.textContent.toLowerCase().includes(q));
        tr.classList.toggle('d-none', !ok);
    });
}
if (document.getElementById('filterRkasKat')) document.getElementById('filterRkasKat').addEventListener('change', filterTabelRkas);
if (document.getElementById('filterRkasSumber')) document.getElementById('filterRkasSumber').addEventListener('change', filterTabelRkas);
if (document.getElementById('filterRkasTw')) document.getElementById('filterRkasTw').addEventListener('change', filterTabelRkas);
if (document.getElementById('filterRkasStatus')) document.getElementById('filterRkasStatus').addEventListener('change', filterTabelRkas);
if (document.getElementById('cariRkasInput')) document.getElementById('cariRkasInput').addEventListener('input', filterTabelRkas);

// ===== MONITORING MAPPING GURU & KETERISIAN NILAI =====
let activeMonNilaiStatus = 'all';
function setMonNilaiFilter(status, btn) {
    activeMonNilaiStatus = status || 'all';
    if (btn && btn.parentElement) {
        btn.parentElement.querySelectorAll('button').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
    }
    filterMonNilaiKr();
}
function filterMonNilaiKr() {
    const q = (document.getElementById('cariMonNilaiKr')?.value || '').trim().toLowerCase();
    document.querySelectorAll('#tabelMonNilaiKr tbody tr[data-mon-status]').forEach(tr => {
        const okSt = (activeMonNilaiStatus === 'all') || (tr.dataset.monStatus === activeMonNilaiStatus);
        const okQ = !q || tr.textContent.toLowerCase().includes(q);
        tr.classList.toggle('d-none', !(okSt && okQ));
    });
}

// Auto-refresh counter User Online di sidebar setiap 30 detik
(function () {
    const cntEl = document.getElementById('krOnlineCount');
    const boxEl = document.getElementById('krOnlineSidebarBox');
    if (!cntEl) return;
    setInterval(function () {
        if (document.hidden) return;
        fetch('index.php?ajax_online=1', { credentials: 'same-origin' })
            .then(r => r.json())
            .then(d => {
                if (d && d.ok && typeof d.total !== 'undefined') {
                    cntEl.textContent = d.total;
                    if (boxEl && d.checked) {
                        boxEl.title = 'Jumlah pengguna aktif dalam 5 menit terakhir (update: ' + d.checked + ')';
                    }
                }
            })
            .catch(() => {});
    }, 30000);
})();

// ===== TAB DATA SISWA (AJAX AUTO-FILTER & PAGINATION) =====
window.initKrDataSiswa = function initKrDataSiswa() {
    const tbody = document.getElementById('krDsTbody');
    const cardList = document.getElementById('krDsCardList');
    if (!tbody) return;

    const elSearch   = document.getElementById('krDsSearch');
    const elTingkat  = document.getElementById('krDsTingkat');
    const elJurusan  = document.getElementById('krDsJurusan');
    const elKelas    = document.getElementById('krDsKelas');
    const elLimit    = document.getElementById('krDsLimit');
    const elReset    = document.getElementById('krDsResetBtn');
    const elBadge    = document.getElementById('krDsTotalBadge');
    const elRange    = document.getElementById('krDsRangeInfo');
    const elPag      = document.getElementById('krDsPagination');
    const elExport   = document.getElementById('krDsExportBtn');
    const tabBtn     = document.getElementById('tab-data_siswa-btn');

    let currentPage = 1;
    let loadedOnce  = false;
    let searchTimer = null;

    function escHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function syncKelasOptions() {
        if (!elKelas) return;
        const t = elTingkat ? elTingkat.value : '';
        const j = elJurusan ? elJurusan.value : '0';
        Array.from(elKelas.options).forEach(opt => {
            if (opt.value === '0') {
                opt.hidden = false;
                return;
            }
            const nm = (opt.dataset.nama || '').toUpperCase();
            const dj = String(opt.dataset.jurusan || '0');
            const okT = !t || nm === t || nm.startsWith(t + ' ') || nm.startsWith(t + '-');
            const okJ = (j === '0') || (dj === j);
            opt.hidden = !(okT && okJ);
        });
        if (elKelas.selectedOptions[0] && elKelas.selectedOptions[0].hidden) {
            elKelas.value = '0';
        }
    }

    function buildQuery(page, extra) {
        const p = new URLSearchParams();
        p.set('ajax_data_siswa', '1');
        if (elSearch && elSearch.value.trim() !== '') p.set('q', elSearch.value.trim());
        if (elTingkat && elTingkat.value !== '') p.set('tingkat', elTingkat.value);
        if (elJurusan && elJurusan.value !== '0') p.set('jurusan', elJurusan.value);
        if (elKelas && elKelas.value !== '0') p.set('kelas', elKelas.value);
        if (elLimit) p.set('limit', elLimit.value);
        p.set('page', String(page || 1));
        if (extra) {
            Object.keys(extra).forEach(k => p.set(k, extra[k]));
        }
        return 'index.php?' + p.toString();
    }

    function updateExportLink() {
        if (elExport) {
            elExport.href = buildQuery(1, { export_excel: '1' });
        }
    }

    function renderPagination(page, totalPages) {
        if (!elPag) return;
        if (totalPages <= 1) {
            elPag.innerHTML = '';
            return;
        }
        let html = '';
        const addItem = (label, targetPage, disabled, active) => {
            html += '<li class="page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '') + '">';
            if (disabled || targetPage === null) {
                html += '<span class="page-link">' + label + '</span>';
            } else {
                html += '<button type="button" class="page-link" data-page="' + targetPage + '">' + label + '</button>';
            }
            html += '</li>';
        };

        addItem('&laquo;', page - 1, page <= 1, false);
        const start = Math.max(1, page - 2);
        const end   = Math.min(totalPages, page + 2);
        if (start > 1) {
            addItem('1', 1, false, page === 1);
            if (start > 2) addItem('&hellip;', null, true, false);
        }
        for (let i = start; i <= end; i++) {
            addItem(String(i), i, false, i === page);
        }
        if (end < totalPages) {
            if (end < totalPages - 1) addItem('&hellip;', null, true, false);
            addItem(String(totalPages), totalPages, false, page === totalPages);
        }
        addItem('&raquo;', page + 1, page >= totalPages, false);

        elPag.innerHTML = html;
        elPag.querySelectorAll('button.page-link[data-page]').forEach(btn => {
            btn.addEventListener('click', function () {
                const p = parseInt(this.dataset.page, 10) || 1;
                loadDataSiswa(p);
            });
        });
    }

    function loadDataSiswa(page) {
        currentPage = page || 1;
        loadedOnce = true;
        updateExportLink();
        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm text-success me-2"></span>Memuat data siswa...</td></tr>';
        if (cardList) {
            cardList.innerHTML = '<div class="kr-ds-empty"><span class="spinner-border spinner-border-sm text-success me-2"></span>Memuat data siswa...</div>';
        }

        fetch(buildQuery(currentPage), { credentials: 'same-origin' })
            .then(r => r.json())
            .then(d => {
                if (!d || !d.ok) throw new Error('Gagal memuat data');
                const rows = Array.isArray(d.rows) ? d.rows : [];
                const total = Number(d.total || 0);
                const offset = Number(d.offset || 0);

                if (elBadge) elBadge.textContent = 'Total: ' + total.toLocaleString('id-ID') + ' siswa';

                if (rows.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4"><i class="bi bi-inbox fs-4 d-block mb-1"></i>Tidak ada data siswa yang sesuai filter.</td></tr>';
                    if (cardList) {
                        cardList.innerHTML = '<div class="kr-ds-empty"><i class="bi bi-inbox fs-3 d-block mb-1 opacity-50"></i>Tidak ada data siswa yang sesuai filter.</div>';
                    }
                    if (elRange) elRange.textContent = 'Menampilkan 0 dari ' + total.toLocaleString('id-ID') + ' siswa';
                    renderPagination(1, 1);
                    return;
                }

                let html = '';
                let cardHtml = '';
                rows.forEach((r, idx) => {
                    const no = offset + idx + 1;
                    const kelasBadge = r.nama_kelas
                        ? '<span class="badge bg-success-subtle text-success border border-success-subtle">' + escHtml(r.nama_kelas) + '</span>'
                        : '<span class="badge bg-secondary-subtle text-secondary">Belum ada kelas</span>';
                    const walasHtml = r.nama_walas
                        ? '<span class="fw-medium text-dark">' + escHtml(r.nama_walas) + '</span>'
                        : '<span class="text-muted fst-italic">Belum ditentukan</span>';
                    html += '<tr>'
                        + '<td class="text-center text-muted">' + no + '</td>'
                        + '<td class="fw-semibold text-dark">' + escHtml(r.nama_siswa) + '</td>'
                        + '<td><code>' + escHtml(r.nis || '-') + '</code></td>'
                        + '<td><code>' + escHtml(r.nisn || '-') + '</code></td>'
                        + '<td>' + kelasBadge + '</td>'
                        + '<td>' + walasHtml + '</td>'
                        + '</tr>';

                    const kelasChip = r.nama_kelas
                        ? '<span class="kr-ds-kelas-pill">' + escHtml(r.nama_kelas) + '</span>'
                        : '<span class="kr-ds-kelas-pill empty">Belum ada kelas</span>';
                    const walasCard = r.nama_walas
                        ? '<span class="kr-ds-walas-val">' + escHtml(r.nama_walas) + '</span>'
                        : '<span class="kr-ds-walas-val empty">Belum ditentukan</span>';
                    cardHtml += '<div class="kr-ds-card">'
                        + '<div class="kr-ds-card-top">'
                            + '<div class="kr-ds-card-title-wrap">'
                                + '<span class="kr-ds-no">' + no + '</span>'
                                + '<div class="kr-ds-name">' + escHtml(r.nama_siswa) + '</div>'
                            + '</div>'
                            + kelasChip
                        + '</div>'
                        + '<div class="kr-ds-meta-grid">'
                            + '<div class="kr-ds-meta-box">'
                                + '<span class="kr-ds-meta-label">NIS</span>'
                                + '<code class="kr-ds-meta-val">' + escHtml(r.nis || '-') + '</code>'
                            + '</div>'
                            + '<div class="kr-ds-meta-box">'
                                + '<span class="kr-ds-meta-label">NISN</span>'
                                + '<code class="kr-ds-meta-val">' + escHtml(r.nisn || '-') + '</code>'
                            + '</div>'
                        + '</div>'
                        + '<div class="kr-ds-card-foot">'
                            + '<span class="kr-ds-walas-lbl"><i class="bi bi-person-badge-fill text-success me-1"></i>Wali Kelas:</span> '
                            + walasCard
                        + '</div>'
                        + '</div>';
                });
                tbody.innerHTML = html;
                if (cardList) cardList.innerHTML = cardHtml;

                const from = offset + 1;
                const to   = offset + rows.length;
                if (elRange) {
                    elRange.textContent = 'Menampilkan ' + from.toLocaleString('id-ID') + '–' + to.toLocaleString('id-ID') + ' dari ' + total.toLocaleString('id-ID') + ' siswa';
                }
                renderPagination(Number(d.page || 1), Number(d.total_pages || 1));
            })
            .catch(() => {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger py-4"><i class="bi bi-exclamation-triangle-fill me-1"></i>Gagal memuat data siswa. Silakan coba lagi.</td></tr>';
                if (cardList) {
                    cardList.innerHTML = '<div class="kr-ds-empty text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i>Gagal memuat data siswa. Silakan coba lagi.</div>';
                }
            });
    }

    if (elTingkat) {
        elTingkat.addEventListener('change', function () {
            if (elKelas) elKelas.value = '0';
            syncKelasOptions();
            loadDataSiswa(1);
        });
    }
    if (elJurusan) {
        elJurusan.addEventListener('change', function () {
            if (elKelas) elKelas.value = '0';
            syncKelasOptions();
            loadDataSiswa(1);
        });
    }
    if (elKelas) {
        elKelas.addEventListener('change', function () { loadDataSiswa(1); });
    }
    if (elLimit) {
        elLimit.addEventListener('change', function () { loadDataSiswa(1); });
    }
    if (elSearch) {
        elSearch.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => loadDataSiswa(1), 350);
        });
        elSearch.addEventListener('search', function () {
            clearTimeout(searchTimer);
            loadDataSiswa(1);
        });
    }
    if (elReset) {
        elReset.addEventListener('click', function () {
            if (elSearch) elSearch.value = '';
            if (elTingkat) elTingkat.value = '';
            if (elJurusan) elJurusan.value = '0';
            if (elKelas) elKelas.value = '0';
            if (elLimit) elLimit.value = '50';
            syncKelasOptions();
            loadDataSiswa(1);
        });
    }

    if (tabBtn) {
        tabBtn.addEventListener('shown.bs.tab', function () {
            if (!loadedOnce) loadDataSiswa(1);
        });
        tabBtn.addEventListener('click', function () {
            if (!loadedOnce) loadDataSiswa(1);
        });
    }
    if (document.getElementById('tab-data_siswa')?.classList.contains('active')) {
        loadDataSiswa(1);
    }
};

// ===== FILTER LIVE TABEL SISWA TERBAIK PER KELAS DI BERANDA =====
window.initBerandaTerbaikFilter = function initBerandaTerbaikFilter() {
    const tbl = document.getElementById('tabelBerandaTerbaikKelas');
    if (!tbl) return;
    const elT = document.getElementById('brFilterTingkat');
    const elJ = document.getElementById('brFilterJurusan');
    const elK = document.getElementById('brFilterKelas');
    const elQ = document.getElementById('brSearchKelas');
    const elReset = document.getElementById('brResetFilterKelas');
    const promptRow = document.getElementById('brKelasPromptRow');
    const noMatchRow = document.getElementById('brKelasNoMatchRow');

    function syncKelasDropdown() {
        if (!elK) return;
        const t = elT ? elT.value : '';
        const j = elJ ? elJ.value : '';
        Array.from(elK.options).forEach(opt => {
            if (opt.value === '') {
                opt.hidden = false;
                return;
            }
            const okT = !t || (opt.dataset.tingkat || '') === t;
            const okJ = !j || (opt.dataset.jurusan || '') === j;
            opt.hidden = !(okT && okJ);
        });
        if (elK.selectedOptions[0] && elK.selectedOptions[0].hidden) {
            elK.value = '';
        }
    }

    function applyFilter() {
        const t = elT ? elT.value : '';
        const j = elJ ? elJ.value : '';
        const k = elK ? elK.value : '';
        const q = elQ ? elQ.value.trim().toLowerCase() : '';
        const hasFilter = !!(t || j || k || q);

        if (elReset) elReset.classList.toggle('d-none', !hasFilter);

        const rows = tbl.querySelectorAll('tbody tr.br-kelas-row');
        if (!hasFilter) {
            rows.forEach(tr => tr.classList.add('d-none'));
            if (promptRow) promptRow.classList.remove('d-none');
            if (noMatchRow) noMatchRow.classList.add('d-none');
            return;
        }

        if (promptRow) promptRow.classList.add('d-none');
        let shown = 0;
        rows.forEach(tr => {
            const okT = !t || (tr.dataset.tingkat || '') === t;
            const okJ = !j || (tr.dataset.jurusan || '') === j;
            const okK = !k || (tr.dataset.kelas || '') === k;
            const okQ = !q || tr.textContent.toLowerCase().includes(q);
            const show = okT && okJ && okK && okQ;
            tr.classList.toggle('d-none', !show);
            if (show) {
                shown++;
                const noCell = tr.querySelector('.br-kelas-no');
                if (noCell) noCell.textContent = String(shown);
            }
        });
        if (noMatchRow) noMatchRow.classList.toggle('d-none', shown > 0);
    }

    if (elT) elT.addEventListener('change', function () { syncKelasDropdown(); applyFilter(); });
    if (elJ) elJ.addEventListener('change', function () { syncKelasDropdown(); applyFilter(); });
    if (elK) elK.addEventListener('change', applyFilter);
    if (elQ) elQ.addEventListener('input', applyFilter);
    if (elReset) {
        elReset.addEventListener('click', function () {
            if (elT) elT.value = '';
            if (elJ) elJ.value = '';
            if (elK) elK.value = '';
            if (elQ) elQ.value = '';
            syncKelasDropdown();
            applyFilter();
        });
    }
};

// ===== TAB KUNCI NILAI WALAS (3 OPSI MODE & CHECKLIST) =====
window.initKunciWalasFilter = function initKunciWalasFilter() {
    const form = document.getElementById('formKunciWalasMode');
    if (!form) return;
    const wrap = document.getElementById('krKunciTertentuWrap');
    const tbl  = document.getElementById('tabelKunciWalasKr');
    const elQ  = document.getElementById('krKunciSearch');
    const elJ  = document.getElementById('krKunciJurusan');
    const elCnt = document.getElementById('krKunciSelectedCount');
    const btnAll = document.getElementById('krKunciCheckAll');
    const btnClr = document.getElementById('krKunciUncheckAll');

    function syncModeUI() {
        const checked = form.querySelector('input[name="kunci_mode"]:checked');
        const mode = checked ? checked.value : 'semua_dibuka';
        if (wrap) wrap.classList.toggle('d-none', mode !== 'tertentu');
        form.querySelectorAll('.kr-kunci-opt').forEach(lbl => {
            const r = lbl.querySelector('input[name="kunci_mode"]');
            const isSel = r && r.checked;
            lbl.classList.remove('border-danger', 'bg-danger-subtle', 'border-warning', 'bg-warning-subtle', 'border-success', 'bg-success-subtle', 'bg-light');
            if (!isSel) {
                lbl.classList.add('bg-light');
            } else if (r.value === 'dikunci_semua') {
                lbl.classList.add('border-danger', 'bg-danger-subtle');
            } else if (r.value === 'tertentu') {
                lbl.classList.add('border-warning', 'bg-warning-subtle');
            } else {
                lbl.classList.add('border-success', 'bg-success-subtle');
            }
        });
    }

    function syncCheckedCount() {
        if (!tbl) return;
        const cbs = tbl.querySelectorAll('input.kr-kunci-cb');
        let n = 0;
        cbs.forEach(cb => {
            if (cb.checked) n++;
            const stCell = cb.closest('tr')?.querySelector('.kr-kunci-row-status');
            if (stCell) {
                stCell.innerHTML = cb.checked
                    ? '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2"><i class="bi bi-unlock-fill me-1"></i>Dibuka</span>'
                    : '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2"><i class="bi bi-lock-fill me-1"></i>Dikunci</span>';
            }
        });
        if (elCnt) elCnt.textContent = n + ' dipilih';
    }

    function applyKw() {
        if (!tbl) return;
        const q = elQ ? elQ.value.trim().toLowerCase() : '';
        const j = elJ ? elJ.value : '';
        tbl.querySelectorAll('tbody tr').forEach(tr => {
            const okQ = !q || tr.textContent.toLowerCase().includes(q);
            const okJ = !j || (tr.dataset.jurusan || '') === j;
            tr.classList.toggle('d-none', !(okQ && okJ));
        });
    }

    form.querySelectorAll('input[name="kunci_mode"]').forEach(r => {
        r.addEventListener('change', syncModeUI);
    });
    if (tbl) {
        tbl.addEventListener('change', function (e) {
            if (e.target && e.target.classList.contains('kr-kunci-cb')) syncCheckedCount();
        });
    }
    if (elQ) elQ.addEventListener('input', applyKw);
    if (elJ) elJ.addEventListener('change', applyKw);
    if (btnAll && tbl) {
        btnAll.addEventListener('click', function () {
            tbl.querySelectorAll('tbody tr:not(.d-none) input.kr-kunci-cb').forEach(cb => { cb.checked = true; });
            syncCheckedCount();
        });
    }
    if (btnClr && tbl) {
        btnClr.addEventListener('click', function () {
            tbl.querySelectorAll('tbody tr input.kr-kunci-cb').forEach(cb => { cb.checked = false; });
            syncCheckedCount();
        });
    }
};

// ===== TAB KUNCI NILAI GURU (3 OPSI MODE & CHECKLIST) =====
window.initKunciGuruFilter = function initKunciGuruFilter() {
    const form = document.getElementById('formKunciGuruMode');
    if (!form) return;
    const wrap   = document.getElementById('krKunciGuruTertentuWrap');
    const tbl    = document.getElementById('tabelKunciGuruKr');
    const elQ    = document.getElementById('krKunciGuruSearch');
    const elCnt  = document.getElementById('krKunciGuruSelectedCount');
    const btnAll = document.getElementById('krKunciGuruCheckAll');
    const btnClr = document.getElementById('krKunciGuruUncheckAll');

    function syncModeUI() {
        const checked = form.querySelector('input[name="kunci_mode_guru"]:checked');
        const mode = checked ? checked.value : 'semua_dibuka';
        if (wrap) wrap.classList.toggle('d-none', mode !== 'tertentu');
        form.querySelectorAll('.kr-kunci-guru-opt').forEach(lbl => {
            const r = lbl.querySelector('input[name="kunci_mode_guru"]');
            const isSel = r && r.checked;
            lbl.classList.remove('border-danger', 'bg-danger-subtle', 'border-warning', 'bg-warning-subtle', 'border-success', 'bg-success-subtle', 'bg-light');
            if (!isSel) {
                lbl.classList.add('bg-light');
            } else if (r.value === 'dikunci_semua') {
                lbl.classList.add('border-danger', 'bg-danger-subtle');
            } else if (r.value === 'tertentu') {
                lbl.classList.add('border-warning', 'bg-warning-subtle');
            } else {
                lbl.classList.add('border-success', 'bg-success-subtle');
            }
        });
    }

    function syncCheckedCount() {
        if (!tbl) return;
        let n = 0;
        tbl.querySelectorAll('input.kr-kunci-guru-cb').forEach(cb => {
            if (cb.checked) n++;
            const stCell = cb.closest('tr')?.querySelector('.kr-kunci-guru-row-status');
            if (stCell) {
                stCell.innerHTML = cb.checked
                    ? '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2"><i class="bi bi-unlock-fill me-1"></i>Dibuka</span>'
                    : '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2"><i class="bi bi-lock-fill me-1"></i>Dikunci</span>';
            }
        });
        if (elCnt) elCnt.textContent = n + ' dipilih';
    }

    function applyKg() {
        if (!tbl) return;
        const q = elQ ? elQ.value.trim().toLowerCase() : '';
        tbl.querySelectorAll('tbody tr').forEach(tr => {
            const okQ = !q || tr.textContent.toLowerCase().includes(q);
            tr.classList.toggle('d-none', !okQ);
        });
    }

    form.querySelectorAll('input[name="kunci_mode_guru"]').forEach(r => {
        r.addEventListener('change', syncModeUI);
    });
    if (tbl) {
        tbl.addEventListener('change', function (e) {
            if (e.target && e.target.classList.contains('kr-kunci-guru-cb')) syncCheckedCount();
        });
    }
    if (elQ) elQ.addEventListener('input', applyKg);
    if (btnAll && tbl) {
        btnAll.addEventListener('click', function () {
            tbl.querySelectorAll('tbody tr:not(.d-none) input.kr-kunci-guru-cb').forEach(cb => { cb.checked = true; });
            syncCheckedCount();
        });
    }
    if (btnClr && tbl) {
        btnClr.addEventListener('click', function () {
            tbl.querySelectorAll('tbody tr input.kr-kunci-guru-cb').forEach(cb => { cb.checked = false; });
            syncCheckedCount();
        });
    }
};

// ===== GRAFIK KELAS PALING RAJIN KIRIM ABSEN DI BERANDA =====
window.initBerandaAbsenChart = function initBerandaAbsenChart() {
    const canvas = document.getElementById('krChartAbsenRajin');
    if (!canvas || typeof Chart === 'undefined') return;
    const rawData = (window.KR_SPA_CONFIG && window.KR_SPA_CONFIG.brAbsTopChart) || [];
    if (!rawData || !rawData.length) return;

    const colors = rawData.map((d, i) => {
        if (d.hari <= 0) return '#cbd5e1';
        if (i === 0) return '#d97706';
        if (i === 1) return '#059669';
        if (i === 2) return '#0d9488';
        return 'rgba(16, 185, 129, 0.8)';
    });

    if (window._krAbsenChart) { try { window._krAbsenChart.destroy(); } catch(e){} } window._krAbsenChart = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
            labels: rawData.map(d => d.kelas),
            datasets: [{
                label: 'Hari Kirim Absen',
                data: rawData.map(d => d.hari),
                backgroundColor: colors,
                borderRadius: { topLeft: 6, topRight: 6 },
                maxBarThickness: 28
            }]
        },
        options: {
            indexAxis: 'x',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function (ctx) {
                            const item = rawData[ctx.dataIndex];
                            return [
                                ' ' + item.hari + ' hari kirim absen',
                                ' Wali Kelas: ' + item.walas,
                                ' Terakhir kirim: ' + item.terakhir
                            ];
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        autoSkip: false,
                        maxRotation: 55,
                        minRotation: 40,
                        font: { weight: '600', size: 10.5 }
                    }
                },
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0 },
                    grid: { color: 'rgba(15, 118, 110, 0.08)' },
                    title: {
                        display: true,
                        text: 'Jumlah Hari Kirim',
                        font: { size: 11, weight: '600' }
                    }
                }
            }
        }
    });
};

// =========================================================================
// SPA MODULAR LAZY-LOADER UNTUK 22 TAB DASHBOARD KURIKULUM
// =========================================================================
(function initKrSpaModular() {
    let activeAbort = null;

    function runInlineScripts(container) {
        container.querySelectorAll('script').forEach(function (oldScript) {
            const newScript = document.createElement('script');
            Array.from(oldScript.attributes).forEach(function (attr) {
                newScript.setAttribute(attr.name, attr.value);
            });
            newScript.textContent = oldScript.textContent;
            oldScript.parentNode.replaceChild(newScript, oldScript);
        });
    }

    window._krEwsChartMap = window._krEwsChartMap || {};
    window.initKrEwsWeeklyChart = function (canvasId, payloadId) {
        const canvas = document.getElementById(canvasId);
        const payloadEl = document.getElementById(payloadId);
        if (!canvas || !payloadEl || typeof Chart === 'undefined') return;

        let rows = [];
        try { rows = JSON.parse(payloadEl.textContent || '[]'); } catch (e) { return; }
        if (!Array.isArray(rows) || rows.length === 0) return;

        if (window._krEwsChartMap[canvasId]) {
            try { window._krEwsChartMap[canvasId].destroy(); } catch (e) {}
            delete window._krEwsChartMap[canvasId];
        }

        const labels = rows.map(function (r) { return r.label || r.short_label || r.week_key; });
        window._krEwsChartMap[canvasId] = new Chart(canvas, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Risiko Tinggi (Kritis ≥70%)',
                        data: rows.map(function (r) { return Number(r.risiko_tinggi || 0); }),
                        borderColor: '#dc2626',
                        backgroundColor: 'rgba(220, 38, 38, 0.12)',
                        borderWidth: 3,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#dc2626',
                        tension: 0.28,
                        fill: true,
                    },
                    {
                        label: 'Waspada (EWS 40%–69%)',
                        data: rows.map(function (r) { return Number(r.risiko_sedang || 0); }),
                        borderColor: '#d97706',
                        backgroundColor: 'rgba(217, 119, 6, 0.10)',
                        borderWidth: 2.5,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#d97706',
                        tension: 0.28,
                        fill: true,
                    },
                    {
                        label: 'Anomali Statistik (Z ≥ +1.5σ)',
                        data: rows.map(function (r) { return Number(r.anomali_count || 0); }),
                        borderColor: '#2563eb',
                        backgroundColor: 'rgba(37, 99, 235, 0.08)',
                        borderWidth: 2.5,
                        borderDash: [6, 4],
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#2563eb',
                        tension: 0.28,
                        fill: false,
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 14, padding: 14, font: { size: 12, weight: '600' } }
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return ' ' + ctx.dataset.label + ': ' + Number(ctx.parsed.y || 0).toLocaleString('id-ID') + ' siswa';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 },
                        title: { display: true, text: 'Jumlah Siswa', font: { size: 11, weight: 'bold' } }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 11 } }
                    }
                }
            }
        });
    };

    window.initKrBerandaGuruCharts = function () {
        const payloadEl = document.getElementById('krBerandaGuruMonthlyPayload');
        if (!payloadEl || typeof Chart === 'undefined') return;

        let rows = [];
        try { rows = JSON.parse(payloadEl.textContent || '[]'); } catch (e) { return; }
        if (!Array.isArray(rows) || rows.length === 0) return;

        const labels = rows.map(function (r) { return r.short || r.label || r.ym; });

        // 1. Grafik Perkembangan % Kehadiran & Realisasi Kelas per Bulan
        const c1 = document.getElementById('krBerandaGuruTrenChart');
        if (c1) {
            if (window._krEwsChartMap['krBerandaGuruTrenChart']) {
                try { window._krEwsChartMap['krBerandaGuruTrenChart'].destroy(); } catch (e) {}
            }
            window._krEwsChartMap['krBerandaGuruTrenChart'] = new Chart(c1, {
                data: {
                    labels: labels,
                    datasets: [
                        {
                            type: 'line',
                            label: '% Kehadiran Agregat',
                            data: rows.map(function (r) { return r.hari_kerja > 0 ? Number(r.pct_agregat || 0) : null; }),
                            borderColor: '#059669',
                            backgroundColor: 'rgba(5, 150, 105, 0.14)',
                            borderWidth: 3,
                            pointRadius: 4,
                            pointBackgroundColor: '#059669',
                            tension: 0.25,
                            spanGaps: true,
                            yAxisID: 'yPct',
                            order: 1
                        },
                        {
                            type: 'line',
                            label: '% Rata-Rata Guru Aktif',
                            data: rows.map(function (r) { return r.hari_kerja > 0 ? Number(r.pct_rata_guru || 0) : null; }),
                            borderColor: '#0284c7',
                            borderDash: [5, 4],
                            borderWidth: 2,
                            pointRadius: 3,
                            pointBackgroundColor: '#0284c7',
                            tension: 0.25,
                            spanGaps: true,
                            yAxisID: 'yPct',
                            order: 2
                        },
                        {
                            type: 'bar',
                            label: 'Total Realisasi (Kelas)',
                            data: rows.map(function (r) { return Number(r.total_realisasi || 0); }),
                            backgroundColor: 'rgba(16, 185, 129, 0.24)',
                            borderColor: 'rgba(16, 185, 129, 0.6)',
                            borderWidth: 1,
                            borderRadius: 6,
                            yAxisID: 'yKelas',
                            order: 3
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } }
                    },
                    scales: {
                        yPct: {
                            type: 'linear',
                            position: 'left',
                            min: 0,
                            max: 110,
                            ticks: { callback: function (v) { return v + '%'; } },
                            title: { display: true, text: '% Kehadiran', font: { size: 11, weight: 'bold' } }
                        },
                        yKelas: {
                            type: 'linear',
                            position: 'right',
                            beginAtZero: true,
                            grid: { drawOnChartArea: false },
                            title: { display: true, text: 'Realisasi Kelas', font: { size: 11, weight: 'bold' } }
                        }
                    }
                }
            });
        }

        // 2. Grafik Perkembangan Klaster Kinerja Guru per Bulan
        const c2 = document.getElementById('krBerandaGuruKlasterChart');
        if (c2) {
            if (window._krEwsChartMap['krBerandaGuruKlasterChart']) {
                try { window._krEwsChartMap['krBerandaGuruKlasterChart'].destroy(); } catch (e) {}
            }
            window._krEwsChartMap['krBerandaGuruKlasterChart'] = new Chart(c2, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [
                        { label: 'Teladan (≥85%)', data: rows.map(function (r) { return Number(r.teladan || 0); }), backgroundColor: '#10b981', borderRadius: 3 },
                        { label: 'Monitoring (65–84%)', data: rows.map(function (r) { return Number(r.monitoring || 0); }), backgroundColor: '#38bdf8', borderRadius: 3 },
                        { label: 'Risiko (45–64%)', data: rows.map(function (r) { return Number(r.risiko || 0); }), backgroundColor: '#f59e0b', borderRadius: 3 },
                        { label: 'Prioritas (<45%)', data: rows.map(function (r) { return Number(r.prioritas || 0); }), backgroundColor: '#ef4444', borderRadius: 3 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom', labels: { boxWidth: 11, font: { size: 11 } } }
                    },
                    scales: {
                        x: { stacked: true },
                        y: { stacked: true, beginAtZero: true, title: { display: true, text: 'Jumlah Guru', font: { size: 11, weight: 'bold' } } }
                    }
                }
            });
        }
    };

    window.printKrBerandaCharts = function () {
        const esc = function (s) {
            return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        };
        const getImg = function (id) {
            const c = document.getElementById(id);
            if (!c || typeof c.toDataURL !== 'function') return '';
            try { return c.toDataURL('image/png'); } catch (e) { return ''; }
        };

        const imgEws         = getImg('krBerandaEwsChart');
        const imgGuruTren    = getImg('krBerandaGuruTrenChart');
        const imgGuruKlaster = getImg('krBerandaGuruKlasterChart');
        const imgAbsenRajin  = getImg('krChartAbsenRajin');

        let meta = {};
        const metaEl = document.getElementById('krBerandaPrintMeta');
        if (metaEl) {
            try { meta = JSON.parse(metaEl.textContent || '{}'); } catch (e) {}
        }
        let ewsRows = [];
        const ewsEl = document.getElementById('krBerandaEwsPayload');
        if (ewsEl) {
            try { ewsRows = JSON.parse(ewsEl.textContent || '[]'); } catch (e) {}
        }

        const lastEws = ewsRows.length > 0 ? ewsRows[ewsRows.length - 1] : null;
        const ewsSummary = lastEws
            ? ('Minggu Ini (' + esc(lastEws.label) + '): Risiko Tinggi <strong>' + Number(lastEws.risiko_tinggi || 0) + '</strong> siswa &bull; Waspada <strong>' + Number(lastEws.risiko_sedang || 0) + '</strong> siswa &bull; Anomali Statistik <strong>' + Number(lastEws.anomali_count || 0) + '</strong> siswa.')
            : 'Data tren 8 minggu terakhir.';

        const top5 = Array.isArray(meta.top5_kelas) ? meta.top5_kelas : [];
        const top5Html = top5.length > 0
            ? ('<div style="margin-top:5px;font-size:8.6pt;"><strong>Top 5 Kelas Paling Rajin (' + esc(meta.abs_label || '') + '):</strong> ' +
                top5.map(function (k, i) { return (i + 1) + '. ' + esc(k.nama_kelas) + ' (' + k.jml_hari + ' hr)'; }).join(' &bull; ') + '</div>')
            : '';

        const sig = meta.signatories || {};
        const win = window.open('', '_blank', 'width=940,height=820');
        if (!win) { alert('Izinkan popup browser untuk mencetak laporan.'); return; }

        win.document.write(
            '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">' +
            '<title>Laporan Resume Grafik Beranda Kurikulum</title>' +
            '<style>' +
            '@page { size: 215mm 330mm; margin: 9mm 12mm; }' +
            'body { font-family: "Times New Roman", serif; color:#000; margin:0; padding:8px; background:#fff; font-size:9.5pt; -webkit-print-color-adjust:exact; print-color-adjust:exact; }' +
            '.kop { text-align:center; border-bottom:3px double #000; padding-bottom:5px; margin-bottom:8px; }' +
            '.kop h3 { margin:0; font-size:13.5pt; text-transform:uppercase; }' +
            '.kop p { margin:2px 0 0; font-size:8.8pt; }' +
            '.judul { text-align:center; margin-bottom:8px; }' +
            '.judul h4 { margin:0; font-size:11pt; text-decoration:underline; text-transform:uppercase; }' +
            '.sec-title { font-weight:bold; font-size:9.8pt; margin:7px 0 4px; border-left:4px solid #065f46; padding-left:7px; }' +
            '.box { border:1px solid #000; padding:6px 8px; margin-bottom:7px; background:#fff; page-break-inside:avoid; }' +
            '.sub { font-size:8.6pt; color:#1e293b; margin-bottom:4px; }' +
            '.chart-img { width:100%; height:auto; max-height:175px; object-fit:contain; display:block; margin:0 auto; }' +
            '.grid-2 { display:grid; grid-template-columns:1.25fr 1fr; gap:8px; }' +
            '.sub-card { border:1px solid #cbd5e1; padding:5px; text-align:center; }' +
            '.sub-card img { width:100%; height:auto; max-height:165px; object-fit:contain; }' +
            '.ttd { width:100%; margin-top:10px; font-size:9.8pt; page-break-inside:avoid; }' +
            '.ttd td { width:50%; text-align:center; vertical-align:top; }' +
            '.ttd-sp { height:44px; }' +
            '</style></head><body>' +
            '<div class="kop"><h3>SMK NEGERI 1 CIKAMPEK</h3><p>Bidang Kurikulum &mdash; Laporan Resume Grafik Monitoring Akademik &amp; Kedisiplinan</p></div>' +
            '<div class="judul"><h4>RESUME GRAFIK BERANDA KURIKULUM (TA ' + esc(meta.ta_guru || '') + ')</h4></div>' +

            '<div class="sec-title">1. Grafik Analisa Absensi Murid Mingguan</div>' +
            '<div class="box">' +
            '<div class="sub">' + ewsSummary + '</div>' +
            (imgEws ? '<img class="chart-img" src="' + imgEws + '" alt="Grafik Analisa Absensi Murid Mingguan">' : '<div class="sub">Grafik belum tersedia.</div>') +
            '</div>' +

            '<div class="sec-title">2. Grafik Resume Analisa Kinerja Guru (TA ' + esc(meta.ta_guru || '') + ')</div>' +
            '<div class="box">' +
            '<div class="sub">Capaian Agregat TA: <strong>' + Number(meta.avg_agregat || 0).toFixed(1) + '%</strong> &bull; Arah Tren Bulanan: <strong>' + esc(meta.trend_label || '-') + '</strong></div>' +
            '<div class="grid-2">' +
            '<div class="sub-card"><div style="font-size:8.2pt;font-weight:bold;margin-bottom:3px;">Perkembangan % Kehadiran &amp; Realisasi Kelas per Bulan</div>' +
            (imgGuruTren ? '<img src="' + imgGuruTren + '">' : '') + '</div>' +
            '<div class="sub-card"><div style="font-size:8.2pt;font-weight:bold;margin-bottom:3px;">Perkembangan Klaster Kinerja Guru per Bulan</div>' +
            (imgGuruKlaster ? '<img src="' + imgGuruKlaster + '">' : '') + '</div>' +
            '</div></div>' +

            '<div class="sec-title">3. Grafik Kelas Paling Rajin Kirim Absen (' + esc(meta.abs_label || '') + ')</div>' +
            '<div class="box">' +
            (imgAbsenRajin ? '<img class="chart-img" style="max-height:190px;" src="' + imgAbsenRajin + '" alt="Grafik Kelas Paling Rajin Kirim Absen">' : '<div class="sub">Grafik belum tersedia.</div>') +
            top5Html +
            '</div>' +

            '<table class="ttd"><tr>' +
            '<td>Mengetahui,<br>Kepala SMK Negeri 1 Cikampek<div class="ttd-sp"></div><strong><u>' + esc(sig.kepsek_nama || '........................................') + '</u></strong>' +
            (sig.kepsek_nip ? '<br><span style="font-size:8.8pt;">NIP. ' + esc(sig.kepsek_nip) + '</span>' : '') + '</td>' +
            '<td>Cikampek, ' + esc(meta.tanggal_cetak || '') + '<br>Wakasek Bidang Kurikulum<div class="ttd-sp"></div><strong><u>' + esc(sig.pelapor_nama || '........................................') + '</u></strong>' +
            (sig.pelapor_nip ? '<br><span style="font-size:8.8pt;">NIP. ' + esc(sig.pelapor_nip) + '</span>' : '') + '</td>' +
            '</tr></table>' +
            '<script>window.onload = function(){ window.print(); };<\/script>' +
            '</body></html>'
        );
        win.document.close();
    };

    function bindDynamicTabWidgets(tabName, container) {
        // Re-bind Beranda chart & live filter
        if (tabName === 'beranda') {
            if (typeof window.initKrEwsWeeklyChart === 'function') window.initKrEwsWeeklyChart('krBerandaEwsChart', 'krBerandaEwsPayload');
            if (typeof window.initKrBerandaGuruCharts === 'function') window.initKrBerandaGuruCharts();
            if (typeof window.initBerandaAbsenChart === 'function') window.initBerandaAbsenChart();
            if (typeof window.initBerandaTerbaikFilter === 'function') window.initBerandaTerbaikFilter();
        }
        if (tabName === 'ews') {
            if (typeof window.initKrEwsWeeklyChart === 'function') window.initKrEwsWeeklyChart('krEwsWeeklyChart', 'krEwsWeeklyPayload');
        }

        // Re-bind Mapel per Tingkat (+ Tambah, geser urutan, hapus, cari grup)
        if (tabName === 'mapel_tingkat' && typeof window.initKrMapelTingkat === 'function') {
            window.initKrMapelTingkat();
        }

        // Re-bind Pengampu filter & Data Pelajaran mapping highlight
        if (tabName === 'pengampu') {
            if (typeof window.initPengampuDataPelajaran === 'function') window.initPengampuDataPelajaran();
            const inpS = container.querySelector('#searchPengampu');
            const selK = container.querySelector('#filterKelasPengampu');
            if (inpS || selK) {
                const applyP = function () {
                    const q = (inpS ? inpS.value : '').trim().toLowerCase();
                    const k = selK ? selK.value : '';
                    container.querySelectorAll('#tblPengampu tbody tr[data-kelas]').forEach(function (tr) {
                        const ok = (!q || (tr.textContent || '').toLowerCase().includes(q)) && (!k || tr.dataset.kelas === k);
                        tr.classList.toggle('d-none', !ok);
                    });
                };
                if (inpS) inpS.addEventListener('input', applyP);
                if (selK) selK.addEventListener('change', applyP);
            }
        }

        // Re-bind Monitoring Nilai live filter
        if (tabName === 'eval_monitoring') {
            const monQ = container.querySelector('#monSearchInput');
            const monS = container.querySelector('#monStatusFilter');
            if (monQ || monS) {
                const applyM = function () {
                    const q = (monQ ? monQ.value : '').trim().toLowerCase();
                    const st = monS ? monS.value : '';
                    let vis = 0;
                    container.querySelectorAll('#tblMonitoringNilai tbody tr[data-status]').forEach(function (tr) {
                        const ok = (!q || (tr.textContent || '').toLowerCase().includes(q)) && (!st || tr.dataset.status === st);
                        tr.classList.toggle('d-none', !ok);
                        if (ok) vis++;
                    });
                    const emp = container.querySelector('#monEmptyRow');
                    if (emp) emp.classList.toggle('d-none', vis > 0);
                };
                if (monQ) monQ.addEventListener('input', applyM);
                if (monS) monS.addEventListener('change', applyM);
            }
        }

        // Re-bind Data Siswa AJAX loader
        if (tabName === 'data_siswa' && typeof window.initKrDataSiswa === 'function') {
            window.initKrDataSiswa();
        }

        // Re-bind Kunci Nilai Walas checklist
        if (tabName === 'eval_kunci_walas' && typeof window.initKunciWalasFilter === 'function') {
            window.initKunciWalasFilter();
        }

        // Re-bind Kunci Nilai Guru checklist
        if (tabName === 'eval_kunci_guru' && typeof window.initKunciGuruFilter === 'function') {
            window.initKunciGuruFilter();
        }
    }

    window.loadKrTab = function (tabName, forceRefresh) {
        const pane = document.getElementById('tab-' + tabName);
        if (!pane) return;
        if (!forceRefresh && pane.dataset.loaded === '1') {
            if (tabName === 'beranda') {
                if (typeof window.initKrEwsWeeklyChart === 'function') window.initKrEwsWeeklyChart('krBerandaEwsChart', 'krBerandaEwsPayload');
                if (typeof window.initKrBerandaGuruCharts === 'function') window.initKrBerandaGuruCharts();
                if (typeof window.initBerandaAbsenChart === 'function') window.initBerandaAbsenChart();
            }
            if (tabName === 'ews' && typeof window.initKrEwsWeeklyChart === 'function') {
                window.initKrEwsWeeklyChart('krEwsWeeklyChart', 'krEwsWeeklyPayload');
            }
            return;
        }

        if (activeAbort) {
            try { activeAbort.abort(); } catch (e) {}
        }
        activeAbort = new AbortController();

        pane.innerHTML =
            '<div class="kr-spa-loading">' +
                '<div class="spinner-border text-success mb-3" role="status"></div>' +
                '<div class="fw-semibold text-dark">Memuat modul ' + tabName.replace(/_/g, ' ') + '...</div>' +
                '<div class="small mt-1">Mengambil data terbaru dari server E-Poin</div>' +
            '</div>';

        const curUrl = new URL(window.location.href);
        curUrl.searchParams.set('tab', tabName);
        const ajaxUrl = 'ajax_kurikulum.php?' + curUrl.searchParams.toString();

        fetch(ajaxUrl, { signal: activeAbort.signal })
            .then(function (r) {
                if (r.status === 401) {
                    window.location.href = '../../login.php';
                    return null;
                }
                return r.json();
            })
            .then(function (res) {
                if (!res) return;
                if (res.status !== 'success') {
                    pane.innerHTML = '<div class="alert alert-danger rounded-4"><i class="bi bi-exclamation-triangle-fill me-2"></i>' + (res.message || 'Gagal memuat modul.') + '</div>';
                    return;
                }
                if (res.meta) {
                    window.KR_SPA_CONFIG = Object.assign(window.KR_SPA_CONFIG || {}, {
                        tahunAktif: res.meta.tahun_aktif || (window.KR_SPA_CONFIG && window.KR_SPA_CONFIG.tahunAktif) || '',
                        selectedRpYear: res.meta.selected_rp_year || (window.KR_SPA_CONFIG && window.KR_SPA_CONFIG.selectedRpYear) || '',
                    });
                    if (res.meta.br_abs_top_chart) window.KR_SPA_CONFIG.brAbsTopChart = res.meta.br_abs_top_chart;
                    if (res.meta.mtj_mapel_to_kelas) window.KR_SPA_CONFIG.mtjMapelToKelas = res.meta.mtj_mapel_to_kelas;
                }
                pane.innerHTML = res.html || '';
                pane.dataset.loaded = '1';
                runInlineScripts(pane);
                bindDynamicTabWidgets(tabName, pane);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                pane.innerHTML = '<div class="alert alert-danger rounded-4"><i class="bi bi-wifi-off me-2"></i>Gagal terhubung ke server. <button type="button" class="btn btn-sm btn-outline-danger ms-2 rounded-pill" onclick="window.loadKrTab(\'' + tabName + '\', true)">Coba Lagi</button></div>';
            });
    };

    // Hook ke onPickKrMenu agar setiap klik tab langsung lazy-load modulnya
    const origOnPick = window.onPickKrMenu;
    window.onPickKrMenu = function (btn) {
        if (typeof origOnPick === 'function') origOnPick(btn);
        if (btn && btn.dataset && btn.dataset.tab) {
            window.loadKrTab(btn.dataset.tab, false);
        }
    };

    // Jalankan initializer untuk tab yang sudah ter-render SSR saat halaman pertama dibuka
    if (typeof window.initKrEwsWeeklyChart === 'function') {
        window.initKrEwsWeeklyChart('krBerandaEwsChart', 'krBerandaEwsPayload');
        window.initKrEwsWeeklyChart('krEwsWeeklyChart', 'krEwsWeeklyPayload');
    }
    if (typeof window.initKrBerandaGuruCharts === 'function') {
        window.initKrBerandaGuruCharts();
    }
    if (typeof window.initKrMapelTingkat === 'function') window.initKrMapelTingkat();
    if (typeof window.initPengampuDataPelajaran === 'function') window.initPengampuDataPelajaran();
    if (typeof window.initBerandaAbsenChart === 'function') window.initBerandaAbsenChart();
    if (typeof window.initBerandaTerbaikFilter === 'function') window.initBerandaTerbaikFilter();
    if (typeof window.initKunciWalasFilter === 'function') window.initKunciWalasFilter();
    if (typeof window.initKunciGuruFilter === 'function') window.initKunciGuruFilter();
    if (typeof window.initKrDataSiswa === 'function') window.initKrDataSiswa();

    const btnRefresh = document.getElementById('btnKrRefreshTab');
    if (btnRefresh) {
        btnRefresh.addEventListener('click', function () {
            const actBtn = document.querySelector('.kr-sb-link.active[data-tab]');
            if (actBtn && actBtn.dataset.tab) {
                window.loadKrTab(actBtn.dataset.tab, true);
            }
        });
    }
})();