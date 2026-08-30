class EmployeeDetail {

    constructor() {

        this.employeeId = this.getEmployeeIdFromUrl();

        this.baseUrl = '/api/data-master/users/show-users';

        this.init();
    }

    init() {

        if (this.employeeId) {
            this.loadEmployeeDetail();
        } else {
            this.showError('ID karyawan tidak ditemukan');
        }
    }

    getEmployeeIdFromUrl() {

        const pathArray = window.location.pathname.split('/');

        return pathArray[pathArray.length - 1];
    }

    async loadEmployeeDetail() {

        try {

            this.showLoading();

            const url = `${this.baseUrl}/${this.employeeId}`;

            const response = await window.fetchWithAuth(url, {
                method: 'GET'
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const result = await response.json();

            console.log(result);

            if (result.status === 'success') {

                this.renderEmployeeData(result.data);

            } else {

                throw new Error(result.message || 'Gagal memuat data');
            }

        } catch (error) {

            console.error(error);

            this.showError(error.message);

        } finally {

            this.hideLoading();
        }
    }

    renderEmployeeData(employee) {

        const profile = employee.profiles || {};

        // DATA KARYAWAN
        this.setValue('#nip', profile.nip || '-');

        this.setValue('#employee_name', employee.name || '-');

        this.setValue('#employee_email', employee.email || '-');

        this.setValue(
            '#employee_type',
            this.getEmployeeType(employee.role)
        );

        // FORM DATA
        this.setValue(
            '#gender',
            profile.gender
                ? this.capitalize(profile.gender)
                : '-'
        );

        this.setValue('#birth_place', profile.birth_place || '-');

        this.setValue('#birth_date', profile.birth_date || '');

        this.setValue('#nik', profile.nik || '-');

        this.setValue('#address', profile.address || '-');

        this.setValue('#district', profile.district || '-');

        this.setValue('#regency', profile.regency || '-');

        this.setValue('#province', profile.province || '-');

        this.setValue('#phone', profile.phone || '-');

        // PENDIDIKAN
        this.setValue('#major', profile.major || '-');

        this.setValue('#institution', profile.institution || '-');

        this.setValue('#graduation_year', profile.graduation_year || '-');

        // PENGALAMAN
        this.setValue(
            '#experience_field',
            profile.experience_field || '-'
        );

        this.setValue(
            '#company_name',
            profile.company_name || '-'
        );

        this.setValue(
            '#experience_start_date',
            profile.experience_start_date || ''
        );

        this.setValue(
            '#experience_end_date',
            profile.experience_end_date || ''
        );

        this.updatePageTitle(employee.name);
    }

    setValue(selector, value) {

        const element = document.querySelector(selector);

        if (element) {
            element.value = value ?? '-';
        }
    }

    getEmployeeType(role) {

        const roles = {
            'karyawan': 'Karyawan',
            'pm': 'Project Manager',
            'hrd': 'HRD',
            'direktur': 'Direktur'
        };

        return roles[role] || role || '-';
    }

    capitalize(text) {

        if (!text) return '-';

        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    updatePageTitle(name) {

        if (!name) return;

        document.title = `Rincian ${name}`;
    }

    showLoading() {

        const form = document.querySelector('form');

        if (!form) return;

        const overlay = document.createElement('div');

        overlay.className = 'loading-overlay';

        overlay.innerHTML = `
            <div class="d-flex justify-content-center align-items-center"
                 style="height:200px;">

                <div class="spinner-border text-primary"></div>

                <span class="ms-2">
                    Memuat data...
                </span>

            </div>
        `;

        form.appendChild(overlay);
    }

    hideLoading() {

        const overlay = document.querySelector('.loading-overlay');

        if (overlay) {
            overlay.remove();
        }
    }

    showError(message) {

        const alert = document.createElement('div');

        alert.className =
            'alert alert-danger alert-dismissible fade show';

        alert.innerHTML = `
            ${message}

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>
        `;

        const body = document.querySelector('.section-body');

        if (body) {
            body.prepend(alert);
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {

    window.employeeDetail = new EmployeeDetail();

});
