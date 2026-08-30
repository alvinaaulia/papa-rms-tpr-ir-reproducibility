class PmLeaveApproval {
    constructor() {
        this.listUrl = '/api/pm/leaves/approval-list';
        this.tableBody = document.querySelector('.table.table-bordered tbody');
        if (!this.tableBody) return;
        this.init();
    }

    init() {
        this.loadList();
        this.tableBody.addEventListener('click', (e) => this.handleClick(e));
    }

    showLoading() {
        this.tableBody.innerHTML = `
            <tr class="text-center leave-data"><td colspan="5" class="py-4">
                <div class="d-flex justify-content-center align-items-center">
                    <div class="spinner-border text-primary" role="status"></div>
                    <span class="ms-2">Memuat data cuti karyawan...</span>
                </div>
            </td></tr>
        `;
    }

    showError(message) {
        this.tableBody.innerHTML = `<tr class="text-center leave-data"><td colspan="5" class="py-4 text-danger">${message}</td></tr>`;
    }

    formatStatusBadge(status) {
        const map = { approved: { text: 'Disetujui', class: 'badge-success' }, rejected: { text: 'Ditolak', class: 'badge-danger' }, pending: { text: 'Menunggu', class: 'badge-warning' } };
        const data = map[String(status || '').toLowerCase()] || { text: status || '-', class: 'badge-secondary' };
        return `<span class="badge badge-pill ${data.class} badge-custom">${data.text}</span>`;
    }

    formatPejabatStatuses(item) {
        const rows = [{ label: 'HRD', value: item.status_hrd }, { label: 'Direktur', value: item.status_director }];
        return `<table class="table table-bordered" style="margin:0;"><thead><tr><th class="text-center">Pejabat</th><th class="text-center">Status</th></tr></thead><tbody>${rows.map((r) => `<tr><td style="width:50%">${r.label}</td><td class="text-center">${this.formatStatusBadge(r.value || 'pending')}</td></tr>`).join('')}</tbody></table>`;
    }

    async loadList() {
        try {
            this.showLoading();
            const response = await window.fetchWithAuth(this.listUrl, { method: 'GET' });
            if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
            const result = await response.json();
            if (result.status !== 'success') throw new Error(result.message || 'Gagal memuat data');
            const data = result.data || [];
            if (!data.length) {
                this.tableBody.innerHTML = `<tr class="text-center leave-data"><td colspan="5" class="py-4 text-muted">Belum ada pengajuan cuti karyawan.</td></tr>`;
                return;
            }
            this.tableBody.innerHTML = data.map((item, index) => {
                const statusHrd = String(item.status_hrd || 'pending').toLowerCase();
                const detail = `<div class="leave-detail"><div class="leave-type"><h4>${item.start_of_leave || '-'} s.d ${item.end_of_leave || '-'}</h4><p>${item.leave_type || '-'}</p></div><div class="leave-description"><h4>Alasan:</h4><p>${item.reason || '-'}</p></div><div class="leave-note"><h4>Catatan Cuti:</h4><p>${item.notes || 'Tidak ada data'}</p></div><div class="leave-address"><h4>Alamat Selama Cuti:</h4><p>${item.leave_address || '-'}</p></div><div class="leave-number"><h4>No. Telepon</h4><p>${item.phone_number || '-'}</p></div></div>`;
                const actions = statusHrd === 'pending'
                    ? `<div class="text-center overtime-action"><button type="button" class="btn btn-success btn-pm-approve" data-id="${item.id}">Setujui</button> <button type="button" class="btn btn-danger btn-pm-reject" data-id="${item.id}">Tolak</button></div>`
                    : `<div class="text-center"><a href="/pm/approval-details"><button type="button" class="btn btn-primary">Rincian</button></a></div>`;
                return `<tr class="leave-data" data-id="${item.id}"><td class="text-center">${index + 1}</td><td class="text-center">${item.employee_name || '-'}</td><td>${detail}</td><td style="padding:0;">${this.formatPejabatStatuses(item)}</td><td>${actions}</td></tr>`;
            }).join('');
        } catch (error) {
            console.error('Error loading PM leave approval list:', error);
            this.showError('Gagal memuat data cuti karyawan.');
        }
    }

    handleClick(e) {
        const approveBtn = e.target.closest('.btn-pm-approve');
        const rejectBtn = e.target.closest('.btn-pm-reject');
        if (approveBtn && confirm('Apakah Anda yakin ingin menyetujui pengajuan cuti ini?')) {
            this.doAction(approveBtn.dataset.id, 'approve');
        } else if (rejectBtn && confirm('Apakah Anda yakin ingin menolak pengajuan cuti ini?')) {
            this.doAction(rejectBtn.dataset.id, 'reject');
        }
    }

    async doAction(id, action) {
        const url = `/api/pm/leaves/${id}/${action}`;
        try {
            const response = await window.fetchWithAuth(url, { method: 'POST' });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || data.status !== 'success') {
                alert(data.message || 'Gagal memproses.');
                return;
            }
            this.loadList();
        } catch (err) {
            console.error('Error:', err);
            alert('Terjadi kesalahan.');
        }
    }
}

document.addEventListener('DOMContentLoaded', () => new PmLeaveApproval());
