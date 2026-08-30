<script>
    document.addEventListener('DOMContentLoaded', function() {
        function escapeHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function getTextById(id, fallback = '-') {
            const element = document.getElementById(id);
            if (!element) {
                return fallback;
            }

            const value = String(element.textContent || element.value || '').trim();
            return value !== '' ? value : fallback;
        }

        function collectLeaveData() {
            const printedAt = new Date().toLocaleString('id-ID', {
                day: '2-digit',
                month: 'long',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });

            return {
                employeeName: getTextById('leavePmEmployeeName'),
                employeePosition: getTextById('leavePmEmployeePosition'),
                employeeWorkUnit: getTextById('leavePmEmployeeWorkUnit'),
                leaveType: getTextById('leavePmType'),
                leavePeriod: getTextById('leavePmPeriod'),
                leaveDuration: getTextById('leavePmDuration'),
                leaveReason: getTextById('leavePmReason'),
                leaveNotes: getTextById('leavePmNotes'),
                leaveAddress: getTextById('leavePmAddress'),
                leavePhone: getTextById('leavePmPhone'),
                hrdStatus: getTextById('leavePmHrdStatus'),
                directorStatus: getTextById('leavePmDirectorStatus'),
                currentStage: getTextById('leavePmCurrentStage'),
                finalStatus: getTextById('leavePmDisplayStatus'),
                printedAt,
            };
        }

        function normalizeStatusText(value) {
            return String(value ?? '').trim().toLowerCase();
        }

        function isApprovedText(value) {
            const normalized = normalizeStatusText(value);
            return normalized.includes('disetujui') || normalized.includes('approved');
        }

        function canPrintByApproval() {
            const detailPage = document.getElementById('leaveDetailPmPage');
            const datasetFlag = detailPage?.dataset?.leaveCanPrint;

            if (datasetFlag === '1') {
                return true;
            }
            if (datasetFlag === '0') {
                return false;
            }

            return [
                getTextById('leavePmHrdStatus', ''),
                getTextById('leavePmDirectorStatus', ''),
            ].every(isApprovedText);
        }

        function buildPrintHtml(data) {
            return `<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Formulir Pengajuan Cuti</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            color: #111827;
            margin: 0;
            padding: 20px;
            font-size: 12px;
            line-height: 1.4;
        }
        .wrapper {
            max-width: 900px;
            margin: 0 auto;
        }
        .title {
            text-align: center;
            margin-bottom: 16px;
        }
        .title h2 {
            margin: 0;
            font-size: 18px;
            letter-spacing: 0.3px;
        }
        .title p {
            margin: 4px 0 0;
            color: #475569;
            font-size: 11px;
        }
        .section-title {
            margin: 16px 0 6px;
            font-weight: 700;
            font-size: 12px;
            color: #1f2937;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 8px;
        }
        th, td {
            border: 1px solid #000;
            padding: 8px;
            vertical-align: top;
            word-break: break-word;
        }
        th {
            background: #f3f4f6;
            text-align: left;
        }
        .label-col {
            width: 28%;
            font-weight: 700;
            background: #f9fafb;
        }
        .status-cell {
            text-transform: capitalize;
            font-weight: 700;
        }
        .signature-table th,
        .signature-table td {
            text-align: center;
        }
        .signature-status {
            font-weight: 700;
            text-transform: capitalize;
        }
        .signature-box {
            height: 120px;
            padding: 6px;
        }
        .signature-box img {
            width: 76px;
            height: 76px;
            object-fit: contain;
            display: block;
            margin: 0 auto;
        }
        .signature-note {
            margin-top: 4px;
            font-size: 10px;
            color: #475569;
        }
        .footer-note {
            margin-top: 10px;
            font-size: 11px;
            color: #475569;
            text-align: right;
        }
    </style>
</head>
<body onload="window.print()">
    <div class="wrapper">
        <div class="title">
            <h2>FORMULIR PENGAJUAN CUTI</h2>
            <p>Dicetak otomatis dari sistem PAPA</p>
        </div>

        <div class="section-title">I. Data Pegawai</div>
        <table>
            <tbody>
                <tr>
                    <td class="label-col">Nama Karyawan</td>
                    <td>${escapeHtml(data.employeeName)}</td>
                </tr>
                <tr>
                    <td class="label-col">Jabatan</td>
                    <td>${escapeHtml(data.employeePosition)}</td>
                </tr>
                <tr>
                    <td class="label-col">Unit Kerja</td>
                    <td>${escapeHtml(data.employeeWorkUnit)}</td>
                </tr>
            </tbody>
        </table>

        <div class="section-title">II. Rincian Pengajuan Cuti</div>
        <table>
            <tbody>
                <tr>
                    <td class="label-col">Jenis Cuti</td>
                    <td>${escapeHtml(data.leaveType)}</td>
                </tr>
                <tr>
                    <td class="label-col">Periode Cuti</td>
                    <td>${escapeHtml(data.leavePeriod)}</td>
                </tr>
                <tr>
                    <td class="label-col">Durasi</td>
                    <td>${escapeHtml(data.leaveDuration)}</td>
                </tr>
                <tr>
                    <td class="label-col">Alasan</td>
                    <td>${escapeHtml(data.leaveReason)}</td>
                </tr>
                <tr>
                    <td class="label-col">Catatan</td>
                    <td>${escapeHtml(data.leaveNotes)}</td>
                </tr>
                <tr>
                    <td class="label-col">Alamat Selama Cuti</td>
                    <td>${escapeHtml(data.leaveAddress)}</td>
                </tr>
                <tr>
                    <td class="label-col">No. Telepon</td>
                    <td>${escapeHtml(data.leavePhone)}</td>
                </tr>
            </tbody>
        </table>

        <div class="section-title">III. Status Persetujuan</div>
        <table>
            <thead>
                <tr>
                    <th>Pejabat</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>HRD</td>
                    <td class="status-cell">${escapeHtml(data.hrdStatus)}</td>
                </tr>
                <tr>
                    <td>Direktur</td>
                    <td class="status-cell">${escapeHtml(data.directorStatus)}</td>
                </tr>
                <tr>
                    <td>Tahap Saat Ini</td>
                    <td class="status-cell">${escapeHtml(data.currentStage)}</td>
                </tr>
                <tr>
                    <td>Status Akhir</td>
                    <td class="status-cell">${escapeHtml(data.finalStatus)}</td>
                </tr>
            </tbody>
        </table>

        <div class="section-title">IV. TTD Digital Petinggi</div>
        <table class="signature-table">
            <thead>
                <tr>
                    <th>HRD</th>
                    <th>Direktur</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="signature-status">${escapeHtml(data.hrdStatus)}</td>
                    <td class="signature-status">${escapeHtml(data.directorStatus)}</td>
                </tr>
                <tr>
                    <td class="signature-box">
                        <img src="{{ asset('images/ttd.png') }}" alt="TTD Digital HRD">
                        <div class="signature-note">Tanda tangan elektronik</div>
                    </td>
                    <td class="signature-box">
                        <img src="{{ asset('images/ttd.png') }}" alt="TTD Digital Direktur">
                        <div class="signature-note">Tanda tangan elektronik</div>
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="footer-note">Dicetak pada: ${escapeHtml(data.printedAt)}</div>
    </div>
</body>
</html>`;
        }

        document.querySelectorAll('.btn-pdf-leave').forEach(function(button) {
            button.addEventListener('click', function() {
                if (!canPrintByApproval()) {
                    alert('Formulir cuti hanya dapat dicetak setelah approval HRD dan Direktur disetujui.');
                    return;
                }

                const data = collectLeaveData();
                const printWindow = window.open('', '_blank');

                if (!printWindow) {
                    alert('Pop-up diblokir browser. Izinkan pop-up untuk mencetak formulir.');
                    return;
                }

                printWindow.document.open();
                printWindow.document.write(buildPrintHtml(data));
                printWindow.document.close();
            });
        });
    });
</script>
