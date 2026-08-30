let proofModalInstance;
let currentSalaryData = null;
const TAX_COMPONENT_KEYWORDS = [
    "PPH",
    "PPH21",
    "TAX",
    "PAJAK",
    "BPJS",
];

function formatCurrency(amount) {
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(amount);
}

function formatDate(dateString) {
    const date = new Date(dateString);
    const options = {
        weekday: "long",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    };
    return date.toLocaleDateString("id-ID", options);
}

function getUrlParameter(name) {
    name = name.replace(/[\[]/, "\\[").replace(/[\]]/, "\\]");
    const regex = new RegExp("[\\?&]" + name + "=([^&#]*)");
    const results = regex.exec(location.search);
    return results === null
        ? ""
        : decodeURIComponent(results[1].replace(/\+/g, " "));
}

function escapeHtml(value) {
    return String(value ?? "")
        .replaceAll("&", "&amp;")
        .replaceAll("<", "&lt;")
        .replaceAll(">", "&gt;")
        .replaceAll('"', "&quot;")
        .replaceAll("'", "&#39;");
}

function normalizeComponentAmount(component) {
    return Number(component?.amount ?? component?.value ?? 0);
}

function normalizeComponentLabel(component, fallbackLabel) {
    const name = String(component?.name || "").trim();
    const code = String(component?.code || "").trim().toUpperCase();

    if (name && code && name.toUpperCase() !== code) {
        return `${name} (${code})`;
    }

    if (name) {
        return name;
    }

    if (code) {
        return code;
    }

    return fallbackLabel;
}

function isTaxDeductionComponent(component) {
    const haystack =
        `${String(component?.code || "").toUpperCase()} ` +
        `${String(component?.name || "").toUpperCase()}`;
    return TAX_COMPONENT_KEYWORDS.some((keyword) => haystack.includes(keyword));
}

function normalizeBreakdownItems(items, defaultType) {
    if (!Array.isArray(items)) {
        return [];
    }

    return items
        .map((item) => ({
            code: String(item?.code || ""),
            name: String(item?.name || item?.code || "Komponen"),
            type: String(item?.type || defaultType || "").toUpperCase(),
            amount: normalizeComponentAmount(item),
        }))
        .filter((item) => item.amount !== 0);
}

function getOriginalBasicSalary(data, fallbackGrossSalary = 0) {
    return Number(
        data.basic_salary ||
        data.master_salary_amount ||
        data.calculation_facts?.employee?.basic_salary ||
        data.rule_engine_result?.summary?.basic_salary ||
        fallbackGrossSalary ||
        0
    );
}

function renderBreakdownList(targetElementId, components, options = {}) {
    const targetElement = document.getElementById(targetElementId);
    if (!targetElement) {
        return;
    }

    const items = Array.isArray(components) ? components : [];
    if (!items.length) {
        targetElement.innerHTML = `<div class="component-breakdown-empty">${escapeHtml(
            options.emptyText || "Belum ada data."
        )}</div>`;
        return;
    }

    const rowsHtml = items
        .map((component) => {
            const label = normalizeComponentLabel(
                component,
                options.fallbackLabel || "Komponen"
            );
            const amount = normalizeComponentAmount(component);
            const componentCode = String(component?.code || "").trim().toUpperCase();
            const codeMeta = componentCode ? `<span>${escapeHtml(componentCode)}</span>` : "";
            const kindBadge = options.withDeductionKind
                ? `<span class="component-kind ${isTaxDeductionComponent(component) ? "tax" : "rule"}">${isTaxDeductionComponent(component) ? "Pajak" : "Rule"
                }</span>`
                : "";

            return `
                <div class="component-breakdown-row">
                    <div class="component-breakdown-label">
                        ${escapeHtml(label)}
                        <div class="component-breakdown-meta">
                            ${codeMeta}
                            ${kindBadge}
                        </div>
                    </div>
                    <div class="component-breakdown-amount">${escapeHtml(
                formatCurrency(amount)
            )}</div>
                </div>
            `;
        })
        .join("");

    targetElement.innerHTML = rowsHtml;
}

function renderBreakdownSummary(data, grossSalary, totalDeductions) {
    const earningsRaw = normalizeBreakdownItems(data.earnings, "EARNING")
        .filter((item) => String(item.code || "").toUpperCase() !== "BASIC_SALARY");
    const earnings = [...earningsRaw];

    let deductions = normalizeBreakdownItems(data.deductions, "DEDUCTION");
    if (!deductions.length && totalDeductions > 0) {
        deductions = [
            {
                code: "PPH21",
                name: "PPh 21",
                type: "DEDUCTION",
                amount: Number(data.pph21 || totalDeductions),
            },
        ];
    }

    const earningTotal = earnings.reduce(
        (sum, item) => sum + normalizeComponentAmount(item),
        0
    );
    const deductionTotal = deductions.reduce(
        (sum, item) => sum + normalizeComponentAmount(item),
        0
    );
    const safeDeductionTotal = deductionTotal > 0 ? deductionTotal : totalDeductions;

    const earningTotalElement = document.getElementById("earning-component-total");
    const deductionTotalElement = document.getElementById("deduction-component-total");
    if (earningTotalElement) {
        earningTotalElement.textContent = formatCurrency(earningTotal);
    }
    if (deductionTotalElement) {
        deductionTotalElement.textContent = formatCurrency(safeDeductionTotal);
    }

    renderBreakdownList("earning-component-list", earnings, {
        emptyText: "Belum ada komponen pendapatan.",
        fallbackLabel: "Komponen Pendapatan",
    });
    renderBreakdownList("deduction-component-list", deductions, {
        emptyText: "Belum ada komponen potongan.",
        fallbackLabel: "Komponen Potongan",
        withDeductionKind: true,
    });
}

async function loadSalaryDetail() {
    const salaryId = getUrlParameter("id");

    console.log("URL:", window.location.href);
    console.log("Salary ID from URL:", salaryId);

    if (!salaryId || salaryId === "null" || salaryId === "") {
        showError(
            "ID slip gaji tidak ditemukan. Silakan kembali ke halaman riwayat."
        );
        return;
    }

    try {
        showLoading();

        const response = await fetch(`/api/salary/detail/${salaryId}`);
        const result = await response.json();

        if (!response.ok) {
            throw new Error(result.message || "Gagal memuat data");
        }

        if (result.success && result.data) {
            currentSalaryData = result.data;
            displaySalaryDetail(result.data);
        } else {
            throw new Error(result.message || "Data tidak ditemukan");
        }
    } catch (error) {
        console.error("Error loading salary detail:", error);
        showError(error.message);
    }
}

function displaySalaryDetail(data) {
    // Hide loading, show content
    document.getElementById("loading-indicator").classList.add("d-none");
    document.getElementById("detail-content").classList.remove("d-none");

    // Populate form fields
    document.getElementById("employee-name").value =
        data.employee_name || "N/A";
    document.getElementById("salary-amount").value = formatCurrency(
        data.salary_amount || 0
    );
    document.getElementById("salary-date").value = formatDate(data.salary_date);

    // Tampilkan detail gaji
    const basicSalary = getOriginalBasicSalary(data);
    const grossSalary = Number(data.gross_salary || basicSalary || 0);
    const netSalary = Number(data.net_salary || data.salary_amount || 0);
    const totalDeductions = Number(
        data.total_deductions ||
        data.pph21 ||
        Math.max(grossSalary - netSalary, 0)
    );

    document.getElementById("gross-salary-display").textContent =
        formatCurrency(basicSalary);
    document.getElementById("pph21-display").textContent =
        formatCurrency(totalDeductions);
    document.getElementById("net-salary-display").textContent =
        formatCurrency(netSalary);

    const taxComputation = data.tax_computation || data.rule_engine_result?.tax_computation || null;
    const taxSourceRaw =
        data.tax_source ||
        data.calculation_facts?.source?.tax_source ||
        (taxComputation ? "taxable_components" : "");

    const taxSourceLabelMap = {
        taxable_components: "Komponen Taxable (Rule Engine)",
        company_taxes: "Master Company Tax",
        manual_override: "Input Manual",
        master_salary_pph21: "Master Salary (PPh21 Lama)",
    };
    const taxSourceLabel = taxSourceLabelMap[taxSourceRaw] || (taxSourceRaw ? taxSourceRaw : "-");

    document.getElementById("tax-source-display").textContent = taxSourceLabel;
    document.getElementById("taxable-income-display").textContent = taxComputation
        ? formatCurrency(Number(taxComputation.taxable_income || 0))
        : "-";
    document.getElementById("computed-tax-display").textContent = taxComputation
        ? formatCurrency(Number(taxComputation.computed_tax || 0))
        : formatCurrency(Number(data.pph21 || 0));

    renderBreakdownSummary(data, grossSalary, totalDeductions);

    // Handle transfer proof
    displayTransferProof(data.transfer_proof, data.employee_name);

    // Tambahkan event listener untuk button cetak
    document
        .getElementById("cetak-button")
        .addEventListener("click", function () {
            generatePayslipFromDetail(data);
        });
}

function displayTransferProof(proofPath, employeeName) {
    const proofActions = document.getElementById("proof-actions");
    const viewBtn = document.getElementById("view-proof-btn");

    if (proofPath) {
        // Show action button (hanya Lihat Bukti)
        proofActions.classList.remove("d-none");
    } else {
        proofActions.classList.add("d-none");
    }
}

// Fungsi untuk generate payslip dari detail (MENGGUNAKAN DESAIN SEBELUMNYA)
function generatePayslipFromDetail(data) {
    const formatRupiah = (number) => {
        return new Intl.NumberFormat("id-ID", {
            style: "currency",
            currency: "IDR",
            minimumFractionDigits: 0,
        }).format(number);
    };

    const terbilang = (nilai) => {
        nilai = Math.floor(Number(nilai) || 0);

        const huruf = [
            "",
            "Satu",
            "Dua",
            "Tiga",
            "Empat",
            "Lima",
            "Enam",
            "Tujuh",
            "Delapan",
            "Sembilan",
            "Sepuluh",
            "Sebelas",
        ];

        const penyebut = (n) => {
            n = Math.floor(n);

            if (n < 12) {
                return huruf[n];
            } else if (n < 20) {
                return penyebut(n - 10) + " Belas";
            } else if (n < 100) {
                return (
                    penyebut(Math.floor(n / 10)) +
                    " Puluh " +
                    penyebut(n % 10)
                );
            } else if (n < 200) {
                return "Seratus " + penyebut(n - 100);
            } else if (n < 1000) {
                return (
                    penyebut(Math.floor(n / 100)) +
                    " Ratus " +
                    penyebut(n % 100)
                );
            } else if (n < 2000) {
                return "Seribu " + penyebut(n - 1000);
            } else if (n < 1000000) {
                return (
                    penyebut(Math.floor(n / 1000)) +
                    " Ribu " +
                    penyebut(n % 1000)
                );
            } else if (n < 1000000000) {
                return (
                    penyebut(Math.floor(n / 1000000)) +
                    " Juta " +
                    penyebut(n % 1000000)
                );
            } else if (n < 1000000000000) {
                return (
                    penyebut(Math.floor(n / 1000000000)) +
                    " Miliar " +
                    penyebut(n % 1000000000)
                );
            }

            return (
                penyebut(Math.floor(n / 1000000000000)) +
                " Triliun " +
                penyebut(n % 1000000000000)
            );
        };

        return (
            penyebut(nilai)
                .replace(/\s+/g, " ")
                .trim() + " Rupiah"
        );
    };

    const escapeHtml = (value) =>
        String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");

    const normalizeItems = (items) =>
        Array.isArray(items)
            ? items
                .map((item) => ({
                    code: String(item.code || ""),
                    name: String(item.name || item.code || "-"),
                    amount: Number(item.amount || 0),
                }))
                .filter((item) => item.amount !== 0)
            : [];

    const basicSalary = getOriginalBasicSalary(data);
    const grossSalary = Number(data.gross_salary || basicSalary || 0);
    const netSalary = Number(data.net_salary || data.salary_amount || 0);
    const fallbackPph21 = Number(data.pph21 || 0);

    const earningsRaw = normalizeItems(data.earnings);
    const deductionsRaw = normalizeItems(data.deductions);

    const earnings = earningsRaw.filter((item) => String(item.code || "").toUpperCase() !== "BASIC_SALARY");
    const deductions = [...deductionsRaw];
    if (deductions.length === 0 && fallbackPph21 > 0) {
        deductions.push({
            code: "PPH21",
            name: "PPh 21",
            amount: fallbackPph21,
        });
    }

    const totalPenghasilan = grossSalary;
    const totalPotongan = Number(
        data.total_deductions ||
        deductions.reduce((sum, item) => sum + item.amount, 0) ||
        fallbackPph21
    );
    const penerimaanBersih = Number(data.net_salary || data.salary_amount || totalPenghasilan - totalPotongan);

    const formatComponentName = (item) => {
        const code = String(item?.code || "").trim().toUpperCase();
        const name = String(item?.name || item?.code || "-").trim();

        if (name && code && name.toUpperCase() !== code) {
            return `${name} (${code})`;
        }

        return name || code || "-";
    };

    const earningRows = earnings.length
        ? earnings
            .map(
                (item) => `
            <tr>
                <td>${escapeHtml(formatComponentName(item))}</td>
                <td class="text-right">${escapeHtml(formatRupiah(item.amount))}</td>
            </tr>
        `
            )
            .join("")
        : `
        <tr>
            <td colspan="2" class="text-center">-</td>
        </tr>
    `;

    const deductionRows = deductions.length
        ? deductions
            .map(
                (item) => `
            <tr>
                <td>${escapeHtml(formatComponentName(item))}</td>
                <td class="text-right">${escapeHtml(formatRupiah(item.amount))}</td>
            </tr>
        `
            )
            .join("")
        : `
        <tr>
            <td colspan="2" class="text-center">-</td>
        </tr>
    `;

    const earningDetailItems = [
        ...(basicSalary > 0
            ? [
                {
                    code: "BASIC_SALARY",
                    name: "Gaji Pokok",
                    amount: basicSalary,
                },
            ]
            : []),
        ...earnings,
    ];
    const detailRows = [
        ...earningDetailItems.map((item) => ({
            kind: "Pendapatan",
            source: "Earning",
            component: formatComponentName(item),
            amount: Number(item.amount || 0),
        })),
        ...deductions.map((item) => ({
            kind: "Potongan",
            source: isTaxDeductionComponent(item) ? "Pajak" : "Rule",
            component: formatComponentName(item),
            amount: Number(item.amount || 0),
        })),
    ];
    const detailBreakdownRows = detailRows.length
        ? detailRows
            .map(
                (item) => `
                <tr>
                    <td>${escapeHtml(item.kind)}</td>
                    <td>${escapeHtml(item.source)}</td>
                    <td>${escapeHtml(item.component)}</td>
                    <td class="text-right">${escapeHtml(formatRupiah(item.amount))}</td>
                </tr>
            `
            )
            .join("")
        : `
            <tr>
                <td colspan="4" class="text-center">Tidak ada rincian komponen.</td>
            </tr>
        `;

    const paymentDate = new Date(data.salary_date);
    const bulan = paymentDate.toLocaleDateString("id-ID", { month: "long" });
    const tahun = paymentDate.getFullYear();
    const tanggalCetak = new Date().toLocaleDateString("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
    });

    const slipHTML = `
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Slip Gaji Karyawan</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #000;
            margin: 50px;
        }
        hr { border-top: 2px solid #000; }
        .text-center { text-align: center; }
        .row { display: flex; justify-content: space-between; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        td { padding: 3px 0; vertical-align: top; }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-top: 24px;
        }
        .summary-card {
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 10px 12px;
        }
        .summary-title {
            margin: 0 0 8px;
            font-size: 13px;
            letter-spacing: .04em;
        }
        .summary-table {
            margin-top: 0;
        }
        .summary-table td {
            padding: 4px 0;
            font-size: 12px;
        }
        .summary-table td.label {
            width: 62%;
            padding-right: 8px;
        }
        .summary-table td.sep {
            width: 16px;
            text-align: center;
        }
        .summary-table td.amount {
            width: 38%;
            text-align: right;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
            font-weight: 600;
        }
        .summary-table tr.total-row td {
            border-top: 1px dashed #9ca3af;
            padding-top: 7px;
            font-weight: 700;
        }
        .summary-table tr.empty-row td {
            text-align: center;
            color: #6b7280;
        }
        .detail-table th,
        .detail-table td {
            border: 1px solid #d1d5db;
            padding: 6px 8px;
            font-size: 12px;
        }
        .detail-table th {
            background: #f3f4f6;
            text-align: left;
        }
        .text-right { text-align: right; }
        .border-box {
            border: 1px solid #000;
            padding: 6px;
            margin-top: 10px;
            text-align: center;
            font-weight: bold;
        }
        small { font-size: 0.9rem; }
        .right { text-align: right; }
        @media print {
            body { margin: 20mm; }
            .no-print { display: none; }
        }

        .detail-table {
            width: 100%;
            table-layout: fixed;
        }

        .detail-table th:first-child,
        .detail-table td:first-child {
            width: 70%;
        }

        .detail-table th:last-child,
        .detail-table td:last-child {
            width: 30%;
        }

        .text-right {
            text-align: right;
            white-space: nowrap;
        }
    </style>
</head>
<body onload="window.print()">

    <div class="text-center">
        <h3><strong>CV Mascitra Teknolog Indonesia</strong></h3>
        <p>Tegal Besar Permai 1, Blk.AB No.9, Kec. Kaliwates, Kabupaten Jember, Jawa Timur 68132</p>
        <hr>
        <h4><strong>SLIP GAJI KARYAWAN</strong></h4>
    </div>

    <div style="margin-top: 30px;">
        <table>
            <tr><td>Periode</td><td>:</td><td><strong>${bulan} ${tahun}</strong></td></tr>
            <tr><td>Nama</td><td>:</td><td><strong>${data.employee_name || "N/A"
        }</strong></td></tr>
        </table>
    </div>

    
        <div style="margin-top: 24px;">
            <h4><strong>PENGHASILAN</strong></h4>
            <table class="detail-table">
                <thead>
                    <tr>
                        <th>Komponen</th>
                        <th class="text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Gaji Pokok</td>
                        <td class="text-right">${formatRupiah(basicSalary)}</td>
                    </tr>
                    ${earningRows}
                    <tr>
                        <td><strong>Total Penghasilan (A)</strong></td>
                        <td class="text-right">
                            <strong>${formatRupiah(totalPenghasilan)}</strong>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div style="margin-top: 20px;">
            <h4><strong>POTONGAN</strong></h4>
            <table class="detail-table">
                <thead>
                    <tr>
                        <th>Komponen</th>
                        <th>Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    ${deductionRows}
                    <tr>
                        <td><strong>Total Potongan (B)</strong></td>
                        <td class="text-right">
                            <strong>${formatRupiah(totalPotongan)}</strong>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    

    

    <div class="border-box" style="margin-top: 20px;">
        PENERIMAAN BERSIH (A-B) = ${formatRupiah(penerimaanBersih)}
    </div>

    <div class="text-center" style="margin-top:10px;">
        <small>
            <strong>Terbilang:</strong>
            ${terbilang(penerimaanBersih)}
        </small>
    </div>

    <div class="right" style="margin-top: 50px;">
        <p>Jember, ${tanggalCetak}</p>
        <p><strong>CEO Mascitra.com</strong></p>
        <br><br>
        <p><strong><u>Citra Darma Wida</u></strong></p>
    </div>

    <div class="text-center no-print" style="margin-top: 20px;">
        <button onclick="window.close()" style="padding: 10px 20px; background: #dc3545; color: white; border: none; cursor: pointer;">
            Tutup Jendela
        </button>
    </div>
</body>
</html>
    `;

    const printWindow = window.open("", "_blank", "width=800,height=600");
    printWindow.document.open();
    printWindow.document.write(slipHTML);
    printWindow.document.close();
}



function showLoading() {
    document.getElementById("loading-indicator").classList.remove("d-none");
    document.getElementById("detail-content").classList.add("d-none");
    document.getElementById("error-message").classList.add("d-none");
}

function showError(message) {
    document.getElementById("loading-indicator").classList.add("d-none");
    document.getElementById("detail-content").classList.add("d-none");

    const errorMessage = document.getElementById("error-message");
    const errorText = document.getElementById("error-text");

    errorText.textContent = message;
    errorMessage.classList.remove("d-none");
}

function retryLoadData() {
    loadSalaryDetail();
}

// Load data when page is ready
document.addEventListener("DOMContentLoaded", function () {
    loadSalaryDetail();
});
