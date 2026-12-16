<?php

namespace App\Imports;

use App\Models\JadwalMapel;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class JadwalMapelImport implements Import, WithMultipleSheets, ToCollection
{
    public string $mode;
    public bool $validateOnly;
    public bool $skipInvalid;

    public int $totalRowsChecked = 0;
    public int $validRowsCount = 0;
    public int $invalidRowsCount = 0;
    public int $importedCount = 0;
    public int $jamAttachedCount = 0;
    public int $skippedCount = 0;

    public array $errors = [];
    public array $affectedClasses = [];
    public array $detectedTeachers = [];
    public array $detectedSubjects = [];

    // Rincian data yang tidak cocok
    public array $missingGurus = [];
    public array $missingKelass = [];
    public array $missingMapels = [];
    public array $invalidJams = [];
    public array $invalidHaris = [];

    protected array $titles = [
        's\.pd\.i', 's\.pdi', 'spdi',
        's\.pd', 'spd',
        's\.kom', 'skom',
        's\.ik', 'sik',
        's\.sos', 'ssos',
        's\.si', 'ssi',
        's\.t', 'st',
        's\.e', 'se',
        's\.ag', 'sag',
        's\.sn', 'ssn',
        's\.h', 'sh',
        'm\.pd', 'mpd',
        'm\.kom', 'mkom',
        'm\.si', 'msi',
        'm\.t', 'mt',
        'm\.m', 'mm',
        'm\.ag', 'mag',
        'drs\.', 'drs',
        'dra\.', 'dra',
        'dr\.',
        'ir\.', 'ir',
        'h\.',
        'hj\.',
        'gr\.', 'gr',
    ];

    public function __construct(string $mode = 'replace', bool $validateOnly = false, bool $skipInvalid = true)
    {
        $this->mode = in_array($mode, ['replace', 'append', 'reset']) ? $mode : 'replace';
        $this->validateOnly = $validateOnly;
        $this->skipInvalid = $skipInvalid;
    }

    /**
     * Pastikan hanya Sheet pertama (Sheet Jadwal Pelajaran) yang diproses,
     * sehingga sheet referensi (Panduan, Daftar Guru, Daftar Mapel, dll.) tidak ikut diperiksa sebagai data jadwal.
     */
    public function sheets(): array
    {
        return [
            0 => $this,
        ];
    }

    public function collection(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            $this->errors[] = 'File Excel kosong atau tidak memuat baris data.';
            return;
        }

        // 1. Cache master data
        $kelasLookup = [];
        foreach (Kelas::all() as $k) {
            $kelasLookup[$this->normalizeString($k->nama_kelas)] = $k->id;
        }

        $mapelLookup = [];
        foreach (MataPelajaran::all() as $m) {
            $mapelLookup[$this->normalizeString($m->nama_mapel)] = $m->id;
        }

        // Cache guru dengan berbagai variasi pencocokan
        $guruExactLookup = [];
        $guruCleanLookup = [];

        foreach (User::where('role', 'guru')->get() as $g) {
            $exactKey = $this->normalizeString($g->name);
            $cleanKey = $this->cleanPersonName($g->name);

            $guruExactLookup[$exactKey] = $g->id;
            if ($cleanKey !== '') {
                $guruCleanLookup[$cleanKey] = $g->id;
            }
            if ($g->email) {
                $guruExactLookup[strtolower(trim($g->email))] = $g->id;
            }
        }

        // Fallback untuk semua user
        foreach (User::all() as $u) {
            $exactKey = $this->normalizeString($u->name);
            $cleanKey = $this->cleanPersonName($u->name);

            if (!isset($guruExactLookup[$exactKey])) {
                $guruExactLookup[$exactKey] = $u->id;
            }
            if ($cleanKey !== '' && !isset($guruCleanLookup[$cleanKey])) {
                $guruCleanLookup[$cleanKey] = $u->id;
            }
        }

        $jamLookup = JamPelajaran::all()->pluck('id', 'urutan_jam')->toArray();

        $hariMap = [
            'senin' => 'Senin',
            'selasa' => 'Selasa',
            'rabu' => 'Rabu',
            'kamis' => 'Kamis',
            'jumat' => 'Jumat',
            "jum'at" => 'Jumat',
            'sabtu' => 'Sabtu',
            'minggu' => 'Minggu',
        ];

        // 2. Deteksi baris header
        $colHari = 0;
        $colKelas = 1;
        $colJam = 2;
        $colMapel = 3;
        $colGuru = 4;
        $headerIndex = null;

        foreach ($rows as $idx => $row) {
            $vals = array_values(is_array($row) ? $row : $row->toArray());
            $lowerVals = array_map(fn($v) => $this->normalizeString((string)$v), $vals);

            if (in_array('hari', $lowerVals)) {
                $headerIndex = $idx;
                foreach ($lowerVals as $colIdx => $colVal) {
                    if (str_contains($colVal, 'hari')) $colHari = $colIdx;
                    elseif (str_contains($colVal, 'kelas')) $colKelas = $colIdx;
                    elseif (str_contains($colVal, 'jam')) $colJam = $colIdx;
                    elseif (str_contains($colVal, 'mapel') || str_contains($colVal, 'pelajaran')) $colMapel = $colIdx;
                    elseif (str_contains($colVal, 'guru') || str_contains($colVal, 'pengajar')) $colGuru = $colIdx;
                }
                break;
            }
        }

        // 3. Validasi & Parsing baris data
        $validEntries = [];
        $rowNumCounter = 0;

        foreach ($rows as $idx => $row) {
            $rowNumCounter++;
            if ($headerIndex !== null && $idx <= $headerIndex) {
                continue;
            }

            $vals = array_values(is_array($row) ? $row : $row->toArray());

            $hariRaw = isset($vals[$colHari]) ? trim((string)$vals[$colHari]) : '';
            $kelasRaw = isset($vals[$colKelas]) ? trim((string)$vals[$colKelas]) : '';
            $jamRaw = isset($vals[$colJam]) ? trim((string)$vals[$colJam]) : '';
            $mapelRaw = isset($vals[$colMapel]) ? trim((string)$vals[$colMapel]) : '';
            $guruRaw = isset($vals[$colGuru]) ? trim((string)$vals[$colGuru]) : '';

            $isHariEmpty = $this->isCellEmpty($hariRaw);
            $isKelasEmpty = $this->isCellEmpty($kelasRaw);
            $isJamEmpty = $this->isCellEmpty($jamRaw);
            $isMapelEmpty = $this->isCellEmpty($mapelRaw);
            $isGuruEmpty = $this->isCellEmpty($guruRaw);

            // 1. Lewati baris jika seluruh kolom jadwal kosong
            if ($isHariEmpty && $isKelasEmpty && $isJamEmpty && $isMapelEmpty && $isGuruEmpty) {
                continue;
            }

            // 2. Lewati jika seluruh isi cell pada baris Excel ini kosong/strip (misal baris pemisah tak bertulis)
            $nonEmptyCols = array_filter($vals, fn($v) => !$this->isCellEmpty($v));
            if (empty($nonEmptyCols)) {
                continue;
            }

            // 3. Lewati baris jeda non-pelajaran (istirahat, upacara, apel, sholat, break, jam kosong)
            $nonLessonKeywords = ['istirahat', 'upacara', 'sholat', 'shalat', 'dzuhur', 'dhuhur', 'apel', 'literasi', 'break', 'kosong'];
            $mapelLower = strtolower(trim($mapelRaw));
            $isNonLesson = false;
            foreach ($nonLessonKeywords as $kw) {
                if ($kw !== '' && str_contains($mapelLower, $kw)) {
                    $isNonLesson = true;
                    break;
                }
            }
            if ($isNonLesson) {
                continue;
            }

            // 4. Lewati baris yang bukan entri jadwal (misal hanya baris header hari "SENIN" atau nomor urut tanpa mata pelajaran dan tanpa guru)
            if ($isMapelEmpty && $isGuruEmpty) {
                continue;
            }

            // 5. Lewati baris jika Hari dan Kelas tidak terisi sekaligus (misal catatan kaki atau footer keterangan)
            if ($isHariEmpty && $isKelasEmpty) {
                continue;
            }

            $this->totalRowsChecked++;
            $isRowValid = true;

            // Validasi Hari
            $hariNorm = $hariMap[strtolower($hariRaw)] ?? null;
            if (!$hariNorm) {
                $this->invalidHaris[$hariRaw][] = $rowNumCounter;
                $this->errors[] = "Baris {$rowNumCounter}: Hari '{$hariRaw}' tidak valid (pilihan: Senin-Minggu).";
                $isRowValid = false;
            }

            // Validasi Kelas
            $normKelas = $this->normalizeString($kelasRaw);
            $kelasId = $kelasLookup[$normKelas] ?? null;
            if (!$kelasId) {
                $this->missingKelass[$kelasRaw][] = $rowNumCounter;
                $this->errors[] = "Baris {$rowNumCounter}: Kelas '{$kelasRaw}' tidak ditemukan di database.";
                $isRowValid = false;
            }

            // Validasi Jam Ke
            $jamNums = $this->parseJamNumbers($jamRaw);
            if (empty($jamNums)) {
                $this->invalidJams[$jamRaw ?: '-'][] = $rowNumCounter;
                $this->errors[] = "Baris {$rowNumCounter}: Jam Ke '{$jamRaw}' kosong atau format tidak sesuai.";
                $isRowValid = false;
            } else {
                $jamIds = [];
                $invalidJamsList = [];
                foreach ($jamNums as $jNum) {
                    if (isset($jamLookup[$jNum])) {
                        $jamIds[] = $jamLookup[$jNum];
                    } else {
                        $invalidJamsList[] = $jNum;
                    }
                }
                if (!empty($invalidJamsList)) {
                    $jamStr = implode(', ', $invalidJamsList);
                    $this->invalidJams[$jamStr][] = $rowNumCounter;
                    $this->errors[] = "Baris {$rowNumCounter}: Jam ke-{$jamStr} tidak terdaftar di sistem Jam Pelajaran.";
                    $isRowValid = false;
                }
            }

            // Validasi Mata Pelajaran
            $normMapel = $this->normalizeString($mapelRaw);
            $mapelId = $mapelLookup[$normMapel] ?? null;
            if (!$mapelId) {
                $this->missingMapels[$mapelRaw][] = $rowNumCounter;
                $this->errors[] = "Baris {$rowNumCounter}: Mata Pelajaran '{$mapelRaw}' tidak ditemukan di database.";
                $isRowValid = false;
            }

            // Validasi Guru (Multi-tier: Exact -> Cleaned -> Partial)
            $normGuru = $this->normalizeString($guruRaw);
            $cleanGuru = $this->cleanPersonName($guruRaw);

            $guruId = $guruExactLookup[$normGuru] ?? null;
            if (!$guruId && $cleanGuru !== '') {
                $guruId = $guruCleanLookup[$cleanGuru] ?? null;
            }

            if (!$guruId && $cleanGuru !== '') {
                // Coba pencarian partial jika nama sedikit berbeda
                foreach ($guruCleanLookup as $dbCleanName => $id) {
                    if (str_contains($dbCleanName, $cleanGuru) || str_contains($cleanGuru, $dbCleanName)) {
                        $guruId = $id;
                        break;
                    }
                }
            }

            if (!$guruId) {
                $this->missingGurus[$guruRaw][] = $rowNumCounter;
                $this->errors[] = "Baris {$rowNumCounter}: Guru '{$guruRaw}' tidak ditemukan di sistem.";
                $isRowValid = false;
            }

            if (!$isRowValid) {
                $this->invalidRowsCount++;
                $this->skippedCount++;
                continue;
            }

            // Jika baris valid
            $this->validRowsCount++;

            if (!in_array($guruRaw, $this->detectedTeachers)) {
                $this->detectedTeachers[] = $guruRaw;
            }
            if (!in_array($mapelRaw, $this->detectedSubjects)) {
                $this->detectedSubjects[] = $mapelRaw;
            }
            if (!in_array($kelasRaw, $this->affectedClasses)) {
                $this->affectedClasses[] = $kelasRaw;
            }

            $validEntries[$kelasId][$hariNorm][] = [
                'mata_pelajaran_id' => $mapelId,
                'guru_id' => $guruId,
                'jam_ids' => $jamIds,
                'kelas_nama' => $kelasRaw,
            ];
        }

        // Jika hanya mode validasi (dry-run) atau tidak ada baris yang valid, berhenti di sini
        if ($this->validateOnly || empty($validEntries)) {
            return;
        }

        // Jika skipInvalid bernilai false dan terdapat error, batalkan penyimpanan
        if (!$this->skipInvalid && !empty($this->errors)) {
            return;
        }

        // 4. Eksekusi penyimpanan ke Database (DB Transaction)
        DB::transaction(function () use ($validEntries) {
            // Mode 'reset': kosongkan seluruh relasi jam pelajaran
            if ($this->mode === 'reset') {
                $allJadwals = JadwalMapel::all();
                foreach ($allJadwals as $jm) {
                    $jm->jamPelajarans()->detach();
                }
            }

            foreach ($validEntries as $kelasId => $days) {
                foreach ($days as $hari => $items) {
                    $kelasNama = $items[0]['kelas_nama'] ?? ('Kelas ID ' . $kelasId);
                    if (!in_array($kelasNama, $this->affectedClasses)) {
                        $this->affectedClasses[] = $kelasNama;
                    }

                    // Mode 'replace': putuskan jam pelajaran lama untuk kelas & hari ini saja
                    if ($this->mode === 'replace') {
                        $existingJadwals = JadwalMapel::where('kelas_id', $kelasId)
                            ->where('hari', $hari)
                            ->get();

                        foreach ($existingJadwals as $ex) {
                            $ex->jamPelajarans()->detach();
                        }
                    }

                    // Kelompokkan berdasarkan kombinasi mapel & guru
                    $grouped = [];
                    foreach ($items as $item) {
                        $key = $item['mata_pelajaran_id'] . '_' . $item['guru_id'];
                        if (!isset($grouped[$key])) {
                            $grouped[$key] = [
                                'mata_pelajaran_id' => $item['mata_pelajaran_id'],
                                'guru_id' => $item['guru_id'],
                                'jam_ids' => [],
                            ];
                        }
                        foreach ($item['jam_ids'] as $jId) {
                            if (!in_array($jId, $grouped[$key]['jam_ids'])) {
                                $grouped[$key]['jam_ids'][] = $jId;
                            }
                        }
                    }

                    // Simpan jadwal dan hubungkan jam_pelajaran
                    foreach ($grouped as $g) {
                        $jadwal = JadwalMapel::firstOrCreate([
                            'kelas_id' => $kelasId,
                            'hari' => $hari,
                            'mata_pelajaran_id' => $g['mata_pelajaran_id'],
                            'guru_id' => $g['guru_id'],
                        ]);

                        $jadwal->jamPelajarans()->syncWithoutDetaching($g['jam_ids']);
                        $this->importedCount++;
                        $this->jamAttachedCount += count($g['jam_ids']);
                    }

                    // Bersihkan baris jadwal kosong yang tidak memiliki riwayat rekap kehadiran
                    if (in_array($this->mode, ['replace', 'reset'], true)) {
                        JadwalMapel::where('kelas_id', $kelasId)
                            ->where('hari', $hari)
                            ->doesntHave('jamPelajarans')
                            ->doesntHave('rekapKehadirans')
                            ->delete();
                    }
                }
            }

            if ($this->mode === 'reset') {
                JadwalMapel::doesntHave('jamPelajarans')
                    ->doesntHave('rekapKehadirans')
                    ->delete();
            }
        });
    }

    /**
     * Ringkasan hasil validasi untuk response JSON / preview
     */
    public function getValidationSummary(): array
    {
        return [
            'total_rows' => $this->totalRowsChecked,
            'valid_rows' => $this->validRowsCount,
            'invalid_rows' => $this->invalidRowsCount,
            'is_all_valid' => empty($this->errors),
            'affected_classes' => array_values($this->affectedClasses),
            'detected_teachers_count' => count($this->detectedTeachers),
            'detected_subjects_count' => count($this->detectedSubjects),
            'missing_gurus' => collect($this->missingGurus)->map(fn($rows, $name) => [
                'name' => $name,
                'rows' => $rows,
            ])->values()->all(),
            'missing_kelass' => collect($this->missingKelass)->map(fn($rows, $name) => [
                'name' => $name,
                'rows' => $rows,
            ])->values()->all(),
            'missing_mapels' => collect($this->missingMapels)->map(fn($rows, $name) => [
                'name' => $name,
                'rows' => $rows,
            ])->values()->all(),
            'invalid_jams' => collect($this->invalidJams)->map(fn($rows, $jam) => [
                'jam' => (string) $jam,
                'rows' => $rows,
            ])->values()->all(),
            'invalid_haris' => collect($this->invalidHaris)->map(fn($rows, $hari) => [
                'hari' => (string) $hari,
                'rows' => $rows,
            ])->values()->all(),
            'sample_errors' => array_slice($this->errors, 0, 15),
            'all_errors_count' => count($this->errors),
        ];
    }

    /**
     * Memeriksa apakah nilai cell dianggap kosong / tidak ada isinya
     */
    protected function isCellEmpty($val): bool
    {
        if ($val === null) {
            return true;
        }
        $str = (string) $val;
        // Bersihkan whitespace standar dan unicode (nbsp, zero-width space)
        $cleaned = preg_replace('/[\s\x{00a0}\x{200b}]+/u', '', $str);
        return $cleaned === '' || $cleaned === '-';
    }

    /**
     * Normalisasi string (trim, lowercase, spasi ganda)
     */
    protected function normalizeString(string $str): string
    {
        $str = strtolower(trim($str));
        $str = preg_replace('/[\s\x{00a0}\x{200b}]+/u', ' ', $str);
        return trim((string) preg_replace('/\s+/', ' ', $str));
    }

    /**
     * Pembersihan gelar akademik, tanda baca, dan anotasi tambahan dari nama orang
     */
    protected function cleanPersonName(string $name): string
    {
        $name = $this->normalizeString($name);
        // Hapus teks dalam tanda kurung, misal (Honorer), (GTT), (Mapel)
        $name = preg_replace('/\([^)]*\)/', ' ', $name);
        // Ganti koma dan titik koma dengan spasi
        $name = str_replace([',', ';', '_', '-'], ' ', $name);
        $pattern = '/\b(' . implode('|', $this->titles) . ')\b/i';
        $cleaned = (string) preg_replace($pattern, ' ', $name);
        $cleaned = (string) preg_replace('/[,.\-_]/', ' ', $cleaned);
        $cleaned = (string) preg_replace('/\s+/', ' ', $cleaned);
        return trim($cleaned);
    }

    /**
     * Parse string jam pelajaran menjadi daftar urutan_jam
     * Mendukung:
     * - Angka tunggal: 1, "1"
     * - Rentang tanda hubung (dash, en-dash, em-dash, tilde, titik dua): "1-5", "1 - 5", "1–5", "1—5", "1~5", "1..5"
     * - Daftar dipisah koma / spasi: "1,2,3,4,5", "1, 2, 3, 4, 5", "1 2 3 4 5", "1 dan 2", "1 & 2"
     * - Rentang teks: "1 s/d 5", "1 sd 5", "1 sampai 5", "1 hingga 5"
     * - Kombinasi: "1, 2-4, 5", "1-2, 4-5"
     * - Prefiks: "Jam 1-5", "Jam ke 1 s/d 5", "Jam ke-1 s/d ke-5"
     * - Otomatis mendeteksi jika Excel mengubah "1-5" atau "1-3" menjadi tanggal serial (misal 46143 / 1-May)
     */
    protected function parseJamNumbers($raw): array
    {
        if ($raw === null) {
            return [];
        }

        // 1. Tangani jika Excel mengubah "1-5" atau "1-3" menjadi serial number tanggal (misal 40000 - 60000)
        if (is_numeric($raw) && (float)$raw >= 40000 && (float)$raw <= 60000) {
            try {
                $dt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$raw);
                $day = (int) $dt->format('j');
                $month = (int) $dt->format('n');
                if ($day >= 1 && $day <= 15 && $month >= 1 && $month <= 15 && $day !== $month) {
                    $start = min($day, $month);
                    $end = max($day, $month);
                    return range($start, $end);
                }
            } catch (\Throwable $e) {
                // Lanjut ke parsing teks biasa jika gagal
            }
        }

        // Jika angka murni tunggal yang wajar untuk jam pelajaran (misal 1 s/d 30)
        if (is_numeric($raw)) {
            $num = (int) $raw;
            if ($num >= 1 && $num <= 30) {
                return [$num];
            }
        }

        $str = (string) $raw;

        // 2. Normalisasi string
        $str = preg_replace('/[\s\x{00a0}\x{200b}]+/u', ' ', $str);

        // Hapus teks "jam", "ke", "jam ke", "jam ke-"
        $str = preg_replace('/jam\s*ke\s*[-:]?\s*/i', ' ', $str);
        $str = preg_replace('/jam\s*/i', ' ', $str);
        $str = preg_replace('/ke\s*[-:]?\s*/i', ' ', $str);

        // Tangani jika string berupa nama bulan bahasa Inggris/Indonesia akibat formatting Excel (misal "1-May", "01-Mei")
        $monthMap = [
            'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'mei' => 5,
            'jun' => 6, 'jul' => 7, 'aug' => 8, 'agu' => 8, 'agt' => 8, 'sep' => 9,
            'oct' => 10, 'okt' => 10, 'nov' => 11, 'dec' => 12, 'des' => 12
        ];
        foreach ($monthMap as $mName => $mNum) {
            if (preg_match('/^(\d{1,2})\s*[-–—\/]\s*' . $mName . '.*$/i', trim($str), $mMatch)) {
                $d = (int) $mMatch[1];
                if ($d >= 1 && $d <= 15) {
                    $start = min($d, $mNum);
                    $end = max($d, $mNum);
                    return range($start, $end);
                }
            }
        }

        // 3. Ubah semua jenis variasi penghubung rentang menjadi standar '-'
        // Variasi en-dash (\xe2\x80\x93), em-dash (\xe2\x80\x94), tilde (~), sampai, hingga, s/d, sd, s.d., ..
        $str = preg_replace('/\s*(?:s\/?d\.?|sampai|hingga)\s*/i', '-', $str);
        $str = preg_replace('/[–—~]/u', '-', $str);
        $str = preg_replace('/\s*[-]+\s*/', '-', $str);
        $str = preg_replace('/\.{2,}/', '-', $str);

        // Ubah pemisah kata "dan", "&" menjadi koma
        $str = preg_replace('/\s*(?:dan|&)\s*/i', ',', $str);

        $str = trim((string) $str);
        if ($str === '') {
            return [];
        }

        $result = [];

        // 4. Pisahkan berdasarkan koma, titik koma, slash
        $parts = preg_split('/[,;\/]+/', $str);

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            // A. Cek rentang angka: misal "1-5", "1 - 5", "01-05"
            if (preg_match('/^(\d+)\s*[-]\s*(\d+)$/', $part, $matches)) {
                $start = (int) $matches[1];
                $end = (int) $matches[2];
                if ($start <= $end) {
                    for ($i = $start; $i <= $end; $i++) {
                        $result[] = $i;
                    }
                } else {
                    for ($i = $end; $i <= $start; $i++) {
                        $result[] = $i;
                    }
                }
            }
            // B. Cek angka tunggal murni: misal "1"
            elseif (is_numeric($part)) {
                $result[] = (int) $part;
            }
            // C. Cek jika dipisahkan oleh spasi saja: misal "1 2 3 4 5"
            elseif (preg_match('/^\d+(\s+\d+)+$/', $part)) {
                $subNums = preg_split('/\s+/', $part);
                foreach ($subNums as $sn) {
                    if (is_numeric($sn)) {
                        $result[] = (int) $sn;
                    }
                }
            }
        }

        sort($result);
        return array_values(array_unique($result));
    }
}
