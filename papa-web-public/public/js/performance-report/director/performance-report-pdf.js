/**
 * Cetak laporan kinerja direktur (PDF/print view).
 * Data diambil dari /api/director/performance-summary/print
 */
(function () {
    "use strict";

    const API_PRINT = "/api/director/performance-summary/print";

    const tbody = document.querySelector(".summary-table tbody");
    const printDateEl = document.getElementById("print-date");
    const printTimeEl = document.getElementById("print-time");

    if (!tbody) return;

    function escapeHtml(s) {
        if (s == null) return "";
        const d = document.createElement("div");
        d.textContent = String(s);
        return d.innerHTML;
    }

    function fmtScore(n) {
        const v = Number(n);
        if (Number.isNaN(v)) return "—";
        const s = v.toLocaleString("id-ID", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
            useGrouping: false,
        });
        return s;
    }

    function setLoading() {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-row">Memuat data…</td></tr>';
    }

    function setEmpty() {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-row">Tidak ada data untuk ditampilkan.</td></tr>';
    }

    function setError(msg) {
        tbody.innerHTML =
            '<tr><td colspan="8" class="empty-row" style="color:#dc3545">' + escapeHtml(msg) + "</td></tr>";
    }

    function buildQuery(filters) {
        const p = new URLSearchParams();
        Object.keys(filters || {}).forEach(function (k) {
            const v = filters[k];
            if (v == null) return;
            const s = String(v).trim();
            if (!s) return;
            p.set(k, s);
        });
        const qs = p.toString();
        return qs ? "?" + qs : "";
    }

    function setPrintedAt(iso) {
        try {
            const d = iso ? new Date(iso) : new Date();
            const pad = (x) => String(x).padStart(2, "0");
            if (printDateEl) {
                printDateEl.textContent = pad(d.getDate()) + "-" + pad(d.getMonth() + 1) + "-" + d.getFullYear();
            }
            if (printTimeEl) {
                printTimeEl.textContent = pad(d.getHours()) + ":" + pad(d.getMinutes()) + ":" + pad(d.getSeconds());
            }
        } catch (e) {
            // ignore
        }
    }

    function renderRows(rows) {
        if (!rows || !rows.length) {
            setEmpty();
            return;
        }

        tbody.innerHTML = rows
            .map(function (r, idx) {
                return (
                    "<tr>" +
                    "<td>" +
                    (idx + 1) +
                    "</td>" +
                    '<td class="text-left">' +
                    escapeHtml(r.employee_name) +
                    "</td>" +
                    "<td>" +
                    escapeHtml(r.periode_month) +
                    "</td>" +
                    "<td>" +
                    escapeHtml(r.periode_year) +
                    "</td>" +
                    '<td class="text-right">' +
                    fmtScore(r.task_score) +
                    "</td>" +
                    '<td class="text-right">' +
                    fmtScore(r.attendance_score) +
                    "</td>" +
                    '<td class="text-right">' +
                    fmtScore(r.overtime_score) +
                    "</td>" +
                    '<td class="text-right font-bold">' +
                    fmtScore(r.final_score) +
                    "</td>" +
                    "</tr>"
                );
            })
            .join("");
    }

    function load() {
        if (!window.fetchWithAuth) {
            setError("Autentikasi tidak tersedia. Silakan login ulang.");
            return;
        }

        const filters = window.__PERF_PRINT_FILTERS__ || {};
        // Default cetak: tahun sekarang kalau belum ada di query.
        if (!filters.periode_year) {
            filters.periode_year = String(new Date().getFullYear());
        }
        const url = API_PRINT + buildQuery(filters);
        const autoprint = new URLSearchParams(window.location.search || "").get("autoprint") === "1";

        setLoading();
        window
            .fetchWithAuth(url)
            .then(function (res) {
                if (!res.ok) throw new Error("Gagal memuat data cetak");
                return res.json();
            })
            .then(function (body) {
                const rows = (body && body.data) || [];
                setPrintedAt(body && body.printed_at);
                renderRows(rows);

                if (autoprint) {
                    // beri waktu layout sebelum print
                    setTimeout(function () {
                        window.print();
                    }, 200);
                }
            })
            .catch(function () {
                setError("Tidak dapat memuat data. Periksa koneksi atau login Anda.");
            });
    }

    load();
})();

