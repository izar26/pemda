<?php

declare(strict_types=1);

namespace App\Services\Risiko\LaporanRisikoPemda;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderStyle;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanRisikoPemdaExcelExporter
{
    /**
     * Stream multi-header XLSX matching the Pemda Risk Identification worksheet template.
     *
     * @param  array<string, mixed>  $report
     */
    public function export(array $report): StreamedResponse
    {
        $tahunVal = (string) ($report['meta']['periode']['tahun_penilaian'] ?? date('Y'));
        $filename = sprintf('Laporan_Risiko_Seluruh_OPD_%s_%s.xlsx', $tahunVal, date('Ymd_His'));

        return new StreamedResponse(function () use ($report) {
            $itemCount = count($report['items'] ?? []);
            $options = $this->buildSheetOptions($itemCount);
            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName('Risiko Strategis Pemda');

            $cellBorder = $this->makeBorder('94A3B8');
            $headerBorder = $this->makeBorder('1E3A5F');

            $titleStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(13)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

            $subtitleStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(11)
                ->withFontColor(Color::rgb(30, 41, 59))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

            $metaLabelStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(30, 41, 59))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

            $metaColonStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

            $metaValueStyle = (new Style)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

            $tableHeaderStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withFontColor(Color::WHITE)
                ->withBackgroundColor(Color::rgb(30, 58, 95))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true)
                ->withBorder($headerBorder);

            $subHeaderStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(9)
                ->withFontColor(Color::WHITE)
                ->withBackgroundColor(Color::rgb(51, 65, 85))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true)
                ->withBorder($headerBorder);

            $colLetterStyle = (new Style)
                ->withFontBold(true)
                ->withFontItalic(true)
                ->withFontSize(9)
                ->withFontColor(Color::rgb(51, 65, 85))
                ->withBackgroundColor(Color::rgb(241, 245, 249))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withBorder($cellBorder);

            $dataLeftStyle = (new Style)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::TOP)
                ->withShouldWrapText(true)
                ->withBorder($cellBorder);

            $dataCenterStyle = (new Style)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::TOP)
                ->withShouldWrapText(true)
                ->withBorder($cellBorder);

            $noteTitleStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(9)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::LEFT);

            $noteStyle = (new Style)
                ->withFontSize(9)
                ->withFontColor(Color::rgb(51, 65, 85))
                ->withCellAlignment(CellAlignment::LEFT);

            $meta = $report['meta'] ?? [];
            $periode = $meta['periode'] ?? [];
            $namaPemda = (string) ($meta['nama_pemda'] ?? 'Pemerintah Kabupaten Cianjur');
            $tahunPenilaian = (string) ($periode['tahun_penilaian'] ?? '-');
            $tahunKode = (string) ($periode['tahun_kode'] ?? '-');
            $rentangTahun = (string) ($periode['rentang_tahun'] ?? '-');
            $auditFilterLabel = ($meta['audit_filter'] ?? 'all') === 'approved'
                ? 'Hanya OPD Approved Inspektorat'
                : 'Semua Status Pengajuan OPD';

            // Row 1-6: Header identitas kertas kerja Pemda
            $writer->addRow($this->paddedRow(['Kertas Kerja'], 18, $titleStyle, 22.0));
            $writer->addRow($this->paddedRow(['Identifikasi Pemerintah Daerah'], 18, $subtitleStyle, 20.0));
            $writer->addRow($this->metaRow('Nama Pemda', $namaPemda, null, $metaLabelStyle, $metaColonStyle, $metaValueStyle));
            $writer->addRow($this->metaRow('Tahun Penilaian', $tahunPenilaian, $tahunKode, $metaLabelStyle, $metaColonStyle, $metaValueStyle));
            $writer->addRow($this->metaRow('Periode yang Dinilai', $rentangTahun, null, $metaLabelStyle, $metaColonStyle, $metaValueStyle));
            $writer->addRow($this->metaRow('Cakupan Data', $auditFilterLabel, null, $metaLabelStyle, $metaColonStyle, $metaValueStyle));

            // Row 7: Spacer
            $writer->addRow(new Row([], 10.0));

            // Row 8: Group Header Baris 1 (0..17 = 18 columns)
            $headerRow1 = [
                'No',
                'Tujuan/Sasaran Strategis',
                'Indikator Kinerja',
                'SKPD Pengampu',
                'Risiko',
                '',
                '',
                '',
                'Sebab',
                '',
                'C/UC',
                'Dampak',
                '',
                'Existing control / Pengendalian yang Ada',
                '',
                '',
                '',
                'NILAI RISIKO RESIDU',
            ];
            $writer->addRow($this->styledRow($headerRow1, $tableHeaderStyle, 28.0));

            // Row 9: Sub-Header Baris 2
            $headerRow2 = [
                '',
                '',
                '',
                '',
                'Kategori Risiko',
                'Uraian',
                'Kode Risiko',
                'Pemilik',
                'Uraian',
                'Sumber',
                '',
                'Uraian',
                'Pihak yang Terkena',
                'Ada / Belum Ada',
                'Uraian',
                'Klasifikasi Sub Unsur SPIP',
                'Memadai / Belum',
                '',
            ];
            $writer->addRow($this->styledRow($headerRow2, $subHeaderStyle, 30.0));

            // Row 10: Huruf Referensi Kolom
            $colLetters = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'q', 'r'];
            $writer->addRow($this->styledRow($colLetters, $colLetterStyle, 18.0));

            $centerCols = [0, 6, 10, 13, 16, 17];
            $items = $report['items'] ?? [];
            if (empty($items)) {
                $writer->addRow($this->paddedRow(
                    ['Belum ada data Risiko Strategis OPD (Form 3B) yang sesuai filter pada periode ini.'],
                    18,
                    $dataCenterStyle,
                    24.0
                ));
            } else {
                foreach ($items as $item) {
                    $values = [
                        (int) ($item['no'] ?? 0),
                        (string) ($item['sasaran_strategis'] ?? '-'),
                        (string) ($item['indikator_kinerja'] ?? '-'),
                        (string) ($item['skpd_pengampu'] ?? '-'),
                        (string) ($item['kategori_risiko'] ?? '-'),
                        (string) ($item['uraian_risiko'] ?? '-'),
                        (string) ($item['kode_risiko'] ?? '-'),
                        (string) ($item['pemilik_risiko'] ?? '-'),
                        (string) ($item['sebab_uraian'] ?? '-'),
                        (string) ($item['sebab_sumber'] ?? '-'),
                        (string) ($item['sifat_risiko'] ?? '-'),
                        (string) ($item['dampak_uraian'] ?? '-'),
                        (string) ($item['pihak_terkena'] ?? '-'),
                        (string) ($item['existing_control']['ada_label'] ?? '-'),
                        (string) ($item['existing_control']['uraian'] ?? '-'),
                        (string) ($item['existing_control']['sub_unsur_spip'] ?? '-'),
                        (string) ($item['existing_control']['memadai_label'] ?? '-'),
                        (string) ($item['nilai_risiko_residu']['display'] ?? '-'),
                    ];

                    $cells = [];
                    foreach ($values as $colIdx => $val) {
                        $style = in_array($colIdx, $centerCols, true) ? $dataCenterStyle : $dataLeftStyle;
                        $cells[] = Cell::fromValue($val, $style);
                    }
                    $writer->addRow(new Row($cells));
                }
            }

            // Spacer + Keterangan & Catatan sesuai lampiran Excel
            $writer->addRow(new Row([], 12.0));
            $writer->addRow($this->paddedRow(['Keterangan:'], 18, $noteTitleStyle, 18.0));

            $notes = [
                'Kolom a diisi dengan Nomor urut.',
                'Kolom b diisi dengan Tujuan/Sasaran strategis perangkat daerah sebagaimana tercantum dalam Renstra / RPJMD (Form 3B).',
                'Kolom c diisi dengan Indikator kinerja sasaran strategis.',
                'Kolom d diisi dengan SKPD Pengampu (Perangkat Daerah pemilik risiko strategis).',
                'Kolom e diisi dengan Kategori risiko.',
                'Kolom f diisi dengan uraian Peristiwa yang merupakan risiko / pernyataan risiko.',
                'Kolom g diisi dengan Kode risiko dari Form 3B Perangkat Daerah.',
                'Kolom h diisi dengan Pemilik risiko.',
                'Kolom i & j diisi dengan Penyebab dan Sumber risiko (prioritas dari RCA, fallback Form 3B).',
                'Kolom k diisi dengan Sifat Risiko (C = Controllable / UC = Uncontrollable).',
                'Kolom l & m diisi dengan uraian Dampak serta Pihak yang terkena dampak.',
                'Kolom n–q diisi dengan Existing Control / Pengendalian yang Ada dari Analisis Risiko (Form 4).',
                'Kolom r diisi dengan Nilai Risiko Residu (skor dan tingkat risiko dari Form 4).',
            ];
            foreach ($notes as $noteText) {
                $writer->addRow($this->paddedRow([$noteText], 18, $noteStyle, 16.0));
            }

            $writer->addRow(new Row([], 8.0));
            $writer->addRow($this->paddedRow(['Catatan :'], 18, $noteTitleStyle, 18.0));
            $writer->addRow($this->paddedRow(['C = Controllable (Dapat Dikendalikan)'], 18, $noteStyle, 16.0));
            $writer->addRow($this->paddedRow(['UC = Uncontrollable (Tidak Dapat Dikendalikan)'], 18, $noteStyle, 16.0));

            $writer->close();
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => sprintf('attachment; filename="%s"; filename*=UTF-8\'\'%s', $filename, rawurlencode($filename)),
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
            'Pragma' => 'public',
        ]);
    }

    private function buildSheetOptions(int $itemCount): Options
    {
        $options = new Options;
        $widths = [
            6,   // a: No
            32,  // b: Tujuan/Sasaran Strategis
            30,  // c: Indikator Kinerja
            28,  // d: SKPD Pengampu
            20,  // e: Kategori Risiko
            34,  // f: Uraian Risiko
            22,  // g: Kode Risiko
            20,  // h: Pemilik
            30,  // i: Uraian Sebab
            18,  // j: Sumber Sebab
            10,  // k: C/UC
            30,  // l: Uraian Dampak
            22,  // m: Pihak yang Terkena
            16,  // n: Ada / Belum Ada
            30,  // o: Uraian Pengendalian
            26,  // p: Sub Unsur SPIP
            18,  // q: Memadai / Belum
            20,  // r: Nilai Risiko Residu
        ];
        foreach ($widths as $colIdx => $width) {
            $options->setColumnWidth((float) $width, $colIdx + 1);
        }

        // Metadata top rows merges
        $options->mergeCells(0, 1, 17, 1);
        $options->mergeCells(0, 2, 17, 2);
        $options->mergeCells(0, 3, 1, 3);
        $options->mergeCells(3, 3, 17, 3);
        $options->mergeCells(0, 4, 1, 4);
        $options->mergeCells(0, 5, 1, 5);
        $options->mergeCells(3, 5, 17, 5);
        $options->mergeCells(0, 6, 1, 6);
        $options->mergeCells(3, 6, 17, 6);

        // Table Header Row 8 & Row 9 merges
        $options->mergeCells(0, 8, 0, 9);   // No
        $options->mergeCells(1, 8, 1, 9);   // Tujuan/Sasaran Strategis
        $options->mergeCells(2, 8, 2, 9);   // Indikator Kinerja
        $options->mergeCells(3, 8, 3, 9);   // SKPD Pengampu
        $options->mergeCells(4, 8, 7, 8);   // Risiko (col 4..7)
        $options->mergeCells(8, 8, 9, 8);   // Sebab (col 8..9)
        $options->mergeCells(10, 8, 10, 9); // C/UC
        $options->mergeCells(11, 8, 12, 8); // Dampak (col 11..12)
        $options->mergeCells(13, 8, 16, 8); // Existing control (col 13..16)
        $options->mergeCells(17, 8, 17, 9); // Nilai Risiko Residu

        if ($itemCount === 0) {
            $options->mergeCells(0, 11, 17, 11);
        }

        return $options;
    }

    private function metaRow(
        string $label,
        string $value,
        ?string $secondaryValue,
        Style $labelStyle,
        Style $colonStyle,
        Style $valueStyle
    ): Row {
        $cells = [
            Cell::fromValue($label, $labelStyle),
            Cell::fromValue('', $labelStyle),
            Cell::fromValue(':', $colonStyle),
            Cell::fromValue($value, $valueStyle),
        ];

        for ($col = 4; $col < 18; $col++) {
            $cellVal = ($col === 4 && $secondaryValue !== null) ? $secondaryValue : '';
            $cells[] = Cell::fromValue($cellVal, $valueStyle);
        }

        return new Row($cells, 20.0);
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function paddedRow(array $values, int $totalCols, Style $style, ?float $height = null): Row
    {
        $padded = array_pad($values, $totalCols, '');

        return $this->styledRow($padded, $style, $height);
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function styledRow(array $values, Style $style, ?float $height = null): Row
    {
        $cells = [];
        foreach ($values as $value) {
            $cells[] = Cell::fromValue($value, $style);
        }

        return new Row($cells, $height);
    }

    private function makeBorder(string $hexColor): Border
    {
        return new Border(
            new BorderPart(BorderName::LEFT, $hexColor, BorderWidth::THIN, BorderStyle::SOLID),
            new BorderPart(BorderName::RIGHT, $hexColor, BorderWidth::THIN, BorderStyle::SOLID),
            new BorderPart(BorderName::TOP, $hexColor, BorderWidth::THIN, BorderStyle::SOLID),
            new BorderPart(BorderName::BOTTOM, $hexColor, BorderWidth::THIN, BorderStyle::SOLID)
        );
    }
}
