<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Contracts\Risiko\LaporanFormHandlerInterface;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;
use App\Services\Export\ExcelExportService;
use App\Services\Risiko\Registry\RiskFormRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LaporanRisikoService
{
    public function __construct(
        protected RiskFormRegistry $registry,
        protected ExcelExportService $excelService,
        protected KepalaOpdResolver $kepalaResolver
    ) {}

    /**
     * Mengambil data laporan terstruktur untuk formulir tertentu.
     *
     * @return array<string, mixed>
     */
    public function getLaporan(string $formCode, ?string $opdId, ?int $tahun, User $user): array
    {
        $opd = $this->resolveOpd($opdId, $user);
        $periode = $this->resolvePeriode($tahun);
        $cleanCode = strtolower(trim($formCode));

        $handler = $this->registry->getForLaporan($cleanCode);

        // 1. Ambil status pengajuan audit resmi
        $submission = PengajuanPenilaianRisiko::where('opd_id', $opd->id)
            ->where('periode_penilaian_id', $periode->id)
            ->with(['kepalaOpd', 'auditor', 'pengawas', 'approvedBy'])
            ->first();

        $isApproved = (bool) ($submission && $submission->status === PengajuanPenilaianRisiko::STATUS_APPROVED);

        // 2. Tentukan pejabat penandatangan (prioritaskan pengesahan Kepala SKPD tersimpan, fallback ke Pegawai/Form 2B/2C/3B)
        $resolvedKepala = $this->kepalaResolver->resolve($opd, $periode, $submission);
        $penandatanganNama = $resolvedKepala['nama'] ?? '........................';
        $penandatanganNip = $resolvedKepala['nip'] ?? '........................';
        $penandatanganJabatan = $resolvedKepala['jabatan'];
        $penandatanganTempat = $submission?->kepala_opd_ttd_tempat ?: 'Cianjur';
        $tanggalPengesahan = $submission?->kepala_opd_ttd_tanggal
            ? $submission->kepala_opd_ttd_tanggal->translatedFormat('d F Y')
            : ($submission?->kepala_opd_approved_at
                ? $submission->kepala_opd_approved_at->translatedFormat('d F Y')
                : ($submission?->approved_at
                    ? $submission->approved_at->translatedFormat('d F Y')
                    : now()->translatedFormat('d F Y')));

        // 3. Ambil data formulir dari handler
        $content = null;
        if ($handler instanceof LaporanFormHandlerInterface) {
            $content = $handler->getLaporanData($opd, $periode, $user);
        } else {
            // Fallback memanfaatkan getReviewData jika handler belum mengimplementasikan LaporanFormHandlerInterface khusus
            if ($submission) {
                $reviewResult = $handler->getReviewData($submission, [], $user);
                $content = $reviewResult['data'] ?? null;
            }
        }

        return [
            'form_code' => $cleanCode,
            'form_title' => $handler->getName(),
            'opd' => [
                'id' => $opd->id,
                'nama' => $opd->nama,
                'kode' => $opd->kode,
            ],
            'periode' => [
                'id' => $periode->id,
                'tahun' => $periode->tahun_penilaian,
                'nama' => $periode->nama,
            ],
            'available_periodes' => $this->getAvailablePeriodes(),
            'audit_status' => [
                'submission_id' => $submission?->id,
                'status' => $submission?->status ?? PengajuanPenilaianRisiko::STATUS_DRAFT,
                'current_tier' => $submission?->current_tier ?? PengajuanPenilaianRisiko::TIER_OPERATOR,
                'is_approved' => $isApproved,
                'approved_at' => $submission?->approved_at?->toIso8601String(),
                'approved_by_name' => $submission?->approvedBy?->name,
                'catatan_umum' => $submission?->catatan_umum,
            ],
            'penandatangan' => [
                'nama' => $penandatanganNama,
                'nip' => $penandatanganNip,
                'jabatan' => $penandatanganJabatan,
                'tempat' => $penandatanganTempat,
                'tanggal' => $tanggalPengesahan,
                'ttd_data' => $submission?->kepala_opd_ttd_data,
            ],
            'content' => $content,
        ];
    }

    /**
     * Mengalirkan file ekspor spreadsheet (.xlsx) resmi dengan validasi status persetujuan.
     */
    public function exportExcel(string $formCode, ?string $opdId, ?int $tahun, User $user): StreamedResponse
    {
        $opd = $this->resolveOpd($opdId, $user);
        $periode = $this->resolvePeriode($tahun);
        $cleanCode = strtolower(trim($formCode));

        $handler = $this->registry->getForLaporan($cleanCode);

        $submission = PengajuanPenilaianRisiko::where('opd_id', $opd->id)
            ->where('periode_penilaian_id', $periode->id)
            ->first();

        $isApproved = (bool) ($submission && $submission->status === PengajuanPenilaianRisiko::STATUS_APPROVED);

        if (! $isApproved) {
            throw new AuthorizationException(
                'Dokumen Laporan Resmi hanya dapat diunduh jika status pengajuan penilaian risiko OPD telah disetujui penuh (Approved) oleh Inspektorat.'
            );
        }

        $laporanData = $this->getLaporan($cleanCode, (string) $opd->id, (int) $periode->tahun_penilaian, $user);

        $headers = [];
        $rows = [];

        if ($handler instanceof LaporanFormHandlerInterface) {
            $headers = $handler->getExcelHeaders();
            $normalizedContent = json_decode(json_encode($laporanData['content'] ?? []), true);
            $rows = $handler->getExcelRows(is_array($normalizedContent) ? $normalizedContent : []);
        } else {
            $headers = ['Informasi', 'Keterangan'];
            $rows = [
                ['Formulir', $handler->getName()],
                ['Status', 'Format tabel ekspor sedang dalam penyesuaian tahap lanjut'],
            ];
        }

        $title = sprintf('LAPORAN %s - %s', mb_strtoupper($handler->getName()), mb_strtoupper($opd->nama));
        $filename = sprintf('Laporan_%s_%s_%d', strtoupper($cleanCode), preg_replace('/[^a-zA-Z0-9]/', '_', $opd->nama), $periode->tahun_penilaian);

        $metadata = [
            'Perangkat Daerah' => $opd->nama,
            'Tahun Penilaian' => (string) $periode->tahun_penilaian,
            'Status Audit' => 'DISETUJUI (APPROVED) INSPEKTORAT',
            'Penandatangan' => sprintf('%s (NIP: %s)', $laporanData['penandatangan']['nama'], $laporanData['penandatangan']['nip']),
        ];

        return $this->excelService->streamExport($filename, $title, $headers, $rows, $metadata);
    }

    protected function resolveOpd(?string $opdId, User $user): Opd
    {
        // Pengguna terisolasi OPD (Operator OPD & Kepala OPD ber-role Executive) wajib hanya mengakses OPD miliknya.
        if ($user->isRestrictedToOpd()) {
            if (! $user->opd_id) {
                throw new AuthorizationException('Akun Anda belum terhubung dengan Perangkat Daerah (OPD).');
            }

            if ($opdId !== null && $opdId !== '' && $opdId !== (string) $user->opd_id) {
                throw new AuthorizationException('Anda tidak memiliki akses untuk melihat laporan Perangkat Daerah lain.');
            }

            $targetOpdId = (string) $user->opd_id;
        } elseif ($user->isScopedPengawas() || $user->isScopedAuditor()) {
            $isPengawas = $user->isScopedPengawas();
            $assignedIds = $isPengawas
                ? $user->pengawasAssignedOpdIds()
                : $user->strictlyAssignedAuditorOpdIds();

            if ($assignedIds === []) {
                throw new AuthorizationException(
                    $isPengawas
                        ? 'Akun Pengawas Anda belum memiliki penugasan Perangkat Daerah binaan.'
                        : 'Akun Evaluator Anda belum memiliki penugasan Perangkat Daerah binaan.'
                );
            }

            if ($opdId !== null && $opdId !== '' && ! in_array($opdId, $assignedIds, true)) {
                throw new AuthorizationException('Perangkat Daerah tersebut tidak termasuk dalam penugasan binaan Anda.');
            }

            $targetOpdId = ($opdId !== null && $opdId !== '') ? $opdId : $assignedIds[0];
        } else {
            $targetOpdId = $opdId ?: (string) $user->opd_id;
        }

        if (! $targetOpdId) {
            $firstOpd = Opd::where('is_active', true)->orderBy('urutan')->first();
            if (! $firstOpd) {
                throw new NotFoundHttpException('Perangkat Daerah tidak ditemukan.');
            }

            return $firstOpd;
        }

        $opd = Opd::find($targetOpdId);
        if (! $opd) {
            throw new NotFoundHttpException('Perangkat Daerah dengan ID tersebut tidak ditemukan.');
        }

        return $opd;
    }

    protected function resolvePeriode(?int $tahun): PeriodePenilaian
    {
        if ($tahun) {
            $periode = PeriodePenilaian::where('tahun_penilaian', $tahun)->first();
            if ($periode) {
                return $periode;
            }
        }

        $activePeriode = PeriodePenilaian::where('status', 'aktif')->first();
        if ($activePeriode) {
            return $activePeriode;
        }

        $latestPeriode = PeriodePenilaian::orderBy('tahun_penilaian', 'desc')->first();
        if (! $latestPeriode) {
            throw new NotFoundHttpException('Periode penilaian belum dikonfigurasi di sistem.');
        }

        return $latestPeriode;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function getAvailablePeriodes(): array
    {
        return PeriodePenilaian::orderByDesc('tahun_penilaian')
            ->get()
            ->map(fn (PeriodePenilaian $periode) => [
                'id' => (string) $periode->id,
                'tahun_penilaian' => (int) $periode->tahun_penilaian,
                'nama' => (string) $periode->nama_periode,
                'rentang_tahun' => $periode->rentang_tahun !== '' ? $periode->rentang_tahun : (string) $periode->tahun_penilaian,
                'status' => (string) $periode->status,
            ])
            ->values()
            ->all();
    }
}
