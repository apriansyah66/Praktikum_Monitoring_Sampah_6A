<?php

namespace App\Http\Controllers;

use App\Models\Laporan;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    // Fungsi untuk menampilkan halaman Dashboard (Tabel)
    public function index()
    {
        // Mengambil data dari model Laporan dan diurutkan berdasarkan tanggal terbaru
        $laporan = Laporan::orderBy('created_at', 'desc')->get();
        
        // Mengirim data tersebut ke view admin.dashboard
        return view('admin.dashboard', compact('laporan'));
    }

    // Fungsi untuk menampilkan halaman Peta Sebaran
    public function peta()
    {
        // Mengambil semua data laporan
        $laporan = Laporan::all();
        
        // Mengirim data ke view admin.peta
        return view('admin.peta', compact('laporan'));
    }

    // Fungsi Detail Laporan (JSON)
    public function detailLaporan($id)
    {
        $laporan = Laporan::find($id);

        if (!$laporan) {
            return response()->json([
                'message' => 'Data tidak ditemukan'
            ], 404);
        }

        // Kirim data dalam format JSON
        return response()->json($laporan);
    }

    // --- FUNCTION KELOMPOK 7: PENILAIAN NILAI PERBANDINGAN DUA METODE ---
    private function getVikorData($laporan)
    {
        $w = [0.30, 0.15, 0.15, 0.20, 0.20]; // Bobot C1-C5
        $kriteria = ['c1', 'c2', 'c3', 'c4', 'c5'];

        // Cari f* (max) dan f- (min)
        foreach ($kriteria as $c) {
            $f_star[$c] = $laporan->max($c);
            $f_min[$c] = $laporan->min($c);
        }

        $temp = [];
        foreach ($laporan as $l) {
            $s = 0; $r = 0;
            foreach ($kriteria as $i => $c) {
                $rentang = ($f_star[$c] - $f_min[$c]) ?: 1;
                $val = $w[$i] * ($f_star[$c] - $l->$c) / $rentang;
                $s += $val;
                if ($val > $r) $r = $val;
            }
            $temp[] = ['id' => $l->id, 'nik' => $l->nik_pelapor, 's' => $s, 'r' => $r];
        }

        $s_star = collect($temp)->min('s'); $s_min = collect($temp)->max('s');
        $r_star = collect($temp)->min('r'); $r_min = collect($temp)->max('r');

        foreach ($temp as &$t) {
            $v = 0.5; // Strategi bobot mayoritas
            $qs = ($s_min - $s_star) ?: 1;
            $qr = ($r_min - $r_star) ?: 1;
            
            $t['q'] = ($v * ($t['s'] - $s_star) / $qs) + ((1 - $v) * ($t['r'] - $r_star) / $qr);
        }

        // Urutkan berdasarkan Q terkecil (Ascending)
        return collect($temp)->sortBy('q')->values()->all();
    }

    // --- FUNCTION KELOMPOK 7: MENDAPATKAN NILAI WP ---
    private function getWpData($laporan)
    {
        $w = [0.30, 0.15, 0.15, 0.20, 0.20]; // Bobot C1-C5
        $total_w = array_sum($w);
        $wn = array_map(fn($v) => $v / $total_w, $w); // Normalisasi bobot

        $temp = [];
        foreach ($laporan as $l) {
            // Hitung Vektor S
            $s_vec = pow($l->c1, $wn[0]) * pow($l->c2, $wn[1]) * pow($l->c3, $wn[2]) * pow($l->c4, $wn[3]) * pow($l->c5, $wn[4]);
            $temp[] = ['id' => $l->id, 'nik' => $l->nik_pelapor, 's_vec' => $s_vec];
        }

        $total_s = collect($temp)->sum('s_vec');
        foreach ($temp as &$t) {
            // Hitung Vektor V (Nilai Preferensi)
            $t['v_vec'] = $t['s_vec'] / ($total_s ?: 1);
        }

        // Urutkan berdasarkan Vektor V terbesar (Descending)
        return collect($temp)->sortByDesc('v_vec')->values()->all();
    }

    // --- FUNCTION KELOMPOK 7: PERBANDINGAN 2 METODE & SPEARMAN ---
    public function perbandingan()
    {
        $laporan = Laporan::all();
        $n = $laporan->count();

        if ($n < 2) {
            return redirect()->back()->with('error', 'Minimal butuh 2 data untuk korelasi.');
        }

        $vikor = $this->getVikorData($laporan);
        $wp = $this->getWpData($laporan);

        $perbandingan = [];
        $sum_d2 = 0;

        foreach ($laporan as $l) {
            // Cari Rank VIKOR (Q terkecil = Rank 1)
            $rank_vikor = collect($vikor)->search(fn($v) => $v['id'] == $l->id) + 1;
            
            // Cari Rank WP (V terbesar = Rank 1)
            $rank_wp = collect($wp)->search(fn($w) => $w['id'] == $l->id) + 1;

            $d = $rank_vikor - $rank_wp;
            $d2 = pow($d, 2);
            $sum_d2 += $d2;

            // PERBAIKAN: Menyamakan key array menjadi 'd_quadrat' agar cocok dengan Blade
            $perbandingan[] = [
                'id' => $l->id,
                'nik' => $l->nik_pelapor,
                'rank_vikor' => $rank_vikor,
                'rank_wp' => $rank_wp,
                'd' => $d,
                'd_quadrat' => $d2 
            ];
        }

        // Hitung Rumus Spearman
        $spearman = 1 - ((6 * $sum_d2) / ($n * (pow($n, 2) - 1)));

        // Kirim ke view admin.perbandingan
        return view('admin.perbandingan', compact('perbandingan', 'spearman', 'n'));
    }

    // Fungsi untuk proses perhitungan VIKOR Utama
    public function vikor()
    {
        $laporan = Laporan::all();

        if ($laporan->isEmpty()) {
            return redirect()->back()->with('error', 'Data laporan masih kosong.');
        }

        $w = [0.30, 0.15, 0.15, 0.20, 0.20];
        $f_star = [
            'c1' => $laporan->max('c1'), 'c2' => $laporan->max('c2'),
            'c3' => $laporan->max('c3'), 'c4' => $laporan->max('c4'), 'c5' => $laporan->max('c5'),
        ];
        $f_minus = [
            'c1' => $laporan->min('c1'), 'c2' => $laporan->min('c2'),
            'c3' => $laporan->min('c3'), 'c4' => $laporan->min('c4'), 'c5' => $laporan->min('c5'),
        ];

        $hasil_vikor = [];
        foreach ($laporan as $l) {
            $s = 0; $r = 0;
            foreach (['c1', 'c2', 'c3', 'c4', 'c5'] as $index => $c) {
                $pembagi = ($f_star[$c] - $f_minus[$c]);
                $nilai_n = ($pembagi == 0) ? 0 : $w[$index] * ($f_star[$c] - $l->$c) / $pembagi;
                $s += $nilai_n;
                if ($nilai_n > $r) $r = $nilai_n;
            }
            $hasil_vikor[] = ['id' => $l->id, 'nik' => $l->nik_pelapor, 's' => $s, 'r' => $r];
        }

        $s_star = collect($hasil_vikor)->min('s'); $s_minus = collect($hasil_vikor)->max('s');
        $r_star = collect($hasil_vikor)->min('r'); $r_minus = collect($hasil_vikor)->max('r');
        $v = 0.5;

        foreach ($hasil_vikor as &$h) {
            $pembagi_s = ($s_minus - $s_star);
            $pembagi_r = ($r_minus - $r_star);
            $term_s = ($pembagi_s == 0) ? 0 : ($h['s'] - $s_star) / $pembagi_s;
            $term_r = ($pembagi_r == 0) ? 0 : ($h['r'] - $r_star) / $pembagi_r;
            $h['q'] = ($v * $term_s) + ((1 - $v) * $term_r);
        }

        $hasil_vikor = collect($hasil_vikor)->sortBy('q')->values()->all();

        return view('admin.vikor', compact('hasil_vikor', 'laporan'));
    }

    // Fungsi untuk Perubahan Status aduan Pelapor
    public function updateStatus(Request $request, $id)
    {
        $laporan = Laporan::findOrFail($id);
        $laporan->update([
            'status' => $request->status ?? 'selesai'
        ]);

        return redirect()->back()->with('success', 'Status laporan #' . $id . ' berhasil diperbarui menjadi SELESAI.');
    }

    // Fungsi Perhitungan Metode WP (Weighted Product) Halaman Utama WP
    public function wp()
    {
        $laporan = Laporan::all();

        if ($laporan->isEmpty()) {
            return redirect()->back()->with('error', 'Data laporan masih kosong.');
        }

        $w = [0.30, 0.15, 0.15, 0.20, 0.20];
        $total_w = array_sum($w);
        $wn = array_map(fn($val) => $val / $total_w, $w);

        $hasil_wp = [];
        foreach ($laporan as $l) {
            $s = pow($l->c1, $wn[0]) * pow($l->c2, $wn[1]) * pow($l->c3, $wn[2]) * pow($l->c4, $wn[3]) * pow($l->c5, $wn[4]);
            $hasil_wp[] = ['id' => $l->id, 'nik' => $l->nik_pelapor, 'vektor_s' => $s];
        }

        $total_s = array_sum(array_column($hasil_wp, 'vektor_s'));
        foreach ($hasil_wp as &$h) {
            $h['vektor_v'] = $h['vektor_s'] / ($total_s ?: 1);
        }

        $hasil_wp = collect($hasil_wp)->sortByDesc('vektor_v')->values()->all();

        return view('admin.wp', compact('hasil_wp', 'laporan'));
    }
}