<?php

declare(strict_types=1);

namespace App\Http\Resources\Risiko\Concerns;

trait ExtractsDownstreamRiskFlags
{
    /**
     * Build downstream Form 5-8 presence flags from an already-loaded `analisis` relation.
     *
     * @return array{has_analisis: bool, has_rtp: bool, has_komunikasi: bool, has_pemantauan: bool}
     */
    protected function downstreamRiskFlags(): array
    {
        if (! $this->resource->relationLoaded('analisis') || $this->analisis === null) {
            return [
                'has_analisis' => false,
                'has_rtp' => false,
                'has_komunikasi' => false,
                'has_pemantauan' => false,
            ];
        }

        return [
            'has_analisis' => true,
            'has_rtp' => $this->analisis->relationLoaded('tindakPengendalian')
                ? $this->analisis->tindakPengendalian !== null
                : false,
            'has_komunikasi' => $this->analisis->relationLoaded('komunikasi')
                ? $this->analisis->komunikasi !== null
                : false,
            'has_pemantauan' => $this->analisis->relationLoaded('pemantauan')
                ? $this->analisis->pemantauan !== null
                : false,
        ];
    }
}
