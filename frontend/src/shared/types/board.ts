/**
 * Сущности доски. Поля совпадают с тем, что отдаёт JSON API
 * (app/src/Http/Controllers/Api/BoardApiController.php).
 */
export type Board = {
  board_id: number
  title: string
  owner_user_id: number
  is_public: boolean
  created_datetime: string
  updated_datetime: string | null
}

export type BoardColumn = {
  column_id: number
  board_id: number
  ordinal_position: number
  title: string
  color: string | null
}

export type Card = {
  card_id: number
  board_id: number
  column_id: number
  sort_index: number
  title: string
  content: string | null
  color: string | null
  is_archived: boolean
  created_datetime: string
  updated_datetime: string | null
}

export type CardInput = {
  title: string
  content?: string
}
