<?php

declare(strict_types=1);

namespace App\Services\Risiko\Handlers;

use App\Contracts\Risiko\LaporanFormHandlerInterface;
use App\Contracts\Risiko\RiskFormHandlerInterface;
use App\Http\Resources\Risiko\KonteksOperasionalResource;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;

class KonteksOperasional2CHandler implements LaporanFormHandlerInterface, RiskFormHandlerInterface
{
    public function getFormCode(): string
    {
        return '2c';
    }

    public function getName(): string
    {
        return 'Konteks Operasional (Form 2C)';
    }

    public function getOrder(): int
    {
        return 2;
    }

    public function isComplete(string $opdId, string $periodeId): bool
    {
        $operasional = KonteksOperasional::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->withCount(['items as programs_count' => fn ($q) => $q->where('jenis', 'program')])
            ->first();

        return (bool) ($operasional && $operasional->programs_count > 0);
    }

    public function getIncompleteMessage(): string
    {
        return 'Pohon kinerja program/kegiatan operasional belum ditambahkan.';
    }

    public function isRequired(PengajuanPenilaianRisiko $submission): bool
    {
        return true;
    }

    public function getReviewData(PengajuanPenilaianRisiko $submission, array $params, User $user): array
    {
        $data = KonteksOperasional::where('opd_id', (string) $submission->opd_id)
            ->where('periode_penilaian_id', (string) $submission->periode_penilaian_id)
            ->with([
                'opd',
                'periode',
                'sumberData',
                'konteksStrategis.tujuan',
                'programs.indikators',
                'programs.children.indikators',
                'programs.children.children.indikators',
            ])->first();

        return [
            'data' => $data ? new KonteksOperasionalResource($data) : null,
            'meta' => null,
        ];
    }

    public function authorizeView(User $user, string $opdId): bool
    {
        if (! $user->can('konteks_operasional.view')) {
            return false;
        }

        return $user->hasRole(['Superadmin', 'Admin Office', 'Inspektorat', 'Auditor'])
            || (string) $user->opd_id === $opdId;
    }

    public function authorizeEdit(User $user, string $opdId): bool
    {
        if (! $user->can('konteks_operasional.edit')) {
            return false;
        }

        return $user->hasRole(['Superadmin', 'Admin Office'])
            || (string) $user->opd_id === $opdId;
    }

    public function getDownstreamFormCodes(): array
    {
        return ['3c'];
    }

    public function getLaporanData(Opd $opd, PeriodePenilaian $periode, User $user): array
    {
        $data = KonteksOperasional::where('opd_id', (string) $opd->id)
            ->where('periode_penilaian_id', (string) $periode->id)
            ->with([
                'opd',
                'periode',
                'sumberData',
                'konteksStrategis.tujuan',
                'programs.indikators',
                'programs.children.indikators',
                'programs.children.children.indikators',
            ])->first();

        return [
            'raw' => $data ? (new KonteksOperasionalResource($data))->resolve() : null,
        ];
    }

    public function getExcelHeaders(): array
    {
        return [
            'No',
            'Program / Kegiatan / Sub Kegiatan',
            'Tingkat (Level)',
            'Indikator Kinerja',
            'Target',
            'Satuan',
        ];
    }

    public function getExcelRows(array $laporanData): iterable
    {
        $raw = $laporanData['raw'] ?? null;
        if (! $raw || empty($raw['programs'])) {
            return [
                ['1', 'Belum ada data pohon kinerja operasional yang ditetapkan', '-', '-', '-', '-'],
            ];
        }

        $no = 1;
        $rows = [];

        foreach ($raw['programs'] as $prog) {
            $this->appendNodeRows($rows, $prog, 'Program', 'Program: ', $no);

            foreach ($prog['children'] ?? [] as $keg) {
                $this->appendNodeRows($rows, $keg, 'Kegiatan', '  Kegiatan: ');

                foreach ($keg['children'] ?? [] as $sub) {
                    $this->appendNodeRows($rows, $sub, 'Sub-Kegiatan', '    Sub-Kegiatan: ');
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @param  array<string, mixed>  $node
     */
    private function appendNodeRows(array &$rows, array $node, string $level, string $prefix, ?int &$no = null): void
    {
        $kode = trim((string) ($node['kode'] ?? ''));
        $nama = trim((string) ($node['nama'] ?? ($node['nama_program'] ?? '')));
        $label = $prefix.($nama !== '' ? ($kode !== '' ? "{$kode} {$nama}" : $nama) : '-');
        $indikators = $node['indikators'] ?? [];

        if (empty($indikators)) {
            $rows[] = [$no !== null ? (string) $no++ : '', $label, $level, '-', '-', '-'];

            return;
        }

        $numberPrefix = $no !== null ? (string) $no++ : '';
        foreach ($indikators as $idx => $ind) {
            $rows[] = [
                $idx === 0 ? $numberPrefix : '',
                $idx === 0 || $no === null ? $label : '',
                $level,
                (string) ($ind['indikator'] ?? ($ind['nama_indikator'] ?? '-')),
                (string) ($ind['target'] ?? '-'),
                (string) ($ind['satuan'] ?? '-'),
            ];
        }
    }
}
