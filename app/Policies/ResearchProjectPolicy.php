<?php

namespace App\Policies;

use App\Models\ResearchProject;
use App\Models\User;

/** Aturan akses proyek: semua akun boleh membuat proyek, sedangkan operasi proyek dibatasi pada pemilik. */
class ResearchProjectPolicy
{
    // Izinkan akun terautentikasi membuka daftar; controller tetap membatasi query ke pemilik.
    public function viewAny(User $user): bool
    {
        return true;
    }

    // Izinkan akun terautentikasi membuat proyek baru.
    public function create(User $user): bool
    {
        return true;
    }

    // Bandingkan ID pengguna dengan user_id proyek untuk membatasi akses lintas akun.
    public function view(User $user, ResearchProject $project): bool
    {
        return $user->id === $project->user_id;
    }

    // Gunakan aturan kepemilikan yang sama dengan izin melihat.
    public function update(User $user, ResearchProject $project): bool
    {
        return $this->view($user, $project);
    }

    // Gunakan aturan kepemilikan sebelum penghapusan proyek dan data turunannya.
    public function delete(User $user, ResearchProject $project): bool
    {
        return $this->view($user, $project);
    }
}
