import { expect, loginAs, test } from './helpers';

/**
 * Критический путь этапа 4 (план §11.4 сценарий 4, §17 этап 4):
 * проект → КП из проекта → позиция из справочника → snapshot;
 * изменение справочника не меняет документ; явный refresh с diff.
 */
test('project → proposal → catalog item → diff refresh', async ({ page }) => {
    // Холодный старт Docker-VM в начале прогона съедает большую часть
    // бюджета (первые запросы идут до минуты) — запаса 120с не хватает.
    test.setTimeout(180_000);
    const stamp = Date.now().toString(36);
    const projectName = `E2E Проект ${stamp}`;
    const categoryName = `E2E Категория ${stamp}`;
    const itemName = `E2E Позиция ${stamp}`;

    await loginAs(page, 'manager@example.test', 'password123');

    // -- Номенклатура: категория + позиция (модалки, этап 5) -------------------
    await page.goto('/catalog');
    await page.getByTestId('manage-categories').click();
    const categoriesDialog = page.getByRole('dialog');
    await categoriesDialog.getByTestId('category-name').fill(categoryName);
    await categoriesDialog.getByTestId('create-category').click();
    await expect(
        page.getByText('Категория создана.', { exact: true }),
    ).toBeVisible();
    await page.keyboard.press('Escape');

    await page.getByTestId('create-item-open').click();
    const itemDialog = page.getByRole('dialog');
    await expect(
        itemDialog
            .locator('#item-category')
            .locator('option', { hasText: categoryName }),
    ).toHaveCount(1);

    await itemDialog.getByTestId('item-name').fill(itemName);
    await itemDialog
        .locator('#item-category')
        .selectOption({ label: categoryName });
    await itemDialog.locator('#item-unit').fill('ч');
    await itemDialog.getByTestId('item-price').fill('1000.00');
    await itemDialog.getByTestId('create-item').click();
    // Ячейку не ищем по видимости: справочник наполнен, позиция может уйти
    // за пагинацию. Детерминированный признак создания — тост.
    await expect(
        page.getByText('Позиция создана.', { exact: true }),
    ).toBeVisible();

    // -- Проект и КП из детали проекта (модалка создания, этап 5) --------------
    await page.goto('/projects');
    await page.getByTestId('create-project-open').click();
    const projectDialog = page.getByRole('dialog');
    await projectDialog.getByTestId('project-name').fill(projectName);
    await projectDialog.getByTestId('create-project').click();
    await expect(page).toHaveURL(/\/projects\/\d+$/);

    await page.getByRole('button', { name: 'Новое КП' }).click();
    await expect(page).toHaveURL(/\/proposals\/\d+$/);
    await expect(page.locator('#project_id')).toHaveValue(/\d+/);

    // -- Блок «Позиции» и позиция из справочника -------------------------------
    await page.getByTestId('add-block').click();
    await page.getByRole('button', { name: /Позиции/ }).click();
    await expect(page.getByTestId('add-from-catalog')).toBeVisible();

    await page.getByTestId('add-from-catalog').click();
    await page.getByTestId('catalog-picker-search').fill(itemName);
    await expect(
        page.getByTestId('catalog-picker').locator('label'),
    ).toHaveCount(1);
    await page
        .getByTestId('catalog-picker')
        .locator('label', { hasText: itemName })
        .getByRole('checkbox')
        .check();
    await page.getByTestId('catalog-picker-add').click();
    await expect(
        page.getByText('из справочника', { exact: true }),
    ).toBeVisible();

    await page.getByTestId('save-draft').click();
    await expect(
        page.getByText('Предварительный итог: 1 000,00 ₽'),
    ).toBeVisible();

    // -- Изменение справочника не меняет документ (модалка редактирования) -----
    await page.goto('/catalog');
    await page.getByPlaceholder('Поиск по названию').fill(itemName);
    await page.getByRole('button', { name: 'Найти' }).click();
    await expect(page.getByRole('cell', { name: itemName })).toBeVisible();

    const row = page.getByRole('row', { name: new RegExp(itemName) });
    await row.getByRole('button', { name: 'Редактировать' }).click();
    const editDialog = page.getByRole('dialog');
    await editDialog.getByTestId('edit-item-price').fill('2000.00');
    await editDialog.getByTestId('save-item').click();
    // После сохранения диалог закрывается визитом — ячейку ищем в строке
    // позиции (в dev-БД много строк с той же ценой).
    await expect(
        page
            .getByRole('row', { name: new RegExp(itemName) })
            .getByRole('cell', { name: '2 000,00 ₽' }),
    ).toBeVisible();

    await page.goto('/proposals');
    await page
        .getByRole('row', { name: /Черновик/ })
        .first()
        .getByTestId('proposal-link')
        .click();
    await expect(
        page.getByText('Предварительный итог: 1 000,00 ₽'),
    ).toBeVisible();

    // -- Явное обновление из справочника с diff --------------------------------
    await page.getByTestId('refresh-from-catalog').click();
    await expect(
        page.getByText('Строки черновика отличаются от справочника'),
    ).toBeVisible();
    await page.getByTestId('apply-refresh').click();
    await expect(
        page.getByText('Предварительный итог: 2 000,00 ₽'),
    ).toBeVisible();
});
