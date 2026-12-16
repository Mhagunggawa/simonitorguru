<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Gabungkan & hapus baris duplikat berdasarkan (kelas_id, hari, mata_pelajaran_id, guru_id)
        $duplicateGroups = DB::table('jadwal_mapels')
            ->select('kelas_id', 'hari', 'mata_pelajaran_id', 'guru_id')
            ->groupBy('kelas_id', 'hari', 'mata_pelajaran_id', 'guru_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateGroups as $group) {
            $rows = DB::table('jadwal_mapels')
                ->where('kelas_id', $group->kelas_id)
                ->where('hari', $group->hari)
                ->where('mata_pelajaran_id', $group->mata_pelajaran_id)
                ->where('guru_id', $group->guru_id)
                ->orderBy('id')
                ->get();

            // Prioritaskan baris yang memiliki relasi jam_pelajaran terbanyak, lalu id terkecil
            $keeper = $rows->sortByDesc(function ($row) {
                return DB::table('jadwal_mapel_jam_pelajaran')
                    ->where('jadwal_mapel_id', $row->id)
                    ->count();
            })->first();

            $duplicateIds = $rows->where('id', '!=', $keeper->id)->pluck('id')->all();

            if (empty($duplicateIds)) {
                continue;
            }

            // Pindahkan relasi jam_pelajaran ke baris utama (hindari duplikasi pivot)
            $pivotRows = DB::table('jadwal_mapel_jam_pelajaran')
                ->whereIn('jadwal_mapel_id', $duplicateIds)
                ->get();

            foreach ($pivotRows as $pivot) {
                $exists = DB::table('jadwal_mapel_jam_pelajaran')
                    ->where('jadwal_mapel_id', $keeper->id)
                    ->where('jam_pelajaran_id', $pivot->jam_pelajaran_id)
                    ->exists();

                if (! $exists) {
                    DB::table('jadwal_mapel_jam_pelajaran')->insert([
                        'jadwal_mapel_id' => $keeper->id,
                        'jam_pelajaran_id' => $pivot->jam_pelajaran_id,
                    ]);
                }
            }

            DB::table('jadwal_mapel_jam_pelajaran')
                ->whereIn('jadwal_mapel_id', $duplicateIds)
                ->delete();

            // Pindahkan referensi rekap_kehadirans agar riwayat kehadiran tetap aman
            DB::table('rekap_kehadirans')
                ->whereIn('jadwal_mapel_id', $duplicateIds)
                ->update(['jadwal_mapel_id' => $keeper->id]);

            // Hapus baris duplikat
            DB::table('jadwal_mapels')
                ->whereIn('id', $duplicateIds)
                ->delete();
        }

        // 2. Bersihkan baris yatim (0 jam_pelajaran dan tidak direferensikan rekap_kehadirans)
        $orphanIds = DB::table('jadwal_mapels as jm')
            ->leftJoin('jadwal_mapel_jam_pelajaran as jmj', 'jmj.jadwal_mapel_id', '=', 'jm.id')
            ->leftJoin('rekap_kehadirans as rk', 'rk.jadwal_mapel_id', '=', 'jm.id')
            ->whereNull('jmj.jadwal_mapel_id')
            ->whereNull('rk.jadwal_mapel_id')
            ->pluck('jm.id')
            ->all();

        if (! empty($orphanIds)) {
            DB::table('jadwal_mapels')->whereIn('id', $orphanIds)->delete();
        }

        // 3. Tambahkan constraint UNIQUE agar kombinasi (kelas_id, hari, mata_pelajaran_id, guru_id) tidak bisa duplikat lagi
        Schema::table('jadwal_mapels', function (Blueprint $table) {
            $table->unique(
                ['kelas_id', 'hari', 'mata_pelajaran_id', 'guru_id'],
                'jadwal_mapels_unique_slot',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('jadwal_mapels', function (Blueprint $table) {
            $table->dropUnique('jadwal_mapels_unique_slot');
        });
    }
};
