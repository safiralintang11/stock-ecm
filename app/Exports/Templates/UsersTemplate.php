<?php

namespace App\Exports\Templates;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class UsersTemplate implements Export, WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new GenericTemplateSheet('Data', ['Nama', 'Email', 'Password', 'Role', 'Gudang', 'Aktif'], [
                ['Contoh Gudang', 'gudang@example.com', 'password', 'gudang', 'BALI', 1],
                ['Contoh Admin', 'admin@example.com', 'password', 'admin', 'JKT', 1],
            ]),
            new TemplateNotesSheet([
                'Baris pertama adalah header — jangan diubah atau dihapus.',
                'Nama: nama lengkap user, wajib diisi.',
                'Email: email unik — email yang sudah terdaftar akan gagal.',
                'Password: minimal 8 karakter. Jika dikosongkan, password default "password" akan digunakan.',
                'Role: "super_admin" (semua gudang, hanya bisa diimpor oleh Super Admin), "admin" (admin lokasi), atau "gudang" (input stok).',
                'Gudang: kode gudang BALI, JKT, atau SBY — wajib untuk role admin/gudang. Diabaikan untuk super_admin.',
                'Jika diimpor oleh Admin lokasi, kolom Gudang diabaikan: user otomatis masuk gudang Admin tersebut.',
                'Aktif: 1 (aktif) atau 0 (nonaktif).',
                'User yang dibuat otomatis tercatat di Audit Log.',
            ]),
        ];
    }
}
