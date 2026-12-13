<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    // Mailer bawaan; log mencatat email untuk penggunaan lokal.
    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    // Pilihan transport pengiriman email dan parameter masing-masing.
    'mailers' => [

        // Pengiriman email melalui server SMTP.
        'smtp' => [
            // Implementasi pengiriman email untuk mailer ini.
            'transport' => 'smtp',
            // Skema koneksi SMTP, termasuk pilihan TLS.
            'scheme' => env('MAIL_SCHEME'),
            // URL koneksi SMTP opsional.
            'url' => env('MAIL_URL'),
            // Nama host server SMTP.
            'host' => env('MAIL_HOST', '127.0.0.1'),
            // Port server SMTP.
            'port' => env('MAIL_PORT', 2525),
            // Nama pengguna untuk autentikasi SMTP.
            'username' => env('MAIL_USERNAME'),
            // Kata sandi SMTP yang dibaca dari lingkungan.
            'password' => env('MAIL_PASSWORD'),
            // Batas tunggu koneksi; null mengikuti perilaku bawaan transport.
            'timeout' => null,
            // Nama domain yang dikirim pada sapaan EHLO SMTP.
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        // Pengiriman email melalui Amazon SES.
        'ses' => [
            // Implementasi pengiriman email untuk mailer ini.
            'transport' => 'ses',
        ],

        // Pengiriman email melalui layanan Postmark.
        'postmark' => [
            // Implementasi pengiriman email untuk mailer ini.
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        // Pengiriman email melalui layanan Resend.
        'resend' => [
            // Implementasi pengiriman email untuk mailer ini.
            'transport' => 'resend',
        ],

        // Pengiriman email melalui program sendmail lokal.
        'sendmail' => [
            // Implementasi pengiriman email untuk mailer ini.
            'transport' => 'sendmail',
            // Perintah dan argumen untuk menjalankan sendmail.
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        // Mencatat isi email pada logger tanpa pengiriman SMTP.
        'log' => [
            // Implementasi pengiriman email untuk mailer ini.
            'transport' => 'log',
            // Saluran log tujuan pencatatan email.
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        // Menyimpan email dalam memori proses untuk pengujian.
        'array' => [
            // Implementasi pengiriman email untuk mailer ini.
            'transport' => 'array',
        ],

        // Mencoba mailer berikutnya jika pengiriman melalui mailer sebelumnya gagal.
        'failover' => [
            // Implementasi pengiriman email untuk mailer ini.
            'transport' => 'failover',
            // Pilihan transport pengiriman email dan parameter masing-masing.
            'mailers' => [
                'smtp',
                'log',
            ],
            // Jeda percobaan kembali transport yang gagal, dalam detik.
            'retry_after' => 60,
        ],

        // Membagi pengiriman secara bergiliran ke mailer dalam daftar.
        'roundrobin' => [
            // Implementasi pengiriman email untuk mailer ini.
            'transport' => 'roundrobin',
            // Pilihan transport pengiriman email dan parameter masing-masing.
            'mailers' => [
                'ses',
                'postmark',
            ],
            // Jeda percobaan kembali transport yang gagal, dalam detik.
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    // Identitas pengirim bawaan untuk email aplikasi.
    'from' => [
        // Alamat email pengirim bawaan.
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        // Nama tampilan pengirim email.
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

];
