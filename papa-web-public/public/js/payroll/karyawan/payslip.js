function readJsonConfig(elementId) {
    const el = document.getElementById(elementId);
    if (!el) {
        return {};
    }

    try {
        return JSON.parse(el.textContent || "{}");
    } catch (error) {
        console.error("Invalid JSON config:", elementId, error);
        return {};
    }
}

const employeePayslipConfig = readJsonConfig("employee-payslip-config");
let employeePayslips = [];

function formatCurrency(amount) {
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));
}

function escapeHtml(value) {
    return String(value ?? "")
        .replaceAll("&", "&amp;")
        .replaceAll("<", "&lt;")
        .replaceAll(">", "&gt;")
        .replaceAll('"', "&quot;")
        .replaceAll("'", "&#39;");
}

function parseLocalDate(dateString) {
    if (!dateString) {
        return null;
    }

    const datePart = String(dateString).trim().slice(0, 10);
    if (/^\d{4}-\d{2}-\d{2}$/.test(datePart)) {
        const [year, month, day] = datePart.split("-").map(Number);
        return new Date(year, month - 1, day);
    }

    const parsed = new Date(dateString);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

function formatDate(dateString, options = {}) {
    const parsed = parseLocalDate(dateString);
    if (!parsed) {
        return "-";
    }

    return parsed.toLocaleDateString("id-ID", {
        day: options.day || "2-digit",
        month: options.month || "short",
        year: "numeric",
    });
}

function formatPeriod(dateString) {
    const parsed = parseLocalDate(dateString);
    if (!parsed) {
        return "-";
    }

    return parsed.toLocaleDateString("id-ID", {
        month: "long",
        year: "numeric",
    });
}

function getBasicSalary(payload, fallbackGrossSalary = 0) {
    return Number(
        payload.basic_salary ||
            payload.master_salary_amount ||
            payload.calculation_facts?.employee?.basic_salary ||
            payload.rule_engine_result?.summary?.basic_salary ||
            fallbackGrossSalary ||
            0
    );
}

function normalizeItems(items) {
    return Array.isArray(items)
        ? items
              .map((item) => ({
                  code: String(item?.code || ""),
                  name: String(item?.name || item?.code || "-"),
                  amount: Number(item?.amount || 0),
              }))
              .filter((item) => item.amount !== 0)
        : [];
}

function componentName(item) {
    const code = String(item?.code || "").trim().toUpperCase();
    const name = String(item?.name || item?.code || "-").trim();

    if (name && code && name.toUpperCase() !== code) {
        return `${name} (${code})`;
    }

    return name || code || "-";
}

function setLoading() {
    const wrapper = document.getElementById("employeePayslipTableWrapper");
    const emptyState = document.getElementById("employeePayslipEmptyState");
    const tbody = document.getElementById("employeePayslipTableBody");

    wrapper?.classList.remove("d-none");
    emptyState?.classList.add("d-none");
    if (tbody) {
        tbody.innerHTML = `
            <tr class="table-state">
                <td colspan="7">
                    <div class="table-state-content">
                        <span class="state-icon"><i class="fas fa-spinner fa-spin"></i></span>
                        <div class="state-title">Memuat slip gaji...</div>
                    </div>
                </td>
            </tr>
        `;
    }
}

function showError(message) {
    const errorEl = document.getElementById("payslipError");
    if (errorEl) {
        errorEl.textContent = message;
        errorEl.classList.remove("d-none");
    }
}

function renderTable() {
    const wrapper = document.getElementById("employeePayslipTableWrapper");
    const emptyState = document.getElementById("employeePayslipEmptyState");
    const tbody = document.getElementById("employeePayslipTableBody");

    if (!tbody) {
        return;
    }

    tbody.innerHTML = "";
    updateSummary();

    if (!employeePayslips.length) {
        wrapper?.classList.add("d-none");
        emptyState?.classList.remove("d-none");
        return;
    }

    wrapper?.classList.remove("d-none");
    emptyState?.classList.add("d-none");

    employeePayslips.forEach((salary, index) => {
        const basicSalary = Number(salary.basic_salary || salary.master_salary_amount || salary.gross_salary || 0);
        const totalDeductions = Number(salary.total_deductions || 0);
        const netSalary = Number(salary.net_salary || salary.salary_amount || 0);
        const row = document.createElement("tr");

        row.innerHTML = `
            <td class="text-center">${index + 1}</td>
            <td>
                <div class="period-title">${escapeHtml(formatPeriod(salary.salary_date))}</div>
                <div class="period-meta">Slip #${escapeHtml(salary.id_salary || salary.id || "-")}</div>
            </td>
            <td>${escapeHtml(formatDate(salary.salary_date))}</td>
            <td class="text-right font-weight-bold">${escapeHtml(formatCurrency(basicSalary))}</td>
            
            <td class="text-right amount-net">${escapeHtml(formatCurrency(netSalary))}</td>
            <td class="text-center">
                <a class="btn btn-info btn-sm" href="${escapeHtml(buildDetailUrl(salary.id_salary || salary.id))}">
                    <i class="fas fa-eye"></i> Rincian
                </a>
            </td>
        `;

        tbody.appendChild(row);
    });
}

function updateSummary() {
    const latestPayslip = employeePayslips[0] || null;
    const countEl = document.getElementById("employeePayslipCount");
    const latestNetEl = document.getElementById("employeeLatestNet");
    const latestPeriodEl = document.getElementById("employeeLatestPeriod");
    const latestDeductionEl = document.getElementById("employeeLatestDeduction");

    if (countEl) {
        countEl.textContent = String(employeePayslips.length);
    }

    if (latestNetEl) {
        latestNetEl.textContent = formatCurrency(latestPayslip?.net_salary || latestPayslip?.salary_amount || 0);
    }

    if (latestPeriodEl) {
        latestPeriodEl.textContent = latestPayslip
            ? `Periode ${formatPeriod(latestPayslip.salary_date)}`
            : "-";
    }

    if (latestDeductionEl) {
        latestDeductionEl.textContent = formatCurrency(latestPayslip?.total_deductions || 0);
    }
}

function buildDetailUrl(salaryId) {
    const baseUrl = employeePayslipConfig.detailUrl || "/karyawan/payslip-details";
    const separator = baseUrl.includes("?") ? "&" : "?";

    return `${baseUrl}${separator}id=${encodeURIComponent(salaryId || "")}`;
}

async function loadPayslips() {
    const errorEl = document.getElementById("payslipError");
    errorEl?.classList.add("d-none");
    setLoading();

    try {
        const response = await fetch("/api/salary/history", {
            headers: { Accept: "application/json" },
        });
        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || "Gagal memuat slip gaji");
        }

        employeePayslips = result.data || [];
        renderTable();
    } catch (error) {
        employeePayslips = [];
        renderTable();
        showError(error.message);
    }
}

async function loadAndPrintPayslip(salaryId) {
    if (!salaryId) {
        showError("ID slip gaji tidak ditemukan.");
        return;
    }

    try {
        const response = await fetch(`/api/salary/detail/${encodeURIComponent(salaryId)}`, {
            headers: { Accept: "application/json" },
        });
        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || "Gagal memuat detail slip gaji");
        }

        printPayslip(result.data);
    } catch (error) {
        showError(error.message);
    }
}

function terbilang(nilai) {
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

    function penyebut(n) {
        if (n < 12) return huruf[n];
        if (n < 20) return penyebut(n - 10) + " Belas";
        if (n < 100) return penyebut(Math.floor(n / 10)) + " Puluh " + penyebut(n % 10);
        if (n < 200) return "Seratus " + penyebut(n - 100);
        if (n < 1000) return penyebut(Math.floor(n / 100)) + " Ratus " + penyebut(n % 100);
        if (n < 2000) return "Seribu " + penyebut(n - 1000);
        if (n < 1000000) return penyebut(Math.floor(n / 1000)) + " Ribu " + penyebut(n % 1000);
        if (n < 1000000000) return penyebut(Math.floor(n / 1000000)) + " Juta " + penyebut(n % 1000000);
        if (n < 1000000000000) return penyebut(Math.floor(n / 1000000000)) + " Miliar " + penyebut(n % 1000000000);

        return penyebut(Math.floor(n / 1000000000000)) + " Triliun " + penyebut(n % 1000000000000);
    }

    return penyebut(nilai).replace(/\s+/g, " ").trim() + " Rupiah";
}

function printPayslip(data) {
    const earnings = normalizeItems(data.earnings)
        .filter((item) => String(item.code || "").toUpperCase() !== "BASIC_SALARY");
    const deductions = normalizeItems(data.deductions);
    const basicSalary = getBasicSalary(data);
    const grossSalary = Number(data.gross_salary || basicSalary || 0);
    const totalDeductions = Number(
        data.total_deductions ||
            deductions.reduce((sum, item) => sum + item.amount, 0) ||
            data.pph21 ||
            0
    );
    const netSalary = Number(data.net_salary || data.salary_amount || grossSalary - totalDeductions || 0);

    const earningRows = earnings.length
        ? earnings
            .map(
                (item) => `
                    <tr>
                        <td>${escapeHtml(componentName(item))}</td>
                        <td class="text-right">${escapeHtml(formatCurrency(item.amount))}</td>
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
                        <td>${escapeHtml(componentName(item))}</td>
                        <td class="text-right">${escapeHtml(formatCurrency(item.amount))}</td>
                    </tr>
                `
            )
            .join("")
        : `
            <tr>
                <td colspan="2" class="text-center">-</td>
            </tr>
        `;

    const periodText = formatPeriod(data.salary_date);
    const paymentDate = formatDate(data.salary_date, { day: "numeric", month: "long" });

    const slipHTML = `
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Slip Gaji Karyawan</title>
    <link rel="stylesheet" href="${escapeHtml(employeePayslipConfig.printCssUrl || "")}">
</head>
<body onload="window.print()">
    <div class="text-center">
        <h3><strong>CV Mascitra Teknolog Indonesia</strong></h3>
        <p>Tegal Besar Permai 1, Blk.AB No.9, Kec. Kaliwates, Kabupaten Jember, Jawa Timur 68132</p>
        <hr>
        <h4><strong>SLIP GAJI KARYAWAN</strong></h4>
    </div>
    <div style="margin-top: 24px;">
        <h4><strong>PENGHASILAN</strong></h4>
        <table class="detail-table">
            <thead>
                <tr>
                    <th style="width:70%">Komponen</th>
                    <th style="width:30%; text-align:right;">Nominal</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Gaji Pokok</td>
                    <td class="text-right">${escapeHtml(formatCurrency(basicSalary))}</td>
                </tr>
                ${earningRows}
                <tr>
                    <td><strong>Total Penghasilan (A)</strong></td>
                    <td class="text-right">
                        <strong>${escapeHtml(formatCurrency(grossSalary))}</strong>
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
                    <th style="width:70%">Komponen</th>
                    <th style="width:30%; text-align:right;">Nominal</th>
                </tr>
            </thead>
            <tbody>
                ${deductionRows}
                <tr>
                    <td><strong>Total Potongan (B)</strong></td>
                    <td class="text-right">
                        <strong>${escapeHtml(formatCurrency(totalDeductions))}</strong>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="border-box">
        PENERIMAAN BERSIH (A-B) = ${escapeHtml(formatCurrency(netSalary))}
    </div>

    <div class="text-center" style="margin-top:10px;">
        <small>
            <strong>Terbilang:</strong>
            ${escapeHtml(terbilang(netSalary))}
        </small>
    </div>
</body>
</html>`;

    const printWindow = window.open("", "_blank", "width=900,height=700");
    printWindow.document.open();
    printWindow.document.write(slipHTML);
    printWindow.document.close();
}

document.addEventListener("DOMContentLoaded", () => {
    document.getElementById("refreshPayslipButton")?.addEventListener("click", loadPayslips);
    loadPayslips();
});
