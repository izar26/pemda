<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Jobs\ProcessAuditLogExportJob;
use App\Models\AuditLog;
use App\Models\AuditLogArchive;
use App\Models\User;
use App\Services\Export\ExcelExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogQueryService
{
    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    public function isSystemOrSuperadmin(User $user): bool
    {
        return $user->hasRole('Superadmin') || $user->roles()->where('is_system', true)->exists();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function streamOrQueueExport(
        User $user,
        array $filters,
        bool $isArchive,
        bool $isForceDirect,
        bool $isAsyncRequested,
        ExcelExportService $exportService
    ): StreamedResponse|JsonResponse {
        $modelClass = $isArchive ? AuditLogArchive::class : AuditLog::class;
        $query = $modelClass::query()->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        $this->auditLogService->applyGhostFilter($query, $user);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('user_name', 'like', "%{$search}%")
                        ->orWhere('user_nip', 'like', "%{$search}%")
                        ->orWhere('user_email', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('ip_address', 'like', "%{$search}%");
                });
            }
        }

        if (! empty($filters['module']) && $filters['module'] !== 'all') {
            $query->where('module', $filters['module']);
        }

        if (! empty($filters['action']) && $filters['action'] !== 'all') {
            $query->where('action', $filters['action']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $headers = [
            'No',
            'Waktu Aktivitas (WIB)',
            'Nama Pengguna',
            'NIP Pegawai',
            'Email',
            'Modul Sistem',
            'Kode Aksi / Event',
            'Deskripsi Ringkas Aktivitas Log',
            'Alamat IP',
            'Browser / User Agent',
        ];

        $generator = function () use ($query) {
            $no = 1;
            foreach ($query->lazy(500) as $log) {
                yield [
                    $no++,
                    $log->created_at ? $log->created_at->format('d/m/Y H:i:s') : '-',
                    $log->user_name ?? 'Sistem',
                    $log->user_nip ?? '-',
                    $log->user_email ?? '-',
                    $log->module ?? '-',
                    $log->action ?? '-',
                    $log->description ?? '-',
                    $log->ip_address ?? '-',
                    $log->user_agent ?? '-',
                ];
            }
        };

        $metadata = [
            'Tipe Log Audit' => $isArchive ? 'Arsip Permanen (WORM)' : 'Log Operasional (Aktif)',
        ];
        if (! empty($filters['search'])) {
            $metadata['Kata Kunci Pencarian'] = $filters['search'];
        }
        if (! empty($filters['module']) && $filters['module'] !== 'all') {
            $metadata['Filter Modul'] = $filters['module'];
        }

        $filename = $isArchive ? 'Arsip_Log_Audit_Permanen_PEMDA' : 'Log_Audit_Keamanan_PEMDA';
        $title = $isArchive ? 'LAPORAN ARSIP PERMANEN LOG AUDIT KEAMANAN (WORM)' : 'LAPORAN REKAPITULASI LOG AUDIT KEAMANAN SISTEM';

        $totalCount = (clone $query)->count();

        if (($totalCount > 2500 || $isAsyncRequested) && ! $isForceDirect) {
            $jobId = (string) Str::uuid();

            Cache::put("export_job_{$jobId}", [
                'status' => 'processing',
                'user_id' => $user->id,
                'progress' => 0,
                'total_rows' => $totalCount,
                'created_at' => now()->toIso8601String(),
            ], now()->addHours(2));

            ProcessAuditLogExportJob::dispatch(
                jobId: $jobId,
                userId: $user->id,
                filters: array_intersect_key($filters, array_flip(['search', 'module', 'action', 'date_from', 'date_to'])),
                isArchive: $isArchive,
                filename: $filename
            );

            return response()->json([
                'status' => 'queued',
                'job_id' => $jobId,
                'total_rows' => $totalCount,
                'message' => "Dataset log audit berukuran besar ({$totalCount} rekam data). Ekspor diproses melalui antrean worker latar belakang.",
            ], 202);
        }

        return $exportService->streamExport(
            filename: $filename,
            title: $title,
            headers: $headers,
            rows: $generator(),
            metadata: $metadata
        );
    }
}
