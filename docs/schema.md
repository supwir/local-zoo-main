# Структура БД
Сохраняются таблицы и первичные ключи первой Phinx-миграции (20261012150000):
- users (user_id PK, email UNIQUE, password_hash, name, created_datetime, updated_datetime).
- boards (board_id PK, owner_user_id FK -> users, title, is_public).
- board_columns (column_id PK, board_id FK -> boards, ordinal_position, title, color).
- cards (card_id PK, board_id FK -> boards, column_id FK -> board_columns, sort_index, title, content, color, is_archived).
Все дочерние записи удаляются каскадно. Миграции выполняются через Phinx, таблица истории — phinxlog.
Новые версии только расширяют схему, не пересоздавая существующие таблицы.
