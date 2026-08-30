# Laporan Audit Menyeluruh RMS dan Penggajian

Tanggal audit: 23 Agustus 2026  
Peran audit: HRD, Quality Assurance, dan Software Engineer  
Status keputusan: **BELUM LAYAK dinyatakan siap operasional/publikasi tanpa perbaikan**

## 1. Batasan dan integritas audit

Audit hanya dilakukan pada proyek berikut:

- `D:\PROJECT TA\engine-rms` — `https://github.com/alvinaaulia/engine-rms`
- `D:\PROJECT TA\papa-website-public` — `https://github.com/alvinaaulia/papa-web`

Repositori `https://github.com/mascitradotcom/papa-website-v2` tidak diubah. Audit memakai basis data MySQL khusus pengujian `website_papa_v2_testing`; data produksi tidak digunakan. Konfigurasi pengujian sementara sudah dihapus dan kedua repositori yang diizinkan kembali bersih.

## 2. Ringkasan keputusan

Fondasi RMS tergolong kuat. Mesin aturan, workflow persetujuan, versioning, audit trail, perhitungan slip aktual, dan temporal replay berhasil melewati pengujian otomatis dan pengujian transaksi langsung. Nominal slip aktual juga presisi sampai dua angka desimal.

Namun, terdapat dua cacat prioritas tinggi yang membuat hasil belum aman disebut siap penuh:

1. Simulasi PHP menambahkan komponen potongan ke gaji, bukan menguranginya. Layar HRD dapat menampilkan nominal keputusan yang salah ketika Go engine tidak tersedia.
2. Penentuan tarif efektif memakai waktu aplikasi UTC, sementara bisnis memakai Asia/Bangkok. Tarif yang efektif “hari ini” dapat dianggap masih terjadwal pada jam-jam awal hari di Bangkok.

Dengan dua temuan tersebut, klaim artikel bahwa seluruh alur RMS sudah valid secara end-to-end belum aman. Sistem dapat menjadi layak setelah perbaikan, regression test, dan bukti validasi pakar dilampirkan.

## 3. Pengujian yang lulus

### Pengujian otomatis

- Go rule engine: seluruh paket `go test ./... -count=1` lulus.
- Laravel unit test: 46 test, 177 assertion, seluruhnya lulus.
- Integrasi nyata Laravel–Go: 26 test, 860 assertion, seluruhnya lulus.
- Full Laravel suite dengan Go engine aktif: 169 test, 1.638 assertion, seluruhnya lulus; tidak ada gagal atau dilewati.

### Alur langsung melalui antarmuka dan API

| Area | Hasil | Bukti utama |
|---|---|---|
| Login dan hak akses | Lulus | HRD membuat/mengajukan; direktur menyetujui; HRD mengaktifkan aturan. |
| Komponen gaji | Lulus | Komponen earning dan deduction berhasil dibuat dan tersedia pada rule builder. |
| Katalog kunci tarif | Lulus | Kunci lowercase, tipe komponen, dan satuan IDR tervalidasi. |
| Master tarif | Lulus bersyarat | Input format Indonesia tersimpan tepat; workflow submit/approve/version berjalan. Terdampak cacat zona waktu. |
| Builder aturan | Lulus bersyarat | Kondisi, formula, target komponen, validasi sintaks, submit, approve, dan activate berjalan. Simulasi fallback bermasalah untuk deduction. |
| Slip gaji aktual | Lulus | Earning ditambah, deduction dikurangi, duplikasi slip ditolak. |
| Audit trail | Lulus | Create, submit, approve, activate, execute, rate version, dan payslip create tercatat. |
| Temporal manifest/replay | Lulus | Manifest `VERIFIED`; strict replay `MATCHED`. |
| Pajak | Lulus pada tes integrasi | Formula taxable/non-taxable dan tarif pajak menghasilkan nominal sesuai golden test. |

## 4. Rekonsiliasi nominal langsung

Skenario transaksi aktual untuk karyawan uji:

- Gaji pokok: Rp5.000.000,00
- Earning dari `rates.audit_bonus_amount`: Rp123.456,78
- Deduction dari `rates.audit_deduction_amount`: Rp23.456,79
- Pajak: Rp0,00

Perhitungan yang seharusnya:

`Rp5.000.000,00 + Rp123.456,78 - Rp23.456,79 = Rp5.099.999,99`

Hasil sistem pada slip aktual:

- Gross salary: `5123456.78`
- Total deductions: `23456.79`
- Net salary: `5099999.99`

Kesimpulan: perhitungan payroll aktual **tepat**, tanpa selisih satu sen. Detail API, manifest, dan strict replay memberikan hasil konsisten. Sistem juga menolak pembuatan slip kedua untuk karyawan dan periode yang sama dengan respons validasi 422.

Golden test lain juga lulus: gaji pokok Rp7.500.000 + earning Rp6.000 − potongan keterlambatan Rp700.000 − pajak Rp375.000 = net Rp6.431.000.

## 5. Temuan audit

### P1 — wajib diperbaiki sebelum dinyatakan siap

#### RMS-01: Potongan ditambahkan pada simulasi PHP

Reproduksi langsung:

- Gaji dasar simulasi: Rp5.000.000
- Potongan: Rp23.456,79
- Layar menampilkan total setelah simulasi: Rp5.023.457
- Seharusnya: Rp4.976.543,21

Akar masalah berada pada fallback PHP. Semua komponen dijumlahkan ke gross salary dan `total_deductions` dipaksa `0`. Kode terkait: `RuleController.php` baris 2987–2997. Slip gaji aktual tidak terkena cacat ini, tetapi HRD dapat menyetujui aturan berdasarkan preview yang salah.

Perbaikan minimum:

- Kirim/pakai `component_types` pada fallback.
- Pisahkan earning dan deduction.
- Hitung `gross = basic + earnings`, `net = gross - deductions`.
- Tambahkan browser/integration test yang memaksa Go engine mati dan menguji earning serta deduction.
- Tampilkan peringatan tegas atau blokir persetujuan ketika simulasi menggunakan fallback yang belum ekuivalen.

#### RMS-02: Batas hari tarif memakai zona waktu yang tidak konsisten

Pada 23 Agustus sekitar 03:32 Asia/Bangkok, tarif dengan tanggal efektif 23 Agustus disetujui tetapi berstatus `SCHEDULED`, dan simulasi menyatakan tidak ada versi aktif. Waktu keputusan di layar tercatat 22 Agustus sekitar 20:32, yaitu UTC.

Akar masalah: zona waktu aplikasi default adalah UTC (`config/app.php` baris 73), sedangkan zona waktu bisnis payroll adalah Asia/Bangkok (`config/payroll.php` baris 14). Approval tarif memakai `now()` dan membandingkan awal hari pada zona waktu aplikasi (`RateSettingController.php` baris 426 dan 433–434).

Perbaikan minimum:

- Gunakan `now(config('payroll.business_timezone'))` untuk seluruh keputusan tanggal efektif RMS/payroll.
- Normalisasi timestamp tampilan ke zona bisnis.
- Tambahkan boundary test pada 00:00–06:59 Asia/Bangkok dan tepat saat pergantian hari.

### P2 — penting sebelum publikasi final

#### RMS-03: Tampilan rupiah membulatkan pecahan

Nilai `123456.78` tampil sebagai Rp123.457 dan `23456.79` sebagai Rp23.457 karena formatter memakai `maximumFractionDigits: 0` pada `simulation-results.js` baris 14–20 dan `add-rules.js` baris 287–293. Database dan payroll aktual tetap presisi, tetapi UI tidak memperlihatkan nilai sebenarnya.

Rekomendasi: tetapkan kebijakan resmi—IDR bulat atau dua desimal—lalu konsistenkan database, engine, API, slip, ekspor, dan seluruh UI. Jika mendukung dua desimal, tampilkan dua angka desimal.

#### RMS-04: Dashboard direktur tidak menghitung approval tarif

Saat dua tarif menunggu persetujuan, halaman approval tarif menampilkan dua item, tetapi dashboard direktur menampilkan total 0 dan hanya merinci aturan serta pajak. Risiko: approval tarif terlambat karena tidak terlihat pada indikator utama.

#### RMS-05: Deskripsi aturan hilang pada daftar persetujuan

Deskripsi yang diisi HRD tersimpan dalam `definition.meta.description`, tetapi daftar direktur menampilkan “Belum ada deskripsi aturan.” Detail aturan masih tersedia. Daftar harus membaca sumber metadata yang benar.

#### RMS-06: Validasi backend komponen lebih longgar daripada UI

Backend hanya mewajibkan string maksimum 50 dan kemudian mengubahnya menjadi huruf besar (`SalaryComponentController.php` baris 100–107). Pola kode kanonik tidak ditegakkan, dan deskripsi backend tidak memiliki batas 300 karakter seperti indikator UI. Request langsung dapat melewati aturan tampilan.

#### RMS-07: Nilai tarif dapat nullable di backend

Validasi menyatakan `rate_value` nullable (`RateSettingController.php` baris 861), walaupun UI mewajibkannya. Tahap approval tidak memvalidasi ulang keberadaan nominal. Ini membuka kemungkinan tarif kosong aktif melalui request non-UI.

#### RMS-08: Identitas nama versi historis membingungkan

Setelah membuat versi kedua, baris riwayat versi pertama ikut menampilkan nama versi terbaru. Nilai dan status versi tetap terjaga, tetapi label historis tidak faithful terhadap kondisi saat dibuat.

#### RMS-09: Indikator kualitas rule menghasilkan warning yang kurang relevan

Rule sederhana yang sah, misalnya nilai tetap dari master tarif, mendapat skor “Tidak biasa 73/100” karena tidak memakai variabel konteks utama. Warning berisiko membuat HRD menganggap aturan valid sebagai cacat. Skor perlu dibedakan antara “sederhana” dan “berisiko”.

#### RMS-10: Data awal jadwal kerja wajib tetapi tidak tersedia pada database baru

Pembuatan slip pertama ditolak karena jam masuk/pulang belum dikonfigurasi. Route dan halaman pengaturan tersedia, jadi ini bukan route hilang; namun instalasi baru membutuhkan langkah onboarding yang eksplisit atau seeder default. Setelah jadwal kerja uji diatur, payroll berjalan normal.

### P3 — peningkatan kualitas

- Pesan sukses form masih banyak memakai native browser alert; alur bekerja tetapi UX kurang rapi.
- Cakupan otomatis server sangat baik, tetapi browser E2E untuk form RMS hampir belum ada. Akibatnya cacat simulasi deduction, dashboard, dan deskripsi tidak terdeteksi full suite.
- Perlu test kontrak yang memastikan hasil Go engine dan PHP fallback identik untuk matriks earning, deduction, tax, rounding, dan tanggal efektif.

## 6. Penilaian dari tiga perspektif

### HRD

Workflow dan jejak persetujuan sudah mudah dipahami. Risiko utama adalah preview potongan yang salah dan indikator approval tarif yang tidak terlihat. Kedua hal ini dapat menyebabkan keputusan kompensasi keliru atau terlambat.

### Quality Assurance

Backend memiliki fondasi regression test yang kuat, tetapi test UI belum menutup jalur kritis. Minimal harus ada E2E untuk komponen → katalog kunci → tarif → rule → approve → activate → generate payslip → replay, termasuk engine unavailable dan pergantian tanggal.

### Software Engineering

Presisi desimal, versioning, idempotensi slip, audit trail, dan temporal replay sudah baik. Konsistensi zona waktu, kesetaraan fallback, dan kontrak validasi client/server harus diperketat sebelum rilis.

## 7. Gate kelayakan publikasi/operasional

Syarat minimum untuk mengubah status menjadi layak:

1. Perbaiki RMS-01 dan RMS-02.
2. Tambahkan regression test otomatis untuk kedua cacat tersebut.
3. Selesaikan RMS-03 sampai RMS-07 atau nyatakan batasannya secara eksplisit pada artikel.
4. Jalankan ulang full suite tanpa gagal, lalu ulangi skenario nominal langsung.
5. Lengkapi validasi domain oleh pakar HRD dan direktur. Audit ini adalah validasi teknis sistem, bukan pengganti validasi isi/domain.
6. Dalam artikel, lampirkan tabel traceability antara kebutuhan RMS, skenario uji, expected result, actual result, dan bukti audit.

Catatan: SINTA 3 adalah peringkat jurnal, bukan sertifikasi aplikasi. Kelayakan terbit akhirnya ditentukan scope jurnal, novelty, metodologi, validasi pakar, kualitas eksperimen, dan keputusan reviewer. Dari sisi bukti sistem, proyek ini memiliki dasar yang baik, tetapi belum aman diklaim sepenuhnya benar sebelum dua temuan P1 ditutup.

## 8. Kesimpulan akhir

**Yang sudah pass:** mesin aturan, mayoritas workflow RMS, persetujuan berjenjang, nominal payroll aktual, pajak pada integrasi, presisi desimal backend, pencegahan duplikasi, audit trail, versioning temporal, manifest, dan strict replay.

**Yang belum pass:** simulasi fallback untuk potongan dan konsistensi tanggal efektif lintas zona waktu.

**Yang masih kurang:** konsistensi tampilan nominal, indikator approval tarif, deskripsi aturan di daftar, validasi backend, fidelity label versi, onboarding jadwal kerja, dan browser E2E.

Keputusan audit: **belum siap dinyatakan final**, tetapi sudah dekat. Setelah dua P1 diperbaiki dan seluruh regression test kembali hijau, status dapat dinaikkan menjadi layak uji pakar/finalisasi artikel.
