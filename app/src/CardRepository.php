<?php

declare(strict_types=1);
namespace App;

use App\Model\Card as CardRecord;
use App\Model\BoardColumn as ColumnRecord;
use App\Models\Card;

final class CardRepository
{
    private function query(int $ownerId): \Illuminate\Database\Eloquent\Builder
    {
        Database::bootEloquent();
        return CardRecord::query()->whereHas('board', fn ($query) => $query->where('owner_user_id', $ownerId));
    }

    private function model(CardRecord $row): Card
    {
        return Card::fromRow([
            'id' => $row->card_id, 'column_id' => $row->column_id, 'title' => $row->title,
            'description' => $row->content, 'position' => $row->sort_index,
            'due_at' => ApiDate::format($row->getRawOriginal('due_at')),
            'created_at' => ApiDate::format($row->getRawOriginal('created_datetime')),
            'updated_at' => ApiDate::format($row->getRawOriginal('updated_datetime') ?? $row->getRawOriginal('created_datetime')),
        ]);
    }

    private function column(int $columnId, int $ownerId): ?ColumnRecord
    {
        return ColumnRecord::query()->whereHas('board', fn ($query) => $query->where('owner_user_id', $ownerId))
            ->lockForUpdate()->find($columnId);
    }

    private function nextPosition(int $columnId): int
    {
        return (int) (CardRecord::query()->where('column_id', $columnId)->max('sort_index') ?? -1) + 1;
    }

    public function allForColumn(int $columnId, int $ownerId): array
    {
        return $this->query($ownerId)->where('column_id', $columnId)->orderBy('sort_index')->orderBy('card_id')
            ->get()->map(fn (CardRecord $row) => $this->model($row))->all();
    }

    public function findForUser(int $id, int $ownerId): ?Card
    {
        $row = $this->query($ownerId)->find($id);
        return $row === null ? null : $this->model($row);
    }

    public function createForColumn(int $columnId, int $ownerId, string $title, ?string $description, ?int $position, ?string $dueAt): ?Card
    {
        return Database::connection()->transaction(function () use ($columnId, $ownerId, $title, $description, $position, $dueAt) {
            $column = $this->column($columnId, $ownerId);
            if ($column === null) return null;
            $row = CardRecord::query()->create([
                'board_id' => $column->board_id, 'column_id' => $columnId, 'title' => $title,
                'content' => $description, 'sort_index' => $position ?? $this->nextPosition($columnId),
                'due_at' => $dueAt,
            ]);
            return $this->model($row->refresh());
        }, 3);
    }

    public function updateForUser(int $id, int $ownerId, array $changes): ?Card
    {
        return Database::connection()->transaction(function () use ($id, $ownerId, $changes) {
            $row = $this->query($ownerId)->lockForUpdate()->find($id);
            if ($row === null) return null;
            if (isset($changes['column_id'])) {
                $columnId = (int) $changes['column_id'];
                $column = $this->column($columnId, $ownerId);
                if ($column === null) return null;
                if ($columnId !== (int) $row->column_id && !array_key_exists('position', $changes)) {
                    $changes['position'] = $this->nextPosition($columnId);
                }
                $row->column_id = $columnId;
                $row->board_id = $column->board_id;
            }
            foreach (['title' => 'title', 'description' => 'content', 'position' => 'sort_index', 'due_at' => 'due_at'] as $apiField => $dbField) {
                if (array_key_exists($apiField, $changes)) $row->{$dbField} = $changes[$apiField];
            }
            $row->save();
            return $this->model($row->refresh());
        }, 3);
    }

    public function deleteForUser(int $id, int $ownerId): bool
    {
        return $this->query($ownerId)->whereKey($id)->delete() > 0;
    }
}
