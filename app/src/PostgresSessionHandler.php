<?php

declare(strict_types=1);

namespace App;

use PDO;
use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;
use Throwable;

/** Persistent PHP session handler backed by PostgreSQL (never session files). */
final class PostgresSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private PDO $pdo;
    private array $locks = [];

    public function __construct()
    {
        $this->pdo = Database::connect();
    }

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool
    {
        foreach (array_keys($this->locks) as $id) {
            $stmt = $this->pdo->prepare("SELECT pg_advisory_unlock(hashtext(:session_key))");
            $stmt->execute(['session_key' => 'trello-session:' . $id]);
        }
        $this->locks = [];
        return true;
    }

    private function lock(string $id): void
    {
        if (!isset($this->locks[$id])) {
            $stmt = $this->pdo->prepare("SELECT pg_advisory_lock(hashtext(:session_key))");
            $stmt->execute(['session_key' => 'trello-session:' . $id]);
            $this->locks[$id] = true;
        }
    }

    public function read(string $id): string|false
    {
        try {
            $this->lock($id);
            $stmt = $this->pdo->prepare('SELECT payload FROM app_sessions WHERE session_id = :id AND expires_at > now()');
            $stmt->execute(['id' => $id]);
            $payload = $stmt->fetchColumn();
            return $payload === false ? '' : (string) $payload;
        } catch (Throwable $e) {
            Log::error("Session storage operation failed", ["exception" => $e::class]);
            return false;
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $this->lock($id);
            $stmt = $this->pdo->prepare(<<<'SQL'
                INSERT INTO app_sessions (session_id, payload, expires_at)
                VALUES (:id, :payload, now() + make_interval(secs => :ttl))
                ON CONFLICT (session_id) DO UPDATE
                SET payload = EXCLUDED.payload, expires_at = EXCLUDED.expires_at
                SQL);
            $ok = $stmt->execute(['id' => $id, 'payload' => $data, 'ttl' => $this->ttl()]);
            return $ok;
        } catch (Throwable $e) {
            Log::error("Session storage operation failed", ["exception" => $e::class]);
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $this->lock($id);
            $stmt = $this->pdo->prepare('DELETE FROM app_sessions WHERE session_id = :id');
            $ok = $stmt->execute(['id' => $id]);
            return $ok;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM app_sessions WHERE expires_at < now()');
            $stmt->execute();
            return $stmt->rowCount();
        } catch (Throwable $e) {
            Log::error("Session storage operation failed", ["exception" => $e::class]);
            return false;
        }
    }

    public function validateId(string $id): bool
    {
        try {
            $this->lock($id);
            $stmt = $this->pdo->prepare('SELECT 1 FROM app_sessions WHERE session_id = :id AND expires_at > now()');
            $stmt->execute(['id' => $id]);
            return $stmt->fetchColumn() !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        try {
            $this->lock($id);
            $stmt = $this->pdo->prepare('UPDATE app_sessions SET expires_at = now() + make_interval(secs => :ttl) WHERE session_id = :id');
            $ok = $stmt->execute(['ttl' => $this->ttl(), 'id' => $id]) && $stmt->rowCount() > 0;
            return $ok;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function ttl(): int
    {
        return max(60, (int) (getenv('SESSION_TTL') ?: 1440));
    }
}
