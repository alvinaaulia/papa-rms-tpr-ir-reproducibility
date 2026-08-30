# Research reproduction profile

This Laravel application is the orchestration and persistence side of the typed
payroll-rule IR and temporal replay study. Pair it with the `engine-rms`
repository at the exact revisions recorded in the evidence run manifest.

## Required local configuration

Use a dedicated testing database. Never run research migrations or destructive
test refreshes against operational payroll data.

```dotenv
APP_ENV=testing
DB_DATABASE=website_papa_v2_testing
RULE_ENGINE_URL=http://127.0.0.1:8081
RULE_ENGINE_INTERNAL_TOKEN=replace-with-the-same-long-random-secret
RULE_ENGINE_CONNECT_TIMEOUT_SECONDS=2
RULE_ENGINE_TIMEOUT_SECONDS=10
```

## Verification gates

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

The last command requires MySQL and may execute integration tests against the Go
service. The Go service must use the same internal token.

The browser test covers the public login page on desktop Chromium at the
supported minimum viewport of 1280 x 720. It checks the main desktop layout and
horizontal overflow, verifies the password-toggle interaction, and rejects
serious or critical WCAG 2 A/AA findings. Mobile and tablet layouts are outside
the supported UI scope and are not included in the research claims.

## Domain-validation gate

Technical exact matches are not authoritative payroll/tax approval. The domain
review packet must remain `PENDING` until an authorized reviewer records the
policy source, decision, identity, and sign-off. Expected outputs must not be
edited merely to obtain approval.
