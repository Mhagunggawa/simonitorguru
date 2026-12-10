<?php

namespace App\Http\Controllers;

use App\Models\AbsensiGms;
use App\Models\AbsensiUpacara;
use App\Models\GuruDrive;
use App\Models\JadwalGms;
use App\Models\JadwalMapel;
use App\Models\JadwalPiket;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Kinerja;
use App\Models\MataPelajaran;
use App\Models\PegawaiAdministrasi;
use App\Models\RekapKehadiran;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        // 1. Google Drive Pribadi & Binaan (untuk guru/wakasek/kepsek, bukan admin)
        $myDrive = null;
        $observedDrives = [];

        if ($user->role !== 'admin') {
            $userDrive = GuruDrive::where('guru_id', $user->id)->first();
            if ($userDrive && !empty($userDrive->google_drive_url)) {
                $isWakasekOrSuper = in_array($user->role, ['super admin', 'wakasek']) || $user->tipe_guru_id == 2;
                if ($userDrive->share_to_guru || $isWakasekOrSuper) {
                    $myDrive = [
                        'id' => $userDrive->id,
                        'google_drive_url' => $userDrive->google_drive_url,
                        'keterangan' => $userDrive->keterangan ?? null,
                    ];
                }
            }

            $isObserver = $user->is_observer || User::where('observer_id', $user->id)->exists();
            if ($isObserver) {
                $binaans = User::where('observer_id', $user->id)->with('guruDrive')->get();
                foreach ($binaans as $binaan) {
                    $bDrive = $binaan->guruDrive;
                    if ($bDrive && !empty($bDrive->google_drive_url)) {
                        $isWakasekOrSuper = in_array($user->role, ['super admin', 'wakasek']) || $user->tipe_guru_id == 2;
                        if ($bDrive->share_to_observer || $isWakasekOrSuper) {
                            $observedDrives[] = [
                                'id' => $bDrive->id,
                                'google_drive_url' => $bDrive->google_drive_url,
                                'keterangan' => $bDrive->keterangan ?? null,
                                'guru' => [
                                    'id' => $binaan->id,
                                    'name' => $binaan->name,
                                    'email' => $binaan->email,
                                ],
                            ];
                        }
                    }
                }
            }
        }

        // 2. Status & Informasi Jadwal Guru (Piket & GMS) - khusus guru & wakasek
        $hasJadwalPiketHariIni = false;
        $hasJadwalGmsHariIni = false;
        $piketDays = [];
        $gmsDays = [];
        $piketDaysFormatted = '';
        $gmsDaysFormatted = '';
        $informasiTugas = '';

        if (in_array($user->role, ['guru', 'wakasek'])) {
            $hasJadwalPiketHariIni = JadwalPiket::where('guru_piket_id', $user->id)
                ->whereDate('tanggal_piket', today())
                ->exists();

            $hariIndo = [
                'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu',
                'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu', 'Sunday' => 'Minggu',
            ][Carbon::now()->format('l')];

            $hasJadwalGmsHariIni = $user->jadwalGms()->where('hari', $hariIndo)->exists();

            // Cari hari-hari jadwal piket guru
            $hasAksesPiket = !$user->tipeGuru || $user->tipeGuru->akses_piket_kelas;
            if ($hasAksesPiket) {
                $now = Carbon::now();
                $semesterStart = $now->month >= 7 ? Carbon::create($now->year, 7, 1)->startOfDay() : Carbon::create($now->year, 1, 1)->startOfDay();
                $semesterEnd = $now->month >= 7 ? Carbon::create($now->year, 12, 31)->endOfDay() : Carbon::create($now->year, 6, 30)->endOfDay();

                // 1. Prioritas jadwal piket yang akan datang / hari ini
                $piketDates = JadwalPiket::where('guru_piket_id', $user->id)
                    ->whereDate('tanggal_piket', '>=', today())
                    ->orderBy('tanggal_piket', 'asc')
                    ->pluck('tanggal_piket');

                // 2. Jika tidak ada jadwal mendatang, cek dalam semester aktif
                if ($piketDates->isEmpty()) {
                    $piketDates = JadwalPiket::where('guru_piket_id', $user->id)
                        ->whereBetween('tanggal_piket', [$semesterStart->toDateString(), $semesterEnd->toDateString()])
                        ->orderBy('tanggal_piket', 'asc')
                        ->pluck('tanggal_piket');
                }

                // 3. Jika tetap belum ada, ambil dari riwayat jadwal piket yang tercatat untuk guru ini
                if ($piketDates->isEmpty()) {
                    $piketDates = JadwalPiket::where('guru_piket_id', $user->id)
                        ->orderBy('tanggal_piket', 'desc')
                        ->take(10)
                        ->pluck('tanggal_piket');
                }

                if ($piketDates->isNotEmpty()) {
                    Carbon::setLocale('id');
                    $piketDays = $piketDates->map(function ($date) {
                        return Carbon::parse($date)->locale('id')->isoFormat('dddd');
                    })->unique()->values()->all();
                }
            }

            // Cari hari-hari jadwal GMS guru
            $hasAksesGms = $user->tipeGuru && $user->tipeGuru->akses_gms;
            if ($hasAksesGms) {
                $gmsDays = $user->jadwalGms()->pluck('hari')->unique()->values()->all();
            }

            $piketDaysFormatted = $this->formatDaysList($piketDays);
            $gmsDaysFormatted = $this->formatDaysList($gmsDays);
            $informasiTugas = $this->generateTugasMessage($piketDaysFormatted, $gmsDaysFormatted);
        }

        // 3. Data counts (disesuaikan dengan hak akses role pada middleware/route)
        $counts = [];
        if (in_array($user->role, ['admin', 'super admin'])) {
            $counts = [
                'users' => User::count(),
                'pegawai_administrasi' => PegawaiAdministrasi::count(),
                'mata_pelajaran' => MataPelajaran::count(),
                'jadwal_mapel' => JadwalMapel::count(),
                'jadwal_piket' => JadwalPiket::count(),
                'jadwal_gms' => JadwalGms::count(),
            ];

            if ($user->role === 'super admin') {
                $counts['kelas'] = Kelas::count();
                $counts['jurusan'] = Jurusan::count();
                $counts['laporan_piket'] = RekapKehadiran::count();
                $counts['laporan_gms'] = AbsensiGms::count();
            }
        }

        // 3b. Data operasional khusus Admin (hanya dari rute yang dapat diakses role admin)
        $adminData = null;
        if ($user->role === 'admin') {
            $hariIni = [
                'Monday' => 'Senin',
                'Tuesday' => 'Selasa',
                'Wednesday' => 'Rabu',
                'Thursday' => 'Kamis',
                'Friday' => 'Jumat',
                'Saturday' => 'Sabtu',
                'Sunday' => 'Minggu',
            ][Carbon::now()->format('l')] ?? 'Senin';

            $jadwalPiketHariIni = JadwalPiket::with([
                'guruPiket:id,name',
                'titik:id,nama_titik',
                'jamPelajarans:id,urutan_jam,waktu_mulai,waktu_selesai',
            ])
                ->whereDate('tanggal_piket', today())
                ->orderBy('titik_id')
                ->take(8)
                ->get()
                ->map(function ($jadwal) {
                    $sortedJams = $jadwal->jamPelajarans->sortBy('urutan_jam')->values();

                    return [
                        'id' => $jadwal->id,
                        'guru_name' => $jadwal->guruPiket?->name ?? '-',
                        'titik_name' => $jadwal->titik?->nama_titik ?? '-',
                        'jam_label' => $sortedJams->isNotEmpty()
                            ? 'Jam ke-' . $sortedJams->pluck('urutan_jam')->join(', ')
                            : '-',
                        'waktu_range' => $sortedJams->isNotEmpty()
                            ? substr($sortedJams->first()->waktu_mulai, 0, 5) . ' - ' . substr($sortedJams->last()->waktu_selesai, 0, 5) . ' WIB'
                            : '-',
                    ];
                })
                ->values();

            $jadwalGmsHariIni = JadwalGms::with('user:id,name')
                ->where('hari', $hariIni)
                ->get();

            $absensiGmsHariIni = AbsensiGms::whereDate('tanggal', today())
                ->get()
                ->keyBy('user_id');

            $totalGmsTerjadwal = $jadwalGmsHariIni->count();
            $sudahAbsenGms = $jadwalGmsHariIni->filter(
                fn ($jadwal) => $absensiGmsHariIni->has($jadwal->user_id),
            )->count();

            $daftarGmsHariIni = $jadwalGmsHariIni->take(6)->map(function ($jadwal) use ($absensiGmsHariIni) {
                $absensi = $absensiGmsHariIni->get($jadwal->user_id);
                $status = $absensi
                    ? ($absensi->is_terlambat || str_contains($absensi->keterangan ?? '', 'Terlambat')
                        ? 'Hadir (Terlambat)'
                        : $absensi->status)
                    : 'Belum Absen';

                return [
                    'id' => $jadwal->id,
                    'user_id' => $jadwal->user_id,
                    'name' => $jadwal->user?->name ?? '-',
                    'status' => $status,
                    'is_confirmed' => (bool) $absensi,
                ];
            })->values();

            $totalPesertaUpacara = User::whereIn('role', ['guru', 'wakasek'])->count() + PegawaiAdministrasi::count();
            $upacaraHariIniCount = AbsensiUpacara::whereDate('tanggal', today())->count();
            $tanggalUpacaraTerakhir = AbsensiUpacara::max('tanggal');

            $usersTerbaru = User::latest()
                ->take(5)
                ->get(['id', 'name', 'email', 'role', 'created_at']);

            $adminData = [
                'hari_ini' => $hariIni,
                'jadwal_piket_hari_ini' => $jadwalPiketHariIni,
                'konfirmasi_gms_hari_ini' => [
                    'total_terjadwal' => $totalGmsTerjadwal,
                    'sudah_absen' => $sudahAbsenGms,
                    'belum_absen' => max(0, $totalGmsTerjadwal - $sudahAbsenGms),
                    'daftar_guru' => $daftarGmsHariIni,
                ],
                'upacara_hari_ini' => [
                    'sudah_diisi' => $upacaraHariIniCount,
                    'total_peserta' => $totalPesertaUpacara,
                    'tanggal_terakhir' => $tanggalUpacaraTerakhir,
                ],
                'users_terbaru' => $usersTerbaru,
            ];
        }

        // 4. Panel Aktivitas & Log (khusus Super Admin)
        $recentUsers = [];
        $recentPiket = [];
        $recentGms = [];

        if ($user->role === 'super admin') {
            $activeSessions = DB::table('sessions')
                ->whereNotNull('user_id')
                ->join('users', 'sessions.user_id', '=', 'users.id')
                ->whereIn('users.role', ['guru', 'wakasek'])
                ->select('users.id', 'users.name', 'users.email', 'sessions.last_activity')
                ->orderBy('sessions.last_activity', 'desc')
                ->limit(10)
                ->get();
            $recentUsers = $activeSessions->unique('id')->take(5)->values();

            $recentPiket = RekapKehadiran::with(['jadwalPiket.guruPiket', 'jadwalPiket.titik'])
                ->latest()
                ->take(5)
                ->get();

            $recentGms = AbsensiGms::with('user')
                ->latest()
                ->take(5)
                ->get();
        }

        // 5. Data Wakasek (khusus Wakasek)
        $wakasekData = null;
        if ($user->role === 'wakasek') {
            $wakasekData = [
                'gms_hari_ini' => AbsensiGms::whereDate('tanggal', today())->count(),
                'status_piket' => [
                    'total' => JadwalPiket::whereDate('tanggal_piket', today())->count(),
                    'masuk' => RekapKehadiran::whereDate('created_at', today())->count(),
                ],
                'pratinjau_gms' => AbsensiGms::with('user')->latest()->take(5)->get(),
                'pratinjau_piket' => RekapKehadiran::with(['jadwalPiket.guruPiket', 'jadwalPiket.titik'])->latest()->take(5)->get(),
                'notifikasi_evaluasi' => Kinerja::where(function ($q) {
                    $q->where('status_tahap1', 'pending')->orWhere('status_tahap2', 'submitted');
                })->count(),
            ];
        }

        // 6. Data Kepsek (khusus Kepsek)
        $kepsekData = null;
        if ($user->role === 'kepsek') {
            $totalGuru = User::whereIn('role', ['guru', 'wakasek'])->count();
            $totalGmsBulanIni = AbsensiGms::whereMonth('tanggal', now()->month)->whereYear('tanggal', now()->year)->count();
            $persentaseKehadiran = $totalGuru > 0 ? min(100, round(($totalGmsBulanIni / max(1, $totalGuru * 20)) * 100)) : 100;

            $labels = [];
            $chartData = [];
            for ($i = 5; $i >= 0; $i--) {
                $date = now()->subMonths($i);
                $labels[] = $date->locale('id')->isoFormat('MMMM YYYY');
                $alphaCount = AbsensiGms::where('status', 'Alpha')
                    ->whereMonth('tanggal', $date->month)
                    ->whereYear('tanggal', $date->year)
                    ->count();
                $chartData[] = $alphaCount;
            }

            $kepsekData = [
                'statistik' => [
                    'total_guru' => $totalGuru,
                    'persentase_kehadiran' => $persentaseKehadiran,
                    'sp_bulan_ini' => 0,
                ],
                'chart' => [
                    'labels' => $labels,
                    'data' => $chartData,
                ],
            ];
        }

        return Inertia::render('Dashboard', [
            'role' => $user->role,
            'user' => $user->load('tipeGuru'),
            'myDrive' => $myDrive,
            'observedDrives' => $observedDrives,
            'hasJadwalPiketHariIni' => $hasJadwalPiketHariIni,
            'hasJadwalGmsHariIni' => $hasJadwalGmsHariIni,
            'informasiTugas' => $informasiTugas,
            'piketInfo' => [
                'has_jadwal' => !empty($piketDays),
                'days' => $piketDays,
                'days_formatted' => $piketDaysFormatted,
            ],
            'gmsInfo' => [
                'has_jadwal' => !empty($gmsDays),
                'days' => $gmsDays,
                'days_formatted' => $gmsDaysFormatted,
            ],
            'counts' => $counts,
            'adminData' => $adminData,
            'recentUsers' => $recentUsers,
            'recentPiket' => $recentPiket,
            'recentGms' => $recentGms,
            'wakasekData' => $wakasekData,
            'kepsekData' => $kepsekData,
        ]);
    }

    /**
     * Format daftar hari menjadi string bahasa Indonesia yang rapi (misal: "hari Rabu", "hari Senin dan Kamis")
     */
    protected function formatDaysList(array $days): string
    {
        if (empty($days)) {
            return '';
        }

        $dayOrder = ['Senin' => 1, 'Selasa' => 2, 'Rabu' => 3, 'Kamis' => 4, 'Jumat' => 5, 'Sabtu' => 6, 'Minggu' => 7];
        usort($days, function ($a, $b) use ($dayOrder) {
            return ($dayOrder[$a] ?? 99) <=> ($dayOrder[$b] ?? 99);
        });

        $days = array_values(array_unique($days));

        if (count($days) === 1) {
            return 'hari ' . $days[0];
        }

        if (count($days) === 2) {
            return 'hari ' . $days[0] . ' dan ' . $days[1];
        }

        $last = array_pop($days);
        return 'hari ' . implode(', ', $days) . ' dan ' . $last;
    }

    /**
     * Buat 1 kalimat informatif terpadu tentang status tugas Piket dan jadwal GMS
     */
    protected function generateTugasMessage(string $piketDaysFormatted, string $gmsDaysFormatted): string
    {
        $hasPiket = !empty($piketDaysFormatted);
        $hasGms = !empty($gmsDaysFormatted);

        if ($hasPiket && $hasGms) {
            return "Anda memiliki tugas piket {$piketDaysFormatted} dan jadwal GMS {$gmsDaysFormatted}.";
        }

        if ($hasPiket && !$hasGms) {
            return "Anda memiliki tugas piket {$piketDaysFormatted} dan tidak memiliki jadwal GMS.";
        }

        if (!$hasPiket && $hasGms) {
            return "Anda tidak memiliki tugas piket dan memiliki jadwal GMS {$gmsDaysFormatted}.";
        }

        return 'Anda tidak memiliki jadwal piket maupun jadwal GMS.';
    }
}
