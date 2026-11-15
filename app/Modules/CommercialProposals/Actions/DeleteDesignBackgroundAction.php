<?php

namespace App\Modules\CommercialProposals\Actions;

use App\Modules\CommercialProposals\Domain\Enums\VersionState;
use App\Modules\CommercialProposals\Domain\ValueObjects\DesignSettings;
use App\Modules\CommercialProposals\Models\Proposal;
use App\Modules\CommercialProposals\Models\ProposalVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Удаление фонового изображения из design черновика: путь сбрасывается
 * (режим отображения сохраняется для следующей загрузки), файл удаляется
 * после commit. Выпущенные версии не трогаем — у них собственные копии.
 */
final class DeleteDesignBackgroundAction
{
    public function execute(Proposal $proposal, ?int $branchId): DesignSettings
    {
        return DB::transaction(function () use ($proposal, $branchId) {
            /** @var Proposal $locked */
            $locked = Proposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();

            /** @var ProposalVersion $draft */
            $draft = $locked->versions()
                ->where('branch_id', $branchId ?? $locked->mainBranch?->id)
                ->where('state', VersionState::Draft)
                ->lockForUpdate()
                ->firstOrFail();

            $oldPath = $draft->design['background_image']['path'] ?? null;

            $settings = DesignSettings::tryFrom([
                ...($draft->design ?? []),
                'background_image' => [
                    'path' => null,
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
