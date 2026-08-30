# Profil Reproduksi Riset

Aplikasi Laravel ini adalah sisi orkestrasi dan persistensi untuk studi typed
payroll-rule IR dan temporal replay. Pasangkan dengan repositori `engine-rms`
pada revisi persis yang tercatat di manifest run evidence.

## Konfigurasi Lokal yang Diperlukan

Gunakan database khusus pengujian. Jangan menjalankan migration riset atau
refresh test yang bersifat destruktif terhadap data payroll operasional.

```dotenv
APP_ENV=testing
DB_DATABASE=website_papa_v2_testing
RULE_ENGINE_URL=http://127.0.0.1:8081
RULE_ENGINE_INTERNAL_TOKEN=replace-with-the-same-long-random-secret
RULE_ENGINE_CONNECT_TIMEOUT_SECONDS=2
RULE_ENGINE_TIMEOUT_SECONDS=10
```

## Gate Verifikasi

```bash
composer install
php artisan migrate --env=testing --force
php artisan test tests/Unit --stop-on-failure
php artisan test tests/Feature/RuleVersionActionWorkflowTest.php --stop-on-failure
php artisan test --stop-on-failure
composer audit --locked
npm audit --package-lock-only --audit-level=high
npm run build
npm run test:browser
```

Perintah terakhir membutuhkan MySQL dan dapat menjalankan pengujian integrasi
terhadap layanan Go. Layanan Go harus memakai token internal yang sama.

Pengujian browser mencakup halaman login publik pada desktop Chromium dengan
viewport minimum yang didukung, yaitu 1280 x 720. Pengujian ini memeriksa layout
desktop utama, horizontal overflow, interaksi tombol tampil/sembunyikan password,
serta menolak temuan WCAG 2 A/AA yang serius atau kritis. Layout mobile dan
tablet berada di luar cakupan UI yang didukung dan tidak termasuk dalam klaim
riset.

## Gate Validasi Domain

Kecocokan teknis tidak otomatis menjadi persetujuan payroll/pajak yang
otoritatif. Paket review domain sudah dicatat sebagai
`DOMAIN_VALIDATED_BY_HRD_DIRECTOR` untuk artefak yang direview. Expected output
tetap tidak boleh diedit hanya untuk memperoleh status approve.
