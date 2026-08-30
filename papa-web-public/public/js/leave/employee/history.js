class EmployeeLeaveHistory {
    constructor() {
        this.baseUrl = '/api/leave-employee';
        this.tableBody = document.querySelector('.table.table-bordered tbody');
        if (!this.tableBody) return;
        this.init();
    }

    init() {
        this.loadHistory();
    }

    showLoading() {
        this.tableBody.innerHTML = `
            <tr class="text-center leave-data">
                <td colspan="5" class="py-4">
                    <div class="d-flex justify-content-center align-items-center">
                        <div class="spinner-border text-primary" role="status"></div>
                        <span class="ms-2">Memuat data cuti...</span>
                    </div>
                </td>
            </tr>
        `;
    }

    showError(message) {
        this.tableBody.innerHTML = `
            <tr class="text-center leave-data">
                <td colspan="5" class="py-4 text-danger">
                    ${message}
                </td>
            </tr>
        `;
    }

    formatStatusBadge(status) {
        const map = {
            approved: { text: 'Disetujui', class: 'badge-success' },
            rejected: { text: 'Ditolak', class: 'badge-danger' },
            pending: { text: 'Menunggu', class: 'badge-warning' },
        };
        const data = map[String(status || '').toLowerCase()] || { text: status || '-', class: 'badge-secondary' };
        return `<span class="badge badge-pill ${data.class} badge-custom">${data.text}</span>`;
    }

    formatDateRange(start, end) {
        if (!start || !end) return '-';
        return `${start} s.d ${end}`;
    }

    formatPejabatStatuses(item) {
        const rows = [
            { label: 'HRD', value: item.status_hrd },
            { label: 'Direktur', value: item.status_director },
        ];
        return `
            <table class="table table-bordered" style="margin:0;">
                <thead>
                    <tr>
                        <th class="text-center">Pejabat</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    ${rows
                        .map(
                            (row) => `
                        <tr>
                            <td style="width:50%">${row.label}</td>
                            <td class="text-center">
                                ${this.formatStatusBadge(row.value || 'pending')}
                            </td>
                        </tr>
                    `,
                        )
                        .join('')}
                </tbody>
            </table>
        `;
    }

    async loadHistory() {
        try {
            this.showLoading();
            const response = await window.fetchWithAuth(this.baseUrl, { method: 'GET' });
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            const result = await response.json();
            if (result.status !== 'success') {
                throw new Error(result.message || 'Gagal memuat data cuti');
            }
            const data = result.data || [];
            if (!data.length) {
                this.tableBody.innerHTML = `
                    <tr class="text-center leave-data">
                        <td colspan="5" class="py-4 text-muted">
                            Belum ada pengajuan cuti.
                        </td>
                    </tr>
                `;
                return;
            }

            this.tableBody.innerHTML = data
                .map((item, index) => {
                    const detailHtml = `
                        <div class="leave-detail">
                            <div class="leave-type">
                                <h4>${this.formatDateRange(item.start_of_leave, item.end_of_leave)}</h4>
                                <p>${item.leave_type || '-'}</p>
                            </div>
                            <div class="leave-description">
                                <h4>Alasan:</h4>
                                <p>${item.reason || '-'}</p>
                            </div>
                            <div class="leave-note">
                                <h4>Catatan Cuti:</h4>
                                <p>${item.notes || 'Tidak ada data'}</p>
                            </div>
                            <div class="leave-address">
                                <h4>Alamat Selama Cuti:</h4>
                                <p>${item.leave_address || '-'}</p>
                            </div>
                            <div class="leave-number">
                                <h4>No. Telepon</h4>
                                <p>${item.phone_number || '-'}</p>
                            </div>
                        </div>
                    `;

                    const statusTable = this.formatPejabatStatuses(item);

                    return `
                        <tr class="leave-data">
                            <td class="text-center">${index + 1}</td>
                            <td class="text-center">${item.employee_name || '-'}</td>
                            <td>${detailHtml}</td>
                            <td style="padding:0;">${statusTable}</td>
                            <td>
                                <div class="text-center">
                                    <a href="/karyawan/leave-details" class="overtime-action" style="text-decoration:none;">
                                        <button type="button" class="btn btn-primary">Rincian</button>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    `;
                })
                .join('');
        } catch (error) {
            console.error('Error loading employee leave history:', error);
            this.showError('Gagal memuat data cuti.');
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    new EmployeeLeaveHistory();
});
