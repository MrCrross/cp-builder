<?php

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Actions\CreateCatalogItemAction;
use App\Modules\Catalog\Actions\DeleteCatalogItemAction;
use App\Modules\Catalog\Actions\UpdateCatalogItemAction;
use App\Modules\Catalog\Models\CatalogCategory;
use App\Modules\Catalog\Models\CatalogItem;
use App\Modules\Catalog\Requests\StoreCatalogItemRequest;
use App\Modules\Catalog\Requests\UpdateCatalogItemRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CatalogItemsController extends Controller
{
    /**
     * Список позиций: поиск по названию, фильтр по категориям
     * (category_ids[] — множественный выбор) и активности, whitelist-
     * сортировка (name | price | category), пагинация (план §11.4).
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', CatalogItem::class);

        /** @var array{category_ids?: array<int, mixed>, sort?: ?string, sort_dir?: ?string} $validated */
        $validated = $request->validate([
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', 'exists:catalog_categories,id'],
            'sort' => ['nullable', 'string', 'max:20'],
            'sort_dir' => ['nullable', 'string', 'max:4'],
        ]);

        $categoryIds = array_map('intval', $validated['category_ids'] ?? []);

        $search = $request->query('search');
        $active = $request->query('active');

        // Whitelist-сортировка (паттерн этапа 1). Цена — канонический
        // decimal с фиксированным scale, лексикографический порядок совпадает
        // с числовым. Категория — по category_id (NULL уходят в конец asc).
        $sortDir = ($validated['sort_dir'] ?? null) === 'desc' ? 'desc' : 'asc';

        $sortColumn = match ($validated['sort'] ?? null) {
            'price' => 'price',
            'category' => 'category_id',
            default => 'name',
        };

        $query = CatalogItem::query()
            ->with('category:id,name')
            ->orderBy($sortColumn, $sortDir)
            ->orderBy('id', $sortDir);

        if (is_string($search) && $search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        if (count($categoryIds) > 0) {
            $query->whereIn('category_id', $categoryIds);
        }

        if ($active === '0' || $active === '1') {
            $query->where('active', $active === '1');
        }

        $items = $query
            ->paginate(20)
            ->withQueryString()
            ->through(fn (CatalogItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'description' => $item->description,
                'unit' => $item->unit,
                'price' => $item->price,
                'active' => $item->active,
                'category' => $item->category ? ['id' => $item->category->id, 'name' => $item->category->name] : null,
                'properties' => $item->properties ?? [],
                'image' => $item->image,
                'source_url' => $item->source_url,
            ]);

        return Inertia::render('catalog/CatalogPage', [
            'categories' => CatalogCategory::query()
                ->withCount('items')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (CatalogCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'items_count' => $category->items_count,
                ])
                ->values(),
            'items' => $items,
            'filters' => [
                'search' => $request->query('search'),
                'category_ids' => $categoryIds,
                'active' => $request->query('active'),
                'sort' => $validated['sort'] ?? null,
                'sort_dir' => $validated['sort_dir'] ?? null,
            ],
        ]);
    }

    /**
     * JSON-поиск активных позиций для picker'а редактора КП.
     * Только чтение; выбор позиции копирует её значения в draft.
     */
    public function search(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', CatalogItem::class);

        $q = (string) $request->query('q', '');

        $items = CatalogItem::query()
            ->with('category:id,name')
            ->where('active', true)
            ->when($q !== '', function ($query) use ($q) {
                // Поиск по названию и по свойствам номенклатуры. CAST(... AS TEXT)
                // совместим и с pgsql (jsonb), и с sqlite (json-текст) в тестах.
                // Группировка в замыкании: без неё OR «утекал» бы мимо active = true.
                // Регистровые варианты: sqlite lower()/like не переводят
                // кириллицу, а свойства часто в верхнем регистре (ДН100);
                // pgsql-lower с кириллицей работает, варианты ему не мешают.
                // json-cast Laravel хранит кириллицу экранированной (\u0414...),
                // поэтому добавляем и json-экранированную форму запроса.
                $jsonEscaped = (string) preg_replace_callback(
                    '/[^\x20-\x7E]/u',
                    fn (array $m): string => '\u'.str_pad(dechex(mb_ord($m[0])), 4, '0', STR_PAD_LEFT),
                    $q,
                );

                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', "%{$q}%")
                    ->orWhereRaw('cast(properties as text) like ?', ["%{$q}%"])
                    ->orWhereRaw('cast(properties as text) like ?', ['%'.mb_strtolower($q).'%'])
                    ->orWhereRaw('cast(properties as text) like ?', ['%'.mb_strtoupper($q).'%'])
                    ->orWhereRaw('cast(properties as text) like ?', ["%{$jsonEscaped}%"]));
            })
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn (CatalogItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'description' => $item->description,
                'unit' => $item->unit,
                'price' => $item->price,
                'image' => $item->image,
                'category' => $item->category?->name,
                'properties' => $item->properties ?? [],
            ]);

        return response()->json(['items' => $items]);
    }

    /**
     * Отдача картинок из storage (план §13.1): пути импорта вида
     * imports/<source>/<sha256>.<ext> и ручных загрузок catalog/<sha256>.<ext>,
     * авторизованным пользователям каталога.
     */
    public function image(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        Gate::authorize('viewAny', CatalogItem::class);

        $path = (string) $request->query('path', '');

        abort_unless(preg_match('#^(imports/[a-z0-9]+/[a-f0-9]{64}|catalog/[a-f0-9]{64})\.[a-z0-9]+$#i', $path) === 1, 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function store(StoreCatalogItemRequest $request, CreateCatalogItemAction $action): RedirectResponse
    {
        /** @var array{name: string, category_id?: ?int, description?: ?string, unit?: ?string, price: string, active?: bool, image?: UploadedFile|null} $validated */
        $validated = $request->validated();

        $action->execute($request->user(), $validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Позиция создана.')]);

        return back();
    }

    public function update(UpdateCatalogItemRequest $request, CatalogItem $item, UpdateCatalogItemAction $action): RedirectResponse
    {
        /** @var array{name: string, category_id?: ?int, description?: ?string, unit?: ?string, price: string, active?: bool, image?: UploadedFile|null, remove_image?: bool} $validated */
        $validated = $request->validated();

        $action->execute($request->user(), $item, $validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Позиция обновлена.')]);

        return back();
    }

    public function destroy(Request $request, CatalogItem $item, DeleteCatalogItemAction $action): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $action->execute($request->user(), $item);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Позиция удалена.')]);

        return back();
    }
}
