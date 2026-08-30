/**
 * Employment Contract - Employee list (approve / revise / detail).
 *
 * Configuration is read from the data attributes of <tbody id="contract-table-body">:
 *   data-list-url         : contract list endpoint
 *   data-approve-template : approve URL, {id} is replaced with contract_id
 *   data-detail-template  : contract detail URL, {id} is replaced with contract_id
 */
(function () {
    "use strict";

    const tbody = document.getElementById("contract-table-body");
    if (!tbody) return;

    const cfg = tbody.dataset;
    const LIST_URL = cfg.listUrl || "";
    const APPROVE_TEMPLATE = cfg.approveTemplate || "";
    const DETAIL_TEMPLATE = cfg.detailTemplate || "";
    const PDF_URL = cfg.pdfUrl || "";
    const COLSPAN = 5;

    let selectedId = null;

    const STATUS_BADGE = {
        process: "badge-warning-employment",
        approved: "badge-success-employment",
        revision: "badge-danger-employment",
        suspended: "badge-danger-employment",
        done: "badge-success-employment",
    };

    function escapeHtml(s) {
        if (s == null) return "";
        const d = document.createElement("div");
        d.textContent = s;
        return d.innerHTML;
    }

    function badge(row) {
        const cls = STATUS_BADGE[row.status_original] || "badge-secondary";
        return '<span class="badge ' + cls + '">' + escapeHtml(row.status) + "</span>";
    }

    function fillTemplate(tpl, id) {
        return tpl.replace("{id}", encodeURIComponent(id));
    }

    function rowMessage(text, cls) {
        return (
            '<tr><td colspan="' + COLSPAN + '" class="text-center ' +
            (cls || "text-muted") + ' py-4">' + escapeHtml(text) + "</td></tr>"
        );
    }

    function actionButtons(row) {
        const actions = row.actions || [];
        let html = "";

        if (actions.indexOf("approve") !== -1) {
            html +=
                '<button type="button" class="btn btn-success js-approve" data-id="' +
                escapeHtml(row.contract_id) + '" data-toggle="modal" data-target="#ModalSetujui" ' +
                'style="padding: 0.2rem 0.7rem; border-radius: 20px;">Setujui</button> ';
        }

        if (actions.indexOf("revision") !== -1) {
            html +=
                '<button type="button" class="btn btn-warning js-revise" data-id="' +
                escapeHtml(row.contract_id) + '" data-toggle="modal" data-target="#ModalRevisi" ' +
                'style="padding: 0.2rem 1rem; border-radius: 20px;">Revisi</button> ';
        }

        html +=
            '<button type="button" class="btn btn-primary js-detail" data-id="' +
            escapeHtml(row.contract_id) + '" data-toggle="modal" data-target="#ModalDetail" ' +
            'style="padding: 0.2rem 0.8rem; border-radius: 20px;">Rincian</button>';

        return html;
    }

    function render(rows) {
        if (!rows.length) {
            tbody.innerHTML = rowMessage("Belum ada data kontrak kerja.");
            return;
        }
        tbody.innerHTML = rows
            .map(function (row, i) {
                return (
                    "<tr>" +
                    '<td class="text-center">' + (row.no || i + 1) + "</td>" +
                    '<td class="text-center">' + escapeHtml(row.contract_number) + "</td>" +
                    '<td class="text-center">' + escapeHtml(row.contract_date) + "</td>" +
                    '<td class="text-center">' + badge(row) + "</td>" +
                    '<td class="text-center">' + actionButtons(row) + "</td>" +
                    "</tr>"
                );
            })
            .join("");

        bindRowButtons();
    }

    function bindRowButtons() {
        tbody.querySelectorAll(".js-approve").forEach(function (btn) {
            btn.addEventListener("click", function () {
                selectedId = btn.getAttribute("data-id");
            });
        });
        tbody.querySelectorAll(".js-revise").forEach(function (btn) {
            btn.addEventListener("click", function () {
                selectedId = btn.getAttribute("data-id");
            });
        });
        tbody.querySelectorAll(".js-detail").forEach(function (btn) {
            btn.addEventListener("click", function () {
                selectedId = btn.getAttribute("data-id");
                loadDetail(selectedId);
            });
        });
    }

    function submitDecision(status) {
        if (!selectedId || !APPROVE_TEMPLATE || !window.fetchWithAuth) return;
        const url = fillTemplate(APPROVE_TEMPLATE, selectedId);
        const opts = { method: "POST" };
        if (status) {
            opts.body = JSON.stringify({ status: status });
        }
        window
            .fetchWithAuth(url, opts)
            .then(function (res) {
                return res.json().then(function (body) {
                    return { ok: res.ok, body: body };
                });
            })
            .then(function (r) {
                closeModals();
                if (!r.ok || (r.body && r.body.status === "error")) {
                    alert((r.body && r.body.message) || "Gagal memproses kontrak.");
                    return;
                }
                load();
            })
            .catch(function () {
                closeModals();
                alert("Terjadi kesalahan saat memproses kontrak.");
            });
    }

    function loadDetail(id) {
        const target = document.getElementById("contract-detail-content");
        if (!target || !DETAIL_TEMPLATE || !window.fetchWithAuth) return;
        target.innerHTML = '<p class="text-muted small mb-0">Memuat detail…</p>';
        window
            .fetchWithAuth(fillTemplate(DETAIL_TEMPLATE, id))
            .then(function (res) {
                if (!res.ok) throw new Error("HTTP " + res.status);
                return res.json();
            })
            .then(function (body) {
                renderDetail(target, (body && body.data) || {});
                const detailLink = document.getElementById("confirmDetail");
                if (detailLink && PDF_URL) {
                    detailLink.href = PDF_URL + (PDF_URL.indexOf("?") === -1 ? "?" : "&") +
                        "id=" + encodeURIComponent(id);
                }
            })
            .catch(function () {
                target.innerHTML = '<p class="text-danger small mb-0">Gagal memuat detail kontrak.</p>';
            });
    }

    function renderDetail(target, data) {
        const person = data.employee || data.pm || {};
        const period = data.contract_period || {};
        function line(label, value) {
            return (
                '<div class="d-flex justify-content-between border-bottom py-1">' +
                '<span class="text-muted small">' + escapeHtml(label) + "</span>" +
                '<span class="small font-weight-bold text-right">' + escapeHtml(value != null && value !== "" ? value : "-") + "</span>" +
                "</div>"
            );
        }
        target.innerHTML =
            line("Nomor Kontrak", data.contract_number) +
            line("Nama", person.name) +
            line("Tanggal Kontrak", data.contract_date) +
            line("Mulai", period.start_date) +
            line("Selesai", period.end_date) +
            line("Durasi", period.duration) +
            line("Sisa Hari", period.remaining_days);
    }

    function closeModals() {
        if (window.jQuery && window.jQuery.fn.modal) {
            window.jQuery(".modal").modal("hide");
        }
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

    const confirmSetujui = document.getElementById("confirmSetujui");
    if (confirmSetujui) {
        confirmSetujui.addEventListener("click", function () {
            submitDecision(null);
        });
    }
    const confirmRevisi = document.getElementById("confirmRevisi");
    if (confirmRevisi) {
        confirmRevisi.addEventListener("click", function () {
            submitDecision("revision");
        });
    }

    load();
})();
