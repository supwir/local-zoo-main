<?php

declare(strict_types=1);

use App\BoardColumnRepository;
use App\BoardRepository;
use App\CardRepository;
use App\Database;
use App\Models\User;
use App\UserRepository;

describe('Eloquent-backed repositories', function (): void {
    beforeEach(function (): void {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec(<<<'SQL'
            CREATE TABLE users (
                user_id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL, name TEXT NOT NULL,
                created_datetime TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_datetime TEXT
            );
            CREATE UNIQUE INDEX users_email_lower_unique ON users(lower(email));
            CREATE TABLE boards (
                board_id INTEGER PRIMARY KEY AUTOINCREMENT, owner_user_id INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
                title TEXT NOT NULL, description TEXT, is_public INTEGER NOT NULL DEFAULT 0,
                created_datetime TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_datetime TEXT
            );
            CREATE TABLE board_columns (
                column_id INTEGER PRIMARY KEY AUTOINCREMENT, board_id INTEGER NOT NULL REFERENCES boards(board_id) ON DELETE CASCADE,
                title TEXT NOT NULL, ordinal_position INTEGER NOT NULL, color TEXT,
                created_datetime TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_datetime TEXT,
                UNIQUE (board_id, column_id)
            );
            CREATE TABLE cards (
                card_id INTEGER PRIMARY KEY AUTOINCREMENT, board_id INTEGER NOT NULL REFERENCES boards(board_id) ON DELETE CASCADE,
                column_id INTEGER NOT NULL REFERENCES board_columns(column_id) ON DELETE CASCADE,
                title TEXT NOT NULL, content TEXT, sort_index INTEGER NOT NULL, color TEXT, is_archived INTEGER NOT NULL DEFAULT 0, due_at TEXT,
                created_datetime TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_datetime TEXT,
                FOREIGN KEY (board_id, column_id) REFERENCES board_columns(board_id, column_id) ON DELETE CASCADE
            );
            INSERT INTO users (user_id, email, password_hash, name) VALUES
                (7, 'owner@example.test', 'hash', 'owner'), (8, 'other@example.test', 'hash', 'other');
            SQL);

        Database::setConnectionForTests($pdo);
    });

    afterEach(function (): void {
        Database::resetConnectionForTests();
    });

    it('persists boards and scopes every operation to the owner', function (): void {
        $boards = new BoardRepository();
        $created = $boards->create(7, 'Planning', 'Sprint board');

        expect($created->id)->toBe(1);
        expect($created->ownerId)->toBe(7);
        expect($created->name)->toBe('Planning');
        expect($boards->findForUser($created->id, 7)?->name)->toBe('Planning');
        expect($boards->findForUser($created->id, 8))->toBe(null);
        expect(count($boards->allForUser(7)))->toBe(1);
        expect(count($boards->allForUser(8)))->toBe(0);

        $updated = $boards->updateForUser($created->id, 7, ['name' => 'Release plan']);
        expect($updated?->name)->toBe('Release plan');
        expect($boards->updateForUser($created->id, 8, ['name' => 'Not yours']))->toBe(null);
        expect($boards->deleteForUser($created->id, 8))->toBe(false);
        expect($boards->deleteForUser($created->id, 7))->toBe(true);
        expect($boards->findForUser($created->id, 7))->toBe(null);
    });

    it('creates, orders, moves, and cascades columns and cards', function (): void {
        $boards = new BoardRepository();
        $columns = new BoardColumnRepository();
        $cards = new CardRepository();

        $board = $boards->create(7, 'Kanban', null);
        $todo = $columns->createForBoard($board->id, 7, 'To do', null);
        $done = $columns->createForBoard($board->id, 7, 'Done', null);
        expect($todo?->position)->toBe(0);
        expect($done?->position)->toBe(1);
        expect($columns->createForBoard($board->id, 8, 'Not yours', null))->toBe(null);

        $first = $cards->createForColumn($todo->id, 7, 'First', null, null, null);
        $moving = $cards->createForColumn($todo->id, 7, 'Second', null, null, null);
        expect($first?->position)->toBe(0);
        expect($moving?->position)->toBe(1);
        expect(count($cards->allForColumn($todo->id, 7)))->toBe(2);
        expect($cards->findForUser($first->id, 8))->toBe(null);

        $moved = $cards->updateForUser($moving->id, 7, ['column_id' => $done->id]);
        expect($moved?->columnId)->toBe($done->id);
        expect($moved?->position)->toBe(0);
        expect(count($cards->allForColumn($done->id, 7)))->toBe(1);

        expect($boards->deleteForUser($board->id, 7))->toBe(true);
        expect($columns->findForUser($todo->id, 7))->toBe(null);
        expect($cards->findForUser($first->id, 7))->toBe(null);
    });

    it('keeps password hashes out of the serialized user model', function (): void {
        $users = new UserRepository();
        $created = $users->create('person@example.test', 'test-password-hash');

        expect($created)->toBeAnInstanceOf(User::class);
        expect($created?->email)->toBe('person@example.test');
        expect($created?->passwordHash())->toBe(null);

        $found = $users->findByEmail('person@example.test');
        expect($found?->passwordHash())->toBe('test-password-hash');
        expect($found?->jsonSerialize())->toBe([
            'id' => $created?->id,
            'email' => 'person@example.test',
        ]);
        expect($users->findById($created?->id ?? 0)?->passwordHash())->toBe(null);
    });

    it('rejects duplicate email regardless of case', function (): void {
        $users = new UserRepository();
        expect($users->create('OWNER@example.test', 'hash'))->toBe(null);
    });

    it('rejects cross-owner card moves and preserves the source card', function (): void {
        $boards = new BoardRepository();
        $columns = new BoardColumnRepository();
        $cards = new CardRepository();
        $own = $boards->create(7, 'Own', null);
        $foreign = $boards->create(8, 'Foreign', null);
        $source = $columns->createForBoard($own->id, 7, 'Source', null);
        $target = $columns->createForBoard($foreign->id, 8, 'Target', null);
        $card = $cards->createForColumn($source->id, 7, 'Private', null, null, null);
        expect($cards->updateForUser($card->id, 7, ['column_id' => $target->id]))->toBe(null);
        expect($cards->findForUser($card->id, 7)?->columnId)->toBe($source->id);
        expect($cards->deleteForUser($card->id, 8))->toBe(false);
    });
});
