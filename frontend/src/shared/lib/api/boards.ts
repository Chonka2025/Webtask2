import type { Board, BoardColumn, Card, CardInput } from '../../types'
import { request } from './api'

/**
 * Клиент JSON API досок, колонок и карточек.
 *
 * Пути повторяют app/routes.php. Сервер отвечает конвертом is_successful,
 * поэтому здесь только типизация полей — ошибки уже обрабатывает request().
 */

export async function getBoards(): Promise<Board[]> {
  const data = await request<{ boards: Board[] }>('/api/boards')

  return data.boards
}

export async function createBoard(title: string, isPublic: boolean): Promise<Board> {
  const data = await request<{ board: Board }>('/api/boards', {
    method: 'POST',
    body: { title, is_public: isPublic },
  })

  return data.board
}

export async function updateBoard(
  boardId: number,
  title: string,
  isPublic: boolean,
): Promise<Board> {
  const data = await request<{ board: Board }>(`/api/boards/${boardId}`, {
    method: 'POST',
    body: { title, is_public: isPublic },
  })

  return data.board
}

export async function deleteBoard(boardId: number): Promise<void> {
  await request(`/api/boards/${boardId}/delete`, { method: 'POST' })
}

export async function getColumns(boardId: number): Promise<BoardColumn[]> {
  const data = await request<{ board_columns: BoardColumn[] }>(`/api/boards/${boardId}/columns`)

  return data.board_columns
}

export async function createColumn(
  boardId: number,
  title: string,
  color?: string,
): Promise<BoardColumn> {
  const data = await request<{ board_column: BoardColumn }>(`/api/boards/${boardId}/columns`, {
    method: 'POST',
    body: { title, color: color || undefined },
  })

  return data.board_column
}

export async function updateColumn(
  boardId: number,
  columnId: number,
  title: string,
  color?: string,
): Promise<BoardColumn> {
  const data = await request<{ board_column: BoardColumn }>(
    `/api/boards/${boardId}/columns/${columnId}`,
    { method: 'POST', body: { title, color: color || undefined } },
  )

  return data.board_column
}

export async function deleteColumn(boardId: number, columnId: number): Promise<void> {
  await request(`/api/boards/${boardId}/columns/${columnId}/delete`, { method: 'POST' })
}

export async function moveColumn(
  boardId: number,
  columnId: number,
  direction: 'left' | 'right',
): Promise<BoardColumn[]> {
  const data = await request<{ board_columns: BoardColumn[] }>(
    `/api/boards/${boardId}/columns/${columnId}/move`,
    { method: 'POST', body: { direction } },
  )

  return data.board_columns
}

export async function getCards(boardId: number, columnId: number): Promise<Card[]> {
  const data = await request<{ cards: Card[] }>(`/api/boards/${boardId}/columns/${columnId}/cards`)

  return data.cards
}

export async function createCard(
  boardId: number,
  columnId: number,
  input: CardInput,
): Promise<Card> {
  const data = await request<{ card: Card }>(`/api/boards/${boardId}/columns/${columnId}/cards`, {
    method: 'POST',
    body: input,
  })

  return data.card
}

export async function updateCard(
  boardId: number,
  columnId: number,
  cardId: number,
  input: CardInput,
): Promise<Card> {
  const data = await request<{ card: Card }>(
    `/api/boards/${boardId}/columns/${columnId}/cards/${cardId}`,
    { method: 'POST', body: input },
  )

  return data.card
}

export async function deleteCard(boardId: number, columnId: number, cardId: number): Promise<void> {
  await request(`/api/boards/${boardId}/columns/${columnId}/cards/${cardId}/delete`, {
    method: 'POST',
  })
}
