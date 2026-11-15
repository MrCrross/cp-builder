<?php

use App\Models\User;
use App\Modules\Catalog\Models\CatalogCategory;
use App\Modules\Catalog\Models\CatalogItem;
use Database\Seeders\BaselineSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(BaselineSeeder::class));

function catalogCategoryFilterUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findByName($role));

    return $user;
}

it('filters items by a single category', function () {
    $manager = catalogCategoryFilterUser('manager');
    $category = CatalogCategory::factory()->create(['name' => 'Монтаж']);
    CatalogItem::factory()->create(['category_id' => $category->id, 'name' => 'Монтаж контура']);
    CatalogItem::factory()->create(['name' => 'Пусконаладка']);

    $this->actingAs($manager)
        ->get(route('catalog.index', ['category_ids' => [$category->id]]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.name', 'Монтаж контура')
            ->where('filters.category_ids', [$category->id])
        );
});

it('filters items by several categories', function () {
    $manager = catalogCategoryFilterUser('manager');
    $first = CatalogCategory::factory()->create(['name' => 'Первые']);
    $second = CatalogCategory::factory()->create(['name' => 'Вторые']);
    $third = CatalogCategory::factory()->create(['name' => 'Третьи']);

    CatalogItem::factory()->create(['category_id' => $first->id, 'name' => 'Позиция А']);
    CatalogItem::factory()->create(['category_id' => $second->id, 'name' => 'Позиция Б']);
    CatalogItem::factory()->create(['category_id' => $third->id, 'name' => 'Позиция В']);
    CatalogItem::factory()->create(['category_id' => null, 'name' => 'Без категории']);

    $this->actingAs($manager)
        ->get(route('catalog.index', ['category_ids' => [$first->id, $second->id]]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items.data', 2)
            ->where('items.data.0.name', 'Позиция А')
            ->where('items.data.1.name', 'Позиция Б')
        );
});

it('treats an empty category list as no filter', function () {
    $manager = catalogCategoryFilterUser('manager');
    CatalogItem::factory()->count(2)->create();

    $this->actingAs($manager)
        ->get(route('catalog.index', ['category_ids' => []]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items.data', 2)
            ->where('filters.category_ids', [])
        );
});

it('rejects unknown category ids', function () {
    $manager = catalogCategoryFilterUser('manager');
    $category = CatalogCategory::factory()->create();
    CatalogItem::factory()->create(['category_id' => $category->id]);

    $this->actingAs($manager)
        ->get(route('catalog.index', ['category_ids' => [$category->id, 99999]]))
        ->assertSessionHasErrors('category_ids.1');
});

it('combines category filter with search', function () {
    $manager = catalogCategoryFilterUser('manager');
    $category = CatalogCategory::factory()->create(['name' => 'Клапаны']);
    CatalogItem::factory()->create(['category_id' => $category->id, 'name' => 'Задвижка 30с41нж']);
    CatalogItem::factory()->create(['category_id' => $category->id, 'name' => 'Кран шаровый']);
    CatalogItem::factory()->create(['name' => 'Задвижка импортная']);

    $this->actingAs($manager)
        ->get(route('catalog.index', [
            'category_ids' => [$category->id],
            'search' => 'Задвижка',
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.name', 'Задвижка 30с41нж')
        );
});
