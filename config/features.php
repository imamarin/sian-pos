<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Feature Flags
    |--------------------------------------------------------------------------
    | Set FEATURE_GRILL_RENTAL=true di .env untuk menampilkan kembali seluruh
    | menu & informasi laporan Penyewaan Alat Grill.
    */
    'grill_rental' => (bool) env('FEATURE_GRILL_RENTAL', false),
];
