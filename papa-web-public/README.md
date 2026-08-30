# PAPA Web

PAPA is the Laravel orchestration, authorization, audit, and persistence
application paired with the `engine-rms` typed payroll rule engine. This public
repository supports reproducible evaluation of rule translation, deterministic
execution, payroll persistence, and temporal replay.

## Safe local setup

Use a dedicated test database. Never point research migrations or test commands
at operational payroll data.

```bash
cp .env.example .env
composer install
npm ci
php artisan key:generate
php artisan migrate --env=testing --force
npm run build
```

The `.env` file must use a database name containing `test`, for example
`website_papa_v2_testing`. Set `RULE_ENGINE_URL` and
`RULE_ENGINE_INTERNAL_TOKEN` to the same protected Go service used by the test.

## Verification

```bash
php artisan test --stop-on-failure
composer audit --locked
npm audit --package-lock-only --audit-level=high
npm run build
npm run test:browser
```

The browser gate targets desktop Chromium at the supported minimum viewport of
1280 x 720. It checks the public login screen's main layout, password-toggle
interaction, horizontal overflow, and serious/critical WCAG 2 A/AA violations.
Mobile and tablet layouts are outside the supported UI scope and are not part of
the publication claims. Install the browser once with `npx playwright install chromium`.

Cross-language and clean-environment evidence is produced from the paired
`engine-rms/differential_validation` package. Every publication claim must use
the exact engine and web commits recorded in its run manifest.

## Research claim boundary

The evidence demonstrates deterministic agreement with the frozen synthetic
reference policy. It does not independently certify compliance with a specific
company policy, tax regulation, or legal jurisdiction. Those claims require an
authorized domain expert's completed review packet.

See [README_RESEARCH.md](README_RESEARCH.md) for the concise reproduction
profile. Security issues should be reported privately to the repository owner.

## License and data availability

Source code is available in this repository under the MIT License. Test data in
the paired research package is synthetic; no operational employee payroll data
is required for reproduction.
