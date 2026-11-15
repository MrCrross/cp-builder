import { expect, loginAs, test } from './helpers';

/**
 * Этап 2 (docs/ux-improvements-plan.md): предпросмотр КП из редактора.
 * Кнопка «Предпросмотр» в панели действий открывает документ в новой вкладке.
 */
test('editor preview button opens the document', async ({ page, context }) => {
    const title = `E2E Предпросмотр ${Date.now().toString(36)}`;

    await loginAs(page, 'manager@example.test', 'password123');

    await page.goto('/proposals/create');
    await page.getByTestId('create-draft').click();
    await expect(page).toHaveURL(/\/proposals\/\d+$/);

    await page.locator('#title').fill(title);
    await page.getByTestId('save-draft').click();
    await expect(page.getByText('Черновик сохранён').first()).toBeVisible();

    const [previewPage] = await Promise.all([
        context.waitForEvent('page'),
        page.getByTestId('proposal-preview').click(),
    ]);
    await previewPage.waitForLoadState();

    await expect(previewPage).toHaveURL(/\/proposals\/\d+\/preview/);
    await expect(previewPage.locator('h1')).toHaveText(title);
});
