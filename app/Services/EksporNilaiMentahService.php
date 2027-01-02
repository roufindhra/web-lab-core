<?php

namespace App\Services;

use App\Models\Mahasiswa;
use App\Models\Praktikum;
use App\Models\PraktikumNilai;
use App\Models\PraktikumPertemuan;
use App\Models\PraktikumUjian;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class EksporNilaiMentahService
{
    private const HEADER_FILL = 'FF0E7490';

    private const SUBHEADER_FILL = 'FFE0F2FE';

    private const HEADER_TEXT = 'FFFFFFFF';

    public function __construct(private readonly UjianPenilaianService $ujian) {}

    /**
     * @return array{filename: string, content: string}
     */
    public function buat(Praktikum $praktikum): array
    {
        $mahasiswa = $this->mahasiswa($praktikum);
        $pertemuan = $praktikum->pertemuan()
            ->with('materi:id,materi_nama')
            ->orderBy('nomor')
            ->get();
        $ujianList = $praktikum->ujian()->orderBy('created_at')->get();

        $spreadsheet = new Spreadsheet;
        $this->isiInfo($spreadsheet, $praktikum, $mahasiswa, $pertemuan, $ujianList);
        $this->isiRekap($spreadsheet, $praktikum, $mahasiswa, $pertemuan, $ujianList);

        foreach ($ujianList as $ujian) {
            $this->isiSheetUjian($spreadsheet, $praktikum, $ujian);
        }

        $this->isiSheetPertemuan($spreadsheet, $pertemuan, $mahasiswa);

        $spreadsheet->setActiveSheetIndex(1);

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $content = (string) ob_get_clean();
        $spreadsheet->disconnectWorksheets();

        $nama = trim(preg_replace('/[\\\\\\/:*?"<>|]/', '-', $praktikum->praktikum_label) ?: 'Praktikum');
        $tanggal = now()->format('Ymd_Hi');

        return [
            'filename' => "Nilai_{$praktikum->praktikum_slug}_{$tanggal}.xlsx",
            'content' => $content,
        ];
    }

    /**
     * @return Collection<int, array{id: int, nim: int, nama: string, kelompok: string, plug: string}>
     */
    private function mahasiswa(Praktikum $praktikum): Collection
    {
        $slug = $praktikum->praktikum_slug;

        return Mahasiswa::query()
            ->orderBy('nim')
            ->get()
            ->map(function (Mahasiswa $item) use ($slug): array {
                $kelompok = trim((string) (($item->praktikum_kelompok ?? [])[$slug] ?? ''));

                return [
                    'id' => $item->id,
                    'nim' => $item->nim,
                    'nama' => $item->nama,
                    'kelompok' => $kelompok,
                    'plug' => (string) (($item->praktikum_plug ?? [])[$slug] ?? ''),
                ];
            })
            ->filter(fn (array $item): bool => $item['plug'] !== '')
            ->values();
    }

    private function isiInfo(
        Spreadsheet $spreadsheet,
        Praktikum $praktikum,
        Collection $mahasiswa,
        Collection $pertemuan,
        Collection $ujianList,
    ): void {
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Info');

        $rows = [
            ['Praktikum', $praktikum->praktikum_label],
            ['Semester', $praktikum->semester],
            ['Tanggal Ekspor', now()->format('d-m-Y H:i')],
            ['Jumlah Mahasiswa', $mahasiswa->count()],
            ['Jumlah Pertemuan', $pertemuan->count()],
            ['Jumlah Ujian', $ujianList->count()],
            ['Plug', $praktikum->jadwal()->orderBy('plug')->pluck('plug')->implode(', ')],
        ];

        $sheet->setCellValue('A1', 'Ekspor Data Mentah Nilai Praktikum');
        $sheet->mergeCells('A1:B1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        foreach ($rows as $index => $row) {
            $line = $index + 3;
            $sheet->setCellValue("A{$line}", $row[0]);
            $sheet->setCellValue("B{$line}", $row[1]);
            $sheet->getStyle("A{$line}")->getFont()->setBold(true);
        }

        $sheet->getColumnDimension('A')->setWidth(24);
        $sheet->getColumnDimension('B')->setWidth(60);
    }

    private function isiRekap(
        Spreadsheet $spreadsheet,
        Praktikum $praktikum,
        Collection $mahasiswa,
        Collection $pertemuan,
        Collection $ujianList,
    ): void {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Rekap Nilai');

        $nilaiPertemuan = PraktikumNilai::query()
            ->whereIn('pertemuan_id', $pertemuan->pluck('id'))
            ->get()
            ->groupBy('mahasiswa_id');

        $headers = ['No', 'NIM', 'Nama', 'Kelompok', 'Plug'];
        $detailPertemuan = [];
        foreach ($pertemuan as $item) {
            $parameter = collect($item->parameter ?? [])
                ->filter(fn (mixed $p): bool => is_array($p) && isset($p['nama']))
                ->values();
            foreach ($parameter as $param) {
                $headers[] = 'M'.$item->nomor.' · '.$param['nama'].' ('.(int) ($param['bobot'] ?? 0).'%)';
                $detailPertemuan[] = [$item->id, (string) $param['nama']];
            }
            $headers[] = 'M'.$item->nomor.' Total';
            $detailPertemuan[] = [$item->id, null];
        }

        $detailUjian = [];
        $nilaiUjianAll = [];
        foreach ($ujianList as $ujian) {
            $komponen = $this->ujian->normalisasiKomponen($ujian->komponen ?? []);
            $nilaiUjianAll[$ujian->id] = $this->ujian->nilaiMahasiswa($praktikum, $ujian);
            foreach ($komponen as $item) {
                $headers[] = $ujian->nama.' · '.$item['label'].' ('.(int) $item['bobot'].'%)';
                $detailUjian[] = [$ujian->id, $item];
            }
        }

        foreach ($headers as $index => $label) {
            $col = $index + 1;
            $sheet->setCellValue([$col, 1], $label);
            $cell = $sheet->getCell([$col, 1]);
            $cell->getStyle()->getFont()->setBold(true)->getColor()->setARGB(self::HEADER_TEXT);
            $cell->getStyle()->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB(self::HEADER_FILL);
            $cell->getStyle()->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);
            $sheet->getStyle([$col, 1])->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        }

        $row = 2;
        foreach ($mahasiswa as $index => $item) {
            $col = 1;
            foreach ([$index + 1, $item['nim'], $item['nama'], $item['kelompok'], $item['plug']] as $value) {
                $sheet->setCellValue([$col++, $row], $value);
            }

            $rowsPertemuan = $nilaiPertemuan->get($item['id'])?->keyBy('pertemuan_id') ?? collect();
            foreach ($detailPertemuan as [$pertemuanId, $namaParam]) {
                if ($namaParam !== null) {
                    $nilai = $rowsPertemuan->get($pertemuanId)?->nilai ?? [];
                    $sheet->setCellValue([$col++, $row], $nilai[$namaParam] ?? null);
                } else {
                    $pertemuanItem = $pertemuan->firstWhere('id', $pertemuanId);
                    $baris = $rowsPertemuan->get($pertemuanId)?->nilai ?? [];
                    $sheet->setCellValue([$col++, $row], $pertemuanItem ? $this->totalPertemuan($pertemuanItem, $baris) : null);
                }
            }

            foreach ($detailUjian as [$ujianId, $komponen]) {
                $raw = $nilaiUjianAll[$ujianId][$item['id']][$komponen['key']] ?? null;
                $sheet->setCellValue([$col++, $row], $raw);
            }

            $row++;
        }

        $sheet->freezePane('F2');
        $sheet->getRowDimension(1)->setRowHeight(34);
        foreach (range(1, count($headers)) as $col) {
            $sheet->getColumnDimensionByColumn($col)->setWidth($col <= 5 ? 14 : 16);
        }
        foreach (range(1, $row - 1) as $baris) {
            foreach (range(1, count($headers)) as $kolom) {
                $sheet->getStyle([$kolom, $baris])->getAlignment()
                    ->setVertical(Alignment::VERTICAL_CENTER);
            }
        }
    }

    private function totalPertemuan(PraktikumPertemuan $pertemuan, array $nilai): ?float
    {
        $total = 0.0;
        $bobot = 0.0;

        foreach ($pertemuan->parameter ?? [] as $item) {
            if (! is_array($item) || ! is_numeric($item['bobot'] ?? null)) {
                continue;
            }

            $raw = $nilai[(string) ($item['nama'] ?? '')] ?? null;
            $bobotItem = (float) $item['bobot'];

            if ($bobotItem <= 0 || ! is_numeric($raw)) {
                continue;
            }

            $total += max(0.0, min(100.0, (float) $raw)) * $bobotItem;
            $bobot += $bobotItem;
        }

        return $bobot > 0 ? round($total / $bobot, 2) : null;
    }

    private function isiSheetUjian(
        Spreadsheet $spreadsheet,
        Praktikum $praktikum,
        PraktikumUjian $ujian,
    ): void {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($this->namaSheet($ujian->nama, $spreadsheet));

        $sheet->setCellValue('A1', $ujian->nama);
        $sheet->mergeCells('A1:F1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', 'Tipe: '.strtoupper($ujian->tipe).' · Plug: '.($ujian->plug ?? 'Semua plug').' · Status: '.$ujian->status);

        $row = 4;
        $hasil = $this->ujian->sheet($praktikum, $ujian);

        foreach ($hasil['sections'] as $section) {
            $sheet->setCellValue("A{$row}", $section['judul']);
            $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(12);
            $row++;

            $header = ['Entitas', 'Info'];
            foreach ($section['komponen'] as $komponen) {
                $header[] = $komponen['label'].' ('.(int) $komponen['bobot'].'%)';
            }
            $header[] = 'Subtotal';
            $header[] = 'Status';

            foreach ($header as $colIndex => $label) {
                $col = $colIndex + 1;
                $sheet->setCellValue([$col, $row], $label);
                $sheet->getStyle([$col, $row])->getFont()->setBold(true)->getColor()->setARGB(self::HEADER_TEXT);
                $sheet->getStyle([$col, $row])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::HEADER_FILL);
                $sheet->getStyle([$col, $row])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
            }
            $row++;

            foreach ($section['baris'] as $baris) {
                $sheet->setCellValue([1, $row], $baris['label']);
                $sheet->setCellValue([2, $row], $baris['sublabel']);
                $col = 3;
                $tampilan = (array) ($baris['tampilan'] ?? []);
                foreach ($section['komponen'] as $komponen) {
                    $sheet->setCellValue([$col++, $row], $tampilan['komponen:'.$komponen['id']] ?? '');
                }
                $sheet->setCellValue([$col++, $row], $baris['subtotal']);
                $sheet->setCellValue([$col, $row], $baris['status']);
                $row++;
            }

            $row += 2;
        }
    }

    private function isiSheetPertemuan(
        Spreadsheet $spreadsheet,
        Collection $pertemuan,
        Collection $mahasiswa,
    ): void {
        if ($pertemuan->isEmpty()) {
            return;
        }

        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Pertemuan');
        $nilaiPertemuan = PraktikumNilai::query()
            ->whereIn('pertemuan_id', $pertemuan->pluck('id'))
            ->get()
            ->groupBy('mahasiswa_id');

        $row = 1;
        foreach ($pertemuan as $item) {
            $parameter = collect($item->parameter ?? [])
                ->filter(fn (mixed $p): bool => is_array($p) && isset($p['nama']))
                ->values();

            $sheet->setCellValue([1, $row], 'M'.$item->nomor.' — '.($item->materi?->materi_nama ?? 'Pertemuan '.$item->nomor));
            $sheet->getStyle([1, $row])->getFont()->setBold(true)->setSize(12);
            $row++;

            $header = ['No', 'NIM', 'Nama', 'Kelompok', 'Plug'];
            foreach ($parameter as $param) {
                $header[] = $param['nama'].' ('.(int) $param['bobot'].'%)';
            }
            $header[] = 'Total';

            foreach ($header as $colIndex => $label) {
                $col = $colIndex + 1;
                $sheet->setCellValue([$col, $row], $label);
                $sheet->getStyle([$col, $row])->getFont()->setBold(true)->getColor()->setARGB(self::HEADER_TEXT);
                $sheet->getStyle([$col, $row])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::HEADER_FILL);
                $sheet->getStyle([$col, $row])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
            }
            $row++;

            foreach ($mahasiswa as $index => $student) {
                $baris = $nilaiPertemuan->get($student['id'])?->firstWhere('pertemuan_id', $item->id)?->nilai ?? [];
                $col = 1;
                foreach ([$index + 1, $student['nim'], $student['nama'], $student['kelompok'], $student['plug']] as $value) {
                    $sheet->setCellValue([$col++, $row], $value);
                }
                foreach ($parameter as $param) {
                    $sheet->setCellValue([$col++, $row], $baris[$param['nama']] ?? null);
                }
                $sheet->setCellValue([$col, $row], $this->totalPertemuan($item, $baris));
                $row++;
            }

            $row += 2;
        }
    }

    private function namaSheet(string $nama, Spreadsheet $spreadsheet): string
    {
        $dasar = trim(preg_replace('/[\\\\\\/?*[\]:]/', '-', $nama)) ?: 'Sheet';
        $dasar = mb_substr($dasar, 0, 31);
        $hasil = $dasar;
        $nomor = 2;

        while ($spreadsheet->sheetNameExists($hasil)) {
            $suffix = ' ('.$nomor.')';
            $hasil = mb_substr($dasar, 0, 31 - mb_strlen($suffix)).$suffix;
            $nomor++;
        }

        return $hasil;
    }
}
