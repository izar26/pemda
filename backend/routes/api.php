<?php

use App\Http\Controllers\Api\Admin\ForceDeleteController;
use App\Http\Controllers\Api\AuditLogArchiveController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Content\BannerController;
use App\Http\Controllers\Api\Content\PublicBannerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExportJobController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\OpdController;
use App\Http\Controllers\Api\PegawaiController;
use App\Http\Controllers\Api\Pengawasan\AuditorAssignmentController;
use App\Http\Controllers\Api\Perencanaan\IndikatorPenilaianController;
use App\Http\Controllers\Api\Perencanaan\PeriodePenilaianController;
use App\Http\Controllers\Api\Perencanaan\SasaranPenilaianController;
use App\Http\Controllers\Api\Perencanaan\TujuanIndikatorController;
use App\Http\Controllers\Api\Perencanaan\TujuanPenilaianController;
use App\Http\Controllers\Api\PublicAppConfigController;
use App\Http\Controllers\Api\Risiko\AnalisisRisikoController;
use App\Http\Controllers\Api\Risiko\FraudRiskAssessmentController;
use App\Http\Controllers\Api\Risiko\IdentifikasiRisikoOpdController;
use App\Http\Controllers\Api\Risiko\IdentifikasiRisikoOpdOperasionalController;
use App\Http\Controllers\Api\Risiko\KejadianRisikoController;
use App\Http\Controllers\Api\Risiko\KomunikasiPengendalianController;
use App\Http\Controllers\Api\Risiko\KonteksOperasionalController;
use App\Http\Controllers\Api\Risiko\KonteksPenilaianController;
use App\Http\Controllers\Api\Risiko\LaporanIkuController;
use App\Http\Controllers\Api\Risiko\LaporanRisikoController;
use App\Http\Controllers\Api\Risiko\LaporanRisikoPemdaController;
use App\Http\Controllers\Api\Risiko\MonitoringController;
use App\Http\Controllers\Api\Risiko\PemantauanPengendalianController;
use App\Http\Controllers\Api\Risiko\PengajuanRisikoController;
use App\Http\Controllers\Api\Risiko\PetaRisikoController;
use App\Http\Controllers\Api\Risiko\ProgresOpdController;
use App\Http\Controllers\Api\Risiko\RootCauseAnalysisController;
use App\Http\Controllers\Api\Risiko\TindakPengendalianController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\Survei\SurveiCeeController;
use App\Http\Controllers\Api\Survei\SurveiKelemahanController;
use App\Http\Controllers\Api\Survei\SurveiSimpulanController;
use App\Http\Controllers\Api\SystemSettingController;
use App\Http\Controllers\Api\UserAccountController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// Health check endpoint
Route::get('/ping', function () {
    return response()->json([
        'status' => 'success',
        'message' => 'Backend Laravel API connected successfully!',
        'timestamp' => now()->toIso8601String(),
    ]);
});

// Public Banners (Login Carousel, Public Portals)
Route::get('/content/banners/public', [PublicBannerController::class, 'index']);

// Public Application Identity & Branding Configuration
Route::get('/public/app-config', [PublicAppConfigController::class, 'index']);

// Master OPD (Perangkat Daerah) - Publicly available for dropdowns & registration
Route::get('/opds', [OpdController::class, 'index']);
Route::get('/opds/{opd}', [OpdController::class, 'show'])->whereUuid('opd');

// Authentication Routes
Route::prefix('auth')->group(function () {
    // Public endpoints
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    Route::get('/validate-activation-token', [AuthController::class, 'validateActivationToken'])->middleware('throttle:30,1');
    Route::post('/activate', [AuthController::class, 'activate'])->middleware('throttle:10,1');

    // Step 2: 2FA Verification (Accepts temporary 2fa:verify token)
    Route::middleware(['auth:sanctum', 'ability:2fa:verify'])->group(function () {
        Route::post('/2fa/verify', [AuthController::class, 'verifyTwoFactor']);
    });

    // Fully authenticated endpoints (Denies 2fa-pending tokens)
    Route::middleware(['auth:sanctum', 'two_factor.fully_authenticated'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);

        Route::middleware('forbid.regional_leader')->group(function () {
            Route::post('/profile/email', [AuthController::class, 'requestEmailChange'])->middleware('throttle:3,10,email-send');
            Route::put('/profile/email', [AuthController::class, 'confirmEmailChange'])->middleware('throttle:5,10,email-confirm');
            Route::put('/profile', [AuthController::class, 'updateProfile']);
            Route::put('/password', [AuthController::class, 'changePassword']);

            // 2FA Management
            Route::post('/2fa/setup', [AuthController::class, 'setupTwoFactor']);
            Route::post('/2fa/confirm', [AuthController::class, 'confirmTwoFactor']);
            Route::post('/2fa/disable', [AuthController::class, 'disableTwoFactor']);
            Route::get('/2fa/recovery-codes', [AuthController::class, 'getRecoveryCodes']);
            Route::post('/2fa/recovery-codes/regenerate', [AuthController::class, 'regenerateRecoveryCodes']);
        });
    });
});

// Dynamic RBAC & User Management Routes
Route::middleware(['auth:sanctum', 'two_factor.fully_authenticated'])->group(function () {
    // Dashboard Endpoints
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);
    Route::get('/dashboard/recent-activities', [DashboardController::class, 'recentActivities']);

    // Read-only Active Period & Cross-OPD Reports accessible to Regional Leaders (Bupati / Sekda)
    Route::get('/perencanaan/periode/active', [PeriodePenilaianController::class, 'active']);
    Route::get('/perencanaan/periode/options', [PeriodePenilaianController::class, 'options']);
    Route::prefix('risiko')->middleware('periode.not_expired')->group(function () {
        Route::get('/laporan/{form_code}', [LaporanRisikoController::class, 'show'])->where('form_code', '[a-zA-Z0-9_-]+');
        Route::get('/laporan/{form_code}/export', [LaporanRisikoController::class, 'exportExcel'])->where('form_code', '[a-zA-Z0-9_-]+');
        Route::get('/laporan-iku', [LaporanIkuController::class, 'show']);
        Route::get('/laporan-iku/export', [LaporanIkuController::class, 'exportExcel']);
        Route::get('/pengajuan/pending-counts', [PengajuanRisikoController::class, 'pendingCounts']);
    });

    Route::middleware('forbid.regional_leader')->group(function () {
        // Excel Export Endpoints (High Performance Streaming & Async Job Downloads)
        Route::get('/pegawai/export', [PegawaiController::class, 'export']);
        Route::get('/user-accounts/export', [UserAccountController::class, 'export']);
        Route::get('/users/export', [UserController::class, 'export']);
        Route::get('/opds/export', [OpdController::class, 'export']);
        Route::get('/roles/export', [RoleController::class, 'export']);
        Route::get('/audit-logs/export', [AuditLogController::class, 'export']);
        Route::get('/exports/status/{jobId}', [ExportJobController::class, 'status'])->whereUuid('jobId');
        Route::get('/exports/download/{jobId}', [ExportJobController::class, 'download'])->whereUuid('jobId');

        // RBAC
        Route::get('/permissions', [RoleController::class, 'permissions']);
        Route::apiResource('/roles', RoleController::class)->whereUuid('role');

        // Manajemen Pegawai (Employee Directory without Account Credentials)
        Route::get('/pegawai/check-kepala/{opdId}', [PegawaiController::class, 'checkKepalaOpd'])->whereUuid('opdId');
        Route::apiResource('/pegawai', PegawaiController::class)->parameters(['pegawai' => 'pegawai'])->whereUuid('pegawai');

        // Manajemen Users (Dedicated Login Account & Role Assignment)
        Route::post('/user-accounts/{user}/reset-2fa', [UserAccountController::class, 'resetTwoFactor'])->whereUuid('user');
        Route::apiResource('/user-accounts', UserAccountController::class)->parameters(['user-accounts' => 'user'])->except(['show'])->whereUuid('user');

        // Legacy / Direct User Endpoints
        Route::post('/users/invite', [UserController::class, 'invite']);
        Route::post('/users/{user}/resend-invitation', [UserController::class, 'resendInvitation'])->whereUuid('user');
        Route::post('/users/{user}/reset-2fa', [UserController::class, 'resetTwoFactor'])->whereUuid('user');
        Route::apiResource('/users', UserController::class)->whereUuid('user');

        // Audit Logs & Immutable Archive Vault
        Route::get('/audit-logs/stats', [AuditLogArchiveController::class, 'stats']);
        Route::get('/audit-logs/archives', [AuditLogArchiveController::class, 'index']);
        Route::post('/audit-logs/archive-purge', [AuditLogArchiveController::class, 'purge']);
        Route::delete('/audit-logs/destroy-all', [AuditLogController::class, 'destroyAll']);
        Route::get('/audit-logs', [AuditLogController::class, 'index']);

        // Superadmin Force Delete (Cascading Impact & Execution)
        Route::get('/force-delete/impact', [ForceDeleteController::class, 'impact']);
        Route::post('/force-delete/execute', [ForceDeleteController::class, 'execute']);

        // System Settings & Assets
        Route::get('/system-settings', [SystemSettingController::class, 'index']);
        Route::put('/system-settings', [SystemSettingController::class, 'update']);
        Route::post('/system-settings/logo', [SystemSettingController::class, 'uploadLogo']);
        Route::delete('/system-settings/logo', [SystemSettingController::class, 'deleteLogo']);

        // Perangkat Daerah (OPD) Dedicated CRUD & Stats
        Route::get('/opds/stats', [OpdController::class, 'stats']);
        Route::post('/opds/reorder', [OpdController::class, 'reorder']);
        Route::post('/opds', [OpdController::class, 'store']);
        Route::put('/opds/{opd}', [OpdController::class, 'update'])->whereUuid('opd');
        Route::patch('/opds/{opd}/toggle', [OpdController::class, 'toggleActive'])->whereUuid('opd');
        Route::delete('/opds/{opd}', [OpdController::class, 'destroy'])->whereUuid('opd');

        // Master Data (Manajemen Risiko & SPIP)
        Route::prefix('master')->group(function () {
            Route::get('/{entity}/export', [MasterDataController::class, 'export']);
            Route::post('/{entity}/reorder', [MasterDataController::class, 'reorder']);
            Route::get('/{entity}', [MasterDataController::class, 'index']);
            Route::get('/{entity}/{id}', [MasterDataController::class, 'show']);
            Route::post('/{entity}', [MasterDataController::class, 'store']);
            Route::put('/{entity}/{id}', [MasterDataController::class, 'update']);
            Route::patch('/{entity}/{id}/toggle', [MasterDataController::class, 'toggleActive']);
            Route::delete('/{entity}/{id}', [MasterDataController::class, 'destroy']);
        });

        // Modul Manajemen Konten (CMS & Banners)
        Route::prefix('content')->group(function () {
            Route::post('/banners/reorder', [BannerController::class, 'reorder']);
            Route::patch('/banners/{banner}/toggle-active', [BannerController::class, 'toggleActive'])->whereUuid('banner');
            Route::apiResource('/banners', BannerController::class)->whereUuid('banner');
        });

        // Modul Perencanaan Kinerja & Tata Kelola Risiko
        Route::prefix('perencanaan')->group(function () {
            Route::get('/periode/stats', [PeriodePenilaianController::class, 'stats']);
            Route::get('/periode/export', [PeriodePenilaianController::class, 'export']);
            Route::patch('/periode/{periode}/activate', [PeriodePenilaianController::class, 'activate'])->whereUuid('periode')->name('periode.activate');
            Route::patch('/periode/{id}/monitoring', [MonitoringController::class, 'schedule'])->whereUuid('id');
            Route::patch('/periode/{periode}/switch-tahun', [PeriodePenilaianController::class, 'switchTahun'])->whereUuid('periode');
            Route::patch('/periode/{periode}/extend', [PeriodePenilaianController::class, 'extend'])->whereUuid('periode');
            Route::apiResource('/periode', PeriodePenilaianController::class)->parameters(['periode' => 'periode'])->whereUuid('periode');

            Route::middleware('periode.not_expired')->group(function () {
                // Fitur 14: Data Tujuan Renstra OPD
                Route::get('/tujuan/stats', [TujuanPenilaianController::class, 'stats']);
                Route::get('/tujuan/export', [TujuanPenilaianController::class, 'export']);
                Route::post('/tujuan/copy', [TujuanPenilaianController::class, 'copy']);
                Route::post('/tujuan/reorder', [TujuanPenilaianController::class, 'reorder']);
                Route::apiResource('/tujuan', TujuanPenilaianController::class)->parameters(['tujuan' => 'tujuan'])->whereUuid('tujuan');
                Route::get('/tujuan/{tujuan}/indikators', [TujuanIndikatorController::class, 'index'])->whereUuid('tujuan');
                Route::post('/tujuan/{tujuan}/indikators', [TujuanIndikatorController::class, 'store'])->whereUuid('tujuan');
                Route::post('/tujuan/{tujuan}/indikators/reorder', [TujuanIndikatorController::class, 'reorder'])->whereUuid('tujuan');
                Route::put('/tujuan/{tujuan}/indikators/{indikator}', [TujuanIndikatorController::class, 'update'])->whereUuid(['tujuan', 'indikator']);
                Route::delete('/tujuan/{tujuan}/indikators/{indikator}', [TujuanIndikatorController::class, 'destroy'])->whereUuid(['tujuan', 'indikator']);

                // Fitur 15: Data Sasaran Renstra OPD
                Route::get('/sasaran/stats', [SasaranPenilaianController::class, 'stats']);
                Route::get('/sasaran/export', [SasaranPenilaianController::class, 'export']);
                Route::post('/sasaran/copy', [SasaranPenilaianController::class, 'copy']);
                Route::post('/sasaran/reorder', [SasaranPenilaianController::class, 'reorder']);
                Route::apiResource('/sasaran', SasaranPenilaianController::class)->parameters(['sasaran' => 'sasaran'])->whereUuid('sasaran');

                // Fitur 16 & 17: Data IKU & Indikator Renstra OPD
                Route::get('/iku/stats', [IndikatorPenilaianController::class, 'stats']);
                Route::get('/iku/export', [IndikatorPenilaianController::class, 'export']);
                Route::post('/iku/copy', [IndikatorPenilaianController::class, 'copy']);
                Route::post('/iku/reorder', [IndikatorPenilaianController::class, 'reorder']);
                Route::apiResource('/iku', IndikatorPenilaianController::class)->parameters(['iku' => 'iku'])->whereUuid('iku');
            });
        });

        // Modul Pengelolaan Data Risiko (Fitur 26 - Form 2-10, RCA)
        Route::prefix('risiko')->middleware('periode.not_expired')->group(function () {
            // Laporan IKU save (read-only routes remain open above for Regional Leaders)
            Route::put('/laporan-iku', [LaporanIkuController::class, 'save']);

            // Laporan Risiko Seluruh OPD (konsolidasi Form 3B + RCA + Form 4 untuk Bapperida/RBAC)
            Route::get('/laporan-seluruh-opd', [LaporanRisikoPemdaController::class, 'show'])->name('risiko.laporan-pemda.show');
            Route::get('/laporan-seluruh-opd/export', [LaporanRisikoPemdaController::class, 'exportExcel'])->name('risiko.laporan-pemda.export');

            // Monitoring Progres Pengerjaan Seluruh OPD (11 Form + 4 Tahap Approval)
            Route::get('/progres-opd', [ProgresOpdController::class, 'show'])->name('risiko.progres-opd.show');
            Route::get('/progres-opd/export', [ProgresOpdController::class, 'exportExcel'])->name('risiko.progres-opd.export');

            // Form 2B: Penetapan Konteks Risiko Strategis OPD
            Route::get('/konteks-strategis/current', [KonteksPenilaianController::class, 'current']);
            Route::get('/konteks-strategis/{konteks}/export', [KonteksPenilaianController::class, 'export'])->whereUuid('konteks');
            Route::apiResource('/konteks-strategis', KonteksPenilaianController::class)->parameters(['konteks-strategis' => 'konteks'])->whereUuid('konteks');

            // Form 2C: Penetapan Konteks Risiko Operasional OPD
            Route::get('/konteks-operasional/current', [KonteksOperasionalController::class, 'current']);
            Route::get('/konteks-operasional/{konteks}/export', [KonteksOperasionalController::class, 'export'])->whereUuid('konteks');
            Route::post('/konteks-operasional/{konteks}/items/reorder', [KonteksOperasionalController::class, 'reorderItems'])->whereUuid('konteks');
            Route::post('/konteks-operasional/{konteks}/items', [KonteksOperasionalController::class, 'storeItem'])->whereUuid('konteks');
            Route::put('/konteks-operasional/{konteks}/items/{item}', [KonteksOperasionalController::class, 'updateItem'])->whereUuid(['konteks', 'item']);
            Route::delete('/konteks-operasional/{konteks}/items/{item}', [KonteksOperasionalController::class, 'destroyItem'])->whereUuid(['konteks', 'item']);
            Route::apiResource('/konteks-operasional', KonteksOperasionalController::class)->parameters(['konteks-operasional' => 'konteks'])->whereUuid('konteks');

            // Form 3B: Identifikasi Risiko Strategis OPD
            Route::get('/identifikasi-opd/current', [IdentifikasiRisikoOpdController::class, 'current']);
            Route::post('/identifikasi-opd/header', [IdentifikasiRisikoOpdController::class, 'saveHeader']);
            Route::post('/identifikasi-opd/{dokumen}/items/reorder', [IdentifikasiRisikoOpdController::class, 'reorderItems'])->whereUuid('dokumen');
            Route::post('/identifikasi-opd/{dokumen}/items', [IdentifikasiRisikoOpdController::class, 'storeItem'])->whereUuid('dokumen');
            Route::put('/identifikasi-opd/{dokumen}/items/{item}', [IdentifikasiRisikoOpdController::class, 'updateItem'])->whereUuid(['dokumen', 'item']);
            Route::delete('/identifikasi-opd/{dokumen}/items/{item}', [IdentifikasiRisikoOpdController::class, 'destroyItem'])->whereUuid(['dokumen', 'item']);

            // Form 3C: Identifikasi Risiko Operasional OPD
            Route::get('/identifikasi-operasional/current', [IdentifikasiRisikoOpdOperasionalController::class, 'current']);
            Route::post('/identifikasi-operasional/header', [IdentifikasiRisikoOpdOperasionalController::class, 'saveHeader']);
            Route::post('/identifikasi-operasional/{dokumen}/konteks-items/reorder', [IdentifikasiRisikoOpdOperasionalController::class, 'reorderKonteksItems'])->whereUuid('dokumen');
            Route::post('/identifikasi-operasional/{dokumen}/konteks-items', [IdentifikasiRisikoOpdOperasionalController::class, 'storeKonteksItem'])->whereUuid('dokumen');
            Route::put('/identifikasi-operasional/{dokumen}/konteks-items/{konteksItem}', [IdentifikasiRisikoOpdOperasionalController::class, 'updateKonteksItem'])->whereUuid(['dokumen', 'konteksItem']);
            Route::delete('/identifikasi-operasional/{dokumen}/konteks-items/{konteksItem}', [IdentifikasiRisikoOpdOperasionalController::class, 'destroyKonteksItem'])->whereUuid(['dokumen', 'konteksItem']);
            Route::post('/identifikasi-operasional/{dokumen}/items/reorder', [IdentifikasiRisikoOpdOperasionalController::class, 'reorderItems'])->whereUuid('dokumen');
            Route::post('/identifikasi-operasional/{dokumen}/items', [IdentifikasiRisikoOpdOperasionalController::class, 'storeItem'])->whereUuid('dokumen');
            Route::put('/identifikasi-operasional/{dokumen}/items/{item}', [IdentifikasiRisikoOpdOperasionalController::class, 'updateItem'])->whereUuid(['dokumen', 'item']);
            Route::delete('/identifikasi-operasional/{dokumen}/items/{item}', [IdentifikasiRisikoOpdOperasionalController::class, 'destroyItem'])->whereUuid(['dokumen', 'item']);

            Route::get('/analisis-risiko', [AnalisisRisikoController::class, 'index']);
            Route::put('/analisis-risiko/{source}/{item}', [AnalisisRisikoController::class, 'save'])->whereIn('source', ['3b', '3c'])->whereUuid('item');
            Route::get('/tindak-pengendalian', [TindakPengendalianController::class, 'index']);
            Route::get('/tindak-pengendalian/candidates', [TindakPengendalianController::class, 'candidates']);
            Route::patch('/tindak-pengendalian/{source}/{item}/prioritas', [TindakPengendalianController::class, 'setPrioritasManual'])->whereIn('source', ['3b', '3c'])->whereUuid('item');
            Route::put('/tindak-pengendalian/{source}/{item}', [TindakPengendalianController::class, 'save'])->whereIn('source', ['3b', '3c'])->whereUuid('item');
            Route::get('/peta-risiko', [PetaRisikoController::class, 'index']);
            Route::get('/komunikasi-pengendalian', [KomunikasiPengendalianController::class, 'index']);
            Route::put('/komunikasi-pengendalian/{source}/{item}', [KomunikasiPengendalianController::class, 'save'])->whereIn('source', ['3b', '3c'])->whereUuid('item');
            Route::get('/monitoring/context', [MonitoringController::class, 'context']);
            Route::name('monitoring.')->group(function () {
                Route::get('/pemantauan-pengendalian', [PemantauanPengendalianController::class, 'index'])->name('PemantauanPengendalianController.index');
                Route::put('/pemantauan-pengendalian/{source}/{item}', [PemantauanPengendalianController::class, 'save'])->whereIn('source', ['3b', '3c'])->whereUuid('item')->name('PemantauanPengendalianController.save');
                Route::get('/kejadian-risiko', [KejadianRisikoController::class, 'index'])->name('KejadianRisikoController.index');
                Route::get('/kejadian-risiko/risk-options', [KejadianRisikoController::class, 'riskOptions'])->name('KejadianRisikoController.riskOptions');
                Route::post('/kejadian-risiko', [KejadianRisikoController::class, 'store'])->name('KejadianRisikoController.store');
                Route::put('/kejadian-risiko/{id}', [KejadianRisikoController::class, 'update'])->whereUuid('id')->name('KejadianRisikoController.update');
                Route::delete('/kejadian-risiko/{id}', [KejadianRisikoController::class, 'destroy'])->whereUuid('id')->name('KejadianRisikoController.destroy');
                Route::post('/kejadian-risiko/confirm-nihil', [KejadianRisikoController::class, 'confirmNihil'])->name('KejadianRisikoController.confirmNihil');
            });
            // Form FRA: Fraud Risk Assessment (Penilaian Risiko Kecurangan)
            Route::get('/fra', [FraudRiskAssessmentController::class, 'index']);
            Route::get('/fra/reference-options', [FraudRiskAssessmentController::class, 'referenceOptions']);
            Route::post('/fra', [FraudRiskAssessmentController::class, 'store']);
            Route::put('/fra/{id}', [FraudRiskAssessmentController::class, 'update'])->whereUuid('id');
            Route::delete('/fra/{id}', [FraudRiskAssessmentController::class, 'destroy'])->whereUuid('id');
            Route::post('/fra/confirm-nihil', [FraudRiskAssessmentController::class, 'confirmNihil']);

            // Form RCA: Root Cause Analysis (5-Whys)
            Route::get('/rca', [RootCauseAnalysisController::class, 'index']);
            Route::get('/rca/item/{item}', [RootCauseAnalysisController::class, 'show'])->whereUuid('item');
            Route::put('/rca/{rca}', [RootCauseAnalysisController::class, 'update'])->whereUuid('rca');

            // Alur Pengajuan & Pemeriksaan Risiko (OPD & Kepala OPD)
            Route::get('/pengajuan/status', [PengajuanRisikoController::class, 'status']);
            Route::post('/pengajuan/submit', [PengajuanRisikoController::class, 'submit']);
            Route::post('/pengajuan/{id}/review-kepala', [PengajuanRisikoController::class, 'reviewKepalaOpd'])->whereUuid('id');
            Route::post('/pengajuan/{id}/forward-auditor', [PengajuanRisikoController::class, 'forwardToAuditor'])->whereUuid('id');
            Route::post('/pengajuan/{id}/delegate-operator', [PengajuanRisikoController::class, 'delegateOperator'])->whereUuid('id');
        });

        // Modul Survei Lingkungan Pengendalian (Form 1A CEE, 1B Kelemahan, 1C Simpulan)
        Route::prefix('survei')->middleware('periode.not_expired')->group(function () {
            Route::get('/cee', [SurveiCeeController::class, 'show']);
            Route::put('/cee', [SurveiCeeController::class, 'update']);
            Route::delete('/cee', [SurveiCeeController::class, 'destroy']);

            Route::get('/kelemahan', [SurveiKelemahanController::class, 'show']);
            Route::put('/kelemahan', [SurveiKelemahanController::class, 'update']);
            Route::delete('/kelemahan', [SurveiKelemahanController::class, 'destroy']);

            Route::get('/simpulan', [SurveiSimpulanController::class, 'show']);
            Route::put('/simpulan', [SurveiSimpulanController::class, 'update']);
            Route::post('/simpulan/sinkronisasi', [SurveiSimpulanController::class, 'synchronize']);
            Route::delete('/simpulan', [SurveiSimpulanController::class, 'destroy']);
        });

        // Modul Pengawasan & Pembinaan (Inspektorat / Penugasan Evaluator & Review Risiko)
        Route::prefix('pengawasan')->middleware('periode.not_expired')->group(function () {
            // Penugasan Evaluator (Primary)
            Route::get('/penugasan-evaluator/stats', [AuditorAssignmentController::class, 'stats']);
            Route::get('/penugasan-evaluator/evaluators', [AuditorAssignmentController::class, 'auditors']);
            Route::get('/penugasan-evaluator/auditors', [AuditorAssignmentController::class, 'auditors']);
            Route::delete('/penugasan-evaluator/evaluator/{auditorId}', [AuditorAssignmentController::class, 'destroyAuditor'])->whereUuid('auditorId');
            Route::delete('/penugasan-evaluator/auditor/{auditorId}', [AuditorAssignmentController::class, 'destroyAuditor'])->whereUuid('auditorId');
            Route::get('/penugasan-evaluator', [AuditorAssignmentController::class, 'index']);
            Route::post('/penugasan-evaluator', [AuditorAssignmentController::class, 'store']);
            Route::put('/penugasan-evaluator/{auditorId}', [AuditorAssignmentController::class, 'update'])->whereUuid('auditorId');
            Route::delete('/penugasan-evaluator/{id}', [AuditorAssignmentController::class, 'destroy'])->whereUuid('id');

            // Penugasan Auditor (Backward-compatible alias)
            Route::get('/penugasan-auditor/stats', [AuditorAssignmentController::class, 'stats']);
            Route::get('/penugasan-auditor/auditors', [AuditorAssignmentController::class, 'auditors']);
            Route::delete('/penugasan-auditor/auditor/{auditorId}', [AuditorAssignmentController::class, 'destroyAuditor'])->whereUuid('auditorId');
            Route::get('/penugasan-auditor', [AuditorAssignmentController::class, 'index']);
            Route::post('/penugasan-auditor', [AuditorAssignmentController::class, 'store']);
            Route::put('/penugasan-auditor/{auditorId}', [AuditorAssignmentController::class, 'update'])->whereUuid('auditorId');
            Route::delete('/penugasan-auditor/{id}', [AuditorAssignmentController::class, 'destroy'])->whereUuid('id');

            // Review & Persetujuan Lembar Kerja Risiko OPD (Auditor & Pengawas APIP)
            Route::get('/review-risiko', [PengajuanRisikoController::class, 'indexReviews']);
            Route::get('/review-risiko/{id}', [PengajuanRisikoController::class, 'showReview'])->whereUuid('id');
            Route::get('/review-risiko/{id}/forms/{form}', [PengajuanRisikoController::class, 'reviewForm'])->whereUuid('id')->where('form', '[a-zA-Z0-9_-]+');
            Route::post('/review-risiko/{id}/start', [PengajuanRisikoController::class, 'startReview'])->whereUuid('id');
            Route::post('/review-risiko/{id}/item', [PengajuanRisikoController::class, 'reviewItem'])->whereUuid('id');
            Route::post('/review-risiko/{id}/forward-pengawas', [PengajuanRisikoController::class, 'forwardToPengawas'])->whereUuid('id');
            Route::post('/review-risiko/{id}/forward-revision', [PengajuanRisikoController::class, 'forwardRevisionAuditor'])->whereUuid('id');
            Route::post('/review-risiko/{id}/resubmit-pengawas', [PengajuanRisikoController::class, 'resubmitPengawas'])->whereUuid('id');
            Route::post('/review-risiko/{id}/review-pengawas', [PengajuanRisikoController::class, 'reviewPengawas'])->whereUuid('id');
            Route::post('/review-risiko/{id}/finalize-pengawas', [PengajuanRisikoController::class, 'finalizePengawas'])->whereUuid('id');
        });
    });
});
