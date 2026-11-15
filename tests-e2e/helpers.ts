import { expect, test, type Page } from '@playwright/test';

/** Вход синтетическим менеджером (SyntheticDemoSeeder, dev/staging-контур). */
export async function loginAs(
    page: Page,
    email: string,
    password: string,
): Promise<void> {
    await page.goto('/login');
    // Сессия менеджера обычно уже поднята из storageState (globalSetup):
    // guest-middleware редиректит с /login, вводить креды повторно не нужно.
    if (page.url().endsWith('/login')) {
        await page.getByLabel('Email').fill(email);
        await page.getByLabel('Пароль').fill(password);
        await page.getByRole('button', { name: 'Войти' }).click();
        // После входа возможен redirect на intended URL (/proposals и т.п.).
        // VM Docker Desktop может «засыпать» между спеками — ответ логина
        // иногда идёт десятки секунд, короткого таймаута не хватает.
        await expect(page).not.toHaveURL(/\/login$/, { timeout: 60_000 });
    }
    await expect(page.locator('main')).toBeVisible();
}

export { expect, test };
