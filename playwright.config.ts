import { defineConfig } from '@playwright/test';

/**
 * E2E-критический путь (план §14.2): login, projects/catalog flow,
 * catalog snapshot. Тесты работают против dev/staging-контура
 * (docker compose: caddy на :80) с synthetic-seeds (SyntheticDemoSeeder).
 *
 * Перед запуском: контур поднят (`docker compose up -d`) и просеян
 * (manager@example.test / password123). Данные тестов синтетические,
 * уникальные на прогон (Date.now в именах); cleanup не требуется.
 */
export default defineConfig({
    testDir: './tests-e2e',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    // Dev-контур на Windows bind-mount: vite трансформирует модули страниц
    // лениво, холодный каскад может съедать десятки секунд на тест. Кроме
    // того Docker Desktop на Windows может «засыпать» VM в паузах между
    // прогонами — первые запросы тогда идут по минуте. После рестарта vite
    // контур стоит прогреть (открыть основные страницы под логином) до
    // прогона спек. statistics.spec держит собственный 90с — оставляем
    // глобальный запас выше.
    timeout: 120_000,
    reporter: [['list']],
    use: {
        baseURL: process.env.PLAYWRIGHT_BASE_URL ?? 'http://localhost',
        testIdAttribute: 'data-test',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        locale: 'ru-RU',
        // Сессия менеджера из globalSetup — спеки не логинятся по одному
        // (обход throttle Fortify 5/мин). Спеки, которым нужен анонимный
        // или viewer-вход (auth.spec), сбрасывают storageState явно.
        storageState: 'tests-e2e/.auth/manager.json',
    },
    globalSetup: './tests-e2e/global-setup',
    projects: [{ name: 'chromium', use: { browserName: 'chromium' } }],
});
