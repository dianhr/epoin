/**
 * SPA Controller — Aplikasi Pra-ARKAS & Mapping Mata Anggaran
 */
(function () {
    let STATE = null;
    let activeTahunId = 0;
    let activeSplitId = 0;
    const BULAN = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }
    function rp(n) {
        return 'Rp ' + Math.round(Number(n || 0)).toLocaleString('id-ID');
    }
    function toast(msg, ok) {
        const box = document.getElementById('paToastBox');
        if (!box) { alert(msg); return; }
        const el = document.createElement('div');
        el.className = 'alert alert-' + (ok ? 'success' : 'danger') + ' shadow-sm py-2 px-3 mb-2 rounded-3 small fw-semibold';
        el.textContent = msg;
        box.appendChild(el);
        setTimeout(() => el.remove(), 3800);
    }

    function statusMeta(st) {
        const map = {
            draft: ['Draft', 'secondary'],
            menunggu_mapping: ['Menunggu Mapping', 'warning'],
            perlu_revisi: ['Perlu Revisi', 'danger'],
            menunggu_persetujuan: ['Menunggu Persetujuan', 'info'],
            siap_input_arkas: ['Siap Input ARKAS', 'success'],
            ditunda: ['Ditunda', 'dark']
        };
        return map[st] || [st, 'secondary'];
    }

    window.switchPaTab = function (tab) {
        document.querySelectorAll('#paMainTabs .nav-link').forEach(b => b.classList.toggle('active', b.getAttribute('data-pa-tab') === tab));
        document.querySelectorAll('.pa-pane').forEach(p => p.classList.toggle('d-none', p.id !== 'paPane_' + tab));
    };

    window.loadPraBootstrap = function (tahunId) {
        const q = tahunId ? ('&tahun_id=' + encodeURIComponent(tahunId)) : '';
        fetch('api.php?action=bootstrap' + q + '&_=' + Date.now(), { credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (!res || !res.ok) { toast((res && res.message) || 'Gagal memuat data.', false); return; }
                STATE = res;
                activeTahunId = Number(res.tahun.id || 0);

                // Tahun dropdown
                const selT = document.getElementById('paTahunSelect');
                if (selT) {
                    selT.innerHTML = (res.tahun_list || []).map(t =>
                        `<option value="${t.id}" ${Number(t.id) === activeTahunId ? 'selected' : ''}>TA ${t.tahun}${Number(t.status_aktif) === 1 ? ' (Aktif)' : ''}</option>`
                    ).join('');
                }

                // Prefill master tahun form
                if (document.getElementById('mt_tahun')) {
                    document.getElementById('mt_tahun').value = res.tahun.tahun || '';
                    document.getElementById('mt_bosp').value = res.tahun.pagu_bosp_reguler || 0;
                    document.getElementById('mt_bopd').value = res.tahun.pagu_bopd || 0;
                    document.getElementById('mt_lain').value = res.tahun.pagu_lainnya || 0;
                }

                renderRingkasan();
                renderUsulanList();
                renderSplitQueue();
                renderMasterTables();

                if (activeSplitId > 0) {
                    loadSplitDetail(activeSplitId);
                }
            })
            .catch(() => toast('Kesalahan jaringan saat memuat Pra-ARKAS.', false));
    };

    function renderRingkasan() {
        const miniEl = document.getElementById('paBidangMiniKpi');
        if (miniEl && STATE.bidang_summary) {
            const bs = STATE.bidang_summary;
            miniEl.innerHTML = `
                <div class="col-6 col-md-4"><div class="pa-kpi" style="border-top:3px solid #0f766e;">
                    <div class="small text-muted fw-semibold">Total Usulan ${esc(bs.bidang)}</div>
                    <div class="fs-5 fw-bold text-success mt-1">${rp(bs.total_biaya)}</div>
                    <div class="small text-muted">${bs.jml_usulan} kartu rencana</div>
                </div></div>
                <div class="col-6 col-md-4"><div class="pa-kpi" style="border-top:3px solid ${bs.perlu_revisi > 0 ? '#dc2626' : '#d97706'};">
                    <div class="small text-muted fw-semibold">Perlu Revisi Operator</div>
                    <div class="fs-5 fw-bold ${bs.perlu_revisi > 0 ? 'text-danger' : 'text-dark'} mt-1">${bs.perlu_revisi}</div>
                    <div class="small text-muted">Cek catatan operator bila ada</div>
                </div></div>
                <div class="col-12 col-md-4"><div class="pa-kpi" style="border-top:3px solid #16a34a;">
                    <div class="small text-muted fw-semibold">Disetujui / Siap ARKAS</div>
                    <div class="fs-5 fw-bold text-success mt-1">${bs.siap_arkas}</div>
                    <div class="small text-muted">Usulan terkunci final</div>
                </div></div>
            `;
        }
        if (!STATE.summary) return;
        const s = STATE.summary || {};
        const overBox = document.getElementById('paOverBudgetAlert');
        if (overBox) {
            const warns = [];
            if (s.over_bosp) warns.push('Total usulan BOSP Reguler (' + rp(s.total_bosp) + ') melebihi Pagu BOSP (' + rp(s.pagu_bosp) + ')!');
            if (s.over_bopd) warns.push('Total usulan BOPD (' + rp(s.total_bopd) + ') melebihi Pagu BOPD (' + rp(s.pagu_bopd) + ')!');
            if (s.sisa_pagu < 0) warns.push('Total usulan melebihi total pagu sekolah sebesar ' + rp(Math.abs(s.sisa_pagu)) + '!');
            overBox.classList.toggle('d-none', warns.length === 0);
            overBox.innerHTML = '<i class="bi bi-exclamation-octagon-fill me-2"></i>' + warns.join(' &bull; ');
        }

        const kpiRow = document.getElementById('paKpiRow');
        if (kpiRow) {
            const pctSerap = s.pagu_total > 0 ? Math.min(100, Math.round((s.total_usulan / s.pagu_total) * 100)) : 0;
            kpiRow.innerHTML = `
                <div class="col-6 col-lg-3"><div class="pa-kpi" style="border-top:3px solid #0284c7;">
                    <div class="d-flex justify-content-between align-items-center gap-1">
                        <div class="small text-muted fw-semibold">Total Pagu TA ${STATE.tahun.tahun}</div>
                        ${STATE.access && STATE.access.can_set_pagu ? `<button type="button" class="btn btn-sm btn-outline-primary rounded-pill py-0 px-2" style="font-size:0.72rem;" onclick="switchPaTab('master')"><i class="bi bi-sliders me-1"></i>Atur Pagu</button>` : ''}
                    </div>
                    <div class="fs-5 fw-bold text-primary mt-1">${rp(s.pagu_total)}</div>
                    <div class="small text-muted">BOSP: ${rp(s.pagu_bosp)}</div>
                </div></div>
                <div class="col-6 col-lg-3"><div class="pa-kpi" style="border-top:3px solid #d97706;">
                    <div class="small text-muted fw-semibold">Total Usulan Masuk (${pctSerap}%)</div>
                    <div class="fs-5 fw-bold text-warning mt-1">${rp(s.total_usulan)}</div>
                    <div class="small text-muted">${(STATE.usulan || []).length} kartu rencana</div>
                </div></div>
                <div class="col-6 col-lg-3"><div class="pa-kpi" style="border-top:3px solid #16a34a;">
                    <div class="small text-muted fw-semibold">Siap Input ARKAS (Final)</div>
                    <div class="fs-5 fw-bold text-success mt-1">${rp(s.total_final)}</div>
                    <div class="small text-muted">Terkunci &amp; siap ekspor</div>
                </div></div>
                <div class="col-6 col-lg-3"><div class="pa-kpi" style="border-top:3px solid ${s.sisa_pagu < 0 ? '#dc2626' : '#0f766e'};">
                    <div class="small text-muted fw-semibold">Sisa Pagu Anggaran</div>
                    <div class="fs-5 fw-bold ${s.sisa_pagu < 0 ? 'text-danger' : 'text-dark'} mt-1">${rp(s.sisa_pagu)}</div>
                    <div class="small text-muted">${s.sisa_pagu < 0 ? 'Melebihi pagu!' : 'Masih tersedia'}</div>
                </div></div>
            `;
        }

        const tbB = document.querySelector('#paTblBidang tbody');
        if (tbB) {
            const list = s.per_bidang || [];
            tbB.innerHTML = list.length ? list.map(b => `
                <tr>
                    <td class="fw-bold">${esc(b.bidang)}</td>
                    <td class="text-center">${b.jml_kegiatan}</td>
                    <td class="text-end fw-semibold">${rp(b.total_usulan)}</td>
                    <td class="text-end text-success fw-bold">${rp(b.total_final)}</td>
                </tr>
            `).join('') : '<tr><td colspan="4" class="text-center text-muted py-4">Belum ada usulan bidang.</td></tr>';
        }

        const tbBl = document.querySelector('#paTblBulan tbody');
        if (tbBl) {
            tbBl.innerHTML = (s.per_bulan || []).map(m => `
                <tr>
                    <td class="fw-semibold">${esc(m.nama)}</td>
                    <td class="text-end">${m.bosp > 0 ? rp(m.bosp) : '-'}</td>
                    <td class="text-end">${m.bopd > 0 ? rp(m.bopd) : '-'}</td>
                    <td class="text-end">${m.lainnya > 0 ? rp(m.lainnya) : '-'}</td>
                    <td class="text-end fw-bold ${m.total > 0 ? 'text-primary' : 'text-muted'}">${m.total > 0 ? rp(m.total) : '-'}</td>
                </tr>
            `).join('');
        }
    }

    window.renderUsulanList = function () {
        const grid = document.getElementById('paUsulanGrid');
        if (!grid || !STATE) return;
        const fSt = (document.getElementById('paFilterStatus')?.value || '').trim();
        const q = (document.getElementById('paCariUsulan')?.value || '').trim().toLowerCase();

        const rows = (STATE.usulan || []).filter(u => {
            if (fSt && u.status !== fSt) return false;
            if (q && (u.judul_kegiatan + ' ' + u.bidang + ' ' + (u.akar_masalah_pbd || '')).toLowerCase().indexOf(q) === -1) return false;
            return true;
        });

        if (!rows.length) {
            grid.innerHTML = '<div class="text-center text-muted py-5 small">Belum ada kartu rencana usulan yang cocok. Klik <strong>Buat Kartu Rencana</strong> untuk menambah.</div>';
            return;
        }

        grid.innerHTML = '<div class="row g-3">' + rows.map(u => {
            const sm = statusMeta(u.status);
            const pctMap = u.jml_item > 0 ? Math.round((u.jml_mapped / u.jml_item) * 100) : 0;
            const canEdit = (u.status !== 'siap_input_arkas' || STATE.access.is_operator);
            return `
                <div class="col-12 col-md-6">
                    <div class="border rounded-4 p-3 h-100 d-flex flex-column bg-white shadow-sm">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div class="d-flex flex-wrap gap-1">
                                <span class="badge bg-primary-subtle text-primary">${esc(u.bidang)}</span>
                                <span class="badge bg-light text-dark border">${esc(u.jenis_kebutuhan)}</span>
                            </div>
                            <span class="badge rounded-pill text-bg-${sm[1]} flex-shrink-0">${sm[0]}</span>
                        </div>
                        <div class="fw-bold text-dark mt-1">${esc(u.judul_kegiatan)}</div>
                        ${u.akar_masalah_pbd ? `<div class="small text-muted"><i class="bi bi-link-45deg"></i>PBD: ${esc(u.akar_masalah_pbd)}</div>` : ''}
                        <div class="small text-muted mt-1">Target Bulan: <strong>${esc(u.target_bulan || '-')}</strong></div>
                        ${u.catatan_operator ? `<div class="alert alert-warning py-1 px-2 small my-2 mb-0"><strong>Catatan Operator:</strong> ${esc(u.catatan_operator)}</div>` : ''}
                        <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center small">
                            <span>Mapping: <strong>${u.jml_mapped}/${u.jml_item} item</strong> (${pctMap}%)</span>
                            <span class="fw-bold text-success fs-6">${rp(u.total_biaya)}</span>
                        </div>
                        <div class="progress rounded-pill my-1" style="height:5px;"><div class="progress-bar bg-success" style="width:${pctMap}%"></div></div>
                        <div class="d-flex flex-wrap gap-2 mt-2 pt-1">
                            ${(STATE.access.is_operator || STATE.access.is_approver) ? `<button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" onclick="openInSplitView(${u.id})"><i class="bi bi-diagram-3 me-1"></i>Mapping / Tinjau</button>` : ''}
                            ${canEdit ? `<button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="openEditUsulan(${u.id})"><i class="bi bi-pencil me-1"></i>Edit</button>` : ''}
                            ${canEdit ? `<button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2 ms-auto" onclick="deletePraUsulan(${u.id})"><i class="bi bi-trash"></i></button>` : ''}
                        </div>
                    </div>
                </div>
            `;
        }).join('') + '</div>';
    };

    // ===== FORM KARTU RENCANA USULAN =====
    window.addUsulanItemRow = function (item) {
        const tb = document.getElementById('pu_items_tbody');
        if (!tb) return;
        const d = item || { nama_item: '', spesifikasi: '', volume: 1, satuan: 'Unit', harga_satuan: 0, bulan_target: 1, sumber_dana: 'BOSP Reguler' };
        const blnOpts = BULAN.slice(1).map((nm, idx) => `<option value="${idx + 1}" ${Number(d.bulan_target) === (idx + 1) ? 'selected' : ''}>${nm}</option>`).join('');
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><input type="text" class="form-control form-control-sm ui-nama" value="${esc(d.nama_item)}" placeholder="Nama barang/jasa" required></td>
            <td><input type="text" class="form-control form-control-sm ui-spek" value="${esc(d.spesifikasi || '')}" placeholder="Spek singkat"></td>
            <td><input type="number" class="form-control form-control-sm ui-vol text-center" value="${d.volume || 1}" step="0.01" min="0.01" oninput="recalcUsulanTotal()"></td>
            <td><input type="text" class="form-control form-control-sm ui-sat" value="${esc(d.satuan || 'Unit')}"></td>
            <td><input type="number" class="form-control form-control-sm ui-hrg text-end" value="${d.harga_satuan || 0}" min="0" oninput="recalcUsulanTotal()"></td>
            <td><select class="form-select form-select-sm ui-bln">${blnOpts}</select></td>
            <td><select class="form-select form-select-sm ui-sd"><option ${d.sumber_dana==='BOSP Reguler'?'selected':''}>BOSP Reguler</option><option ${d.sumber_dana==='BOPD'?'selected':''}>BOPD</option><option ${d.sumber_dana==='Lainnya'?'selected':''}>Lainnya</option></select></td>
            <td class="text-end fw-bold ui-sub">Rp 0</td>
            <td><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="this.closest('tr').remove(); recalcUsulanTotal();">&times;</button></td>
        `;
        tb.appendChild(tr);
        recalcUsulanTotal();
    };

    window.recalcUsulanTotal = function () {
        let grand = 0;
        document.querySelectorAll('#pu_items_tbody tr').forEach(tr => {
            const v = parseFloat(tr.querySelector('.ui-vol')?.value || '0') || 0;
            const h = parseFloat(tr.querySelector('.ui-hrg')?.value || '0') || 0;
            const sub = v * h;
            grand += sub;
            const el = tr.querySelector('.ui-sub');
            if (el) el.textContent = rp(sub);
        });
        const gEl = document.getElementById('pu_grand_total');
        if (gEl) gEl.textContent = rp(grand);
    };

    window.openFormUsulan = function () {
        document.getElementById('pu_title').innerHTML = '<i class="bi bi-card-checklist me-2"></i>Buat Kartu Rencana Usulan';
        document.getElementById('pu_id').value = '0';
        document.getElementById('pu_judul').value = '';
        document.getElementById('pu_pbd').value = '';
        document.getElementById('pu_items_tbody').innerHTML = '';
        addUsulanItemRow();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('paModalUsulan')).show();
    };

    window.openEditUsulan = function (id) {
        fetch('api.php?action=get_usulan_detail&id=' + encodeURIComponent(id), { credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (!res || !res.ok) return;
                const h = res.header;
                document.getElementById('pu_title').innerHTML = '<i class="bi bi-pencil me-2"></i>Edit Kartu Rencana Usulan';
                document.getElementById('pu_id').value = h.id;
                document.getElementById('pu_bidang').value = h.bidang;
                document.getElementById('pu_judul').value = h.judul_kegiatan;
                document.getElementById('pu_jenis').value = h.jenis_kebutuhan;
                document.getElementById('pu_pbd').value = h.akar_masalah_pbd || '';
                document.getElementById('pu_items_tbody').innerHTML = '';
                (res.items || []).forEach(it => addUsulanItemRow(it));
                if (!(res.items || []).length) addUsulanItemRow();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('paModalUsulan')).show();
            });
    };

    window.submitPraUsulan = function (ev, statusOverride) {
        if (ev) ev.preventDefault();
        const items = [];
        document.querySelectorAll('#pu_items_tbody tr').forEach(tr => {
            const nm = (tr.querySelector('.ui-nama')?.value || '').trim();
            if (!nm) return;
            items.push({
                nama_item: nm,
                spesifikasi: (tr.querySelector('.ui-spek')?.value || '').trim(),
                volume: parseFloat(tr.querySelector('.ui-vol')?.value || '1') || 1,
                satuan: (tr.querySelector('.ui-sat')?.value || 'Unit').trim(),
                harga_satuan: parseInt(tr.querySelector('.ui-hrg')?.value || '0', 10) || 0,
                bulan_target: parseInt(tr.querySelector('.ui-bln')?.value || '1', 10) || 1,
                sumber_dana: (tr.querySelector('.ui-sd')?.value || 'BOSP Reguler').trim()
            });
        });
        const payload = {
            id: parseInt(document.getElementById('pu_id').value || '0', 10),
            tahun_id: activeTahunId,
            bidang: document.getElementById('pu_bidang').value,
            judul_kegiatan: document.getElementById('pu_judul').value.trim(),
            jenis_kebutuhan: document.getElementById('pu_jenis').value,
            akar_masalah_pbd: document.getElementById('pu_pbd').value.trim(),
            status: statusOverride || 'menunggu_mapping',
            items: items
        };
        fetch('api.php?action=save_usulan', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
            credentials: 'same-origin'
        })
            .then(r => r.json())
            .then(res => {
                toast((res && res.message) || 'Selesai.', !!(res && res.ok));
                if (res && res.ok) {
                    const m = bootstrap.Modal.getInstance(document.getElementById('paModalUsulan'));
                    if (m) m.hide();
                    loadPraBootstrap(activeTahunId);
                }
            });
        return false;
    };

    window.deletePraUsulan = function (id) {
        if (!confirm('Hapus kartu rencana usulan ini beserta seluruh itemnya?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_usulan');
        fd.append('id', String(id));
        fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                toast(res.message, !!res.ok);
                if (res.ok) {
                    if (activeSplitId === id) activeSplitId = 0;
                    loadPraBootstrap(activeTahunId);
                }
            });
    };

    // ===== MEJA KERJA SPLIT-VIEW OPERATOR =====
    window.openInSplitView = function (id) {
        switchPaTab('mapping');
        loadSplitDetail(id);
    };

    function renderSplitQueue() {
        const qEl = document.getElementById('paSplitQueue');
        if (!qEl || !STATE) return;
        const list = STATE.usulan || [];
        if (!list.length) {
            qEl.innerHTML = '<div class="text-center text-muted py-4 small">Belum ada antrean usulan.</div>';
            return;
        }
        qEl.innerHTML = list.map(u => {
            const sm = statusMeta(u.status);
            return `
                <div class="pa-queue-item ${Number(u.id) === Number(activeSplitId) ? 'active' : ''}" onclick="loadSplitDetail(${u.id})">
                    <div class="d-flex justify-content-between align-items-center gap-1 mb-1">
                        <span class="badge bg-primary-subtle text-primary">${esc(u.bidang)}</span>
                        <span class="badge rounded-pill text-bg-${sm[1]}" style="font-size:0.68rem;">${sm[0]}</span>
                    </div>
                    <div class="fw-bold small text-dark">${esc(u.judul_kegiatan)}</div>
                    <div class="d-flex justify-content-between small text-muted mt-1">
                        <span>${u.jml_mapped}/${u.jml_item} terpetakan</span>
                        <strong class="text-success">${rp(u.total_biaya)}</strong>
                    </div>
                </div>
            `;
        }).join('');
    }

    window.loadSplitDetail = function (id) {
        activeSplitId = Number(id);
        renderSplitQueue();
        const det = document.getElementById('paSplitDetail');
        if (!det) return;
        det.innerHTML = '<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm text-success me-2"></div>Memuat rincian usulan &amp; saran kamus mapping...</div>';

        fetch('api.php?action=get_usulan_detail&id=' + encodeURIComponent(id), { credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (!res || !res.ok) { det.innerHTML = '<div class="alert alert-danger">Gagal memuat detail.</div>'; return; }
                const h = res.header;
                const items = res.items || [];
                const sm = statusMeta(h.status);
                const kegOpts = (STATE.ref_kegiatan || []).map(k => `<option value="${k.id}">${esc(k.kode + ' — ' + k.nama_kegiatan)}</option>`).join('');
                const rekOpts = (STATE.ref_rekening || []).map(r => `<option value="${r.id}">[${r.jenis_belanja}] ${esc(r.kode + ' — ' + r.nama_rekening)}</option>`).join('');

                const itemsHtml = items.map(it => {
                    const isMapped = it.status_mapping === 'terpetakan';
                    const sugHtml = (it.suggestions || []).length
                        ? '<div class="mb-2"><div class="small text-primary fw-semibold mb-1"><i class="bi bi-magic me-1"></i>Saran Kamus Mapping:</div><div class="d-flex flex-wrap gap-1">' +
                          it.suggestions.map(sg =>
                              `<button type="button" class="pa-suggest-pill" onclick="applySmartMapping(${it.id}, ${sg.ref_kegiatan_id || 0}, ${sg.ref_rekening_id || 0}, '${esc(sg.sumber_dana || 'BOSP Reguler')}')"><i class="bi bi-lightning-fill"></i>${esc(sg.keg_kode || '')} / ${esc(sg.rek_kode || '')} (${esc(sg.jenis_belanja || '')})</button>`
                          ).join('') + '</div></div>'
                        : '';
                    const blnOpts = BULAN.slice(1).map((nm, idx) => `<option value="${idx + 1}" ${Number(it.bulan_target) === (idx + 1) ? 'selected' : ''}>${nm}</option>`).join('');

                    return `
                        <div class="pa-map-item-card ${isMapped ? 'mapped' : ''} mb-3">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <div class="fw-bold text-dark">${esc(it.nama_item)} ${it.spesifikasi ? `<span class="fw-normal text-muted small">(${esc(it.spesifikasi)})</span>` : ''}</div>
                                    <div class="small text-muted">${it.volume} ${esc(it.satuan)} &times; ${rp(it.harga_satuan)} = <strong class="text-success">${rp(it.volume * it.harga_satuan)}</strong></div>
                                </div>
                                <div class="d-flex align-items-center gap-1">
                                    <span class="badge rounded-pill ${isMapped ? 'text-bg-success' : 'text-bg-warning'}">${isMapped ? 'Terpetakan' : 'Belum'}</span>
                                    ${STATE.access.is_operator ? `<button type="button" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-2 py-0" onclick="openSplitModal(${it.id}, '${esc(it.nama_item)}', ${it.harga_satuan})" title="Pecah jadi 2 mata anggaran"><i class="bi bi-scissors"></i> Split</button>` : ''}
                                </div>
                            </div>
                            ${sugHtml}
                            <form onsubmit="return saveItemMapping(this, event)" class="row g-2 small">
                                <input type="hidden" name="action" value="save_item_mapping">
                                <input type="hidden" name="item_id" value="${it.id}">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold mb-1">Kode Kegiatan (ARKAS)</label>
                                    <select name="ref_kegiatan_id" id="mk_keg_${it.id}" class="form-select form-select-sm" required><option value="">-- Pilih Kegiatan --</option>${kegOpts}</select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold mb-1">Kode Rekening (Barang/Jasa vs Modal)</label>
                                    <select name="ref_rekening_id" id="mk_rek_${it.id}" class="form-select form-select-sm" required><option value="">-- Pilih Rekening --</option>${rekOpts}</select>
                                </div>
                                <div class="col-6 col-md-3"><label class="form-label fw-semibold mb-1">Sumber Dana</label><select name="sumber_dana" id="mk_sd_${it.id}" class="form-select form-select-sm"><option ${it.sumber_dana==='BOSP Reguler'?'selected':''}>BOSP Reguler</option><option ${it.sumber_dana==='BOPD'?'selected':''}>BOPD</option><option ${it.sumber_dana==='Lainnya'?'selected':''}>Lainnya</option></select></div>
                                <div class="col-6 col-md-3"><label class="form-label fw-semibold mb-1">Bulan</label><select name="bulan_target" class="form-select form-select-sm">${blnOpts}</select></div>
                                <div class="col-6 col-md-3"><label class="form-label fw-semibold mb-1">Volume</label><input type="number" name="volume" class="form-control form-control-sm" value="${it.volume}" step="0.01" min="0.01"></div>
                                <div class="col-6 col-md-3"><label class="form-label fw-semibold mb-1">Harga Satuan</label><input type="number" name="harga_satuan" class="form-control form-control-sm" value="${it.harga_satuan}" min="0"></div>
                                <div class="col-md-7">
                                    <div class="form-check mt-1">
                                        <input type="checkbox" class="form-check-input" name="simpan_kamus" value="1" id="mk_km_${it.id}">
                                        <label class="form-check-label text-muted" for="mk_km_${it.id}">Simpan ke Kamus referensi tahun depan</label>
                                    </div>
                                    <input type="hidden" name="kata_kunci_kamus" value="${esc(it.nama_item)}">
                                </div>
                                <div class="col-md-5 text-end">
                                    ${STATE.access.is_operator ? `<button type="submit" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold"><i class="bi bi-check2-circle me-1"></i>Simpan Mapping</button>` : ''}
                                </div>
                            </form>
                        </div>
                    `;
                }).join('');

                det.innerHTML = `
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-3 mb-3 border-bottom">
                        <div>
                            <span class="badge bg-primary-subtle text-primary me-1">${esc(h.bidang)}</span>
                            <span class="badge rounded-pill text-bg-${sm[1]}">${sm[0]}</span>
                            <h5 class="fw-bold text-dark mt-1 mb-0">${esc(h.judul_kegiatan)}</h5>
                            ${h.akar_masalah_pbd ? `<div class="small text-muted">PBD: ${esc(h.akar_masalah_pbd)}</div>` : ''}
                        </div>
                        <div class="d-flex flex-wrap gap-1">
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" onclick="changeStatusUsulan(${h.id}, 'perlu_revisi')"><i class="bi bi-arrow-return-left me-1"></i>Minta Revisi</button>
                            <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold" onclick="changeStatusUsulan(${h.id}, 'siap_input_arkas')"><i class="bi bi-lock-fill me-1"></i>Setujui &amp; Kunci (Siap ARKAS)</button>
                        </div>
                    </div>
                    ${itemsHtml}
                `;

                // Set selected values for keg & rek dropdowns
                items.forEach(it => {
                    if (it.ref_kegiatan_id && document.getElementById('mk_keg_' + it.id)) document.getElementById('mk_keg_' + it.id).value = String(it.ref_kegiatan_id);
                    if (it.ref_rekening_id && document.getElementById('mk_rek_' + it.id)) document.getElementById('mk_rek_' + it.id).value = String(it.ref_rekening_id);
                });
            });
    };

    window.applySmartMapping = function (itemId, kegId, rekId, sd) {
        if (kegId && document.getElementById('mk_keg_' + itemId)) document.getElementById('mk_keg_' + itemId).value = String(kegId);
        if (rekId && document.getElementById('mk_rek_' + itemId)) document.getElementById('mk_rek_' + itemId).value = String(rekId);
        if (sd && document.getElementById('mk_sd_' + itemId)) document.getElementById('mk_sd_' + itemId).value = sd;
        toast('Saran kamus diterapkan! Klik Simpan Mapping untuk mengonfirmasi.', true);
    };

    window.saveItemMapping = function (form, ev) {
        if (ev) ev.preventDefault();
        fetch('api.php', { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                toast(res.message, !!res.ok);
                if (res.ok) loadPraBootstrap(activeTahunId);
            });
        return false;
    };

    window.openSplitModal = function (itemId, origName, origHarga) {
        document.getElementById('sp_item_id').value = itemId;
        document.getElementById('sp_orig_name').textContent = origName;
        document.getElementById('sp_hrg_asal').value = origHarga;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('paModalSplit')).show();
    };

    window.submitSplitItem = function (form, ev) {
        if (ev) ev.preventDefault();
        fetch('api.php', { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                toast(res.message, !!res.ok);
                if (res.ok) {
                    const m = bootstrap.Modal.getInstance(document.getElementById('paModalSplit'));
                    if (m) m.hide();
                    loadPraBootstrap(activeTahunId);
                }
            });
        return false;
    };

    window.changeStatusUsulan = function (id, newStatus) {
        let cat = '';
        if (newStatus === 'perlu_revisi') {
            cat = prompt('Tuliskan catatan revisi untuk tim bidang:');
            if (cat === null) return;
        } else if (!confirm('Setujui & kunci usulan ini menjadi Siap Input ARKAS?')) {
            return;
        }
        const fd = new FormData();
        fd.append('action', 'set_status_usulan');
        fd.append('id', String(id));
        fd.append('status', newStatus);
        fd.append('catatan', cat);
        fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                toast(res.message, !!res.ok);
                if (res.ok) loadPraBootstrap(activeTahunId);
            });
    };

    // ===== MASTER DATA & CSV =====
    function renderMasterTables() {
        const tbK = document.querySelector('#paTblKamus tbody');
        if (tbK) {
            tbK.innerHTML = (STATE.kamus || []).map(k => `
                <tr>
                    <td class="fw-semibold">${esc(k.kata_kunci)}</td>
                    <td><code>${esc(k.keg_kode || '-')}</code> / <code>${esc(k.rek_kode || '-')}</code> <span class="badge bg-light text-dark border">${esc(k.jenis_belanja || '')}</span></td>
                    <td class="text-muted">${esc(k.catatan_aturan || '-')}</td>
                    <td><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="deleteMaster('kamus',${k.id})">&times;</button></td>
                </tr>
            `).join('') || '<tr><td colspan="4" class="text-center text-muted py-3">Kamus masih kosong.</td></tr>';
        }
        const tbRk = document.querySelector('#paTblRefKeg tbody');
        if (tbRk) {
            tbRk.innerHTML = (STATE.ref_kegiatan || []).map((k, idx) => `
                <tr>
                    <td><code>${esc(k.kode)}</code></td>
                    <td>${esc(k.nama_kegiatan)}</td>
                    <td>${esc(k.sumber_dana)}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1 me-1" onclick="openFormRefKeg(${idx})" title="Edit"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="deleteMaster('kegiatan',${k.id})" title="Hapus"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
            `).join('');
        }
        const tbRr = document.querySelector('#paTblRefRek tbody');
        if (tbRr) {
            tbRr.innerHTML = (STATE.ref_rekening || []).map((r, idx) => `
                <tr>
                    <td><code>${esc(r.kode)}</code></td>
                    <td>${esc(r.nama_rekening)}</td>
                    <td><span class="badge ${r.jenis_belanja==='MODAL'?'bg-warning text-dark':'bg-info-subtle text-info-emphasis'}">${r.jenis_belanja}</span></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1 me-1" onclick="openFormRefRek(${idx})" title="Edit"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="deleteMaster('rekening',${r.id})" title="Hapus"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
            `).join('');
        }
    }

    window.openFormRefKeg = function (idx) {
        const d = (typeof idx === 'number' && STATE && STATE.ref_kegiatan) ? STATE.ref_kegiatan[idx] : null;
        document.getElementById('rk_title').textContent = d ? 'Edit Kode Kegiatan ARKAS' : 'Tambah Kode Kegiatan ARKAS';
        document.getElementById('rk_id').value = d ? d.id : 0;
        document.getElementById('rk_kode').value = d ? d.kode : '';
        document.getElementById('rk_nama').value = d ? d.nama_kegiatan : '';
        document.getElementById('rk_sd').value = d ? (d.sumber_dana || 'BOSP Reguler') : 'BOSP Reguler';
        document.getElementById('rk_kat').value = d ? (d.kategori || '') : '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('paModalRefKeg')).show();
    };

    window.openFormRefRek = function (idx) {
        const d = (typeof idx === 'number' && STATE && STATE.ref_rekening) ? STATE.ref_rekening[idx] : null;
        document.getElementById('rr_title').textContent = d ? 'Edit Kode Rekening Belanja' : 'Tambah Kode Rekening Belanja';
        document.getElementById('rr_id').value = d ? d.id : 0;
        document.getElementById('rr_kode').value = d ? d.kode : '';
        document.getElementById('rr_nama').value = d ? d.nama_rekening : '';
        document.getElementById('rr_jenis').value = d ? (d.jenis_belanja || 'BARANG_JASA') : 'BARANG_JASA';
        document.getElementById('rr_sd').value = d ? (d.sumber_dana || 'BOSP Reguler') : 'BOSP Reguler';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('paModalRefRek')).show();
    };

    window.savePraTahun = function (form, ev) {
        if (ev) ev.preventDefault();
        const fd = new FormData(form);
        fd.append('action', 'save_tahun');
        fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => { toast(res.message, !!res.ok); if (res.ok) loadPraBootstrap(0); });
        return false;
    };

    window.saveMasterRef = function (form, ev, actName) {
        if (ev) ev.preventDefault();
        const fd = new FormData(form);
        fd.append('action', actName);
        fd.append('tahun_id', String(activeTahunId));
        fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                toast(res.message, !!res.ok);
                if (res.ok) {
                    const m = bootstrap.Modal.getInstance(form.closest('.modal'));
                    if (m) m.hide();
                    form.reset();
                    loadPraBootstrap(activeTahunId);
                }
            });
        return false;
    };

    window.downloadTemplateRefExcel = function () {
        if (typeof window.XLSX === 'undefined') {
            toast('Library Excel (SheetJS) belum termuat.', false);
            return;
        }
        const target = (document.getElementById('imp_ref_target')?.value || 'kegiatan');
        const wb = window.XLSX.utils.book_new();
        const aoa = (target === 'rekening')
            ? [
                ['kode', 'nama', 'jenis_belanja', 'sumber_dana'],
                ['5.1.02.01.01.0024', 'Belanja Alat Tulis Kantor (ATK)', 'BARANG_JASA', 'BOSP Reguler'],
                ['5.2.02.10.01.0002', 'Belanja Modal Peralatan Personal Computer', 'MODAL', 'BOSP Reguler']
            ]
            : [
                ['kode', 'nama', 'kategori', 'sumber_dana'],
                ['03.01.01', 'Pelaksanaan PPDB / SPMB', 'Standar Proses', 'BOSP Reguler'],
                ['05.08.01', 'Pemeliharaan Sarana & Prasarana', 'Standar Sarpras', 'BOSP Reguler']
            ];
        const ws = window.XLSX.utils.aoa_to_sheet(aoa);
        ws['!cols'] = [{ wch: 22 }, { wch: 42 }, { wch: 18 }, { wch: 16 }];
        window.XLSX.utils.book_append_sheet(wb, ws, target === 'rekening' ? 'Kode Rekening' : 'Kode Kegiatan');
        window.XLSX.writeFile(wb, 'Template_' + (target === 'rekening' ? 'Kode_Rekening' : 'Kode_Kegiatan') + '.xlsx');
    };

    window.importPraExcel = function (form, ev) {
        if (ev) ev.preventDefault();
        if (typeof window.XLSX === 'undefined') {
            toast('Library Excel (SheetJS) belum termuat. Pastikan koneksi internet aktif.', false);
            return false;
        }
        const fileEl = document.getElementById('imp_ref_file');
        const target = (document.getElementById('imp_ref_target')?.value || 'kegiatan');
        const file = (fileEl && fileEl.files && fileEl.files[0]) ? fileEl.files[0] : null;
        if (!file) { toast('Pilih file Excel (.xlsx/.xls) terlebih dahulu.', false); return false; }

        const btn = form.querySelector('button[type="submit"]');
        const oldHtml = btn ? btn.innerHTML : '';
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Membaca Excel...'; }

        const reader = new FileReader();
        reader.onerror = function () {
            toast('Gagal membaca file Excel.', false);
            if (btn) { btn.disabled = false; btn.innerHTML = oldHtml; }
        };
        reader.onload = function (e) {
            try {
                const wb = window.XLSX.read(new Uint8Array(e.target.result), { type: 'array' });
                const firstSheet = wb.Sheets[wb.SheetNames[0]];
                const rawRows = window.XLSX.utils.sheet_to_json(firstSheet, { header: 1, defval: '' });
                const parsed = [];
                for (let i = 0; i < rawRows.length; i++) {
                    const row = rawRows[i];
                    if (!Array.isArray(row)) continue;
                    const c0 = String(row[0] || '').trim();
                    const c1 = String(row[1] || '').trim();
                    const c2 = String(row[2] || '').trim();
                    const c3 = String(row[3] || '').trim();
                    if (!c0 || !c1) continue;
                    if (i === 0 && c0.toLowerCase().indexOf('kode') !== -1) continue;
                    parsed.push({ kode: c0, nama: c1, extra: c2, sumber_dana: c3 || 'BOSP Reguler' });
                }
                if (!parsed.length) {
                    toast('Tidak ada baris data valid di file Excel (pastikan kolom A = kode, kolom B = nama).', false);
                    if (btn) { btn.disabled = false; btn.innerHTML = oldHtml; }
                    return;
                }
                fetch('api.php?action=import_ref_excel', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ target: target, tahun_id: activeTahunId, rows: parsed }),
                    credentials: 'same-origin'
                })
                    .then(r => r.json())
                    .then(res => {
                        toast((res && res.message) || 'Selesai.', !!(res && res.ok));
                        if (res && res.ok) { form.reset(); loadPraBootstrap(activeTahunId); }
                    })
                    .catch(() => toast('Kesalahan jaringan saat mengimpor Excel.', false))
                    .finally(() => { if (btn) { btn.disabled = false; btn.innerHTML = oldHtml; } });
            } catch (err) {
                toast('Format file Excel tidak dapat dibaca.', false);
                if (btn) { btn.disabled = false; btn.innerHTML = oldHtml; }
            }
        };
        reader.readAsArrayBuffer(file);
        return false;
    };

    window.deleteMaster = function (tbl, id) {
        if (!confirm('Hapus data referensi ini?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_master');
        fd.append('table', tbl);
        fd.append('id', String(id));
        fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => { toast(res.message, !!res.ok); if (res.ok) loadPraBootstrap(activeTahunId); });
    };

    window.exportPraExcel = function (onlyFinal) {
        if (typeof window.XLSX === 'undefined') {
            toast('Library Excel (SheetJS) belum termuat. Pastikan koneksi internet aktif lalu muat ulang halaman.', false);
            return;
        }
        const btn = document.getElementById(onlyFinal ? 'btnExportFinal' : 'btnExportAll');
        const oldHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyiapkan Excel...';
        }

        const url = 'api.php?action=export_data&tahun_id=' + encodeURIComponent(activeTahunId) + (onlyFinal ? '&only_final=1' : '') + '&_=' + Date.now();
        fetch(url, { credentials: 'same-origin' })
            .then(r => r.json())
            .then(res => {
                if (!res || !res.ok) {
                    toast((res && res.message) || 'Gagal mengambil data ekspor.', false);
                    return;
                }
                const rows = Array.isArray(res.rows) ? res.rows : [];
                if (!rows.length) {
                    toast(onlyFinal ? 'Belum ada usulan berstatus Siap Input ARKAS untuk diekspor.' : 'Belum ada data usulan untuk diekspor.', false);
                    return;
                }

                const wb = window.XLSX.utils.book_new();

                // Sheet 1: Rincian Siap Input ARKAS
                let grandTotal = 0;
                const aoaMain = [[
                    'No', 'Bulan', 'Sumber Dana', 'Kode Kegiatan', 'Nama Kegiatan (ARKAS)',
                    'Kode Rekening', 'Nama Rekening Belanja', 'Jenis Belanja',
                    'Bidang Pengusul', 'Judul Rencana Kegiatan', 'Akar Masalah PBD',
                    'Uraian Item', 'Spesifikasi', 'Volume', 'Satuan', 'Harga Satuan', 'Subtotal',
                    'Status Mapping', 'Status Usulan'
                ]];
                rows.forEach((r, idx) => {
                    grandTotal += Number(r.subtotal || 0);
                    aoaMain.push([
                        idx + 1,
                        r.bulan_nama || '',
                        r.sumber_dana || '',
                        r.kode_kegiatan || '-',
                        r.nama_kegiatan || '-',
                        r.kode_rekening || '-',
                        r.nama_rekening || '-',
                        r.jenis_belanja || '-',
                        r.bidang || '',
                        r.judul_kegiatan || '',
                        r.akar_masalah_pbd || '',
                        r.nama_item || '',
                        r.spesifikasi || '',
                        Number(r.volume || 0),
                        r.satuan || '',
                        Number(r.harga_satuan || 0),
                        Number(r.subtotal || 0),
                        r.status_mapping || '',
                        r.status_usulan || ''
                    ]);
                });
                aoaMain.push(['', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'TOTAL', grandTotal, '', '']);

                const wsMain = window.XLSX.utils.aoa_to_sheet(aoaMain);
                wsMain['!cols'] = [
                    { wch: 5 }, { wch: 12 }, { wch: 15 }, { wch: 14 }, { wch: 32 },
                    { wch: 20 }, { wch: 36 }, { wch: 14 },
                    { wch: 18 }, { wch: 28 }, { wch: 24 },
                    { wch: 26 }, { wch: 20 }, { wch: 8 }, { wch: 10 }, { wch: 14 }, { wch: 16 },
                    { wch: 14 }, { wch: 18 }
                ];
                window.XLSX.utils.book_append_sheet(wb, wsMain, 'Siap Input ARKAS');

                // Sheet 2: Rekap per Bidang
                const s = (STATE && STATE.summary) ? STATE.summary : {};
                const aoaBidang = [['Bidang', 'Jumlah Kegiatan', 'Total Usulan (Rp)', 'Siap Input ARKAS (Rp)']];
                (s.per_bidang || []).forEach(b => {
                    aoaBidang.push([b.bidang, Number(b.jml_kegiatan || 0), Number(b.total_usulan || 0), Number(b.total_final || 0)]);
                });
                const wsBidang = window.XLSX.utils.aoa_to_sheet(aoaBidang);
                wsBidang['!cols'] = [{ wch: 22 }, { wch: 16 }, { wch: 20 }, { wch: 22 }];
                window.XLSX.utils.book_append_sheet(wb, wsBidang, 'Rekap per Bidang');

                // Sheet 3: Arus Kas per Bulan
                const aoaBulan = [['Bulan', 'BOSP Reguler (Rp)', 'BOPD (Rp)', 'Lainnya (Rp)', 'Total Bulan (Rp)']];
                (s.per_bulan || []).forEach(m => {
                    aoaBulan.push([m.nama, Number(m.bosp || 0), Number(m.bopd || 0), Number(m.lainnya || 0), Number(m.total || 0)]);
                });
                const wsBulan = window.XLSX.utils.aoa_to_sheet(aoaBulan);
                wsBulan['!cols'] = [{ wch: 14 }, { wch: 18 }, { wch: 18 }, { wch: 18 }, { wch: 20 }];
                window.XLSX.utils.book_append_sheet(wb, wsBulan, 'Arus Kas per Bulan');

                const fname = 'Pra_ARKAS_' + (res.tahun || '') + (onlyFinal ? '_Final' : '_Semua') + '.xlsx';
                window.XLSX.writeFile(wb, fname);
                toast('File Excel ' + fname + ' berhasil diunduh!', true);
            })
            .catch(() => toast('Gagal mengekspor Excel.', false))
            .finally(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = oldHtml;
                }
            });
    };

    document.addEventListener('DOMContentLoaded', () => loadPraBootstrap(0));
})();
