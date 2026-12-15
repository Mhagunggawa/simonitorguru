<?php

namespace Tests\Feature\Laporan;

use App\Models\AbsensiGms;
use App\Models\JadwalMapel;
use App\Models\JadwalPiket;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\RekapKehadiran;
use App\Models\TingkatKelas;
use App\Models\Titik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ExportFotoDokumentasiTest extends TestCase
{
    use RefreshDatabase;

    private function createPiketFotoRecord(User $guru, string $tanggal, string $photoPath, int $sessions = 1): void
    {
        $jurusan = Jurusan::firstOrCreate(['nama_jurusan' => 'RPL']);
        $tingkat = TingkatKelas::firstOrCreate(['nama_tingkat' => 'X']);
        $kelas = Kelas::firstOrCreate([
            'nama_kelas' => 'X RPL 1',
            'jurusan_id' => $jurusan->id,
            'tingkat_kelas_id' => $tingkat->id,
        ]);
        $mapel = MataPelajaran::firstOrCreate(['nama_mapel' => 'Pemrograman']);
        $titik = Titik::firstOrCreate(['nama_titik' => 'Gedung A']);

        $jadwalMapel = JadwalMapel::firstOrCreate([
            'hari' => 'Senin',
            'kelas_id' => $kelas->id,
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guru->id,
        ]);

        $jadwalPiket = JadwalPiket::create([
            'tanggal_piket' => $tanggal,
            'titik_id' => $titik->id,
            'guru_piket_id' => $guru->id,
        ]);

        for ($i = 0; $i < $sessions; $i++) {
            RekapKehadiran::create([
                'jadwal_mapel_id' => $jadwalMapel->id,
                'jadwal_piket_id' => $jadwalPiket->id,
                'status_kehadiran' => 'Hadir',
                'foto_dokumentasi' => $photoPath,
            ]);
        }
    }

    private function readZipEntryNames($response): array
    {
        $file = $response->baseResponse->getFile();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($file->getPathname()) === true);

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();

        return $names;
    }

    public function test_export_piket_foto_downloads_single_deduplicated_photo_per_teacher_per_day_and_excludes_gms(): void
    {
        Storage::fake('public');

        $superAdmin = User::factory()->create(['role' => 'super admin']);
        $guruPiket = User::factory()->create(['role' => 'guru', 'name' => 'Budi Santoso']);
        $guruGms = User::factory()->create(['role' => 'guru', 'name' => 'Siti Aminah']);

        Storage::disk('public')->put('dokumentasi_piket/budi-1.jpg', 'fake-piket-image');
        Storage::disk('public')->put('absensi_gms/siti-1.jpg', 'fake-gms-image');

        // 3 sesi/baris rekap pada hari yang sama dengan foto yang sama -> tetap 1 foto di ZIP
        $this->createPiketFotoRecord($guruPiket, '2026-12-15', 'dokumentasi_piket/budi-1.jpg', 3);

        // Foto GMS di tanggal yang sama tidak boleh ikut di arsip Piket
        AbsensiGms::create([
            'user_id' => $guruGms->id,
            'tanggal' => '2026-12-15',
            'waktu_absen' => '07:10:00',
            'status' => 'Hadir',
            'foto_bukti' => 'absensi_gms/siti-1.jpg',
        ]);

        $response = $this->actingAs($superAdmin)->get(route('laporan.piket.export.foto', [
            'filter_type' => 'bulan',
            'filter_bulan' => 12,
            'filter_tahun' => 2026,
        ]));

        $response->assertOk();
        $entries = $this->readZipEntryNames($response);

        $this->assertSame(['Budi Santoso-2026-12-15.jpg'], $entries);
    }

    public function test_export_gms_foto_supports_custom_date_and_year_and_excludes_piket(): void
    {
        Storage::fake('public');

        $wakasek = User::factory()->create(['role' => 'wakasek']);
        $guruPiket = User::factory()->create(['role' => 'guru', 'name' => 'Budi Santoso']);
        $guruGms = User::factory()->create(['role' => 'guru', 'name' => 'Siti Aminah']);

        Storage::disk('public')->put('dokumentasi_piket/budi-1.jpg', 'fake-piket-image');
        Storage::disk('public')->put('absensi_gms/siti-dec.jpg', 'fake-gms-dec');
        Storage::disk('public')->put('absensi_gms/siti-nov.jpg', 'fake-gms-nov');

        $this->createPiketFotoRecord($guruPiket, '2026-12-15', 'dokumentasi_piket/budi-1.jpg', 1);

        AbsensiGms::create([
            'user_id' => $guruGms->id,
            'tanggal' => '2026-12-15',
            'waktu_absen' => '07:10:00',
            'status' => 'Hadir',
            'foto_bukti' => 'absensi_gms/siti-dec.jpg',
        ]);

        AbsensiGms::create([
            'user_id' => $guruGms->id,
            'tanggal' => '2026-11-10',
            'waktu_absen' => '07:10:00',
            'status' => 'Hadir',
            'foto_bukti' => 'absensi_gms/siti-nov.jpg',
        ]);

        // Kustom tanggal (hanya Desember)
        $customResponse = $this->actingAs($wakasek)->get(route('laporan.gms.export.foto', [
            'filter_type' => 'kustom',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]));

        $customResponse->assertOk();
        $this->assertSame(['Siti Aminah-2026-12-15.jpg'], $this->readZipEntryNames($customResponse));

        // Per tahun (November + Desember, tanpa Piket)
        $yearResponse = $this->actingAs($wakasek)->get(route('laporan.gms.export.foto', [
            'filter_type' => 'tahun',
            'filter_tahun' => 2026,
        ]));

        $yearResponse->assertOk();
        $this->assertSame(
            ['Siti Aminah-2026-11-10.jpg', 'Siti Aminah-2026-12-15.jpg'],
            $this->readZipEntryNames($yearResponse),
        );
    }

    public function test_export_foto_returns_404_when_no_photos_exist_in_period(): void
    {
        Storage::fake('public');

        $kepsek = User::factory()->create(['role' => 'kepsek']);

        $this->actingAs($kepsek)
            ->getJson(route('laporan.piket.export.foto', [
                'filter_type' => 'tahun',
                'filter_tahun' => 2025,
            ]))
            ->assertNotFound()
            ->assertJsonStructure(['message']);

        $this->actingAs($kepsek)
            ->getJson(route('laporan.gms.export.foto', [
                'filter_type' => 'bulan',
                'filter_bulan' => 1,
                'filter_tahun' => 2025,
            ]))
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    public function test_admin_cannot_access_laporan_export_foto_routes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('laporan.piket.export.foto', [
                'filter_type' => 'tahun',
                'filter_tahun' => 2026,
            ]))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('laporan.gms.export.foto', [
                'filter_type' => 'tahun',
                'filter_tahun' => 2026,
            ]))
            ->assertForbidden();
    }
}
