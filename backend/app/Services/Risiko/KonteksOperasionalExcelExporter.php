<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Services\Export\ExcelExportService;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KonteksOperasionalExcelExporter
{
    /**
     * @param  list<string>  $relations
     */
    public function exportExcel(KonteksOperasional $konteks, array $relations): StreamedResponse
    {
        $konteks->loadMissing($relations);

        $opdNama = $konteks->opd?->nama ?? 'OPD';
        $tahun = $konteks->periode?->tahun_penilaian ?? date('Y');
        $fileName = 'Form_2C_Penetapan_Konteks_Risiko_Operasional_'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $opdNama).'_'.$tahun.'.xlsx';

        return response()->streamDownload(function () use ($konteks) {
            $writer = new Writer;
            $writer->openToFile('php://output');

            $titleStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(14)
                ->withFontColor(Color::rgb(20, 50, 40));

            $tableHeaderStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withBackgroundColor(Color::rgb(235, 240, 245));

            $boldStyle = (new Style)->withFontBold(true);

            $writer->addRow(ExcelExportService::styledRow(['PENETAPAN KONTEKS RISIKO OPERASIONAL OPD (FORM 2C)'], $titleStyle));
            $writer->addRow(Row::fromValues(['']));

            $writer->addRow(Row::fromValues(['Nama Pemda', ':', $konteks->nama_pemda]));
            $writer->addRow(Row::fromValues(['Tahun Penilaian', ':', $konteks->periode?->tahun_penilaian ?? '-']));
            $writer->addRow(Row::fromValues(['Periode yang Dinilai', ':', $konteks->periode?->rentang_tahun ?? '-']));
            $writer->addRow(Row::fromValues(['OPD yang Dinilai', ':', $konteks->opd?->nama ?? '-']));
            $writer->addRow(Row::fromValues(['Sumber Data', ':', $konteks->sumberData?->nama ?? 'Renstra SKPD']));

            $tujuanText = $konteks->konteksStrategis?->tujuan?->tujuan ?? 'Tujuan strategis belum ditentukan di Form 2B';
            $writer->addRow(ExcelExportService::styledRow(['Tujuan Strategis', ':', $tujuanText], $boldStyle));
            $writer->addRow(Row::fromValues(['']));

            $writer->addRow(ExcelExportService::styledRow([
                'NO',
                'Nama Program / Kegiatan / Sub Kegiatan',
                'Indikator',
                'Target',
            ], $tableHeaderStyle));

            foreach ($konteks->programs as $prog) {
                $this->writeItemRowToExcel($writer, $prog);

                foreach ($prog->children as $keg) {
                    $this->writeItemRowToExcel($writer, $keg);

                    foreach ($keg->children as $sub) {
                        $this->writeItemRowToExcel($writer, $sub);
                    }
                }
            }

            $writer->addRow(Row::fromValues(['']));
            $writer->addRow(Row::fromValues(['Informasi Lain:', ':', $konteks->informasi_lain ?? '-']));
            $writer->addRow(Row::fromValues(['']));
            $writer->addRow(Row::fromValues(['']));

            $tgl = $konteks->tanggal_penetapan ? $konteks->tanggal_penetapan->locale('id')->isoFormat('D MMMM Y') : date('d F Y');
            $writer->addRow(Row::fromValues(['', '', "Cianjur, {$tgl}"]));
            $writer->addRow(Row::fromValues(['', '', $konteks->jabatan_kepala ?? "Kepala {$konteks->opd?->nama}"]));
            $writer->addRow(Row::fromValues(['', '', 'Kabupaten Cianjur']));
            $writer->addRow(Row::fromValues(['']));
            $writer->addRow(Row::fromValues(['']));
            $writer->addRow(ExcelExportService::styledRow(['', '', $konteks->nama_kepala ?? '(................................................)'], $boldStyle));
            $writer->addRow(Row::fromValues(['', '', $konteks->nip_kepala ? "NIP. {$konteks->nip_kepala}" : 'NIP. -']));

            $writer->close();
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Cache-Control' => 'max-age=0',
        ]);
    }

    protected function writeItemRowToExcel(Writer $writer, KonteksOperasionalItem $item): void
    {
        $indikators = $item->indikators;
        $isFirst = true;

        if ($indikators->isEmpty()) {
            $writer->addRow(Row::fromValues([
                $item->kode,
                $item->nama,
                '-',
                '-',
            ]));

            return;
        }

        foreach ($indikators as $ind) {
            $targetStr = $ind->satuan ? "{$ind->target} {$ind->satuan}" : $ind->target;
            $writer->addRow(Row::fromValues([
                $isFirst ? $item->kode : '',
                $isFirst ? $item->nama : '',
                $ind->indikator,
                $targetStr,
            ]));
            $isFirst = false;
        }
    }
}
