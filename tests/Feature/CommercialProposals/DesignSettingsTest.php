<?php

use App\Models\User;
use App\Modules\CommercialProposals\Actions\CreateDraftProposalAction;
use App\Modules\CommercialProposals\Actions\CreateNewDraftFromIssuedAction;
use App\Modules\CommercialProposals\Actions\IssueProposalAction;
use App\Modules\CommercialProposals\Actions\SaveDraftAction;
use Database\Seeders\BaselineSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(BaselineSeeder::class));

function designActor(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findByName($role));

    return $user;
}

function designDraftPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'КП с оформлением',
        'items' => [[
            'name' => 'Работа',
            'unit' => 'ч',
            'quantity_min' => '1',
            'quantity_max' => '1',
            'unit_price' => '1000.00',
        ]],
        'sections' => [],
        'lock_version' => 1,
    ], $overrides);
}

function designPayload(array $overrides = []): array
{
    return array_merge([
        'colors' => [
            'header_bg' => '#9c3d2e',
            'footer_bg' => null,
            'body_bg' => '#f5f1e8',
            'text' => null,
            'heading' => '#202621',
        ],
        'font' => 'serif',
        'background_image' => ['path' => null, 'mode' => 'cover'],
        'logo_align' => 'center',
    ], $overrides);
}

it('saves design settings with the draft and canonicalizes them', function () {
    $manager = designActor('manager');
    $proposal = (new CreateDraftProposalAction)->execute($manager);

    $this->actingAs($manager)
        ->put(route('proposals.update', $proposal), designDraftPayload([
            'design' => designPayload(),
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $design = $proposal->draftOnBranch()->refresh()->design;

    expect($design)->toMatchArray([
        'colors' => [
            'header_bg' => '#9C3D2E', // hex каноникализируется в верхний регистр
            'footer_bg' => null,
            'body_bg' => '#F5F1E8',
            'text' => null,
            'heading' => '#202621',
        ],
        'font' => 'serif',
        'background_image' => ['path' => null, 'mode' => 'cover'],
        'logo_align' => 'center',
    ]);
});

it('rejects invalid design colors, fonts and enums over http', function (array $design, string $field) {
    $manager = designActor('manager');
    $proposal = (new CreateDraftProposalAction)->execute($manager);

    $this->actingAs($manager)
        ->from(route('proposals.edit', $proposal))
        ->put(route('proposals.update', $proposal), designDraftPayload(['design' => $design]))
        ->assertRedirect(route('proposals.edit', $proposal))
        ->assertSessionHasErrors($field);
})->with([
    'bad hex color' => [designPayload(['colors' => array_merge(designPayload()['colors'], ['header_bg' => 'red; } body { display: none'])]), 'design.colors.header_bg'],
    'short hex' => [designPayload(['colors' => array_merge(designPayload()['colors'], ['text' => '#FFF'])]), 'design.colors.text'],
    'unknown font' => [designPayload(['font' => 'comic-sans']), 'design.font'],
    'unknown background mode' => [designPayload(['background_image' => ['path' => null, 'mode' => 'stretch']]), 'design.background_image.mode'],
    'unknown logo align' => [designPayload(['logo_align' => 'diagonal']), 'design.logo_align'],
]);

it('rejects background path outside the upload prefix', function () {
    $manager = designActor('manager');
    $proposal = (new CreateDraftProposalAction)->execute($manager);

    (new SaveDraftAction)->execute($proposal, designDraftPayload([
        'design' => designPayload(['background_image' => ['path' => '../secret.txt', 'mode' => 'cover']]),
    ]));
})->throws(UnprocessableEntityHttpException::class);

it('keeps design column untouched when the payload has no design key', function () {
    $manager = designActor('manager');
    $proposal = (new CreateDraftProposalAction)->execute($manager);

    (new SaveDraftAction)->execute($proposal, designDraftPayload([
        'design' => designPayload(['font' => 'onest']),
    ]));

    $saved = (new SaveDraftAction)->execute($proposal->refresh(), designDraftPayload([
        'lock_version' => 2,
        'title' => 'КП с оформлением v2',
        // design не передаём — колонка не должна сброситься
    ]));

    expect($saved->design['font'] ?? null)->toBe('onest');
});

it('snapshots design and copies the background file into the version at issue', function () {
    Storage::fake('local');
    $manager = designActor('manager');

    Storage::disk('local')->put('proposal-design/bg-test.png', 'png-bytes');

    $proposal = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($proposal, designDraftPayload([
        'design' => designPayload(['background_image' => ['path' => 'proposal-design/bg-test.png', 'mode' => 'repeat']]),
    ]));

    (new IssueProposalAction)->execute($manager, $proposal);

    $design = $proposal->refresh()->mainVersion()->design;

    $snapshotPath = $design['background_image']['path'];

    expect($snapshotPath)->toStartWith("proposals/{$proposal->id}/v1/background.")
        ->and(Storage::disk('local')->exists($snapshotPath))->toBeTrue()
        ->and($design['background_image']['mode'])->toBe('repeat')
        ->and($design['font'])->toBe('serif');

    // Исходный файл загрузки после выпуска можно удалять/менять.
    Storage::disk('local')->delete('proposal-design/bg-test.png');

    expect(Storage::disk('local')->exists($snapshotPath))->toBeTrue();
});

it('nulls the snapshot background path when the source file is missing at issue', function () {
    Storage::fake('local');
    $manager = designActor('manager');

    $proposal = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($proposal, designDraftPayload([
        'design' => designPayload(['background_image' => ['path' => 'proposal-design/deleted.png', 'mode' => 'cover']]),
    ]));

    (new IssueProposalAction)->execute($manager, $proposal);

    expect($proposal->refresh()->mainVersion()->design['background_image']['path'])->toBeNull();
});

it('renders design as css variables, logo alignment and background url in the public document', function () {
    Storage::fake('local');
    $manager = designActor('manager');

    Storage::disk('local')->put('proposal-design/bg-doc.png', 'png-bytes');

    $proposal = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($proposal, designDraftPayload([
        'design' => designPayload([
            'font' => 'onest',
            'background_image' => ['path' => 'proposal-design/bg-doc.png', 'mode' => 'cover'],
        ]),
    ]));

    ['token' => $token] = (new IssueProposalAction)->execute($manager, $proposal);

    $html = $this->get(route('kp.show', ['token' => $token]))->assertOk()->getContent();

    expect($html)
        ->toContain('--doc-header-bg: #9C3D2E')
        ->toContain('<body style="background-image: url(\''.route('kp.design-image', ['token' => $token]).'\')')
        ->toContain('--doc-body-bg: #F5F1E8')
        ->toContain('--doc-heading: #202621')
        ->toContain("'Onest', system-ui, sans-serif")
        ->toContain('logo-align-center')
        ->toContain('@font-face')
        ->toContain(route('kp.design-image', ['token' => $token]))
        ->toContain('background-size: cover');
});

it('keeps the default theme when design is null', function () {
    $manager = designActor('manager');
    $proposal = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($proposal, designDraftPayload());

    ['token' => $token] = (new IssueProposalAction)->execute($manager, $proposal);

    $html = $this->get(route('kp.show', ['token' => $token]))->assertOk()->getContent();

    expect($html)
        ->not->toContain('--doc-header-bg:')
        ->not->toContain('--doc-font:')
        ->not->toContain('@font-face')
        ->toContain('logo-align-left')
        ->not->toContain('background-image');
});

it('serves the design background by public token and hides it without one', function () {
    Storage::fake('local');
    $manager = designActor('manager');

    Storage::disk('local')->put('proposal-design/bg-serve.png', 'png-bytes');

    $proposal = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($proposal, designDraftPayload([
        'design' => designPayload(['background_image' => ['path' => 'proposal-design/bg-serve.png', 'mode' => 'cover']]),
    ]));
    ['token' => $token] = (new IssueProposalAction)->execute($manager, $proposal);

    $this->get(route('kp.design-image', ['token' => $token]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    $plain = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($plain, designDraftPayload());
    ['token' => $plainToken] = (new IssueProposalAction)->execute($manager, $plain);

    $this->get(route('kp.design-image', ['token' => $plainToken]))->assertNotFound();
});

it('serves the design background on the authorized preview route', function () {
    Storage::fake('local');
    $manager = designActor('manager');

    Storage::disk('local')->put('proposal-design/bg-preview.png', 'png-bytes');

    $proposal = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($proposal, designDraftPayload([
        'design' => designPayload(['background_image' => ['path' => 'proposal-design/bg-preview.png', 'mode' => 'cover']]),
    ]));

    $this->actingAs($manager)
        ->get(route('proposals.preview.design-image', ['proposal' => $proposal]))
        ->assertOk();
});

it('treats a design change as a content change for the no-change issue guard', function () {
    $manager = designActor('manager');
    $proposal = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($proposal, designDraftPayload(['design' => designPayload()]));
    (new IssueProposalAction)->execute($manager, $proposal);

    // Новый черновик с тем же содержимым, но другим оформлением — выпуск ок.
    (new CreateNewDraftFromIssuedAction)->execute($manager, $proposal->refresh());
    (new SaveDraftAction)->execute($proposal->refresh(), designDraftPayload([
        'lock_version' => 1,
        'design' => designPayload(['font' => 'onest']),
    ]));
    (new IssueProposalAction)->execute($manager, $proposal->refresh());

    expect($proposal->refresh()->mainVersion()->design['font'])->toBe('onest');

    // Идентичный payload без изменений — повторный выпуск запрещён.
    (new CreateNewDraftFromIssuedAction)->execute($manager, $proposal->refresh());
    (new SaveDraftAction)->execute($proposal->refresh(), designDraftPayload([
        'lock_version' => 1,
        'design' => designPayload(['font' => 'onest']),
    ]));

    (new IssueProposalAction)->execute($manager, $proposal->refresh());
})->throws(ConflictHttpException::class);

it('uploads and removes the design background over http', function () {
    Storage::fake('local');
    $manager = designActor('manager');
    $proposal = (new CreateDraftProposalAction)->execute($manager);
    (new SaveDraftAction)->execute($proposal, designDraftPayload());

    $this->actingAs($manager)
        ->post(route('proposals.design.background.store', $proposal), [
            'branch_id' => $proposal->draftOnBranch()->branch_id,
            'background' => UploadedFile::fake()->image('bg.png', 10, 10),
        ])
        ->assertOk()
        ->assertJsonPath('design.background_image.mode', 'cover');

    $design = $proposal->draftOnBranch()->refresh()->design;

    expect($design['background_image']['path'])->toStartWith('proposal-design/')
        ->and(Storage::disk('local')->exists($design['background_image']['path']))->toBeTrue();

    $this->actingAs($manager)
        ->delete(route('proposals.design.background.destroy', $proposal), [
            'branch_id' => $proposal->draftOnBranch()->branch_id,
        ])
        ->assertOk()
        ->assertJsonPath('design.background_image.path', null);

    expect($proposal->draftOnBranch()->refresh()->design['background_image']['path'])->toBeNull();
});
