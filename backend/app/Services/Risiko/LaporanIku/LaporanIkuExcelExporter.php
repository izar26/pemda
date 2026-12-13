<?php

declare(strict_types=1);

namespace App\Services\Risiko\LaporanIku;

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

class LaporanIkuExcelExporter
{
    /**
     * Stream formatted XLSX matching the 16-column Pemantauan Manajemen Risiko template.
     *
     * @param  array<string, mixed>  $report
     */
    public function export(array $report): StreamedResponse
    {
        $isAllOpd = (bool) ($report['is_all_opd'] ?? false) || (($report['opd']['id'] ?? null) === 'all');
        $opdNama = (string) ($report['opd']['nama'] ?? 'OPD');
        $tahunVal = (string) ($report['periode']['tahun'] ?? date('Y'));
        $triwulanVal = (int) $report['triwulan'];
        $cleanOpd = $isAllOpd ? 'Semua_OPD' : preg_replace('/[^a-zA-Z0-9_\-]/', '_', $opdNama);
        $filename = sprintf('Laporan_IKU_%s_%s_TW%d_%s.xlsx', $cleanOpd, $tahunVal, $triwulanVal, date('Ymd_His'));

        return new StreamedResponse(function () use ($report, $isAllOpd) {
            $options = $this->buildSheetOptions($isAllOpd);
            $totalCols = $isAllOpd ? 17 : 16;
            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName('Laporan Manajemen Risiko');

            $cellBorder = $this->makeBorder('94A3B8');
            $headerBorder = $this->makeBorder('1E3A5F');

            $titleStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(14)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::CENTER)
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
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true);

            $kpiBaseLabelStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true)
                ->withBorder($cellBorder);

            $kpiValueStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(12)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withBorder($cellBorder);

            $tableHeaderStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withFontColor(Color::WHITE)
                ->withBackgroundColor(Color::rgb(30, 58, 95))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true)
                ->withBorder($headerBorder);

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

            $writer->addRow($this->styledRow(
                array_merge(['LAPORAN HASIL PEMANTAUAN MANAJEMEN RISIKO'], array_fill(0, $totalCols - 1, '')),
                $titleStyle,
                30.0
            ));
            $writer->addRow(new Row([], 10.0));

            $opdText = (string) ($report['opd']['nama'] ?? '-');
            $periodeText = ': '.($report['periode']['nama'] ?? (string) ($report['periode']['tahun'] ?? '-'));
            $pjNama = (string) ($report['penanggung_jawab'] ?: '-');
            $pjNip = $report['penanggung_jawab_nip'] ?? null;
            $pjText = ': '.$pjNama.($pjNip ? " (NIP. {$pjNip})" : '');
            $twText = ': '.($report['triwulan_label'] ?? "Triwulan {$report['triwulan']}");

            $metaRow1 = [
                Cell::fromValue('Perangkat Daerah / Unit Kerja', $metaLabelStyle),
                Cell::fromValue('', $metaLabelStyle),
                Cell::fromValue(':', $metaColonStyle),
                Cell::fromValue($opdText, $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('Periode Pelaporan', $metaLabelStyle),
                Cell::fromValue('', $metaLabelStyle),
                Cell::fromValue($periodeText, $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('Penanggung Jawab', $metaLabelStyle),
                Cell::fromValue('', $metaLabelStyle),
                Cell::fromValue($pjText, $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
            ];
            if ($isAllOpd) {
                $metaRow1[] = Cell::fromValue('', $metaValueStyle);
            }
            $writer->addRow(new Row($metaRow1, 22.0));

            $writer->addRow(new Row([
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue('Triwulan', $metaLabelStyle),
                Cell::fromValue('', $metaLabelStyle),
                Cell::fromValue($twText, $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
            ], 22.0));

            $writer->addRow(new Row([], 10.0));

            $summary = $report['summary'];
            $kpiSlate = $kpiBaseLabelStyle->withBackgroundColor(Color::rgb(241, 245, 249));
            $kpiGreen = $kpiBaseLabelStyle->withBackgroundColor(Color::rgb(236, 253, 245));
            $kpiRose = $kpiBaseLabelStyle->withBackgroundColor(Color::rgb(255, 241, 242));
            $kpiBlue = $kpiBaseLabelStyle->withBackgroundColor(Color::rgb(239, 246, 255));

            $kpiRow = [
                Cell::fromValue('Jumlah IKU dipantau', $kpiSlate),
                Cell::fromValue('', $kpiSlate),
                Cell::fromValue((int) ($summary['total_iku'] ?? 0), $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
                Cell::fromValue('IKU tercapai (≥100%)', $kpiGreen),
                Cell::fromValue('', $kpiGreen),
                Cell::fromValue((int) ($summary['iku_tercapai'] ?? 0), $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
                Cell::fromValue('Risiko terjadi', $kpiRose),
                Cell::fromValue('', $kpiRose),
                Cell::fromValue((int) ($summary['risiko_terjadi'] ?? 0), $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
                Cell::fromValue('Risiko tidak terjadi', $kpiBlue),
                Cell::fromValue((int) ($summary['risiko_tidak_terjadi'] ?? 0), $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
            ];
            if ($isAllOpd) {
                $kpiRow[] = Cell::fromValue('', $kpiValueStyle);
            }
            $writer->addRow(new Row($kpiRow, 30.0));

            $writer->addRow(new Row([], 10.0));

            $headers = $isAllOpd
                ? [
                    'No.',
                    'Perangkat Daerah (OPD)',
                    'Sasaran Perangkat Daerah',
                    'Indikator Kinerja Utama (IKU)',
                    'Satuan',
                    'Target',
                    'Realisasi',
                    'Capaian IKU (%)',
                    'Status Capaian',
                    'Hambatan/Kendala Pencapaian',
                    'Risiko Teridentifikasi',
                    'Keterjadian Risiko? (Ya/Tidak)',
                    'Uraian Keterjadian Risiko / Kondisi Aktual',
                    'Dampak terhadap IKU/Tujuan',
                    'Pengendalian/Mitigasi yang Dilaksanakan',
                    'Rencana Tindak Lanjut',
                    'PIC dan Batas Waktu',
                ]
                : [
                    'No.',
                    'Sasaran Perangkat Daerah',
                    'Indikator Kinerja Utama (IKU)',
                    'Satuan',
                    'Target',
                    'Realisasi',
                    'Capaian IKU (%)',
                    'Status Capaian',
                    'Hambatan/Kendala Pencapaian',
                    'Risiko Teridentifikasi',
                    'Keterjadian Risiko? (Ya/Tidak)',
                    'Uraian Keterjadian Risiko / Kondisi Aktual',
                    'Dampak terhadap IKU/Tujuan',
                    'Pengendalian/Mitigasi yang Dilaksanakan',
                    'Rencana Tindak Lanjut',
                    'PIC dan Batas Waktu',
                ];
            $writer->addRow($this->styledRow($headers, $tableHeaderStyle, 54.0));

            $centerCols = $isAllOpd ? [0, 4, 5, 6, 7, 8, 11] : [0, 3, 4, 5, 6, 7, 10];
            $buildDataRow = function (array $vals) use ($centerCols, $dataCenterStyle, $dataLeftStyle): Row {
                $cells = [];
                foreach ($vals as $colIdx => $val) {
                    $style = in_array($colIdx, $centerCols, true) ? $dataCenterStyle : $dataLeftStyle;
                    $cells[] = Cell::fromValue($val, $style);
                }

                return new Row($cells);
            };

            if (empty($report['items'])) {
                $emptyRow = $isAllOpd
                    ? ['1', '-', 'Belum ada IKU pada Form 2B OPD periode ini', '-', '-', '-', '-', '0%', '-', '-', '-', '-', '-', '-', '-', '-', '-']
                    : ['1', 'Belum ada IKU pada Form 2B OPD periode ini', '-', '-', '-', '-', '0%', '-', '-', '-', '-', '-', '-', '-', '-', '-'];
                $writer->addRow($buildDataRow($emptyRow));
            } else {
                foreach ($report['items'] as $item) {
                    $keterjadianLabel = match ($item['keterjadian_risiko'] ?? null) {
                        'ya' => 'Ya',
                        'tidak' => 'Tidak',
                        default => '-',
                    };
                    $capaianText = $item['has_capaian']
                        ? rtrim(rtrim(number_format((float) $item['capaian_persen'], 2, '.', ''), '0'), '.').'%'
                        : '0%';

                    $rowVals = [
                        $item['no'],
                    ];
                    if ($isAllOpd) {
                        $rowVals[] = $item['opd_nama'] ?? '-';
                    }
                    array_push(
                        $rowVals,
                        $item['sasaran'] ?? '-',
                        $item['indikator'] ?? '-',
                        $item['satuan'] ?? '-',
                        $item['target'] ?? '-',
                        $item['realisasi'] ?? '-',
                        $capaianText,
                        $item['status_capaian'] ?? '-',
                        $item['hambatan'] ?? '-',
                        $item['risiko_teridentifikasi'] ?? '-',
                        $keterjadianLabel,
                        $item['uraian_keterjadian'] ?? '-',
                        $item['dampak_iku'] ?? '-',
                        $item['pengendalian_dilaksanakan'] ?? '-',
                        $item['rencana_tindak_lanjut'] ?? '-',
                        $item['pic_batas_waktu'] ?? '-',
                    );
                    $writer->addRow($buildDataRow($rowVals));
                }
            }

            $writer->close();
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => sprintf('attachment; filename="%s"; filename*=UTF-8\'\'%s', $filename, rawurlencode($filename)),
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
            'Pragma' => 'public',
        ]);
    }

    private function buildSheetOptions(bool $isAllOpd = false): Options
    {
        $options = new Options;
        $widths = $isAllOpd
            ? [6, 28, 26, 32, 13, 14, 14, 15, 18, 28, 30, 18, 32, 28, 30, 30, 24]
            : [6, 26, 32, 13, 14, 14, 15, 18, 28, 30, 18, 32, 28, 30, 30, 24];
        foreach ($widths as $colIdx => $width) {
            $options->setColumnWidth((float) $width, $colIdx + 1);
        }

        $lastCol = $isAllOpd ? 16 : 15;
        $options->mergeCells(0, 1, $lastCol, 1);
        $options->mergeCells(0, 3, 1, 3);
        $options->mergeCells(3, 3, 5, 3);
        $options->mergeCells(6, 3, 7, 3);
        $options->mergeCells(8, 3, 10, 3);
        $options->mergeCells(11, 3, 12, 3);
        $options->mergeCells(13, 3, $lastCol, 3);
        $options->mergeCells(6, 4, 7, 4);
        $options->mergeCells(8, 4, 10, 4);

        $options->mergeCells(0, 6, 1, 6);
        $options->mergeCells(2, 6, 3, 6);
        $options->mergeCells(4, 6, 5, 6);
        $options->mergeCells(6, 6, 7, 6);
        $options->mergeCells(8, 6, 9, 6);
        $options->mergeCells(10, 6, 11, 6);
        $options->mergeCells(13, 6, $lastCol, 6);

        return $options;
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
}
