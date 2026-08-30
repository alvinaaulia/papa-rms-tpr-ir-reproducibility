/**
 * Presence Recap - Direktur
 * Rekap absensi semua karyawan
 * API: GET /api/presence-recap/director?bulan=1-12&tahun=YYYY&id_user=UUID
 */
(function () {
    "use strict";

    function PresenceRecapDirector() {
        this.baseUrl = '/api/presence-recap/director';
        this.employeesUrl = '/api/presence-recap/employees';
        this.pdfUrl = '/director/presence-recap-pdf';
        this.tableWrap = document.getElementById('presenceRecapTableWrap');
        this.tableBody = document.getElementById('presenceRecapTableBody');
        this.summaryWrap = document.getElementById('presenceRecapSummaryWrap');
        this.form = document.getElementById('presenceRecapForm');
        this.btnTampilkan = document.getElementById('btnTampilkanRecap');
        this.btnCetak = document.getElementById('btnCetakRecap');
        this.filterEmployee = document.getElementById('recapFilterEmployee');
        this.currentData = null;
        this.init();
    }

    PresenceRecapDirector.prototype.init = function () {
        var self = this;
        this.initFilterSelect();
        this.loadEmployeeOptions();

        if (this.form) {
            this.form.addEventListener('submit', function (e) {
                e.preventDefault();
                self.loadRecap();
            });
        }
        if (this.btnCetak) {
            this.btnCetak.addEventListener('click', function () {
                self.printRecap();
            });
        }
        if (this.filterEmployee) {
            $(this.filterEmployee).on('change select2:select select2:clear', function () {
                self.renderFiltered();
            });
        }
    };

    PresenceRecapDirector.prototype.initFilterSelect = function () {
        if (typeof window.initPresenceRecapEmployeeSelect === 'function') {
            window.initPresenceRecapEmployeeSelect(this.filterEmployee);
        }
    };

    PresenceRecapDirector.prototype.setPrintEnabled = function (enabled) {
        if (typeof window.setPresenceRecapPrintEnabled === 'function') {
            window.setPresenceRecapPrintEnabled(this.btnCetak, enabled);
        } else if (this.btnCetak) {
            this.btnCetak.disabled = !enabled;
        }
    };

    PresenceRecapDirector.prototype.loadEmployeeOptions = function () {
        var self = this;
        window.fetchWithAuth(this.employeesUrl, { method: 'GET' })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.status === 'success') {
                    var mapped = (data.data || []).map(function (u) {
                        return { employee: { id: u.id, name: u.name } };
                    });
                    self.populateFilterSelect(mapped);
                }
            })
            .catch(function () {
                // Abaikan; dropdown tetap bisa diisi setelah data rekap dimuat.
            });
    };

    PresenceRecapDirector.prototype.getParams = function () {
        var bulanEl = document.getElementById('recapBulan');
        var tahunEl = document.getElementById('recapTahun');
        var bulan = bulanEl ? bulanEl.value : '';
        var tahun = tahunEl ? tahunEl.value : new Date().getFullYear();
        var idUser = this.filterEmployee ? this.filterEmployee.value : '';
        return {
            bulan: bulan ? parseInt(bulan, 10) : null,
            tahun: parseInt(tahun, 10) || new Date().getFullYear(),
            id_user: idUser || ''
        };
    };

    PresenceRecapDirector.prototype.loadRecap = function () {
        var params = this.getParams();
        if (!params.bulan) {
            this.showAlert('Pilih bulan terlebih dahulu.', 'warning');
            return;
        }

        var query = new URLSearchParams({ bulan: params.bulan, tahun: params.tahun });
        if (params.id_user) {
            query.append('id_user', params.id_user);
        }
        var url = this.baseUrl + '?' + query.toString();
        var self = this;

        this.setLoading(true);
        window.fetchWithAuth(url, { method: 'GET' })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                self.setLoading(false);
                if (data.status === 'success') {
                    self.currentData = data.data;
                    self.renderFiltered();
                    self.setPrintEnabled(true);
                } else {
                    self.showAlert(data.message || 'Gagal memuat rekap absensi', 'danger');
                }
            })
            .catch(function (err) {
                self.setLoading(false);
                self.showAlert('Gagal memuat rekap absensi: ' + (err.message || 'Error'), 'danger');
            });
    };

    PresenceRecapDirector.prototype.populateFilterSelect = function (employees) {
        var sel = this.filterEmployee;
        if (!sel) return;

        var selected = sel.value;
        if (typeof window.destroyPresenceRecapSelect2 === 'function') {
            window.destroyPresenceRecapSelect2(sel);
        }

        sel.innerHTML = '<option value="">Semua Karyawan</option>';
        (employees || []).forEach(function (e) {
            var emp = e.employee || e;
            var opt = document.createElement('option');
            opt.value = emp.id || '';
            opt.textContent = emp.name || '-';
            sel.appendChild(opt);
        });

        if (selected) {
            sel.value = selected;
        }

        this.initFilterSelect();
    };

    PresenceRecapDirector.prototype.getFilteredEmployees = function () {
        if (!this.currentData || !this.currentData.employees) return [];
        var selected = this.filterEmployee ? this.filterEmployee.value : '';
        var emps = this.currentData.employees;
        if (!selected) return emps;
        return emps.filter(function (e) {
            var id = (e.employee && e.employee.id) ? e.employee.id : '';
            return id === selected;
        });
    };

    PresenceRecapDirector.prototype.renderFiltered = function () {
        var filtered = this.getFilteredEmployees();
        if (!this.tableWrap || !this.tableBody) return;

        this.tableWrap.style.display = 'block';

        if (!filtered.length) {
            this.tableBody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Tidak ada data absensi untuk periode ini.</td></tr>';
            if (this.summaryWrap) this.summaryWrap.innerHTML = '';
            return;
        }

        var period = this.currentData.period || {};
        var rows = [];
        filtered.forEach(function (empData) {
            var emp = empData.employee || {};
            var records = empData.records || [];
            var summary = empData.summary || {};
            rows.push('<tr class="table-secondary"><td colspan="6"><strong>' + (emp.name || '-') + '</strong> — Ringkasan: Total hari ' + summary.total_days_recorded + ' | Hadir: ' + summary.days_present + ' | Lengkap: ' + summary.days_complete + ' | Jam: ' + (summary.total_hours_minutes || '-') + '</td></tr>');
            records.forEach(function (r) {
                rows.push('<tr>' +
                    '<td class="text-center align-middle">' + (r.date || '-') + '</td>' +
                    '<td class="text-center align-middle">' + (r.day_name || '-') + '</td>' +
                    '<td class="text-center align-middle">' + (r.check_in || '-') + '</td>' +
                    '<td class="text-center align-middle">' + (r.check_out || '-') + '</td>' +
                    '<td class="text-center align-middle">' + (r.total_hours || '-') + '</td>' +
                    '<td class="text-center align-middle">' + (r.status || '-') + '</td>' +
                    '</tr>');
            });
        });

        this.tableBody.innerHTML = rows.join('');

        if (this.summaryWrap) {
            this.summaryWrap.innerHTML = '<div class="presence-recap-summary-box mb-3"><strong>Periode:</strong> ' + (period.start_date || '-') + ' s.d ' + (period.end_date || '-') + '</div>';
        }
    };

    PresenceRecapDirector.prototype.printRecap = function () {
        var params = this.getParams();
        if (!params.bulan) {
            this.showAlert('Pilih bulan terlebih dahulu.', 'warning');
            return;
        }

        var query = new URLSearchParams({ bulan: params.bulan, tahun: params.tahun });
        if (params.id_user) {
            query.append('id_user', params.id_user);
        }

        var url = this.pdfUrl + '?' + query.toString();
        window.open(url, '_blank');
    };

    PresenceRecapDirector.prototype.setLoading = function (loading) {
        if (typeof window.setPresenceRecapBtnLoading === 'function') {
            window.setPresenceRecapBtnLoading(this.btnTampilkan, loading, 'Tampilkan Data');
        } else if (this.btnTampilkan) {
            this.btnTampilkan.disabled = loading;
        }
        if (loading && this.tableBody) {
            this.tableBody.innerHTML = '<tr><td colspan="6" class="text-center py-4"><div class="spinner-border text-primary"></div><span class="ms-2">Memuat data...</span></td></tr>';
            if (this.tableWrap) this.tableWrap.style.display = 'block';
        }
    };

    PresenceRecapDirector.prototype.showAlert = function (message, type) {
        var existing = document.querySelectorAll('.presence-recap-alert');
        existing.forEach(function (el) { el.remove(); });
        var div = document.createElement('div');
        div.className = 'alert alert-' + (type || 'info') + ' presence-recap-alert alert-dismissible fade show';
        div.innerHTML = message + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
        var card = document.querySelector('.presence-recap-filter-card .card-body') ||
            document.querySelector('.section-body');
        if (card) card.insertBefore(div, card.firstChild);
        setTimeout(function () { if (div.parentNode) div.remove(); }, 5000);
    };

    document.addEventListener('DOMContentLoaded', function () {
        if (document.getElementById('presenceRecapForm') || document.getElementById('presenceRecapTableWrap')) {
            window.presenceRecapDirector = new PresenceRecapDirector();
        }
    });
})();
