@php
    $summaryId = $summaryId ?? 'presenceRecapSummaryWrap';
@endphp

<div id="presenceRecapTableWrap" class="card shadow-sm mt-3 presence-recap-table-wrap" style="display: none;">
    <div class="card-body">
        <div id="{{ $summaryId }}" class="mb-3"></div>
        <div class="table-responsive">
            <table class="table table-bordered mb-0">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Hari</th>
                        <th>Jam Masuk</th>
                        <th>Jam Pulang</th>
                        <th>Jumlah Jam</th>
                        <th>Kehadiran</th>
                    </tr>
                </thead>
                <tbody id="presenceRecapTableBody"></tbody>
            </table>
        </div>
    </div>
</div>
