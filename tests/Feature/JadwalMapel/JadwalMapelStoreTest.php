<?php

namespace Tests\Feature\JadwalMapel;

use App\Models\JadwalMapel;
use App\Models\JamPelajaran;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\TingkatKelas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JadwalMapelStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_jadwal_mapel_twice_does_not_create_duplicate_rows_or_empty_orphans(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $guru = User::factory()->create(['role' => 'guru']);
        $jurusan = Jurusan::create(['nama_jurusan' => 'TKJ']);
        $tingkat = TingkatKelas::create(['nama_tingkat' => 'XI']);
        $kelas = Kelas::create([
            'nama_kelas' => 'XI TKJ 1',
            'jurusan_id' => $jurusan->id,
            'tingkat_kelas_id' => $tingkat->id,
        ]);
        $mapelA = MataPelajaran::create(['nama_mapel' => 'Matematika']);
        $mapelB = MataPelajaran::create(['nama_mapel' => 'Bahasa Indonesia']);
        $jam1 = JamPelajaran::create(['urutan_jam' => 1, 'waktu_mulai' => '07:00:00', 'waktu_selesai' => '07:45:00']);
        $jam2 = JamPelajaran::create(['urutan_jam' => 2, 'waktu_mulai' => '07:45:00', 'waktu_selesai' => '08:30:00']);

        $payload = [
            'kelas_id' => $kelas->id,
            'hari' => 'Senin',
            'jadwal' => [
                ['jam_pelajaran_id' => $jam1->id, 'mata_pelajaran_id' => $mapelA->id, 'guru_id' => $guru->id],
                ['jam_pelajaran_id' => $jam2->id, 'mata_pelajaran_id' => $mapelA->id, 'guru_id' => $guru->id],
            ],
        ];

        // Simpan 2 kali berturut-turut dengan data yang sama
        $this->actingAs($admin)->post(route('jadwal-mapel.store'), $payload)->assertRedirect(route('jadwal-mapel.index'));
        $this->actingAs($admin)->post(route('jadwal-mapel.store'), $payload)->assertRedirect(route('jadwal-mapel.index'));

        $this->assertSame(1, JadwalMapel::where('kelas_id', $kelas->id)->where('hari', 'Senin')->count());
        $saved = JadwalMapel::with('jamPelajarans')->first();
        $this->assertEqualsCanonicalizing([$jam1->id, $jam2->id], $saved->jamPelajarans->pluck('id')->all());

        // Ganti mapel pada slot yang sama -> baris lama yang tidak terpakai harus dibersihkan
        $updatedPayload = [
            'kelas_id' => $kelas->id,
            'hari' => 'Senin',
            'jadwal' => [
                ['jam_pelajaran_id' => $jam1->id, 'mata_pelajaran_id' => $mapelB->id, 'guru_id' => $guru->id],
                ['jam_pelajaran_id' => $jam2->id, 'mata_pelajaran_id' => null, 'guru_id' => null],
            ],
        ];

        $this->actingAs($admin)->post(route('jadwal-mapel.store'), $updatedPayload)->assertRedirect(route('jadwal-mapel.index'));

        $this->assertSame(1, JadwalMapel::where('kelas_id', $kelas->id)->where('hari', 'Senin')->count());
        $this->assertDatabaseMissing('jadwal_mapels', [
            'kelas_id' => $kelas->id,
            'hari' => 'Senin',
            'mata_pelajaran_id' => $mapelA->id,
        ]);

        $remaining = JadwalMapel::with('jamPelajarans')->first();
        $this->assertSame($mapelB->id, $remaining->mata_pelajaran_id);
        $this->assertSame([$jam1->id], $remaining->jamPelajarans->pluck('id')->all());
    }
}
