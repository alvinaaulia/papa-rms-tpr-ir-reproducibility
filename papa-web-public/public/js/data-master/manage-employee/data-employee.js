class EmployeeData {
    constructor() {
        const config = document.getElementById("employee-data-config");
        this.baseUrl = "/api/data-master/users";
        this.tableBody = document.querySelector("table tbody");
        this.paginationContainer = document.getElementById("employeePagination");
        this.readonly = config?.dataset.readonly === "1";
        this.editUrl = config?.dataset.editUrl || "/hrd/edit-employee-details";
        this.detailUrl = config?.dataset.detailUrl || "/hrd/employee-details";
        this.currentPage = 1;
        this.perPage = 10;
        this.lastPage = 1;
        this.totalItems = 0;
        this.currentSearch = "";
        this.activeFilters = {};
        this.init();
    }

    init() {
        this.loadEmployees();
        this.setupEventListeners();
    }

    setupEventListeners() {
        // Event listener untuk pencarian
        const searchInput =
            document.getElementById("searchEmployee") ||
            document.querySelector('input[type="search"]');
        if (searchInput) {
            searchInput.addEventListener(
                "input",
                this.debounce(() => {
                    this.currentSearch = searchInput.value;
                    this.activeFilters = {};
                    this.currentPage = 1;
                    this.loadEmployees(this.currentSearch, 1);
                }, 300)
            );
        }

        // Event listener untuk filter
        const filterBtn = document.querySelector(".btn-footer.btn-success");
        if (filterBtn) {
            filterBtn.addEventListener("click", () => {
                this.applyFilters();
            });
        }
    }

    async loadEmployees(search = "", page = null) {
        try {
            this.showLoading();

            if (page !== null) {
                this.currentPage = page;
            }

            // Build URL dengan parameter search dan pagination
            const params = new URLSearchParams();
            if (search) {
                params.set("search", search);
            }
            params.set("page", this.currentPage);
            params.set("per_page", this.perPage);

            const url = `${this.baseUrl}?${params.toString()}`;

            // Gunakan fetchWithAuth agar token Authorization ikut terkirim
            const response = await (window.fetchWithAuth
                ? window.fetchWithAuth(url, { method: "GET" })
                : fetch(url, {
                    method: "GET",
                    headers: window.getAuthHeaders
                        ? window.getAuthHeaders()
                        : {
                            "Content-Type": "application/json",
                            Accept: "application/json",
                        },
                })
            );

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();

            if (result.status === "success") {
                // Store pagination meta
                if (result.meta) {
                    this.currentPage = result.meta.current_page;
                    this.lastPage = result.meta.last_page;
                    this.totalItems = result.meta.total;
                }
                this.renderEmployees(result.data);
                this.renderPagination();
                // Only populate filter dropdown on initial load (page 1)
                if (this.currentPage === 1) {
                    this.populateFilterEmployeeSelect(result.data);
                }
            } else {
                throw new Error(
                    result.message || "Failed to load employee data"
                );
            }
        } catch (error) {
            console.error("Error loading employees:", error);
            this.showError("Gagal memuat data karyawan: " + error.message);
        }
    }

    renderEmployees(employees) {
        if (!this.tableBody) {
            console.error("Table body element not found");
            return;
        }

        if (!employees || employees.length === 0) {
            this.tableBody.innerHTML = `
                <tr class="text-center overtime-data">
                    <td colspan="6" class="py-4">
                        <div class="text-muted">
                            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-people mb-2" viewBox="0 0 16 16">
                                <path d="M15 14s1 0 1-1-1-4-5-4-5 3-5 4 1 1 1 1h8zm-7.978-1A.261.261 0 0 1 7 12.996c.001-.264.167-1.03.76-1.72C8.312 10.629 9.282 10 11 10c1.717 0 2.687.63 3.24 1.276.593.69.758 1.457.76 1.72l-.008.002a.274.274 0 0 1-.014.002H7.022zM11 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm3-2a3 3 0 1 1-6 0 3 3 0 0 1 6 0zM6.936 9.28a5.88 5.88 0 0 0-1.23-.247A7.35 7.35 0 0 0 5 9c-4 0-5 3-5 4 0 .667.333 1 1 1h4.216A2.238 2.238 0 0 1 5 13c0-1.01.377-2.042 1.09-2.904.243-.294.526-.569.846-.816zM4.92 10A5.493 5.493 0 0 0 4 13H1c0-.26.164-1.03.76-1.724.545-.636 1.492-1.256 3.16-1.275zM1.5 5.5a3 3 0 1 1 6 0 3 3 0 0 1-6 0zm3-2a2 2 0 1 0 0 4 2 2 0 0 0 0 4z"/>
                            </svg>
                            <p>Tidak ada data karyawan</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        const offset = (this.currentPage - 1) * this.perPage;

        this.tableBody.innerHTML = employees
            .map((employee, index) => {
                // Handle data yang mungkin tidak lengkap
                const profile = employee.profiles || {};
                const status = employee.status || "active";
                const statusText = status === "active" ? "Aktif" : "Non Aktif";
                const statusClass =
                    status === "active" ? "badge-success" : "badge-danger";
                const nip = profile.nip || profile.employee_id || 0;
                const position = employee.role
                    ? this.capitalizeFirstLetter(employee.role)
                    : "-";

                const actionButtons = this.readonly
                    ? `<button type="button" class="btn btn-primary btn-sm btn-detail"
                                data-employee-id="${employee.id}">Rincian</button>`
                    : `<button type="button" class="btn btn-secondary btn-sm btn-edit"
                                data-employee-id="${employee.id}">Edit</button>
                            <button type="button" class="btn btn-danger btn-sm btn-delete"
                                data-employee-id="${employee.id}"
                                data-employee-name="${this.escapeHtml(employee.name || "N/A")}">Hapus</button>
                            <button type="button" class="btn btn-primary btn-sm btn-detail"
                                data-employee-id="${employee.id}">Rincian</button>`;

                return `
                <tr class="text-center overtime-data">
                    <td>${offset + index + 1}</td>
                    <td>${nip}</td>
                    <td>${this.escapeHtml(employee.name || "N/A")}</td>
                    <td>${position}</td>
                    <td>
                        <span class="badge badge-pill ${statusClass} badge-custom">${statusText}</span>
                    </td>
                    <td>
                        <div class="overtime-action space-td">${actionButtons}</div>
                    </td>
                </tr>
            `;
            })
            .join("");

        // Attach event listeners to buttons
        this.attachButtonEvents();
    }

    attachButtonEvents() {
        // Edit button
        document.querySelectorAll(".btn-edit").forEach((button) => {
            button.addEventListener("click", (e) => {
                const employeeId = e.target.getAttribute("data-employee-id");
                this.editEmployee(employeeId);
            });
        });

        // Delete button
        document.querySelectorAll(".btn-delete").forEach((button) => {
            button.addEventListener("click", (e) => {
                const employeeId = e.target.getAttribute("data-employee-id");
                const employeeName =
                    e.target.getAttribute("data-employee-name");
                this.openDeleteModal(employeeId, employeeName);
            });
        });

        // Detail button
        document.querySelectorAll(".btn-detail").forEach((button) => {
            button.addEventListener("click", (e) => {
                const employeeId = e.target.getAttribute("data-employee-id");
                this.viewEmployeeDetail(employeeId);
            });
        });
    }

    editEmployee(employeeId) {
        window.location.href = `${this.editUrl}/${employeeId}`;
    }

    openDeleteModal(employeeId, employeeName) {
        // Update modal content
        const modal = document.getElementById("deleteModal");
        if (!modal) {
            console.error("Delete modal not found");
            return;
        }

        const modalText = modal.querySelector(".modal-text .modal-text");

        if (modalText) {
            modalText.innerHTML = `
                Yakin ingin menghapus data karyawan <strong>"${employeeName}"</strong>?<br>
                Tindakan ini tidak dapat dibatalkan.
            `;
        }

        // Store employee ID and name for deletion
        modal.setAttribute("data-employee-id", employeeId);
        modal.setAttribute("data-employee-name", employeeName);

        // Show modal
        modal.classList.add("show");
    }

    async confirmDelete() {
        if (this.isDeleting) {
            console.log("Delete operation already in progress");
            return;
        }

        const modal = document.getElementById("deleteModal");
        const employeeId = modal.getAttribute("data-employee-id");
        const employeeName = modal.getAttribute("data-employee-name");

        if (!employeeId) {
            this.showError("ID karyawan tidak ditemukan");
            this.closeDeleteModal();
            return;
        }

        // Close modal immediately before API call to prevent it from persisting
        this.closeDeleteModal();

        try {
            this.isDeleting = true;

            console.log("Deleting employee with ID:", employeeId);

            const response = await (window.fetchWithAuth
                ? window.fetchWithAuth(`${this.baseUrl}/${employeeId}`, {
                    method: "DELETE",
                })
                : fetch(`${this.baseUrl}/${employeeId}`, {
                    method: "DELETE",
                    headers: window.getAuthHeaders
                        ? window.getAuthHeaders()
                        : {
                            "Content-Type": "application/json",
                            Accept: "application/json",
                        },
                })
            );

            console.log("Delete response status:", response.status);

            let result;
            try {
                result = await response.json();
            } catch (_) {
                result = { status: "error", message: "Server mengembalikan respons yang tidak valid" };
            }

            console.log("Delete response data:", result);

            if (response.ok && result.status === "success") {
                this.showSuccess(
                    result.message ||
                    `Karyawan ${employeeName} berhasil dihapus`
                );
                this.loadEmployees();
            } else {
                throw new Error(
                    result.message || `HTTP error! status: ${response.status}`
                );
            }
        } catch (error) {
            console.error("Error deleting employee:", error);
            this.showError("Gagal menghapus data karyawan: " + error.message);
        } finally {
            this.isDeleting = false;
        }
    }

    closeDeleteModal() {
        const modal = document.getElementById("deleteModal");
        if (modal) {
            modal.classList.remove("show");
            modal.removeAttribute("data-employee-id");
            modal.removeAttribute("data-employee-name");
        }
    }

    viewEmployeeDetail(employeeId) {
        window.location.href = `${this.detailUrl}/${employeeId}`;
    }

    populateFilterEmployeeSelect(employees) {
        const select = document.getElementById("filterEmployee");
        if (!select || typeof window.repopulatePresenceEmployeeSelect !== "function") {
            return;
        }
        window.repopulatePresenceEmployeeSelect(select, employees || []);
    }

    applyFilters() {
        const employeeFilter = document.getElementById("filterEmployee");
        const startDate = document.getElementById("startDate")?.value;
        const endDate = document.getElementById("endDate")?.value;

        let filters = {};

        if (employeeFilter && employeeFilter.value) {
            filters.employee = employeeFilter.value;
        }

        if (startDate) filters.start_date = startDate;
        if (endDate) filters.end_date = endDate;

        // Store active filters for pagination
        this.activeFilters = filters;
        this.currentSearch = "";

        this.loadEmployeesWithFilters(filters, 1);
        this.closeFilterModal();
    }

    async loadEmployeesWithFilters(filters, page = 1) {
        try {
            this.currentPage = page;
            const params = new URLSearchParams(filters);
            params.set("page", this.currentPage);
            params.set("per_page", this.perPage);
            const url = `${this.baseUrl}?${params.toString()}`;

            const response = await (window.fetchWithAuth
                ? window.fetchWithAuth(url, { method: "GET" })
                : fetch(url, {
                    method: "GET",
                    headers: window.getAuthHeaders
                        ? window.getAuthHeaders()
                        : {
                            "Content-Type": "application/json",
                            Accept: "application/json",
                        },
                })
            );

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();

            if (result.status === "success") {
                if (result.meta) {
                    this.currentPage = result.meta.current_page;
                    this.lastPage = result.meta.last_page;
                    this.totalItems = result.meta.total;
                }
                this.renderEmployees(result.data);
                this.renderPagination();
            } else {
                throw new Error(
                    result.message || "Failed to load filtered employee data"
                );
            }
        } catch (error) {
            console.error("Error loading filtered employees:", error);
            this.showError("Gagal memuat data dengan filter: " + error.message);
        }
    }

    closeFilterModal() {
        const modal = document.getElementById("filterModal");
        if (modal && typeof jQuery !== "undefined") {
            jQuery(modal).modal("hide");
        }
    }

    renderPagination() {
        if (!this.paginationContainer) return;

        if (this.lastPage <= 1) {
            this.paginationContainer.innerHTML = "";
            return;
        }

        const current = this.currentPage;
        const last = this.lastPage;
        let pages = [];

        // Always show first page
        pages.push(1);

        // Show pages around current page
        for (let i = Math.max(2, current - 1); i <= Math.min(last - 1, current + 1); i++) {
            pages.push(i);
        }

        // Always show last page
        if (last > 1) pages.push(last);

        // Remove duplicates and sort
        pages = [...new Set(pages)].sort((a, b) => a - b);

        let html = '<nav aria-label="Employee pagination"><ul class="pagination justify-content-center mb-0">';

        // Previous button
        html += `<li class="page-item ${current === 1 ? 'disabled' : ''}">
                    <a class="page-link" href="#" data-page="${current - 1}" aria-label="Previous">&laquo;</a>
                 </li>`;

        let prevPage = 0;
        for (const page of pages) {
            // Add ellipsis if there's a gap
            if (page - prevPage > 1) {
                html += '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
            }
            html += `<li class="page-item ${page === current ? 'active' : ''}">
                        <a class="page-link" href="#" data-page="${page}">${page}</a>
                     </li>`;
            prevPage = page;
        }

        // Next button
        html += `<li class="page-item ${current === last ? 'disabled' : ''}">
                    <a class="page-link" href="#" data-page="${current + 1}" aria-label="Next">&raquo;</a>
                 </li>`;

        html += '</ul></nav>';

        // Info text
        const from = ((current - 1) * this.perPage) + 1;
        const to = Math.min(current * this.perPage, this.totalItems);
        html += `<div class="text-center text-muted mt-2" style="font-size:13px">Menampilkan ${from}-${to} dari ${this.totalItems} karyawan</div>`;

        this.paginationContainer.innerHTML = html;

        // Attach click events
        this.paginationContainer.querySelectorAll('a.page-link').forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                const page = parseInt(e.target.getAttribute('data-page'));
                if (page >= 1 && page <= this.lastPage && page !== this.currentPage) {
                    // Preserve active filters when paginating
                    if (Object.keys(this.activeFilters).length > 0) {
                        this.loadEmployeesWithFilters(this.activeFilters, page);
                    } else {
                        this.loadEmployees(this.currentSearch, page);
                    }
                }
            });
        });
    }

    goToPage(page) {
        if (page >= 1 && page <= this.lastPage) {
            if (Object.keys(this.activeFilters).length > 0) {
                this.loadEmployeesWithFilters(this.activeFilters, page);
            } else {
                this.loadEmployees(this.currentSearch, page);
            }
        }
    }

    // Utility methods
    debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    escapeHtml(unsafe) {
        if (!unsafe) return "N/A";
        return unsafe
            .toString()
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    capitalizeFirstLetter(string) {
        if (!string) return "-";
        return string.charAt(0).toUpperCase() + string.slice(1);
    }

    showLoading() {
        // Add loading indicator to table
        if (this.tableBody) {
            this.tableBody.innerHTML = `
                <tr class="text-center overtime-data">
                    <td colspan="6" class="py-4">
                        <div class="d-flex justify-content-center align-items-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <span class="ms-2">Memuat data karyawan...</span>
                        </div>
                    </td>
                </tr>
            `;
        }
    }

    hideLoading() {
        // Loading will be replaced by data when loadEmployees() completes
        // This is a no-op placeholder for explicit hide calls
    }

    showSuccess(message) {
        this.showAlert(message, "success");
    }

    showError(message) {
        this.showAlert(message, "danger");
    }

    showAlert(message, type) {
        // Remove existing alerts first
        const existingAlerts = document.querySelectorAll(".alert");
        existingAlerts.forEach((alert) => alert.remove());

        // Create alert element
        const alertDiv = document.createElement("div");
        alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
        alertDiv.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        `;

        // Insert alert at the top of the section
        const section = document.querySelector(".section-body");
        if (section) {
            section.insertBefore(alertDiv, section.firstChild);
        }

        // Auto remove after 5 seconds
        setTimeout(() => {
            if (alertDiv.parentNode) {
                alertDiv.remove();
            }
        }, 5000);
    }
}

// Initialize when document is ready
document.addEventListener("DOMContentLoaded", function () {
    // Cek dulu apakah elemen yang diperlukan ada
    const tableBody = document.querySelector("table tbody");
    if (tableBody) {
        console.log("Initializing EmployeeData...");
        window.employeeData = new EmployeeData();
    } else {
        console.warn("Employee table not found on this page");
    }
});
