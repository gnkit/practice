# Runbook: запуск на dev и в проде

Все команды выполняются из корня репозитория. Docker Compose v2 обязателен.

## Какие файлы за что отвечают

| Файл | Назначение |
| --- | --- |
| `docker-compose.yml` | Базовый стек: HTTP `:8000`, MySQL **только внутри** Docker-сети |
| `docker-compose.dev.yml` | Dev-оверлей: стабильные имена контейнеров и MySQL на `127.0.0.1:3306` для PhpStorm |
| `docker-compose.prod.yml` | Прод-оверлей: nginx завершает TLS на `80/443`, MySQL не публикуется |
| `.env` (корень) | Переменные Compose: `MYSQL_*`, `APP_PORT`, `PMA_PORT`, `MYSQL_PORT` |
| `src/.env` | Переменные Laravel: `DB_*`, `APP_*`, `INITIAL_PASSWORD`, почта |

Никогда не коммитьте `.env`, `src/.env`, сертификаты и бэкапы. Оверлеи `dev` и
`prod` нельзя использовать вместе.

---

## 1. Dev (локальная разработка)

### 1.1. Подготовка

```bash
cp .env.example .env
cp src/.env.example src/.env
```

В `src/.env` заполните `DEMO_PASSWORD` — у `DemoSeeder` нет дефолта. Локально
можно оставить `INITIAL_PASSWORD=Practice2026`; прод-проверка такой пароль
отвергает. `MAIL_INVITES_ENABLED=true` работает вместе с Mailpit.

Корневой `.env` задаёт пользователя БД для контейнера MySQL. Если вы меняете
`MYSQL_USER`/`MYSQL_PASSWORD`, синхронизируйте `DB_USERNAME`/`DB_PASSWORD` в
`src/.env`.

### 1.2. Старт стека

```bash
docker compose -f docker-compose.yml -f docker-compose.dev.yml build
docker compose -f docker-compose.yml -f docker-compose.dev.yml --profile dev up -d
```

Профиль `dev` включает Mailpit и phpMyAdmin — без него они не стартуют. Профиль
`redis` включать не нужно: в образе PHP нет `phpredis`, по умолчанию используются
database cache/queue/session.

### 1.3. Установка и база

```bash
docker compose exec php composer install
docker compose exec php php artisan key:generate
docker compose exec php php artisan migrate --seed
docker compose exec php php artisan db:seed --class=DemoSeeder
```

`DemoSeeder` создаёт демо-пользователей `990000000001`–`009` с паролем
`DEMO_PASSWORD`. Реалистичный набор данных — все имена, организации, адреса
и номера приказов вымышлены и анонимизированы (78 студентов, 18 преподавателей,
10 организаций, 4 приказа с дневниками и оценками) — отдельным сидером после
чистой БД:

```bash
docker compose exec php php artisan migrate:fresh --seed
docker compose exec php php artisan db:seed --class=RealisticDemoSeeder
```

Админа можно создать отдельно:

```bash
docker compose exec php php artisan practice:create-admin <IIN>
```

При первом входе созданные сотрудники получают `INITIAL_PASSWORD` из `src/.env`
и обязаны сменить пароль.

### 1.4. Фронтенд

Вариант A — Vite dev-сервер (быстрый HMR, API проксируется на `:8000`):

```bash
cd frontend
npm ci
npm run dev
```

Вариант B — SPA внутри образа nginx (то, что видит пользователь на `:8000`):

```bash
docker compose -f docker-compose.yml -f docker-compose.dev.yml build nginx
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d nginx
```

### 1.5. Адреса

| Что | Адрес |
| --- | --- |
| SPA (собранная в nginx) | http://localhost:8000 |
| Vite dev-сервер | http://localhost:5173 |
| API health | http://localhost:8000/api/v1/health |
| phpMyAdmin (профиль `dev`) | http://localhost:8081 |
| Mailpit | http://localhost:8025 |
| MySQL для PhpStorm | `localhost:3306`, user `practice`, пароль из `.env` |

### 1.6. Ежедневные команды и проверки

```bash
docker compose ps
docker compose logs -f nginx php queue queue-exports queue-imports scheduler

docker compose exec php php artisan test
docker compose exec php ./vendor/bin/phpstan analyse
docker compose exec php ./vendor/bin/pint --test

cd frontend && npm run lint && npm run typecheck && npm run test && npm run build
```

E2E работает на демо-данных; `DEMO_PASSWORD` должен быть экспортирован в shell.
Для полного прогона локально держите в `src/.env` `AUTH_THROTTLE=100,1` и
`API_THROTTLE_PER_MINUTE=1000`, а после пересоздания БД удалите
`frontend/e2e/.auth/*.json` (иначе `globalSetup` оставит старые сессии):

```bash
rm -f frontend/e2e/.auth/*.json
cd frontend
E2E_IIN=990000000001 E2E_PASSWORD="$DEMO_PASSWORD" \
E2E_DEAN_IIN=990000000002 E2E_DEAN_PASSWORD="$DEMO_PASSWORD" \
E2E_STUDENT_IIN=990000000007 E2E_STUDENT_PASSWORD="$DEMO_PASSWORD" \
E2E_MULTI_IIN=990000000009 E2E_MULTI_PASSWORD="$DEMO_PASSWORD" \
npm run e2e
```

Сброс локальной БД (уничтожает данные!):

```bash
docker compose exec php php artisan migrate:fresh --seed
docker compose exec php php artisan db:seed --class=DemoSeeder
```

Если artisan создал файлы от root, восстановите владельца:

```bash
docker compose exec php chown -R www-data:www-data storage bootstrap/cache
```

---

## 2. Prod (боевые серверы)

### 2.1. Предусловия

- Docker + Compose v2, доступ к Git и тегу релиза.
- DNS указывает на сервер, порты `80` и `443` открыты.
- Сертификаты DevOps: `$TLS_CERT_DIR/practice.crt` и `$TLS_CERT_DIR/practice.key`
  (например, `/etc/practice/tls/`).
- Каталог бэкапов **вне** репозитория, например `/srv/practice-backups`.
- Рабочее дерево Git чистое.

### 2.2. Переменные окружения

```bash
cp .env.example .env
cp docker/.env.production.example src/.env
```

**Корневой `.env` (Compose):** уникальные `MYSQL_DATABASE`, `MYSQL_USER`,
`MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD`. Дефолты `change-me`/`root` недопустимы.
Порты `APP_PORT`, `PMA_PORT`, `MYSQL_PORT` в проде не используются: phpMyAdmin и
публикация MySQL включаются только dev-оверлеем.

**`src/.env` (Laravel):** замените **все** плейсхолдеры.

- `APP_KEY` — сгенерируйте заранее: `echo "APP_KEY=base64:$(openssl rand -base64 32)"`, вставьте строку в `src/.env`;
  без него приложение не стартует.
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<host>`.
- `SESSION_SECURE_COOKIE=true`, `SESSION_DRIVER=database`, `SANCTUM_STATEFUL_DOMAINS=<host>`.
- `DB_HOST=mysql`, `DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD` должны совпадать с
  `MYSQL_DATABASE`/`MYSQL_USER`/`MYSQL_PASSWORD` корневого `.env`.
- `INITIAL_PASSWORD` — не менее 12 символов, уникальный, не `Practice2026`.
- `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT` и `MAIL_SCHEME` (`587` +
  `smtp`/STARTTLS или `465` + `smtps`), `MAIL_USERNAME`/`MAIL_PASSWORD`,
  `MAIL_FROM_ADDRESS`/`MAIL_FROM_NAME` — реквизиты реального SMTP; `MAIL_INVITES_ENABLED=false`,
  пока SMTP не проверен, затем включите флаг (см. §2.2.1).
- `OPS_FPM_MAX_CHILDREN`, `OPS_MYSQL_BUFFER_POOL_MB`, `OPS_IMPORT_MEMORY_MB`
  должны соответствовать реальному профилю хоста, иначе упадёт
  `ops:check --only=capacity`.
- `TRUSTED_PROXIES` оставьте пустым: TLS термиминируется на nginx, он — edge.
- `DB_QUEUE_RETRY_AFTER=660` (больше любого `--timeout` воркера).

Если том `mysql_data` уже существует, смена `MYSQL_*` не изменит пользователей
БД: используйте существующие креды или смените их внутри MySQL явно.

### 2.2.1. Подключение почты (SMTP)

Почта нужна только для необязательных одноразовых ссылок установки/сброса
пароля (`MAIL_INVITES_ENABLED`). Локально письма принимает Mailpit
(`MAIL_HOST=mailpit`, `MAIL_PORT=1025`); в production настройте реальный SMTP:

1. Получите у почтового провайдера хост, порт, логин/пароль приложения и
   разрешённый адрес отправителя вашего домена (например,
   `practice@example.kz`).
2. В `src/.env` заполните `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`,
   `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`,
   `MAIL_SCHEME`. Для STARTTLS: порт `587`, `MAIL_SCHEME=smtp`; для implicit
   TLS: порт `465`, `MAIL_SCHEME=smtps`. Порт `25` без шифрования не
   используйте.
3. В DNS домена отправителя опубликуйте SPF, разрешающий отправку с этого
   хоста/провайдера, и включите DKIM у провайдера; проверьте, что домен не
   чужой и письма не попадают в спам.
4. Сначала оставьте `MAIL_INVITES_ENABLED=false` и проверьте подключение:
   отправьте тестовое письмо или выдайте приглашение командой
   `php artisan practice:invite <IIN>` после включения флага на короткое время.
   Токен в письме ведёт на `https://<host>/set-password#<token>` и одноразовый.
5. После успешной проверки установите `MAIL_INVITES_ENABLED=true`, выполните
   `php artisan config:clear && php artisan config:cache` и, если письма идут
   через очередь, `php artisan queue:restart`. Без `config:cache` достаточно
   `config:clear`/перезапуска PHP-FPM.
6. Если SMTP недоступен/неверные креды, оставьте флаг выключенным: приглашения
   возвращают `422 mail_unavailable`, новый внешний оценивающий создаётся
   сотрудником вручную с `INITIAL_PASSWORD`; привязка существующего активного
   внешнего по ИИН студентом продолжает работать.

### 2.3. Первый запуск

В каждой новой shell задайте одни и те же файлы Compose и каталог сертификатов,
иначе скрипты `scripts/*.sh` будут обращаться к другому стеку:

```bash
export COMPOSE_FILE=docker-compose.yml:docker-compose.prod.yml
export TLS_CERT_DIR=/etc/practice/tls
export BACKUP_DIR=/srv/practice-backups

docker compose build
docker compose up -d

docker compose exec -T php composer install --no-dev --optimize-autoloader
docker compose exec -T php php artisan migrate --force
docker compose exec -T php php artisan practice:sync-permissions
docker compose exec -T php php artisan practice:seed-reference
docker compose exec -T php php artisan config:cache
docker compose exec -T php php artisan route:cache
docker compose exec -T php php artisan practice:create-admin <IIN>
docker compose exec -T php php artisan ops:check --only=dependencies,db
curl -fsS https://<host>/api/v1/health
```

`--seed`, `migrate:fresh` и `DemoSeeder` в проде **запрещены**.
`practice:sync-permissions` создаёт недостающие системные роли/права (и
добавляет существующим ролям только новые права, не восстанавливая отозванные
без `--prune`), `practice:seed-reference` идемпотентно создаёт отсутствующие
учебные годы и виды практики. После релиза, добавляющего права, они уже
выполняются `scripts/release.sh`.

### 2.4. Релиз и откат

```bash
TAG=v1.2.3 HEALTH_URL=https://<host>/api/v1/health ./scripts/release.sh
```

Скрипт требует чистого дерева и делает: `composer install --no-dev`, бэкап,
`migrate --force`, `practice:sync-permissions` и `practice:seed-reference`,
`config:cache`/`route:cache`, рестарт воркеров, `queue:restart`, `ops:check` и
HTTP health gate.

Откат — предыдущий тег, дамп из `$BACKUP_DIR/<stamp>/` и перезапуск очереди:

```bash
git checkout <previous-tag>
gpg --batch --quiet --decrypt "$BACKUP_DIR/<stamp>/database.sql.gpg" | \
  docker compose exec -T mysql sh -c \
    'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
# если бэкап без шифрования:
# docker compose exec -T mysql sh -c \
#   'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' \
#   < "$BACKUP_DIR/<stamp>/database.sql"
docker compose exec -T php php artisan queue:restart
```

Миграции аддитивные, поэтому откат best-effort: перед ним обязательно
восстанавливайте и приватные файлы из `private-files.tgz`.

### 2.5. Эксплуатация

```bash
BACKUP_DIR=/srv/practice-backups ./scripts/backup.sh        # перед каждым релизом
BACKUP_DIR=/srv/practice-backups ./scripts/restore-drill.sh  # ежемесячно, во временную БД
docker compose exec -T php php artisan ops:check --json
docker compose logs -f nginx php queue queue-exports queue-imports scheduler
```

`BACKUP_DIR` обязан быть вне репозитория. Для шифрования бэкапов задайте
`BACKUP_ENCRYPTION_RECIPIENT` (нужен `gpg`). Восстановление в throwaway-БД
`restore-drill.sh` не трогает боевые данные; целевой RTO — 60 минут.

### 2.6. Запреты в проде

- Не поднимать с `docker-compose.dev.yml` и не публиковать порт `3306`.
- Не запускать `DemoSeeder`, `--seed`, `migrate:fresh`.
- Не хранить `.env`, сертификаты и дампы в Git.
- Не использовать дефолтные пароли и `INITIAL_PASSWORD` из примера.

---

## 3. Быстрые ответы

| Симптом | Причина и решение |
| --- | --- |
| PhpStorm: `Connection refused` на `localhost:3306` | Стек поднят без dev-оверлея. Перезапустите с `-f docker-compose.yml -f docker-compose.dev.yml`. В проде 3306 не публикуется принципиально. |
| phpMyAdmin не открывается на `:8081` | Сервис в профиле `dev`: `--profile dev up -d phpmyadmin`. |
| На `:8000` старый интерфейс после правки фронтенда | SPA запечена в образ nginx: `docker compose -f docker-compose.yml -f docker-compose.dev.yml build nginx && ... up -d nginx`. |
| `403/500` при работе с файлами | Владельца создали root: `docker compose exec php chown -R www-data:www-data storage bootstrap/cache`. |
| `/api/v1/health` возвращает 503 | `docker compose logs nginx php`, затем `docker compose exec php php artisan ops:check --json`. |
