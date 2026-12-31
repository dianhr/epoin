// ============================================================
// Service Worker PWA - Display Absensi Piket (folder reac)
// Strategi:
//   - Navigasi halaman (SPA) : network-first, cache sebagai cadangan offline
//   - api_piket.php          : network-first supaya data tidak pernah basi
//   - Foto kelas & gambar    : cache-first (nama file unik per timestamp)
//   - Aset statis ber-hash   : cache-first
//   - Cache foto/data diberi tanggal -> otomatis dibersihkan keesokan harinya
// ============================================================
const VERSI = 'piket-reac-v1';
const CACHE_APP = `app-${VERSI}`;

const tanggalHariIni = () => {
  const d = new Date();
  const p = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
};
const CACHE_FOTO = () => `foto-${tanggalHariIni()}`;
const CACHE_DATA = () => `data-${tanggalHariIni()}`;

// Berkas inti yang di-cache saat install
const ASET_AWAL = [
  './',
  './index.html',
  './manifest.json',
  './favicon.svg',
  './icon-192.png',
  './icon-512.png',
  './apple-touch-icon.png',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_APP).then((cache) =>
      // ditambah satu per satu: 1 berkas gagal tidak menggagalkan seluruhnya
      Promise.allSettled(ASET_AWAL.map((url) => cache.add(url)))
    )
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  const diizinkan = [CACHE_APP, CACHE_FOTO(), CACHE_DATA()];
  event.waitUntil(
    caches
      .keys()
      .then((keys) =>
        Promise.all(keys.filter((k) => !diizinkan.includes(k)).map((k) => caches.delete(k)))
      )
      .then(() => self.clients.claim())
  );
});

// Network-first: jaringan dulu, kalau mati pakai simpanan cache
async function networkFirst(req, namaCache) {
  try {
    const res = await fetch(req);
    if (res && res.ok) {
      const cache = await caches.open(namaCache);
      cache.put(req, res.clone());
    }
    return res;
  } catch (err) {
    const tersimpan = await caches.match(req);
    if (tersimpan) return tersimpan;
    if (req.mode === 'navigate') {
      const beranda = await caches.match('./index.html');
      if (beranda) return beranda;
    }
    return new Response('Tidak ada koneksi ke server.', { status: 503, statusText: 'Offline' });
  }
}

// Cache-first: simpanan dulu, kalau belum ada baru ambil dari jaringan
async function cacheFirst(req, namaCache) {
  const tersimpan = await caches.match(req);
  if (tersimpan) return tersimpan;
  try {
    const res = await fetch(req);
    if (res && res.ok) {
      const cache = await caches.open(namaCache);
      cache.put(req, res.clone());
    }
    return res;
  } catch (err) {
    return new Response('', { status: 503, statusText: 'Offline' });
  }
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);

  // Muat halaman: coba jaringan dulu supaya build terbaru langsung terpakai
  if (req.mode === 'navigate') {
    event.respondWith(networkFirst(req, CACHE_APP));
    return;
  }

  // Data absensi: selalu jaringan dulu, cache hanya untuk offline
  if (url.pathname.endsWith('api_piket.php')) {
    event.respondWith(networkFirst(req, CACHE_DATA()));
    return;
  }

  // Gambar (foto kelas, ikon): cache-first
  if (req.destination === 'image') {
    event.respondWith(cacheFirst(req, CACHE_FOTO()));
    return;
  }

  // Aset statis same-origin (js/css/manifest/dll): cache-first
  if (url.origin === self.location.origin) {
    event.respondWith(cacheFirst(req, CACHE_APP));
  }
});
