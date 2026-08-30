class SupervisorDailyActivityDetails {
    constructor() {
        this.root = document.querySelector('.daily-activity-details-page');
        if (!this.root) return;

        this.apiUrl = this.root.dataset.apiUrl || '/api/supervisor/pm-daily-activities/by-date';
        this.historyUrl = this.root.dataset.historyUrl || '';
        this.tableBody = document.getElementById('dailyActivityDetailBody');
        this.subtitle = document.querySelector('.page-subtitle-details');
        this.pmNameEl = document.getElementById('pmNameLabel');

        const params = new URLSearchParams(window.location.search);
        this.date = params.get('date');
        this.pmId = params.get('pm_id');

        this.init();
    }

    init() {
        if (!this.date || !this.pmId) {
            this.showError('Tanggal atau PM tidak ditemukan. Kembali ke riwayat kegiatan.');
            return;
        }
        this.loadDetails();
    }

    priorityHtml(priority) {
        const p = (priority || '').toLowerCase();
        const map = {
            urgent: { cls: 'priority-urgent', icon: 'text-danger', label: 'Urgent' },
            high: { cls: 'priority-high', icon: 'text-primary', label: 'High' },
            normal: { cls: 'priority-normal', icon: 'text-success', label: 'Normal' },
            low: { cls: 'priority-low', icon: 'text-muted', label: 'Low' },
            clear: { cls: 'priority-clear', icon: 'text-secondary', label: 'Clear' },
        };
        const cfg = map[p] || { cls: 'priority-clear', icon: 'text-secondary', label: p || '-' };
        return `<span class="priority ${cfg.cls}"><i class="fas fa-flag ${cfg.icon} mr-2"></i>${this.escapeHtml(cfg.label)}</span>`;
    }

    showLoading() {
        if (!this.tableBody) return;
        this.tableBody.innerHTML = `
            <tr>
                <td colspan="6" class="text-center py-4">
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
                <td colspan="6" class="text-center py-4 text-danger">${this.escapeHtml(message)}</td>
            </tr>
        `;
    }

    showEmpty() {
        if (!this.tableBody) return;
        this.tableBody.innerHTML = `
            <tr>
                <td colspan="6" class="text-center py-4 text-muted">Tidak ada data</td>
            </tr>
        `;
    }

    async loadDetails() {
        if (typeof window.fetchWithAuth !== 'function') {
            this.showError('Script autentikasi belum dimuat.');
            return;
        }

        this.showLoading();
        const params = new URLSearchParams({
            date: this.date,
            id_user: this.pmId,
        });
        const url = `${this.apiUrl}?${params.toString()}`;

        try {
            const res = await window.fetchWithAuth(url, { method: 'GET' });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status !== 'success') {
                throw new Error(json.message || 'Gagal memuat detail kegiatan');
            }

            const data = json.data || {};
            if (this.subtitle && data.date_label) {
                this.subtitle.textContent = `Kegiatan tanggal ${data.date_label}`;
            }
            if (this.pmNameEl && data.pm) {
                this.pmNameEl.textContent = data.pm.name || '-';
            }

            const activities = data.activities || [];
            if (!activities.length) {
                this.showEmpty();
                return;
            }

            this.tableBody.innerHTML = activities.map((item, i) => `
                <tr>
                    <td class="text-center">${i + 1}</td>
                    <td class="text-center">${this.escapeHtml(item.date_label || data.date_label || '')}</td>
                    <td>${this.escapeHtml(item.description || item.name || '-')}</td>
                    <td class="text-center"><span class="status status-done">Tercatat</span></td>
                    <td class="text-center">${this.priorityHtml(item.priority)}</td>
                    <td class="text-center">-</td>
                </tr>
            `).join('');
        } catch (err) {
            console.error('Load daily activity details:', err);
            this.showError(err.message || 'Gagal memuat data');
        }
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
    new SupervisorDailyActivityDetails();
});
