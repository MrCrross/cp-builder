<?php

namespace App\Modules\CommercialProposals\Actions;

use App\Modules\CommercialProposals\Domain\Enums\VersionState;
use App\Modules\CommercialProposals\Domain\ValueObjects\DesignSettings;
use App\Modules\CommercialProposals\Models\Proposal;
use App\Modules\CommercialProposals\Models\ProposalVersion;
use App\Modules\CompanySettings\Support\RasterImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Загрузка фонового изображения оформления черновика (этап 6): строгая
 * проверка и повторное кодирование через RasterImageProcessor (паттерн
 * логотипов §9.4), случайное имя на приватном диске. Путь фиксируется в
 * design черновика; при выпуске файл копируется в каталог версии (§7.3).
 * Прежний файл удаляется после commit.
 */
final class UploadDesignBackgroundAction
{
    public function execute(Proposal $proposal, ?int $branchId, UploadedFile $file): DesignSettings
    {
        return DB::transaction(function () use ($proposal, $branchId, $file) {
            /** @var Proposal $locked */
            $locked = Proposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();

            /** @var ProposalVersion $draft */
            $draft = $locked->versions()
                ->where('branch_id', $branchId ?? $locked->mainBranch?->id)
                ->where('state', VersionState::Draft)
                ->lockForUpdate()
                ->firstOrFail();

            // Фон: нижнего порога размера нет (мелкий паттерн для
            // замощения допустим), ошибки валидации — по полю background.
            $processed = RasterImageProcessor::process(
                (string) file_get_contents($file->getRealPath()),
                RasterImageProcessor::MAX_BYTES_LOGO,
                null,
                'background',
            );

            $path = DesignSettings::BACKGROUND_PATH_PREFIX
                .$locked->id.'-'.Str::lower(Str::random(24)).'.'.$processed['extension'];

            $oldPath = $draft->design['background_image']['path'] ?? null;

            Storage::disk('local')->put($path, $processed['binary']);

            $settings = DesignSettings::tryFrom([
                ...($draft->design ?? []),
                'background_image' => [
                    'path' => $path,
                    'mode' => $draft->design['background_image']['mode'] ?? 'cover',
                ],
            ]) ?? throw new ConflictHttpException('Некорректные настройки оформления черновика.');

            $draft->fill(['design' => $settings->toArray()])->save();

            DB::afterCommit(function () use ($oldPath) {
                if (is_string($oldPath) && $oldPath !== '' && Storage::disk('local')->exists($oldPath)) {
                    Storage::disk('local')->delete($oldPath);
                }
            });

            return $settings;
        });
    }
}
