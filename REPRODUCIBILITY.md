# Reproducibility Guide

This package is designed for article reviewers who need to inspect the source
code and evidence behind the paper claims.

## Main Review Path

1. Read `paper/` for the manuscript versions.
2. Read `evidence/differential-validation/CURRENT_EVIDENCE.md`.
3. Read `evidence/differential-validation/DIFFERENTIAL_VALIDATION_FINAL_REPORT_V4.md`.
4. Read `evidence/temporal-replay-v2/temporal-v2-20260811T085034Z-9e6b3f3c/TEMPORAL_REPLAY_FINAL_REPORT_V2.md`.
5. Read `evidence/differential-validation/DOMAIN_VALIDATION_STATUS.md`.
6. Inspect `MANIFEST.json` for file hashes.

## Rule Engine Checks

From `engine-rms/`, a reviewer can run the Go tests with:

```bash
go test ./... -count=1
```

The rule-engine code and tests are included directly in `engine-rms/`.
Generated caches, local binaries, and prior coverage outputs were excluded.

## Laravel Integration Checks

From `papa-web-public/`, install dependencies in the normal Laravel workflow:

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan test
```

The package includes `.env.example` only. It does not include a live `.env`,
database backup, `vendor/`, `node_modules/`, storage keys, or local cache files.

## Evidence Notes

The temporal replay evidence is curated for GitHub review. Full raw temporal
case archives can be regenerated or supplied separately if a journal asks for a
complete archival bundle. The included sample cases and manifests are intended
to keep the GitHub package readable while preserving the audit path for the
paper claims.
