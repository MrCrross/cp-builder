import { chromium } from '@playwright/test';

/**
 * Одна авторизация на весь прогон: 7 спек × login manager'ом упирались
 * в throttle Fortify (5 попыток/мин на IP+email), последние спеки
 * получали 429 и падали на логине. Сессия менеджера сохраняется
 * в storageState и переиспользуется всеми спеками (см. playwright.config).
 * Файл — runtime-артефакт, в git не коммитится (.gitignore).
 */
export default async function globalSetup(): Promise<void> {
    const baseURL = process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost';
    const browser = await chromium.launch();
    const page = await browser.newPage();

    try {
        await page.goto(`${baseURL}/login`, { waitUntil: 'domcontentloaded' });
        await page.getByLabel('Email').fill('manager@example.test');
        await page.getByLabel('Пароль').fill('password123');
        await page.getByRole('button', { name: 'Войти' }).click();
        await page.waitForURL((url) => !url.pathname.endsWith('/login'), {
            timeout: 90_000,
        });
        await page
            .context()
            .storageState({ path: 'tests-e2e/.auth/manager.json' });
    } finally {
        await browser.close();
    }
}
