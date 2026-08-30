# RMS Remediation Report

Date: 23 August 2026  
Repository: `https://github.com/alvinaaulia/papa-web`  
Branch: `feature/sinta3-system-readiness-20260812`

## Decision

All findings recorded in the 23 August RMS audit have been addressed. The current build passes technical verification for the audited RMS and payroll scope. Domain validation by HRD and director remains a separate research activity.

## Closed findings

| Finding | Resolution | Verification |
|---|---|---|
| PHP fallback added deductions | Fallback now classifies EARNING and DEDUCTION exactly like the Go summary contract. | Rp5,000,000.00 − Rp23,456.79 = Rp4,976,543.21. |
| UTC/business-day mismatch | Rate and tax effective-date decisions use the payroll business timezone; application defaults to Asia/Bangkok. | Same-day rate at 03:32 Bangkok activates even when UTC is still the previous date. |
| Decimal values hidden in UI | RMS money formatting shows two fractional digits. | Rp123,456.78 and Rp23,456.79 remain visible without rounding to whole rupiah. |
| Pending rate missing from director dashboard | Pending rate totals are included in the headline and breakdown. | Dashboard regression test verifies `Tarif: 1`. |
| Rule description missing | Approval list reads `definition.meta.description` from the relevant version. | Director approval regression test. |
| Component API validation too loose | Backend normalizes uppercase and enforces canonical code plus 300-character description limit. | Invalid code and overlong-description API tests. |
| Nullable operational rate | Rate value is required on create/update and checked again on submit/approve. | Form/API and legacy-null regression tests. |
| Historical version name changed visually | Each row renders its own persisted `rate_name`. | Two-version history regression test. |
| Flat-rate rule received misleading warning | A valid formula made only from available configured rates is treated as a legitimate fixed-rate rule. | Browser semantic-guidance test. |
| Fresh database lacked a work schedule | Idempotent default schedule seeder adds Mon–Fri 08:00–17:00 and weekend non-working days. | Seeder run twice still produces exactly seven rows. |
| Configuration expiry was not scheduled | `payroll:expire-configurations` runs daily at 00:05 in the payroll business timezone. | `artisan schedule:list` registration check. |
| Native blocking alerts in RMS | RMS pages now display accessible, non-blocking feedback that survives immediate redirects. | Browser test confirms no native dialog opens. |
| Browser tests could attach to another app on port 8000 | Playwright uses an isolated configurable port and never reuses an existing server. | Full browser suite on port 18083. |
| Insufficient RMS UI regressions | Added client and server regression suites for the audit findings. | Test results below. |

## Verification results

- Laravel full suite with the real Go service available: **178 passed, 1,673 assertions**.
- RMS-focused workflow suite: **48 passed, 273 assertions**.
- New audit regression suite: **9 passed, 35 assertions**.
- Browser suite: **3 passed**.
- Go engine suite: **PASS** (`go test -count=1 -timeout=180s -v .`).
- Formatting and patch integrity: `git diff --check` passed.
- Scheduled expiry command is registered for `00:05` daily.

## Nominal evidence

### Fallback deduction

`Rp5,000,000.00 - Rp23,456.79 = Rp4,976,543.21`

The PHP fallback returns gross `5000000.00`, deductions `23456.79`, and net `4976543.21`.

### Fallback earning

`Rp5,000,000.00 + Rp123,456.78 = Rp5,123,456.78`

The PHP fallback returns gross and net `5123456.78` with deductions `0.00`.

### Full payroll pipeline

The persisted-payroll golden tests continue to pass, including mixed earnings, deductions, tax, rounding, duplicate protection, manifest verification, and strict temporal replay.

## Repository boundary

No source changes were made to `https://github.com/mascitradotcom/papa-website-v2`. The Go repository `https://github.com/alvinaaulia/engine-rms` was tested but required no source modification.
