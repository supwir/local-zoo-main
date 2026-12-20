<?php

declare(strict_types=1);
use Phinx\Migration\AbstractMigration;

final class ExtendTrelloTables extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("ALTER TABLE boards ADD COLUMN description text");
        $this->execute("ALTER TABLE board_columns ADD COLUMN created_datetime timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP, ADD COLUMN updated_datetime timestamp");
        $this->execute("ALTER TABLE cards ADD COLUMN due_at timestamptz");
        $this->execute("CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))");
        $this->execute("CREATE INDEX boards_owner_idx ON boards (owner_user_id, board_id)");
        $this->execute("CREATE INDEX columns_position_idx ON board_columns (board_id, ordinal_position, column_id)");
        $this->execute("CREATE INDEX cards_position_idx ON cards (column_id, sort_index, card_id)");
        // Enforce the existing board_id/column_id pair without changing or deleting records.
        $this->execute("ALTER TABLE board_columns ADD CONSTRAINT board_columns_board_column_unique UNIQUE (board_id, column_id)");
        $this->execute("ALTER TABLE cards ADD CONSTRAINT cards_board_column_fk FOREIGN KEY (board_id, column_id) REFERENCES board_columns (board_id, column_id) ON DELETE CASCADE");
    }

    public function down(): void
    {
        $this->execute("ALTER TABLE cards DROP CONSTRAINT cards_board_column_fk");
        $this->execute("ALTER TABLE board_columns DROP CONSTRAINT board_columns_board_column_unique");
        $this->execute("DROP INDEX cards_position_idx, columns_position_idx, boards_owner_idx, users_email_lower_unique");
        $this->execute("ALTER TABLE cards DROP COLUMN due_at");
        $this->execute("ALTER TABLE board_columns DROP COLUMN created_datetime, DROP COLUMN updated_datetime");
        $this->execute("ALTER TABLE boards DROP COLUMN description");
    }
}
