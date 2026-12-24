<?php

namespace App\Console\Commands;

use App\Services\BlockedRegistryService;
use Illuminate\Console\Command;

class CleanupBlockedRegistryCommand extends Command
{
    protected $signature = 'legal:cleanup-blocked-registry';

    protected $description = 'Удаляет записи Реестра заблокированных с истёкшим 3-летним сроком хранения (152-ФЗ)';

    public function handle(BlockedRegistryService $service): int
    {
        $deleted = $service->pruneExpired();
        $this->info("Удалено просроченных записей Реестра заблокированных: {$deleted}");

        return self::SUCCESS;
    }
}
