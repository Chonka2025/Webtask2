import { useCallback, useEffect, useState } from 'react'
import type { SubmitEvent } from 'react'
import { Link, useParams } from 'react-router'
import { ApiError, formatRequestError } from '../../shared/lib/api'
import {
  createCard,
  createColumn,
  deleteCard,
  deleteColumn,
  getBoards,
  getCards,
  getColumns,
  updateCard,
  updateColumn,
} from '../../shared/lib/api/boards'
import { useAuth } from '../../shared/lib/auth'
import type { Board, BoardColumn, Card } from '../../shared/types'
import { Alert, Button } from '../../shared/ui'

type ColumnState = {
  column: BoardColumn
  cards: Card[]
}

type EditingCard = {
  columnId: number
  cardId: number
}

function requestError(error: unknown): string {
  return error instanceof ApiError
    ? formatRequestError(error)
    : 'Не удалось выполнить запрос. Попробуйте ещё раз'
}

export function BoardPage() {
  const { boardId } = useParams()
  const { user } = useAuth()

  const [board, setBoard] = useState<Board | null>(null)
  const [columns, setColumns] = useState<ColumnState[]>([])
  const [error, setError] = useState('')
  const [isLoading, setIsLoading] = useState(true)

  const [columnTitle, setColumnTitle] = useState('')
  const [isAddingColumn, setIsAddingColumn] = useState(false)

  const [cardTitles, setCardTitles] = useState<Record<number, string>>({})

  const [editingColumnId, setEditingColumnId] = useState<number | null>(null)
  const [editingColumnTitle, setEditingColumnTitle] = useState('')

  const [editingCard, setEditingCard] = useState<EditingCard | null>(null)
  const [editTitle, setEditTitle] = useState('')
  const [editContent, setEditContent] = useState('')

  const numericId = Number(boardId)
  const boardKey = Number.isInteger(numericId) && numericId > 0 ? numericId : null

  const load = useCallback(async () => {
    if (boardKey === null) {
      setError('Некорректный адрес доски')
      setIsLoading(false)
      return
    }

    try {
      const [boards, boardColumns] = await Promise.all([getBoards(), getColumns(boardKey)])
      const found = boards.find((item) => item.board_id === boardKey) ?? null

      if (found === null) {
        setError('Доска не найдена или недоступна')
        setBoard(null)
        setColumns([])
        return
      }

      const withCards = await Promise.all(
        boardColumns.map(async (column) => ({
          column,
          cards: await getCards(boardKey, column.column_id),
        })),
      )

      setBoard(found)
      setColumns(withCards)
      setError('')
    } catch (loadError) {
      setError(requestError(loadError))
    } finally {
      setIsLoading(false)
    }
  }, [boardKey])

  useEffect(() => {
    // Загрузка асинхронная: setState происходит после ответа API, а не на рендере.
    // oxlint-disable-next-line react/set-state-in-effect
    void load()
  }, [load])

  const canEdit = board !== null && user !== null && board.owner_user_id === user.user_id

  const replaceColumn = (updated: BoardColumn) => {
    setColumns((previous) =>
      previous.map((item) =>
        item.column.column_id === updated.column_id ? { ...item, column: updated } : item,
      ),
    )
  }

  const submitColumn = async (event: SubmitEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (boardKey === null || columnTitle.trim() === '') {
      return
    }

    setIsAddingColumn(true)
    try {
      const column = await createColumn(boardKey, columnTitle.trim())
      setColumns((previous) => [...previous, { column, cards: [] }])
      setColumnTitle('')
      setError('')
    } catch (submitError) {
      setError(requestError(submitError))
    } finally {
      setIsAddingColumn(false)
    }
  }

  const startColumnEdit = (column: BoardColumn) => {
    setEditingColumnId(column.column_id)
    setEditingColumnTitle(column.title)
  }

  const saveColumn = async (event: SubmitEvent<HTMLFormElement>, columnId: number) => {
    event.preventDefault()
    if (boardKey === null || editingColumnTitle.trim() === '') {
      return
    }

    try {
      replaceColumn(await updateColumn(boardKey, columnId, editingColumnTitle.trim()))
      setEditingColumnId(null)
      setError('')
    } catch (saveError) {
      setError(requestError(saveError))
    }
  }

  const removeColumn = async (column: BoardColumn) => {
    if (boardKey === null) {
      return
    }

    if (!window.confirm(`Удалить колонку «${column.title}» вместе с карточками?`)) {
      return
    }

    try {
      await deleteColumn(boardKey, column.column_id)
      setColumns((previous) =>
        previous.filter((item) => item.column.column_id !== column.column_id),
      )
      setError('')
    } catch (removeError) {
      setError(requestError(removeError))
    }
  }

  const submitCard = async (event: SubmitEvent<HTMLFormElement>, columnId: number) => {
    event.preventDefault()
    if (boardKey === null) {
      return
    }

    const title = (cardTitles[columnId] ?? '').trim()
    if (title === '') {
      return
    }

    try {
      const card = await createCard(boardKey, columnId, { title })
      setColumns((previous) =>
        previous.map((item) =>
          item.column.column_id === columnId ? { ...item, cards: [...item.cards, card] } : item,
        ),
      )
      setCardTitles((previous) => ({ ...previous, [columnId]: '' }))
      setError('')
    } catch (submitError) {
      setError(requestError(submitError))
    }
  }

  const startCardEdit = (card: Card) => {
    setEditingCard({ columnId: card.column_id, cardId: card.card_id })
    setEditTitle(card.title)
    setEditContent(card.content ?? '')
  }

  const saveCard = async (event: SubmitEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (boardKey === null || editingCard === null || editTitle.trim() === '') {
      return
    }

    try {
      const card = await updateCard(boardKey, editingCard.columnId, editingCard.cardId, {
        title: editTitle.trim(),
        content: editContent,
      })

      setColumns((previous) =>
        previous.map((item) =>
          item.column.column_id === editingCard.columnId
            ? {
                ...item,
                cards: item.cards.map((current) =>
                  current.card_id === card.card_id ? card : current,
                ),
              }
            : item,
        ),
      )
      setEditingCard(null)
      setError('')
    } catch (saveError) {
      setError(requestError(saveError))
    }
  }

  const removeCard = async (columnId: number, card: Card) => {
    if (boardKey === null) {
      return
    }

    if (!window.confirm(`Удалить карточку «${card.title}»?`)) {
      return
    }

    try {
      await deleteCard(boardKey, columnId, card.card_id)
      setColumns((previous) =>
        previous.map((item) =>
          item.column.column_id === columnId
            ? { ...item, cards: item.cards.filter((current) => current.card_id !== card.card_id) }
            : item,
        ),
      )
      setError('')
    } catch (removeError) {
      setError(requestError(removeError))
    }
  }

  if (isLoading) {
    return <p className="py-16 text-center text-slate-500">Загрузка доски…</p>
  }

  if (board === null) {
    return (
      <div className="flex flex-col items-center gap-4 py-16 text-center">
        <h1 className="text-2xl font-semibold text-slate-900">Доска недоступна</h1>
        <p className="text-slate-600">{error || 'Такой доски нет или у вас нет к ней доступа.'}</p>
        <Link to="/boards" className="font-medium text-indigo-600 hover:text-indigo-700">
          К списку досок
        </Link>
      </div>
    )
  }

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <Link to="/boards" className="text-sm font-medium text-indigo-600 hover:text-indigo-700">
            ← Все доски
          </Link>
          <h1 className="mt-2 text-2xl font-semibold text-slate-900">{board.title}</h1>
          <p className="mt-1 text-slate-600">
            {canEdit
              ? 'Вы можете менять колонки и карточки этой доски.'
              : 'Публичная доска: доступна только для просмотра.'}
          </p>
        </div>

        {board.is_public && (
          <span className="rounded-full bg-emerald-50 px-3 py-1 text-sm font-medium text-emerald-700">
            публичная
          </span>
        )}
      </div>

      <Alert message={error} />

      {canEdit && (
        <form
          className="flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
          onSubmit={submitColumn}
        >
          <div className="flex min-w-64 flex-1 flex-col gap-1">
            <label htmlFor="column-title" className="text-sm font-medium text-slate-700">
              Новая колонка
            </label>
            <input
              id="column-title"
              value={columnTitle}
              onChange={(event) => setColumnTitle(event.target.value)}
              placeholder="Например, В работе"
              className="rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
            />
          </div>
          <Button type="submit" isLoading={isAddingColumn} disabled={columnTitle.trim() === ''}>
            Добавить колонку
          </Button>
        </form>
      )}

      {columns.length === 0 ? (
        <div className="rounded-lg border border-dashed border-slate-300 bg-white p-10 text-center text-slate-500">
          В этой доске пока нет колонок.
        </div>
      ) : (
        <div className="flex items-start gap-4 overflow-x-auto pb-4">
          {columns.map(({ column, cards }) => (
            <section
              key={column.column_id}
              className="flex w-80 shrink-0 flex-col gap-3 rounded-lg border border-slate-200 bg-white p-3 shadow-sm"
            >
              <header className="flex items-center justify-between gap-2">
                {editingColumnId === column.column_id ? (
                  <form
                    className="flex flex-1 items-center gap-2"
                    onSubmit={(event) => {
                      void saveColumn(event, column.column_id)
                    }}
                  >
                    <input
                      value={editingColumnTitle}
                      onChange={(event) => setEditingColumnTitle(event.target.value)}
                      className="min-w-0 flex-1 rounded-md border border-slate-300 px-2 py-1 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                    />
                    <Button type="submit" className="px-2 py-1 text-xs">
                      ОК
                    </Button>
                  </form>
                ) : (
                  <h2 className="truncate text-sm font-semibold uppercase tracking-wide text-slate-600">
                    {column.title}
                  </h2>
                )}

                {canEdit && editingColumnId !== column.column_id && (
                  <div className="flex items-center gap-1">
                    <button
                      type="button"
                      onClick={() => startColumnEdit(column)}
                      className="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                      title="Переименовать колонку"
                    >
                      ✎
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        void removeColumn(column)
                      }}
                      className="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600"
                      title="Удалить колонку"
                    >
                      ×
                    </button>
                  </div>
                )}
              </header>

              <div className="flex flex-col gap-2">
                {cards.length === 0 ? (
                  <p className="rounded-md border border-dashed border-slate-200 px-2 py-4 text-center text-xs text-slate-400">
                    Карточек нет
                  </p>
                ) : (
                  cards.map((card) =>
                    editingCard !== null &&
                    editingCard.cardId === card.card_id &&
                    editingCard.columnId === column.column_id ? (
                      <form
                        key={card.card_id}
                        className="flex flex-col gap-2 rounded-md border border-indigo-200 bg-indigo-50/40 p-2"
                        onSubmit={(event) => {
                          void saveCard(event)
                        }}
                      >
                        <input
                          value={editTitle}
                          onChange={(event) => setEditTitle(event.target.value)}
                          className="rounded-md border border-slate-300 px-2 py-1 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                        />
                        <textarea
                          value={editContent}
                          onChange={(event) => setEditContent(event.target.value)}
                          rows={3}
                          placeholder="Описание"
                          className="rounded-md border border-slate-300 px-2 py-1 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                        />
                        <div className="flex gap-2">
                          <Button type="submit" className="px-2 py-1 text-xs">
                            Сохранить
                          </Button>
                          <Button
                            type="button"
                            variant="secondary"
                            className="px-2 py-1 text-xs"
                            onClick={() => setEditingCard(null)}
                          >
                            Отмена
                          </Button>
                        </div>
                      </form>
                    ) : (
                      <article
                        key={card.card_id}
                        className="rounded-md border border-slate-200 bg-slate-50 p-2"
                        style={
                          card.color === null
                            ? undefined
                            : { borderLeft: `4px solid #${card.color}` }
                        }
                      >
                        <div className="flex items-start justify-between gap-2">
                          <h3 className="text-sm font-medium text-slate-900">{card.title}</h3>

                          {canEdit && (
                            <div className="flex items-center gap-1">
                              <button
                                type="button"
                                onClick={() => startCardEdit(card)}
                                className="rounded p-1 text-slate-400 hover:bg-white hover:text-slate-700"
                                title="Редактировать карточку"
                              >
                                ✎
                              </button>
                              <button
                                type="button"
                                onClick={() => {
                                  void removeCard(column.column_id, card)
                                }}
                                className="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                title="Удалить карточку"
                              >
                                ×
                              </button>
                            </div>
                          )}
                        </div>

                        {card.content && (
                          <p className="mt-1 whitespace-pre-wrap text-sm text-slate-600">
                            {card.content}
                          </p>
                        )}
                      </article>
                    ),
                  )
                )}
              </div>

              {canEdit && (
                <form
                  className="flex flex-col gap-2 border-t border-slate-100 pt-3"
                  onSubmit={(event) => {
                    void submitCard(event, column.column_id)
                  }}
                >
                  <input
                    value={cardTitles[column.column_id] ?? ''}
                    onChange={(event) =>
                      setCardTitles((previous) => ({
                        ...previous,
                        [column.column_id]: event.target.value,
                      }))
                    }
                    placeholder="Новая карточка"
                    className="rounded-md border border-slate-300 px-2 py-1 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                  />
                  <Button
                    type="submit"
                    variant="secondary"
                    className="px-2 py-1 text-xs"
                    disabled={(cardTitles[column.column_id] ?? '').trim() === ''}
                  >
                    + Добавить карточку
                  </Button>
                </form>
              )}
            </section>
          ))}
        </div>
      )}
    </div>
  )
}
