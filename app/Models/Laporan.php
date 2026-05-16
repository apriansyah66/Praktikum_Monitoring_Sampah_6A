<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Laporan extends Model
{
    use HasFactory;

    // Nama tabel yang sesuai dengan file migrasi
    protected $table = "laporans";

    // Daftar kolom yang diizinkan untuk pengisian massal (Mass Assignment)
    protected $fillable = [
        'nik_pelapor',
        'foto',
        'koordinat',
        'c1',
        'c2',
        'c3',
        'c4',
        'c5',
        'status'
    ];
}