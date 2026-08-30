/**
 * Employment Contract - HRD list.
 *
 * Configuration is read from the data attributes of <tbody id="contract-table-body">:
 *   data-list-url    : contract list endpoint (e.g. /api/hrd/contracts)
 *   data-edit-url    : edit page URL - the id is appended as ?id=
 *   data-pdf-url     : print/PDF URL
 *   data-delete-base : delete base URL, the id is appended at the end
 */
(function () {
    "use strict";

    const tbody = document.getElementById("contract-table-body");
    if (!tbody) return;

    const cfg = tbody.dataset;
    const LIST_URL = cfg.listUrl || "";
    const EDIT_URL = cfg.editUrl || "";
    const PDF_URL = cfg.pdfUrl || "#";
    const DELETE_BASE = cfg.deleteBase || "";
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

    let selectedId = null;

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
        const printBtn =
            '<a href="' + escapeHtml(pdfHref) + '" target="_blank" class="btn btn-info btn-sm" ' +
            'style="border-radius: 20px;"><i class="fas fa-print"></i> Cetak</a>';

        const editHref = EDIT_URL
            ? EDIT_URL + (EDIT_URL.indexOf("?") === -1 ? "?" : "&") + "id=" + encodeURIComponent(row.contract_id)
            : "#";
        const editBtn =
            '<a href="' + escapeHtml(editHref) + '" class="btn btn-secondary btn-sm text-dark" ' +
            'style="border-radius: 20px;">Edit</a>';
        const deleteBtn =
            '<button type="button" class="btn btn-danger btn-sm js-delete-contract" ' +
            'data-id="' + escapeHtml(row.contract_id) + '" style="border-radius: 20px;">Hapus</button>';

        return editBtn + " " + deleteBtn + " " + printBtn;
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

        bindDeleteButtons();
    }

    function bindDeleteButtons() {
        tbody.querySelectorAll(".js-delete-contract").forEach(function (btn) {
            btn.addEventListener("click", function () {
                selectedId = btn.getAttribute("data-id");
                if (window.jQuery && window.jQuery.fn.modal) {
                    window.jQuery("#ModalHapus").modal("show");
                } else {
                    deleteContract();
                }
            });
        });
    }

    function deleteContract() {
        if (!selectedId || !DELETE_BASE || !window.fetchWithAuth) return;
        const url = DELETE_BASE.replace(/\/$/, "") + "/" + encodeURIComponent(selectedId);
        window
            .fetchWithAuth(url, { method: "DELETE" })
            .then(function (res) {
                return res.json().then(function (body) {
                    return { ok: res.ok, body: body };
                });
            })
            .then(function (r) {
                if (window.jQuery && window.jQuery.fn.modal) {
                    window.jQuery("#ModalHapus").modal("hide");
                }
                if (!r.ok || (r.body && r.body.status === "error")) {
                    alert((r.body && r.body.message) || "Gagal menghapus kontrak.");
                    return;
                }
                load();
            })
            .catch(function () {
                alert("Terjadi kesalahan saat menghapus kontrak.");
            });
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

    const confirmDelete = document.getElementById("confirmRevisi");
    if (confirmDelete) {
        confirmDelete.addEventListener("click", deleteContract);
    }

    load();
})();
