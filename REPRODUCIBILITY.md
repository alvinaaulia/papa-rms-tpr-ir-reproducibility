# Panduan Reproduksibilitas

Paket ini disiapkan untuk reviewer artikel yang perlu memeriksa source code dan
bukti di balik klaim artikel.

## Alur Review Utama

1. Buka `paper/` untuk melihat versi artikel.
2. Baca `evidence/differential-validation/CURRENT_EVIDENCE.md`.
3. Baca `evidence/differential-validation/DIFFERENTIAL_VALIDATION_FINAL_REPORT_V4.md`.
4. Baca `evidence/temporal-replay-v2/temporal-v2-20260811T085034Z-9e6b3f3c/TEMPORAL_REPLAY_FINAL_REPORT_V2.md`.
5. Baca `evidence/differential-validation/DOMAIN_VALIDATION_STATUS.md`.
6. Periksa `MANIFEST.json` untuk hash setiap file.

## Pemeriksaan Rule Engine

Dari folder `engine-rms/`, reviewer dapat menjalankan pengujian Go dengan:

```bash
go test ./... -count=1
```

Kode rule engine dan pengujiannya disertakan langsung di `engine-rms/`. Cache
hasil generate, binary lokal, dan output coverage sebelumnya tidak disertakan.

## Pemeriksaan Integrasi Laravel

Dari folder `papa-web-public/`, dependency dapat dipasang mengikuti alur Laravel
yang umum:

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan test
```

Paket ini hanya menyertakan `.env.example`. Paket tidak menyertakan `.env`
aktif, backup database, `vendor/`, `node_modules/`, kunci storage, atau file
cache lokal.

## Catatan Bukti

Bukti temporal replay sudah dikurasi untuk review melalui GitHub. Arsip mentah
penuh untuk kasus temporal dapat digenerate ulang atau disediakan terpisah jika
jurnal meminta bundle arsip lengkap. Sample case dan manifest yang disertakan
ditujukan agar paket GitHub tetap mudah dibaca tanpa memutus jalur audit untuk
klaim artikel.
