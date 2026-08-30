# PAPA RMS TPR-IR Reproducibility Package

This repository is a review package for the manuscript on typed payroll-rule
translation and temporal replay validation in the PAPA web-based RMS.

## Contents

- `engine-rms/` contains the Go/GRULE rule service, TPR-IR implementation,
  semantic tests, and the cleaned differential-validation package.
- `papa-web-public/` contains the public Laravel-side PAPA/RMS integration
  source selected from `D:\PROJECT TA\papa-website-public`.
- `evidence/` contains the reviewer-facing reports, manifests, claim boundary
  matrix, domain-validation material, and curated temporal replay evidence.
- `paper/` contains the revised manuscript files and rendered PDF copies.
- `MANIFEST.json` and `MANIFEST.md` list every included file and checksum.

## Source Selection

The package was assembled from the intended local projects:

- Rule engine source: `D:\PROJECT TA\engine-rms`
- Public PAPA source: `D:\PROJECT TA\papa-website-public`
- Manuscript source: local reviewed manuscript outputs

The private/local `papa-website-v2` repository was not used as the Laravel
source for this package.

## Claim Boundary

The included evidence supports technical claims about TPR-IR validation,
differential exactness, temporal replay, provenance, and cross-environment
reproduction for the recorded artifacts. It does not by itself prove official
company payroll-policy, tax, or legal correctness. The domain-validation status
therefore remains `DOMAIN_VALIDATION_PENDING` until signed authorization is
completed by an accountable domain expert.

## Not Included

The package intentionally excludes local secrets, dependency folders, generated
caches, executable binaries, raw database backups, and full raw temporal case
archives that are not necessary for ordinary article review.
