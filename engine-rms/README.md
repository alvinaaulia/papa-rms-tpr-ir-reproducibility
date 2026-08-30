# RMS Typed Payroll Rule Engine

Layanan eksekusi Go/GRULE dan paket validasi yang dapat direproduksi untuk studi
typed payroll-rule IR dan temporal replay.

## Layanan Lokal

Kebutuhan: Go 1.26.6 atau lebih baru. Secara default, layanan hanya mendengarkan
pada `127.0.0.1:8081`.

```bash
export RULE_ENGINE_INTERNAL_TOKEN='replace-with-a-long-random-secret'
go run .
```

Konfigurasikan aplikasi Laravel dengan `RULE_ENGINE_INTERNAL_TOKEN` yang sama.
Atur `RULE_ENGINE_ADDR` hanya jika membutuhkan bind address berbeda. Deployment
non-loopback harus memakai token dan segmen jaringan yang terlindungi.

## Verifikasi

Gate unit/security cepat:

```bash
go test -short ./... -count=1 -timeout=3m
go vet ./...
go run golang.org/x/vuln/cmd/govulncheck@latest ./...
```

Gate integrasi cross-language membutuhkan repositori Laravel publik sebagai
sibling `../papa-website-public` dan dependency PHP sudah terpasang:

```bash
go test ./... -count=1 -timeout=10m
```

Smoke gate robustness/performance:

```bash
go test -run '^$' -fuzz '^FuzzExecuteHTTPTrustBoundary$' -fuzztime=10s -timeout=45s
go test -run '^$' -bench '^BenchmarkRuleEngineScale$' -benchtime=1x -benchmem -timeout=3m
```

Benchmark mencakup 1, 10, dan 50 rules. Skala yang lebih tinggi membutuhkan
protokol performance khusus dan bukan bagian dari klaim skalabilitas yang
didukung.

Artefak riset, schema, raw run manifest, dan skrip validasinya berada di
`differential_validation/`. Keputusan domain untuk artefak yang direview sudah
dicatat sebagai `DOMAIN_VALIDATED_BY_HRD_DIRECTOR`.

## Batas Klaim Riset

Bukti mendukung translasi/eksekusi deterministik dan replay untuk frozen
synthetic corpus. Bukti ini tidak dengan sendirinya menetapkan kebenaran legal
payroll atau pajak untuk setiap organisasi atau yurisdiksi.

## Ketersediaan Data

Source Go, bukti sintetis, dan source Laravel pasangan tersedia secara publik
pada identitas commit yang tercatat di setiap run manifest. Mulai dari
`differential_validation/CURRENT_EVIDENCE.md`; laporan historis dipertahankan
untuk provenance, tetapi bukan dasar klaim saat ini.
