# PAPA Web

PAPA adalah aplikasi Laravel untuk orkestrasi, otorisasi, audit, dan persistensi
yang dipasangkan dengan typed payroll rule engine `engine-rms`. Repositori
publik ini mendukung evaluasi yang dapat direproduksi untuk translasi rule,
eksekusi deterministik, persistensi payroll, dan temporal replay.

## Setup Lokal Aman

Gunakan database khusus pengujian. Jangan arahkan migration riset atau perintah
test ke data payroll operasional.

```bash
cp .env.example .env
composer install
npm ci
php artisan key:generate
php artisan migrate --env=testing --force
npm run build
```

File `.env` harus memakai nama database yang mengandung kata `test`, misalnya
`website_papa_v2_testing`. Atur `RULE_ENGINE_URL` dan
`RULE_ENGINE_INTERNAL_TOKEN` ke layanan Go terlindungi yang sama dengan yang
dipakai oleh test.

## Verifikasi

```bash
php artisan test --stop-on-failure
composer audit --locked
npm audit --package-lock-only --audit-level=high
npm run build
npm run test:browser
```

Gate browser menargetkan desktop Chromium pada viewport minimum yang didukung,
yaitu 1280 x 720. Pemeriksaan mencakup layout utama halaman login publik,
interaksi tampil/sembunyikan password, horizontal overflow, serta pelanggaran
WCAG 2 A/AA yang serius atau kritis. Layout mobile dan tablet berada di luar
cakupan UI yang didukung dan bukan bagian dari klaim publikasi. Browser cukup
diinstal sekali dengan `npx playwright install chromium`.

Bukti cross-language dan clean-environment dihasilkan dari paket pasangan
`engine-rms/differential_validation`. Setiap klaim publikasi harus memakai commit
engine dan web yang persis tercatat di run manifest.

## Batas Klaim Riset

Bukti menunjukkan kesesuaian deterministik terhadap frozen synthetic reference
policy. Bukti tersebut tidak secara mandiri mensertifikasi kepatuhan terhadap
kebijakan perusahaan tertentu, regulasi pajak, atau yurisdiksi hukum. Klaim
semacam itu harus mengacu pada paket review domain yang sudah selesai.

Lihat [README_RESEARCH.md](README_RESEARCH.md) untuk profil reproduksi ringkas.
Isu keamanan sebaiknya dilaporkan secara privat kepada pemilik repositori.

## Lisensi dan Ketersediaan Data

Source code tersedia di repositori ini dengan lisensi MIT. Data pengujian pada
paket riset pasangan bersifat sintetis; tidak ada data payroll karyawan
operasional yang diperlukan untuk reproduksi.
