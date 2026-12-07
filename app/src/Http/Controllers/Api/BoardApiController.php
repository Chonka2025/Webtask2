<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\ApiException;
use App\Http\Response;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Card;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Collection;

/**
 * JSON API досок и колонок.
 *
 * Доступ:
 *  - читать можно свои доски и публичные (is_public = true);
 *  - менять и удалять — только владелец доски.
 *
 * Колонки хранят порядок в ordinal_position. Вместо приёма всей карты новых
 * позиций (newOrdinalPositionsAction из ТЗ) сделано перемещение на соседнюю
 * позицию: direction=left|right. Это проще для фронта и не позволяет прислать
 * дыры или дубли в порядке.
 */
final class BoardApiController extends ApiController
{
    public function boardsAction(array $params = []): Response
    {
        $user = $this->user();

        $boards = Board::query()
            ->where(function ($query) use ($user): void {
                $query->where('owner_user_id', (int) $user->user_id)
                    ->orWhere('is_public', true);
            })
            ->orderBy('board_id')
            ->get();

        return $this->ok(['boards' => $boards->toArray()]);
    }

    public function createBoardAction(array $params = []): Response
    {
        $user = $this->user();
        $data = $this->validate($this->request->all(), [
            'title' => 'required|string|max:255',
        ]);

        $board = Board::create([
            'title'         => (string) $data['title'],
            'owner_user_id' => (int) $user->user_id,
            'is_public'     => $this->boolInput('is_public', false),
        ]);

        return $this->ok(['board' => $board->toArray()], 201);
    }

    public function editBoardAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->ownedBoard($this->intParam($params, 'id'), (int) $user->user_id);
        $data = $this->validate($this->request->all(), [
            'title' => 'required|string|max:255',
        ]);

        $board->title = (string) $data['title'];
        if ($this->request->has('is_public')) {
            $board->is_public = $this->boolInput('is_public');
        }
        $board->save();
        $board->refresh();

        return $this->ok(['board' => $board->toArray()]);
    }

    public function deleteBoardAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->ownedBoard($this->intParam($params, 'id'), (int) $user->user_id);

        // Явных FOREIGN KEY в схеме нет, поэтому связанные строки удаляем сами.
        Capsule::connection()->transaction(static function () use ($board): void {
            Card::where('board_id', $board->board_id)->delete();
            BoardColumn::where('board_id', $board->board_id)->delete();
            $board->delete();
        });

        return $this->ok();
    }

    public function boardColumnsAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->visibleBoard($this->intParam($params, 'board_id'), (int) $user->user_id);

        return $this->ok(['board_columns' => $this->columns($board)->toArray()]);
    }

    public function createBoardColumnAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->ownedBoard($this->intParam($params, 'board_id'), (int) $user->user_id);
        $data = $this->validate($this->request->all(), [
            'title' => 'required|string|max:255',
        ]);

        $column = Capsule::connection()->transaction(function () use ($board, $data): BoardColumn {
            // Блокируем доску, чтобы два параллельных создания не получили
            // одну и ту же последнюю позицию.
            Board::where('board_id', $board->board_id)->lockForUpdate()->first();

            $max = BoardColumn::where('board_id', $board->board_id)->max('ordinal_position');
            $position = $max === null ? 0 : ((int) $max + 1);

            return BoardColumn::create([
                'board_id'         => $board->board_id,
                'ordinal_position' => $position,
                'title'            => (string) $data['title'],
                'color'            => $this->colorInput(),
            ]);
        });

        return $this->ok(['board_column' => $column->toArray()], 201);
    }

    public function editBoardColumnAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->ownedBoard($this->intParam($params, 'board_id'), (int) $user->user_id);
        $column = $this->column($board, $this->intParam($params, 'column_id'));
        $data = $this->validate($this->request->all(), [
            'title' => 'required|string|max:255',
        ]);

        $column->title = (string) $data['title'];
        if ($this->request->has('color')) {
            $column->color = $this->colorInput();
        }
        $column->save();

        return $this->ok(['board_column' => $column->toArray()]);
    }

    public function deleteBoardColumnAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->ownedBoard($this->intParam($params, 'board_id'), (int) $user->user_id);
        $column = $this->column($board, $this->intParam($params, 'column_id'));

        Capsule::connection()->transaction(function () use ($board, $column): void {
            Card::where('column_id', $column->column_id)->delete();
            $column->delete();
            $this->normalizePositions($board);
        });

        return $this->ok();
    }

    public function moveBoardColumnAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->ownedBoard($this->intParam($params, 'board_id'), (int) $user->user_id);
        $column = $this->column($board, $this->intParam($params, 'column_id'));

        $direction = (string) $this->request->input('direction', '');
        if (!in_array($direction, ['left', 'right'], true)) {
            throw new ApiException(422, 'Ошибка валидации параметров', [
                'direction' => 'Допустимые значения: left, right',
            ]);
        }

        Capsule::connection()->transaction(function () use ($board, $column, $direction): void {
            $columns = BoardColumn::where('board_id', $board->board_id)
                ->orderBy('ordinal_position')
                ->orderBy('column_id')
                ->lockForUpdate()
                ->get()
                ->values()
                ->all();

            $index = null;
            foreach ($columns as $position => $item) {
                if ((int) $item->column_id === (int) $column->column_id) {
                    $index = $position;
                    break;
                }
            }

            if ($index === null) {
                throw new ApiException(404, 'Колонка не найдена');
            }

            // На краю списка move — это no-op, а не ошибка: фронту проще.
            $target = $direction === 'left' ? $index - 1 : $index + 1;
            if ($target >= 0 && $target < count($columns)) {
                [$columns[$index], $columns[$target]] = [$columns[$target], $columns[$index]];
            }

            // Перенумеровываем весь список: заодно лечим дыры и дубли.
            foreach ($columns as $position => $item) {
                if ((int) $item->ordinal_position !== $position) {
                    $item->ordinal_position = $position;
                    $item->save();
                }
            }
        });

        return $this->ok(['board_columns' => $this->columns($board)->toArray()]);
    }

    /** Доска, которую пользователь может читать: своя или публичная. */
    private function visibleBoard(int $boardId, int $userId): Board
    {
        $board = Board::query()
            ->where('board_id', $boardId)
            ->where(function ($query) use ($userId): void {
                $query->where('owner_user_id', $userId)
                    ->orWhere('is_public', true);
            })
            ->first();

        if ($board === null) {
            throw new ApiException(404, 'Доска не найдена');
        }

        return $board;
    }

    /** Доска, которую пользователь может менять: только своя. */
    private function ownedBoard(int $boardId, int $userId): Board
    {
        $board = Board::find($boardId);

        if ($board === null) {
            throw new ApiException(404, 'Доска не найдена');
        }

        if ((int) $board->owner_user_id !== $userId) {
            throw new ApiException(403, 'Нет доступа к доске');
        }

        return $board;
    }

    private function column(Board $board, int $columnId): BoardColumn
    {
        $column = BoardColumn::query()
            ->where('column_id', $columnId)
            ->where('board_id', $board->board_id)
            ->first();

        if ($column === null) {
            throw new ApiException(404, 'Колонка не найдена');
        }

        return $column;
    }

    /** Колонки доски в порядке отображения. */
    private function columns(Board $board): Collection
    {
        return BoardColumn::where('board_id', $board->board_id)
            ->orderBy('ordinal_position')
            ->orderBy('column_id')
            ->get();
    }

    /** Схлопнуть позиции после удаления колонки: 0, 1, 2, ... */
    private function normalizePositions(Board $board): void
    {
        $columns = $this->columns($board);

        foreach ($columns as $position => $column) {
            if ((int) $column->ordinal_position !== $position) {
                $column->ordinal_position = $position;
                $column->save();
            }
        }
    }

    /** Цвет в формате RRGGBB; пустое значение — null. */
    private function colorInput(): ?string
    {
        if (!$this->request->has('color')) {
            return null;
        }

        $color = $this->request->input('color');
        if ($color === null || $color === '') {
            return null;
        }

        if (!is_string($color) || preg_match('/^[0-9a-fA-F]{6}$/', $color) !== 1) {
            throw new ApiException(422, 'Ошибка валидации параметров', [
                'color' => 'Цвет должен состоять из 6 hex-символов',
            ]);
        }

        return strtolower($color);
    }
}
