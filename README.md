# Reproduksibilitas PAPA RMS TPR-IR

Repositori ini adalah paket review untuk artikel ilmiah tentang translasi
aturan penggajian bertipe dan validasi replay temporal pada RMS berbasis web
PAPA.

## Isi Paket

- `engine-rms/` berisi layanan aturan Go/GRULE, implementasi TPR-IR, pengujian
  semantik, dan paket differential validation yang sudah dibersihkan.
- `papa-web-public/` berisi source integrasi PAPA/RMS sisi Laravel.
- `evidence/` berisi laporan untuk reviewer, manifest, matriks batas klaim,
  material validasi domain, dan bukti temporal replay yang sudah dikurasi.
- `paper/` berisi file draft artikel.
- `MANIFEST.json` dan `MANIFEST.md` mencatat setiap file yang disertakan beserta
  checksum-nya.

## Batas Klaim

Bukti yang disertakan mendukung klaim teknis tentang validasi TPR-IR,
kesesuaian differential, temporal replay, provenance, dan reproduksi lintas
environment untuk artefak yang tercatat. Bukti ini tidak dengan sendirinya
membuktikan kebenaran resmi kebijakan penggajian perusahaan, pajak, atau aspek
legal di luar artefak yang direview. Status validasi domain adalah
`DOMAIN_VALIDATED_BY_HRD_DIRECTOR` untuk paket validasi HRD/direktur yang
tercatat.

## Tidak Disertakan

Paket ini sengaja tidak menyertakan secret lokal, folder dependency, cache hasil
generate, binary executable, backup database mentah, dan arsip mentah penuh
kasus temporal yang tidak diperlukan untuk review artikel biasa.
