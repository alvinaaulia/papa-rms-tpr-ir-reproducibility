(function () {
    "use strict";

    function getHeaders() {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";
        const headers = {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
        };

        if (csrfToken) {
            headers["X-CSRF-TOKEN"] = csrfToken;
        }

        return headers;
    }

    function showAlert(element, type, message) {
        if (!element) return;
        element.innerHTML = `
            <div class="alert alert-${type}" role="alert">
                ${message}
            </div>
        `;
    }

    function parseDate(inputValue) {
        if (!inputValue) return null;

        if (window.moment) {
            const parsed = window.moment(inputValue, "YYYY-MM-DD", true);
            if (parsed.isValid()) {
                return parsed;
            }
        }

        const fallback = new Date(inputValue);
        if (Number.isNaN(fallback.getTime())) {
            return null;
        }

        return fallback;
    }

    function calculateTotalDays(startValue, endValue) {
        const start = parseDate(startValue);
        const end = parseDate(endValue);
        if (!start || !end) return "";

        if (window.moment && window.moment.isMoment(start) && window.moment.isMoment(end)) {
            const diff = end.diff(start, "days");
            if (diff < 0) return "";
            return `${diff + 1} hari`;
        }

        const diffMs = end.getTime() - start.getTime();
        if (diffMs < 0) return "";
        return `${Math.floor(diffMs / (1000 * 60 * 60 * 24)) + 1} hari`;
    }

    function initDatePicker(startInput, endInput, totalDaysInput) {
        const update = function () {
            totalDaysInput.value = calculateTotalDays(startInput.value, endInput.value);
        };

        if (window.jQuery && window.jQuery.fn?.daterangepicker) {
            window.jQuery(startInput).daterangepicker({
                locale: { format: "YYYY-MM-DD" },
                singleDatePicker: true,
                autoUpdateInput: false,
            });
            window.jQuery(endInput).daterangepicker({
                locale: { format: "YYYY-MM-DD" },
                singleDatePicker: true,
                autoUpdateInput: false,
            });

            window.jQuery(startInput).on("apply.daterangepicker", function (_event, picker) {
                startInput.value = picker.startDate.format("YYYY-MM-DD");
                update();
            });

            window.jQuery(endInput).on("apply.daterangepicker", function (_event, picker) {
                endInput.value = picker.startDate.format("YYYY-MM-DD");
                update();
            });
        } else {
            startInput.type = "date";
            endInput.type = "date";
        }

        startInput.addEventListener("change", update);
        endInput.addEventListener("change", update);
        update();
    }

    async function submitLeave(form, submitButton, alertElement) {
        const formData = new FormData(form);
        const leaveType = String(formData.get("leave_type") || "").trim();

        if (!leaveType) {
            showAlert(alertElement, "danger", "Jenis cuti wajib dipilih.");
            return;
        }

        const payload = {
            leave_type: leaveType,
            reason: String(formData.get("reason") || "").trim(),
            start_of_leave: String(formData.get("start_of_leave") || "").trim(),
            end_of_leave: String(formData.get("end_of_leave") || "").trim(),
            notes: String(formData.get("notes") || "").trim(),
            leave_address: String(formData.get("leave_address") || "").trim(),
            phone_number: String(formData.get("phone_number") || "").trim(),
        };

        submitButton.disabled = true;
        const originalText = submitButton.innerHTML;
        submitButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Mengirim...';

        try {
            const response = await fetch("/api/hrd/my-leaves", {
                method: "POST",
                headers: getHeaders(),
                credentials: "same-origin",
                body: JSON.stringify(payload),
            });

            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                const firstError = result?.errors ? Object.values(result.errors)[0]?.[0] : null;
                throw new Error(firstError || result.message || "Gagal mengajukan cuti.");
            }

            showAlert(alertElement, "success", result.message || "Pengajuan cuti berhasil dikirim.");
            form.reset();
            const totalDays = document.getElementById("totalDaysHrd");
            if (totalDays) totalDays.value = "";

            const historyUrl = form.dataset.historyUrl || "/hrd/leave-histories";
            setTimeout(function () {
                window.location.href = historyUrl;
            }, 900);
        } catch (error) {
            showAlert(alertElement, "danger", error.message || "Gagal mengajukan cuti.");
        } finally {
            submitButton.disabled = false;
            submitButton.innerHTML = originalText;
        }
    }

    document.addEventListener("DOMContentLoaded", function () {
        const form = document.getElementById("leaveApplicationHrdForm");
        if (!form) return;

        const leaveTypeInputs = form.querySelectorAll('input[name="leave_type"]');
        leaveTypeInputs.forEach(function (input) {
            input.checked = false;
        });

        const submitButton = document.getElementById("submitLeaveHrdButton");
        const alertElement = document.getElementById("leaveApplicationHrdAlert");
        const startInput = document.getElementById("startDateHrd");
        const endInput = document.getElementById("endDateHrd");
        const totalDaysInput = document.getElementById("totalDaysHrd");

        if (startInput && endInput && totalDaysInput) {
            initDatePicker(startInput, endInput, totalDaysInput);
        }

        form.addEventListener("submit", function (event) {
            event.preventDefault();
            if (!submitButton) return;
            submitLeave(form, submitButton, alertElement);
        });
    });
})();
