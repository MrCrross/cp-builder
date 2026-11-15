# PROGRESS — прогресс по docs/implementation-plan.md

Последнее обновление: 2026-11-15 (этап 5 UX-доработок: формы → модалки единого паттерна + серверная сортировка в реестрах).

## Сводка по этапам

| Этап | Название | Статус |
|---|---|---|
| 0 | Подготовка и архитектурные решения | ✅ выполнен (аудит `docs/legacy-audit.md`, план утверждён) |
| 1 | Базовый каркас, окружение и CI | ✅ выполнен |
| 2 | Аутентификация, RBAC и аудит | ✅ выполнен |
| 3 | White-label и основной MVP КП | ✅ выполнен (отклонения закрыты: ADR-0009, ADR-0010) |
| 4 | Проекты и номенклатура | ✅ выполнен |
| 5 | XML/YML-импорт | ✅ выполнен (решения reference §3 приняты как рабочие дефолты — ждут подтверждения владельца) |
| 6 | Bitrix24 и 1С | ⬜ не начат |
| 7 | Модуль статистики | ✅ выполнен (privacy-решения — ADR-0011) |
| 8 | Дальнейшее развитие | ⬜ не начат |

## Этап 1 — каркас (выполнен)

- Laravel 13 / PHP 8.5 / PostgreSQL 17 / Inertia v3 + Svelte 5 + TS, Vite Plus, Wayfinder.
- Docker Compose: `web` (php-fpm), `caddy`, `db`, `vite` (dev), `mailpit`; healthchecks; named volumes.
- CI: `.github/workflows/ci.yml`, `tests.yml` (Pint, PHPStan, Pest, svelte-check, build).
- FSD-структура фронта `resources/js/src/{app,pages,shared}`, модульные ServiceProviders.
- Реестр зависимостей `docs/dependencies.md` со CI-сверкой.

## Этап 2 — auth/RBAC/аудит (выполнен)

- Fortify: login/logout/recovery, Argon2id, sessions/CSRF/rate limits; SMTP — тестовый (Mailpit), продакшен-почты пока нет.
- Роли manager/viewer/administrator + Permissions + Policies; admin users (деактивация), Audit Log UI.
- Security headers, request ID/redaction.

## Этап 3 — white-label и MVP КП (выполнен; отклонения закрыты ADR-0009/ADR-0010)

Сделано:

- **Домен**: `Money`/`Quantity` VO (целые копейки, bcmath, half-up на строке, `toDisplayString()` с неразрывными пробелами), `DocumentNumberGenerator` (`KP-YYYY-NNNNN`, advisory lock на pgsql).
- **Брендинг** (`app/Modules/CompanySettings`): organization_settings (singleton) + branding_assets; загрузка логотипов PNG/JPEG/WebP ≤2МБ, 32–2048px, GD re-encode на белом фоне, SVG отклоняется; аудит и компенсация файлов после commit; страница «Брендинг».
- **Агрегат КП** (`app/Modules/CommercialProposals`): 8 миграций — templates, document_counters, proposals, proposal_versions, items, sections, public_links (+aliases), immutability-триггеры (pgsql-only); partial unique (один draft/issued на proposal, один активный link), check-constraints.
- **Действия**: CreateDraft, SaveDraft (optimistic lock `lock_version` → 409, content-hash «нет изменений»), IssueProposal (атомарно: номер, branding snapshot с копированием логотипов, supersede прежнего issued, токен base64url 32 байта → sha256 в БД), CreateNewDraftFromIssued, Archive/Restore, RotatePublicLink, DeleteDraft.
- **Публичный рендер**: `/kp/{token}` (+ `/kp/{slug}` для legacy-alias без раскрытия token, `/kp/{token}/logo/{kind}` из снапшота версии); Blade `proposals/document.blade.php`; `EditorJsRenderer` — strict allowlist блоков (paragraph/header/list/table), санитизация inline HTML, схемы https/mailto/tel, rel=noopener; `Cache-Control: no-store`; draft/archived/revoked → 404.
- **HTTP/фронт**: реестр КП (фильтр/пагинация), редактор (позиции ↑↓, секции stages/custom/table, клиентский предпросмотр сумм с дисклеймером), шаблоны, one-time URL через alert после выпуска; throttle `proposals.publish` 10/мин; `branding.upload` 10/мин.
- **Приёмка WebBridge** (реальный браузер): полный цикл draft → issue → public → v2 → archive/restore; PDF A4 (698 КБ) читаем; суммы на публичной странице совпадают с серверными; логотип из снапшота отдаётся.

Проверки (финал этапа): **Pest 154 passed (461 assertions)**, PHPStan 0 errors, Pint PASS (143 файла), svelte-check 0 errors, `vp check` pass (64 файла), production `vite build` успешен.

Исправлено по ходу приёмки:

- Одноразовая ссылка не показывалась: фронт читал `page.props.flash.issued`, а Inertia v3 отдаёт flash событием `router.on('flash')` (данные не попадают в props и не хранятся в history state). Переведено на событие, как `shared/lib/flash-toast.ts`.

### Отклонения и открытые вопросы этапа 3

1. ~~Editor.js npm-виджет не интегрирован~~ — **закрыто решением владельца (2026-11-12)**: структурированные инпуты признаны постоянным решением, Editor.js не интегрируется (ADR-0009).
2. ~~Migration tooling не начинался~~ — **отменено владельцем (2026-11-12)**: перенос данных kp-constructor-ff не требуется, §12 не разрабатывается (ADR-0010). `public_link_aliases`/`/kp/{slug}` остаются без источника данных.
3. Триггер иммутабельности issued — pgsql-only (тесты бегут на sqlite и покрывают application-уровень).
4. `catalog_item_id`/`project_id` — FK добавлены на этапе 4.
5. SMTP тестовый (Mailpit); продакшен-почта не настраивалась.
6. CI GitHub не прогонялся в этой сессии (workflow этапа 1 на месте).
7. В dev-БД остались синтетические данные приёмки (ООО «Тест Полимер», КП, логотип) и e2e-прогонов.

## Этап 4 — проекты и номенклатура (выполнен)

Сделано:

- **Projects** (`app/Modules/Projects`): projects (name, client_name, client_contact, created_by); миграция + FK `proposals.project_id` restrict; CRUD-экшены с audit (`project.*`); ProjectPolicy (viewer read-only через новые permissions `projects.view`/`projects.manage` в BaselineSeeder); страницы «Проекты» (поиск, пагинация, inline-редактирование) и «Проект» (клиентские данные, список КП, «Новое КП» с привязкой).
- **Catalog** (`app/Modules/Catalog`): плоские catalog_categories + catalog_items (price decimal(20,2), currency RUB check, active); FK restrict: категория с позициями и позиция с историей в КП не удаляются (понятные 409 на application-уровне вместо ошибки БД), вывод — active=false; Money-нормализация цен; CRUD + Policy (`catalog.view`/`catalog.manage`); страница «Номенклатура» (категории-бейджи, поиск, фильтры, inline-редактирование, включение/отключение).
- **Snapshot-связи** (план §7.3): `proposal_items.catalog_item_id` — теперь FK к catalog_items; lineage переживает сохранение черновика (исправлен обрыв в рандеву фронт↔backend: `catalog_item_id` добавлен в payload редактора и DTO); порт `CatalogItemLookupPort` + DTO `CatalogItemSnapshot` (CommercialProposals не импортирует Eloquent Catalog; реализация `CatalogItemLookup` в модуле Catalog).
- **Явное обновление из справочника**: `DraftCatalogDiffAction` (GET `proposals/{id}/catalog-diff`, JSON diff по name/unit/price связанных строк) и `RefreshDraftItemsFromCatalogAction` (POST `proposals/{id}/refresh-catalog` — обновляет только связанные строки draft, пересчитывает amounts/totals, бампит lock_version, audit `proposal.catalog-refreshed`); в редакторе кнопки «Из справочника» (picker: JSON-поиск активных позиций) и «Обновить из справочника» (панель diff → подтверждение → применение); селектор «Проект» в редакторе (`project_id` в SaveDraftAction, валидируется exists).
- **Приёмка WebBridge** (реальный браузер, dev-контур на pgsql): проект → КП из проекта (проект подтянут в селектор) → позиция из справочника → save (lineage в БД = 1) → цена в каталоге 1500→1800 (черновик не изменился) → diff показал расхождение → применение: строка 1800.00, итог серверный пересчитан.

Проверки (финал этапа): **Pest 172 passed (601 assertions)**, PHPStan 0 errors, Pint PASS (181 файлов), svelte-check 0 errors, `vp check` pass, production `vite build` успешен. Миграции применены на dev-PostgreSQL, BaselineSeeder дозирован (idempotent).

### Отклонения и замечания этапа 4

1. ~~Playwright e2e-тесты не закреплены~~ — **снято**: заведён Playwright Test (`@playwright/test` ^1.65, `playwright.config.ts`, `tests-e2e/`): auth (guest→login, viewer UI-hidden + direct POST 403) и критический путь «проект → КП → позиция из справочника → diff → refresh». Прогон: `npm run test:e2e` против dev-контура (3 passed). Зависимость записана в `docs/dependencies.md`.
2. Tailwind-токен `line` из плана §11.3 не был заведён в `@theme` — класс `border-line` (48 использований) не генерировался. Исправлено: `--color-line` в `app.css`; production build проверен (`.border-line` генерируется).
3. Cross-module связи: `Project::proposals()`/`Proposal::project()` и доменный VO `Money` используются модулем Catalog — прагматичное отклонение от правила §6.1 (FK-связи и единый Money VO); порт введён для каталога, для проектов связь только реляционная.
4. В dev-БД остались smoke-данные приёмки и e2e-прогонов (уникальные имена с меткой E2E, синтетика).

## Этап 5 — XML/YML-импорт (выполнен)

Сделано:

- **Модуль Imports** (`app/Modules/Imports`) по контракту плана §13.1: `import_jobs`/`import_files` (quarantine + sha256)/`import_rows` (staging: normalized payload, action add/change/skip/delete, row errors) + `property_dictionary` (json, см. ниже); жизненный цикл uploaded → validating → awaiting_confirmation → processing → terminal; `catalog_items` получили nullable `source`+`external_id` (unique), `properties` (json `[{name, value}]`), `image`, `source_url` — ручные позиции не затронуты.
- **Парсеры потоковые** (только XMLReader, эталон большого файла — 197M YML): `GuardedXml` — LIBXML_NONET, без подстановки entities, явный запрет `<!ENTITY` в прологе (XXE fail-fast), лимиты глубины (64) / узлов (5M) / текста (64K) / позиций job'а (500k) / характеристик у позиции (100); корректная работа с пустыми элементами (`<Значение/>`, `<param/>` — у XMLReader у empty-элемента нет отдельного END-события, прежний `elementValue()` уходил до EOF); внешний DOCTYPE (shops.dtd) допустим, т.к. entities не подставляются и сеть отключена.
- **Профили**: CommerceML 3.1 (русские теги, BOM, GUID-товары, ОКЕИ 796→шт, **характеристики** `<ЗначенияСвойств>` → `[{name, value}]` с резолвом имён по словарю классификатора `<Свойства>` и текстов вариантов значений, **картинка** — первый `<Картинка>`, цена по типу «Розничная цена», soft-delete → deactivate) и YML Bitrix (`vendor.model`, id строкой, RUR→RUB, **`<url>` → source_url, `<picture>` → image, все `<param>` (кроме «Артикул») → характеристики**, квирки: повторный `<name>`, `<count>`, name из vendor/model). Файлы одного job'а мержатся по external_id (чанки цикла обмена; прайс дополняет товар).
- **Словарь свойств на уровне job'а** (`PropertyDictionary`, `import_jobs.property_dictionary`): порядок файлов в job'е НЕ гарантирует классификатор раньше каталога (обнаружено: файлы в БД вернулись в обратном порядке), поэтому разбор двухпроходный: проход 1 — только определения (словарь), проход 2 — позиции; порядок файлов фиксирован `orderBy('id')`.
- **Картинки**: YML — внешний URL хранится как есть (ссылка); CommerceML — http(s) URL **скачивается в storage** (`ImportedImageFetcher`, SSRF-hardening: только http/https, запрет loopback/private/reserved IP включая DNS-резолв, без редиректов, таймаут 15 c, потолок 10 МБ) по детерминированному пути `imports/commerceml/<sha256 url>.<ext>`; fingerprint считается по нормализованному пути, поэтому preview совпадает с apply и повторы не дают ложных change; относительные пути 1С (import_files/…) хранятся как есть; сбой скачивания не роняет позицию. Отдача через `GET /catalog/items/image?path=…` (строгая валидация пути, авторизация).
- **Категории источника не импортируются** (решение владельца): в КП нужны картинка, название, характеристики и ссылка на источник; импортированные позиции — без категории (category_id NULL, дерево каталога ведётся вручную); staging-таблица `import_categories` удалена.
- **Preview/apply**: action вычисляется fingerprint'ом (единый формат у парсера и импортёра каталога — включая canonical json характеристик, image и source_url); apply батчами по 1000 в транзакциях через `CatalogImportPort` (реализация `CatalogItemImporter` в модуле Catalog, биндинг там же — cross-module Eloquent запрещён §6.1); повтор той же выгрузки = все skip, дублей нет. Постоянные ошибки разбора → job failed без retry (tries=3 только для transient).
- **Очередь/инфра**: database queue; сервис `worker` в compose.yaml (`--queue=imports,default`, dev-override добавил bind mount исходников); `DB_QUEUE_RETRY_AFTER` 90→1900 (timeout job'ов 1800 c); upload-лимиты PHP 512M/528M в Dockerfile runtime; один активный job на тот же sha256+профиль (409).
- **HTTP/UI**: permission `imports.run` (manager/admin; viewer — 403 даже на чтение); страницы «Импорты» (upload до 5 файлов) и детали job'а (статусы, счётчики, файлы, preview-таблица с фильтром по action и «с ошибками», миниатюры картинок, число свойств, ссылка «источник», polling 3 c, подтверждение apply, отмена, CSV-отчёт); страница каталога показывает картинку, характеристики и ссылку на источник; пункт сайдбара; DTO `shared/api/imports.ts`.
- **Synthetic-фикстуры** (`tests/Fixtures/imports/`, §14.4): CommerceML classifier (Свойства+варианты)/catalog (ЗначенияСвойств, http и относительная Картинка)/prices, YML с DOCTYPE и квирками, XXE, deep, malformed, oversized-text; нагрузочная проверка — 20k offers ≈5M разбираются с пиковым приростом памяти <64M.
- **Тесты**: Pest — 14 unit (парсеры, словарь свойств, лимиты, BOM, memory budget) + 14 feature (полный pipeline CommerceML/YML по sync-очереди, скачивание картинки в storage, SSRF-блок, отдача картинок безопасными путями, нормализация image, идемпотентность, change/delete, 409, failed, cancel, CSV, фильтры, права); Playwright e2e «upload → preview → apply → rerun» (`tests-e2e/imports.spec.ts`).

Проверки (финал этапа, после решений владельца): **Pest 240 passed (897 assertions)**, PHPStan 0 errors, Pint PASS, svelte-check 0 errors/0 warnings, `vp check` pass, production `vite build` успешен. Миграции применены на dev-PostgreSQL (`migrate:fresh --seed`), worker поднят, e2e прогон против dev-контура.

### Решения владельца (подтверждены 2026-11-12, реализованы)

1. **Категории**: не сохраняем (дерево каталога — ручное).
2. **Картинки**: хранить ссылкой; из 1С — скачивать в storage (реализовано со SSRF-hardening).
3. **Остатки**: не нужны (в КП выбирают нужные позиции).
4. **Свойства**: json `{название, значение}` на товар (реализовано: `catalog_items.properties`).
5. **Цена**: «Розничная цена» (CommerceML) / `<price>` (YML) — как и планировалось.
6. **DOCTYPE**: разрешён при заблокированных entities/сети.

### Отклонения и находки

1. Файлы job'а в БД вернулись в обратном порядке относительно загрузки — двухпроходный разбор (словарь → позиции) и `orderBy('id')` устранили зависимость от порядка.
2. Найден и исправлен баг `GuardedXml::elementValue()` с пустыми элементами (уход до EOF) — проявился бы на любой реальной выгрузке с `<Значение/>` / пустым `<param/>`.
3. Относительные пути картинок 1С (`import_files/…`) хранятся как есть: в upload-flow скачать неоткуда (нет базового URL 1С); http(s) URL докачиваются.

## Этап 7 — модуль статистики (выполнен; privacy-решения закрыты ADR-0011)

Сделано:

- **Privacy-базовая линия (ADR-0011)**: только дневные агрегаты, никакого PII — колонок IP/UA/deviceId нет структурно; unique visitors = вращающийся ежедневный salted HMAC (`дата|КП|ip|ua`), без cookie; список просмотров не реализуется (дефолт плана §13.5); retention: raw buffer 3 дня, агрегаты 730 дней; доступ administrator/manager (`statistics.view`), viewer — нет.
- **Модуль** (`app/Modules/Statistics`): миграция `statistics_*` (raw visits, daily_proposals, daily_uniques — дедуп-сет, daily_dimensions — device_type/os, meta — свежесть); доменные классификаторы UA без внешних зависимостей (`BotClassifier`, `DeviceClassifier`, `OsClassifier`, enum `DimensionType`); `RecordProposalVisitAction` — синхронная запись в одной транзакции (upsert агрегатов, insertOrIgnore дедупа, разбивки, meta); `PruneStatisticsAction` + `statistics:prune` (daily по расписанию); `StatisticsController` — чтение ТОЛЬКО из агрегатов (totals, time series с zero-fill, breakdowns SUM-группировкой, пер-КП таблица top-50, фильтры period 7/30/90 и `?proposal_id=`, freshness).
- **Интеграция**: трекинг в `PublicProposalController` при успешном показе issued (token и slug), rescue+report — сбой статистики не ломает `/kp/{token}`; выключатель `statistics.enabled`; повторный показ логотипа не трекается.
- **Фронт**: страница «Статистика» (`pages/statistics/StatisticsPage`): карточки totals, CSS bar-chart просмотров/уников по дням, разбивки устройства/ОС с долями, таблица КП со ссылками в редактор, фильтры, индикатор свежести; пункт сайдбара по permission; DTO `shared/api/statistics.ts`.
- **Тесты**: Pest 40 новых (классификаторы, агрегация/дедуп/боты/границы дней, трекинг только issued и только валидный token, disabled-конфиг, отсутствие PII-колонок, дашборд — auth/viewer 403/totals/фильтры/fallback периода, prune retention); Playwright e2e «выпуск → 2 просмотра → дашборд» (подмена HeadlessChrome-UA, т.к. headless-браузеры честно классифицируются как боты).

Проверки (финал этапа): **Pest 212 passed (739 assertions)**, PHPStan 0 errors, Pint PASS (203 файла), svelte-check 0 errors, `vp check` pass (76 файлов), production `vite build` успешен. Миграции и BaselineSeeder применены на dev-PostgreSQL. E2E: 4 passed.

### Отклонения и замечания этапа 7

1. **Найден и исправлен pre-existing баг**: кнопка «Новое КП» в реестре (`proposals-index`) была `<button href=…>` (Button без asChild — href игнорировался, навигация не работала). Исправлено на `Button asChild` + `<a>`. E2e этапа 4 его не покрывал (создание шло из карточки проекта).
2. Throttle на трекинг не вводился (боты учитываются отдельным счётчиком, raw сгорает по TTL) — отдельное решение при реальной нагрузке (ADR-0011).
3. Сквозные (междусуточные) uniques недоступны — осознанная цена отказа от persistent id; разбивки device/OS считаются по visits (не по уникам).
4. В dev-БД остались smoke-данные прогонов e2e (синтетика с меткой E2E).
5. Перенос legacy `kp_visits` — только по отдельному запросу и только агрегатами (12.2), не делался.

## Реструктуризация модулей и замена UA-классификаторов (2026-11-13)

Выполнен план `docs/module-restructure-plan.md` (вариант В, ADR-0012):

- **Структура модулей**: `app/Modules/*` переведены на плоскую раскладку в стиле skeleton'а Laravel-app — `Providers/`, `Models/`, `Actions/`, `Controllers/`, `Requests/`, `Policies/`, `Contracts/`, `Data/`, `Support/`, `Adapters/`; `Domain/{Enums,ValueObjects,Services,Exceptions}` остался только в CommercialProposals, Imports, Statistics (чистый PHP без Laravel). Слои `Application`/`Authorization`/`Infrastructure` упразднены. ADR-0004 приведён в соответствие.
- **`DocumentNumberGenerator`** переведён с сырых `DB::table()` на новую Eloquent-модель `CommercialProposals/Models/DocumentCounter` (raw остался только `pg_advisory_xact_lock`). Поведение нумерации не менялось.
- **UA-классификаторы заменены на matomo/device-detector** (addendum ADR-0011): `BotClassifier`/`DeviceClassifier`/`OsClassifier` удалены, единая точка входа — `Statistics/Support/UaProfileResolver` (нормализация в прежние coarse-наборы isBot/device_type/os; семантика «пустой UA = бот» и сигнатуры HTTP-клиентов сохранены явно). Domain Statistics схлопнулся до `Domain/Enums/DimensionType`; `StatisticsArea` → `Support/`. Датасет и ожидаемые значения тестов не изменились (`UaProfileResolverTest`).
- Проверки: **Pest 240 passed**, PHPStan 0 errors, Pint PASS. Новая прямая зависимость записана в `docs/dependencies.md` (matomo/device-detector ^6.5, LGPL-3.0).

## UX-доработки: этап 1 — реестр КП: поиск по товару и номеру, сортировка (2026-11-14)

Выполнен этап 1 плана `docs/ux-improvements-plan.md`:

- **Backend** (`ProposalsController::index`): query-фильтры `search_product` (позиции ВСЕХ версий через whereExists `proposal_versions`→`proposal_items`) и `search_number` (подстрока номера); серверная сортировка `sort`/`sort_dir` с whitelist `number|title|status|total|updated_at` (title/total — через leftJoin main-ветки → `current_version_id` → версия, join 1:1, `select('proposals.*')` против перекрытия колонок); невалидные значения → дефолт `updated_at desc`; детерминированный тай-брейк по `proposals.id`; фильтры зеркалируются в props `filters`.
- **Frontend** (`ProposalsIndexPage.svelte`): панель фильтров «Поиск по товару» + «Номер КП» + статус через `shared/ui/select` (datalist убран; пустое значение статуса представлено опцией «Все статусы»); кликабельные заголовки Номер/Название/Статус/Сумма/Обновлено с индикатором направления и `aria-sort`, запросы через `router.get` с query-string (сброс пагинации, preserveScroll); новая колонка «Обновлено»; раздельный пустой стейт («Ничего не найдено» при активных фильтрах); в UI-кит добавлена обёртка `shared/ui/select/SelectValue.svelte` (bits-ui v2 `Select.Value` с `placeholder`, в kit была только заготовка под неё в CSS Trigger).
- **DTO**: `shared/api/proposals.ts` — `ProposalSortField`, `SortDirection`, `ProposalIndexFilters`.
- **Тесты**: `tests/Feature/CommercialProposals/ProposalIndexSearchTest.php` — 11 тестов (номер-подстрока; товар по draft и issued версиям + негатив; сортировка каждого поля asc/desc; fallback на дефолт при невалидных sort/sort_dir; комбинация фильтр+сорт; фильтры в ссылках пагинации; зеркалирование фильтров в props).
- Проверки (финал этапа): **Pest 280 passed (1211 assertions)**, PHPStan 0 errors, Pint PASS, svelte-check 0 errors (2 пре-существующих warning в `FileDrop.svelte`), `vp check` pass, production `vite build` успешен.

### Отклонения и замечания этапа 1

1. Валидация `$request->validate()` на query-параметрах: при отсутствующих ключах `validated()` не содержит их — fallback через `?? null` (зафиксировано в коде контроллера).
2. Регистр поиска — «как в БД»: sqlite LIKE не переводит кириллицу (тот же инвариант, что у поиска в каталоге); e2e поиск латиницей или совпадением регистра.
3. Сортировка по `title`/`total` идёт через join на каждый запрос — при большом объёме реестра оценить производительность (риск №4 плана); денормализация не понадобилась.

## UX-доработки: этап 2 — предпросмотр КП в редакторе (2026-11-14)

Выполнен этап 2 плана `docs/ux-improvements-plan.md`:

- **Причина репорта** «предпросмотр так и не появился»: кнопка «Просмотр» была в шапке рядом с бейджем статуса и пропускалась взглядом. Backend был готов (маршрут `proposals.preview`, `preview_url` с `?branch=` в пейлоаде редактора) — доработка чисто UX.
- **Frontend** (`ProposalEditPage.svelte`, доработано по замечанию владельца 2026-11-14): встроенная панель предпросмотра `PreviewPanel.svelte` прямо в странице редактора — правая колонка на `xl` (sticky, высота viewport): заголовок «Превью КП» + сумма + кнопка открытия в новой вкладке, тело — iframe на авторизованный маршрут `proposals.preview` (рендерит СОХРАНЁННОЕ состояние: draft ?? текущая версия), внизу — «Открыть КП» (новая вкладка). После сохранения iframe перезагружается: сервер бампает `lock_version`, фронт ловит и меняет cache-busting query `v` в src iframe. Панель скрыта при создании КП (preview_url ещё нет). Кнопка «Открыть КП» (в новой вкладке) также оставлена в панелях действий — верхняя из шапки удалена в пользу панели.
- **Баг по ходу приёмки**: `preview_url` уже содержит query (`?branch=main`) — строковая конкатенация `?v=` давала второй «?», branch ломался → 404 в iframe. Исправлено сборкой через `URL`/`searchParams` (SSR-безопасно: dummy-base).
- **Feature-тесты** (`ProposalHttpTest.php`, +3 теста): `Cache-Control` содержит `no-store` (фреймворк дописывает `private` к сессионному ответу — проверка через `str_contains`, строгое равенство не проходит); preview при отсутствии черновика показывает текущую версию ветки; `?branch=` резолвится по имени (в т.ч. форк-ветка), несуществующая ветка → 404. Пейлоад: `preview_url` всегда привязан к активной ветке — проверено существующими тестами.
- **E2E** (`tests-e2e/proposals-preview.spec.ts`, новый): логин → создание черновика → сохранение → клик «Открыть КП» → новая вкладка с URL `/proposals/{id}/preview` и `h1` = названию документа. Нюанс: toast «Черновик сохранён» резолвится в 2 элемента — ассерт через `.first()`.
- **Приёмка в браузере** (WebBridge): панель рендерится с документом, sticky при скролле, после сохранения iframe перезагружается и показывает новое название — соответствует макету владельца.
- **Адаптив по замечанию владельца (2026-11-14, второй заход)**: на экранах до `xl` встроенная панель уходила под форму целиком — заменено на модальное окно. Общее тело вынесено в `PreviewFrame.svelte` (шапка с суммой + iframe + «Открыть КП»); `PreviewPanel.svelte` — только `xl:` (sticky-колонка, ниже скрыта), новый `PreviewModal.svelte` (`shared/ui/dialog`, `max-w-4xl`, `max-h-[90vh]`). В `ProposalEditPage` рядом с «Открыть КП» добавлена кнопка «Превью КП» (`xl:hidden`, `data-test="proposal-preview-modal-open"`), открывающая модалку без ухода со страницы. Принятые правки по ходу: `DialogContent` не принимает `data-test` (атрибут на внутренний div), `DialogTitle` не принимает `class` (обёртка `sr-only`). Визуально принято: 1100px — панели нет, модалка рендерит документ; 1440px — панель как раньше, кнопки модалки скрыты.
- Проверки (финал этапа): **Pest 283 passed (1219 assertions)**, PHPStan 0 errors, Pint PASS (252 файла), svelte-check 0 errors (2 пре-существующих warning в `FileDrop.svelte`), `vp check` pass (34 файла форматирования, 91 файл линт), e2e-спек зелёный (1 passed); после переделки панели — svelte-check/`vp check` повторно зелёные; после адаптива — svelte-check 0 errors, `vp check` pass (94 файла линт), e2e `proposals-preview` 1 passed (PHP не затронут).

## UX-доработки: этап 3 — справочные позиции КП: lock полей + превью изображений (2026-11-14)

Выполнен этап 3 плана `docs/ux-improvements-plan.md`:

- **Миграция** `2026_11_14_120000_add_image_to_proposal_items`: nullable `image` (снапшот пути картинки справочника). Только `add` — rebuild таблицы не вызывается, индексы не тронуты (raw partial-индексов у `proposal_items` нет). Применена и на dev-PostgreSQL.
- **Backend**: `CatalogItemSnapshot` + `?string $image`; `CatalogItemLookup` отдаёт `image`; `ItemRowsBuilder` кладёт `image` в snapshot-строку ТОЛЬКО из справочника (клиентское значение игнорируется — серверный источник истины); пейлоад редактора `draft.items` отдаёт `image`; `CatalogItemsController::search` отдаёт `image`; `DraftCatalogDiffAction`/`RefreshDraftItemsFromCatalogAction` учитывают image (diff-строка, `changed`, обновление snapshot-строк и синхронизация payload-секций — иначе редактор потерял бы превью после reload); `IssueProposalAction::contentHash` включает `image` (замена картинки = изменение контента, повторный выпуск без изменений не блокируется ошибочно).
- **Frontend**: `ItemsBlock.svelte` — у строк с `catalog_item_id` инпуты name/unit заблокированы (`disabled`) с тултипом «Название и единица берутся из справочника»; колонка-превью (thumb 36px, авторизованный маршрут `catalog/items/image?path=`, паттерн `CatalogPage`); `pickItems`/`addItem`/`parseSection` прокидывают `image`; DTO `CatalogItemOption.image`, `ProposalItemInput.image?`, `CatalogDiffEntry.image`; в таблице diff добавлена строка «Картинка».
- **Тесты** (`CatalogSnapshotTest.php`, +4): снапшот image в `proposal_items` + в пейлоаде редактора (Inertia-prop); search отдаёт image; diff показывает смену картинки и refresh обновляет snapshot-строку И payload-секцию; issued-снапшот не меняется при смене картинки в справочнике.
- Проверки (финал этапа): **Pest 287 passed (1237 assertions)**, PHPStan 0 errors, Pint PASS (253 файла), svelte-check 0 errors (2 пре-существующих warning в `FileDrop.svelte`), `vp check` pass. Миграция применена на dev-PostgreSQL.

### Отклонения и замечания этапа 3

1. Unit-тест `CatalogItemSnapshot` из плана не писался: конструктор покрыт feature-тестами цепочки (lookup → builder → save → payload), отдельный тест на присвоение поля не даёт регрессии.
2. Картинки в публичном документе (`/kp/{token}`) НЕ показываются — открытый вопрос по плану: требует публичного/прокси-роута картинок с токеном и расширения рендера. Решение — за владельцем (оценка: маршрут с проверкой токена + img в `document.blade.php` + вопросы печати).
3. E2E на превью не писался: в synthetic-seeds нет позиций с картинками; сценарий требовал бы загрузку файла через форму каталога. Покрыто feature-тестами; e2e имеет смысл добавить вместе с решением по публичному документу.
4. Файлы картинок каталога content-addressed (sha256) — снапшот пути в issued-версии безопасен даже при удалении картинки из позиции (файл остаётся на диске).

## UX-доработки: этап 4 — номенклатура: фильтр категорий → мультиселект (2026-11-14)

Выполнен этап 4 плана `docs/ux-improvements-plan.md`:

- **Backend** (`CatalogItemsController::index`): вместо одиночного `category_id` — `category_ids[]` (массив int, валидация `array` + `*.integer` + `exists:catalog_categories,id`; старый `category_id` игнорируется); фильтр `whereIn`; `filters.category_ids` массивом в props; пагинация `withQueryString` сохраняет массив.
- **UI-кит**: новый `shared/ui/multi-select/MultiSelect.svelte` — Svelte 5 runes, без новых зависимостей: `bind:values`, опции `{value, label}`, чипы с крестиками, Backspace удаляет последний, поиск по подстроке, клавиатура (стрелки/Enter/Escape), aria-combobox/listbox. Дропдаун закрывается при визите Inertia (пересоздание страницы) — в этом случае чипы восстанавливаются из серверных `filters`.
- **Frontend** (`CatalogPage.svelte`): бейджи-категории удалены; в панель фильтров (рядом с поиском) добавлен мультиселект категорий (`data-test="filter-categories"`), выбор сразу уходит в query-string через `router.get` (preserveScroll, синхронизация локального состояния с серверными фильтрами через `$effect`); скрытые `category_ids[]` в GET-форме поиска сохраняют выбранные категории при сабмите «Найти».
- **Тесты**: `tests/Feature/Catalog/CatalogCategoryFilterTest.php` — 5 тестов (одна категория, несколько, пустой массив = без фильтра, невалидный id → ошибки валидации, сочетание с search); существующий `CatalogHttpTest` переведён на `category_ids`.
- **E2E**: новый `tests-e2e/catalog-categories-filter.spec.ts` (создание 2 категорий и позиций, фильтр по одной → по двум, снятие чипа; URL содержит `category_ids[i]`); в `projects-catalog.spec.ts` заменена проверка бейджа-категории (удалён) на наличие option в селекте позиции. Найдены по ходу гонки: Inertia отменяет ещё летящий POST при следующем визите (лечится ожиданием тоста «Позиция создана.») и чтение устаревших серверных фильтров до применения ответа (лечится ожиданием по URL, т.к. `toHaveValue` на том же DOM-элементе вакуусен). В dev-БД накопились позиции прошлых e2e-прогонов — новые позиции могут уходить за пагинацию, поэтому создание в спеке проверяется через поиск.
- Проверки (финал этапа): **Pest 292 passed (1287 assertions)**, PHPStan 0 errors, Pint PASS (254 файла), svelte-check 0 errors (2 пре-существующих warning в `FileDrop.svelte`), `vp check` pass; e2e: `catalog-categories-filter` 1 passed, `projects-catalog` 1 passed. Приёмка в браузере: чипы двух категорий с крестиками, «Поиск категории», URL `?category_ids[0]=52&category_ids[1]=53`, таблица отфильтрована — соответствует макету владельца.

### Отклонения и замечания этапа 4

1. Inertia пересоздаёт page-компонент на каждом визите без `preserveState` (`App.svelte`: `key = preserveState ? key : Date.now()`) — локальное состояние страниц (в т.ч. открытый дропдаун мультиселекта и формы каталога) сбрасывается; состояние фильтров держится в URL/пропсах, а не в `$state`.
2. Валидация `category_ids` на GET: невалидный id — редирект назад с ошибками сессии (не 422), поведение зафиксировано тестом `assertSessionHasErrors`.
3. Сериализация массива в query-string — `category_ids[0]=..&category_ids[1]=..` (Inertia), Laravel парсит как массив; `withQueryString` пагинации сохраняет.

## UX-доработки: этап 5 — формы в модалках + поиск/сортировка в реестрах (2026-11-15)

Выполнен этап 5 плана `docs/ux-improvements-plan.md`:

- **UI-кит**: `shared/ui/form-dialog/FormDialog.svelte` — единый паттерн «форма в модалке» (Dialog + Wayfinder `*.form()` + футер Submit/Отмена, ошибки/processing в children-сниппет, поля — named-инпуты; успех закрывает окно); `shared/ui/sortable-th/SortableTh.svelte` — кликабельный заголовок таблицы для серверной whitelist-сортировки (`data-test="sort-<field>"`, aria-sort). `DialogContent` научился закрываться по Escape (безопасно: confirm-диалог резолвит Promise в `false`) и ограничивать высоту (`max-h-[90vh] overflow-y-auto` — длинное содержимое не уходит за viewport, fixed-диалог страницей не проскроллить).
- **Backend (сортировки, whitelist-паттерн этапа 1)**: `CatalogItemsController::index` — `sort`=`name|price|category` (дефолт name asc; цена — лексикографически по каноническому decimal с фиксированным scale); `ProjectsController::index` — `name|client|updated_at` (дефолт updated_at desc, как раньше); `ProposalTemplatesController::index` — серверный `search` (по name/default_title) + `sort`=`name|default_title`. `filters` в props отдают sort/sort_dir.
- **Каталог**: создание позиции и редактирование (включая картинку, замену/удаление, активность) — в `FormDialog`-модалках вместо inline-строк; управление категориями (добавление/переименование/удаление) — отдельный диалог `CategoriesDialog` (переименования раньше в UI не было; мутации с `preserveState` — диалог остаётся открытым); в таблице — сортировка по названию/категории/цене. Чекбокс активности — паттерн «скрытый инпут 0 + чекбокс 1» (в update-экшене `active` дефолтится в true при отсутствии ключа).
- **Проекты**: создание/редактирование — в модалках; колонка «Обновлён» + сортировка название/клиент/дата; ссылка на проект — через Wayfinder `show.url()`.
- **Шаблоны**: создание И редактирование (новое — раньше только toggle/delete) — в модалках; серверный поиск по названию/заголовку; сортировка по названию/заголовку.
- **Пользователи**: без изменений — формы уже были в модалках (собственного паттерна), перенос на FormDialog признан нецелесообразным (план: «если inline»).
- **Тесты**: feature — сортировки каталога/проектов/шаблонов + поиск шаблонов (`CatalogHttpTest`, `ProjectHttpTest`, новый `TemplateListTest`; неизвестное поле сортировки откатывается на дефолт, направление сохраняется). e2e — спеки `projects-catalog` и `catalog-categories-filter` переведены на модалки (открытие по `create-item-open`/`manage-categories`/`create-project-open`, submit — `create-item`/`create-category`/`create-project`), добавлена проверка сортировки по цене (URL `sort=price&sort_dir=asc|desc`); `statistics.spec` переведён с одноразового alert на постоянную ссылку (`branch-public-url` в VersionsPanel, `data-test` добавлен) — спека была сломана ещё с реворка постоянных ссылек (1ac1f12), до этапа 5; `playwright.config.ts` — таймаут теста 120с (см. замечание 2).
- Проверки (финал этапа): **Pest 295 passed (1439 assertions)**, PHPStan 0 errors, Pint PASS, svelte-check 0 errors (2 пре-существующих warning в `FileDrop.svelte`), `vp check` pass; e2e все 7 спек passed; визуальная приёмка скриншотами (каталог с кнопками/сортировкой/мультиселектом, модалки позиции/категорий/проектов/шаблонов — соответствуют паттерну).

### Отклонения и замечания этапа 5

1. **Три реальных бага найдено через e2e (все исправлены):**
   - `DialogContent` не ограничивал высоту: диалог с длинным списком (34 категории в dev-БД) уходил за viewport, верхние контролы становились некликабельны (fixed-диалог страницей не проскроллить). Исправлено в базовом компоненте: `max-h-[90vh] overflow-y-auto`.
   - `{@render fn(...)}` с ЛОКАЛЬНОЙ функцией в Svelte 5 компилируется по конвенции вызова сниппетов `(anchor, argsGetter)` — функция получала DOM-узел, leaf-сниппет падал с «Cannot read properties of undefined», монтирование диалога молча обрывалось. Правильно — рендерить проп-сниппет напрямую (`{@render fields?.({...})}`); в FormDialog проп переименован `children` → `fields` (декларация `snippet children` для Form перекрывала проп).
   - `Form` из @inertiajs/svelte в отдельных проходах рендера вызывает children-сниппет без аргументов → деструктуризация `{ errors, processing }` падает. Все snippet-колбэки Form переведены на защищённый паттерн `{#snippet children(slotProps)}{@const {...} = slotProps ?? {}}` (в т.ч. AdminUsersPage — его диалоги были сломаны тем же образом, просто не покрыты e2e).
2. **Throttle Fortify ломал прогон набора**: 7 спек × логин manager'ом против лимита 5/мин на IP+email → последние спеки падали на логине. Исправлено через `globalSetup` + `storageState` (одна сессия менеджера на прогон; `tests-e2e/.auth/` в gitignore; auth.spec сбрасывает storageState — ему нужен анонимный старт). Симптом внешне похож на «засыпание VM» — проверять throttle в первую очередь.
3. Таймауты e2e подняты (глобально 120с, тяжёлые спеки 180с): холодный каскад трансформаций vite на Windows bind-mount и re-optimization churn после рестарта контейнера (npm ci стирает `.vite/deps` в анонимном volume, хеш бандла меняется посреди загрузки) съедают десятки секунд; после рестарта vite контур стоит прогреть (открыть основные страницы под логином) до прогона спек. Вне конфига Playwright `testIdAttribute` — `data-testid`, а проект использует `data-test`: ad-hoc скрипты должны использовать `page.locator('[data-test="..."]')`.
4. E2E-набор (все 7 спек: auth, catalog-categories-filter, imports, projects-catalog, proposals-preview, statistics) зелёный.

## UX-доработки: этап 6 — модуль дизайна публичного КП (2026-11-15)

Выполнен этап 6 плана `docs/ux-improvements-plan.md` (последний этап UX-плана):

- **Миграция** `2026_11_15_100000_add_design_to_proposal_versions`: nullable jsonb `design` (null = тема по умолчанию, обратная совместимость). Только `add` — rebuild не вызывается, raw partial-индексы не тронуты. Применена и на dev-PostgreSQL (e2e поймал отсутствие колонки до применения).
- **Формат**: `{"colors": {header_bg|footer_bg|body_bg|text|heading: #RRGGBB|null}, "font": system|onest|serif, "background_image": {path, mode: cover|repeat|center}, "logo_align": left|center|right}`. Единая точка валидации/каноникализации — чистый PHP VO `Domain/ValueObjects/DesignSettings.php`: `tryFrom(mixed): ?self` (любое невалидное значение → null целиком, защита от CSS-инъекций; hex каноникализируется в upper), `isValidBackgroundPath()` (два допустимых префикса: `proposal-design/<basename>` и снапшот `proposals/{id}/v{n}/background.<ext>`), `toCssVariables()` (`--doc-*` с дефисами), `fontStack()`, `toArray()`.
- **Backend**: `SaveDraftAction` — ключ `design` валидируется (путь фона иначе 422) и каноникализируется через VO, ключа нет — колонка не трогается; `SaveProposalDraftRequest` — hex-regex + enum-правила; `IssueProposalAction` — снапшот design с КОПИРОВАНИЕМ файла фона в `proposals/{id}/v{n}/background.<ext>` (паттерн логотипов; утраченный исходник → path=null), `contentHash` включает design (смена оформления = изменение контента для гарда «нет изменений»); `CreateNewDraftFromIssuedAction` — новый черновик наследует design; `UploadDesignBackgroundAction`/`DeleteDesignBackgroundAction` — транзакция + lock, VO-мерж (сохраняет режим), старый файл удаляется `DB::afterCommit`, ответ JSON `{"design": …}`; `RasterImageProcessor::process()` обобщён: опциональный `$minDimension` (null — без порога, мелкий паттерн фона допустим) и `$field` (ключ ошибок logo/background). Контроллеры: `POST/DELETE proposals/{proposal}/design/background` (throttle `branding.upload`), `GET proposals/{proposal}/preview/design-image` (авторизованный, `private, max-age=300`), публичный `GET kp/{token}/design-image` (token-scoped, `max-age=86400`); пейлоад редактора: `draft.design` + `design_image_url`.
- **Рендер** (`resources/views/proposals/document.blade.php`): `:root` получает `--doc-*` переменные с фолбэками на текущую тему (`--surface`/`--ink`, шрифт Onest-стек); body — `background-color`/`color`/`font-family` через переменные; фон-картинка инлайн на `<body>` по mode (cover/repeat/center), URL — `kp.design-image` (публичный) или `proposals.preview.design-image` (внутренний превью); шапка/подвал — `background` + отступы при заданном цвете; `logo_align` — CSS-классы (`logo-align-left/right/center`: row-reverse / колонка по центру); `h1–h3` — `--doc-heading`; `@font-face` Onest (cyrillic `onest-4.woff2` + latin `onest-5.woff2` через `Vite::asset`) эмитится только при `font === 'onest'` — раньше семейство объявлялось, но файл не подгружался и молча падало на system-ui. Три blade-подводных камня закрыты тестами: директива вплотную к тегу (`<body@if…` — `@if` не компилируется, а `@endif` даёт лишний endif), `{{ }}` в инлайн-атрибуте стиля экранирует кавычки и ломает CSS (нужен `{!! !!}` на собранной строке из валидированных значений).
- **Frontend**: `shared/api` — DTO `ProposalDesign` + `defaultProposalDesign()`/`parseProposalDesign()` (защитный разбор); новая сворачиваемая карточка `pages/proposal-edit/DesignPanel.svelte` (5 цветов = color-picker + hex-инпут + сброс в null, селект шрифта, сегмент выравнивания логотипа, загрузка/замена/удаление фона со скрытым file input, селект режима отображения, превью с кэш-бастом `?m=<path>`); размещена под «Примечанием»; state `design` включён в `buildPayload()`. **Загрузка фона — fetch + JSON, НЕ Inertia-визит**: redirect обратно перечитал бы пропсы и сбрасывал несохранённую форму редактора (поймано e2e); ответ мержится только в `background_image`, чтобы не затирать несохранённые цвета/шрифт панели.
- **Тесты**: feature `DesignSettingsTest.php` (16): сохранение+каноникализация, 422 на плохом hex/enum/пути (включая traversal), колонка не трогается без ключа, снапшот+копия файла при выпуске, утраченный исходник → path null, рендер CSS-переменных/класса/URL фона/`@font-face`, дефолтная тема без design, отдача фона по токену (200/404) и preview-роуту, design в contentHash-гарде, JSON upload/remove. Unit VO `DesignSettingsTest.php` (7): defaults, hex/enum/traversal, CSS-переменные, round-trip. E2E `proposals-design.spec.ts`: цвета+шрифт+лого+загрузка 1×1 PNG → сохранить → выпустить → публичный URL → ассерты на `--doc-header-bg`, цвет заголовка, серифный стек, класс шапки, `background-image`.
- Проверки (финал этапа): **Pest 334 passed (1543 assertions)**, PHPStan 0 errors, Pint PASS, svelte-check 0 errors (2 пре-существующих warning в `FileDrop.svelte`), `vp check` pass; e2e: все 8 спек pass (`auth.spec` упала один раз на холодном каскаде vite — белая страница, на прогретом контуре стабильно зелёная; флейк окружения, не кода). Визуальная приёмка скриншотами: панель оформления (пикеры, hex, сброс, сегмент логотипа) и публичный документ с красной шапкой, центральной шапкой, тёмными заголовками, серифным шрифтом и фоном-cover — оформление применяется полностью.

### Отклонения и замечания этапа 6

1. **Панель загрузки файлов внутри большой формы — через fetch+JSON, а не Inertia**: любой `back()`-визит пересоздаёт page-компонент и `$effect` редактора перечитывает draft-пропсы, затирая несохранённые поля (поймано e2e: титул и цвета терялись при загрузке фона). Ответ подмешивается точечно (только `background_image`).
2. **Проверка размера фона**: нижнего порога нет (мелкий паттерн для замощения допустим), верхний — общий (2048px / 4Mpx / 2 МБ); `RasterImageProcessor` получил параметры вместо хардкода логотипа.
3. Фон заливается на белый (общее поведение `RasterImageProcessor`): PNG с alpha-каналом получит белый подложку — для фона может быть нежелательно, ограничение зафиксировано (общий процессор; менять — отдельным решением).
4. Соседний баг (не этапа 6, не чинился): `CreateNewDraftFromIssuedAction` не переносит колонку `image` позиций (добавлена в этапе 3) — картинки позиций теряются при создании новой версии из выпущенной.
5. Открытый вопрос этапа 3 остаётся: картинки позиций в публичном `/kp/{token}` не показываются (нет публичного роута картинок каталога).

## Следующие шаги

1. UX-план `docs/ux-improvements-plan.md` выполнен целиком (этапы 1–6, 2026-11-14…15). Открытый вопрос этапа 3: картинки позиций в публичном документе — ждёт решения владельца; соседний баг: `CreateNewDraftFromIssuedAction` не переносит `image` позиций.
2. §6 (Bitrix24/1С) — только после test portal и примеров выгрузок; приём 1С идёт через готовый Imports pipeline (upload до 5 файлов за job уже поддерживает чанки цикла обмена).
3. Этап 8 — по мере подтверждённой потребности и ADR.
