<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

/** Aturan kata sandi bersama untuk registrasi, penggantian, dan konfirmasi pengguna. */
trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    // Wajibkan teks, kebijakan Password bawaan aplikasi, dan field konfirmasi yang cocok.
    protected function passwordRules(): array
    {
        return ['required', 'string', Password::default(), 'confirmed'];
    }

    /**
     * Get the validation rules used to validate the current password.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    // Wajibkan kata sandi saat ini cocok dengan akun yang sedang masuk.
    protected function currentPasswordRules(): array
    {
        return ['required', 'string', 'current_password'];
    }
}
