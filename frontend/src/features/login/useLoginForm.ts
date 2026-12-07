import { useState } from 'react'
import type { SubmitEvent } from 'react'
import { ApiError, formatParameterErrors, formatRequestError } from '../../shared/lib/api'
import { useAuth } from '../../shared/lib/auth'
import type { User } from '../../shared/types'

type LoginFormValues = {
  email: string
  password: string
}

const emptyValues: LoginFormValues = { email: '', password: '' }

/**
 * Состояние формы входа.
 *
 * Отправляет данные через useAuth().login(), ошибки API раскладывает
 * по полям (parameter_errors) или показывает общим баннером.
 */
export function useLoginForm(onSuccess: (user: User) => void) {
  const { login } = useAuth()
  const [values, setValues] = useState<LoginFormValues>(emptyValues)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)

  const setValue = (name: string, value: string) => {
    setValues((previous) => ({ ...previous, [name]: value }))
    setErrors((previous) => {
      const next = { ...previous }
      delete next[name]
      return next
    })
  }

  const submit = async (event: SubmitEvent<HTMLFormElement>) => {
    event.preventDefault()
    setFormError('')
    setErrors({})
    setIsSubmitting(true)

    try {
      const user = await login(values.email, values.password)
      onSuccess(user)
    } catch (error) {
      if (error instanceof ApiError) {
        const parameterErrors = formatParameterErrors(error.parameterErrors)
        setErrors(parameterErrors)
        setFormError(
          Object.keys(parameterErrors).length === 0
            ? formatRequestError(error)
            : 'Не удалось выполнить запрос. Попробуйте ещё раз',
        )
      } else {
        setFormError('Не удалось выполнить запрос. Попробуйте ещё раз')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return { values, errors, formError, isSubmitting, setValue, submit }
}
