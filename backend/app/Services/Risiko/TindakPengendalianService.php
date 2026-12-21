<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Master\MasterPemilikRisiko;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\TindakPengendalianRisiko;
use App\Models\User;
use App\Policies\Risiko\AnalisisRisikoPolicy;
use App\Services\Risiko\Pengajuan\PengajuanReadinessService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TindakPengendalianService
{
    public function __construct(
        private readonly SkalaRisikoService $skala,
        private readonly AnalisisRisikoPolicy $policy,
    ) {}

    public function query(string $opdId, string $periodeId): Builder
    {
        $queries = [];
        foreach ([
            ['3b', 'identifikasi_risiko_opd_items', 'identifikasi_risiko_opds', 'identifikasi_risiko_opd_id', 'risiko_opd_item_id', 'identifikasi_risiko_opd_item_id'],
            ['3c', 'identifikasi_risiko_opd_operasional_items', 'identifikasi_risiko_opd_operasionals', 'identifikasi_risiko_opd_operasional_id', 'risiko_operasional_item_id', 'identifikasi_risiko_opd_operasional_item_id'],
        ] as [$source, $items, $documents, $documentKey, $analysisKey, $rcaKey]) {
            $queries[] = DB::table($items.' as i')
                ->join($documents.' as d', 'd.id', '=', 'i.'.$documentKey)
                ->join('analisis_risikos as a', 'a.'.$analysisKey, '=', 'i.id')
                ->leftJoin('root_cause_analyses as r', 'r.'.$rcaKey, '=', 'i.id')
                ->leftJoin('tindak_pengendalian_risikos as t', 't.analisis_risiko_id', '=', 'a.id')
                ->where('d.opd_id', $opdId)->where('d.periode_penilaian_id', $periodeId)
                ->whereRaw(AnalisisRisikoService::COMPLETE_SQL)
                ->select(
                    'i.id',
                    'i.kode_risiko',
                    'i.pernyataan_risiko',
                    'i.kategori_risiko',
                    'i.pemilik_risiko',
                    'i.uraian_sebab',
                    'i.sumber_risiko',
                    'i.uraian_dampak', 'i.pihak_terkena', 'i.sifat_risiko',
                    'r.why_1', 'r.why_2', 'r.why_3', 'r.why_4', 'r.why_5',
                    'a.inheren_kemungkinan', 'a.inheren_dampak', 'a.residual_kemungkinan', 'a.residual_dampak',
                    'a.pengendalian_ada', 'a.pengendalian_memadai',
                    'i.urutan',
                    'a.id as analysis_id',
                    'a.is_prioritas_manual',
                    'a.rencana_tindak',
                    'r.akar_penyebab',
                    'r.jenis_penyebab as rca_sumber_risiko',
                    'r.kegiatan_pengendalian as rca_kegiatan_pengendalian',
                    't.celah_pengendalian',
                    't.penanggung_jawab',
                    't.target_waktu',
                    't.treated_kemungkinan',
                    't.treated_dampak'
                )
                ->selectRaw("CASE WHEN a.pengendalian_ada = true THEN COALESCE(NULLIF(a.pengendalian_uraian, ''), r.kegiatan_pengendalian) ELSE a.pengendalian_uraian END as pengendalian_uraian")
                ->selectRaw($this->skala->sql('a.inheren_kemungkinan', 'a.inheren_dampak').' as skala_inheren')
                ->selectRaw('? as source', [$source])
                ->selectRaw($this->skala->sql('a.residual_kemungkinan', 'a.residual_dampak').' as skala_residual')
                ->selectRaw($this->skala->sql('t.treated_kemungkinan', 't.treated_dampak').' as skala_treated');
        }

        return DB::query()->fromSub($queries[0]->unionAll($queries[1]), 'risiko_prioritas')
            ->where(fn (Builder $q) => $q->where('skala_residual', '>', 9)->orWhere('is_prioritas_manual', true));
    }

    public function list(string $opdId, string $periodeId, User $user, array $filters = [], bool $forReport = false): array
    {
        abort_unless($this->policy->view($user, $opdId), 403);
        $query = $this->query($opdId, $periodeId);
        $context = new PriorityRiskContext($opdId, $periodeId);
        $context->filter($query, $filters);
        if (! empty($filters['source'])) {
            $query->where('source', $filters['source']);
        }
        if ($search = trim($filters['search'] ?? '')) {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(kode_risiko) LIKE ?', [$pattern])->orWhereRaw('LOWER(pernyataan_risiko) LIKE ?', [$pattern]));
        }
        if (! empty($filters['status'])) {
            $complete = "TRIM(COALESCE(celah_pengendalian, '')) <> '' AND TRIM(COALESCE(rencana_tindak, '')) <> '' AND TRIM(COALESCE(penanggung_jawab, '')) <> '' AND TRIM(COALESCE(target_waktu, '')) <> '' AND treated_kemungkinan IS NOT NULL AND treated_dampak IS NOT NULL";
            $query->whereRaw($filters['status'] === 'complete' ? "($complete)" : "NOT ($complete)");
        }
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 20);
        $total = (clone $query)->count();
        $query->orderBy('source')->orderByDesc('skala_residual')->orderBy('urutan')->orderBy('id');
        if ($forReport) {
            $perPage = max(1, $total);
        } else {
            $query->forPage($page, $perPage);
        }
        $rows = $query->get();
        foreach ($rows->chunk(400) as $batch) {
            $context->attach($batch);
        }
        $rows->each(function ($row): void {
            foreach (['pengendalian_ada', 'pengendalian_memadai'] as $field) {
                if ($row->$field !== null) {
                    $row->$field = (bool) $row->$field;
                }
            }
            $row->complete = self::isComplete((array) $row);
            $row->is_prioritas_manual = (bool) ($row->is_prioritas_manual ?? false);
        });

        return ['items' => $rows, 'pagination' => [
            'current_page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage)),
        ]];
    }

    public function pemilikRisikoOptions(): Collection
    {
        return MasterPemilikRisiko::where('is_active', true)->orderBy('urutan')->get(['id', 'nama']);
    }

    public static function isComplete(array $row): bool
    {
        foreach (['celah_pengendalian', 'rencana_tindak', 'penanggung_jawab', 'target_waktu'] as $field) {
            if (trim((string) ($row[$field] ?? '')) === '') {
                return false;
            }
        }

        return ($row['treated_kemungkinan'] ?? null) !== null && ($row['treated_dampak'] ?? null) !== null;
    }

    public function listCandidates(string $opdId, string $periodeId, User $user, array $filters = []): array
    {
        abort_unless($this->policy->view($user, $opdId), 403);
        $queries = [];
        foreach ([
            ['3b', 'identifikasi_risiko_opd_items', 'identifikasi_risiko_opds', 'identifikasi_risiko_opd_id', 'risiko_opd_item_id', 'identifikasi_risiko_opd_item_id'],
            ['3c', 'identifikasi_risiko_opd_operasional_items', 'identifikasi_risiko_opd_operasionals', 'identifikasi_risiko_opd_operasional_id', 'risiko_operasional_item_id', 'identifikasi_risiko_opd_operasional_item_id'],
        ] as [$source, $items, $documents, $documentKey, $analysisKey, $rcaKey]) {
            $queries[] = DB::table($items.' as i')
                ->join($documents.' as d', 'd.id', '=', 'i.'.$documentKey)
                ->join('analisis_risikos as a', 'a.'.$analysisKey, '=', 'i.id')
                ->leftJoin('root_cause_analyses as r', 'r.'.$rcaKey, '=', 'i.id')
                ->where('d.opd_id', $opdId)
                ->where('d.periode_penilaian_id', $periodeId)
                ->whereRaw(AnalisisRisikoService::COMPLETE_SQL)
                ->select(
                    'i.id',
                    'i.kode_risiko',
                    'i.pernyataan_risiko',
                    'i.kategori_risiko',
                    'i.pemilik_risiko',
                    'i.urutan',
                    'a.id as analysis_id',
                    'a.is_prioritas_manual',
                    'r.akar_penyebab',
                    'r.jenis_penyebab as rca_sumber_risiko'
                )
                ->selectRaw('? as source', [$source])
                ->selectRaw($this->skala->sql('a.residual_kemungkinan', 'a.residual_dampak').' as skala_residual');
        }

        $query = DB::query()->fromSub($queries[0]->unionAll($queries[1]), 'kandidat_prioritas')
            ->where('skala_residual', '<=', 9);

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(kode_risiko) LIKE ?', [$pattern])->orWhereRaw('LOWER(pernyataan_risiko) LIKE ?', [$pattern]));
        }

        $rows = $query->orderBy('source')->orderByDesc('skala_residual')->orderBy('urutan')->orderBy('id')->get();
        $rows->each(fn ($row) => $row->is_prioritas_manual = (bool) ($row->is_prioritas_manual ?? false));

        return ['items' => $rows];
    }

    public function setPrioritasManual(string $source, string $itemId, bool $isPrioritasManual, User $user): array
    {
        $model = $source === '3b' ? IdentifikasiRisikoOpdItem::class : IdentifikasiRisikoOpdOperasionalItem::class;
        $item = $model::with('dokumen')->findOrFail($itemId);
        $opdId = (string) $item->dokumen->opd_id;
        $periodeId = (string) $item->dokumen->periode_penilaian_id;
        abort_unless($this->policy->edit($user, $opdId, $source), 403);
        if (! PeriodePenilaian::whereKey($periodeId)->where('status', 'aktif')->exists()) {
            throw ValidationException::withMessages(['periode' => 'Periode penilaian tidak aktif.']);
        }
        $readiness = app(PengajuanReadinessService::class);
        $readiness->assertOpdCanEdit($opdId, $periodeId, $user, '5');

        $analysisColumn = $source === '3b' ? 'risiko_opd_item_id' : 'risiko_operasional_item_id';
        DB::transaction(function () use ($analysisColumn, $itemId, $isPrioritasManual, $opdId, $periodeId, $user, $readiness) {
            $readiness->assertOpdCanEdit($opdId, $periodeId, $user, '5');
            $analysis = AnalisisRisiko::where($analysisColumn, $itemId)->lockForUpdate()->first();
            if (! $analysis) {
                throw ValidationException::withMessages(['analisis' => 'Risiko harus dianalisis di Form 4 terlebih dahulu.']);
            }
            $isCompleteAnalysis = DB::table('analisis_risikos as a')
                ->where('a.id', $analysis->id)
                ->whereRaw(AnalisisRisikoService::COMPLETE_SQL)
                ->exists();
            if (! $isCompleteAnalysis) {
                throw ValidationException::withMessages(['analisis' => 'Analisis risiko pada Form 4 belum lengkap.']);
            }
            $analysis->update(['is_prioritas_manual' => $isPrioritasManual]);
        });

        return [
            'id' => $itemId,
            'source' => $source,
            'is_prioritas_manual' => $isPrioritasManual,
        ];
    }

    public function save(string $source, string $itemId, array $data, User $user): object
    {
        $model = $source === '3b' ? IdentifikasiRisikoOpdItem::class : IdentifikasiRisikoOpdOperasionalItem::class;
        $item = $model::with('dokumen')->findOrFail($itemId);
        $opdId = (string) $item->dokumen->opd_id;
        $periodeId = (string) $item->dokumen->periode_penilaian_id;
        abort_unless($this->policy->edit($user, $opdId, $source), 403);
        if (! PeriodePenilaian::whereKey($periodeId)->where('status', 'aktif')->exists()) {
            throw ValidationException::withMessages(['periode' => 'Periode penilaian tidak aktif.']);
        }
        $readiness = app(PengajuanReadinessService::class);
        $readiness->assertOpdCanEdit($opdId, $periodeId, $user, '6');
        DB::transaction(function () use ($opdId, $periodeId, $source, $itemId, $data, $user, $readiness) {
            $submission = PengajuanPenilaianRisiko::where('opd_id', $opdId)->where('periode_penilaian_id', $periodeId)->lockForUpdate()->first();
            $readiness->assertOpdCanEdit($opdId, $periodeId, $user, '6');
            if ($submission && ($submission->submitted_at !== null || $submission->status !== PengajuanPenilaianRisiko::STATUS_DRAFT) && ! $submission->items()->where('form_code', '6')->exists()) {
                throw ValidationException::withMessages(['form6' => 'Form 6 tidak termasuk dalam pengajuan ini.']);
            }
            $risk = $this->query($opdId, $periodeId)->where('source', $source)->where('id', $itemId)->first();
            if (! $risk) {
                throw ValidationException::withMessages(['risiko' => 'Risiko ini tidak termasuk risiko prioritas.']);
            }
            $analysis = AnalisisRisiko::lockForUpdate()->findOrFail($risk->analysis_id);
            if (array_key_exists('rencana_tindak', $data)) {
                $analysis->update(['rencana_tindak' => $data['rencana_tindak']]);
            }
            unset($data['rencana_tindak']);
            $penanggungJawab = isset($data['penanggung_jawab']) ? trim((string) $data['penanggung_jawab']) : '';
            if ($penanggungJawab !== '') {
                $data['penanggung_jawab'] = $penanggungJawab;
            } elseif (! empty($risk->pemilik_risiko)) {
                $data['penanggung_jawab'] = $risk->pemilik_risiko;
            } else {
                $data['penanggung_jawab'] = null;
            }
            TindakPengendalianRisiko::updateOrCreate(['analisis_risiko_id' => $analysis->id], $data);
        });
        $row = $this->query($opdId, $periodeId)->where('source', $source)->where('id', $itemId)->first();
        $row->complete = self::isComplete((array) $row);

        return $row;
    }
}
