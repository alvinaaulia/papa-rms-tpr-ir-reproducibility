# Panduan Menjalankan Branch Coverage

Panduan ini berlaku untuk:

- Go/GRULE: `C:\PROJECT\engine-rms`
- Laravel/PHP: `C:\PROJECT\papa-website-v2`
- Shell: Windows PowerShell

## 1. Istilah yang digunakan

Ada tiga metrik berbeda:

1. **Statement coverage**: apakah statement/basic block pernah dieksekusi.
2. **Condition/branch coverage**: apakah kondisi boolean pernah menghasilkan kedua outcome, `true` dan `false`.
3. **Path coverage**: apakah kombinasi jalur dari awal sampai akhir fungsi pernah dieksekusi.

`go test -coverprofile` dan `go tool cover -func` hanya menghasilkan **statement coverage**. Untuk Go, panduan ini memakai **Gobco** sebagai pengukur condition coverage. Untuk PHP, PHPUnit memakai **Xdebug** dan opsi `--path-coverage` untuk mengumpulkan branch/path data.

Untuk artikel, gunakan label berikut secara konsisten:

- Go: **condition coverage measured by Gobco**;
- Go bawaan: **statement coverage measured by `go tool cover`**;
- PHP: **branch/path coverage collected by Xdebug through PHPUnit**.

Jangan menyatukan ketiga persentase tersebut menjadi satu angka.

---

## 2. Go: Menjalankan condition/branch coverage

### 2.1 Verifikasi test biasa

Buka PowerShell dan jalankan:

```powershell
Set-Location -LiteralPath 'C:\PROJECT\engine-rms'
go version
go test ./... -count=1 -timeout=120s
```

Hentikan proses jika test gagal. Coverage dari test suite yang gagal tidak boleh dipakai sebagai evidence.

### 2.2 Instal Gobco

Instal sekali ke Go binary directory pengguna:

```powershell
go install github.com/rillig/gobco@latest

$goBin = go env GOBIN
if ([string]::IsNullOrWhiteSpace($goBin)) {
    $goBin = Join-Path (go env GOPATH) 'bin'
}

$gobcoExe = Join-Path $goBin 'gobco.exe'
if (-not (Test-Path -LiteralPath $gobcoExe)) {
    throw "gobco.exe tidak ditemukan di $gobcoExe"
}

go version -m $gobcoExe
```

Simpan output `go version -m`. Untuk eksperimen publikasi, ganti `@latest` dengan version atau pseudo-version persis yang tercatat agar eksperimen dapat direplikasi.

### 2.3 Jalankan condition coverage

Proyek `engine-rms` saat ini terdiri dari satu Go package utama, sesuai batas penggunaan Gobco untuk satu package. Jalankan dari root proyek:

```powershell
Set-Location -LiteralPath 'C:\PROJECT\engine-rms'

$goBin = go env GOBIN
if ([string]::IsNullOrWhiteSpace($goBin)) {
    $goBin = Join-Path (go env GOPATH) 'bin'
}
$gobcoExe = Join-Path $goBin 'gobco.exe'

& $gobcoExe 2>&1 | Tee-Object -FilePath '.\branch-coverage-go.txt'
if ($LASTEXITCODE -ne 0) {
    throw "Gobco gagal dengan exit code $LASTEXITCODE"
}
```

Output yang dicari berbentuk:

```text
Condition coverage: COVERED/TOTAL
file.go:line:column: condition "..." was ... true but never false
file.go:line:column: condition "..." was ... false but never true
```

Baris sesudah total menunjukkan kondisi yang baru terkena satu outcome. Tambahkan test untuk outcome yang belum tercapai, kemudian jalankan Gobco kembali.

### 2.4 Menghitung persentase secara eksplisit

Perintah berikut membaca numerator dan denominator dari output Gobco:

```powershell
$reportPath = 'C:\PROJECT\engine-rms\branch-coverage-go.txt'
$match = Select-String -LiteralPath $reportPath -Pattern 'Condition coverage:\s*(\d+)\s*/\s*(\d+)' |
    Select-Object -First 1

if (-not $match) {
    throw 'Baris Condition coverage tidak ditemukan.'
}

$covered = [int]$match.Matches[0].Groups[1].Value
$total = [int]$match.Matches[0].Groups[2].Value
$percentage = if ($total -eq 0) { 0 } else { [math]::Round(($covered / $total) * 100, 2) }

"Condition coverage: $covered/$total ($percentage%)"
```

Angka yang boleh dilaporkan adalah hasil kalkulasi tersebut, disertai tool version dan commit source yang sama.

### 2.5 Jalankan statement coverage sebagai metrik pendamping

Gobco tidak menggantikan coverage bawaan Go. Jalankan keduanya:

```powershell
Set-Location -LiteralPath 'C:\PROJECT\engine-rms'

go test ./... -count=1 -timeout=120s `
    -covermode=count `
    -coverprofile='.\statement-coverage-go.out'

go tool cover -func='.\statement-coverage-go.out' |
    Tee-Object -FilePath '.\statement-coverage-go.txt'

go tool cover -html='.\statement-coverage-go.out' `
    -o '.\statement-coverage-go.html'
```

Hasil bagian ini tetap harus disebut **statement coverage**, walaupun HTML memperlihatkan blok berwarna merah/hijau.

### 2.6 Keterbatasan Gobco

Menurut dokumentasi tool:

- Gobco mengukur kondisi boolean yang dapat dikenali secara sintaksis, termasuk comparison, `&&`, `||`, dan `!`;
- Gobco tidak menemukan fungsi tanpa kondisi yang sama sekali tidak pernah dipanggil;
- `select` statement tidak dicakup;
- tool dijalankan per package.

Karena itu, untuk klaim penelitian gunakan **dua laporan sekaligus**:

1. statement coverage bawaan Go; dan
2. condition coverage Gobco.

Tambahkan manual branch matrix untuk jalur kritis yang tidak dapat diwakili Gobco.

---

## 3. Manual branch matrix untuk jalur kritis Go

Buat tabel berikut dan isi dari source serta test aktual:

| Branch ID | File:function | Kondisi | Outcome wajib | Test yang membuktikan | Status | Alasan pengecualian |
|---|---|---|---|---|---|---|
| B-001 | `rule_executor.go:buildMultiGRL` | formula kosong | error / success | `TestWB04...`, `TestWB05...` | Isi setelah run | — |
| B-002 | generated GRL | condition rule | true / false | `TestWB08...`, `TestWB09...` | Isi setelah run | — |
| B-003 | executor | attendance tersedia | present / missing | `TestWB06...`, `TestWB07...` | Isi setelah run | — |
| B-004 | `emitter.go:ApplyComponent` | action type | SET / ADD / invalid | Tambahkan test invalid | Isi setelah run | — |
| B-005 | same component | conflict | SET–SET / ADD–ADD / SET–ADD | Belum lengkap | Isi setelah run | — |
| B-006 | HTTP handler | request | valid / malformed / oversized / wrong method | Belum lengkap | Isi setelah run | — |

Minimal fungsi yang harus masuk matrix:

- `buildConditionExpression`;
- `buildMultiGRL`;
- `executeAllRulesWithComponentTypes`;
- `Emitter.ApplyComponent`, `SetComponent`, dan `AddComponent`;
- `calculateSummary` dan `componentType`;
- HTTP handler pada `main.go`.

Rumus manual:

```text
Branch coverage = jumlah outcome branch yang diuji / total outcome branch yang feasible × 100%
```

Setiap branch yang dikecualikan harus memiliki alasan, misalnya unreachable yang dibuktikan secara struktural. Jangan menghapus branch sulit hanya untuk menaikkan persentase.

---

## 4. Laravel/PHP: Menjalankan branch dan path coverage

### 4.1 Kondisi toolchain saat panduan dibuat

Toolchain yang terdeteksi:

- PHP 8.4.20 ZTS, Windows x64;
- PHPUnit 10.5.64;
- PHPUnit memiliki opsi `--path-coverage`;
- Xdebug dan PCOV belum termuat pada PHP CLI.

PCOV hanya menyediakan line coverage. Branch/path coverage PHPUnit memerlukan **Xdebug**.

### 4.2 Instal dan aktifkan Xdebug untuk PHP CLI

1. Jalankan:

   ```powershell
   php --ini
   php -i | Set-Content -LiteralPath "$env:TEMP\phpinfo-cli.txt"
   ```

2. Instal Xdebug build yang persis cocok dengan PHP 8.4, ZTS, Visual C++ runtime, dan arsitektur x64. Ikuti petunjuk resmi Xdebug untuk Windows atau gunakan Xdebug Installation Wizard dengan isi `php -i`.
3. Tambahkan konfigurasi pada `php.ini` CLI yang ditunjukkan oleh `php --ini`:

   ```ini
   zend_extension=xdebug
   xdebug.mode=coverage
   ```

4. Tutup dan buka kembali terminal, lalu verifikasi:

   ```powershell
   php -m | Select-String -Pattern '^xdebug$' -CaseSensitive:$false
   php --ri xdebug | Select-String -Pattern 'Version|xdebug.mode'
   ```

Jangan melanjutkan jika `xdebug` tidak muncul atau `coverage` tidak aktif.

### 4.3 Siapkan database testing

Konfigurasi proyek menunjuk database `website_papa_v2_testing`. Pastikan MySQL aktif dan database tersebut tersedia. Jangan menjalankan reset/migration destructive pada database selain database testing.

Verifikasi sebelum test:

```powershell
Set-Location -LiteralPath 'C:\PROJECT\papa-website-v2'
php artisan config:clear
php artisan migrate:status --env=testing
```

Jika perintah menunjuk database non-testing atau database produksi, hentikan proses.

### 4.4 Jalankan branch/path coverage PHPUnit

```powershell
Set-Location -LiteralPath 'C:\PROJECT\papa-website-v2'

$env:XDEBUG_MODE = 'coverage'

New-Item -ItemType Directory `
    -Path '.\coverage\php-branch' `
    -Force | Out-Null

php vendor/bin/phpunit `
    --path-coverage `
    --coverage-filter app `
    --coverage-html '.\coverage\php-branch\html' `
    --coverage-text='.\coverage\php-branch\summary.txt'

if ($LASTEXITCODE -ne 0) {
    throw "PHPUnit gagal dengan exit code $LASTEXITCODE"
}
```

Buka laporan:

```powershell
Start-Process '.\coverage\php-branch\html\index.html'
Get-Content -LiteralPath '.\coverage\php-branch\summary.txt'
```

Opsi `--path-coverage` meminta PHPUnit mengumpulkan path coverage selain line coverage. Dengan Xdebug sebagai driver, data branch juga tersedia pada report.

### 4.5 Jalankan scope payroll saja bila full suite terlalu berat

```powershell
Set-Location -LiteralPath 'C:\PROJECT\papa-website-v2'
$env:XDEBUG_MODE = 'coverage'

New-Item -ItemType Directory `
    -Path '.\coverage\php-payroll-branch' `
    -Force | Out-Null

php vendor/bin/phpunit `
    --filter '(Payroll|SalaryRuleEngine|TaxApproval|RateSettingUsage)' `
    --path-coverage `
    --coverage-filter app `
    --coverage-html '.\coverage\php-payroll-branch\html' `
    --coverage-text='.\coverage\php-payroll-branch\summary.txt'

if ($LASTEXITCODE -ne 0) {
    throw "Payroll PHPUnit suite gagal dengan exit code $LASTEXITCODE"
}
```

Angka dari scope ini harus diberi label **payroll-scoped coverage**, bukan whole-application coverage.

---

## 5. Evidence yang wajib disimpan

Untuk setiap run, simpan:

- commit hash: `git rev-parse HEAD`;
- status perubahan: `git status --short`;
- versi Go/PHP/PHPUnit/Xdebug/Gobco;
- command lengkap;
- package/directory/file yang dimasukkan dan dikecualikan;
- jumlah test, pass/fail/skip;
- numerator, denominator, dan persentase branch/condition;
- statement coverage pendamping;
- daftar uncovered/one-sided conditions;
- daftar branch infeasible beserta alasan;
- tanggal, OS, CPU, dan environment penting.

Contoh header evidence:

```text
Commit                : <git hash>
Go                    : <go version>
Gobco                 : <go version -m output>
Test result           : <passed/failed>
Condition coverage    : <covered>/<total> (<percent>%)
Statement coverage    : <percent>%
Scope                 : rule-engine package
Excluded conditions   : <count and rationale>
```

## 6. Kriteria klaim 93,5%

Klaim “93,5% branch coverage” hanya dapat digunakan apabila:

1. output tool menunjukkan numerator dan denominator yang menghasilkan 93,5%;
2. seluruh test lulus;
3. scope package/file dinyatakan;
4. commit dan tool version dicatat;
5. uncovered serta excluded branch dilaporkan;
6. angka berasal dari condition/branch measurement, bukan `go tool cover -func`;
7. branch matrix menunjukkan critical payroll paths ikut diuji.

Jika angka berasal dari Gobco, redaksi paling presisi adalah:

> “Test suite achieved 93.5% condition coverage on the Go rule-engine package, measured using Gobco, accompanied by X% statement coverage from Go's native coverage tool.”

Jangan mengubahnya menjadi “93,5% branch coverage seluruh sistem” karena Laravel dan Go memiliki scope serta alat ukur berbeda.

## 7. Referensi tool

- [Dokumentasi Gobco](https://github.com/rillig/gobco) menjelaskan instalasi, format `Condition coverage`, kondisi yang diinstrumentasi, dan keterbatasan `select`/unused functions.
- [Dokumentasi coverage Go](https://go.dev/doc/build-cover) menyebut hasil bawaan Go sebagai persentase statement yang tercakup.
- [Manual PHPUnit 10.5](https://docs.phpunit.de/en/10.5/code-coverage.html) menjelaskan definisi line, branch, dan path coverage serta kebutuhan Xdebug untuk branch/path.
- [Dokumentasi Xdebug code coverage](https://xdebug.org/docs/code_coverage) menjelaskan aktivasi branch/path collection dan struktur hasil branch.
