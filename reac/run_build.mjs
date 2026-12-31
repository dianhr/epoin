// ============================================================
// Build helper e-poin (reac) -- dipakai karena `node`/`npm`
// tidak ada di PATH. Jalankan dengan Node bawaan VS Code:
//
//   cmd /c "set ELECTRON_RUN_AS_NODE=1 && ^
//     \"C:\Users\ACER\AppData\Local\Programs\Microsoft VS Code\Code.exe\" ^
//     \"C:\xampp\htdocs\epoin2025\reac\run_build.mjs\""
//
// Yang dilakukan:
//   1. index.html diroot ditulis ulang jadi template Vite
//      (entry /src/main.jsx) supaya benar-benar build dari SOURCE,
//      bukan men-fingerprint ulang bundle lama.
//   2. vite build          -> dist/
//   3. sinkron dist/       -> assets/ + index.html (yang dilayani Apache)
//   4. bersihkan file lama di assets/ yang tidak dipakai lagi.
// Kalau build gagal, index.html lama dikembalikan (tidak merusak situs).
// ============================================================
import { readFileSync, writeFileSync, copyFileSync, existsSync, readdirSync, unlinkSync, statSync } from 'node:fs';
import { join } from 'node:path';

const ROOT = 'C:/xampp/htdocs/epoin2025/reac';
const indexPath = join(ROOT, 'index.html');
const distDir = join(ROOT, 'dist');
const distAssets = join(distDir, 'assets');
const outAssets = join(ROOT, 'assets');

const TEMPLATE = `<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />
    <title>Display Absensi Piket</title>
    <link rel="manifest" href="/manifest.json" />
    <meta name="theme-color" content="#ffffff" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="default" />
    <meta name="apple-mobile-web-app-title" content="Absensi Piket" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png" />
  </head>
  <body>
    <div id="root"></div>
    <script type="module" src="/src/main.jsx"></script>
  </body>
</html>
`;

process.chdir(ROOT);
const backup = existsSync(indexPath) ? readFileSync(indexPath, 'utf8') : null;
let sukses = false;

try {
  writeFileSync(indexPath, TEMPLATE);
  const { build } = await import('file:///C:/xampp/htdocs/epoin2025/reac/node_modules/vite/dist/node/index.js');
  await build({ root: ROOT });

  // ---- sinkron ke folder yang dilayani Apache ----
  for (const nama of readdirSync(distAssets)) {
    copyFileSync(join(distAssets, nama), join(outAssets, nama));
  }
  // file root dari public/ (manifest.json, sw.js, ikon PWA, dll)
  for (const nama of readdirSync(distDir)) {
    if (statSync(join(distDir, nama)).isFile()) {
      copyFileSync(join(distDir, nama), join(ROOT, nama));
    }
  }
  const htmlBaru = readFileSync(join(distDir, 'index.html'), 'utf8');
  writeFileSync(indexPath, htmlBaru);

  // hapus bundle lama yang sudah tidak dirujuk index.html
  for (const nama of readdirSync(outAssets)) {
    if (!htmlBaru.includes('assets/' + nama)) {
      unlinkSync(join(outAssets, nama));
      console.log('hapus file lama: assets/' + nama);
    }
  }
  sukses = true;
  console.log('SYNC OK -> index.html + assets/');
} finally {
  if (!sukses && backup !== null) {
    writeFileSync(indexPath, backup);
    console.log('BUILD GAGAL: index.html lama dikembalikan');
  }
}
