class EmployeeModal {
    constructor() {
        this.initFilterControls();
        this.initModalEvents();
    }

    initFilterControls() {
        const filterModal = document.getElementById("filterModal");
        if (!filterModal || typeof jQuery === "undefined" || !jQuery.fn.select2) {
            return;
        }

        jQuery(filterModal)
            .find("select:not(.presence-employee-select)")
            .each(function () {
                const $el = jQuery(this);
                if (!$el.hasClass("select2-hidden-accessible")) {
                    $el.select2({
                        dropdownParent: jQuery("#filterModal"),
                        width: "100%",
                        minimumResultsForSearch: Infinity,
                    });
                }
            });
    }

    initModalEvents() {
        // Delete modal events
        this.setupDeleteModal();

        // Filter modal events
        this.setupFilterModal();
    }

    setupDeleteModal() {
        const deleteModal = document.getElementById("deleteModal");

        if (deleteModal) {
            // Close modal when clicking outside
            deleteModal.addEventListener("click", (e) => {
                if (e.target === deleteModal) {
                    this.closeDeleteModal();
                }
            });

            // Close button
            const closeBtn = deleteModal.querySelector(".modal-close");
            if (closeBtn) {
                closeBtn.addEventListener("click", () => {
                    this.closeDeleteModal();
                });
            }

            // Cancel button
            const cancelBtn = deleteModal.querySelector(".btn-secondary");
            if (cancelBtn) {
                cancelBtn.addEventListener("click", () => {
                    this.closeDeleteModal();
                });
            }

            // Confirm delete button is handled via inline onclick="confirmDelete()" in HTML
            // No need to add another event listener here to avoid double-firing
        } else {
            console.warn("Delete modal not found");
        }
    }

    setupFilterModal() {
        const filterModal = document.getElementById("filterModal");

        if (filterModal) {
            // Reset button
            const resetBtn = filterModal.querySelector(".text-danger");
            if (resetBtn) {
                resetBtn.addEventListener("click", (e) => {
                    e.preventDefault();
                    this.resetFilters();
                });
            }

            // Cancel button
            const cancelBtn = filterModal.querySelector(".btn-danger");
            if (cancelBtn) {
                cancelBtn.addEventListener("click", () => {
                    this.closeFilterModal();
                });
            }

            // Apply filter button is handled by EmployeeData.setupEventListeners()
            // to avoid double-firing
        } else {
            console.warn("Filter modal not found");
        }
    }

    closeDeleteModal() {
        if (
            window.employeeData &&
            typeof window.employeeData.closeDeleteModal === "function"
        ) {
            window.employeeData.closeDeleteModal();
        } else {
            // Fallback
            const modal = document.getElementById("deleteModal");
            if (modal) {
                modal.classList.remove("show");
            }
        }
    }

    closeFilterModal() {
        const modal = document.getElementById("filterModal");
        if (modal && typeof jQuery !== "undefined") {
            jQuery(modal).modal("hide");
        }
    }

    resetFilters() {
        const startDate = document.getElementById("startDate");
        const endDate = document.getElementById("endDate");

        if (startDate) startDate.value = "";
        if (endDate) endDate.value = "";

        const selects = document.querySelectorAll("#filterModal select");
        selects.forEach((select) => {
            select.value = "";
            if (typeof jQuery !== "undefined" && jQuery.fn.select2) {
                jQuery(select).trigger("change");
            }
        });

        if (
            window.employeeData &&
            typeof window.employeeData.loadEmployees === "function"
        ) {
            window.employeeData.activeFilters = {};
            window.employeeData.currentSearch = "";
            const searchInput = document.getElementById("searchEmployee");
            if (searchInput) searchInput.value = "";
            window.employeeData.loadEmployees();
        }
    }

    // Static methods untuk inline onclick handlers
    static openFilterModal() {
        const modalEl = document.getElementById("filterModal");
        if (modalEl && typeof jQuery !== "undefined") {
            jQuery(modalEl).modal("show");
        }
    }
}

// Initialize when document is ready
document.addEventListener("DOMContentLoaded", function () {
    console.log("Initializing EmployeeModal...");
    window.employeeModal = new EmployeeModal();
});
