import { useCallback, useEffect, useState } from 'react'
import type { SubmitEvent } from 'react'
import { Link } from 'react-router'
import { ApiError, formatRequestError } from '../../shared/lib/api'
import { createBoard, deleteBoard, getBoards } from '../../shared/lib/api/boards'
import { useAuth } from '../../shared/lib/auth'
import type { Board } from '../../shared/types'
import { Alert, Button } from '../../shared/ui'

function requestError(error: unknown): string {
  return error instanceof ApiError
    ? formatRequestError(error)
    : 'Не удалось выполнить запрос. Попробуйте ещё раз'
}

export function BoardsPage() {
  const { user } = useAuth()
  const [boards, setBoards] = useState<Board[]>([])
  const [title, setTitle] = useState('')
  const [isPublic, setIsPublic] = useState(false)
  const [error, setError] = useState('')
  const [isLoading, setIsLoading] = useState(true)
  const [isSubmitting, setIsSubmitting] = useState(false)

  const load = useCallback(async () => {
    try {
      setBoards(await getBoards())
      setError('')
    } catch (loadError) {
      setError(requestError(loadError))
    } finally {
      setIsLoading(false)
    }
  }, [])

  useEffect(() => {
    // Загрузка асинхронная: setState происходит после ответа API, а не на рендере.
    // oxlint-disable-next-line react/set-state-in-effect
    void load()
  }, [load])

  const submit = async (event: SubmitEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setIsSubmitting(true)

    try {
      const board = await createBoard(title, isPublic)
      setBoards((previous) => [...previous, board])
      setTitle('')
      setIsPublic(false)
    } catch (submitError) {
      setError(requestError(submitError))
    } finally {
      setIsSubmitting(false)
    }
  }

  const remove = async (board: Board) => {
    if (!window.confirm(`Удалить доску «${board.title}» вместе с колонками и карточками?`)) {
      return
    }

    try {
      await deleteBoard(board.board_id)
      setBoards((previous) => previous.filter((item) => item.board_id !== board.board_id))
      setError('')
    } catch (removeError) {
      setError(requestError(removeError))
    }
  }

  return (
    <div className="flex flex-col gap-6">
      <div>
        <h1 className="text-2xl font-semibold text-slate-900">Мои доски</h1>
        <p className="mt-1 text-slate-600">
          Создавайте доски, открывайте их и работайте с колонками и карточками.
        </p>
      </div>

      <form
        className="flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
        onSubmit={submit}
      >
        <div className="flex min-w-64 flex-1 flex-col gap-1">
          <label htmlFor="board-title" className="text-sm font-medium text-slate-700">
            Новая доска
          </label>
          <input
            id="board-title"
            value={title}
            onChange={(event) => setTitle(event.target.value)}
            placeholder="Например, Учебный проект"
            className="rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
          />
        </div>

        <label className="flex items-center gap-2 pb-2 text-sm text-slate-700">
          <input
            type="checkbox"
            checked={isPublic}
            onChange={(event) => setIsPublic(event.target.checked)}
            className="size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
          />
          Публичная
        </label>

        <Button type="submit" isLoading={isSubmitting} disabled={title.trim() === ''}>
          Создать
        </Button>
      </form>

      <Alert message={error} />

      {isLoading ? (
        <p className="py-8 text-center text-slate-500">Загрузка досок…</p>
      ) : boards.length === 0 ? (
        <div className="rounded-lg border border-dashed border-slate-300 bg-white p-10 text-center text-slate-500">
          Досок пока нет. Создайте первую.
        </div>
      ) : (
        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {boards.map((board) => {
            const isOwner = user !== null && board.owner_user_id === user.user_id

            return (
              <li
                key={board.board_id}
                className="flex flex-col justify-between gap-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
              >
                <div>
                  <div className="flex items-start justify-between gap-2">
                    <Link
                      to={`/boards/${board.board_id}`}
                      className="text-lg font-medium text-slate-900 hover:text-indigo-600"
                    >
                      {board.title}
                    </Link>

                    {board.is_public && (
                      <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">
                        публичная
                      </span>
                    )}
                  </div>

                  <p className="mt-1 text-sm text-slate-500">
                    {isOwner ? 'Ваша доска' : 'Доска другого пользователя'}
                  </p>
                </div>

                <div className="flex items-center gap-2">
                  <Link
                    to={`/boards/${board.board_id}`}
                    className="text-sm font-medium text-indigo-600 hover:text-indigo-700"
                  >
                    Открыть
                  </Link>

                  {isOwner && (
                    <Button
                      variant="secondary"
                      className="ml-auto px-3 py-1 text-xs"
                      onClick={() => {
                        void remove(board)
                      }}
                    >
                      Удалить
                    </Button>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}
