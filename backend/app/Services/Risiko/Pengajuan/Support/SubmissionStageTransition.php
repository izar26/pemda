<?php

declare(strict_types=1);

namespace App\Services\Risiko\Pengajuan\Support;

use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoHistory;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Services\Risiko\Registry\RiskFormRegistry;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\ValidationException;

class SubmissionStageTransition
{
    public function __construct(
        protected RiskFormRegistry $registry,
    ) {}

    public function freshSubmission(PengajuanPenilaianRisiko $submission): PengajuanPenilaianRisiko
    {
        return $submission->fresh([
            'opd',
            'periodePenilaian',
            'auditor',
            'kepalaOpd',
            'pengawas',
            'items.reviewedBy',
            'histories.user',
        ]);
    }

    /**
     * Validate that all required form items sitting at `$expectedTier` have `$statusField === approved`.
     *
     * @return EloquentCollection<int, PengajuanPenilaianRisikoItem>
     */
    public function assertRequiredFormsReady(
        PengajuanPenilaianRisiko $lockedSubmission,
        string $expectedTier,
        string $statusField,
        string $notReadyMessage,
    ): EloquentCollection {
        $allItems = $lockedSubmission->items()->get();
        $requiredItems = $allItems->whereIn('form_code', $this->registry->getCodes());

        $notReadyCount = $requiredItems->filter(function (PengajuanPenilaianRisikoItem $item) use ($expectedTier, $statusField) {
            return $item->current_tier !== $expectedTier
                || $item->{$statusField} !== PengajuanPenilaianRisikoItem::STATUS_APPROVED;
        })->count();

        if ($requiredItems->isEmpty() || $notReadyCount > 0) {
            throw ValidationException::withMessages([
                'status' => [$notReadyMessage],
            ]);
        }

        return $allItems;
    }

    public function recordHistory(
        string $pengajuanId,
        string $action,
        string $catatan,
        string $userId,
        ?string $formCode = null,
    ): void {
        PengajuanPenilaianRisikoHistory::create([
            'pengajuan_id' => $pengajuanId,
            'form_code' => $formCode,
            'action' => $action,
            'catatan' => $catatan,
            'user_id' => $userId,
            'created_at' => now(),
        ]);
    }

    public function validateRegistryFormCode(string $formCode): string
    {
        $cleanFormCode = strtolower(trim($formCode));
        if (! in_array($cleanFormCode, $this->registry->getCodes(), true)) {
            throw ValidationException::withMessages([
                'form_code' => ['Kode formulir tidak valid.'],
            ]);
        }

        return $cleanFormCode;
    }

    public function assertReviewStatusAndNote(
        string $status,
        ?string $note,
        string $statusError,
        string $noteField,
        string $noteError,
    ): void {
        if (! in_array($status, [PengajuanPenilaianRisikoItem::STATUS_APPROVED, PengajuanPenilaianRisikoItem::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages([
                'status' => [$statusError],
            ]);
        }

        if ($status === PengajuanPenilaianRisikoItem::STATUS_REJECTED && strlen(trim((string) $note)) < 5) {
            throw ValidationException::withMessages([
                $noteField => [$noteError],
            ]);
        }
    }
}
