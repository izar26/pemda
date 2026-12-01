<?php

declare(strict_types=1);

namespace App\Services\Master\Rules;

use App\Models\Master\MasterPenyebabRisiko;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PenyebabRisikoRule extends AbstractMasterEntityRule
{
    public function supports(): array
    {
        return ['penyebab-risiko'];
    }

    public function customizeValidationRules(array &$rules, array $config, ?string $ignoreId = null): void
    {
        $rules['nama'] = [
            'required',
            'string',
            'max:255',
            Rule::unique($config['table'], 'nama')->ignore($ignoreId),
        ];
    }

    public function getDeactivationBlocker(object $item): ?string
    {
        if (! $item instanceof MasterPenyebabRisiko) {
            return null;
        }

        $nama = (string) $item->nama;
        $form3bAktif = DB::table('identifikasi_risiko_opd_items as i')
            ->join('identifikasi_risiko_opds as d', 'd.id', '=', 'i.identifikasi_risiko_opd_id')
            ->join('periode_penilaians as p', 'p.id', '=', 'd.periode_penilaian_id')
            ->where('i.sumber_risiko', $nama)
            ->where('p.status', 'aktif')
            ->count();

        $form3cAktif = DB::table('identifikasi_risiko_opd_operasional_items as i')
            ->join('identifikasi_risiko_opd_operasionals as d', 'd.id', '=', 'i.identifikasi_risiko_opd_operasional_id')
            ->join('periode_penilaians as p', 'p.id', '=', 'd.periode_penilaian_id')
            ->where('i.sumber_risiko', $nama)
            ->where('p.status', 'aktif')
            ->count();

        $rcaAktif = DB::table('root_cause_analyses as r')
            ->leftJoin('identifikasi_risiko_opd_items as io', 'io.id', '=', 'r.identifikasi_risiko_opd_item_id')
            ->leftJoin('identifikasi_risiko_opds as do', 'do.id', '=', 'io.identifikasi_risiko_opd_id')
            ->leftJoin('periode_penilaians as po', 'po.id', '=', 'do.periode_penilaian_id')
            ->leftJoin('identifikasi_risiko_opd_operasional_items as iop', 'iop.id', '=', 'r.identifikasi_risiko_opd_operasional_item_id')
            ->leftJoin('identifikasi_risiko_opd_operasionals as dop', 'dop.id', '=', 'iop.identifikasi_risiko_opd_operasional_id')
            ->leftJoin('periode_penilaians as pop', 'pop.id', '=', 'dop.periode_penilaian_id')
            ->where('r.jenis_penyebab', $nama)
            ->where(function ($q): void {
                $q->where('po.status', 'aktif')->orWhere('pop.status', 'aktif');
            })
            ->count();

        if ($form3bAktif > 0 || $form3cAktif > 0 || $rcaAktif > 0) {
            $usageText = $this->formatUsageCounts($form3bAktif, $form3cAktif, $rcaAktif);

            return "Tidak dapat menonaktifkan Sumber / Penyebab Risiko '{$nama}' karena sedang digunakan pada {$usageText} di periode penilaian aktif.";
        }

        return null;
    }

    public function getDeletionBlocker(object $item): ?string
    {
        if (! $item instanceof MasterPenyebabRisiko) {
            return null;
        }

        $nama = (string) $item->nama;
        $form3bCount = DB::table('identifikasi_risiko_opd_items')->where('sumber_risiko', $nama)->count();
        $form3cCount = DB::table('identifikasi_risiko_opd_operasional_items')->where('sumber_risiko', $nama)->count();
        $rcaCount = DB::table('root_cause_analyses')->where('jenis_penyebab', $nama)->count();

        if ($form3bCount > 0 || $form3cCount > 0 || $rcaCount > 0) {
            $usageText = $this->formatUsageCounts($form3bCount, $form3cCount, $rcaCount);

            return "Tidak dapat menghapus Sumber / Penyebab Risiko '{$nama}' karena masih digunakan pada {$usageText}. Ubah referensi terkait terlebih dahulu atau nonaktifkan data ini.";
        }

        return null;
    }

    public function afterUpdate(object $item, array $oldData, array $validated): void
    {
        if (! $item instanceof MasterPenyebabRisiko) {
            return;
        }

        $oldNama = trim((string) ($oldData['nama'] ?? ''));
        $newNama = trim((string) $item->nama);

        if ($oldNama === '' || $newNama === '' || $oldNama === $newNama) {
            return;
        }

        DB::table('identifikasi_risiko_opd_items')->where('sumber_risiko', $oldNama)->update(['sumber_risiko' => $newNama]);
        DB::table('identifikasi_risiko_opd_operasional_items')->where('sumber_risiko', $oldNama)->update(['sumber_risiko' => $newNama]);
        DB::table('root_cause_analyses')->where('jenis_penyebab', $oldNama)->update(['jenis_penyebab' => $newNama]);
    }

    private function formatUsageCounts(int $form3bCount, int $form3cCount, int $rcaCount): string
    {
        $usages = [];
        if ($form3bCount > 0) {
            $usages[] = "{$form3bCount} item Form 3B";
        }
        if ($form3cCount > 0) {
            $usages[] = "{$form3cCount} item Form 3C";
        }
        if ($rcaCount > 0) {
            $usages[] = "{$rcaCount} data RCA";
        }

        return implode(', ', $usages);
    }
}
