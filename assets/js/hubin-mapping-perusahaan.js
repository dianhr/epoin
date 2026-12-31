/**
 * SPA Modular Controller — Mapping Perusahaan & Mapping Guru Pembimbing (Hubin)
 * Tahap 2: Klik perusahaan -> checklist siswa urut absensi terbaik (tanpa guru pembimbing)
 * Tahap 3: Klik guru -> checklist siswa yang SUDAH punya perusahaan PKL
 */
(function () {
    const state = {
        stage: 'company',
        companies: [],
        jurusan: [],
        kelas: [],
        guru: [],
        defaultStart: '',
        defaultEnd: '',

        // Stage 2: Company mapping
        activeCompanyId: 0,
        activeCompany: null,
        students: [],
        originalMappedIds: new Set(),
        selectedIds: new Set(),

        // Stage 3: Guru mapping
        activeGuruId: 0,
        activeGuru: null,
        guruStudents: [],
        guruOriginalIds: new Set(),
        guruSelectedIds: new Set(),
    };

    let activeAbortComp = null;
    let activeAbortGuru = null;

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showAlert(hostId, type, msg) {
        const host = document.getElementById(hostId);
        if (!host) return;
        const icon = type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill';
        host.innerHTML =
            '<div class="alert alert-' + type + ' alert-dismissible fade show rounded-3 py-2 px-3 small mb-3" role="alert">' +
                '<i class="bi ' + icon + ' me-1"></i>' + esc(msg) +
                '<button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>' +
            '</div>';
    }

    function clearAlert(hostId) {
        const host = document.getElementById(hostId);
        if (host) host.innerHTML = '';
    }

    // ===== STAGE SWITCHER (TAHAP 2 <-> TAHAP 3) =====
    window.mpSwitchStage = function (stageName) {
        state.stage = (stageName === 'guru') ? 'guru' : 'company';
        const stComp = document.getElementById('mpStageCompany');
        const stGuru = document.getElementById('mpStageGuru');
        const btnC   = document.getElementById('mpTabBtnCompany');
        const btnG   = document.getElementById('mpTabBtnGuru');

        if (stComp) stComp.classList.toggle('d-none', state.stage !== 'company');
        if (stGuru) stGuru.classList.toggle('d-none', state.stage !== 'guru');

        if (btnC) {
            btnC.className = state.stage === 'company'
                ? 'btn btn-sm btn-success rounded-pill px-3 fw-bold'
                : 'btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold';
        }
        if (btnG) {
            btnG.className = state.stage === 'guru'
                ? 'btn btn-sm btn-primary rounded-pill px-3 fw-bold'
                : 'btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold';
        }

        if (state.stage === 'guru') {
            renderGuruList();
            if (state.activeGuruId > 0) loadGuruStudents(false);
        }
    };

    // ===== POPULATE SHARED DROPDOWNS =====
    function populateSelects() {
        const selJur     = document.getElementById('mpFilterJurusan');
        const selGComp   = document.getElementById('mpGuruFilterCompany');
        const selGKelas  = document.getElementById('mpGuruFilterKelas');
        const tglM       = document.getElementById('mpAbsMulai');
        const tglS       = document.getElementById('mpAbsSelesai');

        if (selJur) {
            let h = '<option value="0">Semua Jurusan</option>';
            state.jurusan.forEach(function (j) {
                h += '<option value="' + j.id_jurusan + '">' + esc(j.nama_jurusan) + '</option>';
            });
            selJur.innerHTML = h;
        }
        if (selGComp) {
            let h = '<option value="0">Semua Perusahaan PKL</option>';
            state.companies.forEach(function (c) {
                h += '<option value="' + c.id_perusahaan + '">' + esc(c.nama_perusahaan) + ' (' + c.jml_siswa + ')</option>';
            });
            selGComp.innerHTML = h;
        }
        if (selGKelas) {
            let h = '<option value="0">Semua Kelas</option>';
            state.kelas.forEach(function (k) {
                h += '<option value="' + k.id_kelas + '">' + esc(k.nama_kelas) + '</option>';
            });
            selGKelas.innerHTML = h;
        }
        if (tglM && state.defaultStart) tglM.value = state.defaultStart;
        if (tglS && state.defaultEnd)   tglS.value = state.defaultEnd;

        syncKelasDropdown();
    }

    function matchTingkat(namaKelas, tingkat) {
        if (!tingkat || tingkat === 'ALL') return true;
        const m = String(namaKelas || '').trim().match(/^(?:kelas\s+)?(XII|XI|X|12|11|10)(?:[\s\-_\.\/]|(?![IVX\d])|$)/i);
        if (!m) return false;
        let t = m[1].toUpperCase();
        if (t === '10') t = 'X';
        else if (t === '11') t = 'XI';
        else if (t === '12') t = 'XII';
        return t === tingkat;
    }

    function syncKelasDropdown() {
        const selTing = document.getElementById('mpFilterTingkat');
        const selJur  = document.getElementById('mpFilterJurusan');
        const selKls  = document.getElementById('mpFilterKelas');
        if (!selKls) return;

        const ting = selTing ? selTing.value : 'XII';
        const jid  = Number(selJur ? selJur.value : 0);
        const prev = Number(selKls.value || 0);

        let h = '<option value="0">Semua Kelas</option>';
        let stillValid = false;
        state.kelas.forEach(function (k) {
            if (jid > 0 && k.id_jurusan !== jid) return;
            if (!matchTingkat(k.nama_kelas, ting)) return;
            if (k.id_kelas === prev) stillValid = true;
            h += '<option value="' + k.id_kelas + '">' + esc(k.nama_kelas) + '</option>';
        });
        selKls.innerHTML = h;
        selKls.value = stillValid ? String(prev) : '0';
    }

    // =========================================================================
    // TAHAP 2: MAPPING SISWA KE PERUSAHAAN
    // =========================================================================
    function renderCompanyList() {
        const listEl = document.getElementById('mpCompanyList');
        const cntEl  = document.getElementById('mpCompanyCount');
        const qInput = document.getElementById('mpSearchCompany');
        const q      = (qInput ? qInput.value : '').trim().toLowerCase();

        if (cntEl) cntEl.textContent = state.companies.length + ' DUDI';
        if (!listEl) return;

        const filtered = state.companies.filter(function (c) {
            if (!q) return true;
            return (c.nama_perusahaan + ' ' + c.alamat).toLowerCase().includes(q);
        });

        if (!filtered.length) {
            listEl.innerHTML = '<div class="text-center text-muted small py-4">Tidak ada perusahaan yang cocok.</div>';
            return;
        }

        let html = '';
        filtered.forEach(function (c) {
            const isAct = c.id_perusahaan === state.activeCompanyId;
            const badgeCls = c.jml_siswa > 0 ? 'bg-success-subtle text-success' : 'bg-light text-muted border';
            html +=
                '<button type="button" class="mp-company-item' + (isAct ? ' active' : '') + '" data-company-id="' + c.id_perusahaan + '">' +
                    '<div class="min-w-0">' +
                        '<div class="mp-comp-name text-truncate" title="' + esc(c.nama_perusahaan) + '">' + esc(c.nama_perusahaan) + '</div>' +
                        (c.alamat ? '<div class="mp-comp-addr text-muted text-truncate" title="' + esc(c.alamat) + '">' + esc(c.alamat) + '</div>' : '') +
                    '</div>' +
                    '<span class="badge rounded-pill mp-comp-badge flex-shrink-0 ' + badgeCls + '">' + c.jml_siswa + '</span>' +
                '</button>';
        });
        listEl.innerHTML = html;

        listEl.querySelectorAll('.mp-company-item').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const cid = Number(this.getAttribute('data-company-id') || 0);
                if (cid > 0) selectCompany(cid);
            });
        });
    }

    function updateCompanySummary() {
        const countSel = state.selectedIds.size;
        let toRemove = 0;
        state.originalMappedIds.forEach(function (id) {
            if (!state.selectedIds.has(id)) toRemove++;
        });

        const badge = document.getElementById('mpSelectedBadge');
        const sumEl = document.getElementById('mpStickySummary');
        if (badge) badge.textContent = countSel + ' siswa dipilih';
        if (sumEl) {
            let txt = '<strong>' + countSel + ' siswa</strong> dipilih untuk <strong>' + esc(state.activeCompany ? state.activeCompany.nama_perusahaan : '-') + '</strong>';
            if (toRemove > 0) {
                txt += ' &bull; <span class="text-danger fw-semibold">' + toRemove + ' siswa dilepas</span>';
            }
            sumEl.innerHTML = txt;
        }
    }

    function renderCompanyStudents() {
        const tbody = document.getElementById('mpStudentTbody');
        const qInp  = document.getElementById('mpSearchStudent');
        const q     = (qInp ? qInp.value : '').trim().toLowerCase();
        const cntEl = document.getElementById('mpStudentCountInfo');
        if (!tbody) return;

        const visible = state.students.filter(function (s) {
            if (!q) return true;
            return (s.nama_siswa + ' ' + s.nis + ' ' + s.nama_kelas + ' ' + s.nama_jurusan).toLowerCase().includes(q);
        });

        if (cntEl) {
            cntEl.textContent = 'Menampilkan ' + visible.length + ' dari ' + state.students.length + ' siswa (urut absensi terbaik)';
        }

        if (!visible.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4 small">Tidak ada siswa yang sesuai filter.</td></tr>';
            updateCompanySummary();
            return;
        }

        let html = '';
        visible.forEach(function (s, idx) {
            const isChecked = state.selectedIds.has(s.id_siswa);
            const rankNo = idx + 1;
            const rankCls = rankNo === 1 ? 'bg-warning text-dark' : (rankNo <= 3 ? 'bg-success text-white' : 'bg-light text-secondary border');
            const indeksTxt = s.indeks !== null ? (s.indeks.toFixed(1) + '%') : '-';

            let statusHtml = '<span class="badge bg-light text-secondary border rounded-pill">Belum Mapping</span>';
            if (s.is_mapped_here) {
                statusHtml = '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill"><i class="bi bi-check-circle-fill me-1"></i>Di PT Ini</span>';
            } else if (s.is_mapped_other) {
                statusHtml = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill" title="Pindah ke PT ini jika dicentang"><i class="bi bi-arrow-left-right me-1"></i>' + esc(s.other_company) + '</span>';
            }

            html +=
                '<tr class="mp-student-row' + (isChecked ? ' is-checked' : '') + '" data-sid="' + s.id_siswa + '">' +
                    '<td class="text-center" style="width:44px;">' +
                        '<input type="checkbox" class="form-check-input mp-student-cb" value="' + s.id_siswa + '"' + (isChecked ? ' checked' : '') + '>' +
                    '</td>' +
                    '<td class="text-center" style="width:48px;">' +
                        '<span class="mp-rank-pill ' + rankCls + '">' + rankNo + '</span>' +
                    '</td>' +
                    '<td>' +
                        '<div class="fw-semibold text-dark">' + esc(s.nama_siswa) + '</div>' +
                        '<div class="text-muted" style="font-size:0.73rem;">' + esc(s.nama_kelas) + (s.nis ? ' &bull; NIS ' + esc(s.nis) : '') + '</div>' +
                    '</td>' +
                    '<td class="text-center text-nowrap">' +
                        '<div class="fw-bold text-dark">' + indeksTxt + '</div>' +
                        '<span class="badge ' + esc(s.kat_class) + ' rounded-pill" style="font-size:0.68rem;">' + esc(s.kat_label) + '</span>' +
                    '</td>' +
                    '<td class="text-center text-nowrap small">' +
                        '<span class="badge bg-success-subtle text-success me-1" title="Hadir">H:' + s.hadir + '</span>' +
                        '<span class="badge bg-warning-subtle text-warning-emphasis me-1" title="Sakit">S:' + s.sakit + '</span>' +
                        '<span class="badge bg-info-subtle text-info-emphasis me-1" title="Izin">I:' + s.izin + '</span>' +
                        '<span class="badge bg-danger-subtle text-danger" title="Alfa">A:' + s.alfa + '</span>' +
                    '</td>' +
                    '<td class="text-end">' + statusHtml + '</td>' +
                '</tr>';
        });

        tbody.innerHTML = html;

        tbody.querySelectorAll('tr.mp-student-row').forEach(function (tr) {
            tr.addEventListener('click', function (e) {
                const sid = Number(this.getAttribute('data-sid') || 0);
                const cb  = this.querySelector('.mp-student-cb');
                if (!cb || !sid) return;
                if (e.target !== cb) cb.checked = !cb.checked;
                if (cb.checked) state.selectedIds.add(sid);
                else state.selectedIds.delete(sid);
                this.classList.toggle('is-checked', cb.checked);
                updateCompanySummary();
            });
        });

        updateCompanySummary();
    }

    function loadCompanyStudents(preserveSelection) {
        if (state.activeCompanyId <= 0) return;

        if (activeAbortComp) {
            try { activeAbortComp.abort(); } catch (e) {}
        }
        activeAbortComp = new AbortController();

        const tbody = document.getElementById('mpStudentTbody');
        if (tbody) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm text-success me-2"></div>Memuat daftar siswa terurut absensi terbaik...</td></tr>';
        }

        const params = new URLSearchParams({
            action: 'load_company',
            id_perusahaan: String(state.activeCompanyId),
            tingkat: (document.getElementById('mpFilterTingkat') || {}).value || 'XII',
            id_jurusan: (document.getElementById('mpFilterJurusan') || {}).value || '0',
            id_kelas: (document.getElementById('mpFilterKelas') || {}).value || '0',
            hanya_belum: (document.getElementById('mpFilterHanyaBelum') && document.getElementById('mpFilterHanyaBelum').checked) ? '1' : '0',
            tgl_mulai: (document.getElementById('mpAbsMulai') || {}).value || state.defaultStart,
            tgl_selesai: (document.getElementById('mpAbsSelesai') || {}).value || state.defaultEnd,
        });

        fetch('api/mapping_perusahaan_api.php?' + params.toString(), {
            credentials: 'same-origin',
            signal: activeAbortComp.signal
        })
            .then(function (r) {
                if (r.status === 401) { window.location.href = '../login.php'; return null; }
                return r.json();
            })
            .then(function (res) {
                if (!res || res.status !== 'success') {
                    showAlert('mpAlertHost', 'danger', (res && res.message) || 'Gagal memuat data siswa.');
                    return;
                }

                state.activeCompany     = res.company;
                state.students          = Array.isArray(res.students) ? res.students : [];
                state.originalMappedIds = new Set((res.mapped_ids || []).map(Number));
                if (!preserveSelection) {
                    state.selectedIds = new Set(state.originalMappedIds);
                }

                const nameEl = document.getElementById('mpActiveCompanyName');
                const addrEl = document.getElementById('mpActiveCompanyAddr');
                if (nameEl) nameEl.textContent = res.company.nama_perusahaan;
                if (addrEl) addrEl.textContent = res.company.alamat || 'Alamat perusahaan belum diisi';

                if (!preserveSelection && res.defaults) {
                    const inpMul = document.getElementById('mpTglMulai');
                    const inpAkh = document.getElementById('mpTglAkhir');
                    const inpPI  = document.getElementById('mpPembIndustri');
                    if (inpMul && res.defaults.mulai) inpMul.value = res.defaults.mulai;
                    if (inpAkh && res.defaults.akhir) inpAkh.value = res.defaults.akhir;
                    if (inpPI) inpPI.value = res.defaults.pembimbing_industri || '';
                }

                renderCompanyStudents();
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                showAlert('mpAlertHost', 'danger', 'Terjadi kesalahan jaringan saat memuat data perusahaan.');
            });
    }

    function selectCompany(companyId) {
        state.activeCompanyId = companyId;
        clearAlert('mpAlertHost');
        renderCompanyList();

        const emptyEl = document.getElementById('mpEmptyStage');
        const workEl  = document.getElementById('mpWorkspace');
        if (emptyEl) emptyEl.classList.add('d-none');
        if (workEl)  workEl.classList.remove('d-none');

        loadCompanyStudents(false);
    }

    window.mpSelectTopN = function (n) {
        const qInp = document.getElementById('mpSearchStudent');
        const q    = (qInp ? qInp.value : '').trim().toLowerCase();
        const visible = state.students.filter(function (s) {
            return !q || (s.nama_siswa + ' ' + s.nis + ' ' + s.nama_kelas + ' ' + s.nama_jurusan).toLowerCase().includes(q);
        });
        let added = 0;
        for (let i = 0; i < visible.length && added < n; i++) {
            if (!state.selectedIds.has(visible[i].id_siswa)) {
                state.selectedIds.add(visible[i].id_siswa);
                added++;
            }
        }
        renderCompanyStudents();
    };

    window.mpClearSelection = function () {
        state.selectedIds.clear();
        renderCompanyStudents();
    };

    function handleSaveCompanyMapping(e) {
        e.preventDefault();
        if (state.activeCompanyId <= 0) return;

        const mulai  = ((document.getElementById('mpTglMulai') || {}).value || '').trim();
        const akhir  = ((document.getElementById('mpTglAkhir') || {}).value || '').trim();
        const pembIn = ((document.getElementById('mpPembIndustri') || {}).value || '').trim();

        const unmapped = [];
        state.originalMappedIds.forEach(function (id) {
            if (!state.selectedIds.has(id)) unmapped.push(id);
        });

        if (state.selectedIds.size === 0 && unmapped.length === 0) {
            showAlert('mpAlertHost', 'warning', 'Belum ada siswa yang dipilih untuk dimapping.');
            return;
        }

        const btnSave = document.getElementById('mpBtnSave');
        const origTxt = btnSave ? btnSave.innerHTML : '';
        if (btnSave) {
            btnSave.disabled = true;
            btnSave.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';
        }

        const fd = new FormData();
        fd.append('action', 'save_mapping');
        fd.append('id_perusahaan', String(state.activeCompanyId));
        fd.append('mulai', mulai);
        fd.append('akhir', akhir);
        fd.append('pembimbing_industri', pembIn);
        state.selectedIds.forEach(function (sid) { fd.append('siswa_ids[]', String(sid)); });
        unmapped.forEach(function (uid) { fd.append('unmapped_ids[]', String(uid)); });

        fetch('api/mapping_perusahaan_api.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || res.status !== 'success') {
                    showAlert('mpAlertHost', 'danger', (res && res.message) || 'Gagal menyimpan mapping perusahaan.');
                    return;
                }
                showAlert('mpAlertHost', 'success', res.message || 'Mapping perusahaan berhasil disimpan.');

                const comp = state.companies.find(function (c) { return c.id_perusahaan === state.activeCompanyId; });
                if (comp && typeof res.new_count === 'number') {
                    comp.jml_siswa = res.new_count;
                    renderCompanyList();
                    populateSelects();
                }
                loadCompanyStudents(false);
            })
            .catch(function () {
                showAlert('mpAlertHost', 'danger', 'Terjadi kesalahan jaringan saat menyimpan mapping.');
            })
            .finally(function () {
                if (btnSave) {
                    btnSave.disabled = false;
                    btnSave.innerHTML = origTxt;
                }
            });
    }

    // =========================================================================
    // TAHAP 3: MAPPING GURU PEMBIMBING (CHECKLIST SISWA BERPERUSAHAAN)
    // =========================================================================
    function renderGuruList() {
        const listEl = document.getElementById('mpGuruList');
        const cntEl  = document.getElementById('mpGuruCount');
        const qInp   = document.getElementById('mpSearchGuru');
        const q      = (qInp ? qInp.value : '').trim().toLowerCase();

        if (cntEl) cntEl.textContent = state.guru.length + ' Guru';
        if (!listEl) return;

        const filtered = state.guru.filter(function (g) {
            if (!q) return true;
            return (g.nama_guru + ' ' + g.nip).toLowerCase().includes(q);
        });

        if (!filtered.length) {
            listEl.innerHTML = '<div class="text-center text-muted small py-4">Tidak ada guru yang cocok.</div>';
            return;
        }

        let html = '';
        filtered.forEach(function (g) {
            const isAct = g.id_guru === state.activeGuruId;
            const badgeCls = g.jml_bimbingan > 0 ? 'bg-primary-subtle text-primary' : 'bg-light text-muted border';
            html +=
                '<button type="button" class="mp-company-item' + (isAct ? ' active' : '') + '" data-guru-id="' + g.id_guru + '">' +
                    '<div class="min-w-0">' +
                        '<div class="mp-comp-name text-truncate" title="' + esc(g.nama_guru) + '">' + esc(g.nama_guru) + '</div>' +
                        (g.nip ? '<div class="mp-comp-addr text-muted text-truncate">NIP. ' + esc(g.nip) + '</div>' : '') +
                    '</div>' +
                    '<span class="badge rounded-pill mp-comp-badge flex-shrink-0 ' + badgeCls + '">' + g.jml_bimbingan + '</span>' +
                '</button>';
        });
        listEl.innerHTML = html;

        listEl.querySelectorAll('.mp-company-item').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const gid = Number(this.getAttribute('data-guru-id') || 0);
                if (gid > 0) selectGuru(gid);
            });
        });
    }

    function updateGuruSummary() {
        const countSel = state.guruSelectedIds.size;
        let toRemove = 0;
        state.guruOriginalIds.forEach(function (id) {
            if (!state.guruSelectedIds.has(id)) toRemove++;
        });

        const badge = document.getElementById('mpGuruSelectedBadge');
        const sumEl = document.getElementById('mpGuruStickySummary');
        if (badge) badge.textContent = countSel + ' siswa bimbingan';
        if (sumEl) {
            let txt = '<strong>' + countSel + ' siswa</strong> dipilih untuk <strong>' + esc(state.activeGuru ? state.activeGuru.nama_guru : '-') + '</strong>';
            if (toRemove > 0) {
                txt += ' &bull; <span class="text-danger fw-semibold">' + toRemove + ' siswa dilepas</span>';
            }
            sumEl.innerHTML = txt;
        }
    }

    function renderGuruStudents() {
        const tbody = document.getElementById('mpGuruStudentTbody');
        const qInp  = document.getElementById('mpGuruSearchStudent');
        const q     = (qInp ? qInp.value : '').trim().toLowerCase();
        const cntEl = document.getElementById('mpGuruStudentCountInfo');
        if (!tbody) return;

        const visible = state.guruStudents.filter(function (s) {
            if (!q) return true;
            return (s.nama_siswa + ' ' + s.nis + ' ' + s.nama_kelas + ' ' + s.nama_perusahaan).toLowerCase().includes(q);
        });

        if (cntEl) {
            cntEl.textContent = 'Menampilkan ' + visible.length + ' siswa yang sudah memiliki perusahaan PKL';
        }

        if (!visible.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4 small">Belum ada siswa berperusahaan yang sesuai filter. Lakukan Tahap 2 (Mapping Siswa ke Perusahaan) terlebih dahulu.</td></tr>';
            updateGuruSummary();
            return;
        }

        let html = '';
        visible.forEach(function (s) {
            const isChecked = state.guruSelectedIds.has(s.id_siswa);
            let statusHtml = '<span class="badge bg-light text-secondary border rounded-pill">Belum Ada Pembimbing</span>';
            if (s.is_assigned_here) {
                statusHtml = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill"><i class="bi bi-check-circle-fill me-1"></i>Bimbingan Guru Ini</span>';
            } else if (s.is_assigned_other) {
                statusHtml = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill" title="Pindah ke guru ini jika dicentang"><i class="bi bi-arrow-left-right me-1"></i>' + esc(s.other_guru_name) + '</span>';
            }

            html +=
                '<tr class="mp-student-row' + (isChecked ? ' is-checked' : '') + '" data-gsid="' + s.id_siswa + '">' +
                    '<td class="text-center" style="width:44px;">' +
                        '<input type="checkbox" class="form-check-input mp-student-cb" value="' + s.id_siswa + '"' + (isChecked ? ' checked' : '') + '>' +
                    '</td>' +
                    '<td>' +
                        '<div class="fw-semibold text-dark">' + esc(s.nama_siswa) + '</div>' +
                        '<div class="text-muted" style="font-size:0.73rem;">' + esc(s.nama_kelas) + (s.nis ? ' &bull; NIS ' + esc(s.nis) : '') + '</div>' +
                    '</td>' +
                    '<td class="fw-semibold text-success">' + esc(s.nama_perusahaan) + '</td>' +
                    '<td class="text-nowrap small text-muted">' + esc(s.mulai || '-') + ' s/d ' + esc(s.akhir || '-') + '</td>' +
                    '<td class="text-end">' + statusHtml + '</td>' +
                '</tr>';
        });

        tbody.innerHTML = html;

        tbody.querySelectorAll('tr.mp-student-row').forEach(function (tr) {
            tr.addEventListener('click', function (e) {
                const sid = Number(this.getAttribute('data-gsid') || 0);
                const cb  = this.querySelector('.mp-student-cb');
                if (!cb || !sid) return;
                if (e.target !== cb) cb.checked = !cb.checked;
                if (cb.checked) state.guruSelectedIds.add(sid);
                else state.guruSelectedIds.delete(sid);
                this.classList.toggle('is-checked', cb.checked);
                updateGuruSummary();
            });
        });

        updateGuruSummary();
    }

    function loadGuruStudents(preserveSelection) {
        if (state.activeGuruId <= 0) return;

        if (activeAbortGuru) {
            try { activeAbortGuru.abort(); } catch (e) {}
        }
        activeAbortGuru = new AbortController();

        const tbody = document.getElementById('mpGuruStudentTbody');
        if (tbody) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Memuat siswa yang sudah punya perusahaan PKL...</td></tr>';
        }

        const params = new URLSearchParams({
            action: 'load_guru',
            id_guru: String(state.activeGuruId),
            id_perusahaan: (document.getElementById('mpGuruFilterCompany') || {}).value || '0',
            id_kelas: (document.getElementById('mpGuruFilterKelas') || {}).value || '0',
            hanya_belum_guru: (document.getElementById('mpGuruFilterHanyaBelum') && document.getElementById('mpGuruFilterHanyaBelum').checked) ? '1' : '0',
        });

        fetch('api/mapping_perusahaan_api.php?' + params.toString(), {
            credentials: 'same-origin',
            signal: activeAbortGuru.signal
        })
            .then(function (r) {
                if (r.status === 401) { window.location.href = '../login.php'; return null; }
                return r.json();
            })
            .then(function (res) {
                if (!res || res.status !== 'success') {
                    showAlert('mpGuruAlertHost', 'danger', (res && res.message) || 'Gagal memuat siswa berperusahaan.');
                    return;
                }

                state.activeGuru      = res.guru;
                state.guruStudents    = Array.isArray(res.students) ? res.students : [];
                state.guruOriginalIds = new Set((res.assigned_ids || []).map(Number));
                if (!preserveSelection) {
                    state.guruSelectedIds = new Set(state.guruOriginalIds);
                }

                const nEl = document.getElementById('mpActiveGuruName');
                const nipEl = document.getElementById('mpActiveGuruNip');
                if (nEl) nEl.textContent = res.guru.nama_guru;
                if (nipEl) nipEl.textContent = res.guru.nip ? ('NIP. ' + res.guru.nip) : 'Guru Pembimbing PKL';

                renderGuruStudents();
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                showAlert('mpGuruAlertHost', 'danger', 'Terjadi kesalahan jaringan saat memuat data guru.');
            });
    }

    function selectGuru(guruId) {
        state.activeGuruId = guruId;
        clearAlert('mpGuruAlertHost');
        renderGuruList();

        const emptyEl = document.getElementById('mpGuruEmptyStage');
        const workEl  = document.getElementById('mpGuruWorkspace');
        if (emptyEl) emptyEl.classList.add('d-none');
        if (workEl)  workEl.classList.remove('d-none');

        loadGuruStudents(false);
    }

    window.mpGuruCheckAllVisible = function () {
        const qInp = document.getElementById('mpGuruSearchStudent');
        const q    = (qInp ? qInp.value : '').trim().toLowerCase();
        state.guruStudents.forEach(function (s) {
            if (!q || (s.nama_siswa + ' ' + s.nis + ' ' + s.nama_kelas + ' ' + s.nama_perusahaan).toLowerCase().includes(q)) {
                state.guruSelectedIds.add(s.id_siswa);
            }
        });
        renderGuruStudents();
    };

    window.mpGuruClearSelection = function () {
        state.guruSelectedIds.clear();
        renderGuruStudents();
    };

    function handleSaveGuruMapping(e) {
        e.preventDefault();
        if (state.activeGuruId <= 0) return;

        const unmapped = [];
        state.guruOriginalIds.forEach(function (id) {
            if (!state.guruSelectedIds.has(id)) unmapped.push(id);
        });

        if (state.guruSelectedIds.size === 0 && unmapped.length === 0) {
            showAlert('mpGuruAlertHost', 'warning', 'Belum ada perubahan checklist siswa.');
            return;
        }

        const btnSave = document.getElementById('mpGuruBtnSave');
        const origTxt = btnSave ? btnSave.innerHTML : '';
        if (btnSave) {
            btnSave.disabled = true;
            btnSave.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';
        }

        const fd = new FormData();
        fd.append('action', 'save_guru_mapping');
        fd.append('id_guru', String(state.activeGuruId));
        state.guruSelectedIds.forEach(function (sid) { fd.append('siswa_ids[]', String(sid)); });
        unmapped.forEach(function (uid) { fd.append('unmapped_ids[]', String(uid)); });

        fetch('api/mapping_perusahaan_api.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || res.status !== 'success') {
                    showAlert('mpGuruAlertHost', 'danger', (res && res.message) || 'Gagal menyimpan mapping guru pembimbing.');
                    return;
                }
                showAlert('mpGuruAlertHost', 'success', res.message || 'Mapping guru pembimbing berhasil disimpan.');

                const gObj = state.guru.find(function (g) { return g.id_guru === state.activeGuruId; });
                if (gObj && typeof res.new_count === 'number') {
                    gObj.jml_bimbingan = res.new_count;
                    renderGuruList();
                }
                loadGuruStudents(false);
            })
            .catch(function () {
                showAlert('mpGuruAlertHost', 'danger', 'Terjadi kesalahan jaringan saat menyimpan mapping guru.');
            })
            .finally(function () {
                if (btnSave) {
                    btnSave.disabled = false;
                    btnSave.innerHTML = origTxt;
                }
            });
    }

    // ===== BOOTSTRAP SPA =====
    function initSpa() {
        fetch('api/mapping_perusahaan_api.php?action=init', { credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 401) { window.location.href = '../login.php'; return null; }
                return r.json();
            })
            .then(function (res) {
                if (!res || res.status !== 'success') {
                    const listEl = document.getElementById('mpCompanyList');
                    if (listEl) listEl.innerHTML = '<div class="alert alert-danger small m-2">Gagal memuat data awal.</div>';
                    return;
                }
                state.companies    = res.companies || [];
                state.jurusan      = res.jurusan || [];
                state.kelas        = res.kelas || [];
                state.guru         = res.guru || [];
                state.defaultStart = res.default_start || '';
                state.defaultEnd   = res.default_end || '';

                populateSelects();
                renderCompanyList();
                renderGuruList();
            })
            .catch(function () {
                const listEl = document.getElementById('mpCompanyList');
                if (listEl) listEl.innerHTML = '<div class="alert alert-danger small m-2">Kesalahan jaringan saat memuat data awal.</div>';
            });
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Stage 2 events
        const searchComp = document.getElementById('mpSearchCompany');
        if (searchComp) searchComp.addEventListener('input', renderCompanyList);

        const searchSt = document.getElementById('mpSearchStudent');
        if (searchSt) searchSt.addEventListener('input', renderCompanyStudents);

        const selTing = document.getElementById('mpFilterTingkat');
        const selJur  = document.getElementById('mpFilterJurusan');
        const selKls  = document.getElementById('mpFilterKelas');
        const chkBlm  = document.getElementById('mpFilterHanyaBelum');
        const absM    = document.getElementById('mpAbsMulai');
        const absS    = document.getElementById('mpAbsSelesai');

        if (selTing) selTing.addEventListener('change', function () { syncKelasDropdown(); loadCompanyStudents(true); });
        if (selJur)  selJur.addEventListener('change', function () { syncKelasDropdown(); loadCompanyStudents(true); });
        if (selKls)  selKls.addEventListener('change', function () { loadCompanyStudents(true); });
        if (chkBlm)  chkBlm.addEventListener('change', function () { loadCompanyStudents(true); });
        if (absM)    absM.addEventListener('change', function () { loadCompanyStudents(true); });
        if (absS)    absS.addEventListener('change', function () { loadCompanyStudents(true); });

        const formSave = document.getElementById('mpSaveForm');
        if (formSave) formSave.addEventListener('submit', handleSaveCompanyMapping);

        // Stage 3 events
        const searchGuru = document.getElementById('mpSearchGuru');
        if (searchGuru) searchGuru.addEventListener('input', renderGuruList);

        const gSearchSt = document.getElementById('mpGuruSearchStudent');
        if (gSearchSt) gSearchSt.addEventListener('input', renderGuruStudents);

        const gComp = document.getElementById('mpGuruFilterCompany');
        const gKls  = document.getElementById('mpGuruFilterKelas');
        const gBlm  = document.getElementById('mpGuruFilterHanyaBelum');
        if (gComp) gComp.addEventListener('change', function () { loadGuruStudents(true); });
        if (gKls)  gKls.addEventListener('change', function () { loadGuruStudents(true); });
        if (gBlm)  gBlm.addEventListener('change', function () { loadGuruStudents(true); });

        const formGuruSave = document.getElementById('mpGuruSaveForm');
        if (formGuruSave) formGuruSave.addEventListener('submit', handleSaveGuruMapping);

        initSpa();
    });
})();
