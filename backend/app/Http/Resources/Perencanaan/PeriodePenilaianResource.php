<?php

declare(strict_types=1);

namespace App\Http\Resources\Perencanaan;

use App\Models\Perencanaan\PeriodePenilaian;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PeriodePenilaian
 */
class PeriodePenilaianResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $today = Carbon::today();
        $endDate = $this->tanggal_akhir ? Carbon::parse($this->tanggal_akhir)->startOfDay() : null;
        $extDate = $this->tanggal_perpanjangan ? Carbon::parse($this->tanggal_perpanjangan)->startOfDay() : null;
        $effectiveEnd = $this->getEffectiveEndDate();

        $sisaHari = $endDate ? (int) $today->diffInDays($endDate, false) : null;
        $sisaHariToleransi = $extDate ? (int) $today->diffInDays($extDate, false) : null;
        $sisaHariEfektif = $effectiveEnd ? (int) $today->diffInDays($effectiveEnd, false) : null;
        $faseWaktu = $this->resolveTimePhase($today);

        return [
            'id' => $this->id,
            'monitoring_tanggal_mulai' => $this->monitoring_tanggal_mulai,
            'monitoring_tanggal_akhir' => $this->monitoring_tanggal_akhir,
            'monitoring_tanggal_perpanjangan' => $this->monitoring_tanggal_perpanjangan,
            'monitoring_alasan_perpanjangan' => $this->monitoring_alasan_perpanjangan,

            'nama_periode' => $this->nama_periode,
            'tahun_mulai' => $this->tahun_mulai,
            'tahun_akhir' => $this->tahun_akhir,
            'tahun_penilaian' => $this->tahun_penilaian,
            'rentang_tahun' => "{$this->tahun_mulai} - {$this->tahun_akhir}",
            'previous_periode_id' => $this->whenHas('previous_periode_id'),
            'override_applied' => $this->whenHas('override_applied'),
            'daftar_tahun' => range($this->tahun_mulai, $this->tahun_akhir),
            'tanggal_mulai' => $this->tanggal_mulai ? Carbon::parse($this->tanggal_mulai)->format('Y-m-d') : null,
            'tanggal_akhir' => $this->tanggal_akhir ? Carbon::parse($this->tanggal_akhir)->format('Y-m-d') : null,
            'tanggal_perpanjangan' => $extDate?->format('Y-m-d'),
            'catatan_perpanjangan' => $this->catatan_perpanjangan,
            'batas_akhir_efektif' => $effectiveEnd?->format('Y-m-d'),
            'fase_waktu' => $faseWaktu,
            'is_masa_toleransi' => $this->isInTolerance($today),
            'is_kadaluarsa' => $this->isExpired($today),
            'status' => $this->status,
            'is_aktif' => $this->status === 'aktif',
            'affected_opd_count' => $this->status === 'aktif' && $request->user()?->can('periode.edit') ? $this->resource->affectedOpdCount() : null,
            'pending_submission_count' => $this->status === 'aktif' && $request->user()?->can('periode.edit') ? $this->pendingSubmissions()->count() : 0,
            'has_transactions' => $this->hasRisikoTransactions(),
            'total_transactions' => $this->getRisikoTransactionsCount(),
            'has_risiko_transactions' => $this->hasRisikoTransactions(),
            'risiko_transactions_count' => $this->getRisikoTransactionsCount(),
            'transaction_counts' => $this->getTransactionCounts(),
            'sisa_hari' => $sisaHari,
            'sisa_hari_toleransi' => $sisaHariToleransi,
            'sisa_hari_efektif' => $sisaHariEfektif,
            'keterangan' => $this->keterangan,
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', function () {
                return $this->creator ? [
                    'id' => $this->creator->id,
                    'name' => $this->creator->name,
                    'nip' => $this->creator->nip,
                ] : null;
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
