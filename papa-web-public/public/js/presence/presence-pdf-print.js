/**
 * Helper cetak PDF absensi harian — baca URL dari #presence-pdf-config
 */
(function () {
    "use strict";

    const cfg = document.getElementById("presence-pdf-config");
    if (!cfg) return;

    const PDF_URL = cfg.dataset.pdfUrl || "";
    const NEEDS_EMPLOYEE = cfg.dataset.needsEmployee === "1";

    function getSelectedEmployeeId() {
        const sel = document.getElementById("presenceEmployee");
        if (!sel) return "";
        if (sel.multiple) {
            const selected = Array.from(sel.selectedOptions).map(function (o) {
                return o.value;
            });
            return selected[0] || "";
        }
        return sel.value || "";
    }

    function buildParams() {
        const params = new URLSearchParams();
        const fromDate = document.getElementById("fromDate");
        const toDate = document.getElementById("toDate");

        if (fromDate && fromDate.value && toDate && toDate.value) {
            params.set("start_date", fromDate.value);
            params.set("end_date", toDate.value);
        } else {
            const now = new Date();
            params.set("bulan", String(now.getMonth() + 1));
            params.set("tahun", String(now.getFullYear()));
        }

        if (NEEDS_EMPLOYEE) {
            const idUser = getSelectedEmployeeId();
            if (!idUser) {
                alert("Pilih karyawan terlebih dahulu untuk mencetak PDF.");
                return null;
            }
            params.set("id_user", idUser);
        }

        return params;
    }

    document.querySelectorAll(".js-print-presence-pdf").forEach(function (btn) {
        btn.addEventListener("click", function (e) {
            e.preventDefault();
            if (!PDF_URL) return;
            const params = buildParams();
            if (!params) return;
            window.open(PDF_URL + "?" + params.toString(), "_blank", "noopener,noreferrer");
        });
    });
})();
