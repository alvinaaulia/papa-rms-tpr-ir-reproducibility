class SupervisorDailyActivityHistory {
    constructor() {
        this.root = document.querySelector('.daily-activity-history-page');
        if (!this.root) return;

        this.apiUrl = this.root.dataset.apiUrl || '/api/supervisor/pm-daily-activities/history';
        this.pmUsersUrl = this.root.dataset.pmUsersUrl || '/api/supervisor/pm-users';
        this.detailUrlBase = this.root.dataset.detailUrl || '';
        this.tableBody = document.getElementById('kegiatanTableBody');
        this.paginationEl = document.getElementById('historyPagination');
        this.pmSelect = document.getElementById('pmUserSelect');
        this.pmNameEl = document.getElementById('selectedPmName');
        this.fromDateInput = document.getElementById('fromDate');
        this.toDateInput = document.getElementById('toDate');
        this.applyFilterBtn = document.getElementById('applyFilterModal');
        this.resetFilterBtn = document.getElementById('resetFilter');
        this.btnLoadPm = document.getElementById('btnLoadPmHistory');

        this.rows = [];
        this.currentPage = 1;
        this.perPage = 10;
        this.selectedPmId = null;

        const params = new URLSearchParams(window.location.search);
        this.selectedPmId = params.get('pm_id') || '';

        this.init();
    }

    init() {
        this.bindFilter();
        this.loadPmUsers();
    }

    bindFilter() {
        if (this.applyFilterBtn) {
            this.applyFilterBtn.addEventListener('click', () => {
                this.currentPage = 1;
                this.loadHistory();
                if (window.$ && window.$('#staticBackdrop').modal) {
                    window.$('#staticBackdrop').modal('hide');
                }
            });
        }
        if (this.resetFilterBtn) {
            this.resetFilterBtn.addEventListener('click', (e) => {
                e.preventDefault();
                if (this.fromDateInput) this.fromDateInput.value = '';
                if (this.toDateInput) this.toDateInput.value = '';
                this.currentPage = 1;
                this.loadHistory();
            });
        }
        if (this.pmSelect) {
            this.pmSelect.addEventListener('change', () => {
                this.selectedPmId = this.pmSelect.value || '';
                this.syncUrl();
                this.updatePmLabel();
            });
        }
        if (this.btnLoadPm) {
            this.btnLoadPm.addEventListener('click', () => {
                this.selectedPmId = this.pmSelect ? this.pmSelect.value : '';
                this.syncUrl();
                this.currentPage = 1;
                this.loadHistory();
            });
        }
    }

    syncUrl() {
        const params = new URLSearchParams(window.location.search);
        if (this.selectedPmId) {
            params.set('pm_id', this.selectedPmId);
        } else {
            params.delete('pm_id');
        }
        const qs = params.toString();
        const next = qs ? `${window.location.pathname}?${qs}` : window.location.pathname;
        window.history.replaceState({}, '', next);
    }

    updatePmLabel() {
        if (!this.pmNameEl || !this.pmSelect) return;
        const opt = this.pmSelect.options[this.pmSelect.selectedIndex];
        this.pmNameEl.textContent = opt && opt.value ? opt.textContent : '-';
    }

    async loadPmUsers() {
        if (!this.pmSelect || typeof window.fetchWithAuth !== 'function') return;

        try {
            const res = await window.fetchWithAuth(this.pmUsersUrl, { method: 'GET' });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status !== 'success') {
                throw new Error(json.message || 'Gagal memuat daftar PM');
            }

            const users = json.data || [];
            this.pmSelect.innerHTML = '<option value="">-- Pilih PM --</option>' +
                users.map((u) =>
                    `<option value="${this.escapeHtml(u.id)}">${this.escapeHtml(u.name)}</option>`
                ).join('');

            if (this.selectedPmId) {
                this.pmSelect.value = this.selectedPmId;
                this.updatePmLabel();
                this.loadHistory();
            }
        } catch (err) {
            console.error('Load PM users:', err);
            this.pmSelect.innerHTML = '<option value="">Gagal memuat daftar PM</option>';
        }
    }

    buildQuery() {
        const params = new URLSearchParams();
        if (!this.selectedPmId) return null;

        params.set('id_user', this.selectedPmId);
        const from = this.fromDateInput?.value;
        const to = this.toDateInput?.value;
        if (from) params.set('from_date', from);
        if (to) params.set('to_date', to);
        return `${this.apiUrl}?${params.toString()}`;
    }

    showLoading() {
        if (!this.tableBody) return;
        this.tableBody.innerHTML = `
            <tr>
                <td colspan="3" class="text-center py-4">
                    <div class="spinner-border text-primary d-inline-block" role="status"></div>
                    <span class="ml-2">Memuat data...</span>
                </td>
            </tr>
        `;
    }

    showError(message) {
        if (!this.tableBody) return;
        this.tableBody.innerHTML = `
            <tr>
                <td colspan="3" class="text-center py-4 text-danger">${this.escapeHtml(message)}</td>
            </tr>
        `;
    }

    showEmpty() {
        if (!this.tableBody) return;
        this.tableBody.innerHTML = `
            <tr>
                <td colspan="3" class="text-center py-4 text-muted">Tidak ada data</td>
            </tr>
        `;
    }

    showSelectPm() {
        if (!this.tableBody) return;
        this.tableBody.innerHTML = `
            <tr>
                <td colspan="3" class="text-center py-4 text-muted">Pilih PM terlebih dahulu</td>
            </tr>
        `;
        if (this.paginationEl) this.paginationEl.innerHTML = '';
    }

    async loadHistory() {
        if (!this.selectedPmId) {
            this.showSelectPm();
            return;
        }

        const url = this.buildQuery();
        if (!url) {
            this.showSelectPm();
            return;
        }

        if (typeof window.fetchWithAuth !== 'function') {
            this.showError('Script autentikasi belum dimuat.');
            return;
        }

        this.showLoading();
        try {
            const res = await window.fetchWithAuth(url, { method: 'GET' });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status !== 'success') {
                throw new Error(json.message || 'Gagal memuat riwayat kegiatan');
            }
            this.rows = json.data || [];
            if (json.pm && this.pmNameEl) {
                this.pmNameEl.textContent = json.pm.name || '-';
            }
            this.renderTable();
            this.renderPagination();
        } catch (err) {
            console.error('Load daily activity history:', err);
            this.showError(err.message || 'Gagal memuat data');
            if (this.paginationEl) this.paginationEl.innerHTML = '';
        }
    }

    paginatedRows() {
        const start = (this.currentPage - 1) * this.perPage;
        return this.rows.slice(start, start + this.perPage);
    }

    totalPages() {
        return Math.max(1, Math.ceil(this.rows.length / this.perPage));
    }

    renderTable() {
        if (!this.tableBody) return;
        const pageRows = this.paginatedRows();
        if (!this.rows.length) {
            this.showEmpty();
            return;
        }

        const startNo = (this.currentPage - 1) * this.perPage;
        this.tableBody.innerHTML = pageRows.map((row, i) => {
            const detailParams = new URLSearchParams({
                date: row.date,
                pm_id: this.selectedPmId,
            });
            const detailUrl = `${this.detailUrlBase}?${detailParams.toString()}`;
            return `
                <tr>
                    <td class="text-center">${startNo + i + 1}</td>
                    <td class="text-center">${this.escapeHtml(row.date_label || row.date)}</td>
                    <td class="text-center">
                        <a href="${detailUrl}" class="btn btn-primary">Detail</a>
                    </td>
                </tr>
            `;
        }).join('');
    }

    renderPagination() {
        if (!this.paginationEl) return;
        const total = this.totalPages();
        if (this.rows.length <= this.perPage) {
            this.paginationEl.innerHTML = '';
            return;
        }

        let html = '';
        html += `<li class="page-item ${this.currentPage <= 1 ? 'disabled' : ''}">
            <a class="page-link" href="#" data-page="${this.currentPage - 1}" aria-label="Previous">
                <i class="fas fa-chevron-left"></i>
            </a>
        </li>`;

        for (let p = 1; p <= total; p++) {
            html += `<li class="page-item ${p === this.currentPage ? 'active' : ''}">
                <a class="page-link" href="#" data-page="${p}">${p}</a>
            </li>`;
        }

        html += `<li class="page-item ${this.currentPage >= total ? 'disabled' : ''}">
            <a class="page-link" href="#" data-page="${this.currentPage + 1}" aria-label="Next">
                <i class="fas fa-chevron-right"></i>
            </a>
        </li>`;

        this.paginationEl.innerHTML = html;
        this.paginationEl.querySelectorAll('a.page-link[data-page]').forEach((link) => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                const page = parseInt(link.getAttribute('data-page'), 10);
                if (Number.isNaN(page) || page < 1 || page > total) return;
                this.currentPage = page;
                this.renderTable();
                this.renderPagination();
            });
        });
    }

    escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    new SupervisorDailyActivityHistory();
});
