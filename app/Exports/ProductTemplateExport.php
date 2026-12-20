<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductTemplateExport implements FromArray, WithColumnWidths, WithStyles, WithTitle
{
    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        return [
            [
                'nama_barang',
                'kode_opsional',
                'kategori',
                'pemasok',
                'satuan',
                'satuan_kemasan',
                'isi_kemasan',
                'harga_beli',
                'harga_jual',
                'stok_awal',
                'stok_minimum',
                'url_gambar',
            ],
            [
                'Gula Pasir Gulaku 1 kg',
                '',
                'Beras, Gula & Bahan Pokok',
                'CV Sumber Pangan Nusantara',
                'kg',
                'Karung',
                25,
                16500,
                18500,
                30,
                10,
                '',
            ],
            [
                'Teh Botol Sosro 450 ml',
                'TEH-099',
                'Makanan Instan, Kopi & Minuman',
                '',
                'botol',
                'Dus',
                12,
                4200,
                5500,
                24,
                12,
                'https://contoh.com/teh.jpg',
            ],
        ];
    }

    public function title(): string
    {
        return 'Template Barang';
    }

    /**
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        return [
            'A' => 28,
            'B' => 16,
            'C' => 28,
            'D' => 26,
            'E' => 12,
            'F' => 16,
            'G' => 13,
            'H' => 14,
            'I' => 14,
            'J' => 12,
            'K' => 14,
            'L' => 32,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1D4ED8'],
                ],
            ],
        ];
    }
}
