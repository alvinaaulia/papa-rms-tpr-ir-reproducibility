/**
 * Laporan kinerja karyawan — data sendiri dari /api/karyawan/performance-summary
 */
(function () {
    "use strict";

    const API_LIST = "/api/karyawan/performance-summary";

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

    const els = {
        tbody: document.getElementById("perf-table-body"),
        pageLength: document.getElementById("perf-page-length"),
        filterMonth: document.getElementById("perf-filter-month"),
        filterYear: document.getElementById("perf-filter-year"),
        info: document.getElementById("perf-table-info"),
        pagination: document.getElementById("perf-pagination"),
        btnPrint: document.getElementById("perf-pdf-link"),
        resetFilters: document.getElementById("perf-reset-filters"),
        sortHeaders: document.querySelectorAll(".table-performance-summary th.sortable"),
    };

    if (!els.tbody) return;

    let rawData = [];
    let sortKey = "periode_year";
    let sortDir = "desc";
    let currentPage = 1;

    function formatScore(n) {
        const v = Number(n);
        if (Number.isNaN(v)) return "—";
        return v.toLocaleString("id-ID", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
            useGrouping: false,
        });
    }

    function compare(a, b, key) {
        const va = a[key];
        const vb = b[key];
        if (key === "periode_month") {
            return String(va || "").localeCompare(String(vb || ""), "id", { sensitivity: "base" });
        }
        if (key === "periode_year") {
            return (Number(va) || 0) - (Number(vb) || 0);
        }
        return (Number(va) || 0) - (Number(vb) || 0);
    }

    /** Urutkan tahun lalu bulan (Jan–Des) untuk tampilan laporan karyawan. */
    function sortByPeriodAsc(rows) {
        rows.sort(function (a, b) {
            const ya = parseInt(String(a.periode_year), 10) || 0;
            const yb = parseInt(String(b.periode_year), 10) || 0;
            if (ya !== yb) {
                return ya - yb;
            }
            const ma = MONTH_ORDER[a.periode_month] || 0;
            const mb = MONTH_ORDER[b.periode_month] || 0;
            return ma - mb;
        });
    }

    function filteredData() {
        const month = els.filterMonth ? els.filterMonth.value : "";
        const year = els.filterYear ? els.filterYear.value : "";
        return rawData.filter(function (row) {
            if (month && row.periode_month !== month) return false;
            if (year && String(row.periode_year) !== String(year)) return false;
            return true;
        });
    }

    function sortedRows(rows) {
        const out = rows.slice();
        out.sort(function (a, b) {
            if (sortKey === "periode_year") {
                const cy = compare(a, b, "periode_year");
                if (cy !== 0) return sortDir === "asc" ? cy : -cy;
                const cm = (MONTH_ORDER[a.periode_month] || 0) - (MONTH_ORDER[b.periode_month] || 0);
                return sortDir === "asc" ? cm : -cm;
            }
            if (sortKey === "periode_month") {
                const ya = parseInt(String(a.periode_year), 10) || 0;
                const yb = parseInt(String(b.periode_year), 10) || 0;
                if (ya !== yb) {
                    const cy = ya - yb;
                    return sortDir === "asc" ? cy : -cy;
                }
                const cm = compare(a, b, "periode_month");
                return sortDir === "asc" ? cm : -cm;
            }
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
                        escapeHtml(r.periode_month) +
                        "</td>" +
                        "<td class=\"text-center\">" +
                        escapeHtml(r.periode_year) +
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

    function loadSummaries() {
        if (!window.fetchWithAuth) {
            showError("Autentikasi tidak tersedia. Silakan login ulang.");
            return;
        }
        showLoading();
        const params = new URLSearchParams();
        if (els.filterYear && els.filterYear.value) {
            params.set("periode_year", String(els.filterYear.value));
        }
        const url = API_LIST + (params.toString() ? "?" + params.toString() : "");
        window
            .fetchWithAuth(url)
            .then(function (res) {
                if (!res.ok) throw new Error("Gagal memuat ringkasan kinerja");
                return res.json();
            })
            .then(function (body) {
                rawData = (body && body.data) || [];
                sortByPeriodAsc(rawData);
                currentPage = 1;
                renderTable();
            })
            .catch(function () {
                showError("Tidak dapat memuat data. Periksa koneksi atau login Anda.");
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
                sortDir = key === "periode_year" ? "desc" : "asc";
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
    if (els.filterMonth) {
        els.filterMonth.addEventListener("change", function () {
            currentPage = 1;
            renderTable();
        });
    }
    if (els.filterYear) {
        els.filterYear.addEventListener("change", function () {
            // data dari API sudah difilter per tahun, jadi reload supaya tahun lain tidak ikut
            loadSummaries();
        });
    }
    if (els.resetFilters) {
        els.resetFilters.addEventListener("click", function () {
            if (els.filterMonth) els.filterMonth.value = "";
            if (els.filterYear) els.filterYear.value = String(new Date().getFullYear());
            currentPage = 1;
            loadSummaries();
        });
    }
    function updatePdfLinkHref() {
        if (!els.btnPrint) return;
        const p = new URLSearchParams();
        if (els.filterMonth && els.filterMonth.value) {
            p.set("periode_month", String(els.filterMonth.value));
        }
        if (els.filterYear && els.filterYear.value) {
            p.set("periode_year", String(els.filterYear.value));
        }
        const base = els.btnPrint.getAttribute("href").split("?")[0];
        els.btnPrint.setAttribute("href", base + (p.toString() ? "?" + p.toString() : ""));
    }

    if (els.filterMonth) {
        els.filterMonth.addEventListener("change", updatePdfLinkHref);
    }
    if (els.filterYear) {
        els.filterYear.addEventListener("change", updatePdfLinkHref);
    }
    updatePdfLinkHref();

    // Default: tahun berjalan
    if (els.filterYear && !els.filterYear.value) {
        els.filterYear.value = String(new Date().getFullYear());
    }
    loadSummaries();
})();
