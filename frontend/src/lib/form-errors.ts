import type { FieldValues, Path, UseFormSetError } from 'react-hook-form'
import type { ApiError } from './api-error'

/**
 * Copies Laravel validation errors (`errors: { field: [message] }`) onto RHF fields.
 * Returns the fields that were mapped, so callers can fall back to a toast.
 */
export function applyFieldErrors<T extends FieldValues>(
  error: ApiError,
  setError: UseFormSetError<T>,
  knownFields: readonly Path<T>[],
): string[] {
  const mapped: string[] = []

  for (const [field, messages] of Object.entries(error.errors ?? {})) {
    const message = messages[0]

    if (!message || !knownFields.includes(field as Path<T>)) {
      continue
    }

    setError(field as Path<T>, { type: 'server', message })
    mapped.push(field)
  }

  return mapped
}
