# CP Builder

White-label конструктор коммерческих предложений: от черновика и каталога товаров до брендированного публичного документа и статистики просмотров.

![Редактор коммерческого предложения с предпросмотром](.github/images/proposal-editor.png)

## Возможности

- Редактор КП, версии и ветки, публичные ссылки, предпросмотр и печать A4.
- Проекты, шаблоны, номенклатура и перенос позиций в документ с серверным расчётом сумм.
- Потоковый импорт CommerceML 3.1 и YML с предпросмотром изменений.
- Брендинг организации, роли пользователей, аудит действий и статистика просмотров.
- Неизменяемость выпущенных версий и безопасный рендер публичного документа.

## Стек

- **Backend:** Laravel 13, PHP 8.5, PostgreSQL 18.
- **Frontend:** Inertia 3, Svelte 5 (не Vue), TypeScript 6, Vite Plus, Tailwind CSS 4.
- **Инфраструктура:** Docker Compose, Caddy, Mailpit для локальной почты.

## Быстрый старт

Нужен только Docker с Compose v2; PHP и Node.js на host-машине не требуются.

```bash
cp .env.example .env
# В .env обязательно задайте DB_PASSWORD.
docker compose run --rm --no-deps web php artisan key:generate
docker compose up --build
```

При первом запуске автоматически выполняются миграции и создаются демо-пользователи.

- Приложение: http://localhost
- Вход менеджером: `manager@example.test` / `password123`
- Локальная почта Mailpit: http://localhost:8025

## Проверки

```bash
docker compose exec vite npx vp check
docker compose exec vite npm run types:check
```

Backend-тесты Pest, Pint и PHPStan, frontend-проверки и PostgreSQL-миграции запускаются в GitHub Actions. Прямые зависимости перечислены в [docs/dependencies.md](docs/dependencies.md).
