Кудрявцев Дмитрий Александрович

# Local Zoo — учебный Kanban-проект

Веб-приложение управления задачами: доски, колонки, карточки. Исходный проект `local-zoo-main` расширен функциональностью архива с готовым API и SPA, **без замены Eloquent и Phinx**.

- Backend: PHP 8.5, PDO, Eloquent, Phinx, Monolog, Kahlan.
- Frontend: Vite, React, TypeScript, React Router, Tailwind CSS, Steiger, oxlint, Prettier.
- DevOps: Docker Compose, Nginx, PHP-FPM, PostgreSQL 18, отдельный cron-контейнер.
- API: сессии PostgreSQL и CSRF; владельцы видят только свои доски/колонки/карточки.
- Опционально: исходящие HTTPS webhooks с подписью HMAC; без настроек отключены.

## Запуск (Linux/macOS/Windows WSL2)

На Windows установите Docker Desktop, включите WSL-интеграцию и выполняйте команды в WSL2. Храните рабочую копию в файловой системе WSL (например `~/projects/local-zoo-main`), чтобы корректно работали Unix-права. Нужны Git, Docker Compose, Make и OpenSSL. Node и PHP на хосте для Docker-запуска не требуются.

Из корня репозитория:

```bash
make init
make build
make up
make composer
make config-encrypt
make migrate
make schedule
```

- SPA: http://127.0.0.1:8080
- Проверка backend: http://127.0.0.1:8080/health.php
- PostgreSQL: 127.0.0.1:5432 (учётные данные из локального .env).
- `make ps`, `make logs`, `make cron-logs`, `make down`.

`make init` создаёт .env и случайный APP_CONFIG_KEY (32 байта в base64). `make config-encrypt` создаёт `app/config/database.enc` (libsodium secretbox, 0600). Ключ и зашифрованный файл не попадают в Git. Все обращения Eloquent, PDO и Phinx к БД используют общую конфигурацию. При изменении DB-настроек или ключа пересоздайте контейнеры и запустите `make config-encrypt` снова. `APP_CONFIG_REQUIRED=1` запрещает открытый fallback в приложении; PostgreSQL и генератор конфига используют локальный .env, поэтому защищайте его и не публикуйте.

### Если проект уже запускался ранее

Сохраните имеющийся .env и PostgreSQL volume. Сделайте резервную копию БД до запуска новых миграций (например `docker compose exec -T postgres pg_dump -U app -d app > backup.sql`, заменив имя БД/пользователя при необходимости). Не используйте `make clean` для обновления: он **удаляет данные**. Новые миграции расширяют исходные таблицы, сохраняют PK, FK и прежние поля. Если в старой БД уже есть несовместимые записи (дубли email без учёта регистра или карточки с ошибочной связью board_id/column_id), миграция остановится — исправьте данные осознанно, не удаляйте БД.

Если порт занят, измените NGINX_PORT/POSTGRES_PORT в .env. Для Vite dev при другом Nginx-порте установите VITE_API_PROXY_TARGET.

## Проверки

```bash
make lint-php
make test          # Kahlan + быстрые PHP smoke-тесты
make test-db       # PostgreSQL CRUD, принадлежность, каскады, PostgreSQL-сессии
python3 app/tests/http_smoke.py
make frontend-install
make frontend-check
```

HTTP smoke использует временные аккаунты вида smoke-...@example.test и удаляет созданную доску, но аккаунты остаются в БД. Запускайте его на локальной учебной базе. `TEST_BASE_URL` позволяет изменить localhost:8080. Unit-тесты используют SQLite in-memory и не требуют БД.

Для разработки frontend с hot reload:

```bash
make frontend-install
make frontend-dev
```

Открыть http://localhost:5173. Для внесения изменений в Docker-сборку SPA повторите `make build && make up`.

## Структура

- `app/src/Model`: исходные ORM-модели Eloquent; `app/src/Models`: типизированные DTO ответа API.
- `app/src/*Repository.php`: Eloquent CRUD, фильтрация по владельцу, транзакции.
- `app/db/migrations`: исходная миграция + расширение структуры + сессии и cron.
- `app/src/*Controller.php`: MVC и API.
- `app/src/*Request.php`, `*Validator.php`: валидация.
- `frontend`: SPA.
- `docker`: инфраструктура.
- `docs/schema.md`: схема БД; `docs/api.md`: описание API; `docs/requirements.md`: соответствие требованиям.

## Внешняя интеграция

Webhook выключен по умолчанию. При наличии доверенного внешнего обработчика задайте `APP_WEBHOOK_URL` (HTTPS) и случайный `APP_WEBHOOK_SECRET` (не менее 32 байт), затем пересоздайте PHP-контейнер. Подключайте только endpoint, которому разрешено передавать сведения о задачах. Интеграция best-effort, без гарантированной доставки и повторов. Внешний получатель не предоставлен.

Проект предназначен для локального обучения; публичный production-деплой требует HTTPS, индивидуальных секретов PostgreSQL, ограничения попыток входа, резервного копирования и проверки безопасности.
