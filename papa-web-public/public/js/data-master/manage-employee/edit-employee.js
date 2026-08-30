(function () {

    "use strict";

    const form = document.getElementById("edit-employee-form");

    if (!form) return;

    const config = document.getElementById("employee-edit-config");

    const employeeId =
        config?.dataset.employeeId ||
        new URLSearchParams(window.location.search).get("id") ||
        window.location.pathname.split("/").filter(Boolean).pop();

    const API_SHOW = "/api/data-master/users/show-users";

    const API_UPDATE = "/api/data-master/users";

    const REDIRECT =
        config?.dataset.redirect ||
        "/hrd/data-employees";

    const els = {

        nip: document.getElementById("edit-nip"),

        name: document.getElementById("edit-name"),

        email: document.getElementById("edit-email"),

        role: document.getElementById("edit-role"),

        phone: document.getElementById("edit-phone"),

        address: document.getElementById("edit-address"),

        submit: document.getElementById("edit-submit"),

        feedback: document.getElementById("edit-feedback"),
    };

    function showFeedback(type, message) {

        if (!els.feedback) return;

        els.feedback.innerHTML = `
            <div class="alert alert-${type} alert-dismissible fade show">

                ${message}

                <button type="button"
                        class="close"
                        data-dismiss="alert">

                    <span>&times;</span>

                </button>

            </div>
        `;
    }

    function showLoading() {

        const card = document.querySelector(".card");

        if (!card) return;

        const overlay = document.createElement("div");

        overlay.className = "loading-overlay";

        overlay.id = "loading-overlay";

        overlay.innerHTML = `
            <div class="text-center">

                <div class="spinner-border text-danger mb-3"
                     role="status">
                </div>

                <div>
                    Memuat data...
                </div>

            </div>
        `;

        card.appendChild(overlay);
    }

    function hideLoading() {

        const overlay =
            document.getElementById("loading-overlay");

        if (overlay) {
            overlay.remove();
        }
    }

    async function loadEmployee() {

        try {

            if (!employeeId) {
                throw new Error(
                    "ID karyawan tidak ditemukan"
                );
            }

            showLoading();

            const response =
                await window.fetchWithAuth(
                    `${API_SHOW}/${employeeId}`,
                    {
                        method: "GET",
                    }
                );

            if (!response.ok) {
                throw new Error(
                    `HTTP ${response.status}`
                );
            }

            const result = await response.json();

            const data = result.data || {};

            const profile = data.profiles || {};

            console.log("Employee Data:", data);

            els.nip.value =
                profile.nip ||
                profile.employee_id ||
                profile.nik ||
                "";

            els.name.value =
                data.name || "";

            els.email.value =
                data.email || "";

            els.role.value =
                data.role || "karyawan";

            els.phone.value =
                profile.phone ||
                profile.phone_number ||
                "";

            els.address.value =
                profile.address || "";

        } catch (error) {

            console.error(error);

            showFeedback(
                "danger",
                "Gagal memuat data karyawan"
            );

        } finally {

            hideLoading();
        }
    }

    async function submit(e) {

        e.preventDefault();

        try {

            els.submit.disabled = true;

            els.submit.innerHTML =
                "Menyimpan...";

            const payload = {

                name: els.name.value.trim(),

                email: els.email.value.trim(),

                role: els.role.value,

                phone:
                    els.phone.value.trim(),

                address:
                    els.address.value.trim(),
            };

            console.log("Payload:", payload);

            const response =
                await window.fetchWithAuth(
                    `${API_UPDATE}/${employeeId}`,
                    {
                        method: "PUT",

                        body: JSON.stringify(payload),
                    }
                );

            const result =
                await response.json();

            if (!response.ok) {

                if (result.errors) {

                    const errors =
                        Object.values(result.errors)
                            .flat()
                            .join("<br>");

                    throw new Error(errors);
                }

                throw new Error(
                    result.message ||
                    "Gagal update data"
                );
            }

            showFeedback(
                "success",
                "Data karyawan berhasil diperbarui"
            );

            setTimeout(() => {

                window.location.href =
                    REDIRECT;

            }, 1200);

        } catch (error) {

            console.error(error);

            showFeedback(
                "danger",
                error.message ||
                "Terjadi kesalahan"
            );

        } finally {

            els.submit.disabled = false;

            els.submit.innerHTML =
                "Simpan Perubahan";
        }
    }

    form.addEventListener(
        "submit",
        submit
    );

    loadEmployee();

})();
