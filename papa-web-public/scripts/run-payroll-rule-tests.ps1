param(
    [switch]$StopOnFailure = $true
)

$ErrorActionPreference = "Stop"

Set-Location -Path (Join-Path $PSScriptRoot "..")

$testFiles = @(
    "tests/Unit/PayrollBuildFactsAttendanceSourceUnitTest.php",
    "tests/Unit/PayrollRuleEngineTaxableComputationUnitTest.php",
    "tests/Unit/PayrollRuleEngineWhiteBoxUnitTest.php",
    "tests/Feature/PayrollRuleEngineTaxableComputationTest.php",
    "tests/Feature/PayrollRuleEngineRealIntegrationTest.php",
    "tests/Feature/PayrollRuleEngineFormulaMatrixIntegrationTest.php",
    "tests/Feature/RateSettingUsageActionsTest.php",
    "tests/Feature/SalaryRuleEnginePersistenceTest.php",
    "tests/Feature/TaxApprovalWorkflowTest.php"
)

Write-Host "== Payroll & Rule Engine Regression Test Runner ==" -ForegroundColor Cyan

foreach ($testFile in $testFiles) {
    Write-Host ""
    Write-Host "--> Reset DB testing before running $testFile" -ForegroundColor Yellow
    php artisan migrate:fresh --env=testing --force | Out-Null
    if ($LASTEXITCODE -ne 0) {
        throw "migrate:fresh failed before test: $testFile"
    }

    Write-Host "--> Run $testFile" -ForegroundColor Yellow
    php artisan test $testFile --env=testing
    $exitCode = $LASTEXITCODE

    if ($exitCode -ne 0 -and $StopOnFailure) {
        throw "Test failed: $testFile"
    }
}

Write-Host ""
Write-Host "All payroll & rule engine tests finished." -ForegroundColor Green
