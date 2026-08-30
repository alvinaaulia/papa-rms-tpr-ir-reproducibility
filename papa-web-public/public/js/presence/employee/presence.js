class PresenceKaryawan {
    constructor() {
        this.baseUrl = '/api/presence-karyawan';
        this.tableBody = document.querySelector('#kegiatanTable tbody');
        this.paginationContainer = document.querySelector('.pagination');
        this.currentPage = 1;
        this.perPage = 10;
        this.totalPages = 0;
        this.currentFilters = {};
        this.init();
    }

    /**
     * Dapatkan user ID dari session atau meta tag
     * Sesuaikan dengan cara aplikasi Anda menyimpan user ID
     */

    /**
     * Inisialisasi utama
     */
    init() {
        this.loadPresences();
        this.setupEventListeners();
    }

    /**
     * Setup semua event listeners
     */
    setupEventListeners() {
        // Event listener untuk filter
        const applyFilterBtn = document.getElementById('applyFilterModal');
        if (applyFilterBtn) {
            applyFilterBtn.addEventListener('click', () => {
                this.applyFilters();
            });
        }

        // Event listener untuk reset filter
        const resetFilterBtn = document.getElementById('resetFilter');
        if (resetFilterBtn) {
            resetFilterBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.resetFilters();
            });
        }

        // Event listener untuk search
        const searchInput = document.querySelector('.card-header-form input');
        const searchBtn = document.querySelector('.card-header-form button');
        if (searchInput && searchBtn) {
            searchBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.handleSearch(searchInput.value);
            });

            searchInput.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    this.handleSearch(searchInput.value);
                }
            });
        }
    }

    /**
     * Memuat data presensi karyawan
     */
    async loadPresences(filters = {}, page = 1) {
        try {
            this.showLoading();
            this.currentPage = page;
            this.currentFilters = filters;

            let url = this.baseUrl;
            const queryParams = new URLSearchParams();
            if (filters.start_date) queryParams.append('start_date', filters.start_date);
            if (filters.end_date) queryParams.append('end_date', filters.end_date);
            if (filters.search) queryParams.append('search', filters.search);
            queryParams.append('page', page);
            queryParams.append('per_page', this.perPage);
            if (queryParams.toString()) url += `?${queryParams.toString()}`;

            const response = await window.fetchWithAuth(url, { method: 'GET' });

            if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);

            const result = await response.json();

            if (result.success) {
                this.handleSuccessResponse(result);
            } else {
                throw new Error(result.message);
            }
        } catch (error) {
            console.error('Error loading presences:', error);
            this.showError('Gagal memuat data absensi: ' + error.message);
        } finally {
            this.hideLoading();
        }
    }

    /**
     * Handle response sukses dari API
     */
    handleSuccessResponse(result) {
        // Sesuaikan dengan struktur response backend
        const presences = result.data || [];

        if (result.meta) {
            // Jika backend support pagination
            this.totalPages = result.meta.last_page || 1;
            this.renderPresences(presences);
        } else {
            // Client-side pagination
            this.handleClientSidePagination(presences);
        }
    }

    /**
     * Handle client-side pagination
     */
    handleClientSidePagination(allData) {
        this.totalPages = Math.ceil(allData.length / this.perPage);
        const startIndex = (this.currentPage - 1) * this.perPage;
        const paginatedData = allData.slice(startIndex, startIndex + this.perPage);
        this.renderPresences(paginatedData);
    }

    /**
     * Render data presensi ke tabel
     */
    renderPresences(presences) {
        if (!this.tableBody) return;

        if (!presences || presences.length === 0) {
            this.tableBody.innerHTML = this.getNoDataTemplate();
            this.renderPagination();
            return;
        }

        this.tableBody.innerHTML = presences.map((presence, index) => this.getPresenceRow(presence, index)).join('');
        this.renderPagination();
    }

    /**
     * Generate HTML untuk satu baris data presensi
     */
    getPresenceRow(presence, index) {
        const globalIndex = ((this.currentPage - 1) * this.perPage) + index + 1;
        const checkInTime = this.formatTime(presence.check_in);
        const checkOutTime = presence.check_out ? this.formatTime(presence.check_out) : 'Belum Absen Pulang';
        const totalHours = presence.total_hours
            || this.calculateTotalHours(presence.check_in, presence.check_out, presence.date);
        const status = this.getAttendanceStatus(presence.check_in, presence.check_out);

        return `
            <tr>
                <td class="text-dark text-center align-middle">${globalIndex}</td>
                <td class="text-dark text-center align-middle">${this.formatDate(presence.date)}</td>
                <td class="text-dark text-center align-middle presence-time-col">${checkInTime}</td>
                <td class="text-dark text-center align-middle presence-time-col">${checkOutTime}</td>
                <td class="text-dark text-center align-middle presence-time-col">${totalHours}</td>
                <td class="text-center">${this.getPhotoButton(presence.in_photo, 'Masuk')}</td>
                <td class="text-center">${this.getPhotoButton(presence.out_photo, 'Pulang')}</td>
                <td class="text-center">
                    <div class="text-dark">${status}</div>
                </td>
                <td class="text-center">
                    <div class="dropdown show">
                        <a class="btn btn-primary dropdown-toggle" href="#" role="button"
                            id="dropdownMenuLink${globalIndex}" data-toggle="dropdown">
                            Detail
                        </a>
                        <div class="dropdown-menu" aria-labelledby="dropdownMenuLink${globalIndex}">
                            <a class="dropdown-item" href="#" onclick="presenceKaryawan.viewLocation('checkin', '${presence.id}')">
                                <i class="fas fa-arrow-right"></i> Lihat Lokasi Masuk
                            </a>
                            <a class="dropdown-item" href="#" onclick="presenceKaryawan.viewLocation('checkout', '${presence.id}')">
                                <i class="fas fa-arrow-left"></i> Lihat Lokasi Pulang
                            </a>
                        </div>
                    </div>
                </td>
            </tr>
        `;
    }

    /**
     * Generate tombol untuk melihat foto
     */
    getPhotoButton(photo, type) {
        if (photo) {
            const photoUrl = photo.startsWith('http') ? photo : `/storage/${photo}`;
            return `
                <button type="button" class="btn btn-sm-absen btn-info-custom"
                    onclick="presenceKaryawan.openPhotoModal('${photoUrl}', '${type}')">
                    Buka Foto
                </button>
            `;
        }
        return '<span class="text-muted">-</span>';
    }

    /**
     * Template untuk data kosong
     */
    getNoDataTemplate() {
        return `
            <tr>
                <td colspan="9" class="text-center py-4">
                    <div class="text-muted">
                        <i class="fas fa-clipboard-list fa-2x mb-2"></i>
                        <p>Tidak ada data absensi</p>
                    </div>
                </td>
            </tr>
        `;
    }

    /**
   * Render pagination
   */
    renderPagination() {

        let html = '';

        // Previous button
        html += `<li class="page-item ${this.currentPage === 1 ? 'disabled' : ''}">
            <a class="page-link" href="#" data-page="${this.currentPage - 1}">
                <i class="fas fa-chevron-left"></i>
            </a>
        </li>`;

        // Page numbers
        for (let i = 1; i <= this.totalPages; i++) {
            html += `<li class="page-item ${i === this.currentPage ? 'active' : ''}">
                <a class="page-link" href="#" data-page="${i}">${i}</a>
            </li>`;
        }

        // Next button
        html += `<li class="page-item ${this.currentPage === this.totalPages ? 'disabled' : ''}">
            <a class="page-link" href="#" data-page="${this.currentPage + 1}">
                <i class="fas fa-chevron-right"></i>
            </a>
        </li>`;

        this.paginationContainer.innerHTML = html;
        this.addPaginationEventListeners();
    }

    /**
     * Tambah event listeners untuk pagination
     */
    addPaginationEventListeners() {
        this.paginationContainer.querySelectorAll('.page-link:not(.disabled)').forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                const page = parseInt(link.getAttribute('data-page'));
                if (page && page !== this.currentPage) {
                    this.loadPresences(this.currentFilters, page);
                }
            });
        });
    }

    /**
     * Apply filters
     */
    applyFilters() {
        const filters = {
            start_date: document.getElementById('fromDate')?.value,
            end_date: document.getElementById('toDate')?.value
        };

        this.loadPresences(filters, 1);
        $('#staticBackdrop').modal('hide');
    }

    /**
     * Reset filters
     */
    resetFilters() {
        document.getElementById('fromDate').value = '';
        document.getElementById('toDate').value = '';
        this.loadPresences({}, 1);
    }

    /**
     * Handle search
     */
    handleSearch(searchTerm) {
        const filters = {
            search: searchTerm.trim()
        };
        this.loadPresences(filters, 1);
    }

    /**
     * Buka modal foto
     */
    openPhotoModal(photoUrl, type) {
        const modalBody = document.querySelector('#OpenFotoModal .modal-body');
        if (modalBody) {
            modalBody.innerHTML = `
                <div class="text-center">
                    <h6>Foto ${type}</h6>
                    <img src="${photoUrl}" alt="Foto ${type}" class="img-fluid rounded" style="max-height: 400px;">
                    <div class="mt-3">
                        <a href="${photoUrl}" target="_blank" class="btn btn-primary btn-sm">
                            <i class="fas fa-external-link-alt"></i> Buka di Tab Baru
                        </a>
                    </div>
                </div>
            `;
            $('#OpenFotoModal').modal('show');
        }
    }

    /**
     * View location (placeholder)
     */
    viewLocation(type, presenceId) {
        alert(`Fitur lihat lokasi ${type} untuk absensi ID: ${presenceId}`);
    }

    /**
     * Format tanggal
     */
    formatDate(dateString) {
        if (!dateString) return '-';
        const date = new Date(dateString);
        return date.toLocaleDateString('id-ID');
    }

    /**
     * Format waktu
     */
    formatTime(timeString) {
        if (!timeString) return '-';
        if (timeString.match(/^\d{1,2}:\d{2}:\d{2}$/)) return timeString;

        const date = new Date(timeString);
        return isNaN(date.getTime()) ? timeString : date.toLocaleTimeString('id-ID');
    }

    /**
     * Hitung total jam kerja
     */
    calculateTotalHours(checkIn, checkOut, date) {
        if (!checkIn || !checkOut) return '-';

        try {
            const baseDate = date ? String(date).slice(0, 10) : '';
            const start = this.parseDateTime(baseDate, checkIn);
            const end = this.parseDateTime(baseDate, checkOut);
            if (!start || !end || Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) {
                return '-';
            }

            let diffMs = end - start;
            if (diffMs < 0) {
                diffMs += 24 * 60 * 60 * 1000;
            }

            const diffHrs = Math.floor(diffMs / (1000 * 60 * 60));
            const diffMins = Math.floor((diffMs % (1000 * 60 * 60)) / (1000 * 60));

            return `${diffHrs} jam ${diffMins} menit`;
        } catch (error) {
            return '-';
        }
    }

    parseDateTime(dateStr, timeValue) {
        if (!timeValue) return null;

        const raw = String(timeValue).trim();
        if (raw.includes('T') || raw.includes(' ')) {
            const parsed = new Date(raw);
            return Number.isNaN(parsed.getTime()) ? null : parsed;
        }

        const timePart = raw.match(/^\d{1,2}:\d{2}(:\d{2})?$/) ? raw : null;
        if (!timePart) {
            const parsed = new Date(raw);
            return Number.isNaN(parsed.getTime()) ? null : parsed;
        }

        const base = dateStr || new Date().toISOString().slice(0, 10);
        const parsed = new Date(`${base}T${timePart.length === 5 ? `${timePart}:00` : timePart}`);
        return Number.isNaN(parsed.getTime()) ? null : parsed;
    }

    /**
     * Tentukan status absensi
     */
    getAttendanceStatus(checkIn, checkOut) {
        if (!checkIn) return 'Tidak Hadir';
        if (!checkOut) return 'Belum Pulang';

        // Logic sederhana untuk status
        const checkInTime = new Date(checkIn);
        const hour = checkInTime.getHours();

        if (hour > 9) return 'Terlambat';
        return 'Hadir';
    }

    /**
     * Escape HTML
     */
    escapeHtml(unsafe) {
        return unsafe?.toString()
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;") || '';
    }

    /**
     * Tampilkan loading state di tabel (sama seperti role director)
     */
    showLoading() {
        if (this.tableBody) {
            this.tableBody.innerHTML = `
                <tr><td colspan="10" class="text-center py-4">
                    <div class="d-flex justify-content-center align-items-center">
                        <div class="spinner-border text-primary" role="status"></div>
                        <span class="ms-2">Memuat data absensi...</span>
                    </div>
                </td></tr>
            `;
        }
    }

    /**
     * Sembunyikan loading state (kosongkan karena dihandle oleh render)
     */
    hideLoading() {}

    /**
     * Tampilkan error
     */
    showError(message) {
        this.showAlert(message, 'danger');
    }

    /**
     * Tampilkan success
     */
    showSuccess(message) {
        this.showAlert(message, 'success');
    }

    /**
     * Tampilkan alert
     */
    showAlert(message, type) {
        // Hapus alert yang sudah ada
        const existingAlerts = document.querySelectorAll('.alert');
        existingAlerts.forEach(alert => alert.remove());

        // Buat alert baru
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
        alertDiv.style.margin = '20px';
        alertDiv.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;

        // Tambahkan ke DOM
        const cardBody = document.querySelector('.card-body');
        if (cardBody) {
            cardBody.insertBefore(alertDiv, cardBody.firstChild);
        }

        // Auto remove
        setTimeout(() => {
            if (alertDiv.parentNode) {
                alertDiv.remove();
            }
        }, 5000);
    }
}

// Initialize
document.addEventListener('DOMContentLoaded', () => {
    window.presenceKaryawan = new PresenceKaryawan();
});
