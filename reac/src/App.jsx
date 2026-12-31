import { useState, useEffect, useRef } from 'react';

// Persentase satu status terhadap total siswa yang sudah absen.
// Rumusnya disamakan dengan api_piket.php: round((nilai / total) * 100, 1)
const persenDari = (nilai, total) => (total > 0 ? Math.round((nilai / total) * 1000) / 10 : 0);

// ===== FASILITAS INSTALL (PWA) =====
// Apakah halaman sedang berjalan sebagai aplikasi terpasang (bukan tab browser)?
const sedangStandalone = () =>
  (typeof window.matchMedia === 'function' && window.matchMedia('(display-mode: standalone)').matches) ||
  window.navigator.standalone === true;

// Platform dipakai untuk memilih teks panduan pemasangan manual
function platformPemasangan() {
  const ua = navigator.userAgent || '';
  const ios = /iPad|iPhone|iPod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  if (ios) return 'ios';
  if (/android/i.test(ua)) return 'android';
  return 'desktop';
}

const PANDUAN_PASANG = {
  ios: [
    'Buka halaman ini di aplikasi Safari.',
    'Ketuk ikon Bagikan (⬆️) di bilah bawah.',
    'Pilih menu “Tambahkan ke Layar Utama”.',
    'Ketuk “Tambahkan” untuk konfirmasi.',
  ],
  android: [
    'Buka halaman ini di browser Chrome.',
    'Ketuk menu ⋮ di pojok kanan atas.',
    'Pilih “Tambahkan ke layar utama” atau “Instal aplikasi”.',
    'Ketuk “Install” / “Tambahkan” untuk konfirmasi.',
  ],
  desktop: [
    'Klik ikon install (⬇️) di ujung kanan address bar, atau buka menu ⋮.',
    'Pilih “Install page” / “Install app”.',
    'Konfirmasi pemasangan pada dialog yang muncul.',
  ],
};

// Tombol "Install" di app bar + dialog panduan (iOS / saat prompt native tidak tersedia)
function TombolInstall() {
  const [promptEvent, setPromptEvent] = useState(null); // event beforeinstallprompt
  const [tampil, setTampil] = useState(false);          // tombol install terlihat
  const [panduan, setPanduan] = useState(false);        // dialog panduan terbuka
  const [terpasang, setTerpasang] = useState(sedangStandalone);

  useEffect(() => {
    // Chromium memancarkan event ini saat kriteria PWA (manifest + service worker) terpenuhi
    const sebelumPasang = (e) => {
      e.preventDefault(); // jangan langsung tampilkan prompt, tunggu diklik tombol
      setPromptEvent(e);
      setTampil(true);
    };
    const sudahPasang = () => {
      setTerpasang(true);
      setTampil(false);
      setPanduan(false);
    };
    window.addEventListener('beforeinstallprompt', sebelumPasang);
    window.addEventListener('appinstalled', sudahPasang);

    // iOS Safari tidak pernah memancarkan beforeinstallprompt ->
    // tombol tetap ditampilkan untuk membuka panduan manual.
    // Android Chrome juga ditampilkan sejak awal (prompt bisa menyusul /
    // kriteria belum terpenuhi -> pakai panduan manual).
    if (!sedangStandalone()) {
      const platform = platformPemasangan();
      if (platform === 'ios' || platform === 'android') setTampil(true);
    }

    return () => {
      window.removeEventListener('beforeinstallprompt', sebelumPasang);
      window.removeEventListener('appinstalled', sudahPasang);
    };
  }, []);

  // Tutup dialog panduan dengan tombol Esc
  useEffect(() => {
    if (!panduan) return;
    const tekanEsc = (e) => {
      if (e.key === 'Escape') setPanduan(false);
    };
    window.addEventListener('keydown', tekanEsc);
    return () => window.removeEventListener('keydown', tekanEsc);
  }, [panduan]);

  if (terpasang || !tampil) return null;

  const pasangAplikasi = async () => {
    if (promptEvent && typeof promptEvent.prompt === 'function') {
      promptEvent.prompt();
      const pilihan = promptEvent.userChoice ? await promptEvent.userChoice.catch(() => ({})) : {};
      setPromptEvent(null);
      if (pilihan.outcome === 'accepted') setTampil(false);
      return;
    }
    // Tanpa prompt native (mis. iOS Safari) -> tampilkan panduan langkah manual
    setPanduan(true);
  };

  const platform = platformPemasangan();

  return (
    <>
      <button
        type="button"
        onClick={pasangAplikasi}
        className="inline-flex items-center gap-1.5 rounded-full border border-red-200 bg-red-50 px-3 py-1.5 text-[11px] sm:text-xs font-bold text-red-600 shadow-sm active:bg-red-100"
        title="Install aplikasi ini ke perangkat Anda"
      >
        <span aria-hidden="true">⬇️</span>
        <span>Install</span>
      </button>

      {panduan && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center px-4"
          role="dialog"
          aria-modal="true"
          aria-label="Panduan install aplikasi"
        >
          <div className="absolute inset-0 bg-black/50" onClick={() => setPanduan(false)} aria-hidden="true" />
          <div className="relative w-full max-w-sm rounded-2xl bg-white p-5 shadow-2xl">
            <div className="flex items-center gap-2 mb-1">
              <span className="text-2xl">📲</span>
              <h3 className="font-bold text-base text-gray-900">Install Aplikasi</h3>
            </div>
            <p className="text-xs text-gray-500 mb-4">
              Pasang “Display Absensi Piket” ke layar utama perangkat Anda:
            </p>
            <ol className="space-y-2.5 mb-5">
              {PANDUAN_PASANG[platform].map((langkah, i) => (
                <li key={i} className="flex items-start gap-2.5">
                  <span className="shrink-0 w-5 h-5 mt-0.5 rounded-full bg-red-100 text-red-600 text-[11px] font-bold flex items-center justify-center">
                    {i + 1}
                  </span>
                  <span className="text-xs sm:text-sm text-gray-700 leading-snug">{langkah}</span>
                </li>
              ))}
            </ol>
            <button
              type="button"
              onClick={() => setPanduan(false)}
              className="w-full rounded-lg bg-red-600 px-4 py-2.5 text-sm font-bold text-white active:bg-red-700"
            >
              Mengerti
            </button>
          </div>
        </div>
      )}
    </>
  );
}

function App() {
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);      // pesan error saat gagal ambil data
  const [loading, setLoading] = useState(false); // true saat request sedang berjalan
  const [currentIndex, setCurrentIndex] = useState(0);
  const [paused, setPaused] = useState(false); // true saat slider foto sedang digeser
  const stripRef = useRef(null);               // strip thumbnail, untuk auto-scroll
  const dragRef = useRef({ aktif: false, x: 0, scroll: 0, geser: false, berakhir: 0 }); // status geser strip

  // Fungsi untuk mengambil data dari api_piket.php
  const fetchData = () => {
    // Path relatif agar bekerja di subfolder + no-store supaya data tidak ter-cache browser
    return fetch('./api_piket.php', { cache: 'no-store' })
      .then(res => {
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        return res.json();
      })
      .then(result => {
        setData(result);
        setError(null);
        // jaga indeks tetap valid kalau jumlah foto berubah (mis. ganti hari)
        setCurrentIndex(prev => (prev < result.photos.length ? prev : 0));
      })
      .catch(err => {
        console.error("Gagal mengambil data:", err);
        setError("Gagal memuat data absensi dari server.");
      })
      .finally(() => setLoading(false));
  };

  // Tombol "Coba Lagi": tandai sedang memuat lalu ambil data ulang
  const retryFetch = () => {
    setLoading(true);
    fetchData();
  };

  // ---- Slider strip thumbnail ----
  // Mulai geser strip pakai mouse/pen. Jari (touch) dibiarkan pakai swipe native
  // supaya scroll halaman ke atas-bawah tetap normal.
  const mulaiDragThumb = (e) => {
    if (e.pointerType === 'touch') return;
    const strip = stripRef.current;
    if (!strip) return;
    dragRef.current = { ...dragRef.current, aktif: true, x: e.clientX, scroll: strip.scrollLeft, geser: false };
    strip.classList.add('dragging');
    if (e.currentTarget.setPointerCapture) e.currentTarget.setPointerCapture(e.pointerId);
  };

  const jalanDragThumb = (e) => {
    const strip = stripRef.current;
    const drag = dragRef.current;
    if (!strip || !drag.aktif) return;
    const delta = e.clientX - drag.x;
    if (Math.abs(delta) > 4) drag.geser = true; // geseran > 4px dianggap drag, bukan klik
    strip.scrollLeft = drag.scroll - delta;
  };

  const selesaiDragThumb = (e) => {
    const strip = stripRef.current;
    if (strip) strip.classList.remove('dragging');
    if (dragRef.current.geser) dragRef.current.berakhir = e.timeStamp;
    dragRef.current.aktif = false;
  };

  // Tombol ◀ / ▶: geser strip thumbnail beberapa kartu sekaligus
  const geserThumbnail = (arah) => {
    const strip = stripRef.current;
    if (!strip) return;
    const kartu = strip.firstElementChild;
    const langkah = kartu ? (kartu.clientWidth + 8) * 3 : strip.clientWidth * 0.8;
    strip.scrollBy({ left: arah * langkah, behavior: 'smooth' });
  };

  // Klik thumbnail: diabaikan kalau barusan selesai menggeser strip (biar tidak salah ganti foto).
  // Perbandingan pakai e.timeStamp (satu clock dengan performance.now()) supaya bebas efek samping saat render.
  const pilihFoto = (i, e) => {
    if (e.timeStamp - dragRef.current.berakhir < 300) return;
    setCurrentIndex(i);
  };

  // Ambil data pertama kali dan auto-refresh setiap 1 menit
  useEffect(() => {
    fetchData();
    const interval = setInterval(fetchData, 60000);
    return () => clearInterval(interval);
  }, []);

  // Logika Slider Otomatis (berhenti dulu saat slider foto digeser manual)
  useEffect(() => {
    if (!data || data.photos.length === 0 || paused) return;
    const interval = setInterval(() => {
      setCurrentIndex((prevIndex) => (prevIndex + 1) % data.photos.length);
    }, 3000);
    return () => clearInterval(interval);
  }, [data, paused]);

  // Geser otomatis strip thumbnail supaya foto aktif selalu terlihat
  useEffect(() => {
    const strip = stripRef.current;
    if (!strip || !strip.children[currentIndex]) return;
    const kartu = strip.children[currentIndex];
    const target = kartu.offsetLeft - (strip.clientWidth - kartu.clientWidth) / 2;
    if (typeof strip.scrollTo === 'function') {
      strip.scrollTo({ left: Math.max(0, target), behavior: 'smooth' });
    }
  }, [currentIndex]);

  // Lepas status pause walau jari / mouse dilepas di luar slider
  useEffect(() => {
    if (!paused) return;
    const lepas = () => setPaused(false);
    window.addEventListener('pointerup', lepas);
    window.addEventListener('pointercancel', lepas);
    return () => {
      window.removeEventListener('pointerup', lepas);
      window.removeEventListener('pointercancel', lepas);
    };
  }, [paused]);

  // Tampilan awal: spinner saat memuat, kartu error + tombol coba lagi kalau gagal
  if (!data) {
    if (error) {
      return (
        <div className="flex flex-col items-center justify-center min-h-[60vh] gap-3 px-6 text-center">
          <span className="text-3xl">⚠️</span>
          <p className="text-sm font-semibold text-red-600">{error}</p>
          <button
            type="button"
            onClick={retryFetch}
            disabled={loading}
            className="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-bold shadow-sm active:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed"
          >
            {loading ? 'Memuat...' : 'Coba Lagi'}
          </button>
        </div>
      );
    }

    return (
      <div className="flex flex-col items-center justify-center min-h-[60vh] gap-3 text-gray-500">
        <div className="w-9 h-9 border-4 border-blue-500 border-t-transparent rounded-full animate-spin"></div>
        <p className="text-sm font-medium">Memuat data absensi...</p>
      </div>
    );
  }

  const total = data.photos.length; // jumlah foto yang tampil (1 hari terakhir)

  // Dasar perhitungan persentase rekap: seluruh siswa yang sudah absen hari ini
  const rekap = data.rekap;
  const totalSiswa = rekap.hadir + rekap.izin + rekap.sakit + rekap.alfa + rekap.pkl;

  // Siswa PKL dianggap HADIR -> persentase kehadiran memakai hadir efektif (Hadir + PKL)
  const hadirEfektif = rekap.hadir + rekap.pkl;
  const persenHadir = persenDari(hadirEfektif, totalSiswa);

  return (
    <div className="app-wrapper min-h-screen pb-10 bg-slate-50">
      {/* APP BAR HEADER (Android Native Style) */}
      <header className="mobile-appbar sticky top-0 z-30 bg-white/95 backdrop-blur-md shadow-sm border-b border-gray-100 px-4 py-3 sm:py-4 mb-2 sm:mb-6">
        <div className="max-w-7xl mx-auto flex items-center justify-between">
          <div className="flex items-center gap-2 sm:gap-3">
            <span className="text-xl sm:text-2xl">📋</span>
            <div>
              <h1 className="font-bold text-base sm:text-2xl text-gray-900 tracking-tight leading-tight">
                DISPLAY ABSENSI HARI INI
              </h1>
              <p className="text-xs text-gray-500 font-medium sm:hidden">
                📅 {data.tanggal}
              </p>
            </div>
          </div>
          <div className="flex items-center gap-2">
            <TombolInstall />
            <span className="hidden sm:inline-block px-3 py-1 bg-blue-50 text-blue-700 text-xs font-semibold rounded-full border border-blue-200">
              {data.tanggal}
            </span>
          </div>
        </div>
      </header>

      <main className="max-w-7xl mx-auto px-0 sm:px-5">
        {/* PERINGATAN: refresh latar gagal, data lama masih ditampilkan */}
        {error && (
          <div className="mx-3 sm:mx-0 mb-2 sm:mb-4 flex items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 px-3 py-2.5">
            <p className="text-[11px] sm:text-sm font-semibold text-red-700 leading-snug">
              ⚠️ {error} Data di bawah ini masih dari pengambilan terakhir.
            </p>
            <button
              type="button"
              onClick={retryFetch}
              disabled={loading}
              className="shrink-0 rounded-lg bg-red-600 px-3 py-1.5 text-[11px] sm:text-xs font-bold text-white active:bg-red-700 disabled:opacity-60 disabled:cursor-not-allowed"
            >
              {loading ? 'Memuat...' : 'Coba Lagi'}
            </button>
          </div>
        )}

        {/* HERO FOTO SLIDER (FULL WIDTH SELEBAR HP) */}
        <section className="hero-slider-section w-full sm:rounded-2xl overflow-hidden bg-black shadow-sm sm:shadow-lg">
          <div className="w-full relative pt-[72%] sm:pt-[45%]">
            {data.photos.length > 0 ? (
              <>
                {data.photos.map((foto, i) => (
                  <img 
                    key={i} 
                    src={`../${foto}`} 
                    className={`slider-img absolute top-0 left-0 w-full h-full object-cover transition-opacity duration-500 ${i === currentIndex ? 'active' : ''}`} 
                    alt="Foto Kelas"
                  />
                ))}
                
                {/* Badge tanggal foto (slider & thumbnail hanya memuat foto 1 hari terakhir) */}
                <div className="absolute top-2.5 left-3 bg-black/60 backdrop-blur-sm text-white px-2.5 py-0.5 rounded-full text-[11px] font-semibold tracking-wider">
                  📸 {data.fotoTanggal || data.tanggal} · {data.photos.length} foto
                </div>

                {/* Indikator Angka Slide di pojok foto */}
                <div className="absolute bottom-2.5 right-3 bg-black/60 backdrop-blur-sm text-white px-2.5 py-0.5 rounded-full text-[11px] font-semibold tracking-wider">
                  {currentIndex + 1} / {data.photos.length}
                </div>
              </>
            ) : (
              <div className="text-white text-center absolute top-1/2 w-full -translate-y-1/2 text-sm">
                Belum ada foto kelas yang diunggah.
              </div>
            )}
          </div>
        </section>

        {/* SLIDER THUMBNAIL: bisa digeser (drag mouse / swipe jari) + tombol ◀ ▶ */}
        {total > 0 && (
          <div className="thumbnail-slider flex items-center gap-1 sm:gap-2 px-2 sm:px-0">
            <button
              type="button"
              onClick={() => geserThumbnail(-1)}
              className="thumbnail-nav shrink-0 w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-white border border-gray-200 shadow-sm text-gray-600 font-bold flex items-center justify-center active:bg-gray-100"
              aria-label="Geser thumbnail ke kiri"
              title="Geser thumbnail ke kiri"
            >
              ◀
            </button>

            <div
              ref={stripRef}
              onPointerDown={mulaiDragThumb}
              onPointerMove={jalanDragThumb}
              onPointerUp={selesaiDragThumb}
              onPointerCancel={selesaiDragThumb}
              className="thumbnail-strip flex-1 min-w-0 py-2.5 sm:py-3 flex gap-2 overflow-x-auto no-scrollbar"
            >
              {data.photos.map((thumb, i) => (
                <div 
                  key={i} 
                  onClick={(e) => pilihFoto(i, e)}
                  className={`thumbnail-card shrink-0 cursor-pointer rounded-lg overflow-hidden transition-all duration-200 ${
                    i === currentIndex 
                      ? 'ring-2 ring-blue-600 ring-offset-2 scale-105 shadow-md' 
                      : 'opacity-50 hover:opacity-80'
                  }`}
                >
                  <img 
                    src={`../${thumb}`} 
                    className="w-14 h-10 sm:w-24 sm:h-16 object-cover" 
                    alt={`Thumbnail ${i+1}`}
                    draggable="false"
                  />
                </div>
              ))}
            </div>

            <button
              type="button"
              onClick={() => geserThumbnail(1)}
              className="thumbnail-nav shrink-0 w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-white border border-gray-200 shadow-sm text-gray-600 font-bold flex items-center justify-center active:bg-gray-100"
              aria-label="Geser thumbnail ke kanan"
              title="Geser thumbnail ke kanan"
            >
              ▶
            </button>
          </div>
        )}

        {/* SLIDER HORISONTAL UNTUK MENGGESER FOTO (di bawah thumbnail) */}
        {total > 1 && (
          <div className="photo-scrubber px-3 sm:px-0 pb-1 sm:pb-2.5">
            <div className="flex items-center gap-3">
              <span className="text-[11px] font-bold text-gray-400 tabular-nums">1</span>
              <input
                type="range"
                min="0"
                max={total - 1}
                step="1"
                value={currentIndex}
                onChange={(e) => setCurrentIndex(Number(e.target.value))}
                onPointerDown={() => setPaused(true)}
                className="photo-range flex-1"
                aria-label="Geser untuk berpindah foto"
                title="Geser untuk berpindah foto"
              />
              <span className="text-[11px] font-bold text-gray-400 tabular-nums">{total}</span>
            </div>
            <p className="text-[11px] text-gray-500 font-medium text-center mt-0.5">
              Geser slider untuk pindah foto ({currentIndex + 1}/{total})
            </p>
          </div>
        )}

        {/* CONTENT DENGAN PADDING MOBILE */}
        <div className="px-3 sm:px-0 space-y-5 sm:space-y-10 mt-1 sm:mt-6">
          {/* REKAPITULASI ABSENSI */}
          <section className="rekap-section">
            <div className="flex items-center justify-between mb-2.5">
              <h2 className="text-base sm:text-xl font-bold text-gray-800 flex items-center gap-2">
                <span>📊</span> Rekapitulasi Absensi
              </h2>
              <span className="text-xs text-gray-500 hidden sm:inline">Hari Ini ({data.tanggal})</span>
            </div>

            <div className="grid grid-cols-3 sm:grid-cols-6 gap-2 sm:gap-4">
              <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 text-center border-t-3 sm:border-t-4 border-green-500">
                <p className="text-[11px] sm:text-xs font-bold uppercase text-gray-500 mb-0.5">Hadir</p>
                <h3 className="text-xl sm:text-2xl font-black text-green-600">{rekap.hadir}</h3>
                <p className="text-[10px] sm:text-xs font-semibold text-gray-400 mt-0.5 tabular-nums">{persenDari(rekap.hadir, totalSiswa)}% dari total</p>
              </div>
              <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 text-center border-t-3 sm:border-t-4 border-yellow-500">
                <p className="text-[11px] sm:text-xs font-bold uppercase text-gray-500 mb-0.5">Izin</p>
                <h3 className="text-xl sm:text-2xl font-black text-yellow-600">{rekap.izin}</h3>
                <p className="text-[10px] sm:text-xs font-semibold text-gray-400 mt-0.5 tabular-nums">{persenDari(rekap.izin, totalSiswa)}% dari total</p>
              </div>
              <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 text-center border-t-3 sm:border-t-4 border-cyan-500">
                <p className="text-[11px] sm:text-xs font-bold uppercase text-gray-500 mb-0.5">Sakit</p>
                <h3 className="text-xl sm:text-2xl font-black text-cyan-600">{rekap.sakit}</h3>
                <p className="text-[10px] sm:text-xs font-semibold text-gray-400 mt-0.5 tabular-nums">{persenDari(rekap.sakit, totalSiswa)}% dari total</p>
              </div>
              <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 text-center border-t-3 sm:border-t-4 border-red-500">
                <p className="text-[11px] sm:text-xs font-bold uppercase text-gray-500 mb-0.5">Alfa</p>
                <h3 className="text-xl sm:text-2xl font-black text-red-600">{rekap.alfa}</h3>
                <p className="text-[10px] sm:text-xs font-semibold text-gray-400 mt-0.5 tabular-nums">{persenDari(rekap.alfa, totalSiswa)}% dari total</p>
              </div>
              <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 text-center border-t-3 sm:border-t-4 border-blue-500">
                <p className="text-[11px] sm:text-xs font-bold uppercase text-gray-500 mb-0.5">PKL</p>
                <h3 className="text-xl sm:text-2xl font-black text-blue-600">{rekap.pkl}</h3>
                <p className="text-[10px] sm:text-xs font-semibold text-gray-400 mt-0.5 tabular-nums">{persenDari(rekap.pkl, totalSiswa)}% dari total</p>
              </div>
              <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 text-center border-t-3 sm:border-t-4 border-gray-800">
                <p className="text-[11px] sm:text-xs font-bold uppercase text-gray-500 mb-0.5">Persen</p>
                <h3 className="text-xl sm:text-2xl font-black text-gray-800">{persenHadir}%</h3>
                <p className="text-[10px] sm:text-xs font-semibold text-gray-400 mt-0.5 tabular-nums">hadir + pkl ÷ total</p>
              </div>
            </div>

            {/* PERHITUNGAN PERSENTASE (rumus + angka nyata hari ini) */}
            <div className="rekap-perhitungan mt-2.5 sm:mt-4 rounded-xl bg-white shadow-sm border border-gray-100 p-3 sm:p-4">
              <h3 className="text-xs sm:text-sm font-bold text-gray-700 flex items-center gap-1.5 mb-2">
                <span>🧮</span> Perhitungan Persentase
              </h3>
              <p className="text-[11px] sm:text-sm font-semibold text-gray-600 leading-snug">
                Persentase Hadir = ((Hadir + PKL) ÷ Total Siswa Absen) × 100
              </p>
              <p className="text-[11px] sm:text-sm font-black text-gray-800 mt-1 tabular-nums">
                = (({rekap.hadir} + {rekap.pkl}) ÷ {totalSiswa}) × 100 = {persenHadir}%
              </p>
              <p className="text-[10px] sm:text-xs font-semibold text-blue-700 mt-1 leading-snug tabular-nums">
                Siswa PKL dianggap HADIR → Hadir efektif = Hadir + PKL = {rekap.hadir} + {rekap.pkl} = {hadirEfektif} siswa
              </p>
              <p className="text-[10px] sm:text-xs font-medium text-gray-500 mt-1 leading-snug tabular-nums">
                Total Siswa Absen = Hadir + Izin + Sakit + Alfa + PKL
                = {rekap.hadir} + {rekap.izin} + {rekap.sakit} + {rekap.alfa} + {rekap.pkl} = {totalSiswa} siswa
              </p>
              {totalSiswa === 0 && (
                <p className="text-[10px] sm:text-xs font-medium text-gray-400 mt-1">
                  Belum ada absensi yang masuk hari ini, sehingga semua persentase dihitung 0%.
                </p>
              )}
            </div>
          </section>

          {/* KELAS BELUM ABSEN (CARD DI HP, TABEL DI DESKTOP) */}
          <section className="kelas-belum-section">
            <div className="flex items-center justify-between mb-3">
              <h2 className="text-base sm:text-xl font-bold text-gray-800 flex items-center gap-1.5 sm:gap-2">
                <span>🚨</span> Kelas Belum Kirim Absen
              </h2>
              <span className="px-2.5 py-0.5 bg-red-100 text-red-700 text-[11px] sm:text-xs font-bold rounded-full">
                {data.kelasBelum.length} Kelas
              </span>
            </div>

            {data.kelasBelum.length > 0 ? (
              <>
                {/* Tampilan HP: Card List bergaya Android App */}
                <div className="block sm:hidden space-y-2">
                  {data.kelasBelum.map((item, index) => (
                    <div 
                      key={index} 
                      className="bg-white rounded-xl p-3 shadow-xs border border-gray-100 flex items-center justify-between gap-3"
                    >
                      <div className="flex items-center gap-2.5 min-w-0">
                        <span className="w-6 h-6 shrink-0 rounded-full bg-red-50 text-red-600 font-bold text-xs flex items-center justify-center">
                          {index + 1}
                        </span>
                        <div className="min-w-0">
                          <h4 className="font-bold text-sm text-gray-900 truncate uppercase">
                            {item.nama_kelas}
                          </h4>
                          <p className="text-xs text-gray-500 truncate mt-0.5">
                            👤 {item.wali_kelas}
                          </p>
                        </div>
                      </div>

                      <div className="text-right shrink-0">
                        <span className="inline-block bg-red-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-md uppercase tracking-wider">
                          Belum Absen
                        </span>
                        <p className="text-[11px] text-gray-500 mt-1 font-medium">
                          👥 {item.jumlah_siswa} Siswa
                        </p>
                      </div>
                    </div>
                  ))}
                </div>

                {/* Tampilan Desktop: Tabel Lengkap */}
                <div className="hidden sm:block w-full overflow-x-auto shadow-md rounded-xl">
                  <table className="w-full border-collapse bg-white">
                    <thead>
                      <tr>
                        <th className="px-4 py-3 bg-red-100 text-red-800 font-bold text-center">No</th>
                        <th className="px-4 py-3 bg-red-100 text-red-800 font-bold text-center">Kelas</th>
                        <th className="px-4 py-3 bg-red-100 text-red-800 font-bold text-center">Wali Kelas</th>
                        <th className="px-4 py-3 bg-red-100 text-red-800 font-bold text-center">Jumlah Siswa</th>
                        <th className="px-4 py-3 bg-red-100 text-red-800 font-bold text-center">Status</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.kelasBelum.map((item, index) => (
                        <tr key={index} className="hover:bg-gray-50 border-b border-gray-100">
                          <td className="px-4 py-3 text-center font-bold text-gray-600">{index + 1}</td>
                          <td className="px-4 py-3 font-bold text-gray-900 uppercase">{item.nama_kelas}</td>
                          <td className="px-4 py-3 text-gray-700">{item.wali_kelas}</td>
                          <td className="px-4 py-3 text-center text-gray-700">{item.jumlah_siswa}</td>
                          <td className="px-4 py-3 text-center">
                            <span className="bg-red-500 text-white px-3 py-1 rounded-full text-xs font-bold tracking-wider">
                              BELUM ABSEN
                            </span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </>
            ) : (
              <div className="bg-white rounded-xl p-6 text-center shadow-sm border border-green-100">
                <span className="text-3xl block mb-2">🎉</span>
                <p className="text-green-700 font-bold text-sm sm:text-base">
                  Semua kelas sudah mengirim absen hari ini!
                </p>
              </div>
            )}
          </section>
        </div>
      </main>
    </div>
  );
}

export default App;