<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Mewakili akun yang dapat diautentikasi dan menjadi pemilik proyek riset.
 * Atribut Fillable membatasi kolom yang boleh diisi melalui pengisian massal Eloquent.
 *
 * @property int $id Identitas unik rekaman.
 * @property string $name Nama tampilan pengguna.
 * @property string $email Alamat email akun.
 * @property Carbon|null $email_verified_at Waktu verifikasi alamat email.
 * @property string $password Hash kata sandi akun.
 * @property string|null $remember_token Token autentikasi untuk fitur ingat saya.
 * @property Carbon|null $created_at Waktu rekaman dibuat oleh Eloquent.
 * @property Carbon|null $updated_at Waktu perubahan terakhir oleh Eloquent.
 * @property-read Collection<int, ResearchProject> $projects Mengambil proyek riset yang dimiliki akun ini.
 * @property-read Collection<int, ChatSession> $chatSessions
 */
#[Fillable(['name', 'email', 'password'])]
// Rahasia autentikasi tidak ikut diserialisasi saat model diubah menjadi array atau JSON.
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Mengambil proyek riset yang dimiliki akun ini.
     *
     * @return HasMany<ResearchProject, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(ResearchProject::class);
    }

    /** @return HasMany<ChatSession, $this> */
    public function chatSessions(): HasMany
    {
        return $this->hasMany(ChatSession::class);
    }

    /**
     * Mengubah waktu verifikasi menjadi objek tanggal dan otomatis melakukan hashing kata sandi saat diisi.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Membentuk inisial nama untuk avatar dengan mengambil huruf pertama dan terakhir bila lebih dari satu.
     */
    public function initials(): string
    {
        // Bentuk inisial dari bagian nama, lalu batasi tampilan hingga dua karakter.
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
