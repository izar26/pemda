<?php

declare(strict_types=1);

namespace App\Http\Resources\Perencanaan;

use App\Models\Perencanaan\TujuanIndikator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TujuanIndikator
 */
class TujuanIndikatorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'periode_penilaian_id' => $this->periode_penilaian_id,
            'opd_id' => $this->opd_id,
            'tujuan_penilaian_id' => $this->tujuan_penilaian_id,
            'indikator' => $this->indikator,
            'target' => $this->target,
            'satuan' => $this->satuan,
            'urutan' => $this->urutan,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
