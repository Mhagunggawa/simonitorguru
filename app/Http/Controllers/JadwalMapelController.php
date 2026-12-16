<?php

namespace App\Http\Controllers;

use App\Models\JadwalMapel;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\JamPelajaran;
use App\Models\User;
use App\Exports\JadwalMapelTemplateExport;
use App\Exports\JadwalMapelExport;
use App\Imports\JadwalMapelImport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class JadwalMapelController extends Controller
{
    public function index()
    {
        $jadwalMapels = JadwalMapel::with(['kelas', 'mataPelajaran', 'jamPelajarans', 'guru'])
            ->whereHas('jamPelajarans')
            ->get();
        return Inertia::render('jadwal-mapel/Index', [
            'jadwalMapels' => $jadwalMapels,
            'kelas' => Kelas::orderBy('nama_kelas')->get(),
            'jamPelajarans' => JamPelajaran::orderBy('urutan_jam')->get()
        ]);
    }

    public function create()
    {
        return Inertia::render('jadwal-mapel/Create', [
            'kelas' => Kelas::orderBy('nama_kelas')->get(),
            'mataPelajarans' => MataPelajaran::orderBy('nama_mapel')->get(),
            'jamPelajarans' => JamPelajaran::orderBy('urutan_jam')->get(),
            'gurus' => User::where('role', 'guru')->orderBy('name')->get()
        ]);
    }

    public function fetch(Request $request)
    {
        $request->validate([
            'kelas_id' => 'required|exists:kelas,id',
            'hari' => 'required|string'
        ]);

        $jadwalMapels = JadwalMapel::with('jamPelajarans')
            ->where('kelas_id', $request->kelas_id)
            ->where('hari', $request->hari)
            ->whereHas('jamPelajarans')
            ->get();
            
        return response()->json($jadwalMapels);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kelas_id' => 'required|exists:kelas,id',
            'hari' => 'required|in:Senin,Selasa,Rabu,Kamis,Jumat,Sabtu,Minggu',
            'jadwal' => 'array',
            'jadwal.*.jam_pelajaran_id' => 'required|exists:jam_pelajarans,id',
            'jadwal.*.mata_pelajaran_id' => 'nullable|exists:mata_pelajarans,id',
            'jadwal.*.guru_id' => 'nullable|exists:users,id',
        ]);

        DB::transaction(function () use ($validated) {
            $kelasId = (int) $validated['kelas_id'];
            $hari = $validated['hari'];
            $jadwalItems = $validated['jadwal'] ?? [];

            // 1. Kunci baris kelas & hari ini untuk mencegah race condition double-submit,
            // lalu putuskan seluruh relasi jam_pelajaran lama.
            $existingJadwals = JadwalMapel::where('kelas_id', $kelasId)
                ->where('hari', $hari)
                ->lockForUpdate()
                ->get();

            foreach ($existingJadwals as $jadwal) {
                $jadwal->jamPelajarans()->detach();
            }

            // 2. Kelompokkan input jadwal berdasarkan kombinasi mapel & guru (unikkan jam_pelajaran_id)
            $grouped = [];
            foreach ($jadwalItems as $item) {
                if (! empty($item['mata_pelajaran_id']) && ! empty($item['guru_id'])) {
                    $mapelId = (int) $item['mata_pelajaran_id'];
                    $guruId = (int) $item['guru_id'];
                    $jamId = (int) $item['jam_pelajaran_id'];
                    $key = "{$mapelId}_{$guruId}";

                    if (! isset($grouped[$key])) {
                        $grouped[$key] = [
                            'mata_pelajaran_id' => $mapelId,
                            'guru_id' => $guruId,
                            'jam_pelajaran_ids' => [],
                        ];
                    }

                    if (! in_array($jamId, $grouped[$key]['jam_pelajaran_ids'], true)) {
                        $grouped[$key]['jam_pelajaran_ids'][] = $jamId;
                    }
                }
            }

            // 3. Simpan / gunakan kembali JadwalMapel dan sinkronkan jam_pelajarans
            foreach ($grouped as $group) {
                $jadwal = JadwalMapel::firstOrCreate([
                    'kelas_id' => $kelasId,
                    'hari' => $hari,
                    'mata_pelajaran_id' => $group['mata_pelajaran_id'],
                    'guru_id' => $group['guru_id'],
                ]);

                $jadwal->jamPelajarans()->sync($group['jam_pelajaran_ids']);
            }

            // 4. Hapus baris JadwalMapel kosong (tanpa jam pelajaran) yang tidak memiliki riwayat rekap kehadiran
            JadwalMapel::where('kelas_id', $kelasId)
                ->where('hari', $hari)
                ->doesntHave('jamPelajarans')
                ->doesntHave('rekapKehadirans')
                ->delete();
        });

        return redirect()->route('jadwal-mapel.index')->with('success', 'Jadwal Mata Pelajaran berhasil diperbarui.');
    }

    /**
     * Download template Excel untuk import Jadwal Mapel
     */
    public function template()
    {
        return Excel::download(new JadwalMapelTemplateExport(), 'template_jadwal_mapel.xlsx');
    }

    /**
     * Export data jadwal pelajaran ke Excel
     */
    public function export(Request $request)
    {
        $kelasId = $request->filled('kelas_id') ? (int) $request->kelas_id : null;
        $namaKelas = $kelasId ? (Kelas::find($kelasId)?->nama_kelas ?? 'kelas') : 'semua';
        $sanitizedNama = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $namaKelas);
        $filename = 'jadwal_mapel_' . $sanitizedNama . '.xlsx';

        return Excel::download(new JadwalMapelExport($kelasId), $filename);
    }

    /**
     * Validasi data file Excel sebelum diimpor (Pre-check / Dry-run)
     */
    public function validateExcel(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'mode' => 'nullable|in:replace,append,reset',
        ], [
            'file.required' => 'Silakan pilih file Excel terlebih dahulu.',
            'file.mimes' => 'File harus berformat Excel (.xlsx, .xls) atau CSV.',
            'file.max' => 'Ukuran file tidak boleh melebihi 10MB.',
        ]);

        try {
            $mode = $request->input('mode', 'replace');
            $validator = new JadwalMapelImport($mode, true);
            Excel::import($validator, $request->file('file'));

            return response()->json([
                'success' => true,
                'validation' => $validator->getValidationSummary(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca atau memvalidasi file Excel: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Import data jadwal pelajaran dari file Excel
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'mode' => 'nullable|in:replace,append,reset',
            'skip_invalid' => 'nullable',
        ], [
            'file.required' => 'Silakan pilih file Excel terlebih dahulu.',
            'file.mimes' => 'File harus berformat Excel (.xlsx, .xls) atau CSV.',
            'file.max' => 'Ukuran file tidak boleh melebihi 10MB.',
        ]);

        $mode = $request->input('mode', 'replace');
        $skipInvalid = filter_var($request->input('skip_invalid', true), FILTER_VALIDATE_BOOLEAN);
        $import = new JadwalMapelImport($mode, false, $skipInvalid);

        try {
            Excel::import($import, $request->file('file'));

            if ($import->importedCount === 0) {
                $errorMsg = 'Tidak ada jadwal yang berhasil diimpor.';
                if (!empty($import->errors)) {
                    $errorMsg .= ' ' . implode(' | ', array_slice($import->errors, 0, 5));
                }
                return redirect()->route('jadwal-mapel.index')->with('error', $errorMsg);
            }

            $message = "Berhasil mengimpor {$import->importedCount} sesi jadwal mapel ({$import->jamAttachedCount} jam pelajaran terhubung).";

            if (!empty($import->affectedClasses)) {
                $message .= " Kelas terdampak: " . implode(', ', array_slice($import->affectedClasses, 0, 5)) . (count($import->affectedClasses) > 5 ? ' dan lainnya.' : '.');
            }

            if ($import->skippedCount > 0) {
                $sampleErrors = array_slice($import->errors, 0, 3);
                $message .= " ({$import->skippedCount} baris tidak diimpor karena data tidak cocok: " . implode(' ', $sampleErrors) . ")";
            }

            return redirect()->route('jadwal-mapel.index')->with('success', $message);
        } catch (\Throwable $e) {
            return redirect()->route('jadwal-mapel.index')->with('error', 'Terjadi kesalahan saat memproses file Excel: ' . $e->getMessage());
        }
    }
}
