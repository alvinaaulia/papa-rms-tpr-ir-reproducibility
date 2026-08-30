class PmLeaveHistory {
    constructor() {
        this.baseUrl = '/api/pm/leaves';
        this.tableBody = document.querySelector('.table.table-bordered tbody');
        if (!this.tableBody) return;
        this.init();
    }

    init() {
        this.loadHistory();
    }

    showLoading() {
        this.tableBody.innerHTML = '<tr class="text-center leave-data"><td colspan="5" class="py-4"><div class="d-flex justify-content-center align-items-center"><div class="spinner-border text-primary" role="status"></div><span class="ms-2">Memuat data cuti...</span></div></td></tr>';
    }

    showError(message) {
        this.tableBody.innerHTML = '<tr class="text-center leave-data"><td colspan="5" class="py-4 text-danger">' + message + '</td></tr>';
    }

    formatStatusBadge(status) {
        const map = { approved: { text: 'Disetujui', class: 'badge-success' }, rejected: { text: 'Ditolak', class: 'badge-danger' }, pending: { text: 'Menunggu', class: 'badge-warning' } };
        const data = map[String(status || '').toLowerCase()] || { text: status || '-', class: 'badge-secondary' };
        return '<span class="badge badge-pill ' + data.class + ' badge-custom">' + data.text + '</span>';
    }

    formatPejabatStatuses(item) {
        const rows = [{ label: 'HRD', value: item.status_hrd }, { label: 'Direktur', value: item.status_director }];
        var html = '<table class="table table-bordered" style="margin:0;"><thead><tr><th class="text-center">Pejabat</th><th class="text-center">Status</th></tr></thead><tbody>';
        rows.forEach(function(r) { html += '<tr><td style="width:50%">' + r.label + '</td><td class="text-center">' + this.formatStatusBadge(r.value || 'pending') + '</td></tr>'; }.bind(this));
        return html + '</tbody></table>';
    }

    async loadHistory() {
        try {
            this.showLoading();
            const response = await window.fetchWithAuth(this.baseUrl, { method: 'GET' });
            if (!response.ok) throw new Error('HTTP error! status: ' + response.status);
            const result = await response.json();
            if (result.status !== 'success') throw new Error(result.message || 'Gagal memuat data cuti');
            const data = result.data || [];
            if (!data.length) {
                this.tableBody.innerHTML = '<tr class="text-center leave-data"><td colspan="5" class="py-4 text-muted">Belum ada pengajuan cuti.</td></tr>';
                return;
            }
            var html = '';
            data.forEach(function(item, index) {
                var detail = '<div class="leave-detail"><div class="leave-type"><h4>' + (item.start_of_leave || '-') + ' s.d ' + (item.end_of_leave || '-') + '</h4><p>' + (item.leave_type || '-') + '</p></div><div class="leave-description"><h4>Alasan:</h4><p>' + (item.reason || '-') + '</p></div><div class="leave-note"><h4>Catatan Cuti:</h4><p>' + (item.notes || 'Tidak ada data') + '</p></div><div class="leave-address"><h4>Alamat Selama Cuti:</h4><p>' + (item.leave_address || '-') + '</p></div><div class="leave-number"><h4>No. Telepon</h4><p>' + (item.phone_number || '-') + '</p></div></div>';
                html += '<tr class="leave-data"><td class="text-center">' + (index + 1) + '</td><td class="text-center">' + (item.employee_name || '-') + '</td><td>' + detail + '</td><td style="padding:0;">' + this.formatPejabatStatuses(item) + '</td><td><div class="text-center"><a href="/pm/leave-details"><button type="button" class="btn btn-primary">Rincian</button></a></div></td></tr>';
            }, this);
            this.tableBody.innerHTML = html;
        } catch (error) {
            console.error('Error loading PM leave history:', error);
            this.showError('Gagal memuat data cuti.');
        }
    }
}

document.addEventListener('DOMContentLoaded', function() { new PmLeaveHistory(); });
