<?php

namespace App\Exports;

use App\Models\JadwalMapel;
use App\Models\Kelas;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class JadwalMapelExport implements Export, FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithTitle
{
    protected ?int $kelasId;

    public function __construct(?int $kelasId = null)
    {
        $this->kelasId = $kelasId;
    }

    public function collection(): \Illuminate\Support\Enumerable
    {
        $query = JadwalMapel::with(['kelas', 'mataPelajaran', 'guru', 'jamPelajarans']);

        if ($this->kelasId) {
            $query->where('kelas_id', $this->kelasId);
        }

        $dayOrder = [
            'Senin' => 1,
            'Selasa' => 2,
            'Rabu' => 3,
            'Kamis' => 4,
            'Jumat' => 5,
            'Sabtu' => 6,
            'Minggu' => 7,
        ];

        $jadwals = $query->get()->sortBy(function ($item) use ($dayOrder) {
            $dayWeight = $dayOrder[$item->hari] ?? 99;
            $classWeight = $item->kelas->nama_kelas ?? '';
            $firstJam = $item->jamPelajarans->min('urutan_jam') ?? 99;
            return sprintf('%02d_%s_%02d', $dayWeight, $classWeight, $firstJam);
        });

        return $jadwals->map(function ($jadwal) {
            $jamList = $jadwal->jamPelajarans->sortBy('urutan_jam')->pluck('urutan_jam')->implode(', ');

            return [
                'hari' => $jadwal->hari,
                'kelas' => $jadwal->kelas->nama_kelas ?? '-',
                'jam_ke' => $jamList ?: '-',
                'mapel' => $jadwal->mataPelajaran->nama_mapel ?? '-',
                'guru' => $jadwal->guru->name ?? '-',
            ];
        });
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

    public function title(): string
    {
        if ($this->kelasId) {
            $kelas = Kelas::find($this->kelasId);
            return 'Jadwal ' . ($kelas->nama_kelas ?? 'Kelas');
        }
        return 'Data Jadwal Mapel';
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
