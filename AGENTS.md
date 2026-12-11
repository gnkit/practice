# AGENTS.md — Practice Management System

## What this project is

A university practice management system:

- staff create orders and assign students;
- students fill weekly diary entries and upload files;
- internal and external reviewers check and grade;
- reports show laggards, grade sheets and group progress.

## Stack

- Backend: Laravel 13, PHP 8.5, MySQL 8.4 LTS
- API: `/api/v1`, Sanctum SPA cookie auth
- Frontend: React 19 + TypeScript + Vite + shadcn/ui + Tailwind 4
- Data: TanStack Query, TanStack Table, React Hook Form, Zod
- Queue/cache/session: database by default, Redis optional
- Tests: Pest, Vitest/RTL, Playwright
- Deploy: Docker Compose primary, bare-metal fallback

## Read first

Local-only context (not in Git):

- `docs/techdoc.md` — source of truth for requirements
- `.ai/README.md` — index
- `.ai/ARCHITECTURE.md` — topology and layers
- `.ai/DOMAIN.md` — entities, roles, invariants
- `.ai/CONVENTIONS.md` — backend/frontend rules
- `.ai/COMMANDS.md` — commands
- `.ai/SECURITY.md` — auth, scopes, files
- `.ai/API.md` — API contract rules
- `.ai/FRONTEND.md` — React structure and UI kit
- `.ai/IMPORT.md` — students/teachers import
- `.ai/TESTING.md` — test gates
- `.ai/DECISIONS.md` — ADR summary
- `.ai/reference/README.md` — what to borrow from existing projects
- `.ai/specs/active/` — current feature spec (spec/design/tasks)
- `.ai/specs/archive/` — completed feature specs

## Rules

1. Read the ТЗ and the relevant `.ai` file before changing architecture.
2. Keep it simple. One feature/module, one responsibility. No speculative abstractions.
3. No MoonShine, no Livewire, no Inertia. The UI is a separate React SPA.
4. All authorization is server-side. UI hiding is never enough.
5. One active role per user at a time. Staff may hold 1+ roles; the active role is chosen per session and drives permissions and scope. Role changes are admin-only, with reason and audit.
6. Never add per-user default passwords (`123`, `123456`, IIN-derived) or show activation codes on screen. The shared `INITIAL_PASSWORD` comes from env, requires a forced first change and is never passed to a student.
7. Invitations and email links are unique, hashed, expiring and delivered to the teacher/staff, never to the student. There are no activation codes; email links are optional behind `MAIL_INVITES_ENABLED`.
8. External reviewers (`external_reviewer`) see only their assigned students and only grade. They cannot check/return weeks.
9. Files are private: no direct public URLs; downloads go through a policy-checked controller.
10. Backend: `declare(strict_types=1)`, FormRequest validation, Services/Actions, API Resources, Policies, PHPStan 8, Pint.
11. Frontend: TypeScript strict, feature modules (`api/model/ui`), shadcn/ui, TanStack Query/Table, RHF+Zod.
12. Tests are part of the definition of done. Backend tests run on MySQL, not SQLite.
13. Do not commit `.ai/`, `docs/`, examples, PII or secrets.
14. Update `.ai` and `docs` locally when architecture or requirements change.
15. Prefer plain, explicit code over clever patterns. If unsure, ask.

## Commands

```bash
docker compose up -d

docker compose exec php composer install
docker compose exec php php artisan migrate --seed
docker compose exec php php artisan db:seed --class=DemoSeeder
docker compose exec php composer test
docker compose exec php ./vendor/bin/phpstan analyse
docker compose exec php ./vendor/bin/pint --test

cd frontend && npm ci
cd frontend && npm run dev
cd frontend && npm run build
cd frontend && npm run test
cd frontend && npm run e2e
docker compose build nginx   # compose :8000 serves the SPA baked into the image
```

## Commit style

`type: description` — lowercase, no capital after colon, under 72 chars.

Types: `feat`, `fix`, `refactor`, `style`, `chore`, `docs`, `test`.
