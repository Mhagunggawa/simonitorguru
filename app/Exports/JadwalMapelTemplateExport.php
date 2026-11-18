<?php

namespace App\Exports;

use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\User;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class JadwalMapelTemplateExport implements Export, WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new JadwalMapelTemplateSheet(),
            new JadwalMapelPanduanSheet(),
            new JadwalMapelKelasSheet(),
            new JadwalMapelMapelSheet(),
            new JadwalMapelGuruSheet(),
            new JadwalMapelJamSheet(),
        ];
    }
}

/**
 * Sheet 1: Template Utama yang diisi oleh pengguna
 */
class JadwalMapelTemplateSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function title(): string
    {
        return 'Template Jadwal';
    }

    public function headings(): array
    {
        return [
            'Hari',
            'Nama Kelas',
            'Jam Ke',
            'Mata Pelajaran',
            'Nama Guru',
        ];
    }

    public function array(): array
    {
        // Ambil contoh data nyata jika ada
        $sampleKelas = Kelas::orderBy('nama_kelas')->first()?->nama_kelas ?? 'X RPL 1';
        $sampleMapels = MataPelajaran::orderBy('nama_mapel')->take(2)->pluck('nama_mapel')->toArray();
        $sampleGurus = User::where('role', 'guru')->orderBy('name')->take(2)->pluck('name')->toArray();

        $mapel1 = $sampleMapels[0] ?? 'Matematika';
        $mapel2 = $sampleMapels[1] ?? 'Bahasa Inggris';
        $guru1 = $sampleGurus[0] ?? 'Guru Satu, S.Pd.';
        $guru2 = $sampleGurus[1] ?? 'Guru Dua, S.Pd.';

        return [
            ['Senin', $sampleKelas, '1, 2', $mapel1, $guru1],
            ['Senin', $sampleKelas, '3, 4', $mapel2, $guru2],
            ['Selasa', $sampleKelas, '1-3', $mapel1, $guru1],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '79AE6F'], // Theme Green
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }
}

/**
 * Sheet 2: Petunjuk Format Pengisian
 */
class JadwalMapelPanduanSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function title(): string
    {
        return 'Petunjuk Pengisian';
    }

    public function headings(): array
    {
        return [
            'Kolom',
            'Keterangan & Format',
            'Contoh Pengisian',
        ];
    }

    public function array(): array
    {
        return [
            [
                'Hari',
                'Wajib diisi. Pilihan: Senin, Selasa, Rabu, Kamis, Jumat, Sabtu, Minggu.',
                'Senin',
            ],
            [
                'Nama Kelas',
                'Wajib diisi. Harus sesuai persis dengan nama kelas pada sheet "Daftar Kelas".',
                'X DKV 1',
            ],
            [
                'Jam Ke',
                'Wajib diisi. Mendukung format rentang (1-5), daftar koma (1, 2, 3, 4, 5), atau s/d (1 s/d 5). Sistem otomatis mengekspansi dan menghubungkan seluruh jam pelajaran terkait.',
                '1-5 atau 1, 2, 3, 4, 5',
            ],
            [
                'Mata Pelajaran',
                'Wajib diisi. Harus sesuai dengan nama mata pelajaran pada sheet "Daftar Mapel".',
                'BING',
            ],
            [
                'Nama Guru',
                'Wajib diisi. Nama lengkap atau email guru yang terdaftar pada sheet "Daftar Guru".',
                'ERVIN RAHMAN, S.PD',
            ],
            [
                'Catatan Penting',
                'Anda dapat menyalin nama kelas, mapel, dan guru langsung dari sheet referensi terkait untuk menghindari salah ketik.',
                '-',
            ],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1E293B'], // Dark slate
                ],
            ],
        ];
    }
}

/**
 * Sheet 3: Referensi Daftar Kelas
 */
class JadwalMapelKelasSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function title(): string
    {
        return 'Daftar Kelas';
    }

    public function headings(): array
    {
        return ['No', 'Nama Kelas', 'Jurusan'];
    }

    public function array(): array
    {
        $kelasList = Kelas::with('jurusan')->orderBy('nama_kelas')->get();
        $rows = [];
        $no = 1;
        foreach ($kelasList as $k) {
            $rows[] = [
                $no++,
                $k->nama_kelas,
                $k->jurusan->nama_jurusan ?? '-',
            ];
        }
        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '334155']],
            ],
        ];
    }
}

/**
 * Sheet 4: Referensi Daftar Mata Pelajaran
 */
class JadwalMapelMapelSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function title(): string
    {
        return 'Daftar Mapel';
    }

    public function headings(): array
    {
        return ['No', 'Nama Mata Pelajaran'];
    }

    public function array(): array
    {
        $mapels = MataPelajaran::orderBy('nama_mapel')->get();
        $rows = [];
        $no = 1;
        foreach ($mapels as $m) {
            $rows[] = [
                $no++,
                $m->nama_mapel,
            ];
        }
        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '334155']],
            ],
        ];
    }
}

/**
 * Sheet 5: Referensi Daftar Guru
 */
class JadwalMapelGuruSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function title(): string
    {
        return 'Daftar Guru';
    }

    public function headings(): array
    {
        return ['No', 'Nama Guru', 'Email', 'Status Pegawai'];
    }

    public function array(): array
    {
        $gurus = User::where('role', 'guru')->orderBy('name')->get();
        $rows = [];
        $no = 1;
        foreach ($gurus as $g) {
            $rows[] = [
                $no++,
                $g->name,
                $g->email,
                strtoupper($g->status_pegawai ?? '-'),
            ];
        }
        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '334155']],
            ],
        ];
    }
}

/**
 * Sheet 6: Referensi Daftar Jam Pelajaran
 */
class JadwalMapelJamSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function title(): string
    {
        return 'Daftar Jam';
    }

    public function headings(): array
    {
        return ['Jam Ke', 'Waktu Mulai', 'Waktu Selesai'];
    }

    public function array(): array
    {
        $jams = JamPelajaran::orderBy('urutan_jam')->get();
        $rows = [];
        foreach ($jams as $j) {
            $rows[] = [
                $j->urutan_jam,
                substr($j->waktu_mulai, 0, 5),
                substr($j->waktu_selesai, 0, 5),
            ];
        }
        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '334155']],
            ],
        ];
    }
}
