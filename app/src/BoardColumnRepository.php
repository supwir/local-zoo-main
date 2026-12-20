<?php

declare(strict_types=1);
namespace App;

use App\Model\Board as BoardRecord;
use App\Model\BoardColumn as ColumnRecord;
use App\Models\BoardColumn;

final class BoardColumnRepository
{
    private function query(int $ownerId): \Illuminate\Database\Eloquent\Builder
    {
        Database::bootEloquent();
        return ColumnRecord::query()->whereHas('board', fn ($query) => $query->where('owner_user_id', $ownerId));
    }

    private function model(ColumnRecord $row): BoardColumn
    {
        return BoardColumn::fromRow([
            'id' => $row->column_id, 'board_id' => $row->board_id, 'name' => $row->title,
            'position' => $row->ordinal_position,
            'created_at' => ApiDate::format($row->getRawOriginal('created_datetime')),
            'updated_at' => ApiDate::format($row->getRawOriginal('updated_datetime') ?? $row->getRawOriginal('created_datetime')),
        ]);
    }

    public function allForBoard(int $boardId, int $ownerId): array
    {
        return $this->query($ownerId)->where('board_id', $boardId)->orderBy('ordinal_position')->orderBy('column_id')
            ->get()->map(fn (ColumnRecord $row) => $this->model($row))->all();
    }

    public function findForUser(int $id, int $ownerId): ?BoardColumn
    {
        $row = $this->query($ownerId)->find($id);
        return $row === null ? null : $this->model($row);
    }

    public function createForBoard(int $boardId, int $ownerId, string $name, ?int $position): ?BoardColumn
    {
        return Database::connection()->transaction(function () use ($boardId, $ownerId, $name, $position) {
            $board = BoardRecord::query()->where('owner_user_id', $ownerId)->lockForUpdate()->find($boardId);
            if ($board === null) return null;
            if ($position === null) {
                $position = (int) (ColumnRecord::query()->where('board_id', $boardId)->max('ordinal_position') ?? -1) + 1;
            }
            $row = ColumnRecord::query()->create(['board_id' => $boardId, 'title' => $name, 'ordinal_position' => $position]);
            return $this->model($row->refresh());
        }, 3);
    }

    public function updateForUser(int $id, int $ownerId, array $changes): ?BoardColumn
    {
        return Database::connection()->transaction(function () use ($id, $ownerId, $changes) {
            $row = $this->query($ownerId)->lockForUpdate()->find($id);
            if ($row === null) return null;
            if (array_key_exists('name', $changes)) $row->title = $changes['name'];
            if (array_key_exists('position', $changes)) $row->ordinal_position = $changes['position'];
            $row->save();
            return $this->model($row->refresh());
        }, 3);
    }

    public function deleteForUser(int $id, int $ownerId): bool
    {
        return $this->query($ownerId)->whereKey($id)->delete() > 0;
    }
}
