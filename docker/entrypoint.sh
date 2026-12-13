#!/bin/sh
# Hentikan startup saat perintah gagal atau variabel yang dipakai belum disetel.
set -eu

# Berkas baru hanya dapat ditulis pemilik, dengan akses baca terbatas untuk grup.
umask 0027
# Buat direktori runtime yang mungkin kosong setelah volume storage dipasang.
mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs

# Ganti proses shell dengan perintah utama agar sinyal stop diterima aplikasi secara langsung.
exec "$@"
