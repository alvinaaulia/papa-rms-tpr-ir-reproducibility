/**
 * Form Kontrak Kerja HRD (tambah & edit).
 * - Tambah  : POST  /api/hrd/contracts
 * - Edit    : PUT   /api/hrd/contracts/{id}   (id dari ?id= pada URL)
 * Daftar karyawan diambil dari /api/employees.
 */
(function () {
    "use strict";

    const form = document.getElementById("contract-form");
    if (!form) return;

    const API_EMPLOYEES = "/api/employees";
    const API_BASE = form.dataset.apiBase || "/api/hrd/contracts";
    const REDIRECT = form.dataset.redirect || "";
    const MODE = form.dataset.mode || "create";

    const params = new URLSearchParams(window.location.search);
    const contractId = params.get("id");

    const els = {
        employee: document.getElementById("contract-employee"),
        number: document.getElementById("contract-number"),
        date: document.getElementById("contract-date"),
        start: document.getElementById("start-contract"),
        end: document.getElementById("end-contract"),
        leave: document.getElementById("leave-stock"),
        submit: document.getElementById("contract-submit"),
        feedback: document.getElementById("contract-form-feedback"),
    };

    function showFeedback(type, message) {
        if (!els.feedback) return;
        els.feedback.innerHTML =
            '<div class="alert alert-' + type + '">' + message + "</div>";
    }

    function clearFeedback() {
        if (els.feedback) els.feedback.innerHTML = "";
    }

    function setSelectValue(value, label) {
        if (!els.employee) return;
        let opt = els.employee.querySelector('option[value="' + value + '"]');
        if (!opt) {
            opt = document.createElement("option");
            opt.value = value;
            opt.textContent = label || value;
            els.employee.appendChild(opt);
        }
        els.employee.value = value;
        if (window.jQuery && window.jQuery.fn.select2) {
            window.jQuery(els.employee).trigger("change");
        }
    }

    function loadEmployees() {
        if (!window.fetchWithAuth || !els.employee) return Promise.resolve();
        return window
            .fetchWithAuth(API_EMPLOYEES)
            .then(function (res) {
                if (!res.ok) throw new Error("HTTP " + res.status);
                return res.json();
            })
            .then(function (body) {
                const list = (body && body.data) || [];
                els.employee.innerHTML =
                    MODE === "edit" ? "" : '<option value="">Pilih Nama Karyawan</option>';
                list.forEach(function (u) {
                    const opt = document.createElement("option");
                    opt.value = u.id;
                    opt.textContent = u.name + (u.email ? " (" + u.email + ")" : "");
                    els.employee.appendChild(opt);
                });
                if (MODE !== "edit" && window.jQuery && window.jQuery.fn.select2) {
                    window.jQuery(els.employee).select2({
                        width: "100%",
                        placeholder: "Pilih Nama Karyawan",
                        allowClear: true,
                    });
                }
            });
    }

    function loadContract() {
        if (!contractId || !window.fetchWithAuth) return Promise.resolve();
        return window
            .fetchWithAuth(API_BASE + "/" + encodeURIComponent(contractId))
            .then(function (res) {
                if (!res.ok) throw new Error("HTTP " + res.status);
                return res.json();
            })
            .then(function (body) {
                const d = (body && body.data) || {};
                const period = d.contract_period || {};
                if (els.number) els.number.value = d.contract_number || "";
                if (els.date) els.date.value = d.contract_date || "";
                if (els.start) els.start.value = period.start_date || "";
                if (els.end) els.end.value = period.end_date || "";
                if (els.leave) els.leave.value = d.leave_stock != null ? d.leave_stock : 0;
                if (d.employee) setSelectValue(d.employee.id, d.employee.name);
            });
    }

    function buildPayload() {
        const payload = {
            contract_number: els.number ? els.number.value.trim() : "",
            contract_date: els.date ? els.date.value : "",
            start_contract: els.start ? els.start.value : "",
            end_contract: els.end ? els.end.value : "",
            leave_stock: els.leave ? parseInt(els.leave.value, 10) || 0 : 0,
        };
        if (MODE !== "edit") {
            payload.id_user = els.employee ? els.employee.value : "";
        }
        return payload;
    }

    function renderErrors(errors) {
        const items = Object.keys(errors || {})
            .map(function (k) {
                return "<li>" + (Array.isArray(errors[k]) ? errors[k][0] : errors[k]) + "</li>";
            })
            .join("");
        showFeedback("danger", "<ul class='mb-0'>" + items + "</ul>");
    }

    function submit(e) {
        e.preventDefault();
        clearFeedback();
        if (!window.fetchWithAuth) {
            showFeedback("danger", "Autentikasi tidak tersedia. Silakan login ulang.");
            return;
        }

        const isEdit = MODE === "edit";
        const url = isEdit ? API_BASE + "/" + encodeURIComponent(contractId) : API_BASE;
        const method = isEdit ? "PUT" : "POST";

        if (els.submit) {
            els.submit.disabled = true;
            els.submit.textContent = "Menyimpan…";
        }

        window
            .fetchWithAuth(url, { method: method, body: JSON.stringify(buildPayload()) })
            .then(function (res) {
                return res.json().then(function (body) {
                    return { status: res.status, body: body };
                });
            })
            .then(function (r) {
                if (r.status === 422) {
                    renderErrors(r.body.errors);
                    return;
                }
                if (r.status >= 200 && r.status < 300 && r.body.status === "success") {
                    if (REDIRECT) {
                        window.location.href = REDIRECT;
                    } else {
                        showFeedback("success", "Kontrak berhasil disimpan.");
                    }
                    return;
                }
                showFeedback("danger", (r.body && r.body.message) || "Gagal menyimpan kontrak.");
            })
            .catch(function () {
                showFeedback("danger", "Terjadi kesalahan saat menyimpan kontrak.");
            })
            .finally(function () {
                if (els.submit) {
                    els.submit.disabled = false;
                    els.submit.textContent = isEdit ? "Simpan Perubahan" : "Buat Kontrak";
                }
            });
    }

    form.addEventListener("submit", submit);

    loadEmployees()
        .catch(function () {})
        .then(function () {
            return loadContract();
        })
        .catch(function () {
            showFeedback("danger", "Gagal memuat data kontrak.");
        });
})();
