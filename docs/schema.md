# Структура БД
Сохраняются таблицы и первичные ключи первой Phinx-миграции (20261012150000):
- users (user_id PK, email UNIQUE, password_hash, name, created_datetime, updated_datetime).
- boards (board_id PK, owner_user_id FK -> users, title, is_public).
- board_columns (column_id PK, board_id FK -> boards, ordinal_position, title, color).
- cards (card_id PK, board_id FK -> boards, column_id FK -> board_columns, sort_index, title, content, color, is_archived).
Все дочерние записи удаляются каскадно. Миграции выполняются через Phinx, таблица истории — phinxlog.
Новые версии только расширяют схему, не пересоздавая существующие таблицы.

Миграция 20261220000100 добавляет описание доски, даты колонки, срок карточки, индексы и составной FK, исключающий карточку в колонке другой доски. Для API имена остаются id/name/position/description; репозитории отображают их на исходные board_id/title/ordinal_position/content/sort_index. Исходные поля color, is_public, is_archived сохраняются, но UI ими не управляет.

Связи: users 1:N boards; boards 1:N board_columns; board_columns 1:N cards. Дополнительная связь cards.board_id -> boards сохраняется для совместимости.

Миграция 20261220000200 добавляет app_sessions (session_id PK, payload, expires_at) и app_cron_status (job_name PK, отметки выполнения, ошибки и счётчики). Задача cleanup_sessions удаляет просроченные сессии раз в минуту; PostgreSQL advisory lock не даёт запускаться двум экземплярам одновременно.
