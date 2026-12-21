<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\KonteksOperasional;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

final class PriorityRiskContext
{
    public function __construct(private string $opdId, private string $periodId) {}

    private function scope($query)
    {
        return $query->where('opd_id', $this->opdId)->where('periode_penilaian_id', $this->periodId);
    }

    private function operationalScope($query)
    {
        return $query->whereIn('konteks_operasional_id', $this->scope(KonteksOperasional::query())->select('id'));
    }

    public function filter(Builder $query, array $filters): void
    {
        foreach (['category', 'program', 'sasaran'] as $field) {
            $value = trim($filters[$field] ?? '');
            if ($value === '') {
                continue;
            }
            $pattern = '%'.mb_strtolower($value).'%';
            if ($field === 'category') {
                $query->whereRaw('LOWER(kategori_risiko) LIKE ?', [$pattern]);
            } elseif ($field === 'sasaran') {
                $matches = IdentifikasiRisikoOpdItem::query()->where(fn ($q) => $q
                    ->whereHas('sasaran', fn ($s) => $this->scope($s)->whereRaw('LOWER(sasaran) LIKE ?', [$pattern]))
                    ->orWhere(fn ($s) => $s->whereNull('sasaran_penilaian_id')->whereRaw('LOWER(sasaran_kustom) LIKE ?', [$pattern])));
                $query->where('source', '3b')->whereIn('id', $matches->select('id'));
            } else {
                $program = fn ($q) => $this->operationalScope($q)->where('jenis', 'program')->whereRaw('LOWER(nama) LIKE ?', [$pattern]);
                $matches = IdentifikasiRisikoOpdOperasionalItem::whereHas('subKegiatan', fn ($q) => $this->operationalScope($q)->where(fn ($item) => $item
                    ->where($program)->orWhereHas('parent', $program)->orWhereHas('parent.parent', $program)));
                $query->where('source', '3c')->whereIn('id', $matches->select('id'));
            }
        }
        if ($priority = $filters['priority'] ?? null) {
            $query->where('skala_residual', $priority === 'manual' ? '<=' : '>', 9);
        }
    }

    public function attach(Collection $rows): void
    {
        foreach ($rows->groupBy('source') as $source => $group) {
            $strategic = $source === '3b';
            $items = $strategic
                ? IdentifikasiRisikoOpdItem::with(['sasaran' => $this->scope(...), 'sasaran.tujuan' => $this->scope(...), 'indikator' => $this->scope(...)])
                : IdentifikasiRisikoOpdOperasionalItem::with([
                    'subKegiatan' => $this->operationalScope(...),
                    'subKegiatan.parent' => $this->operationalScope(...),
                    'subKegiatan.parent.parent' => $this->operationalScope(...),
                    'subKegiatan.indikators',
                    'konteksIndikator' => fn ($q) => $q->whereHas('item', $this->operationalScope(...)),
                ]);
            $byId = $items->whereKey($group->pluck('id')->all())->get()->keyBy('id');
            foreach ($group as $row) {
                $item = $byId->get($row->id);
                if (! $item) {
                    continue;
                }
                $row->indikator = $item->resolved_indikator;
                if ($strategic) {
                    $row->tujuan = $item->sasaran?->tujuan?->tujuan;
                    $row->sasaran = $item->resolved_sasaran;
                } else {
                    $row->program = $item->resolved_program;
                    $row->kegiatan = $item->resolved_kegiatan;
                    $row->sub_kegiatan = $item->resolved_sub_kegiatan;
                    $row->probis = $item->probis;
                }
            }
        }
    }
}
