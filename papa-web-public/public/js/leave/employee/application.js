class EmployeeLeaveApplication {
    constructor() {
        this.submitButton = document.querySelector('.leave-button .btn-danger');
        this.form = document.querySelector('form');
        if (!this.submitButton || !this.form) {
            return;
        }
        this.init();
    }

    init() {
        this.submitButton.addEventListener('click', (e) => {
            e.preventDefault();
            this.submit();
        });
    }

    getSelectedLeaveType() {
        const radios = this.form.querySelectorAll('input[name="inlineRadioOptions"]');
        let value = null;
        radios.forEach((r) => {
            if (r.checked) value = r.id;
        });
        const map = {
            inlineRadio1: 'Cuti Tahunan',
            inlineRadio2: 'Cuti Sakit',
            inlineRadio3: 'Cuti Izin Keperluan Khusus',
            inlineRadio4: 'Cuti Tanpa Dibayar',
            inlineRadio5: 'Cuti Bersalin / Mendampingi Persalinan',
        };
        return map[value] || null;
    }

    setLoading(isLoading) {
        if (isLoading) {
            this.submitButton.disabled = true;
            this.submitButton.textContent = 'Mengirim...';
        } else {
            this.submitButton.disabled = false;
            this.submitButton.textContent = 'Ajukan Cuti';
        }
    }

    showAlert(message, type = 'danger') {
        const existing = document.querySelector('.alert-leave-app');
        if (existing && existing.parentNode) existing.parentNode.removeChild(existing);

        const alert = document.createElement('div');
        alert.className = `alert alert-${type} alert-leave-app`;
        alert.textContent = message;

        const sectionBody = document.querySelector('.section-body');
        if (sectionBody) {
            sectionBody.insertBefore(alert, sectionBody.firstChild);
        }
    }

    async submit() {
        const leaveType = this.getSelectedLeaveType();
        const reason = this.form.querySelector('textarea[name="alasan"]')?.value || '';
        const notes = this.form.querySelector('textarea[name="catatan"]')?.value || '';
        const leaveAddress = this.form.querySelector('textarea[name="alamat_cuti"]')?.value || '';
        const phoneNumber = this.form.querySelector('input[type="telp"]')?.value || '';
        const startDate = document.getElementById('startDate')?.value || '';
        const endDate = document.getElementById('endDate')?.value || '';

        if (!leaveType || !startDate || !endDate) {
            this.showAlert('Jenis cuti dan tanggal wajib diisi.', 'danger');
            return;
        }

        this.setLoading(true);
        try {
            const response = await window.fetchWithAuth('/api/leave-employee', {
                method: 'POST',
                body: JSON.stringify({
                    leave_type: leaveType,
                    reason: reason,
                    start_of_leave: startDate,
                    end_of_leave: endDate,
                    notes: notes,
                    leave_address: leaveAddress,
                    phone_number: phoneNumber,
                }),
            });

            const data = await response.json().catch(() => ({}));
            if (!response.ok || data.status !== 'success') {
                const msg = data.message || 'Gagal mengajukan cuti.';
                this.showAlert(msg, 'danger');
                return;
            }

            this.showAlert('Pengajuan cuti berhasil dikirim.', 'success');
            setTimeout(() => {
                window.location.href = '/karyawan/leave-histories';
            }, 800);
        } catch (err) {
            console.error('Error submit leave employee:', err);
            this.showAlert('Terjadi kesalahan saat mengajukan cuti.', 'danger');
        } finally {
            this.setLoading(false);
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    new EmployeeLeaveApplication();
});

