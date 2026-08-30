<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Payroll Business Timezone
    |--------------------------------------------------------------------------
    |
    | Timezone ini dipakai untuk evaluasi tanggal efektif rate/rule (validasi
    | dependency dan eksekusi) ketika tidak ada effective date eksplisit.
    | Set APP_BUSINESS_TIMEZONE di .env jika berbeda.
    |
    */
    'business_timezone' => env('APP_BUSINESS_TIMEZONE', env('APP_TIMEZONE', 'Asia/Bangkok')),

    /*
    |--------------------------------------------------------------------------
    | Payroll Work Start Time
    |--------------------------------------------------------------------------
    |
    | Jam mulai kerja yang dipakai untuk menghitung keterlambatan pada payroll.
    | Ubah PAYROLL_WORK_START di .env jika aturan jam kerja perusahaan berubah.
    | Format yang disarankan: HH:MM. Nilai ini wajib diisi di .env agar
    | perhitungan keterlambatan tidak memakai jam kerja hardcoded.
    |
    */
    'work_start' => env('PAYROLL_WORK_START', env('WORK_START')),

    /*
    | Jam pulang kerja yang dipakai bersama work_start untuk menghitung durasi
    | kerja normal. Nilai ini wajib diisi di database atau .env.
    */
    'work_end' => env('PAYROLL_WORK_END', env('WORK_END')),
];
