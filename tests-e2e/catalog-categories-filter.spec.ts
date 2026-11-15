import { expect, loginAs, test } from './helpers';
import type { Page } from '@playwright/test';

/**
 * Фильтр номенклатуры по нескольким категориям (мультиселект с чипсами):
 * выбор двух категорий показывает позиции обеих, снятие чипа сужает выборку,
 * состояние сохраняется в query-string. Создание позиций проверяем через
 * поиск — справочник наполнен и новые позиции могут уходить за пагинацию.
 */
test('catalog: filter by several categories via multi-select', async ({
    page,
}) => {
    // Холодный старт Docker-VM в начале прогона съедает большую часть
    // бюджета (первые запросы идут до минуты) — запаса 120с не хватает.
    test.setTimeout(180_000);
    const stamp = Date.now().toString(36);
    const firstCategory = `E2E Фильтр А ${stamp}`;
    const secondCategory = `E2E Фильтр Б ${stamp}`;
    const firstItem = `E2E Позиция А ${stamp}`;
    const secondItem = `E2E Позиция Б ${stamp}`;

    await loginAs(page, 'manager@example.test', 'password123');
    await page.goto('/catalog');

    // -- Две категории (диалог управления категориями) -------------------------
    await page.getByTestId('manage-categories').click();
    const categoriesDialog = page.getByRole('dialog');
    for (const name of [firstCategory, secondCategory]) {
        await categoriesDialog.getByTestId('category-name').fill(name);
        await categoriesDialog.getByTestId('create-category').click();
        await expect(
            page.getByText('Категория создана.', { exact: true }),
        ).toBeVisible();
    }
    await page.keyboard.press('Escape');

    // -- По позиции в каждой категории -----------------------------------------
    await createItemAndAssert(page, firstItem, firstCategory);
    await createItemAndAssert(page, secondItem, secondCategory);

    // -- Фильтр по первой категории -------------------------------------------
    const multiSelect = page.getByTestId('filter-categories');
    await multiSelect.getByTestId('multi-select-input').click();
    await multiSelect
        .getByTestId('multi-select-option')
        .filter({ hasText: firstCategory })
        .click();

    await expect(page).toHaveURL(/category_ids%5B\d+%5D=\d+/);
    await expect(page.getByRole('cell', { name: firstItem })).toBeVisible();
    await expect(page.getByRole('cell', { name: secondItem })).toHaveCount(0);

    // -- Добавляем вторую категорию — обе позиции видны ------------------------
    await multiSelect.getByTestId('multi-select-input').click();
    await multiSelect
        .getByTestId('multi-select-option')
        .filter({ hasText: secondCategory })
        .click();

    await expect(page.getByRole('cell', { name: firstItem })).toBeVisible();
    await expect(page.getByRole('cell', { name: secondItem })).toBeVisible();
    await expect(multiSelect.getByTestId('multi-select-chip')).toHaveCount(2);

    // -- Снятие чипа первой категории сужает выборку ---------------------------
    await multiSelect
        .getByTestId('multi-select-chip')
        .filter({ hasText: firstCategory })
        .getByTestId('multi-select-remove')
        .click();

    await expect(page.getByRole('cell', { name: secondItem })).toBeVisible();
    await expect(page.getByRole('cell', { name: firstItem })).toHaveCount(0);

    // -- Сортировка по цене: серверная, состояние в URL, повторный клик asc ----
    await page.getByTestId('sort-price').click();
    await expect(page).toHaveURL(/[?&]sort=price&sort_dir=asc/);

    await page.getByTestId('sort-price').click();
    await expect(page).toHaveURL(/[?&]sort=price&sort_dir=desc/);
});

async function createItemAndAssert(
    page: Page,
    itemName: string,
    categoryName: string,
): Promise<void> {
    await page.getByTestId('create-item-open').click();
    const itemDialog = page.getByRole('dialog');
    await itemDialog.getByTestId('item-name').fill(itemName);
    await itemDialog
        .locator('#item-category')
        .selectOption({ label: categoryName });
    await itemDialog.getByTestId('item-price').fill('1000.00');
    await itemDialog.getByTestId('create-item').click();
    // Дожидаемся завершения создания: быстрый следующий клик отменил бы
    // ещё выполняющийся POST, а визит сбрасывает локальное состояние формы.
    await expect(
        page.getByText('Позиция создана.', { exact: true }),
    ).toBeVisible();

    // Поиск сужает выборку до созданной позиции (без неё она может уйти
    // за границу пагинации), затем сбрасываем поиск для следующих шагов.
    await page.getByPlaceholder('Поиск по названию').fill(itemName);
    await page.getByRole('button', { name: 'Найти' }).click();
    await expect(page.getByRole('cell', { name: itemName })).toBeVisible();
    await page.getByPlaceholder('Поиск по названию').fill('');
    await page.getByRole('button', { name: 'Найти' }).click();
    // URL меняется только когда Inertia применил ответ сервера — иначе
    // следующий шаг прочитает устаревший filters.search и утащит его в фильтр.
    await expect(page).toHaveURL(/[?&]search=(&|$)/);
}
