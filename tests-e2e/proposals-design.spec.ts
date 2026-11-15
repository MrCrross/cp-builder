import { Buffer } from 'node:buffer';
import { expect, loginAs, test } from './helpers';

// HeadlessChrome помечается BotClassifier'ом как бот — подменяем UA на
// обычный десктопный, чтобы e2e проходил путь реального посетителя.
test.use({
    userAgent:
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
});

// 1×1 PNG — фоновое изображение для загрузки через панель оформления.
const PNG_1X1 = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    'base64',
);

/**
 * Этап 6 (docs/ux-improvements-plan.md): настройки оформления КП.
 * Цвета/шрифт/логотип/фон из панели редактора применяются к публичному
 * документу после выпуска (CSS-переменные в :root документа).
 */
test('design settings apply to the public proposal document', async ({
    page,
}) => {
    test.setTimeout(90_000); // редактор КП компилируется vite на холодную дольше дефолтных 30 c

    const title = `E2E Дизайн ${Date.now().toString(36)}`;

    await loginAs(page, 'manager@example.test', 'password123');

    await page.goto('/proposals');
    await page.getByTestId('create-proposal').click();
    await page.getByTestId('create-draft').click();
    await expect(page).toHaveURL(/\/proposals\/\d+$/);

    await page.locator('#title').fill(title);

    // Панель «Оформление документа» свёрнута по умолчанию.
    await page.getByTestId('design-toggle').click();
    await expect(page.getByTestId('design-panel')).toContainText(
        'Оформление документа',
    );

    await page
        .getByTestId('design-color-header_bg')
        .locator('input[type=color]')
        .fill('#9C3D2E');
    await page
        .getByTestId('design-color-heading')
        .locator('input[type=color]')
        .fill('#112233');
    await page.locator('#design-font').selectOption('serif');
    await page.getByTestId('design-logo-center').click();

    await page.locator('#design-background-file').setInputFiles({
        name: 'bg.png',
        mimeType: 'image/png',
        buffer: PNG_1X1,
    });
    await expect(
        page.getByTestId('design-background-preview'),
    ).toBeVisible({ timeout: 30_000 });

    await page.getByTestId('save-draft').click();
    await expect(page.getByText('Черновик сохранён').first()).toBeVisible();

    // Выпуск — через модальное подтверждение.
    await page.getByTestId('issue-proposal').click();
    await page.getByTestId('confirm-dialog-confirm').click();

    const publicUrl = await page
        .getByTestId('branch-public-url')
        .first()
        .getAttribute('title', { timeout: 30_000 });
    expect(publicUrl).toMatch(/^http:\/\//);

    await page.goto(publicUrl!);
    await expect(page.getByText(title)).toBeVisible();

    // Оформление пришло в публичный документ как CSS-переменные VO.
    const headerBg = await page.evaluate(() =>
        getComputedStyle(document.body).getPropertyValue('--doc-header-bg'),
    );
    expect(headerBg.trim()).toBe('#9C3D2E');

    const headingColor = await page.evaluate(() =>
        getComputedStyle(document.querySelector('h1')!).getPropertyValue('color'),
    );
    expect(headingColor).toBe('rgb(17, 34, 51)');

    const bodyFont = await page.evaluate(
        () => getComputedStyle(document.body).fontFamily,
    );
    // Серифный стек: Georgia может отсутствовать в headless-окружении —
    // тогда браузер честно берёт следующий в стеке (Times New Roman).
    expect(bodyFont).toMatch(/Georgia|Times New Roman/);

    await expect(page.locator('header.doc-head')).toHaveClass(
        /logo-align-center/,
    );

    const bodyBackground = await page.evaluate(
        () => getComputedStyle(document.body).backgroundImage,
    );
    expect(bodyBackground).toContain('/kp/');
});
