<?php

declare(strict_types=1);
namespace App;

use App\Model\Board as BoardRecord;
use App\Models\Board;

final class BoardRepository
{
    private function query(int $ownerId): \Illuminate\Database\Eloquent\Builder
    {
        Database::bootEloquent();
        return BoardRecord::query()->where('owner_user_id', $ownerId);
    }

    private function model(BoardRecord $row): Board
    {
        return Board::fromRow([
            'id' => $row->board_id, 'owner_id' => $row->owner_user_id,
            'name' => $row->title, 'description' => $row->description,
            'created_at' => ApiDate::format($row->getRawOriginal('created_datetime')),
            'updated_at' => ApiDate::format($row->getRawOriginal('updated_datetime') ?? $row->getRawOriginal('created_datetime')),
        ]);
    }

    public function allForUser(int $ownerId): array
    {
        return $this->query($ownerId)->orderByRaw('COALESCE(updated_datetime, created_datetime) DESC')
            ->orderByDesc('board_id')->get()->map(fn (BoardRecord $row) => $this->model($row))->all();
    }

    public function findForUser(int $id, int $ownerId): ?Board
    {
        $row = $this->query($ownerId)->find($id);
        return $row === null ? null : $this->model($row);
    }

    public function create(int $ownerId, string $name, ?string $description): Board
    {
        Database::bootEloquent();
        $row = BoardRecord::query()->create(['owner_user_id' => $ownerId, 'title' => $name, 'description' => $description]);
        return $this->model($row->refresh());
    }

    public function updateForUser(int $id, int $ownerId, array $changes): ?Board
    {
        return Database::connection()->transaction(function () use ($id, $ownerId, $changes) {
            $row = $this->query($ownerId)->lockForUpdate()->find($id);
            if ($row === null) return null;
            if (array_key_exists('name', $changes)) $row->title = $changes['name'];
            if (array_key_exists('description', $changes)) $row->description = $changes['description'];
            $row->save();
            return $this->model($row->refresh());
        }, 3);
    }

    public function deleteForUser(int $id, int $ownerId): bool
    {
        return $this->query($ownerId)->whereKey($id)->delete() > 0;
    }
}
