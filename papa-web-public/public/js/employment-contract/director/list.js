/**
 * Employment Contract - Director list (read-only with print action).
 *
 * Configuration is read from the data attributes of <tbody id="contract-table-body">:
 *   data-list-url : contract list endpoint (e.g. /api/director/contracts)
 *   data-pdf-url  : print/PDF URL
 */
(function () {
    "use strict";

    const tbody = document.getElementById("contract-table-body");
    if (!tbody) return;

    const cfg = tbody.dataset;
    const LIST_URL = cfg.listUrl || "";
    const PDF_URL = cfg.pdfUrl || "#";
    const COLSPAN = 5;

    const MONTHS_ID = [
        "Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember",
    ];

    const STATUS_MAP = {
        process: { label: "Menunggu", badge: "badge-warning" },
        approved: { label: "Disetujui", badge: "badge-success" },
        revision: { label: "Direvisi", badge: "badge-info" },
        suspended: { label: "Ditangguhkan", badge: "badge-danger" },
        done: { label: "Selesai", badge: "badge-success" },
    };

    function escapeHtml(s) {
        if (s == null) return "";
        const d = document.createElement("div");
        d.textContent = s;
        return d.innerHTML;
    }

    function formatDateID(value) {
        if (!value) return "-";
        const d = new Date(value);
        if (isNaN(d.getTime())) return escapeHtml(value);
        return d.getDate() + " " + MONTHS_ID[d.getMonth()] + " " + d.getFullYear();
    }

    function statusBadge(status) {
        const info = STATUS_MAP[status] || { label: status || "-", badge: "badge-secondary" };
        return '<span class="badge ' + info.badge + '">' + escapeHtml(info.label) + "</span>";
    }

    function rowMessage(text, cls) {
        return (
            '<tr><td colspan="' + COLSPAN + '" class="text-center ' +
            (cls || "text-muted") + ' py-4">' + escapeHtml(text) + "</td></tr>"
        );
    }

    function actionButtons(row) {
        const pdfHref = PDF_URL + (PDF_URL.indexOf("?") === -1 ? "?" : "&") +
            "id=" + encodeURIComponent(row.contract_id);
        return (
            '<a href="' + escapeHtml(pdfHref) + '" target="_blank" class="btn btn-info btn-sm" ' +
            'style="border-radius: 20px;"><i class="fas fa-print"></i> Cetak</a>'
        );
    }

    function render(rows) {
        if (!rows.length) {
            tbody.innerHTML = rowMessage("Belum ada data kontrak kerja.");
            return;
        }
        tbody.innerHTML = rows
            .map(function (row, i) {
                const name = (row.employee && row.employee.name) || row.employee_name || "-";
                return (
                    "<tr>" +
                    '<td class="text-dark text-center">' + (i + 1) + "</td>" +
                    '<td class="text-dark text-center">' + escapeHtml(name) + "</td>" +
                    '<td class="text-dark text-center">' + formatDateID(row.contract_date) + "</td>" +
                    '<td class="text-center">' + statusBadge(row.status) + "</td>" +
                    '<td class="text-center">' + actionButtons(row) + "</td>" +
                    "</tr>"
                );
            })
            .join("");
    }

    function load() {
        if (!window.fetchWithAuth || !LIST_URL) {
            tbody.innerHTML = rowMessage("Autentikasi tidak tersedia. Silakan login ulang.", "text-danger");
            return;
        }
        tbody.innerHTML = rowMessage("Memuat data…");
        window
            .fetchWithAuth(LIST_URL)
            .then(function (res) {
                if (!res.ok) throw new Error("HTTP " + res.status);
                return res.json();
            })
            .then(function (body) {
                render((body && body.data) || []);
            })
            .catch(function () {
                tbody.innerHTML = rowMessage("Tidak dapat memuat data kontrak.", "text-danger");
            });
    }

    load();
})();
