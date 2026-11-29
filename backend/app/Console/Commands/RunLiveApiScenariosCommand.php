<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Testing\LiveApiSandboxService;
use App\Services\Testing\LiveApiScenarioRunner;
use Illuminate\Console\Command;
use Throwable;

class RunLiveApiScenariosCommand extends Command
{
    protected $signature = 'qa:live-api
        {--base-url=http://127.0.0.1:8000 : Base URL server API Laravel}
        {--via-login : Login lewat POST /api/auth/login (memerlukan TURNSTILE_ENABLED=false)}
        {--keep-data : Pertahankan data sandbox OPD/user setelah selesai}';

    protected $description = 'Menjalankan skenario uji end-to-end langsung ke live HTTP API secara fail-fast (stop pada kegagalan pertama)';

    public function handle(LiveApiSandboxService $sandboxService, LiveApiScenarioRunner $runner): int
    {
        $baseUrl = (string) $this->option('base-url');
        $viaLogin = (bool) $this->option('via-login');
        $keepData = (bool) $this->option('keep-data');

        $this->info("Memulai Live API Scenarios (fail-fast) ke: {$baseUrl}");

        $sandbox = [];
        try {
            $sandbox = $sandboxService->create();
            $this->line('<fg=cyan>[SETUP]</> Sandbox OPD A, OPD B, dan 8 akun role QA berhasil disiapkan.');

            $assertions = $runner->run(
                baseUrl: $baseUrl,
                sandbox: $sandbox,
                viaLogin: $viaLogin,
                logger: fn (string $tag, string $message) => $this->line("<fg=green>[PASS {$tag}]</> {$message}")
            );

            $this->newLine();
            $this->info("SELURUH SKENARIO LIVE API LOLOS ({$assertions} pemeriksaan terverifikasi).");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->newLine();
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            if (! $keepData) {
                try {
                    $sandboxService->cleanup();
                    $this->line('<fg=cyan>[CLEANUP]</> Data sandbox QA dibersihkan kembali.');
                } catch (Throwable $cleanupErr) {
                    $this->warn('Peringatan cleanup: '.$cleanupErr->getMessage());
                }
            }
        }
    }
}
