# Audit Source Code, Kebaruan, dan Kesiapan Publikasi Sinta 3

**Objek audit**

- Aplikasi Laravel/PHP: `C:\PROJECT\papa-website-v2`
- Layanan rule engine Go/GRULE: `C:\PROJECT\engine-rms`
- Tanggal audit: 1 Agustus 2026

**Batas audit.** Penilaian ini didasarkan pada source code, migration, route, view/JavaScript yang benar-benar dirujuk, konfigurasi, serta test yang ditemukan di kedua repositori. README Laravel masih berupa README bawaan dan tidak ditemukan dataset penelitian, laporan eksperimen, bukti pembandingan spreadsheet, dokumen deployment produksi, atau artikel penelitian yang menyertai source. Karena itu, fitur yang hanya tampak sebagai niat desain tidak dinilai sebagai bukti keberhasilan ilmiah.

**Pembaruan hasil pengujian.** Setelah audit awal, suite Go diperbaiki dengan 28 test functions baru tanpa mengubah source produksi. Seluruh 57 test functions lulus; coverage terbaru adalah **98,1% statements** menurut tool bawaan Go dan **467/472 atau 98,94% conditions** menurut Gobco. Angka ini memperkuat bukti white-box untuk package `rule-engine`, tetapi tidak menggantikan oracle payroll, pengujian temporal Laravel, differential validation, security fuzzing, performance experiment, atau studi pengguna.

---

## 1. Executive Verdict

### Putusan: **B — Memiliki potensi, tetapi membutuhkan pengujian dan positioning ulang**

Sistem ini **lebih maju daripada aplikasi payroll biasa** karena perhitungan payslip yang nyata memang melewati rangkaian rule builder, validasi tipe, lifecycle persetujuan, resolusi versi rate, penerjemahan JSON ke GRL, eksekusi GRULE, pemetaan `source_rule`, dan penyimpanan facts/result. Jalur itu bukan sekadar demo: [SalaryController.php](C:/PROJECT/papa-website-v2/app/Http/Controllers/Api/DataMaster/SalaryController.php:448) memanggil [PayrollRuleEngineService.php](C:/PROJECT/papa-website-v2/app/Services/PayrollRuleEngineService.php:42) ketika payslip dibuat.

Namun, **kebaruan ilmiah belum terbukti**. Dynamic rule builder, approval/versioning, effective dating, simulation, audit log, dan pemisahan rule engine dari aplikasi utama adalah kemampuan yang lazim pada BRMS/decision-management modern. Kontribusi yang paling mungkin dipublikasikan bukan “aplikasi payroll dengan rule engine”, melainkan **metode representasi aturan payroll bertipe dan penerjemahan terjaga ke GRL, disertai pengikatan versi konfigurasi serta pembuktian kesetaraan hasil secara differential/metamorphic testing**. Saat ini bagian “pengikatan versi” dan “pembuktian” tersebut belum lengkap.

Kesimpulan praktis:

- **Layak sebagai produk/prototipe rekayasa:** ya, dengan catatan keamanan, konsistensi temporal, dan reliabilitas.
- **Layak langsung sebagai artikel Sinta 3:** belum.
- **Layak menjadi basis artikel Sinta 3 setelah perbaikan:** ya, bila kontribusi dipersempit, kelemahan semantik diperbaiki, dan eksperimen kuantitatif yang dapat direplikasi ditambahkan.
- **Perubahan akibat test remediation:** keyakinan terhadap implementasi internal Go meningkat signifikan, tetapi verdict tetap B karena validitas hasil payroll terhadap external oracle dan lifecycle lintas Laravel–Go belum dibuktikan.

---

## 2. Architecture Findings

### 2.1 Arsitektur aktual yang terbukti dari source

```text
HRD membuka rule builder aktif
  └─ resources/views/rules/repository/add-rules.blade.php
     └─ public/js/payroll/rules/repository/rule-builder-core.js
          ↓ menyusun condition tree + action/formula
Laravel RuleController
  ├─ validateRulePayload()
  │   ├─ RuleDefinitionValidator: tipe, operator, token formula, kode komponen
  │   └─ RuleRateDependencyService: dependensi rates.* aktif
  ├─ store()/storeVersion()/update()
  │   └─ Rule + RuleVersion DRAFT, approval_status=PENDING
  ├─ submit()
  ├─ approve()/reject() oleh Director
  └─ activate() oleh HRD
       └─ RuleVersion::activate(): versi lain pada rule master yang sama → INACTIVE
            ↓
SalaryController::store()
  ├─ buildCalculationFacts()
  │   └─ PayrollRuleEngineService::buildFactsFromDatabase()
  │       ├─ employee/contract/tax context
  │       ├─ attendance database atau manual fallback
  │       └─ active rates/components/tax
  └─ PayrollRuleEngineService::execute()
      ├─ PayrollFactsValidator
      ├─ loadActiveRuleDefinitions(salary_date)
      ├─ resolve rate dependencies + audit resolution
      ├─ pass 1 Go untuk pre-tax bila auto tax
      ├─ hitung pajak perusahaan di Laravel
      └─ POST JSON ke Go :8081
           ↓
Go executeAllRulesWithComponentTypes()
  ├─ hydrate typed facts
  ├─ buildMultiGRL(): JSON rule → string GRL
  ├─ GRULE Execute()
  ├─ Emitter.ApplyComponent(SET/ADD)
  └─ calculateSummary()
           ↓
Laravel memetakan source_rule dan menghitung ulang summary dengan BigDecimal
           ↓
Salary::create(calculation_facts, rule_engine_result)
           ↓
AuditLogger::log(PAYSLIP_CREATE)
```

Route rules berada dalam `auth:sanctum`; route administrasi rule menggunakan role HRD dan keputusan approval menggunakan role Director pada [routes/rms/rules.php](C:/PROJECT/papa-website-v2/routes/rms/rules.php:15). Middleware role melakukan normalisasi role dan mengembalikan 401/403 pada [EnsureUserHasRole.php](C:/PROJECT/papa-website-v2/app/Http/Middleware/EnsureUserHasRole.php:22).

### 2.2 Penyimpangan dari alur ideal yang diminta

Alur ideal “buat → validasi → simpan → versioning → submit → approve/reject → active → facts → Go → GRL → execute → result → summary → audit” sebagian besar ada, tetapi dengan penyimpangan berikut:

1. **Versi pertama otomatis berstatus approval `PENDING` saat dibuat.** Pemisahan DRAFT dan SUBMITTED tidak sepenuhnya eksplisit sebagai state lifecycle terpisah. `status` dan `approval_status` menjadi dua mesin status yang berpotensi membingungkan.
2. **Aktivasi rule tidak transaksional dan tidak memakai lock.** [RuleVersion::activate()](C:/PROJECT/papa-website-v2/app/Models/Rules/RuleVersion.php:97) menonaktifkan versi lain lalu mengaktifkan target tanpa transaction/row lock.
3. **Future-effective rule dapat membuat gap.** Aktivasi versi yang baru berlaku di masa depan langsung menonaktifkan versi yang sedang berlaku; loader lalu menolak versi baru sampai tanggal efektifnya.
4. **Rekonstruksi payroll historis belum dijamin.** Loader hanya mengambil rule yang berstatus `ACTIVE` saat ini. Versi lama yang sudah `INACTIVE`, `SUPERSEDED`, atau `EXPIRED` tidak dipilih kembali hanya karena tanggal payroll berada di masa lalu.
5. **PHP fallback bukan fallback produksi.** Evaluator PHP hanya dipakai pada simulasi draft di [RuleController.php](C:/PROJECT/papa-website-v2/app/Http/Controllers/Rules/RuleController.php:1733). Pembuatan payslip gagal keras bila Go gagal.
6. **Audit belum menjadi satu rantai provenance.** Rule/rate resolution, engine result, dan `PAYSLIP_CREATE` tidak diikat oleh satu correlation ID; version ID rate dan tax tidak lengkap tersimpan pada snapshot payslip.

### 2.3 Kualitas separation of concerns

**Yang sudah baik:** terdapat service khusus untuk rule execution, facts validation, rate resolution, dependency resolution, expiry, work schedule, dan audit; transaksi digunakan dalam beberapa workflow rule/rate/tax; kalkulasi moneter Laravel memakai `Brick\Math\BigDecimal`; ringkasan Go memakai utilitas pembulatan desimal.

**Yang masih lemah:** [RuleController.php](C:/PROJECT/papa-website-v2/app/Http/Controllers/Rules/RuleController.php:1) sekitar 3.400 baris, sedangkan controller rate, tax, dan salary juga sangat besar. Controller masih menanggung orkestrasi, state transition, query, simulasi, formatting, dan sebagian kalkulasi. Helper desimal/formula tersebar dan terduplikasi. Tidak ditemukan domain event/job/outbox atau policy khusus payroll. Hal ini meningkatkan risiko perbedaan perilaku antar-endpoint.

### 2.4 Keamanan formula dan DSL

Lapisan Laravel cukup defensif. [RuleDefinitionValidator.php](C:/PROJECT/papa-website-v2/app/Services/RuleDefinitionValidator.php:360) membatasi formula hingga 1.000 karakter, hanya menerima identifier/numerik/operator aritmetika/tanda kurung, memeriksa identifier bertipe numerik, dan membatasi condition leaf. Literal condition juga di-escape saat diterjemahkan oleh Go.

Tetapi batas kepercayaan berhenti di Laravel. Endpoint Go dapat dipanggil langsung tanpa autentikasi, sedangkan [rule_executor.go](C:/PROJECT/engine-rms/rule_executor.go:91) mengembalikan nama field asing apa adanya dan formula ditempel ke GRL setelah normalisasi token. Karena validasi allowlist tidak diulang di Go, endpoint langsung memiliki risiko **injeksi DSL/GRL dan resource exhaustion**. Source tidak cukup untuk menyimpulkan command execution sistem operasi, tetapi cukup untuk menyatakan trust-boundary bypass.

### 2.5 Konflik, prioritas, dependensi, dan circular rule

- Laravel menyortir rule berdasarkan `HIGH/NORMAL/LOW` lalu ID versi di [PayrollRuleEngineService.php](C:/PROJECT/papa-website-v2/app/Services/PayrollRuleEngineService.php:762).
- GRL yang dihasilkan tidak menuliskan `salience`; akibatnya prioritas hanya bergantung pada urutan deklarasi/agenda internal, bukan semantik yang dinyatakan eksplisit.
- Tidak ada hit policy per komponen seperti `UNIQUE`, `FIRST`, `PRIORITY`, atau `COLLECT`.
- `ADD_COMPONENT` pada kode sama menghasilkan beberapa komponen yang kemudian dijumlahkan. `SET_COMPONENT` mengganti temuan pertama; campuran SET/ADD pada target sama tidak memiliki aturan konflik formal.
- Rule yang membaca `components.X` membaca facts awal. `Emitter` tidak memperbarui object `Components`, sehingga output rule sebelumnya tidak menjadi input rule berikutnya.
- Setiap rule melakukan `Retract("Rule_i")`, sehingga rule yang sama tidak terus menembak. Ini membantu terminasi, tetapi bukan analisis dependensi atau circularity.
- Proyek tidak menetapkan `MaxCycle`; GRULE menggunakan default 5.000. Tidak ada batas eksplisit jumlah active rule atau uji saat batas cycle tercapai.

### 2.6 Temporal rule dan versioning

Rate dan tax memiliki model lifecycle lebih matang daripada rule: pembuatan versi memakai transaction/lock, terdapat status `SCHEDULED`, dan migration rate membuat unique `(rate_key, version)`. Meski demikian, historical replay tetap tidak utuh karena resolver operasional mengecualikan versi `SUPERSEDED` walaupun versi tersebut benar untuk tanggal historis.

Rule migration tidak mempunyai unique `(rule_id, version)` dan tidak ada constraint basis data yang menjamin hanya satu active version. Expiry command tersedia, tetapi tidak dijadwalkan dalam [app/Console/Kernel.php](C:/PROJECT/papa-website-v2/app/Console/Kernel.php:13). Dengan demikian, effective dating sudah menjadi mekanisme operasional, tetapi belum memenuhi definisi **bitemporal/replayable ruleset**.

### 2.7 Audit trail dan explainability

`source_rule` pada komponen adalah awal yang baik untuk local explanation. Facts dan engine result juga disimpan pada salary. Namun [rule_audit_logs migration](C:/PROJECT/papa-website-v2/database/migrations/2026_01_28_130747_create_rule_audit_logs_table.php:10) hanya membuat tabel biasa: row dapat diperbarui/dihapus, tidak ada hash chain, signature, append-only permission, atau database trigger. Rate resolution dicatat, tetapi tidak terikat langsung pada salary/payslip tertentu. Kesimpulannya: **auditability informatif tersedia; immutability dan complete lineage belum tersedia**.

### 2.8 Deployment dan reliabilitas runtime

[start-papa-dev.ps1](C:/PROJECT/papa-website-v2/scripts/start-papa-dev.ps1:1) bergantung pada path Laragon/MySQL Windows, memodifikasi konfigurasi MySQL lokal, dan hanya menyalakan MySQL serta Laravel; layanan Go tidak diorkestrasi. Tidak ditemukan container, compose, CI pipeline, production service manifest, health/readiness endpoint, atau deployment runbook.

Go memakai `http.ListenAndServe(":8081", nil)` pada [main.go](C:/PROJECT/engine-rms/main.go:27), tanpa authentication, TLS, method restriction, body-size limit, recovery middleware, request ID, structured logging, maupun read/write/idle timeout. Client Laravel hanya menggunakan timeout 15 detik pada [PayrollRuleEngineService.php](C:/PROJECT/papa-website-v2/app/Services/PayrollRuleEngineService.php:258), tanpa connect timeout terpisah, retry policy, circuit breaker, idempotency key, atau fallback produksi.

---

## 3. Critical Code Findings

| ID | Severity | Lokasi dan bukti penggunaan nyata | Temuan | Dampak | Rekomendasi |
|---|---|---|---|---|---|
| C-01 | **Critical** | [rule_executor.go:91](C:/PROJECT/engine-rms/rule_executor.go:91), [rule_executor.go:380](C:/PROJECT/engine-rms/rule_executor.go:380), [main.go:9](C:/PROJECT/engine-rms/main.go:9) | Go menerima request langsung, membiarkan unknown field, dan membentuk GRL dari formula tanpa validator setara Laravel. | Bypass trust boundary; injeksi DSL atau konsumsi resource berlebihan. | Definisikan AST/IR bertipe di Go, allowlist field/operator/action, parser formula di Go, tolak token asing, batasi jumlah/depth/length, autentikasi service-to-service. |
| C-02 | **Critical** | [SalaryController.php:516](C:/PROJECT/papa-website-v2/app/Http/Controllers/Api/DataMaster/SalaryController.php:516) dan [SalaryController.php:546](C:/PROJECT/papa-website-v2/app/Http/Controllers/Api/DataMaster/SalaryController.php:546) | Bukti transfer disimpan sebelum engine/DB selesai dan seluruh store tidak berada dalam transaction. | File yatim atau data parsial bila engine/DB gagal; payroll dan audit tidak atomik. | Transaction untuk record/outbox, staging file lalu commit/move setelah sukses, cleanup terjamin. |
| C-03 | **High** | [SalaryController.php:504](C:/PROJECT/papa-website-v2/app/Http/Controllers/Api/DataMaster/SalaryController.php:504), [salary migration:14](C:/PROJECT/papa-website-v2/database/migrations/2025_09_11_014844_salary.php:14) | Duplicate payroll diperiksa di aplikasi, tetapi tidak ada unique constraint periode per pegawai. | Race condition dapat membuat payslip ganda. | Tambah canonical period dan unique DB `(employee_id, period)`; gunakan idempotency key. |
| C-04 | **High** | [RuleVersion.php:97](C:/PROJECT/papa-website-v2/app/Models/Rules/RuleVersion.php:97) | Aktivasi menonaktifkan versi lain dan mengaktifkan target tanpa transaction/lock. | Dua request paralel dapat menghasilkan state tidak konsisten. | Transaction + `lockForUpdate`; unique invariant yang dapat ditegakkan DB. |
| C-05 | **High** | [RuleVersion.php:97](C:/PROJECT/papa-website-v2/app/Models/Rules/RuleVersion.php:97), [PayrollRuleEngineService.php:613](C:/PROJECT/papa-website-v2/app/Services/PayrollRuleEngineService.php:613) | Future-effective version langsung menonaktifkan versi sekarang, tetapi belum dipilih runtime. | Gap perhitungan sampai tanggal efektif. | Status `SCHEDULED`, promotion atomik pada boundary, atau selection berbasis interval tanpa menonaktifkan versi current terlalu dini. |
| C-06 | **High** | [PayrollRuleEngineService.php:618](C:/PROJECT/papa-website-v2/app/Services/PayrollRuleEngineService.php:618) | Historical calculation hanya melihat status `ACTIVE` saat ini. | Payroll lama tidak dapat direplay dengan ruleset yang benar pada waktu itu. | Simpan immutable execution bundle/version binding pada payroll run; resolver temporal memilih versi by validity period, bukan current operational status. |
| C-07 | **High** | [PayrollRateSetting.php:196](C:/PROJECT/papa-website-v2/app/Models/Rules/PayrollRateSetting.php:196), [CompanyTax.php:173](C:/PROJECT/papa-website-v2/app/Models/Rules/CompanyTax.php:173) | Status operasional dan valid-time dicampur; versi superseded historis tidak selalu dapat dipilih. | Reproducibility dan audit nominal historis tidak terjamin. | Pisahkan lifecycle governance dari valid-time; simpan `valid_from/valid_to`, `recorded_at`, dan snapshot ID terpakai. |
| C-08 | **High** | [PayrollRuleEngineService.php:762](C:/PROJECT/papa-website-v2/app/Services/PayrollRuleEngineService.php:762), [rule_executor.go:380](C:/PROJECT/engine-rms/rule_executor.go:380) | Priority diurutkan di Laravel tetapi tidak diterjemahkan menjadi `salience`; tidak ada hit policy. | Hasil konflik same-component tidak memiliki kontrak semantik eksplisit. | Tambah hit policy dan salience dalam IR/GRL; tolak overlap ambigu saat publish/activate. |
| C-09 | **High** | [emitter.go:9](C:/PROJECT/engine-rms/emitter.go:9), [emitter.go:22](C:/PROJECT/engine-rms/emitter.go:22) | ADD dan SET pada component code sama memiliki perilaku implementatif, bukan kebijakan bisnis formal. | Hasil bergantung urutan dan sulit dijelaskan kepada auditor. | Modelkan `UNIQUE/FIRST/PRIORITY/COLLECT_SUM`; uji seluruh kombinasi SET/ADD. |
| C-10 | **High** | [main.go:9](C:/PROJECT/engine-rms/main.go:9), [main.go:27](C:/PROJECT/engine-rms/main.go:27) | Server Go tidak membatasi method/body dan tidak memiliki auth/TLS/server timeouts/recovery. | DoS, akses tanpa otorisasi, hang, dan leakage detail error. | POST-only, max bytes, schema validation, mTLS/HMAC, server timeouts, recovery, request ID, safe error mapping. |
| C-11 | **High** | [PayrollRuleEngineService.php:258](C:/PROJECT/papa-website-v2/app/Services/PayrollRuleEngineService.php:258) | Satu HTTP call dengan timeout 15 detik; tanpa retry terkontrol, circuit breaker, atau idempotency. | Single point of failure pada pembuatan payslip. | Idempotent execution ID, bounded retry untuk kegagalan transient, circuit breaker, health/readiness, queue/outbox bila model proses mengizinkan. |
| C-12 | **High** | [create_rule_audit_logs migration:10](C:/PROJECT/papa-website-v2/database/migrations/2026_01_28_130747_create_rule_audit_logs_table.php:10), [AuditLogger.php:12](C:/PROJECT/papa-website-v2/app/Services/AuditLogger.php:12) | Audit table mutable dan tidak tamper-evident. | Klaim immutable/forensic audit tidak sah. | Append-only DB role, hash chaining/signature, actor/correlation/execution IDs, retention dan integrity verification. |
| C-13 | **High** | [SalaryController.php:546](C:/PROJECT/papa-website-v2/app/Http/Controllers/Api/DataMaster/SalaryController.php:546), [PayrollRuleEngineService.php:713](C:/PROJECT/papa-website-v2/app/Services/PayrollRuleEngineService.php:713) | Payslip menyimpan facts/result dan rule source, tetapi tidak mengikat lengkap rate version, tax version, engine build, dan request hash. | Hasil tidak dapat direkonstruksi secara deterministik. | Buat `payroll_execution_manifest` immutable berisi seluruh version ID, code hash, facts hash, timestamps, rounding policy. |
| C-14 | **Medium-High** | [PayrollRuleEngineService.php:1387](C:/PROJECT/papa-website-v2/app/Services/PayrollRuleEngineService.php:1387) | `GROSS_UP` diterima model/schema tetapi belum diimplementasikan dalam kalkulasi. | Konfigurasi legal dapat menghasilkan perilaku yang tidak sesuai ekspektasi. | Tolak method yang belum didukung saat approval atau implementasikan dan uji dengan oracle pajak. |
| C-15 | **Medium-High** | [SalaryController.php:596](C:/PROJECT/papa-website-v2/app/Http/Controllers/Api/DataMaster/SalaryController.php:596) | Pesan exception mentah dikirim ke client. | Detail internal dapat bocor; kontrak API tidak stabil. | Log detail secara internal, kembalikan error code dan pesan aman. |
| C-16 | **Medium-High** | [RuleController.php:1733](C:/PROJECT/papa-website-v2/app/Http/Controllers/Rules/RuleController.php:1733), [RuleController.php:2937](C:/PROJECT/papa-website-v2/app/Http/Controllers/Rules/RuleController.php:2937) | Evaluator PHP hanya fallback simulasi, dengan implementasi terpisah dari Go. | Dapat memberi rasa aman palsu; drift semantic mungkin terjadi. | Jadikan evaluator kedua sebagai oracle differential yang eksplisit dan diuji, atau hapus klaim fallback produksi. |
| C-17 | **Medium** | [app/Console/Kernel.php:13](C:/PROJECT/papa-website-v2/app/Console/Kernel.php:13) | Command expiry payroll configuration tidak dijadwalkan. | Status database dapat stale walaupun sebagian query memakai effective date. | Jadwalkan command secara idempotent dan monitor hasilnya; jangan bergantung pada kunjungan controller. |
| C-18 | **Medium** | [rules tables migration:20](C:/PROJECT/papa-website-v2/database/migrations/2026_01_27_022842_create_rules_tables.php:20) | Tidak ada unique `(rule_id, version)` dan user references bukan FK. | Duplikasi versi dan referential integrity lemah. | Tambah unique/FK/check constraint setelah membersihkan data lama. |
| C-19 | **Medium** | [RuleController.php:1](C:/PROJECT/papa-website-v2/app/Http/Controllers/Rules/RuleController.php:1), [RateSettingController.php:1](C:/PROJECT/papa-website-v2/app/Http/Controllers/Rules/RateSettingController.php:1) | Controller sangat besar dan business rules tersebar. | Sulit diuji, berubah, dan dibuktikan konsisten. | Pecah menjadi application services/use cases, state machine domain, query/read model, dan formatter. |
| C-20 | **Medium** | [main.go:9](C:/PROJECT/engine-rms/main.go:9) | Handler menerima semua method dan mengembalikan detail error decode/engine. | API hardening dan observability lemah. | Kontrak API berversi, content-type/method check, safe error taxonomy, metrics dan trace. |

Tidak ditemukan penggunaan PHP `eval`, `shell_exec`, `unserialize` tak aman, atau raw SQL yang jelas dapat diinjeksi pada jalur payroll yang ditinjau. Itu temuan positif, tetapi bukan pengganti pengujian keamanan dinamis.

---

## 4. Novelty Candidate Matrix

| Kandidat | Implementasi aktual | Klasifikasi | Kekuatan ilmiah sekarang | Bukti yang diperlukan agar layak diklaim |
|---|---|---|---|---|
| Pemisahan rule, rate, tax | Entitas dan lifecycle terpisah; rule mereferensikan dynamic rates/components | Praktik normal / domain application | **Rendah** | Tunjukkan bahwa separation menghasilkan correctness, maintainability, atau change lead-time yang lebih baik daripada baseline monolitik. |
| Dynamic rule builder | Builder condition tree bertipe, operator per tipe, preview, simulasi | Praktik BRMS umum; kombinasi domain payroll | **Rendah–sedang** | Studi usability HRD, error-prevention rate, waktu authoring, dan perbandingan dengan konfigurasi/manual coding. |
| Typed JSON-to-GRL translator | Laravel memvalidasi schema/formula; Go menerjemahkan nested condition/action ke GRL | **Kandidat kontribusi teknis terkuat**, tetapi masih domain adaptation | **Sedang** | Spesifikasi formal IR, semantics-preservation tests, property/metamorphic/differential tests, mutation score, security fuzzing. |
| Rule lifecycle governance | DRAFT, approval, reject, active/inactive, versioning, audit actions | Praktik normal pada enterprise BRMS/ODM | **Rendah** | Ukur pencegahan unauthorized/invalid changes, approval lead time, trace completeness; bandingkan workflow tanpa governance. |
| Versioned effective-dated rate/tax/rule | Validity date, scheduled rate/tax, expiry | Praktik HR/decision governance yang telah dikenal | **Rendah sekarang** karena historical replay cacat | Temporal boundary test, no-gap/no-overlap invariant, historical replay 100%, immutable version binding. |
| Component-level provenance | Output menyimpan `source_rule`; facts/result disimpan | Kombinasi domain application + traceability | **Sedang-rendah** | Definisikan completeness metric; buktikan semua nominal dapat ditelusuri ke rule/rate/tax/input/version yang tepat. |
| Conflict resolution | Sorting priority; implicit execution order; SET/ADD behavior | **Kelemahan**, bukan novelty | **Tidak dapat diklaim** | Hit policy formal, salience, activation-time overlap analysis, determinism tests di semua permutations. |
| Dual implementation PHP–Go | Go adalah engine produksi; PHP hanya fallback simulasi | Belum merupakan differential architecture yang valid | **Rendah** | Samakan semantics, jalankan corpus yang sama pada kedua evaluator, adjudikasi mismatch, laporkan false agreement/shared-bug risk. |
| Laravel–Go integration | HTTP sync internal dengan payload JSON | Praktik microservice biasa | **Rendah** | Nilai hanya sebagai enabling architecture; uji failure modes, latency, capacity, dan operational recovery. |
| Two-pass auto tax | Pre-tax engine run, tax calculation Laravel, final run | Kombinasi workflow domain | **Sedang-rendah** | Spesifikasi tax semantics, oracle resmi/terverifikasi, bracket/boundary/gross-up tests, bukti tidak ada double counting. |
| Governed payroll rule execution bundle | **Belum ada secara utuh** | Potensi kontribusi kombinatif | **Tinggi jika diwujudkan dan dievaluasi** | Manifest immutable yang mengikat facts, rule/rate/tax versions, engine build, rounding, hasil, dan audit correlation. |

Pembanding yang relevan menunjukkan bahwa elemen individual bukan hal baru:

- [OMG Decision Model and Notation](https://www.omg.org/dmn/index.htm) telah menstandardisasi representasi keputusan dan decision tables yang dapat dipahami bisnis.
- [Drools rule engine](https://docs.jboss.org/drools/release/8.40.0.Final/drools-docs/drools/rule-engine/index.html) memiliki agenda, salience, dan mekanisme pengendalian konflik; [dokumentasi DMN Drools](https://docs.jboss.org/drools/release/latest/drools-docs/drools/DMN/index.html) mencakup hit policy seperti Unique, First, Priority, dan Collect.
- [GRULE](https://github.com/hyperjumptech/grule-rule-engine) sendiri adalah rule engine DSL Go yang terinspirasi Drools dan mendukung salience; [source engine GRULE](https://github.com/hyperjumptech/grule-rule-engine/blob/master/engine/GruleEngine.go) memperlihatkan default `MaxCycle` dan pemilihan rule berdasarkan salience.
- [IBM Operational Decision Manager](https://www.ibm.com/products/operational-decision-manager) dan [decision governance IBM](https://www.ibm.com/docs/en/odm/9.0.0?topic=manager-decision-management-governance) sudah memosisikan authoring, testing/simulation, role governance, deployment, audit, dan rollback sebagai kemampuan produk decision management.
- [SAP SuccessFactors effective-dated rules](https://help.sap.com/docs/successfactors-platform/implementing-business-rules-in-sap-successfactors/creating-effective-dated-rules) menunjukkan effective dating dalam domain HR bukan konsep baru.

Implikasinya: novelty harus berasal dari **metode khusus, semantik yang jelas, dan bukti empiris**, bukan daftar fitur.

---

## 5. Strongest Publishable Contribution

### Kontribusi utama yang direkomendasikan

> **Metode intermediate representation aturan payroll bertipe yang diterjemahkan secara terjaga ke GRL dan dieksekusi bersama manifest versi konfigurasi yang dapat direplay, dengan validasi kesetaraan nominal melalui differential dan metamorphic testing.**

Mengapa ini paling kuat:

1. Sudah ada fondasi nyata: typed fields/operators, nested conditions, formula allowlist, dynamic rates/components, GRL generation, component type mapping, dan `source_rule`.
2. Masalah yang dipecahkan spesifik tetapi penting: perubahan aturan payroll oleh non-programmer tanpa kehilangan type safety, reproducibility, dan traceability nominal.
3. Kontribusi dapat dinilai secara objektif: translation correctness, exact monetary equivalence, temporal replay rate, conflict determinism, mutation score, dan latency.
4. Ia tidak bergantung pada klaim “rule engine baru”; GRULE tetap dinyatakan sebagai engine yang digunakan, sedangkan kontribusi penelitian berada pada **IR, guardrails, version binding, dan evaluasi**.

Status sekarang: **candidate contribution, belum demonstrated contribution**. Agar klaim sah, perlu menutup C-01, C-05 sampai C-09, dan C-12/C-13, lalu menjalankan eksperimen pada Bagian 9.

---

## 6. Secondary Contributions

Maksimal tiga kontribusi pendamping yang masih defensible:

1. **Temporal governance model untuk konfigurasi payroll.** Fokus bukan sekadar status approval, tetapi invariant no-gap/no-overlap dan ability to replay setiap payroll period menggunakan rule/rate/tax version yang persis sama.
2. **Component-level payroll provenance.** Setiap komponen gaji ditautkan ke rule version, rate/tax version, input fact, formula, rounding policy, actor approval, dan execution manifest.
3. **Quality-assurance framework untuk aturan payroll yang dibuat HRD.** Menggabungkan static validation, overlap/conflict checking, differential oracle, metamorphic relations, mutation testing, dan security fuzzing sebelum activation.

UI, role-based approval, atau pemisahan Laravel–Go sebaiknya diperlakukan sebagai supporting implementation, bukan kontribusi ilmiah mandiri.

---

## 7. Claims That Must Not Be Made

Jangan membuat klaim berikut berdasarkan bukti saat ini:

1. “Sistem menjamin akurasi payroll/pajak.” Belum ada oracle resmi atau dataset kesetaraan yang diaudit.
2. “Semua aturan payroll dapat dibuat tanpa coding.” DSL hanya mendukung subset field, operator, SET/ADD, dan formula aritmetika tertentu.
3. “Rule priority dan konflik ditangani secara deterministik.” Salience/hit policy belum diformalkan.
4. “Mendukung historical replay penuh.” Loader bergantung pada status current dan snapshot version belum lengkap.
5. “Audit trail immutable/tamper-proof.” Tabel audit masih mutable.
6. “Memiliki production fallback PHP.” Fallback hanya ada pada simulasi draft.
7. “Aman dari formula/DSL injection.” Validator Laravel dapat dilewati melalui endpoint Go langsung.
8. “Production-ready/scalable/high availability.” Belum ada hardening server, load test, HA, observability, atau deployment reproducible.
9. “Metode GROSS_UP telah didukung.” Cabang tersebut belum diimplementasikan.
10. “Hasil identik dengan spreadsheet.” Tidak ditemukan spreadsheet oracle atau laporan perbandingan.
11. “93,5% branch coverage.” Pengukuran terbaru menunjukkan **467/472 atau 98,94% condition coverage menggunakan Gobco**, bukan 93,5% universal branch coverage seluruh sistem.
12. “Go coverage 98,1% berarti 98,1% cabang.” `go tool cover -func` tetap melaporkan **statement coverage**; metrik condition coverage dilaporkan terpisah.
13. “Kebaruan terletak pada penggunaan GRULE/microservice.” Keduanya adalah pilihan teknologi, bukan otomatis kontribusi penelitian.
14. “Mudah digunakan HRD.” Tidak ada usability study, task completion rate, SUS, atau evidence pengguna nyata.

---

## 8. Missing Evidence

### 8.1 Evidence ilmiah yang tidak ditemukan

- Research question, hypothesis, protocol, baseline, dan preregistered metric.
- Dataset payroll anonim/sintetis yang representatif beserta expected results.
- Spreadsheet/reference implementation dan adjudikasi mismatch.
- Evidence bahwa nominal output cocok pada level komponen, bukan hanya total.
- Temporal replay report untuk payroll historis.
- Conflict/overlap corpus dan expected hit policy.
- Performance/load/memory/CPU benchmark.
- Failure-injection report untuk Go timeout, malformed response, unavailable service, dan partial DB/file failure.
- Security assessment/fuzz corpus untuk JSON, formula, field, nesting, dan GRL generation.
- Usability evaluation terhadap HRD/Director.
- Reproducibility package: runbook, container, seed, one-command experiment, pinned environment, dan CI report.

### 8.2 Inventaris test dan hasil yang dapat diverifikasi

- Laravel: **131 test methods** ditemukan, terdiri dari 32 Unit dan 99 Feature. Cakupan topiknya meliputi validator/white-box engine, taxable computation, attendance source, workflow tax/rule/rate, RBAC, salary result persistence, overtime/leave, dan integration regression.
- Eksekusi terisolasi yang berhasil: `RoleNormalizerUnitTest` dan `AuditTrailPresenterUnitTest`, **6 tests / 24 assertions**, lulus.
- Full PHP Unit suite tidak dapat diverifikasi dalam sesi audit karena setup mengandalkan database MySQL testing dan proses berhenti pada koneksi/setup sampai timeout. Ini adalah **hasil tidak lengkap**, bukan test failure maupun test pass.

#### Perbandingan Go sebelum dan sesudah perbaikan

| Indikator | Audit awal | Setelah perbaikan | Status |
|---|---:|---:|---|
| Test functions | 29 | **57** | Bertambah 28 functions |
| Statement coverage | 62,0% | **98,1%** | `go test -coverprofile` + `go tool cover -func` |
| Condition coverage | 200/472 = 42,37% | **467/472 = 98,94%** | Gobco v1.3.4 |
| HTTP handler `executeRules` | 0% statement | **100% statement** | Jalur 400, 500, dan 200 diuji |
| Seluruh Go suite | Lulus, 29 functions | **Lulus, 57 functions** | `go test ./... -count=1 -timeout=180s` |
| Race detector | Tidak dijalankan | **Terhalang environment** | `CGO_ENABLED=0`; compiler C tidak tersedia |

Test tambahan berada pada:

- [model_branch_test.go](C:/PROJECT/engine-rms/model_branch_test.go:1): 9 test functions untuk parsing tipe, alias, accessor, extra facts, dan malformed JSON.
- [utility_branch_test.go](C:/PROJECT/engine-rms/utility_branch_test.go:1): 5 test functions untuk decimal conversion/rounding, operator, emitter SET/ADD, dan summary classification.
- [executor_branch_test.go](C:/PROJECT/engine-rms/executor_branch_test.go:1): 14 test functions untuk condition AST, literals/membership, normalization, executor error paths, overtime fallback, GRL build error, dan HTTP handler.

Coverage artifacts yang menjadi evidence terbaru:

- [branch-coverage-go-improved.txt](C:/PROJECT/engine-rms/branch-coverage-go-improved.txt:1): Gobco condition coverage final.
- [statement-coverage-go.txt](C:/PROJECT/engine-rms/statement-coverage-go.txt:1): per-function statement coverage final.
- [statement-coverage-go.out](C:/PROJECT/engine-rms/statement-coverage-go.out:1): raw Go coverage profile.
- [branch-coverage-go.txt](C:/PROJECT/engine-rms/branch-coverage-go.txt:1): baseline sebelum remediation.
- [BRANCH_COVERAGE_GITBASH.md](C:/PROJECT/engine-rms/BRANCH_COVERAGE_GITBASH.md:1): instruksi reproduksi dari Git Bash.

Toolchain yang dipakai adalah Go 1.26.2 `windows/amd64`, module language version 1.25.6, dan Gobco 1.3.4. Perintah verifikasi utama:

```text
go test ./... -count=1 -timeout=180s
go test ./... -count=1 -timeout=180s -covermode=count -coverprofile=statement-coverage-go.out
go tool cover -func=statement-coverage-go.out
gobco
```

Statement coverage mencapai 100% pada calculator, decimal, emitter, model accessors/parsers, HTTP `executeRules`, sebagian besar translator/executor helpers, `literalValues`, membership, condition builder, wrapper executor, dan `operatorMap`. Pengecualian utama adalah `debugPrint` 0%, process entrypoint `main` 0%, `gruleLiteral` 95,2%, `buildMultiGRL` 89,5%, dan executor bertipe 97,0%. `main` tidak dipanggil dari unit test karena akan membuka listening server; handler yang menjalankan kontrak HTTP sudah diuji langsung dengan `httptest`.

Lima condition outcome yang belum tertutup adalah:

| Lokasi | Kondisi | Penilaian |
|---|---|---|
| [rule_executor.go:183](C:/PROJECT/engine-rms/rule_executor.go:183) | Error `json.Marshal(x)` ketika `x` statis bertipe `string` | Secara praktis infeasible melalui tipe sekarang; Go JSON marshal untuk string tidak gagal. |
| [rule_executor.go:396](C:/PROJECT/engine-rms/rule_executor.go:396) | Error marshal `Action.Code` | `Action.Code` statis `string`; alasan sama. |
| [rule_executor.go:400](C:/PROJECT/engine-rms/rule_executor.go:400) | Error marshal `Action.Type` | `Action.Type` statis `string`; alasan sama. |
| [rule_executor.go:524](C:/PROJECT/engine-rms/rule_executor.go:524) | `NewKnowledgeBaseInstance` gagal setelah builder sukses | Tidak tersedia injection seam untuk membuat library gagal pada state ini. |
| [rule_executor.go:529](C:/PROJECT/engine-rms/rule_executor.go:529) | `gruleEngine.Execute` mengembalikan error setelah GRL lolos build | Belum ditemukan input aman dan deterministik yang mencapai error ini; perlu engine abstraction/fault injection bila harus diuji. |

Jadi, angka 98,94% adalah **condition coverage pada package Go**, bukan branch coverage seluruh aplikasi Laravel–Go. `coverage-all.out` dan `coverage-wb.out` lama tetap tidak digunakan karena keduanya adalah profile `mode: count` yang tidak konsisten dengan source/test terbaru.

Catatan reproducibility: tiga test baru dan coverage artifacts saat pembaruan ini masih berada pada working tree dan belum menjadi bagian commit `b45b2bb4e1281a87dcca467adb54410b04f3d24f`. Sebelum dipakai dalam artikel, commit/tag seluruh test dan artifact-generation script, lalu regenerasi evidence pada CI dari commit tersebut.

### 8.3 Test gap kritis

- Same-component conflict: SET–SET, ADD–ADD, SET–ADD, priority tie, permutation order.
- Circular/output dependency dan >5.000 matching rules/MaxCycle.
- Historical backdate, effective boundary, no-gap/no-overlap, timezone/day boundary.
- Concurrent activation/approval/payroll creation dan Go race test.
- Timeout, reset, malformed JSON, invalid component type, partial result, retry/idempotency.
- HTTP malformed JSON dan 400/500/200 sudah diuji; **method restriction, body-size limit, authentication, replay protection, dan request timeout belum dapat diuji karena kontrol tersebut belum diimplementasikan**.
- Formula/field fuzzing dan injection regression.
- Property tests untuk rounding, monotonicity, bracket boundary, dan decomposition.
- Mutation testing untuk menguji kekuatan oracle; coverage baris saja tidak mengukur kemampuan test menemukan kesalahan. Prinsip ini konsisten dengan temuan literatur bahwa coverage dan kecukupan oracle adalah dimensi berbeda, misalnya [Mind the Gap](https://arxiv.org/abs/2309.02395).

---

## 9. Required Experiments

### E1 — Differential correctness against adjudicated oracle

**Tujuan:** membuktikan kesetaraan nominal, bukan hanya bahwa endpoint mengembalikan 200.

- Bentuk corpus minimum 30–50 profil pegawai × 12 periode, ditambah kasus batas sehingga menghasilkan setidaknya 500 payroll scenarios.
- Sertakan status kontrak, prorata, keterlambatan, lembur, bonus/deduction, tiap tax bracket, zero/negative guards, effective-date boundary, dan kombinasi rule konflik.
- Oracle harus berupa spreadsheet payroll yang sudah diverifikasi atau perhitungan manual oleh dua ahli independen; selisih diselesaikan melalui adjudikasi.
- Bandingkan per component code, taxable base, tax, gross, deduction, net, source rule/version, dan rounding—not only final net salary.
- Metric: exact-match rate, absolute/relative monetary error, mismatch category, dan 95% confidence interval. Untuk mata uang dengan rounding deterministik, target utama adalah exact match 100% pada corpus yang disetujui.

Differential testing membandingkan implementasi pada input sama dan memakai mismatch sebagai sinyal investigasi; ia tetap memerlukan adjudikasi karena dua implementasi dapat berbagi bug. Kerangka metode dapat merujuk pada pembahasan differential testing di [USENIX OSDI](https://www.usenix.org/system/files/osdi20-rigger.pdf), sambil menjelaskan adaptasinya ke payroll.

### E2 — Semantics-preservation and metamorphic testing

Generate AST rule valid, terjemahkan ke GRL, dan bandingkan dengan evaluator referensi. Tambahkan relasi metamorfik:

- menambah rule dengan condition selalu false tidak mengubah hasil;
- mengubah urutan rule independen tidak mengubah hasil;
- membagi satu komponen ADD menjadi dua jumlah yang ekuivalen menghasilkan total sama;
- menaikkan positive rate pada rule monotonic tidak menurunkan output;
- serialisasi-deserialisasi IR tidak mengubah semantics;
- ruleset dan manifest yang sama selalu menghasilkan hash/result sama.

Laporkan jumlah generated cases, seed, shrinked counterexamples, dan mutation score.

### E3 — Temporal consistency and replay

- Uji satu hari sebelum, tepat pada, dan satu hari sesudah `effective_from/effective_to` untuk rule, rate, dan tax.
- Uji future scheduling, approval terlambat, rejection, supersede, expiry, backdated correction, serta timezone Asia/Bangkok.
- Setelah configuration berubah beberapa kali, replay payroll lama dari manifest. Target: 100% exact result dan version binding.
- Jalankan concurrency test dua aktivasi/approval bersamaan. Invariant: tidak ada gap, overlap ilegal, duplicate version, atau lebih dari satu effective winner per key/period.

### E4 — Conflict-policy experiment

Definisikan secara formal kebijakan `UNIQUE`, `FIRST`, `PRIORITY`, dan `COLLECT_SUM` per component. Jalankan seluruh permutation urutan ruleset dan buktikan hasil invariant terhadap serialization order ketika policy mengharuskannya. Ukur berapa konflik yang ditemukan saat publish/activate dan berapa yang lolos ke runtime.

### E5 — Security and robustness

- Fuzz JSON decoder, deep nesting, oversized body, field/operator/action, Unicode, extreme numeric, formula tokens, dan generated GRL.
- Test unauthenticated/replayed/tampered service request.
- Tetapkan max body, rule count, leaf count, formula length, execution deadline, dan memory budget.
- Laporkan crash-free executions, rejection accuracy, p95 rejection latency, serta seluruh counterexample.

### E6 — Performance and failure injection

Benchmark 1, 10, 50, 100, dan 500 rules pada concurrency 1/10/50/100. Ukur throughput, p50/p95/p99 latency, CPU, peak memory, allocation, error rate, serta waktu knowledge construction versus execution. Jalankan dengan race detector.

Inject timeout, connection refusal, slow response, malformed response, DB failure setelah upload, dan duplicate retry. Target harus dinyatakan sebagai SLO yang realistis; jangan menyimpulkan “scalable” hanya karena satu benchmark lokal.

### E7 — Governance/usability study

Jika artikel menonjolkan HRD non-programmer, lakukan studi dengan 8–12 peserta representatif:

- tugas membuat, memperbaiki, submit, approve/reject, menjadwalkan, dan menelusuri sumber nominal;
- ukur task success, completion time, error/invalid-rule rate, help requests, dan SUS;
- bandingkan dengan baseline form/config lama atau authoring manual;
- rekam apakah validator dan simulation benar-benar mencegah kesalahan sebelum activation.

Tanpa eksperimen ini, UI hanya boleh dijelaskan sebagai implementasi, bukan sebagai kontribusi usability.

---

## 10. Sinta 3 Readiness Score

| Dimensi | Bobot | Skor | Alasan |
|---|---:|---:|---|
| Kebaruan ilmiah | 25 | **14** | Kandidat typed translator/provenance ada, tetapi mayoritas fitur adalah praktik BRMS umum dan novelty belum dibandingkan secara formal. |
| Ketelitian metodologi | 20 | **10** | Branch/error-path testing sudah jauh lebih sistematis, tetapi belum ada research design, oracle, baseline, hypothesis, atau statistical protocol. |
| Kekuatan evaluasi | 25 | **11** | Go mencapai 98,1% statement dan 98,94% condition coverage, tetapi belum ada differential dataset, temporal/conflict/performance/security/usability experiment. |
| Implementasi teknis | 15 | **12** | Jalur end-to-end nyata dan cukup kaya; dikurangi karena trust-boundary, temporal replay, conflict semantics, dan atomicity. |
| Reproducibility | 10 | **5** | Test, perintah Git Bash, dan artefak coverage tersedia, tetapi test baru belum diikat ke commit/tag dan belum diregenerasi CI; container, dataset, deployment, dan full PHP run juga belum reproducible. |
| Kesesuaian scope jurnal | 5 | **5** | Relevan untuk software engineering, information systems, decision support, atau applied computing bila fokus dipersempit. |
| **Total** | **100** | **57/100** | **Implementasi dan white-box testing kuat, tetapi evaluasi ilmiah eksternal serta reproducibility masih lemah.** |

Interpretasi: berada pada rentang **50–64**. Remediation coverage menaikkan keyakinan terhadap internal Go implementation, tetapi tidak mengubah kelas kesiapan karena validitas ilmiah masih bergantung pada external oracle, temporal replay, conflict semantics, security, performance, dan reproducibility. Setelah test di-commit/CI serta P0/P1 dan E1–E6 selesai, skor realistis dapat naik ke kisaran 72–80; E7 diperlukan bila klaim utama melibatkan kemudahan HRD atau organizational governance.

---

## 11. Reviewer Simulation

### Reviewer 1 — Software Engineering

**Kekuatan:** sistem bukan mock-up; ada trace dari UI sampai persistence, typed validation, version workflow, dan engine terpisah. Source cukup besar untuk studi kasus nyata.

**Kritik:** paper berisiko menjadi laporan implementasi. Semantik translator tidak diformalkan, priority tidak menjadi salience, conflict policy tidak ada, historical replay gagal, dan architecture memiliki controller besar. Tidak ada baseline atau ablation.

**Keputusan simulasi:** **Major revision / reject-and-resubmit.** Dapat berubah menjadi accept bila paper memusatkan kontribusi pada typed IR + semantics-preservation + replayable manifest dan menyediakan eksperimen E1–E6.

### Reviewer 2 — Information Systems

**Kekuatan:** workflow HRD–Director, governance, audit, dan separation rules/configuration relevan untuk organizational control.

**Kritik:** tidak ada evidence pengguna, adoption context, task improvement, reduction of payroll errors, governance effectiveness, atau perceived usefulness. RBAC dan approval saja merupakan fitur produk umum.

**Keputusan simulasi:** **Major revision.** Bila tidak ada studi pengguna, hilangkan klaim usability/organizational impact dan posisikan paper sebagai software-engineering validation study.

### Reviewer 3 — Testing / Rule Engine

**Kekuatan:** terdapat Go and PHP tests, condition tree, formula matrix, rounding, two-pass tax, dan `source_rule` trace.

**Kritik:** coverage internal kini tinggi—98,1% statement dan 98,94% condition—serta handler telah diuji. Namun belum ada oracle payroll, property/mutation/fuzz testing, conflict permutations end-to-end, temporal boundaries lintas versi, concurrency/race result, atau service failure injection. Fallback PHP tidak otomatis menjadi oracle karena dapat memiliki semantics berbeda.

**Keputusan simulasi:** **Reject dalam bentuk sekarang; resubmit setelah evaluation overhaul.** Reviewer akan meminta corpus publik/anonim, exact component comparison, mutation score, dan counterexample reporting.

---

## 12. Recommended Article Positioning

### Posisi yang disarankan

**Bukan:** “Rancang bangun sistem payroll berbasis rule engine menggunakan Laravel dan Golang.” Posisi ini terlalu implementatif dan teknologi-sentris.

**Disarankan:** studi software engineering/design-science tentang **penerjemahan aman dan dapat direplay dari aturan payroll yang dibuat pengguna bisnis ke executable rule language**, dengan evaluasi correctness, temporal consistency, traceability, dan performance.

### Rumusan masalah

Organisasi perlu mengubah aturan payroll dan konfigurasi rate/tax tanpa redeploy source code, tetapi dynamic authoring menimbulkan risiko type error, konflik aturan, perubahan temporal yang tidak dapat direplay, serta hasil nominal yang sulit diaudit.

### Pertanyaan penelitian yang disarankan

- **RQ1:** Seberapa akurat typed payroll-rule IR dan translator GRL mempertahankan semantics terhadap oracle yang telah diadjudikasi?
- **RQ2:** Seberapa efektif version-bound execution manifest menjamin temporal consistency dan exact historical replay?
- **RQ3:** Seberapa efektif static validation, conflict policy, dan provenance mencegah aturan ambigu serta menjelaskan setiap komponen payroll?
- **RQ4:** Berapa overhead latency dan resource dari governance/translation layer pada ukuran ruleset dan concurrency yang berbeda?
- **RQ5 opsional:** Apakah authoring bertipe meningkatkan task success dan menurunkan error HRD dibanding baseline?

### Metode

Gunakan design-science untuk artefak IR/manifest, lalu evaluasi kuantitatif melalui E1–E6. Tambahkan E7 hanya bila paper mengklaim dampak manusia/organisasi. Sertakan baseline: konfigurasi/perhitungan lama, evaluator referensi, dan versi tanpa guardrails atau tanpa version manifest untuk ablation.

### Batas kontribusi

Nyatakan Laravel, Go, dan GRULE sebagai implementation vehicle. Klaim utama harus tetap berlaku secara konseptual bila teknologi diganti; dengan begitu kontribusi berada pada metode, bukan framework.

---

## 13. Usulan Judul Artikel

### Bahasa Indonesia

1. **Representasi Aturan Payroll Bertipe dan Penerjemahan Terjaga ke GRL untuk Perhitungan yang Dapat Direplay**
2. **Validasi Diferensial Aturan Payroll Dinamis dengan Pengikatan Versi dan Provenance Tingkat Komponen**
3. **Menjamin Konsistensi Temporal pada Rule Engine Payroll melalui Execution Manifest Berbasis Versi**
4. **Deteksi Konflik dan Pelacakan Asal Nominal pada Sistem Payroll Berbasis Aturan yang Dikelola HRD**
5. **Kerangka Pengujian Semantik untuk Penerjemahan Aturan Payroll dari Model Bertipe ke GRULE**

### English

1. **A Typed Payroll Rule Representation and Guarded GRL Translation for Replayable Computation**
2. **Differential Validation of Dynamic Payroll Rules with Version Binding and Component-Level Provenance**
3. **Ensuring Temporal Consistency in Payroll Rule Engines through Versioned Execution Manifests**
4. **Conflict Detection and Monetary Provenance in Business-Authored Payroll Rules**
5. **A Semantic Testing Framework for Translating Typed Payroll Rules into GRULE**

Judul 1 atau 2 paling kuat. Hindari memasukkan “Laravel–Go” pada judul kecuali jurnal memang berfokus pada laporan implementasi teknologi.

---

## 14. Final Action Plan

### P0 — Sebelum menulis klaim hasil

1. **Tetapkan kontribusi tunggal:** typed IR + guarded translator + replayable version manifest + differential evidence.
2. **Bekukan vocabulary dan semantics:** field types, operator, rounding, SET/ADD, tax method, hit policy, precedence, null/missing facts, date/timezone.
3. **Hentikan klaim yang tercantum pada Bagian 7** sampai evidence tersedia.

### P1 — Perbaikan teknis yang memengaruhi validitas penelitian

1. **Bangun immutable execution manifest.** Simpan payroll run ID/correlation ID, canonical facts hash, rule/rate/tax version IDs, IR/GRL hash, engine/library/build version, rounding policy, output hash, actor, dan timestamps.
2. **Perbaiki temporal model.** Tambahkan `SCHEDULED` untuk rule, pisahkan governance status dari valid-time, cegah gap/overlap, dan pilih versi berdasarkan period. Historical replay tidak boleh bergantung pada status `ACTIVE` hari ini.
3. **Formalkan conflict semantics.** Tambahkan hit policy per target/component, emit GRULE salience, validasi overlap saat activation, dan buat dependency DAG bila output-to-output dependency memang dibutuhkan. Tolak cycle/ambiguity.
4. **Amankan Go sebagai trust boundary.** Validasi AST/formula secara independen, hapus raw-field fallback, batasi payload/depth/rule count/execution time, POST-only, authentication service-to-service, safe errors, server timeouts, recovery, dan observability.
5. **Buat payroll atomik/idempotent.** Unique employee-period, idempotency key, transaction/outbox, file staging/cleanup, dan audit event dalam unit konsistensi yang jelas.
6. **Lengkapi tax semantics.** Implementasikan atau tolak `GROSS_UP`; definisikan bracket boundary dan rounding; simpan tax version pada manifest.
7. **Refactor application layer.** Pindahkan orkestrasi dari controller besar ke use-case services/state machine; satukan decimal/formula policy.

### P2 — Paket eksperimen

**Sudah selesai:** perluasan white-box Go menjadi 57 test functions, 98,1% statement coverage, 98,94% condition coverage, serta HTTP handler 400/500/200. Ini menjadi baseline internal-correctness, bukan eksperimen utama artikel.

1. Jalankan E1 differential oracle dan publikasikan corpus anonim/sintetis beserta expected output.
2. Lanjutkan E2 dengan property/metamorphic/mutation suite; condition coverage tinggi tidak menggantikan oracle-strength measurement.
3. Jalankan E3 temporal/concurrency replay suite, termasuk race detector pada CI yang mendukung CGO.
4. Jalankan E4 conflict-policy permutation suite.
5. Jalankan E5 security fuzz dan E6 performance/failure injection.
6. Jalankan E7 hanya bila paper mengeklaim usability/organizational benefits.

### P3 — Reproducibility dan penulisan

1. Commit/tag tiga test baru, panduan, dan generator artifact; jangan memakai coverage dari working tree anonim sebagai evidence final.
2. Sediakan container/compose atau setup satu perintah untuk Laravel, MySQL, dan Go.
3. Tambahkan CI yang menjalankan migration, PHP tests, Go tests, race/fuzz smoke tests, Gobco, dan statement coverage dari commit yang sama.
4. Tulis data dictionary, schema IR, state-transition diagram, threat model, dan experiment protocol.
5. Laporkan seluruh mismatch/counterexample dan perubahan sistem akibat eksperimen; jangan hanya melaporkan hasil sukses.
6. Gunakan skor coverage sebagai informasi tambahan. Laporkan dengan tepat sebagai statement/condition coverage dan sertakan mutation score serta oracle quality.

### Gate pengiriman artikel

Artikel baru layak dikirim ketika seluruh kondisi berikut terpenuhi:

- exact component-level match pada corpus oracle yang disetujui;
- historical replay 100% pada seluruh temporal scenarios;
- tidak ada konflik ambigu yang lolos activation tanpa policy;
- direct Go endpoint menolak seluruh payload ilegal pada regression/fuzz corpus;
- concurrency invariants lulus;
- benchmark dan failure behavior terdokumentasi;
- repository eksperimen dapat dijalankan ulang oleh pihak ketiga;
- klaim artikel dapat ditautkan ke tabel/figure/result, bukan hanya screenshot UI atau potongan source.

---

## Ringkasan Akhir

Source menunjukkan **sistem payroll berbasis aturan yang nyata dan cukup matang secara implementasi**, bukan CRUD payroll biasa. White-box evidence Go kini kuat dengan 57 test functions, 98,1% statement coverage, dan 98,94% condition coverage. Akan tetapi, komponen individualnya belum otomatis baru menurut literatur dan produk BRMS yang sudah mapan, dan coverage internal tidak membuktikan kesetaraan nominal terhadap kebutuhan payroll eksternal. Nilai penelitian paling defensible terletak pada penggabungan typed translation, version-bound replay, conflict semantics, dan component-level provenance—**asalkan** kesetaraan nominal, konsistensi temporal, keamanan, serta performanya dibuktikan melalui eksperimen yang dapat direplikasi.
