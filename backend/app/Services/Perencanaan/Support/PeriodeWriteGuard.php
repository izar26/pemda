<?php

namespace App\Services\Perencanaan\Support;

use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\PemantauanPengendalianRisiko;
use App\Models\Risiko\PencatatanKejadianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\StatusKejadianRisikoOpd;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PeriodeWriteGuard
{
    public static function check(Request $request, PeriodePenilaian $active): void
    {
        $ids = [$request->input('periode_penilaian_id'), $request->header('X-Periode-Id')];
        if ($request->route('id') && $request->is('api/pengawasan/review-risiko/*', 'api/risiko/pengajuan/*')) {
            $ids[] = PengajuanPenilaianRisiko::whereKey($request->route('id'))->value('periode_penilaian_id');
        }
        foreach (array_filter($ids) as $id) {
            self::assertSame($active->id, $id);
        }
        if ($request->filled('tahun') && (int) $request->input('tahun') !== $active->tahun_penilaian) {
            abort(409, 'Tahun laporan tidak sesuai tahun aktif.');
        }
        if (! array_filter($ids) && ! $request->filled('tahun') && PeriodePenilaian::whereKeyNot($active->id)->exists()) {
            throw ValidationException::withMessages(['periode_penilaian_id' => 'Sertakan tahun penilaian saat membuka formulir.']);
        }
        if ($request->is('api/perencanaan/*/copy')) {
            $source = $request->input('source_periode_id');
            if (! is_string($source) || ! Str::isUuid($source)
                || ! PeriodePenilaian::whereKey($source)->where('tahun_penilaian', '<', $active->tahun_penilaian)->exists()) {
                throw ValidationException::withMessages(['source_periode_id' => 'Pilih tahun sumber sebelum tahun aktif.']);
            }
        }
        $request->attributes->set('write_periode_id', $active->id);
        if ($request->is('api/risiko/kejadian-risiko*') && $request->filled('tanggal_kejadian')) {
            $request->attributes->set('incident_year', $active->tahun_penilaian);
        }
    }

    public static function assertSame(string $active, mixed $id): void
    {
        abort_if($id !== $active, 409, 'Tahun penilaian sudah berubah atau tidak aktif. Data belum disimpan.');
    }

    public static function checkModel(Model $model): void
    {
        $active = request()->attributes->get('write_periode_id');
        if (! $active) {
            return;
        }
        if (request()->routeIs('monitoring.*')
            && Str::startsWith($model::class, ['App\\Models\\Risiko\\', 'App\\Models\\Perencanaan\\', 'App\\Models\\Pengawasan\\'])
            && ! in_array($model::class, [
                PemantauanPengendalianRisiko::class,
                PencatatanKejadianRisiko::class,
                StatusKejadianRisikoOpd::class,
            ], true)) {
            abort(409, 'Pemantauan tidak boleh mengubah dokumen sumber.');
        }
        foreach (['tujuan_penilaian_id' => TujuanPenilaian::class,
            'sasaran_penilaian_id' => SasaranPenilaian::class,
            'indikator_penilaian_id' => IndikatorPenilaian::class] as $key => $type) {
            if (! $model->isDirty($key) || ! $model->getAttribute($key)) {
                continue;
            }
            $parent = $type::whereKey($model->getAttribute($key))->where('periode_penilaian_id', $active);
            if ($opd = $model->getAttributes()['opd_id'] ?? null) {
                $parent->where('opd_id', $opd);
            }
            if (! $parent->exists()) {
                throw ValidationException::withMessages([$key => 'Referensi harus berasal dari OPD dan tahun penilaian yang sama.']);
            }
        }
        foreach ([$model->getRawOriginal('periode_penilaian_id'), $model->getAttributes()['periode_penilaian_id'] ?? null] as $id) {
            if ($id !== null) {
                self::assertSame($active, $id);
            }
        }
    }
}
