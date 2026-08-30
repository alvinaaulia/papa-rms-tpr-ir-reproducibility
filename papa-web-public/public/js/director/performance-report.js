/**
 * Laporan kinerja direktur — data dari /api/director/performance-summary
 */
(function () {
    "use strict";

    const API_LIST = "/api/director/performance-summary";
    const API_EMPLOYEES = "/api/director/performance-summary/employee-options";
    const PDF_BASE = document.getElementById("perf-pdf-link")
        ? document.getElementById("perf-pdf-link").getAttribute("href").split("?")[0]
        : "";

    const els = {
        tbody: document.getElementById("perf-table-body"),
        pageLength: document.getElementById("perf-page-length"),
        filterEmployee: document.getElementById("perf-filter-employee"),
        filterMonth: document.getElementById("perf-filter-month"),
        filterYear: document.getElementById("perf-filter-year"),
        search: document.getElementById("perf-search"),
        info: document.getElementById("perf-table-info"),
        pagination: document.getElementById("perf-pagination"),
        pdfLink: document.getElementById("perf-pdf-link"),
        resetFilters: document.getElementById("perf-reset-filters"),
        sortHeaders: document.querySelectorAll(".table-performance-summary th.sortable"),
    };

    if (!els.tbody) return;

    let rawData = [];
    let sortKey = "employee_name";
    let sortDir = "asc";
    let currentPage = 1;
    let searchDebounce = null;

    const MONTH_ORDER = {
        Januari: 1,
        Februari: 2,
        Maret: 3,
        April: 4,
        Mei: 5,
        Juni: 6,
        Juli: 7,
        Agustus: 8,
        September: 9,
        Oktober: 10,
        November: 11,
        Desember: 12,
    };

    function formatScore(n) {
        const v = Number(n);
        if (Number.isNaN(v)) return "—";
        // Tampilkan desimal tanpa pembulatan ke integer; rapikan artefak float
        const s = v.toLocaleString("id-ID", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
            useGrouping: false,
        });
        return s;
    }

    function compare(a, b, key) {
        const va = a[key];
        const vb = b[key];
        if (key === "employee_name" || key === "periode_month") {
            return String(va || "").localeCompare(String(vb || ""), "id", { sensitivity: "base" });
        }
        if (key === "periode_year") {
            return (Number(va) || 0) - (Number(vb) || 0);
        }
        return (Number(va) || 0) - (Number(vb) || 0);
    }

    function sortByNameYearMonth(rows) {
        rows.sort(function (a, b) {
            const cn = String(a.employee_name || "").localeCompare(String(b.employee_name || ""), "id", {
                sensitivity: "base",
            });
            if (cn !== 0) return cn;
            const ya = Number(a.periode_year) || 0;
            const yb = Number(b.periode_year) || 0;
            if (ya !== yb) return ya - yb;
            const ma = MONTH_ORDER[a.periode_month] || 99;
            const mb = MONTH_ORDER[b.periode_month] || 99;
            return ma - mb;
        });
    }

    function filteredData() {
        const emp = els.filterEmployee ? els.filterEmployee.value : "";
        const month = els.filterMonth ? els.filterMonth.value : "";
        const year = els.filterYear ? els.filterYear.value : "";
        const q = (els.search && els.search.value ? els.search.value : "").trim().toLowerCase();

        return rawData.filter(function (row) {
            if (emp && row.id_employee !== emp) return false;
            if (month && row.periode_month !== month) return false;
            if (year && String(row.periode_year) !== String(year)) return false;
            if (q && String(row.employee_name || "").toLowerCase().indexOf(q) === -1) return false;
            return true;
        });
    }

    function sortedRows(rows) {
        const out = rows.slice();
        out.sort(function (a, b) {
            const c = compare(a, b, sortKey);
            return sortDir === "asc" ? c : -c;
        });
        return out;
    }

    function updateSortClasses() {
        els.sortHeaders.forEach(function (th) {
            th.classList.remove("sorted-asc", "sorted-desc");
            const icon = th.querySelector(".perf-sort-icon");
            if (icon) {
                icon.className = "fas fa-sort perf-sort-icon";
            }
            if (th.getAttribute("data-sort-key") === sortKey) {
                th.classList.add(sortDir === "asc" ? "sorted-asc" : "sorted-desc");
                if (icon) {
                    icon.className =
                        "fas perf-sort-icon " + (sortDir === "asc" ? "fa-sort-up" : "fa-sort-down");
                }
            }
        });
    }

    function renderTable() {
        const rows = sortedRows(filteredData());
        const pageSize = parseInt(els.pageLength.value, 10) || 10;
        const total = rows.length;
        const totalPages = Math.max(1, Math.ceil(total / pageSize));
        if (currentPage > totalPages) currentPage = totalPages;
        const start = (currentPage - 1) * pageSize;
        const slice = rows.slice(start, start + pageSize);

        updateSortClasses();

        if (!slice.length) {
            els.tbody.innerHTML =
                '<tr><td colspan="6" class="text-center text-muted py-5">Tidak ada data.</td></tr>';
        } else {
            els.tbody.innerHTML = slice
                .map(function (r) {
                    return (
                        "<tr>" +
                        "<td>" +
                        escapeHtml(r.employee_name) +
                        "</td>" +
                        "<td>" +
                        escapeHtml(r.periode_month) +
                        "</td>" +
                        '<td class="text-right perf-score">' +
                        formatScore(r.task_score) +
                        "</td>" +
                        '<td class="text-right perf-score">' +
                        formatScore(r.attendance_score) +
                        "</td>" +
                        '<td class="text-right perf-score">' +
                        formatScore(r.overtime_score) +
                        "</td>" +
                        '<td class="text-right perf-score font-weight-bold">' +
                        formatScore(r.final_score) +
                        "</td>" +
                        "</tr>"
                    );
                })
                .join("");
        }

        const end = total === 0 ? 0 : Math.min(start + slice.length, total);
        els.info.textContent =
            total === 0
                ? "Menampilkan 0 entri"
                : "Menampilkan " + (start + 1) + "–" + end + " dari " + total + " entri";

        renderPagination(totalPages);
    }

    function renderPagination(totalPages) {
        if (!els.pagination) return;
        if (totalPages <= 1) {
            els.pagination.innerHTML = "";
            return;
        }
        function item(page, label, disabled, active) {
            return (
                '<li class="page-item ' +
                (disabled ? "disabled " : "") +
                (active ? "active" : "") +
                '">' +
                '<a class="page-link" href="#" data-page="' +
                page +
                '">' +
                label +
                "</a></li>"
            );
        }
        let html = "";
        html += item(currentPage - 1, "‹", currentPage <= 1, false);
        for (let p = 1; p <= totalPages; p++) {
            html += item(p, String(p), false, p === currentPage);
        }
        html += item(currentPage + 1, "›", currentPage >= totalPages, false);
        els.pagination.innerHTML = html;
        els.pagination.querySelectorAll("a.page-link[data-page]").forEach(function (a) {
            a.addEventListener("click", function (e) {
                e.preventDefault();
                if (a.closest(".page-item").classList.contains("disabled")) return;
                const p = parseInt(a.getAttribute("data-page"), 10);
                if (Number.isNaN(p) || p < 1 || p > totalPages) return;
                currentPage = p;
                renderTable();
            });
        });
    }

    function escapeHtml(s) {
        if (s == null) return "";
        const d = document.createElement("div");
        d.textContent = s;
        return d.innerHTML;
    }

    function updatePdfLinkHref() {
        if (!els.pdfLink || !PDF_BASE) return;
        const params = new URLSearchParams();
        if (els.filterEmployee && els.filterEmployee.value) {
            params.set("id_employee", els.filterEmployee.value);
        }
        if (els.filterMonth && els.filterMonth.value) {
            params.set("periode_month", els.filterMonth.value);
        }
        // Default cetak ke tahun sekarang jika user belum memilih.
        const currentYear = String(new Date().getFullYear());
        const yearValue = els.filterYear && els.filterYear.value ? String(els.filterYear.value) : currentYear;
        if (yearValue) {
            params.set("periode_year", yearValue);
        }
        if (els.search && els.search.value.trim()) {
            params.set("search", els.search.value.trim());
        }
        const q = params.toString();
        els.pdfLink.setAttribute("href", q ? PDF_BASE + "?" + q : PDF_BASE);
    }

    function showLoading() {
        els.tbody.innerHTML =
            '<tr><td colspan="6" class="text-center text-muted py-5">Memuat data…</td></tr>';
    }

    function showError(msg) {
        els.tbody.innerHTML =
            '<tr><td colspan="6" class="text-center text-danger py-5">' + escapeHtml(msg) + "</td></tr>";
        if (els.info) els.info.textContent = "";
        if (els.pagination) els.pagination.innerHTML = "";
    }

    function loadEmployees() {
        if (!window.fetchWithAuth || !els.filterEmployee) {
            return Promise.resolve();
        }
        return window.fetchWithAuth(API_EMPLOYEES).then(function (res) {
            if (!res.ok) throw new Error("Gagal memuat daftar karyawan");
            return res.json();
        }).then(function (body) {
            const list = (body && body.data) || [];
            const first = els.filterEmployee.querySelector("option");
            els.filterEmployee.innerHTML = "";
            if (first) els.filterEmployee.appendChild(first);
            list.forEach(function (emp) {
                const opt = document.createElement("option");
                opt.value = emp.id_employee;
                opt.textContent = emp.name;
                els.filterEmployee.appendChild(opt);
            });
        });
    }

    function loadSummaries() {
        if (!window.fetchWithAuth) {
            showError("Autentikasi tidak tersedia. Silakan login ulang.");
            return;
        }
        showLoading();
        window
            .fetchWithAuth(API_LIST)
            .then(function (res) {
                if (!res.ok) throw new Error("Gagal memuat ringkasan kinerja");
                return res.json();
            })
            .then(function (body) {
                rawData = (body && body.data) || [];
                sortByNameYearMonth(rawData);
                currentPage = 1;
                renderTable();
                updatePdfLinkHref();
            })
            .catch(function () {
                showError("Tidak dapat memuat data. Periksa koneksi atau login Anda.");
            })
            .finally(function () {
                updatePdfLinkHref();
            });
    }

    els.sortHeaders.forEach(function (th) {
        th.addEventListener("click", function () {
            const key = th.getAttribute("data-sort-key");
            if (!key) return;
            if (sortKey === key) {
                sortDir = sortDir === "asc" ? "desc" : "asc";
            } else {
                sortKey = key;
                sortDir = "asc";
            }
            currentPage = 1;
            renderTable();
        });
        th.addEventListener("keydown", function (e) {
            if (e.key === "Enter" || e.key === " ") {
                e.preventDefault();
                th.click();
            }
        });
    });

    if (els.pageLength) {
        els.pageLength.addEventListener("change", function () {
            currentPage = 1;
            renderTable();
        });
    }
    if (els.filterEmployee) {
        els.filterEmployee.addEventListener("change", function () {
            currentPage = 1;
            renderTable();
            updatePdfLinkHref();
        });
    }
    if (els.filterMonth) {
        els.filterMonth.addEventListener("change", function () {
            currentPage = 1;
            renderTable();
            updatePdfLinkHref();
        });
    }
    if (els.filterYear) {
        els.filterYear.addEventListener("change", function () {
            currentPage = 1;
            renderTable();
            updatePdfLinkHref();
        });
    }
    if (els.search) {
        els.search.addEventListener("input", function () {
            clearTimeout(searchDebounce);
            searchDebounce = setTimeout(function () {
                currentPage = 1;
                renderTable();
                updatePdfLinkHref();
            }, 200);
        });
    }
    if (els.resetFilters) {
        els.resetFilters.addEventListener("click", function () {
            if (els.filterEmployee) els.filterEmployee.value = "";
            if (els.filterMonth) els.filterMonth.value = "";
            if (els.filterYear) els.filterYear.value = "";
            if (els.search) els.search.value = "";
            currentPage = 1;
            renderTable();
            updatePdfLinkHref();
        });
    }

    loadEmployees()
        .catch(function () {})
        .then(function () {
            loadSummaries();
        });
})();
