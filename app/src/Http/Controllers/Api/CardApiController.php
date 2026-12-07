<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\ApiException;
use App\Http\Response;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\Card;
use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * JSON API карточек.
 *
 * Карточка живёт в колонке конкретной доски, поэтому маршрут вложенный:
 * /api/boards/{board_id}/columns/{column_id}/cards.
 *
 * Доступ как у досок и колонок: читать можно свои и публичные доски,
 * создавать/менять/удалять — только владелец.
 */
final class CardApiController extends ApiController
{
    public function cardsAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->visibleBoard($this->intParam($params, 'board_id'), (int) $user->user_id);
        $column = $this->column($board, $this->intParam($params, 'column_id'));

        return $this->ok(['cards' => $this->cards($column)->toArray()]);
    }

    public function createCardAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->ownedBoard($this->intParam($params, 'board_id'), (int) $user->user_id);
        $column = $this->column($board, $this->intParam($params, 'column_id'));

        $data = $this->validate($this->request->all(), [
            'title' => 'required|string|max:255',
        ]);

        $content = $this->contentInput();

        $card = Capsule::connection()->transaction(function () use ($board, $column, $data, $content): Card {
            // Блокируем колонку, чтобы два параллельных создания не получили
            // один и тот же последний sort_index.
            BoardColumn::where('column_id', $column->column_id)->lockForUpdate()->first();

            $max = Card::where('column_id', $column->column_id)->max('sort_index');
            $position = $max === null ? 0 : ((int) $max + 1);

            return Card::create([
                'board_id'   => $board->board_id,
                'column_id'  => $column->column_id,
                'sort_index' => $position,
                'title'      => (string) $data['title'],
                'content'    => $content,
                'color'      => $this->colorInput(),
            ]);
        });

        return $this->ok(['card' => $card->toArray()], 201);
    }

    public function editCardAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->ownedBoard($this->intParam($params, 'board_id'), (int) $user->user_id);
        $column = $this->column($board, $this->intParam($params, 'column_id'));
        $card = $this->card($column, $this->intParam($params, 'card_id'));

        $data = $this->validate($this->request->all(), [
            'title' => 'required|string|max:255',
        ]);

        $card->title = (string) $data['title'];
        if ($this->request->has('content')) {
            $card->content = $this->contentInput();
        }
        if ($this->request->has('color')) {
            $card->color = $this->colorInput();
        }
        $card->save();
        $card->refresh();

        return $this->ok(['card' => $card->toArray()]);
    }

    public function deleteCardAction(array $params): Response
    {
        $user = $this->user();
        $board = $this->ownedBoard($this->intParam($params, 'board_id'), (int) $user->user_id);
        $column = $this->column($board, $this->intParam($params, 'column_id'));
        $card = $this->card($column, $this->intParam($params, 'card_id'));

        Capsule::connection()->transaction(function () use ($column, $card): void {
            $card->delete();
            $this->normalizePositions($column);
        });

        return $this->ok();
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

    private function card(BoardColumn $column, int $cardId): Card
    {
        $card = Card::query()
            ->where('card_id', $cardId)
            ->where('column_id', $column->column_id)
            ->first();

        if ($card === null) {
            throw new ApiException(404, 'Карточка не найдена');
        }

        return $card;
    }

    private function cards(BoardColumn $column): \Illuminate\Database\Eloquent\Collection
    {
        return Card::where('column_id', $column->column_id)
            ->orderBy('sort_index')
            ->orderBy('card_id')
            ->get();
    }

    /** Схлопнуть позиции после удаления карточки: 0, 1, 2, ... */
    private function normalizePositions(BoardColumn $column): void
    {
        $cards = $this->cards($column);

        foreach ($cards as $position => $card) {
            if ((int) $card->sort_index !== $position) {
                $card->sort_index = $position;
                $card->save();
            }
        }
    }

    /** Текст карточки: пустая строка превращается в null. */
    private function contentInput(): ?string
    {
        $content = $this->request->input('content');

        if ($content === null || $content === '') {
            return null;
        }

        if (!is_string($content)) {
            throw new ApiException(422, 'Ошибка валидации параметров', [
                'content' => 'Ожидается строка',
            ]);
        }

        return $content;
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
