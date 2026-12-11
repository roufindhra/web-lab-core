<?php

return [

    /*
    |--------------------------------------------------------------------------
    | NIP Dosen Tersembunyi
    |--------------------------------------------------------------------------
    |
    | Akun dosen dengan NIP ini tidak ditampilkan di daftar dosen dan tidak
    | dapat diubah, dihapus, atau direset melalui API pengelolaan dosen.
    | Pisahkan beberapa NIP dengan koma.
    |
    */

    'hidden_dosen_nips' => array_values(array_filter(
        array_map(
            'trim',
            explode(',', (string) env('HIDDEN_DOSEN_NIPS', '0')),
        ),
        fn (string $nip): bool => $nip !== '',
    )),

];
