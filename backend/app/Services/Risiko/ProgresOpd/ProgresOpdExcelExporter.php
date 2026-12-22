<?php

declare(strict_types=1);

namespace App\Services\Risiko\ProgresOpd;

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

class ProgresOpdExcelExporter
{
    /**
     * Stream matriks progres pengerjaan 11 form & 4 tahap approval seluruh OPD ke Excel (.xlsx).
     *
     * @param  array<string, mixed>  $report
     */
    public function export(array $report): StreamedResponse
    {
        $tahunVal = (string) ($report['meta']['periode']['tahun_penilaian'] ?? date('Y'));
        $filename = sprintf('Progres_Pengerjaan_OPD_%s_%s.xlsx', $tahunVal, date('Ymd_His'));

        return new StreamedResponse(function () use ($report) {
            $formDefs = $report['meta']['form_definitions'] ?? [];
            $totalCols = 11 + count($formDefs);

            $options = $this->buildSheetOptions($totalCols, count($formDefs), empty($report['items']));
            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName('Progres Pengerjaan OPD');

            $cellBorder = $this->makeBorder('94A3B8');
            $headerBorder = $this->makeBorder('1E3A5F');

            $titleStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(13)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

            $metaLabelStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(30, 41, 59))
                ->withCellAlignment(CellAlignment::LEFT)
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

            $dataLeftStyle = (new Style)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true)
                ->withBorder($cellBorder);

            $dataCenterStyle = (new Style)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true)
                ->withBorder($cellBorder);

            $periode = $report['meta']['periode'] ?? [];
            $summary = $report['summary'] ?? [];

            $writer->addRow($this->paddedRow(['REKAPITULASI PROGRES PENGERJAAN MANAJEMEN RISIKO SELURUH OPD'], $totalCols, $titleStyle, 24.0));
            $writer->addRow($this->metaRow('Tahun Penilaian', sprintf('%s (%s)', (string) ($periode['tahun_penilaian'] ?? '-'), (string) ($periode['nama'] ?? '-')), $totalCols, $metaLabelStyle, $metaValueStyle));
            $writer->addRow($this->metaRow('Rata-rata Progres Pemda', sprintf('%d%% (%d Approved / %d Total OPD)', (int) ($summary['average_progress'] ?? 0), (int) ($summary['approved_count'] ?? 0), (int) ($summary['total_opd'] ?? 0)), $totalCols, $metaLabelStyle, $metaValueStyle));
            $writer->addRow(new Row([], 10.0));

            $headers = [
                'No',
                'Kode OPD',
                'Nama Perangkat Daerah (OPD)',
                'Kategori',
                'Evaluator Binaan',
                'Tahap & Status Pengajuan',
                'Form Selesai',
                'Skor Langkah (15)',
                'Progres (%)',
            ];
            foreach ($formDefs as $def) {
                $headers[] = (string) ($def['short_label'] ?? strtoupper((string) ($def['code'] ?? '')));
            }
            $headers[] = 'Form 9 · '.((int) $periode['tahun_penilaian'] - 1);
            $headers[] = 'Form 10 · '.((int) $periode['tahun_penilaian'] - 1);
            $writer->addRow($this->styledRow($headers, $tableHeaderStyle, 30.0));

            $leftCols = [2, 4, 5];
            $items = $report['items'] ?? [];
            if (empty($items)) {
                $writer->addRow($this->paddedRow(['Tidak ada Perangkat Daerah yang sesuai dengan filter pada periode ini.'], $totalCols, $dataCenterStyle, 24.0));
            } else {
                foreach ($items as $item) {
                    $evaluators = ! empty($item['evaluator_names'])
                        ? implode(', ', $item['evaluator_names'])
                        : '-';

                    $rowVals = [
                        (int) ($item['no'] ?? 0),
                        (string) ($item['kode_opd'] ?? '-'),
                        (string) ($item['nama_opd'] ?? '-'),
                        (string) ($item['kategori_opd'] ?? '-'),
                        $evaluators,
                        (string) ($item['audit_status_label'] ?? '-'),
                        sprintf('%d/%d', (int) ($item['completed_forms_count'] ?? 0), (int) ($item['total_forms'] ?? 11)),
                        sprintf('%d/%d', (int) ($item['completed_steps'] ?? 0), (int) ($item['total_steps'] ?? 15)),
                        sprintf('%d%%', (int) ($item['progress_percent'] ?? 0)),
                    ];

                    foreach ($item['forms'] ?? [] as $form) {
                        $rowVals[] = (string) ($form['status_label'] ?? '-');
                    }

                    foreach (['form_9', 'form_10'] as $form) {
                        $rowVals[] = ! isset($item['monitoring']) ? 'N/A' : ($item['monitoring'][$form] ? 'Lengkap' : 'Belum lengkap');
                    }
                    $cells = [];
                    foreach ($rowVals as $colIdx => $val) {
                        $style = in_array($colIdx, $leftCols, true) ? $dataLeftStyle : $dataCenterStyle;
                        $cells[] = Cell::fromValue($val, $style);
                    }
                    $writer->addRow(new Row($cells, 22.0));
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

    private function buildSheetOptions(int $totalCols, int $formCount, bool $isEmpty): Options
    {
        $options = new Options;
        $widths = [6, 16, 36, 14, 24, 24, 14, 16, 14];
        for ($i = 0; $i < $formCount + 2; $i++) {
            $widths[] = 13;
        }
        foreach ($widths as $colIdx => $width) {
            $options->setColumnWidth((float) $width, $colIdx + 1);
        }

        $lastCol = max(0, $totalCols - 1);
        $options->mergeCells(0, 1, $lastCol, 1);
        $options->mergeCells(0, 2, 1, 2);
        $options->mergeCells(2, 2, $lastCol, 2);
        $options->mergeCells(0, 3, 1, 3);
        $options->mergeCells(2, 3, $lastCol, 3);

        if ($isEmpty) {
            $options->mergeCells(0, 6, $lastCol, 6);
        }

        return $options;
    }

    private function metaRow(
        string $label,
        string $value,
        int $totalCols,
        Style $labelStyle,
        Style $valueStyle
    ): Row {
        $cells = [
            Cell::fromValue($label, $labelStyle),
            Cell::fromValue('', $labelStyle),
            Cell::fromValue(': '.$value, $valueStyle),
        ];
        for ($col = 3; $col < $totalCols; $col++) {
            $cells[] = Cell::fromValue('', $valueStyle);
        }

        return new Row($cells, 20.0);
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function paddedRow(array $values, int $totalCols, Style $style, ?float $height = null): Row
    {
        return $this->styledRow(array_pad($values, $totalCols, ''), $style, $height);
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
