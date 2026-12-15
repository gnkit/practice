# Practice Management System

Университетская система сопровождения практик: приказы, назначения, дневники, недели, проверка, оценки и отчёты.

Подробные инструкции по запуску на dev и в проде: [RUNBOOK.md](RUNBOOK.md).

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
# заполните DEMO_PASSWORD в src/.env

docker compose -f docker-compose.yml -f docker-compose.dev.yml build
docker compose -f docker-compose.yml -f docker-compose.dev.yml --profile dev up -d

docker compose exec php composer install
docker compose exec php php artisan key:generate
docker compose exec php php artisan migrate --seed
docker compose exec php php artisan db:seed --class=DemoSeeder

# опционально: реалистичный демо-набор (вымышленные/анонимизированные данные: 78 студентов, 4 приказа, дневники/оценки)
docker compose exec php php artisan db:seed --class=RealisticDemoSeeder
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
- phpMyAdmin (dev profile): http://localhost:8081
- MySQL for DB tools (`docker-compose.dev.yml` overlay only): `127.0.0.1:3306`,
  user `practice`, password from `.env` (`MYSQL_PASSWORD`)

```bash
docker compose -f docker-compose.yml -f docker-compose.dev.yml --profile dev up -d phpmyadmin
```

Production notes: set a non-placeholder `INITIAL_PASSWORD` (at least 12
characters), keep `MAIL_INVITES_ENABLED=false` until SMTP exists, and take a
`scripts/backup.sh` dump before `migrate --force`. Health: `/api/v1/health`.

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

- `docs/` — ТЗ, ERD, примеры. **Не в Git.**
- `.ai/` — контекст для ИИ и разработчиков. **Не в Git.**
- `AGENTS.md` — краткие правила проекта. **В Git.**

См. `.ai/README.md` и `AGENTS.md`.
