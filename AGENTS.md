# CP Builder — проектный контекст

Конструктор коммерческих предложений (white-label): Laravel 13 / PHP 8.5 / PostgreSQL 17 / Inertia v3 + Svelte 5 (runes) / TypeScript / Vite Plus. Полный план — `docs/implementation-plan.md` (в gitignore, локально), прогресс — `PROGRESS.md`.

## Архитектура

- Backend-модули: `app/Modules/<Name>` (Identity, AuditLog, Catalog, Projects, CompanySettings, CommercialProposals, Statistics, Imports). Плоская структура в стиле skeleton'а Laravel-app: `Providers/<Name>ServiceProvider.php`, `Models/` (Eloquent), `Actions/` (вся бизнес-логика, контроллеры тонкие), `Contracts/`, `Data/`, `Controllers/`, `Requests/`, `Policies/`, `Support/` (инфраструктурные помощники: рендереры, генераторы, процессоры), `Adapters/` (внешние форматы, у Imports). `Domain/` (только CommercialProposals, Imports, Statistics) — чистый PHP без зависимостей от Laravel: `Domain/{Enums,ValueObjects,Services,Exceptions}`. `Jobs/`, `Console/` — без изменений.
- Frontend (FSD): `resources/js/src/{app,pages,shared}`; DTO и форматтеры — `shared/api`; страницы — `pages/<name>/`.
- Анимированные UI-компоненты (`shared/ui/`) — порты с designbookmark.com/motion: `file-drop`, `loading-button`, `password-strength`, `switch`, `confirm-dialog`, пружинный сайдбар; пружинный движок — `shared/lib/spring.svelte.ts` (stiffness/damping портированы из `tokens.css` источника, движение 1:1). HoldButton НЕ переносить — отклонён владельцем. Подтверждения действий — ТОЛЬКО через программный сервис `confirmDialog()` из `shared/ui/confirm-dialog/confirm.svelte` (Promise<boolean>; единый диалог рендерит `ConfirmHost` в `AppSidebarLayout`); `window.confirm` запрещён. `ConfirmDialog.svelte` — презентационный слой для нестандартного содержимого (snippets children/footer). Пагинация — единый компонент `shared/ui/pagination` (Inertia `router.get`, русские подписи из `lang/ru/pagination.php`); `Button` рендерит `<a>` при передаче `href`. Формы создания/редактирования в реестрах (каталог, проекты, шаблоны, пользователи) — ТОЛЬКО в модалках через обёртку `shared/ui/form-dialog` (`FormDialog`: Dialog + Wayfinder `*.form()` + футер Submit/Отмена, ошибки/processing — в children-сниппет; поля — named-инпуты); кликабельные заголовки таблиц для серверной whitelist-сортировки — `shared/ui/sortable-th` (`data-test="sort-<field>"`, состояние sort/sort_dir — в URL/пропсах; `Dialog` закрывается по Escape и клику по оверлею — в e2e можно закрывать через `page.keyboard.press('Escape')`; `DialogContent` сам ограничивает высоту (`max-h-[90vh] overflow-y-auto`). Подводные камни Svelte 5: `{@render}` с ЛОКАЛЬНОЙ функцией компилируется как вызов сниппета `(anchor, argsGetter)` — аргументы теряются (диалог не монтируется молча); рендерить только проп-сниппеты (`{@render fields?.({...})}`). Snippet-колбэки `Form` (@inertiajs/svelte) объявлять защищённо: `{#snippet children(slotProps)}{@const { errors = {}, processing = false } = slotProps ?? {}}` — Form иногда вызывает children без аргументов). Мультиселект — `shared/ui/multi-select` (`bind:values: string[]`, опции `{value,label}`, чипы+крестики, Backspace, поиск по подстроке); фильтры-массивы в query-string — `category_ids[0]=..&[1]=..` (Laravel парсит массивом). Чекбоксы, влияющие на boolean-поля update-эндпоинтов с дефолтом «истина» при отсутствии ключа (например `active` каталога), — паттерн «скрытый инпут 0 + чекбокс 1», иначе снятие флага не доезжает до сервера. Inertia пересоздаёт page-компонент без `preserveState` — состояние фильтров держать в URL/пропсах, а не в `$state`.
- Маршруты во фронте — через Wayfinder (`@/routes/...`). НИКОГДА не запускать `wayfinder:generate` без `--with-form` — это ломает типы `*.form()` во всём фронте.

## Ключевые инварианты

- Деньги — только VO `Money`/`Quantity` (целые копейки, bcmath); float для денег запрещён.
- Выпущенные (issued) версии КП иммутабельны: запрет update/delete на уровне pgsql-триггера + application-уровень; переход issued→superseded разрешён.
- Версии КП живут в ветках (git-модель, `proposal_branches.current_version_id` — указатель ветки): одна main-ветка на КП (partial unique), черновик один на ветку; постоянная main-ссылка (`public_links.branch_id is null`) резолвится через main-ветку и авто-обновляется при выпуске на ней; форк (`ForkBranchAction`) отделяет любую версию в ветку со своей ссылкой; promote (`PromoteBranchAction`) переносит is_main — демоутнутая ветка остаётся без ссылки. Публичный резолв — `PublicProposalController::resolve()`.
- Миграции SQLite: `change()`/`dropColumn` пересоздают таблицу и её индексы через grammar, КОТОРАЯ ТЕРЯЕТ WHERE partial unique index. Все raw partial-индексы (`proposal_versions_one_draft/one_issued`, `proposal_branches_one_main`, `public_links_one_active_*`) создавать ПОСЛЕ любых Schema::table-изменений этих таблиц (см. порядок в `2026_11_14_000000_create_proposal_branches`).
- `ALTER TABLE ADD/DROP CONSTRAINT` — pgsql и sqlite ≥ 3.53 (CI ubuntu младше, синтаксис падает). В миграциях — только в `try/catch (QueryException)`: CHECK enforcement сохраняется на pgsql, старый sqlite пропускает (см. `*create_*_table`-миграции).
- Публичный токен — base64url 32 байта, хранится в БД целиком (`public_links.token`, колонка nullable: у строк до миграции `2026_11_14_100000_add_token_to_public_links` токен не сохранён — ссылка работает, URL появляется после rotate) + sha256 (`token_hash`, lookup по маршруту). Одноразовых показов нет: URL ссылки доступен в пейлоаде редактора (`public_url` на КП и на каждой ветке) и копируется в любой момент. Замена ссылки = rotate (`RotatePublicLinkAction` — только main-ссылка, ссылки веток не трогает): старый token → 404.
- Inertia flash (`Inertia::flash('toast', ...)`) читается на фронте ТОЛЬКО событием `router.on('flash')` — в `page.props.flash` данных нет (см. `shared/lib/flash-toast.ts`).
- Публичный рендер `/kp/{token}` — Blade + strict-рендерер блоков; пользовательский контент только через санитайзер; `Cache-Control: no-store`.
- Оформление публичного документа (`proposal_versions.design`, jsonb, null = тема по умолчанию): единая точка валидации — VO `DesignSettings::tryFrom()` (hex-цвета regex, шрифт/режим фона/выравнивание — enum whitelist; любое невалидное значение → null целиком, частичное применение запрещено — защита от CSS-инъекций). Допустимые пути фона: `proposal-design/<basename>` (загрузки) И `proposals/{id}/v{n}/background.<ext>` (снапшот при выпуске); при выпуске файл копируется в каталог версии, исходник можно удалять. Рендер — только CSS-переменные `--doc-*`; инлайн-стили в blade — через `{!! !!}` (`{{ }}` экранирует кавычки в `&quot;` и ломает CSS).
- Загрузка/удаление файлов внутри форм редактора (фон КП) — fetch + JSON, НЕ Inertia-визит: redirect обратно перечитал бы пропсы и сбросил бы несохранённые поля формы; ответ подмешивается в локальное состояние (для фона — только `background_image`, остальные поля панели не затирать). CSRF — заголовок `X-XSRF-TOKEN` из cookie `XSRF-TOKEN`.

## Проверки (через Docker, из корня репо)

**PHP и Composer на host НЕ установлены** — любые `php artisan ...`, `composer ...`, `tinker`-вызовы гонять ТОЛЬКО через Docker (ниже или `docker compose exec -T web php artisan ...` для dev-контура). Прямой вызов `php` в shell не сработает.

```bash
# PHP: тесты / статанализ / стиль (образ cp-builder-test:local, sqlite :memory:)
MSYS_NO_PATHCONV=1 docker run --rm -v "//c/Users/stas/Desktop/projects/cp-builder:/app" -w /app cp-builder-test:local php vendor/bin/pest
MSYS_NO_PATHCONV=1 docker run --rm -v "//c/Users/stas/Desktop/projects/cp-builder:/app" -w /app cp-builder-test:local php vendor/bin/phpstan analyse --no-progress
MSYS_NO_PATHCONV=1 docker run --rm -v "//c/Users/stas/Desktop/projects/cp-builder:/app" -w /app cp-builder-test:local php vendor/bin/pint --test

# Frontend (node-контейнер; php там нет — vite build гонять в compose-контейнере vite)
MSYS_NO_PATHCONV=1 docker run --rm -e LARAVEL_BYPASS_ENV_CHECK=1 -v "//c/Users/stas/Desktop/projects/cp-builder:/app" -w /app node:24-trixie-slim npx svelte-check --tsconfig ./tsconfig.json
MSYS_NO_PATHCONV=1 docker run --rm -e LARAVEL_BYPASS_ENV_CHECK=1 -v "//c/Users/stas/Desktop/projects/cp-builder:/app" -w /app node:24-trixie-slim npx vp check
docker compose exec -T vite npx vite build   # production build

# E2E (Playwright): против поднятого dev/staging-контура (synthetic-seeds, manager@example.test/password123).
# node_modules в репо — linux-сборка: npm-скрипт `npm run test:e2e` идёт через node напрямую и работает и на Windows-host.
npm run test:e2e

# Прочие artisan-команды (wayfinder, migrate, db:seed и т.п.) — так же через docker:
MSYS_NO_PATHCONV=1 docker run --rm -v "//c/Users/stas/Desktop/projects/cp-builder:/app" -w /app cp-builder-test:local php artisan wayfinder:generate --with-form
# tinker в compose-контейнере web требует HOME: docker compose exec -T -e HOME=/tmp web php artisan tinker --execute='...'
```

**Важно про node_modules**: одна bind-mounted установка обслуживает и linux-контейнеры, и Windows-host. Нативные пакеты (vite-plus) ставятся для linux (`npm ci` выполнять в node:24-trixie-slim-контейнере, НЕ на host) — на host npm-скрипты с нативными бинарями не работают; чисто-JS инструменты (Playwright) работают.

## Правила

- Новые прямые зависимости — только с записью в `docs/dependencies.md` (CI-сверка).
- Коммиты и пуш — только по явному запросу пользователя; `docs/` в gitignore (локальные рабочие материалы), исключение — `docs/dependencies.md` (реестр прямых зависимостей, CI-сверка `scripts/verify-dependencies.mjs`).
- `.ai/rules` — path-scoped правила агентов (в репо, читаются Boost-правилом перед правкой файлов); `.ai/mcp/` — локальный MCP-конфиг (в gitignore); `vp check` игнорирует `.ai/**` (fmt.ignorePatterns в `vite.config.ts`).
- Fixtures — только синтетика (`example.test`, вымышленные названия), никаких реальных данных.
- Windows/Git Bash: папка `C:` в корне репо — артефакт psysh/tinker (path-mangling MSYS), НЕ создавать и удалять немедленно, если появилась (`rm -rf ./C:`). Профилактика: tinker только с `-e HOME=/tmp` (см. §Проверки), `docker run -v` только как `//c/...` с `MSYS_NO_PATHCONV=1`. Подробности — user-скилл `windows-path-guardrails`.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains area-grouped rules in `.ai/rules` when that directory exists (local, gitignored), including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/Pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-svelte-development` when working with Inertia Svelte client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-svelte/core rules ===

# Inertia + Svelte

- IMPORTANT: Activate `inertia-svelte-development` when working with Inertia Svelte client-side patterns.

</laravel-boost-guidelines>
