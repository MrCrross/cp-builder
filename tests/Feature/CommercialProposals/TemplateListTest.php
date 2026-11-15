<?php

use App\Models\User;
use App\Modules\CommercialProposals\Models\ProposalTemplate;
use Database\Seeders\BaselineSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(BaselineSeeder::class));

function templateUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findByName($role));

    return $user;
}

it('lists templates with search and whitelist sorting', function () {
    $manager = templateUser('manager');
    ProposalTemplate::factory()->create(['name' => 'Типовое КП', 'default_title' => 'Внедрение портала']);
    ProposalTemplate::factory()->create(['name' => 'Аудит', 'default_title' => 'Аудит процессов']);
    ProposalTemplate::factory()->create(['name' => 'Смета', 'default_title' => 'Смета работ']);

    $this->actingAs($manager)
        ->get(route('templates.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('templates/TemplatesPage')
            // Дефолт — название asc.
            ->where('templates.0.name', 'Аудит')
            ->where('templates.1.name', 'Смета')
            ->where('templates.2.name', 'Типовое КП')
        );

    $this->actingAs($manager)
        ->get(route('templates.index', ['search' => 'мет']))
        ->assertInertia(fn ($page) => $page
            ->has('templates', 1)
            ->where('templates.0.name', 'Смета')
            ->where('filters.search', 'мет')
        );

    // Поиск ищет и по заголовку по умолчанию.
    $this->actingAs($manager)
        ->get(route('templates.index', ['search' => 'портала']))
        ->assertInertia(fn ($page) => $page
            ->has('templates', 1)
            ->where('templates.0.name', 'Типовое КП')
        );

    $this->actingAs($manager)
        ->get(route('templates.index', ['sort' => 'default_title', 'sort_dir' => 'desc']))
        ->assertInertia(fn ($page) => $page
            ->where('templates.0.default_title', 'Смета работ')
            ->where('templates.2.default_title', 'Аудит процессов')
            ->where('filters.sort', 'default_title')
            ->where('filters.sort_dir', 'desc')
        );

    // Неизвестное поле — дефолт (название asc).
    $this->actingAs($manager)
        ->get(route('templates.index', ['sort' => 'active']))
        ->assertInertia(fn ($page) => $page->where('templates.0.name', 'Аудит'));
});
