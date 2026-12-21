<?php

declare(strict_types=1);

namespace App\Services\Risiko\Monitoring;

use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;
use App\Policies\Risiko\PostApprovalMonitoringPolicy;
use App\Services\Perencanaan\Support\PeriodeWriteGuard;

final class MonitoringContextResolver
{
    public function __construct(private readonly PostApprovalMonitoringPolicy $policy) {}

    public function evaluation(?PeriodePenilaian $active): ?PeriodePenilaian
    {
        return $active ? PeriodePenilaian::where('tahun_penilaian', $active->tahun_penilaian - 1)->first() : null;
    }

    public function phase(PeriodePenilaian $active): string
    {
        $today = today()->toDateString();

        return match (true) {
            ! $active->monitoring_tanggal_mulai || ! $active->monitoring_tanggal_akhir => 'NOT_CONFIGURED',
            $today < $active->monitoring_tanggal_mulai => 'NOT_STARTED',
            $today <= $active->monitoring_tanggal_akhir => 'OPEN',
            $today <= $active->monitoring_tanggal_perpanjangan => 'EXTENDED',
            default => 'EXPIRED'
        };
    }

    public function assertEditable(string $opd, ?string $id): void
    {
        $active = PeriodePenilaian::where('status', 'aktif')->first();
        $evaluation = $this->evaluation($active);
        abort_unless($evaluation, 409, 'Tahun evaluasi tidak tersedia.');
        PeriodeWriteGuard::assertSame($evaluation->id, $id);
        abort_unless(in_array($this->phase($active), ['OPEN', 'EXTENDED']), 423, 'Jadwal pemantauan tidak terbuka.');
        abort_unless($this->submission($opd, $id)?->isApproved(), 403, 'Pengelolaan risiko tahun evaluasi belum disahkan Final (Approved) oleh Pengawas.');
    }

    private function submission(string $opd, string $id): ?PengajuanPenilaianRisiko
    {
        return PengajuanPenilaianRisiko::where('opd_id', $opd)->where('periode_penilaian_id', $id)->first();
    }

    public function resolve(User $user, ?string $opd): array
    {
        $active = PeriodePenilaian::where('status', 'aktif')->first();
        $evaluation = $this->evaluation($active);
        $policy = $this->policy;
        $submission = null;
        if ($evaluation && $opd) {
            request()->attributes->set('monitoring_evaluation_id', $evaluation->id);
            abort_unless($policy->viewPemantauan($user, $opd) || $policy->viewKejadian($user, $opd), 403);
            $submission = $this->submission($opd, $evaluation->id);
        }
        $status = match (true) {
            ! $active => 'NO_ACTIVE_YEAR',
            ! $evaluation => 'NO_EVALUATION_YEAR',
            ! $opd => 'SELECT_OPD',
            ! $submission => 'NO_SUBMISSION',
            ! $submission->isApproved() => 'WAITING_APPROVAL',
            default => $this->phase($active),
        };
        $open = in_array($status, ['OPEN', 'EXTENDED'], true);

        return [
            'active_period' => $active?->only(['id', 'tahun_penilaian']),
            'evaluation_period' => $evaluation?->only(['id', 'tahun_penilaian']),
            'submission' => ['status' => $submission?->status, 'is_approved' => $submission?->isApproved() ?? false],
            'schedule' => [
                'start' => $active?->monitoring_tanggal_mulai,
                'end' => $active?->monitoring_tanggal_akhir,
                'extended_until' => $active?->monitoring_tanggal_perpanjangan,
            ],
            'status' => $status,
            'permissions' => [
                'edit_form_9' => $open && $policy->editPemantauan($user, $opd),
                'create_form_10' => $open && $policy->createKejadian($user, $opd),
                'edit_form_10' => $open && $policy->editKejadian($user, $opd),
                'delete_form_10' => $open && $policy->deleteKejadian($user, $opd),
            ],
        ];
    }
}
