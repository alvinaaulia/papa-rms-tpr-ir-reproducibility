function readJsonConfig(elementId) {
    const el = document.getElementById(elementId);
    if (!el) {
        return {};
    }

    try {
        return JSON.parse(el.textContent || '{}');
    } catch (error) {
        console.error('Invalid JSON config:', elementId, error);
        return {};
    }
}

const directorPayslipConfig = readJsonConfig('payroll-director-payslip-config');

let proofModalInstance;
let pendingEmployees = [];
let salaryHistory = [];
let salaryData = [];

function formatCurrency(amount) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));
}

function parseLocalDate(dateString) {
    if (!dateString) return null;

    const normalized = String(dateString).trim();
    const datePart = normalized.slice(0, 10);

    if (/^\d{4}-\d{2}-\d{2}$/.test(datePart)) {
        const [year, month, day] = datePart.split('-').map(Number);
        return new Date(year, month - 1, day);
    }

    const parsed = new Date(normalized);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

function parsePeriodStart(periodString) {
    if (!periodString || !/^\d{4}-\d{2}$/.test(periodString)) {
        return null;
    }

    const [year, month] = periodString.split('-').map(Number);
    return new Date(year, month - 1, 1);
}

function getTodayLocalInputValue() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function formatShortDate(dateString) {
    if (!dateString) return '-';
    const parsedDate = parseLocalDate(dateString);
    if (!parsedDate) return '-';

    return parsedDate.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function formatDate(dateString) {
    return formatShortDate(dateString);
}

function getFilteredData() {
    return salaryData;
}

function updateSummary(data) {
    const totalSlip = data.length;
    const totalAmount = data.reduce((sum, item) => sum + Number(item.salary_amount || 0), 0);
    const averageAmount = totalSlip > 0 ? totalAmount / totalSlip : 0;
    const proofCount = data.filter((item) => item.transfer_proof).length;
    const uniqueEmployeeCount = new Set(data.map((item) => item.employee_name)).size;
    const latestPayment = data.length > 0
        ? [...data].sort((a, b) => {
            const dateA = parseLocalDate(a.salary_date);
            const dateB = parseLocalDate(b.salary_date);
            const timeA = dateA ? dateA.getTime() : 0;
            const timeB = dateB ? dateB.getTime() : 0;
            return timeB - timeA;
        })[0]
        : null;

    const period = document.getElementById('periodFilter').value;
    const periodText = period
        ? (parsePeriodStart(period)?.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }) || 'Semua')
        : 'Semua';

    document.getElementById('totalSlipCount').textContent = totalSlip;
    document.getElementById('totalPayrollAmount').textContent = formatCurrency(totalAmount);
    document.getElementById('averagePayrollAmount').textContent = formatCurrency(averageAmount);
    document.getElementById('selectedPeriodText').textContent = periodText;
    document.getElementById('proofCount').textContent = proofCount;
    document.getElementById('uniqueEmployeeCount').textContent = uniqueEmployeeCount;
    document.getElementById('latestPaymentText').textContent = latestPayment
        ? `${latestPayment.employee_name} • ${formatDate(latestPayment.salary_date)}`
        : '-';
    document.getElementById('reportPeriodText').textContent = periodText;
}

function syncDirectorCards() {
    const selectedDate = document.getElementById('paymentDateFilter')?.value;
    const parsedDate = parseLocalDate(selectedDate);
    document.getElementById('paidCount').textContent = salaryData.length;
    document.getElementById('selectedPeriodLabel').textContent = parsedDate
        ? parsedDate.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })
        : '-';
}

function setTableLoading() {
    const tbody = document.getElementById('salaryTableBody');
    const tableWrapper = document.getElementById('salaryTableWrapper');
    const emptyState = document.getElementById('emptyState');

    if (!tbody) {
        return;
    }

    tableWrapper?.classList.remove('d-none');
    emptyState?.classList.add('d-none');
    tbody.innerHTML = `
                <tr class="table-state-row">
                    <td colspan="6">
                        <div class="table-state-content" aria-live="polite">
                            <i class="fas fa-spinner fa-spin"></i>
                            <div class="table-state-title">Memuat riwayat slip gaji...</div>
                        </div>
                    </td>
                </tr>
            `;
}

async function loadPendingCount() {
    const selectedDate = document.getElementById('paymentDateFilter')?.value;
    if (!selectedDate) {
        document.getElementById('pendingCount').textContent = '0';
        return;
    }

    try {
        const response = await fetch(`/api/salary/pending?salary_date=${encodeURIComponent(selectedDate)}`);
        const result = await response.json();
        const pendingCount = response.ok ? (result.data || []).length : 0;
        document.getElementById('pendingCount').textContent = pendingCount;
    } catch (error) {
        document.getElementById('pendingCount').textContent = '0';
    }
}

async function loadSalaryHistory() {
    try {
        document.getElementById('errorMessage').classList.add('d-none');
        setTableLoading();

        const response = await fetch('/api/salary/history');
        const result = await response.json();

        if (!response.ok) {
            throw new Error(result.message || 'Gagal memuat data slip gaji');
        }

        salaryData = result.data || [];
        renderTable();
        syncDirectorCards();
    } catch (error) {
        const errorEl = document.getElementById('errorMessage');
        errorEl.textContent = error.message;
        errorEl.classList.remove('d-none');
    }
}

function renderTable() {
    const data = getFilteredData();
    const tbody = document.getElementById('salaryTableBody');
    const tableWrapper = document.getElementById('salaryTableWrapper');
    const emptyState = document.getElementById('emptyState');

    tbody.innerHTML = '';
    updateSummary(data);

    if (data.length === 0) {
        tableWrapper.classList.add('d-none');
        emptyState.classList.remove('d-none');
        return;
    }

    tableWrapper.classList.remove('d-none');
    emptyState.classList.add('d-none');

    data.forEach((salary) => {
        const row = document.createElement('tr');
        row.innerHTML = `
                    <td>
                        <div class="font-weight-700 text-dark">${salary.employee_name}</div>
                        <div class="text-muted small">Slip #${salary.id_salary || salary.id}</div>
                    </td>
                    <td>${formatDate(salary.salary_date)}</td>
                    <td class="font-weight-700">${formatCurrency(salary.salary_amount)}</td>
                    <td>
                        ${salary.transfer_proof
                ? `<a href="#" onclick="openProofModal('${salary.transfer_proof}', '${salary.employee_name}'); return false;">Lihat Bukti</a>`
                : `<span class="text-muted">Tidak ada</span>`}
                    </td>
                    <td><span class="status-badge status-approved">Generated</span></td>
                    <td>
                        <button type="button" class="btn btn-info btn-sm" onclick="handlePrint('${salary.id_salary || salary.id}')">
                            <i class="fas fa-print"></i> Cetak
                        </button>
                    </td>
                `;
        tbody.appendChild(row);
    });
}

async function handlePrint(salaryId) {
    try {
        const response = await fetch(`/api/salary/detail/${salaryId}`);
        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Gagal memuat detail slip gaji');
        }

        generatePayslip(result.data);
    } catch (error) {
        alert(error.message);
    }
}

function generatePayslip(data) {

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
        }

        return (
            penyebut(nilai)
                .replace(/\s+/g, " ")
                .trim() + " Rupiah"
        );
    }

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const componentName = (item) => {
        const code = String(item?.code || '').trim().toUpperCase();
        const name = String(item?.name || item?.code || '-').trim();

        if (name && code && name.toUpperCase() !== code) {
            return `${name} (${code})`;
        }

        return name || code || '-';
    };

    const normalizeItems = (items) => Array.isArray(items)
        ? items
            .map((item) => ({
                code: String(item.code || ''),
                name: String(item.name || item.code || '-'),
                amount: Number(item.amount || 0),
            }))
            .filter((item) => item.amount !== 0)
        : [];
    const getOriginalBasicSalary = (payload, fallbackGrossSalary = 0) => Number(
        payload.basic_salary ||
        payload.master_salary_amount ||
        payload.calculation_facts?.employee?.basic_salary ||
        payload.rule_engine_result?.summary?.basic_salary ||
        fallbackGrossSalary ||
        0
    );

    const earningsRaw = normalizeItems(data.earnings);
    const deductionsRaw = normalizeItems(data.deductions);

    const earnings = earningsRaw.filter((item) => String(item.code || '').toUpperCase() !== 'BASIC_SALARY');
    const deductions = [...deductionsRaw];

    const basicSalary = getOriginalBasicSalary(data);
    const grossSalary = Number(data.gross_salary || basicSalary || 0);
    const fallbackPph21 = Number(data.pph21 || 0);
    const calculatedTotalDeductions = deductions.reduce((sum, item) => sum + item.amount, 0);
    const totalDeductions = Number(
        data.total_deductions ||
        calculatedTotalDeductions ||
        fallbackPph21
    );
    const netSalary = Number(data.net_salary || data.salary_amount || grossSalary - totalDeductions || 0);

    if (deductions.length === 0 && fallbackPph21 > 0) {
        deductions.push({
            code: 'PPH21',
            name: 'PPh 21',
            amount: fallbackPph21,
        });
    }

    const earningRows = earnings.length
        ? earnings.map((item) => `
        <tr>
            <td>${escapeHtml(componentName(item))}</td>
            <td class="text-right">${formatCurrency(item.amount)}</td>
        </tr>
    `).join('')
        : `
        <tr>
            <td colspan="2" class="text-center">-</td>
        </tr>
    `;

    const deductionRows = deductions.length
        ? deductions.map((item) => `
        <tr>
            <td>${escapeHtml(componentName(item))}</td>
            <td class="text-right">${formatCurrency(item.amount)}</td>
        </tr>
    `).join('')
        : `
        <tr>
            <td colspan="2" class="text-center">-</td>
        </tr>
    `;

    const detailRows = [
        {
            kind: 'Pendapatan',
            source: 'Earning',
            component: 'Gaji Pokok',
            amount: basicSalary,
        },
        ...earnings.map(item => ({
            kind: 'Pendapatan',
            source: 'Earning',
            component: componentName(item),
            amount: item.amount,
        })),
        ...deductions.map(item => ({
            kind: 'Potongan',
            source: 'Pajak',
            component: componentName(item),
            amount: item.amount,
        })),
    ];

    const detailBreakdownRows = detailRows.map(item => `
    <tr>
        <td>${escapeHtml(item.kind)}</td>
        <td>${escapeHtml(item.source)}</td>
        <td>${escapeHtml(item.component)}</td>
        <td class="text-right">${formatCurrency(item.amount)}</td>
    </tr>
`).join('');

    const periodDate = parseLocalDate(data.salary_date) || new Date();
    const periodText = periodDate.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
    const paymentDate = periodDate.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });

    const slipHTML = `
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Slip Gaji Karyawan</title>
    <link rel="stylesheet" href="${directorPayslipConfig.printCssUrl}">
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
            <tr><td>Periode</td><td>:</td><td><strong>${periodText}</strong></td></tr>
            <tr><td>Nama</td><td>:</td><td><strong>${data.employee_name || 'N/A'}</strong></td></tr>
            <tr><td>Tanggal Pembayaran</td><td>:</td><td><strong>${paymentDate}</strong></td></tr>
        </table>
    </div>
    <div style="margin-top:24px;">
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
                    <td class="text-right">${formatCurrency(basicSalary)}</td>
                </tr>

                ${earningRows}

                <tr>
                    <td><strong>Total Penghasilan (A)</strong></td>
                    <td class="text-right">
                        <strong>${formatCurrency(grossSalary)}</strong>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div style="margin-top:20px;">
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
                        <strong>${formatCurrency(totalDeductions)}</strong>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="border-box">
        PENERIMAAN BERSIH (A-B) = ${formatCurrency(netSalary)}
    </div>
    <div class="text-center" style="margin-top:10px;">
        <small>
            <strong>Terbilang:</strong>
            ${terbilang(netSalary)}
        </small>
    </div>
</body>
</html>`;

    const printWindow = window.open('', '_blank', 'width=900,height=700');
    printWindow.document.open();
    printWindow.document.write(slipHTML);
    printWindow.document.close();
}

function openProofModal(proofPath, employeeName) {
    const imageEl = document.getElementById('proofImage');
    const pdfEl = document.getElementById('proofPdf');
    const titleEl = document.getElementById('proofModalLabel');
    const downloadLink = document.getElementById('proofDownloadLink');
    const storageUrl = `${directorPayslipConfig.storageBaseUrl}${proofPath}`;

    titleEl.textContent = `Bukti Transfer - ${employeeName}`;
    downloadLink.href = storageUrl;
    imageEl.classList.add('d-none');
    pdfEl.classList.add('d-none');

    if (proofPath.toLowerCase().endsWith('.pdf')) {
        pdfEl.src = storageUrl;
        pdfEl.classList.remove('d-none');
    } else {
        imageEl.src = storageUrl;
        imageEl.classList.remove('d-none');
    }

    proofModalInstance = new bootstrap.Modal(document.getElementById('proofModal'));
    proofModalInstance.show();
}

function closeProofModal() {
    if (proofModalInstance) {
        proofModalInstance.hide();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    document.getElementById('paymentDateFilter').value = getTodayLocalInputValue();
    document.getElementById('periodFilter').addEventListener('change', renderTable);
    document.getElementById('refreshButton').addEventListener('click', loadSalaryHistory);
    document.getElementById('paymentDateFilter').addEventListener('change', function () {
        syncDirectorCards();
        loadPendingCount();
    });
    syncDirectorCards();
    loadPendingCount();
    loadSalaryHistory();
});
