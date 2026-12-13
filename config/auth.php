<?php

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    // Guard dan broker pemulihan kata sandi yang dipakai bila pemanggil tidak menentukan pilihan.
    'defaults' => [
        // Guard autentikasi bawaan yang dipilih dari lingkungan.
        'guard' => env('AUTH_GUARD', 'web'),
        // Konfigurasi broker pemulihan kata sandi untuk provider pengguna.
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    // Daftar mekanisme autentikasi yang dapat dipilih aplikasi.
    'guards' => [
        // Autentikasi browser melalui sesi pengguna.
        'web' => [
            // Implementasi autentikasi atau pengambilan pengguna pada blok ini.
            'driver' => 'session',
            // Provider yang mencari akun saat login atau pemulihan kata sandi.
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    // Daftar sumber data akun yang digunakan guard.
    'providers' => [
        // Konfigurasi sumber akun pengguna atau broker pengguna sesuai blok induknya.
        'users' => [
            // Implementasi autentikasi atau pengambilan pengguna pada blok ini.
            'driver' => 'eloquent',
            // Model Eloquent yang mewakili akun pengguna.
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    // Konfigurasi broker pemulihan kata sandi untuk provider pengguna.
    'passwords' => [
        // Konfigurasi sumber akun pengguna atau broker pengguna sesuai blok induknya.
        'users' => [
            // Provider yang mencari akun saat login atau pemulihan kata sandi.
            'provider' => 'users',
            // Tabel penyimpanan token pemulihan kata sandi.
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            // Masa berlaku token pemulihan kata sandi dalam menit.
            'expire' => 60,
            // Jeda minimum antar permintaan token pemulihan dalam detik.
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    // Masa berlaku konfirmasi ulang kata sandi dalam detik.
    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
