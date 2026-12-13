<?php

// Pesan validasi Indonesia; placeholder seperti :attribute, :max, dan :value diisi validator Laravel.
return [
    'accepted' => ':attribute harus disetujui.',
    'array' => ':attribute harus berupa daftar.',
    'boolean' => ':attribute harus bernilai benar atau salah.',
    'distinct' => ':attribute berisi nilai yang sama lebih dari sekali.',
    'exists' => ':attribute yang dipilih tidak tersedia.',
    'extensions' => ':attribute harus memiliki ekstensi :values.',
    'file' => ':attribute harus berupa berkas.',
    'gte' => ['numeric' => ':attribute harus lebih besar atau sama dengan :value.', 'string' => ':attribute harus berisi setidaknya :value karakter.', 'array' => ':attribute harus berisi setidaknya :value item.', 'file' => ':attribute harus minimal :value kilobyte.'],
    'in' => ':attribute yang dipilih tidak valid.',
    'integer' => ':attribute harus berupa bilangan bulat.',
    'mimes' => ':attribute harus berupa berkas bertipe :values.',
    'numeric' => ':attribute harus berupa angka.',
    'present' => ':attribute harus disertakan.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Kata sandi saat ini salah.',
    'email' => ':attribute harus berupa alamat email yang valid.',
    // Batas maksimum memiliki pesan berbeda untuk daftar, berkas (kilobyte), angka, dan jumlah karakter.
    'max' => [
        'array' => ':attribute tidak boleh berisi lebih dari :max item.',
        'file' => 'Ukuran :attribute tidak boleh melebihi :max kilobyte.',
        'numeric' => ':attribute tidak boleh lebih dari :max.',
        'string' => ':attribute tidak boleh melebihi :max karakter.',
    ],
    // Batas minimum memakai satuan sesuai jenis nilai yang divalidasi.
    'min' => [
        'array' => ':attribute harus berisi minimal :min item.',
        'file' => 'Ukuran :attribute harus minimal :min kilobyte.',
        'numeric' => ':attribute harus minimal :min.',
        'string' => ':attribute harus berisi minimal :min karakter.',
    ],
    // Setiap aturan kekuatan kata sandi memetakan pelanggaran ke pesan yang dapat dipahami pengguna.
    'password' => [
        'letters' => ':attribute harus mengandung minimal satu huruf.',
        'mixed' => ':attribute harus mengandung huruf besar dan huruf kecil.',
        'numbers' => ':attribute harus mengandung minimal satu angka.',
        'symbols' => ':attribute harus mengandung minimal satu simbol.',
        'uncompromised' => ':attribute pernah ditemukan dalam kebocoran data. Pilih kata sandi lain.',
    ],
    'required' => ':attribute wajib diisi.',
    'string' => ':attribute harus berupa teks.',
    'unique' => ':attribute sudah digunakan.',
    // Ganti nama field internal pada placeholder :attribute dengan label formulir Indonesia.
    'attributes' => [
        'name' => 'nama',
        'email' => 'alamat email',
        'password' => 'kata sandi',
        'password_confirmation' => 'konfirmasi kata sandi',
        'current_password' => 'kata sandi saat ini',
        'token' => 'token',
        'pdf' => 'dokumen PDF',
        'question' => 'pertanyaan',
        'query' => 'kata kunci pencarian',
        'paper_ids' => 'artikel terpilih',
        'paper_ids.*' => 'artikel',
        'approval' => 'persetujuan hasil',
        'search' => 'pencarian',
    ],
];
