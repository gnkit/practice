# Practice Management System

Университетская система сопровождения практик: приказы, назначения, дневники, недели, проверка, оценки и отчёты.

## Stack

- Laravel 13 API (`src/`)
- PHP 8.5
- MySQL 8.4 LTS
- React 19 + TypeScript + Vite + shadcn/ui (`frontend/`)
- Sanctum SPA cookie auth
- Pest, Vitest/RTL, Playwright
- Docker Compose

## Quick start

```bash
cp .env.example .env
cp src/.env.example src/.env
docker compose build
docker compose up -d

docker compose exec php composer install
docker compose exec php php artisan key:generate
docker compose exec php php artisan migrate --seed
```

Frontend (local dev):

```bash
cd frontend
npm ci
npm run dev
```

App:

- SPA: http://localhost:8000
- API health: http://localhost:8000/api/v1/health
- Mailpit: http://localhost:8025
- phpMyAdmin (tools profile): http://localhost:8081

```bash
docker compose --profile tools up -d phpmyadmin
```

## Quality gates

```bash
cd src
composer test
./vendor/bin/phpstan analyse
./vendor/bin/pint --test

cd ../frontend
npm run lint
npm run typecheck
npm run test
npm run build
npm run e2e
```

## Local-only docs

- `docs/` — ТЗ, ERD, OpenAPI, примеры. **Не в Git.**
- `.ai/` — контекст для ИИ и разработчиков. **Не в Git.**
- `AGENTS.md` — краткие правила проекта. **В Git.**

См. `.ai/README.md` и `AGENTS.md`.
