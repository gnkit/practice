import { useQuery } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'

export interface RemoteOption {
  id: number
  label: string
}

export interface RemoteSelectProps {
  id: string
  label: string
  value: string
  onChange: (value: string, label?: string | null) => void
  load: (search: string) => Promise<RemoteOption[]>
  queryKey: string
  placeholder: string
  disabled?: boolean | undefined
  initialLabel?: string | undefined
}

/**
 * Native select backed by a debounced server search. The first page is enough
 * for the common case; typing narrows the server query instead of loading the
 * whole reference table.
 */
export function RemoteSelect({
  id,
  label,
  value,
  onChange,
  load,
  queryKey,
  placeholder,
  disabled = false,
  initialLabel,
}: RemoteSelectProps) {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [selected, setSelected] = useState<{ value: string; label: string } | null>(null)

  useEffect(() => {
    const timer = setTimeout(() => setQuery(search.trim()), 300)

    return () => clearTimeout(timer)
  }, [search])

  const result = useQuery({
    queryKey: ['remote-select', queryKey, query],
    queryFn: () => load(query),
    placeholderData: (previous) => previous,
    retry: false,
    enabled: !disabled,
  })

  const options = result.data ?? []
  const selectedIsVisible = options.some((option) => String(option.id) === value)
  const displayLabel = selected?.value === value ? selected.label : (initialLabel ?? null)

  return (
    <div className="space-y-2">
      <Label htmlFor={`${id}-select`}>{label}</Label>

      <Input
        id={`${id}-search`}
        value={search}
        disabled={disabled}
        aria-label={t('common.searchIn', { field: label })}
        placeholder={t('common.searchPlaceholder')}
        onChange={(event) => setSearch(event.target.value)}
      />

      <div className="relative">
        <Select
          className="font-normal"
          id={`${id}-select`}
          value={value}
          disabled={disabled}
          onChange={(event) => {
            const next = event.target.value
            const selectedOption = options.find((option) => String(option.id) === next)
            setSelected(
              selectedOption === undefined ? null : { value: next, label: selectedOption.label },
            )
            onChange(next, selectedOption?.label ?? null)
          }}
        >
          <option value="">{placeholder}</option>
          {!selectedIsVisible && value !== '' && displayLabel !== null ? (
            <option value={value}>{displayLabel}</option>
          ) : null}
          {options.map((option) => (
            <option key={option.id} value={option.id}>
              {option.label}
            </option>
          ))}
        </Select>

        {result.isPending ? (
          <span className="pointer-events-none absolute right-8 top-2.5">
            <Spinner />
          </span>
        ) : null}
      </div>

      {!result.isPending && result.isError ? (
        <p className="text-xs text-destructive">{t('common.loadListFailed')}</p>
      ) : null}
    </div>
  )
}
