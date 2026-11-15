<?php

use App\Models\User;
use App\Modules\CommercialProposals\Actions\ArchiveProposalAction;
use App\Modules\CommercialProposals\Actions\CreateDraftProposalAction;
use App\Modules\CommercialProposals\Actions\IssueProposalAction;
use App\Modules\CommercialProposals\Actions\SaveDraftAction;
use App\Modules\CommercialProposals\Models\Proposal;
use Database\Seeders\BaselineSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(BaselineSeeder::class));

function idxSearchUser(string $role = 'manager'): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findByName($role));

    return $user;
}

function idxSearchPayload(string $title, array $itemNames = []): array
{
    return [
        'title' => $title,
        'items' => array_map(fn (string $name): array => [
            'name' => $name,
            'unit' => 'шт',
            'quantity_min' => '1',
            'quantity_max' => '1',
            'unit_price' => '100.00',
        ], $itemNames),
        'sections' => [],
        'lock_version' => 1,
    ];
}

/** Черновик КП с заданным заголовком и позициями. */
function idxSearchDraft(User $actor, string $title, array $itemNames = ['Позиция']): Proposal
{
    $proposal = (new CreateDraftProposalAction)->execute($actor);
    (new SaveDraftAction)->execute($proposal, idxSearchPayload($title, $itemNames));

    return $proposal;
}

/** Выпущенное КП: номер KP-YYYY-NNNNN присваивается при выпуске. */
function idxSearchIssued(User $actor, string $title, array $itemNames = ['Позиция']): Proposal
{
    $proposal = idxSearchDraft($actor, $title, $itemNames);
    (new IssueProposalAction)->execute($actor, $proposal);

    return $proposal->refresh();
}

/** Порядок id строк реестра из Inertia-ответа. */
function idxSearchIds(mixed $data): array
{
    return collect($data)->pluck('id')->values()->all();
}

it('filters the registry by a number part', function () {
    $manager = idxSearchUser();
    idxSearchIssued($manager, 'Первое');
    $second = idxSearchIssued($manager, 'Второе');

    $needle = substr((string) $second->number, -5);

    $this->actingAs($manager)
        ->get(route('proposals.index', ['search_number' => $needle]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('proposals.data', 1)
            ->where('proposals.data.0.id', $second->id)
            ->where('filters.search_number', $needle)
        );
});

it('filters the registry by product name across all versions', function () {
    $manager = idxSearchUser();

    $withValve = idxSearchDraft($manager, 'КП с вентилем', ['Вентиль дисковый ДУ50']);
    $withPump = idxSearchIssued($manager, 'КП с насосом', ['Циркуляционный насос']);

    $this->actingAs($manager)
        ->get(route('proposals.index', ['search_product' => 'Вентиль']))
        ->assertInertia(fn ($page) => $page
            ->has('proposals.data', 1)
            ->where('proposals.data.0.id', $withValve->id)
        );

    $this->actingAs($manager)
        ->get(route('proposals.index', ['search_product' => 'насос']))
        ->assertInertia(fn ($page) => $page
            ->has('proposals.data', 1)
            ->where('proposals.data.0.id', $withPump->id)
        );

    $this->actingAs($manager)
        ->get(route('proposals.index', ['search_product' => 'несуществующий товар']))
        ->assertInertia(fn ($page) => $page
            ->has('proposals.data', 0)
            ->where('filters.search_product', 'несуществующий товар')
        );
});

it('sorts the registry by title in both directions', function () {
    $manager = idxSearchUser();
    $alpha = idxSearchDraft($manager, 'Альфа');
    $beta = idxSearchDraft($manager, 'Бета');
    $gamma = idxSearchDraft($manager, 'Гамма');

    $asc = [$alpha->id, $beta->id, $gamma->id];

    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'title', 'sort_dir' => 'asc']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === $asc));

    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'title', 'sort_dir' => 'desc']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === array_reverse($asc)));
});

it('sorts the registry by proposal number', function () {
    $manager = idxSearchUser();
    $first = idxSearchIssued($manager, 'Первое');
    $second = idxSearchIssued($manager, 'Второе');

    $asc = [$first->id, $second->id];

    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'number', 'sort_dir' => 'asc']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === $asc));

    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'number', 'sort_dir' => 'desc']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === array_reverse($asc)));
});

it('sorts the registry by status', function () {
    $manager = idxSearchUser();
    $draft = idxSearchDraft($manager, 'Черновик');
    $issued = idxSearchIssued($manager, 'Выпущенное');
    $archived = idxSearchIssued($manager, 'Архивное');
    (new ArchiveProposalAction)->execute($manager, $archived);
    $archived->refresh();

    // Лексикографический порядок значений enum: archived < draft < issued.
    $asc = [$archived->id, $draft->id, $issued->id];

    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'status', 'sort_dir' => 'asc']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === $asc));
});

it('sorts the registry by total', function () {
    $manager = idxSearchUser();

    $cheap = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($cheap, idxSearchPayload('Дешёвое', ['Позиция']));

    $expensive = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($expensive, array_merge(idxSearchPayload('Дорогое', ['Позиция']), [
        'items' => [[
            'name' => 'Позиция',
            'unit' => 'шт',
            'quantity_min' => '1',
            'quantity_max' => '1',
            'unit_price' => '9000.00',
        ]],
    ]));

    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'total', 'sort_dir' => 'asc']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === [$cheap->id, $expensive->id]));
});

it('sorts the registry by updated at', function () {
    $manager = idxSearchUser();
    $older = idxSearchDraft($manager, 'Старое');
    $newer = idxSearchDraft($manager, 'Новое');

    Proposal::query()->whereKey($older->id)->update(['updated_at' => '2026-01-01 10:00:00']);
    Proposal::query()->whereKey($newer->id)->update(['updated_at' => '2026-01-02 10:00:00']);

    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'updated_at', 'sort_dir' => 'asc']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === [$older->id, $newer->id]));

    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'updated_at', 'sort_dir' => 'desc']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === [$newer->id, $older->id]));
});

it('falls back to the default sort on unknown values', function () {
    $manager = idxSearchUser();
    $older = idxSearchDraft($manager, 'Старое');
    $newer = idxSearchDraft($manager, 'Новое');

    Proposal::query()->whereKey($older->id)->update(['updated_at' => '2026-01-01 10:00:00']);
    Proposal::query()->whereKey($newer->id)->update(['updated_at' => '2026-01-02 10:00:00']);

    // Невалидный sort → дефолтная колонка updated_at (валидный dir сохраняется).
    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'evil', 'sort_dir' => 'asc']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === [$older->id, $newer->id]));

    // Невалидный sort_dir → дефолт desc (сортировка по названию).
    $this->actingAs($manager)
        ->get(route('proposals.index', ['sort' => 'title', 'sort_dir' => 'evil']))
        ->assertInertia(fn ($page) => $page->where('proposals.data', fn ($data) => idxSearchIds($data) === [$older->id, $newer->id]));
});

it('combines status filter with sorting', function () {
    $manager = idxSearchUser();
    $issuedB = idxSearchIssued($manager, 'Бета');
    $issuedA = idxSearchIssued($manager, 'Альфа');
    idxSearchDraft($manager, 'Альфа-черновик');

    $this->actingAs($manager)
        ->get(route('proposals.index', ['status' => 'issued', 'sort' => 'title', 'sort_dir' => 'asc']))
        ->assertInertia(fn ($page) => $page
            ->where('proposals.data', fn ($data) => idxSearchIds($data) === [$issuedA->id, $issuedB->id])
            ->where('filters.status', 'issued')
        );
});

it('keeps filters in pagination links', function () {
    $manager = idxSearchUser();

    foreach (range(1, 22) as $i) {
        idxSearchDraft($manager, "КП {$i}", ['Общая позиция']);
    }

    $this->actingAs($manager)
        ->get(route('proposals.index', ['search_product' => 'Общая позиция']))
        ->assertInertia(fn ($page) => $page
            ->has('proposals.data', 20)
            ->where('proposals.links', function ($links): bool {
                $page2 = collect($links)->first(
                    fn (array $link): bool => str_contains((string) $link['url'], 'page=2'),
                );

                return $page2 !== null && str_contains((string) $page2['url'], 'search_product=');
            })
        );
});

it('mirrors filters in the inertia props', function () {
    $manager = idxSearchUser();
    idxSearchIssued($manager, 'Первое');

    $this->actingAs($manager)
        ->get(route('proposals.index', [
            'search_number' => 'KP-',
            'search_product' => 'Позиция',
            'status' => 'issued',
            'sort' => 'number',
            'sort_dir' => 'asc',
        ]))
        ->assertInertia(fn ($page) => $page
            ->where('filters.search_number', 'KP-')
            ->where('filters.search_product', 'Позиция')
            ->where('filters.status', 'issued')
            ->where('filters.sort', 'number')
            ->where('filters.sort_dir', 'asc')
        );
});
