<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\DestroyAllAuditLogsRequest;
use App\Http\Resources\AuditLogResource;
use App\Services\Audit\AuditLogQueryService;
use App\Services\Audit\AuditLogService;
use App\Services\Export\ExcelExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function __construct(
        protected AuditLogService $auditLogService,
        protected AuditLogQueryService $auditLogQueryService
    ) {}

    /**
     * Export Audit Logs data to Excel (.xlsx).
     */
    public function export(Request $request, ExcelExportService $exportService): StreamedResponse|JsonResponse
    {
        $user = $request->user();
        if ($user->isRegionalLeader() || (! $user->can('audit.export') && ! $user->can('audit.view'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengekspor log audit keamanan.');
        }

        $isArchive = $request->boolean('archive') || $request->input('type') === 'archive';
        if ($isArchive && ! $this->auditLogQueryService->isSystemOrSuperadmin($user)) {
            abort(403, 'Hanya Superadmin yang berhak mengekspor arsip permanen.');
        }

        return $this->auditLogQueryService->streamOrQueueExport(
            user: $user,
            filters: $request->only(['search', 'module', 'action', 'date_from', 'date_to']),
            isArchive: $isArchive,
            isForceDirect: $request->boolean('direct'),
            isAsyncRequested: $request->boolean('async'),
            exportService: $exportService
        );
    }

    /**
     * Get audit logs with search, filter, and pagination.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        if ($request->user()->isRegionalLeader() || ! $request->user()->can('audit.view')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat log audit keamanan.');
        }

        $perPage = (int) $request->input('per_page', 15);
        if ($perPage < 5 || $perPage > 250) {
            $perPage = 15;
        }

        $filters = $request->only(['search', 'module', 'action', 'date_from', 'date_to', 'auditable_type', 'auditable_id']);

        $logs = $this->auditLogService->listLogs($filters, $perPage, $request->user());

        return AuditLogResource::collection($logs);
    }

    /**
     * Permanently destroy all active audit logs (Hard Delete).
     * Restricted strictly to Superadmin with password verification.
     */
    public function destroyAll(DestroyAllAuditLogsRequest $request): JsonResponse
    {
        $user = $request->user();
        $password = (string) $request->input('password');

        if (! Hash::check($password, $user->password)) {
            return response()->json([
                'message' => 'Kata sandi konfirmasi tidak sesuai. Pembersihan seluruh log dibatalkan demi keamanan.',
                'errors' => [
                    'password' => ['Kata sandi akun Superadmin tidak valid.'],
                ],
            ], 422);
        }

        $deletedCount = $this->auditLogService->destroyAllLogs($user);

        return response()->json([
            'message' => "Seluruh data log audit ({$deletedCount} log) berhasil dikosongkan secara permanen.",
            'deleted_count' => $deletedCount,
        ]);
    }
}
