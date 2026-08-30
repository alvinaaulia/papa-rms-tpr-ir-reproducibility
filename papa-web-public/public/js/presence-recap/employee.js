/**
 * Presence Recap - Karyawan & PM
 * Mengambil rekap absensi user yang login (karyawan/pm)
 * API: GET /api/presence-recap/employee?bulan=1-12&tahun=YYYY
 */
(function () {
    "use strict";

    function PresenceRecapEmployee() {
        this.baseUrl = '/api/presence-recap/employee';
        this.pdfUrl = document.querySelector('[data-presence-recap-pdf-url]')
            ? document.querySelector('[data-presence-recap-pdf-url]').getAttribute('data-presence-recap-pdf-url')
            : null;
        this.tableBody = document.getElementById('presenceRecapTableBody');
        this.tableWrap = document.getElementById('presenceRecapTableWrap');
        this.summaryEl = document.getElementById('presenceRecapSummary');
        this.form = document.getElementById('presenceRecapForm');
        this.btnTampilkan = document.getElementById('btnTampilkanRecap');
        this.btnCetak = document.getElementById('btnCetakRecap');
        this.currentData = null;
        this.init();
    }

    PresenceRecapEmployee.prototype.init = function () {
        var self = this;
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
    };

    PresenceRecapEmployee.prototype.getParams = function () {
        var bulanEl = document.getElementById('recapBulan');
        var tahunEl = document.getElementById('recapTahun');
        var bulan = bulanEl ? bulanEl.value : '';
        var tahun = tahunEl ? tahunEl.value : new Date().getFullYear();
        return { bulan: bulan ? parseInt(bulan, 10) : null, tahun: parseInt(tahun, 10) || new Date().getFullYear() };
    };

    PresenceRecapEmployee.prototype.loadRecap = function () {
        var params = this.getParams();
        if (!params.bulan) {
            this.showAlert('Pilih bulan terlebih dahulu.', 'warning');
            return;
        }

        var query = new URLSearchParams({ bulan: params.bulan, tahun: params.tahun });
        var url = this.baseUrl + '?' + query.toString();
        var self = this;

        this.setLoading(true);
        window.fetchWithAuth(url, { method: 'GET' })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                self.setLoading(false);
                if (data.status === 'success') {
                    self.currentData = data.data;
                    self.render(data.data);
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

    PresenceRecapEmployee.prototype.render = function (data) {
        if (!this.tableWrap || !this.tableBody) return;

        this.tableWrap.style.display = 'block';

        // Summary
        if (this.summaryEl && data.summary) {
            var s = data.summary;
            this.summaryEl.innerHTML = '<div class="presence-recap-summary-box">' +
                '<strong>Ringkasan:</strong> Total hari tercatat: ' + s.total_days_recorded +
                ' | Hadir: ' + s.days_present +
                ' | Lengkap (masuk & pulang): ' + s.days_complete +
                ' | Total jam: ' + (s.total_hours_minutes || '-') +
                '</div>';
        }

        // Table
        var records = data.records || [];
        if (!records.length) {
            this.tableBody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Tidak ada data absensi untuk periode ini.</td></tr>';
            return;
        }

        this.tableBody.innerHTML = records.map(function (r) {
            return '<tr>' +
                '<td class="text-center align-middle">' + (r.date || '-') + '</td>' +
                '<td class="text-center align-middle">' + (r.day_name || '-') + '</td>' +
                '<td class="text-center align-middle">' + (r.check_in || '-') + '</td>' +
                '<td class="text-center align-middle">' + (r.check_out || '-') + '</td>' +
                '<td class="text-center align-middle">' + (r.total_hours || '-') + '</td>' +
                '<td class="text-center align-middle">' + (r.status || '-') + '</td>' +
                '</tr>';
        }).join('');
    };

    PresenceRecapEmployee.prototype.printRecap = function () {
        var params = this.getParams();
        if (!params.bulan) {
            this.showAlert('Pilih bulan terlebih dahulu.', 'warning');
            return;
        }

        if (this.pdfUrl) {
            var query = new URLSearchParams({ bulan: params.bulan, tahun: params.tahun });
            window.open(this.pdfUrl + '?' + query.toString(), '_blank');
            return;
        }

        if (!this.currentData) {
            this.showAlert('Tampilkan data terlebih dahulu.', 'warning');
            return;
        }
        window.print();
    };

    PresenceRecapEmployee.prototype.setPrintEnabled = function (enabled) {
        if (typeof window.setPresenceRecapPrintEnabled === 'function') {
            window.setPresenceRecapPrintEnabled(this.btnCetak, enabled);
        } else if (this.btnCetak) {
            this.btnCetak.disabled = !enabled;
        }
    };

    PresenceRecapEmployee.prototype.setLoading = function (loading) {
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

    PresenceRecapEmployee.prototype.showAlert = function (message, type) {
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
            window.presenceRecapEmployee = new PresenceRecapEmployee();
        }
    });
})();
