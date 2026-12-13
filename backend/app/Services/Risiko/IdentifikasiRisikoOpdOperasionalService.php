<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Http\Resources\Risiko\KonteksOperasionalItemResource;
use App\Models\Master\MasterPemilikRisiko;
use App\Models\Master\MasterPenyebabRisiko;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalIndikator;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\User;
use App\Services\Risiko\Concerns\GuardsRiskItemDeletion;
use App\Services\Risiko\Pengajuan\PengajuanReadinessService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IdentifikasiRisikoOpdOperasionalService
{
    use GuardsRiskItemDeletion;

    /**
     * Category abbreviation map for Form 3C (ROO).
     */
    public const KATEGORI_KODE_MAP = [
        'Risiko Operasional' => 'RO',
        'Risiko Fraud' => 'RF',
        'Risiko Belanja' => 'RB',
        'Risiko Pendapatan' => 'RP',
        'Risiko Pembiayaan' => 'RPb',
        'Risiko Kepatuhan' => 'RK',
        'Risiko Strategis' => 'RS',
        'Risiko Reputasi' => 'RR',
    ];

    public function __construct(
        protected PengajuanReadinessService $readinessService,
        protected KonteksOperasionalService $konteksService
    ) {}

    public function resolveKonteksForDocument(IdentifikasiRisikoOpdOperasional $dokumen): KonteksOperasional
    {
        $konteks = KonteksOperasional::where('opd_id', $dokumen->opd_id)
            ->where('periode_penilaian_id', $dokumen->periode_penilaian_id)
            ->first()
            ?? $this->konteksService->getKonteksByOpd((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id);

        if (! $konteks) {
            throw ValidationException::withMessages([
                'konteks' => 'Lengkapi Form 2B terlebih dahulu sebelum menambah Program/Kegiatan/Sub-Kegiatan pada Form 3C.',
            ]);
        }

        return $konteks;
    }

    /**
     * Create or update a Form 2C hierarchy node directly from Form 3C.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveKonteksItem(
        IdentifikasiRisikoOpdOperasional $dokumen,
        array $data,
        ?string $konteksItemId = null,
        ?User $user = null
    ): KonteksOperasionalItem {
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '3c');
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '2c', enforcePrerequisites: false);
        $konteks = $this->resolveKonteksForDocument($dokumen);

        return $this->konteksService->saveItem($konteks, $data, $konteksItemId);
    }

    public function deleteKonteksItem(
        IdentifikasiRisikoOpdOperasional $dokumen,
        string $konteksItemId,
        ?User $user = null
    ): void {
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '3c');
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '2c', enforcePrerequisites: false);
        $konteks = $this->resolveKonteksForDocument($dokumen);

        $this->konteksService->deleteItem($konteks, $konteksItemId);
    }

    /**
     * Reorder Form 2C hierarchy nodes directly from Form 3C.
     *
     * @param  array<int, string>  $orderedIds
     */
    public function reorderKonteksItems(
        IdentifikasiRisikoOpdOperasional $dokumen,
        array $orderedIds,
        ?User $user = null
    ): void {
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '3c');
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '2c', enforcePrerequisites: false);
        $konteks = $this->resolveKonteksForDocument($dokumen);

        $this->konteksService->reorderItems($konteks, $orderedIds);
    }

    /**
     * Resolve active evaluation period ID.
     */
    public function resolvePeriodeId(?string $periodeId = null): string
    {
        if (! empty($periodeId)) {
            return $periodeId;
        }

        $active = PeriodePenilaian::where('status', 'aktif')->first();
        if (! $active) {
            throw ValidationException::withMessages([
                'periode' => 'Tidak ada periode penilaian yang aktif saat ini. Silakan aktifkan periode penilaian terlebih dahulu.',
            ]);
        }

        return (string) $active->id;
    }

    /**
     * Get current Form 3C document with items, sub-kegiatan, and RCA relations.
     */
    public function getCurrentDokumen(string $opdId, ?string $periodeId = null): ?IdentifikasiRisikoOpdOperasional
    {
        $resolvedPeriodeId = $this->resolvePeriodeId($periodeId);

        return IdentifikasiRisikoOpdOperasional::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $resolvedPeriodeId)
            ->with([
                'opd',
                'periode',
                'urusanPemerintahan',
                'items.subKegiatan.parent.parent',
                'items.subKegiatan.indikators',
                'items.konteksIndikator',
                'items.rca',
                'items.analisis.tindakPengendalian',
                'items.analisis.komunikasi',
                'items.analisis.pemantauan',
                'creator',
                'updater',
            ])
            ->first();
    }

    /**
     * Build Form 3C reference metadata (Form 2C hierarchy, Form 3B urusan, active masters, and options).
     *
     * @return array<string, mixed>
     */
    public function getCurrentMetadata(string $opdId, string $periodeId): array
    {
        $konteks2c = KonteksOperasional::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->with([
                'programs.indikators',
                'programs.children.indikators',
                'programs.children.children.indikators',
                'items.parent.parent',
                'items.indikators',
            ])
            ->first()
            ?? $this->konteksService->getKonteksByOpd($opdId, $periodeId);

        $form2cSubKegiatans = [];
        if ($konteks2c && $konteks2c->items) {
            foreach ($konteks2c->items->where('jenis', 'sub_kegiatan') as $sub) {
                $kegiatan = $sub->parent;
                $program = $kegiatan?->parent;

                $firstIndikator = $sub->indikators->first();
                $indikatorStr = $firstIndikator
                    ? $firstIndikator->indikator.($firstIndikator->target ? ' (Target: '.$firstIndikator->target.' '.$firstIndikator->satuan.')' : '')
                    : null;

                $form2cSubKegiatans[] = [
                    'id' => $sub->id,
                    'kode' => $sub->kode,
                    'nama' => $sub->nama,
                    'kegiatan_nama' => $kegiatan ? ($kegiatan->kode ? $kegiatan->kode.' ' : '').$kegiatan->nama : null,
                    'program_nama' => $program ? ($program->kode ? $program->kode.' ' : '').$program->nama : null,
                    'indikator_keluaran' => $indikatorStr,
                ];
            }
        }

        $doc3b = IdentifikasiRisikoOpd::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->with('urusanPemerintahan:id,kode,nama')
            ->first();

        $urusanList = MasterUrusanPemerintahan::where('is_active', true)
            ->orderBy('urutan', 'asc')
            ->select(['id', 'kode', 'nama'])
            ->get();

        return [
            'form_2c_exists' => $konteks2c !== null,
            'konteks_2c_id' => $konteks2c?->id,
            'programs_from_2c' => $konteks2c ? KonteksOperasionalItemResource::collection($konteks2c->programs)->resolve() : [],
            'sub_kegiatans_from_2c' => $form2cSubKegiatans,
            'pemilik_risiko_options' => $this->pemilikRisikoOptions(),
            'probis_options' => [
                'Perencanaan',
                'Penganggaran',
                'Pelaksanaan',
                'Pengadaan / Penatausahaan',
                'Pelaporan',
                'Pengawasan / Evaluasi',
            ],
            'urusan_from_3b' => $doc3b?->urusanPemerintahan ? [
                'id' => $doc3b->urusanPemerintahan->id,
                'kode' => $doc3b->urusanPemerintahan->kode,
                'nama' => $doc3b->urusanPemerintahan->nama,
            ] : null,
            'urusan_pemerintahans' => $urusanList,
            'kategori_options' => array_keys(self::KATEGORI_KODE_MAP),
            'penyebab_risiko_options' => MasterPenyebabRisiko::activeNames(),
        ];
    }

    /**
     * Create or update Form 3C header (Urusan Pemerintahan, Singkatan OPD, dsb).
     */
    public function saveHeader(array $data, ?User $user = null): IdentifikasiRisikoOpdOperasional
    {
        $opdId = (string) $data['opd_id'];
        $periodeId = $this->resolvePeriodeId($data['periode_penilaian_id'] ?? null);

        // Security check
        $this->readinessService->assertOpdCanEdit($opdId, $periodeId, $user, '3c');

        return DB::transaction(function () use ($data, $opdId, $periodeId, $user) {
            $dokumen = IdentifikasiRisikoOpdOperasional::firstOrNew([
                'opd_id' => $opdId,
                'periode_penilaian_id' => $periodeId,
            ]);

            $isNew = ! $dokumen->exists;
            $opd = Opd::find($opdId);

            $urusanId = $data['master_urusan_pemerintahan_id']
                ?? IdentifikasiRisikoOpd::where('opd_id', $opdId)
                    ->where('periode_penilaian_id', $periodeId)
                    ->value('master_urusan_pemerintahan_id')
                ?? $dokumen->master_urusan_pemerintahan_id;
            if (! $urusanId) {
                throw ValidationException::withMessages(['master_urusan_pemerintahan_id' => 'Pilih urusan pemerintahan pada Form 3B terlebih dahulu.']);
            }

            $singkatanOpd = $data['singkatan_opd'] ?? null;
            if (empty($singkatanOpd)) {
                $singkatanOpd = $dokumen->singkatan_opd ?: ($opd?->singkatan ?: 'OPD');
            }

            $kepalaResolved = $opd ? app(KepalaOpdResolver::class)->resolve($opd) : ['nama' => null, 'nip' => null, 'jabatan' => 'Kepala Perangkat Daerah'];
            $dokumen->master_urusan_pemerintahan_id = $urusanId;
            $dokumen->nama_pemda = $data['nama_pemda'] ?? $dokumen->nama_pemda ?? 'Pemerintah Kabupaten Cianjur';
            $dokumen->singkatan_opd = strtoupper(trim((string) $singkatanOpd));
            $dokumen->nama_kepala_opd = $data['nama_kepala_opd'] ?? $dokumen->nama_kepala_opd ?? $kepalaResolved['nama'];
            $dokumen->nip_kepala_opd = $data['nip_kepala_opd'] ?? $dokumen->nip_kepala_opd ?? $kepalaResolved['nip'];
            $dokumen->jabatan_kepala_opd = $data['jabatan_kepala_opd'] ?? $dokumen->jabatan_kepala_opd ?? $kepalaResolved['jabatan'];

            if ($isNew) {
                $dokumen->created_by = $user?->id;
            }
            $dokumen->updated_by = $user?->id;
            $dokumen->save();

            return $dokumen->load(['urusanPemerintahan', 'opd', 'periode']);
        });
    }

    public function pemilikRisikoOptions(): Collection
    {
        return MasterPemilikRisiko::where('is_active', true)->orderBy('urutan')->get(['id', 'nama']);
    }

    private function resolveAndAssertKonteksNodeAndIndikator(IdentifikasiRisikoOpdOperasional $dokumen, array $data): ?string
    {
        $konteksItem = KonteksOperasionalItem::whereKey($data['operasional_sub_kegiatan_id'])
            ->whereIn('jenis', ['program', 'kegiatan', 'sub_kegiatan'])
            ->whereHas('konteks', fn ($query) => $query->where('opd_id', $dokumen->opd_id)
                ->where('periode_penilaian_id', $dokumen->periode_penilaian_id))
            ->with('indikators')
            ->first();

        if (! $konteksItem) {
            throw ValidationException::withMessages(['operasional_sub_kegiatan_id' => 'Program, kegiatan, atau sub-kegiatan harus berasal dari Form 2C OPD dan periode ini.']);
        }

        $indikatorId = ! empty($data['konteks_operasional_indikator_id'])
            ? (string) $data['konteks_operasional_indikator_id']
            : null;

        if ($indikatorId !== null) {
            $belongsToNode = $konteksItem->indikators->contains(fn (KonteksOperasionalIndikator $ind) => (string) $ind->id === $indikatorId);
            if (! $belongsToNode) {
                throw ValidationException::withMessages([
                    'konteks_operasional_indikator_id' => 'Indikator kinerja yang dipilih tidak termasuk pada Program/Kegiatan/Sub-Kegiatan Form 2C tersebut.',
                ]);
            }

            return $indikatorId;
        }

        if ($konteksItem->indikators->count() > 1) {
            throw ValidationException::withMessages([
                'konteks_operasional_indikator_id' => 'Pilih salah satu indikator kinerja dari Form 2C untuk butir risiko ini.',
            ]);
        }

        $firstIndikator = $konteksItem->indikators->first();

        return $firstIndikator ? (string) $firstIndikator->id : null;
    }

    /**
     * Store new operational risk item in Form 3C and automatically create its RCA slot.
     */
    public function storeItem(IdentifikasiRisikoOpdOperasional $dokumen, array $data, ?User $user = null): IdentifikasiRisikoOpdOperasionalItem
    {
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '3c');

        $resolvedIndikatorId = $this->resolveAndAssertKonteksNodeAndIndikator($dokumen, $data);

        return DB::transaction(function () use ($dokumen, $data, $user, $resolvedIndikatorId) {
            $lastItem = $dokumen->items()->orderBy('urutan', 'desc')->first();
            $nextNumber = $lastItem ? ((int) $lastItem->nomor_urut + 1) : 1;
            $nextUrutan = $lastItem ? ((int) $lastItem->urutan + 1) : 1;

            $tahunPenilaian = $this->resolveTahunPenilaian($dokumen);
            $singkatanOpd = $dokumen->singkatan_opd ?: ($dokumen->opd?->singkatan ?: 'OPD');
            $kategoriRisiko = $data['kategori_risiko'] ?? 'Risiko Operasional';

            $kodeRisiko = $this->generateKodeRisiko(
                $tahunPenilaian,
                $singkatanOpd,
                $kategoriRisiko,
                $nextNumber
            );

            $item = new IdentifikasiRisikoOpdOperasionalItem;
            $item->identifikasi_risiko_opd_operasional_id = $dokumen->id;
            $item->operasional_sub_kegiatan_id = $data['operasional_sub_kegiatan_id'] ?? null;
            $item->konteks_operasional_indikator_id = $resolvedIndikatorId;
            $item->sub_kegiatan_kustom = $data['sub_kegiatan_kustom'] ?? null;
            $item->indikator_keluaran_kustom = $data['indikator_keluaran_kustom'] ?? null;
            $item->probis = $data['probis'] ?? null;
            $item->kategori_risiko = $kategoriRisiko;
            $item->nomor_urut = $nextNumber;
            $item->pernyataan_risiko = trim((string) $data['pernyataan_risiko']);
            $item->kode_risiko = $kodeRisiko;
            $item->pemilik_risiko = ! empty($data['pemilik_risiko']) ? trim((string) $data['pemilik_risiko']) : null;
            $item->sifat_risiko = $data['sifat_risiko'] ?? 'C';
            $item->uraian_sebab = ! empty($data['uraian_sebab']) ? trim((string) $data['uraian_sebab']) : null;
            $item->sumber_risiko = $data['sumber_risiko'] ?? null;
            $item->uraian_dampak = ! empty($data['uraian_dampak']) ? trim((string) $data['uraian_dampak']) : null;
            $item->pihak_terkena = ! empty($data['pihak_terkena']) ? trim((string) $data['pihak_terkena']) : null;
            $item->urutan = $nextUrutan;
            $item->created_by = $user?->id;
            $item->updated_by = $user?->id;
            $item->save();

            // Automatically create paired Root Cause Analysis record for Form 3C
            RootCauseAnalysis::create([
                'source_type' => '3c',
                'identifikasi_risiko_opd_operasional_item_id' => $item->id,
                'created_by' => $user?->id,
            ]);

            return $item->load(['subKegiatan.parent.parent', 'subKegiatan.indikators', 'konteksIndikator', 'rca']);
        });
    }

    /**
     * Update an existing operational risk item in Form 3C.
     */
    public function updateItem(IdentifikasiRisikoOpdOperasionalItem $item, array $data, ?User $user = null): IdentifikasiRisikoOpdOperasionalItem
    {
        $dokumen = $item->dokumen;
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '3c');

        $resolvedIndikatorId = $this->resolveAndAssertKonteksNodeAndIndikator($dokumen, $data);

        return DB::transaction(function () use ($item, $dokumen, $data, $user, $resolvedIndikatorId) {
            $tahunPenilaian = $this->resolveTahunPenilaian($dokumen);
            $singkatanOpd = $dokumen->singkatan_opd ?: ($dokumen->opd?->singkatan ?: 'OPD');
            $kategoriRisiko = $data['kategori_risiko'] ?? $item->kategori_risiko;

            // Re-generate kode risiko if kategori changes
            if ($kategoriRisiko !== $item->kategori_risiko) {
                $item->kode_risiko = $this->generateKodeRisiko(
                    $tahunPenilaian,
                    $singkatanOpd,
                    $kategoriRisiko,
                    (int) $item->nomor_urut
                );
            }

            $item->operasional_sub_kegiatan_id = array_key_exists('operasional_sub_kegiatan_id', $data) ? $data['operasional_sub_kegiatan_id'] : $item->operasional_sub_kegiatan_id;
            $item->konteks_operasional_indikator_id = $resolvedIndikatorId;
            $item->sub_kegiatan_kustom = null;
            $item->indikator_keluaran_kustom = null;
            $item->probis = array_key_exists('probis', $data) ? $data['probis'] : $item->probis;
            $item->kategori_risiko = $kategoriRisiko;
            $item->pernyataan_risiko = trim((string) $data['pernyataan_risiko']);
            $item->pemilik_risiko = ! empty($data['pemilik_risiko']) ? trim((string) $data['pemilik_risiko']) : null;
            $item->sifat_risiko = $data['sifat_risiko'] ?? $item->sifat_risiko;
            if (array_key_exists('uraian_sebab', $data)) {
                $item->uraian_sebab = ! empty($data['uraian_sebab']) ? trim((string) $data['uraian_sebab']) : null;
            }
            if (array_key_exists('sumber_risiko', $data)) {
                $item->sumber_risiko = $data['sumber_risiko'];
            }
            $item->uraian_dampak = ! empty($data['uraian_dampak']) ? trim((string) $data['uraian_dampak']) : null;
            $item->pihak_terkena = ! empty($data['pihak_terkena']) ? trim((string) $data['pihak_terkena']) : null;
            $item->updated_by = $user?->id;
            $item->save();

            return $item->load(['subKegiatan.parent.parent', 'subKegiatan.indikators', 'konteksIndikator', 'rca']);
        });
    }

    /**
     * Delete an operational risk item and cascade-delete its RCA slot.
     */
    public function deleteItem(IdentifikasiRisikoOpdOperasionalItem $item, ?User $user = null): bool
    {
        $dokumen = $item->dokumen;
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '3c');
        $this->assertRiskItemNotReferenced($item, (string) $item->kode_risiko);

        return DB::transaction(function () use ($item, $dokumen) {
            $item->delete();

            // Re-sequence nomor_urut & re-generate codes
            $remainingItems = $dokumen->items()->orderBy('urutan', 'asc')->get();
            $tahunPenilaian = $this->resolveTahunPenilaian($dokumen);
            $singkatanOpd = $dokumen->singkatan_opd ?: ($dokumen->opd?->singkatan ?: 'OPD');

            foreach ($remainingItems as $idx => $remaining) {
                $newNo = $idx + 1;
                $remaining->nomor_urut = $newNo;
                $remaining->urutan = $newNo;
                $remaining->kode_risiko = $this->generateKodeRisiko($tahunPenilaian, $singkatanOpd, $remaining->kategori_risiko, $newNo);
                $remaining->saveQuietly();
            }

            return true;
        });
    }

    /**
     * Reorder risk items in Form 3C.
     */
    public function reorderItems(IdentifikasiRisikoOpdOperasional $dokumen, array $itemIds, ?User $user = null): void
    {
        $this->readinessService->assertOpdCanEdit((string) $dokumen->opd_id, (string) $dokumen->periode_penilaian_id, $user, '3c');

        DB::transaction(function () use ($dokumen, $itemIds) {
            $tahunPenilaian = $this->resolveTahunPenilaian($dokumen);
            $singkatanOpd = $dokumen->singkatan_opd ?: ($dokumen->opd?->singkatan ?: 'OPD');

            foreach ($itemIds as $index => $id) {
                $no = $index + 1;
                $item = $dokumen->items()->where('id', $id)->first();
                if ($item) {
                    $item->urutan = $no;
                    $item->nomor_urut = $no;
                    $item->kode_risiko = $this->generateKodeRisiko($tahunPenilaian, $singkatanOpd, $item->kategori_risiko, $no);
                    $item->save();
                }
            }
        });
    }

    private function resolveTahunPenilaian(IdentifikasiRisikoOpdOperasional $dokumen): string
    {
        return (string) ($dokumen->periode?->tahun_penilaian ?? $dokumen->periode?->tahun_mulai ?? date('Y'));
    }

    /**
     * Generate Kode Risiko matching the Excel template:
     * Format: ROO.[Tahun 2 Digit].[Singkatan OPD].[Singkatan Kategori].[3 Digit Nomor Urut]
     * Contoh: ROO.26.PUTR.RO.001
     */
    public function generateKodeRisiko(string $tahunPenilaian, string $singkatanOpd, string $kategoriRisiko, int $nomorUrut): string
    {
        $twoDigitYear = substr($tahunPenilaian, -2);
        $cleanOpd = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $singkatanOpd) ?: 'OPD');
        $kategoriSingkatan = self::KATEGORI_KODE_MAP[$kategoriRisiko] ?? 'RO';
        $paddedNumber = str_pad((string) $nomorUrut, 3, '0', STR_PAD_LEFT);

        return "ROO.{$twoDigitYear}.{$cleanOpd}.{$kategoriSingkatan}.{$paddedNumber}";
    }
}
