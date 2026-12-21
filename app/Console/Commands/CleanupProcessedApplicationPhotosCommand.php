<?php

namespace App\Console\Commands;

use App\Models\IdolApplication;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupProcessedApplicationPhotosCommand extends Command
{
    protected $signature = 'applications:cleanup-photos {--dry-run : Показать список без удаления файлов и обновления БД}';

    protected $description = 'Удалить сохранившиеся фото лица у уже обработанных (одобренных/отклонённых) заявок айдолов';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $applications = IdolApplication::query()
            ->whereIn('status', ['approved', 'rejected'])
            ->whereNotNull('face_photo_path')
            ->where('face_photo_path', '!=', '')
            ->where('face_photo_path', '!=', 'generated')
            ->get();

        if ($applications->isEmpty()) {
            $this->info('Нет обработанных заявок с сохранившимися фото.');

            return self::SUCCESS;
        }

        $deletedFiles = 0;
        $cleanedRows = 0;

        foreach ($applications as $application) {
            $path = $application->face_photo_path;

            if ($dryRun) {
                $exists = Storage::exists($path) ? 'файл существует' : 'файл отсутствует';
                $this->line("[dry-run] application #{$application->id} ({$application->status}): {$path} ({$exists})");

                continue;
            }

            if (Storage::exists($path)) {
                Storage::delete($path);
                $deletedFiles++;
            }

            $application->forceFill(['face_photo_path' => null])->save();
            $cleanedRows++;
        }

        if ($dryRun) {
            $this->info("Найдено заявок для очистки: {$applications->count()}.");
        } else {
            $this->info("Очищено записей: {$cleanedRows}, удалено файлов: {$deletedFiles}.");
        }

        return self::SUCCESS;
    }
}
