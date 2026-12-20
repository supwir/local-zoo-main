# Соответствие итоговому проекту
Базовый репозиторий: supwir/local-zoo-main (33cfe059adb80ac0078152d099309c12a49b117b).

| Тема | Реализация |
|---|---|
| 0 Docker | compose.yaml: nginx, php, postgres, scheduler (профиль) |
| 1 Библиотеки | Monolog, Eloquent, Phinx, Kahlan; Composer lock |
| 2 БД | исходная схема сохранена, make migrate |
| 3 Конфиги | EncryptedConfig (libsodium), общий Database::settings(), ключ в .env |
| 4 Миграции и модели | исходные users/boards/board_columns/cards, Phinx-дополнения, Eloquent + DTO |
| 5 Cron и сессии | PostgreSQL SessionHandlerInterface, cleanup_sessions, advisory locks |
| 6 Костяк API | AbstractController, AbstractRequest, Request, Response, Router, валидаторы |
| 7 Авторизация | /api/auth/register, login, logout, me, csrf; password_hash и session ID rotation |
| 8 CRUD | /api/boards, /api/boards/{id}/columns, /api/columns/{id}/cards и detail URL |
| Frontend | Vite React TypeScript React Router Tailwind CSS Steiger oxlint Prettier, AuthProvider и все CRUD-сценарии |
| 9 Тесты | Kahlan, SQLite, PostgreSQL, HTTP smoke, frontend-check |
| 10 Внешняя интеграция | подписанный webhook; опционален |

В первом архиве дополнительно есть Prometheus/Grafana/Graylog и демо заметок. В итоговый проект эти сервисы не перенесены: их не требует предоставленное ТЗ. Monolog пишет структурированные логи в stderr. Сохранены исходные Eloquent/Phinx (вместо Idiorm и отдельного SQL migration runner первого архива).
