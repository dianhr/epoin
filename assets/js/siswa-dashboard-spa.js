/**
 * SPA Modular Router & Sidebar Controller untuk Dashboard Siswa / KM
 * - Memuat tab ('beranda', 'kbm_daring', 'tka_abm', 'quiz', 'pkl', 'kotak_saran') secara dinamis via AJAX (?spa=1)
 * - Lazy-load jQuery & Select2 hanya saat tab Kotak Saran dibuka agar ringan di HP
 */
(function () {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const toggle = document.getElementById('sidebarToggle');
    const mainEl = document.getElementById('siswaMainContent');
    const mobileQuery = window.matchMedia('(max-width: 768px)');
    const SPA_MENUS = ['beranda', 'pengumuman', 'kbm_daring', 'tka_abm', 'quiz', 'pkl', 'kotak_saran'];

    // ===== 1. SIDEBAR CONTROLLER =====
    function syncSidebar() {
        if (!sidebar || !toggle) return;
        const desktopIcon = toggle.querySelector('.sidebar-toggle-symbol i');
        const mobileIcon = toggle.querySelector('.sidebar-toggle-mobile-icon');
        const isMobile = mobileQuery.matches;
        const isExpanded = isMobile
            ? sidebar.classList.contains('active')
            : !document.body.classList.contains('sidebar-collapsed');

        toggle.setAttribute('aria-expanded', String(isExpanded));
        toggle.setAttribute(
            'aria-label',
            isMobile
                ? (isExpanded ? 'Tutup menu' : 'Buka menu')
                : (isExpanded ? 'Minimalkan menu' : 'Tampilkan menu')
        );
        sidebar.setAttribute('aria-hidden', String(!isExpanded));
        sidebar.inert = !isExpanded;
        if (desktopIcon) {
            desktopIcon.className = isExpanded
                ? 'bi bi-chevron-double-left'
                : 'bi bi-chevron-double-right';
        }
        if (mobileIcon) {
            mobileIcon.className = isExpanded
                ? 'sidebar-toggle-mobile-icon bi bi-x-lg'
                : 'sidebar-toggle-mobile-icon bi bi-list';
        }
    }

    function closeSidebar() {
        if (!sidebar || !overlay) return;
        sidebar.classList.remove('active');
        overlay.classList.remove('active');
        document.body.classList.remove('sidebar-open');
        syncSidebar();
    }

    if (overlay) overlay.addEventListener('click', closeSidebar);
    if (toggle) {
        toggle.addEventListener('click', function () {
            if (mobileQuery.matches) {
                if (sidebar.classList.contains('active')) {
                    closeSidebar();
                } else {
                    sidebar.classList.add('active');
                    overlay.classList.add('active');
                    document.body.classList.add('sidebar-open');
                    syncSidebar();
                }
                return;
            }
            document.body.classList.toggle('sidebar-collapsed');
            syncSidebar();
        });
    }
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeSidebar();
    });
    if (mobileQuery.addEventListener) {
        mobileQuery.addEventListener('change', closeSidebar);
    }
    syncSidebar();
    if (mobileQuery.matches) {
        closeSidebar();
    }

    // ===== 2. LAZY LOAD SELECT2 (KHUSUS KOTAK SARAN) =====
    let select2Promise = null;
    function loadScriptOnce(src) {
        return new Promise(function (resolve, reject) {
            const s = document.createElement('script');
            s.src = src;
            s.onload = resolve;
            s.onerror = reject;
            document.body.appendChild(s);
        });
    }

    function ensureSelect2Loaded() {
        if (window.jQuery && typeof window.jQuery.fn.select2 === 'function') {
            return Promise.resolve();
        }
        if (select2Promise) return select2Promise;
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css';
        document.head.appendChild(link);

        select2Promise = loadScriptOnce('https://code.jquery.com/jquery-3.7.1.min.js')
            .then(function () {
                return loadScriptOnce('https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js');
            });
        return select2Promise;
    }

    function initGuruFavoritSelect2() {
        const el = document.getElementById('id_guru_favorit');
        if (!el) return;
        ensureSelect2Loaded().then(function () {
            const $ = window.jQuery;
            if (!$ || typeof $.fn.select2 !== 'function') return;
            const $el = $('#id_guru_favorit');
            if ($el.hasClass('select2-hidden-accessible')) return;
            $el.select2({
                width: '100%',
                placeholder: 'Ketik minimal 3 huruf nama guru favorit...',
                allowClear: true,
                minimumInputLength: 3,
                ajax: {
                    url: 'dashboard.php',
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return { ajax_guru_fav: '1', q: params.term || '' };
                    },
                    processResults: function (data) {
                        return { results: (data && Array.isArray(data.results)) ? data.results : [] };
                    },
                    cache: true
                },
                language: {
                    inputTooShort: function (args) {
                        return 'Ketik minimal ' + (args.minimum - args.input.length) + ' huruf lagi untuk mencari guru...';
                    },
                    searching: function () { return 'Mencari nama guru...'; },
                    noResults: function () { return 'Nama guru tidak ditemukan'; },
                    errorLoading: function () { return 'Gagal memuat data guru'; }
                }
            });
        }).catch(function () {});
    }

    // ===== 3. SPA NAVIGATION & MODULE LOADER =====
    function getMenuFromHref(href) {
        if (!href) return null;
        try {
            const u = new URL(href, window.location.href);
            if (!u.pathname.endsWith('/dashboard.php') && u.pathname !== 'dashboard.php') return null;
            const m = (u.searchParams.get('menu') || 'beranda').toLowerCase();
            return SPA_MENUS.indexOf(m) !== -1 ? m : null;
        } catch (e) {
            return null;
        }
    }

    function updateSidebarActive(menu) {
        if (!sidebar) return;
        sidebar.querySelectorAll('a.nav-item[href]').forEach(function (a) {
            const m = getMenuFromHref(a.getAttribute('href'));
            if (m !== null) {
                const isAct = (m === menu);
                a.classList.toggle('active', isAct);
                if (isAct) a.setAttribute('aria-current', 'page');
                else a.removeAttribute('aria-current');
            }
        });
    }

    function executeInlineScripts(container) {
        container.querySelectorAll('script').forEach(function (oldScript) {
            const newScript = document.createElement('script');
            Array.from(oldScript.attributes).forEach(function (attr) {
                newScript.setAttribute(attr.name, attr.value);
            });
            newScript.textContent = oldScript.textContent;
            oldScript.parentNode.replaceChild(newScript, oldScript);
        });
    }

    function renderSpaLoading() {
        if (!mainEl) return;
        mainEl.innerHTML =
            '<div style="background:#fff; border-radius:16px; padding:44px 20px; text-align:center; color:#0b6e63; box-shadow:0 6px 20px rgba(15,39,40,0.06);">' +
                '<div style="width:34px; height:34px; border:3px solid #ccebe6; border-top-color:#0b6e63; border-radius:50%; margin:0 auto 12px; animation:siswaSpin 0.7s linear infinite;"></div>' +
                '<div style="font-weight:700; font-size:0.92rem;">Memuat halaman...</div>' +
            '</div>';
    }

    window.loadSiswaMenu = function (menu, pushState) {
        if (!mainEl || SPA_MENUS.indexOf(menu) === -1) return;
        if (mobileQuery.matches) closeSidebar();
        updateSidebarActive(menu);
        renderSpaLoading();

        const targetUrl = (menu === 'beranda') ? 'dashboard.php' : ('dashboard.php?menu=' + encodeURIComponent(menu));
        const spaUrl = 'dashboard.php?menu=' + encodeURIComponent(menu) + '&spa=1&_=' + Date.now();

        if (pushState !== false && window.history && window.history.pushState) {
            window.history.pushState({ menu: menu }, '', targetUrl);
        }

        fetch(spaUrl, { credentials: 'same-origin' })
            .then(function (resp) {
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                return resp.text();
            })
            .then(function (html) {
                mainEl.innerHTML = html;
                executeInlineScripts(mainEl);
                initGuruFavoritSelect2();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            })
            .catch(function () {
                window.location.href = targetUrl;
            });
    };

    // Intercept klik link internal SPA (sidebar + tombol Kembali ke Beranda di dalam konten)
    document.addEventListener('click', function (e) {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const link = e.target.closest('a[href]');
        if (!link) return;
        if (link.target && link.target !== '_self') return;
        const menu = getMenuFromHref(link.getAttribute('href'));
        if (menu !== null) {
            e.preventDefault();
            window.loadSiswaMenu(menu, true);
        } else if (sidebar && sidebar.contains(link) && mobileQuery.matches) {
            closeSidebar();
        }
    });

    // Kompresi foto sisi client (Canvas) sebelum dikirim agar ukuran sangat kecil (~80-180 KB) & hemat kuota HP
    function compressImageClient(file, maxDim, quality) {
        return new Promise(function (resolve) {
            if (!file || !file.type || file.type.indexOf('image/') !== 0) {
                resolve(file);
                return;
            }
            const reader = new FileReader();
            reader.onerror = function () { resolve(file); };
            reader.onload = function (ev) {
                const img = new Image();
                img.onerror = function () { resolve(file); };
                img.onload = function () {
                    const w = img.naturalWidth || img.width;
                    const h = img.naturalHeight || img.height;
                    if (!w || !h) { resolve(file); return; }
                    const scale = Math.min(1, maxDim / Math.max(w, h));
                    const dw = Math.max(1, Math.round(w * scale));
                    const dh = Math.max(1, Math.round(h * scale));
                    const canvas = document.createElement('canvas');
                    canvas.width = dw;
                    canvas.height = dh;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) { resolve(file); return; }
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, dw, dh);
                    ctx.drawImage(img, 0, 0, dw, dh);
                    canvas.toBlob(function (blob) {
                        if (!blob || blob.size >= file.size) {
                            resolve(file);
                            return;
                        }
                        const baseName = (file.name || 'foto_tugas').replace(/\.[^.]+$/, '');
                        try {
                            resolve(new File([blob], baseName + '.jpg', { type: 'image/jpeg' }));
                        } catch (e) {
                            blob.name = baseName + '.jpg';
                            resolve(blob);
                        }
                    }, 'image/jpeg', quality);
                };
                img.src = ev.target.result;
            };
            reader.readAsDataURL(file);
        });
    }

    // Intercept form POST di dalam modul SPA (Kotak Saran & KBM Daring) agar tanpa reload halaman penuh
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || !mainEl || !mainEl.contains(form)) return;
        if ((form.method || '').toLowerCase() !== 'post') return;
        const action = form.getAttribute('action') || '';
        const menu = getMenuFromHref(action);
        if (menu === null) return;

        e.preventDefault();
        const btn = form.querySelector('button[type="submit"]');
        const oldBtnHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Mengompres &amp; Mengirim...';
        }

        const fd = new FormData(form);
        const fileInput = form.querySelector('input[type="file"][name="file_jawaban"]');
        const origFile = (fileInput && fileInput.files && fileInput.files[0]) ? fileInput.files[0] : null;
        const prepPromise = (origFile && origFile.type && origFile.type.indexOf('image/') === 0)
            ? compressImageClient(origFile, 1280, 0.68).then(function (cmpFile) {
                fd.set('file_jawaban', cmpFile, cmpFile.name || 'foto_tugas.jpg');
            })
            : Promise.resolve();

        const spaPostUrl = 'dashboard.php?menu=' + encodeURIComponent(menu) + '&spa=1&_=' + Date.now();
        prepPromise.then(function () {
            return fetch(spaPostUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            });
        })
            .then(function (resp) {
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                return resp.text();
            })
            .then(function (html) {
                mainEl.innerHTML = html;
                executeInlineScripts(mainEl);
                initGuruFavoritSelect2();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            })
            .catch(function () {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = oldBtnHtml;
                }
                form.submit();
            });
    });

    // Browser Back / Forward
    window.addEventListener('popstate', function (e) {
        const m = (e.state && e.state.menu) || getMenuFromHref(window.location.href) || 'beranda';
        window.loadSiswaMenu(m, false);
    });

    // Inisialisasi awal jika langsung membuka menu kotak_saran
    initGuruFavoritSelect2();
})();
