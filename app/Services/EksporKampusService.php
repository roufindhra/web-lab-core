<?php

namespace App\Services;

use App\Models\Praktikum;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class EksporKampusService
{
    private const KATEGORI_LABEL = [
        'case_based' => 'Case-based (aktivitas partisipasif)',
        'project_based' => 'Project-based (hasil proyek)',
        'tugas' => 'Tugas',
        'kuis' => 'Kuis',
        'ets' => 'ETS',
        'eas' => 'EAS',
    ];

    public function __construct(private readonly RekapKampusService $rekap) {}

    /**
     * @return array{filename: string, content: string}
     */
    public function buat(Praktikum $praktikum): array
    {
        $data = $this->rekap->rekap($praktikum);
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Worksheet');

        $judul = $praktikum->praktikum_label;
        $catatan = 'Mohon untuk tidak mengubah format & nama File Excel ini. Kolom Nilai Akhir tidak akan diproses, hanya menampilkan hasil perhitungan saat proses export nilai telah disimpan permanen.';

        $sheet->mergeCells('A1:K1');
        $sheet->setCellValue('A1', $judul);
        $sheet->mergeCells('A2:K2');
        $sheet->setCellValue('A2', $judul);
        $sheet->mergeCells('A3:K3');
        $sheet->setCellValue('A3', $catatan);

        foreach (['A1', 'A2', 'A3'] as $cell) {
            $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle($cell)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle($cell)->getAlignment()->setWrapText(true);
        }

        $bobot = $data['bobot'];
        $this->tulisHeader($sheet, $bobot);

        $row = 7;

        foreach ($data['mahasiswa'] as $index => $mahasiswa) {
            $sheet->setCellValue("A{$row}", $index + 1);
            $sheet->setCellValue("B{$row}", $mahasiswa['nim']);
            $sheet->setCellValue("C{$row}", $mahasiswa['nama']);

            $kolom = ['D', 'E', 'F', 'G', 'H', 'I'];
            $kategori = ['case_based', 'project_based', 'tugas', 'kuis', 'ets', 'eas'];

            foreach ($kategori as $i => $nama) {
                $nilai = $mahasiswa['kategori'][$nama] ?? null;
                $sheet->setCellValue($kolom[$i].$row, $nilai);
                if ($nilai !== null) {
                    $sheet->getStyle($kolom[$i].$row)->getNumberFormat()->setFormatCode('0.##');
                }
            }

            $sheet->setCellValue("J{$row}", $mahasiswa['nilai_akhir']);
            $sheet->setCellValue("K{$row}", $mahasiswa['huruf']);

            if ($mahasiswa['nilai_akhir'] !== null) {
                $sheet->getStyle("J{$row}")->getNumberFormat()->setFormatCode('0.##');
            }

            $sheet->getStyle("A{$row}:K{$row}")->applyFromArray([
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                ],
            ]);

            $sheet->getStyle("C{$row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $row++;
        }

        foreach ([
            'A' => 4,
            'B' => 12,
            'C' => 38,
            'D' => 25,
            'E' => 25,
            'F' => 10,
            'G' => 10,
            'H' => 10,
            'I' => 10,
            'J' => 12,
            'K' => 8,
        ] as $kolom => $lebar) {
            $sheet->getColumnDimension($kolom)->setWidth($lebar);
        }

        $sheet->getRowDimension(5)->setRowHeight(30);
        $sheet->getRowDimension(6)->setRowHeight(20);

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $content = (string) ob_get_clean();
        $spreadsheet->disconnectWorksheets();

        return [
            'filename' => $this->namaFile($praktikum),
            'content' => $content,
        ];
    }

    /**
     * @param  array<string, float>  $bobot
     */
    private function tulisHeader($sheet, array $bobot): void
    {
        $header = [
            'A5' => 'No',
            'B5' => 'NIM',
            'C5' => 'Nama Mahasiswa',
            'D5' => 'Case-based'."\n".'(aktivitas partisipasif) '.$bobot['case_based'].'%',
            'E5' => 'Project-based'."\n".'(hasil proyek) '.$bobot['project_based'].'%',
            'F5' => 'Kognitif / Pengetahuan',
            'F6' => 'Tugas '.$bobot['tugas'].'%',
            'G6' => 'Kuis '.$bobot['kuis'].'%',
            'H6' => 'ETS '.$bobot['ets'].'%',
            'I6' => 'EAS '.$bobot['eas'].'%',
            'J5' => 'Nilai Akhir',
            'J6' => 'Angka',
            'K6' => 'Huruf',
        ];

        foreach ($header as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }

        foreach (['A5:A6', 'B5:B6', 'C5:C6', 'D5:D6', 'E5:E6', 'F5:I5', 'J5:K5'] as $merge) {
            $sheet->mergeCells($merge);
        }

        $sheet->getStyle('A5:K6')->applyFromArray([
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN],
            ],
        ]);
    }

    private function namaFile(Praktikum $praktikum): string
    {
        $nama = trim(preg_replace('/[\\\\\\/:*?"<>|]/', '-', $praktikum->praktikum_label) ?: 'Nilai Praktikum');

        return $nama.'.xlsx';
    }
}
