<?php

declare(strict_types=1);
namespace App;

use App\Model\User as UserRecord;
use App\Models\User;
use Illuminate\Database\QueryException;

final class UserRepository
{
    public function create(string $email, string $passwordHash): ?User
    {
        Database::bootEloquent();
        $email = strtolower(trim($email));
        try {
            $record = UserRecord::query()->create([
                'email' => $email, 'password_hash' => $passwordHash,
                'name' => substr($email, 0, (int) strpos($email, '@')),
            ]);
            return User::fromRow(['id' => $record->user_id, 'email' => $record->email]);
        } catch (QueryException $e) {
            $state = (string) ($e->errorInfo[0] ?? $e->getCode());
            if ($state === '23505' || ($state === '23000' && (int) ($e->errorInfo[1] ?? 0) === 19)) {
                return null;
            }
            throw $e;
        }
    }

    public function findByEmail(string $email): ?User
    {
        Database::bootEloquent();
        $record = UserRecord::query()->whereRaw('LOWER(email) = ?', [strtolower(trim($email))])->first(['user_id', 'email', 'password_hash']);
        return $record === null ? null : User::fromRow(['id' => $record->user_id, 'email' => $record->email, 'password_hash' => $record->password_hash]);
    }

    public function findById(int $id): ?User
    {
        Database::bootEloquent();
        $record = UserRecord::query()->find($id, ['user_id', 'email']);
        return $record === null ? null : User::fromRow(['id' => $record->user_id, 'email' => $record->email]);
    }
}
