import { useQuery } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import type { RemoteOption } from './RemoteSelect'

export interface SearchSelectProps {
  id: string
  label: string
  value: string
  onChange: (value: string) => void
  load: (search: string) => Promise<RemoteOption[]>
  queryKey: string
  placeholder: string
  disabled?: boolean | undefined
  initialLabel?: string | undefined
}

/**
 * Single-choice search field in the same shape as the multi-select place
 * picker: results appear only after two typed characters, the choice is shown
 * as a removable chip, and no permanent option list eats vertical space.
 */
export function SearchSelect({
  id,
  label,
  value,
  onChange,
  load,
  queryKey,
  placeholder,
  disabled = false,
  initialLabel,
}: SearchSelectProps) {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [selectedLabel, setSelectedLabel] = useState<string | null>(initialLabel ?? null)

  useEffect(() => {
    const timer = setTimeout(() => setQuery(search.trim()), 300)

    return () => clearTimeout(timer)
  }, [search])

  const result = useQuery({
    queryKey: ['search-select', queryKey, query],
    queryFn: () => load(query),
    retry: false,
    enabled: !disabled && query.length >= 2,
    placeholderData: (previous) => previous,
  })

  const options = result.data ?? []
  const showResults = !disabled && query.length >= 2

  const choose = (option: RemoteOption) => {
    onChange(String(option.id))
    setSelectedLabel(option.label)
    setSearch('')
    setQuery('')
  }

  const clear = () => {
    onChange('')
    setSelectedLabel(null)
    setSearch('')
    setQuery('')
  }

  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      <Input
        id={id}
        aria-label={t('common.searchIn', { field: label })}
        value={search}
        placeholder={placeholder}
        disabled={disabled}
        onChange={(event) => setSearch(event.target.value)}
      />

      {value !== '' && selectedLabel !== null ? (
        <div className="mt-2 flex items-center gap-1">
          <span className="flex items-center gap-1 rounded-md border bg-muted px-2 py-1 text-xs font-normal">
            <span>{selectedLabel}</span>
            {!disabled ? (
              <button
                type="button"
                aria-label={t('common.clear')}
                className="text-muted-foreground hover:text-foreground"
                onClick={clear}
              >
                ×
              </button>
            ) : null}
          </span>
        </div>
      ) : null}

      {showResults ? (
        <div className="relative mt-1 max-h-40 overflow-auto rounded-md border">
          {result.isPending ? (
            <span className="flex justify-center p-2">
              <Spinner />
            </span>
          ) : null}
          {result.isError ? (
            <p className="p-2 text-xs text-destructive">{t('common.loadListFailed')}</p>
          ) : null}
          <ul>
            {options.map((option) => (
              <li key={option.id}>
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  className="w-full justify-start text-left text-xs font-normal"
                  onClick={() => choose(option)}
                >
                  {option.label}
                </Button>
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </div>
  )
}
