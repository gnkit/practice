import { useCallback } from 'react'
import { RemoteSelect, type RemoteOption } from '@/shared/ui/RemoteSelect'
import {
  listReference,
  type NamedEntity,
  type ReferenceResource,
} from '@/features/reference-data/api/referenceApi'

interface CodeNamedEntity extends NamedEntity {
  code?: string | null | undefined
}

export interface ReferenceSelectProps {
  id: string
  label: string
  resource: ReferenceResource
  value: string
  onChange: (value: string) => void
  placeholder: string
  filter?: Record<string, number | string | null | undefined> | undefined
  enabled?: boolean | undefined | undefined
  initialLabel?: string | undefined
  withCode?: boolean | undefined
}

/**
 * Server-searched reference picker. The first page is enough for the common
 * case; typing narrows the query instead of loading a 100-row truncation.
 */
export function ReferenceSelect({
  id,
  label,
  resource,
  value,
  onChange,
  placeholder,
  filter,
  enabled = true,
  initialLabel,
  withCode = false,
}: ReferenceSelectProps) {
  const filterKey = JSON.stringify(filter ?? {})

  const load = useCallback(
    async (search: string): Promise<RemoteOption[]> => {
      const result = await listReference<CodeNamedEntity>(resource, {
        perPage: 20,
        q: search.trim().length >= 2 ? search.trim() : undefined,
        filter,
      })

      return result.data.map((entity) => ({
        id: entity.id,
        label: withCode && entity.code ? `${entity.code} · ${entity.name}` : entity.name,
      }))
    },
    // filter is captured through its stable serialized form.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [resource, filterKey, withCode],
  )

  return (
    <RemoteSelect
      id={id}
      label={label}
      value={value}
      onChange={onChange}
      load={load}
      queryKey={`${resource}:${filterKey}`}
      placeholder={placeholder}
      disabled={!enabled}
      initialLabel={initialLabel}
    />
  )
}
