import { useQuery } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { loadInstitutionOptions } from '../model/remoteOptions'

export interface SelectedInstitution {
  id: number
  name: string
}

export interface InstitutionMultiSelectProps {
  id: string
  label: string
  selected: SelectedInstitution[]
  onChange: (next: SelectedInstitution[]) => void
  placeholder: string
  disabled?: boolean | undefined
}

/**
 * Practice place picker: search the `institutions` reference, keep several
 * places as chips, and let the document store them as newline-separated text.
 */
export function InstitutionMultiSelect({
  id,
  label,
  selected,
  onChange,
  placeholder,
  disabled = false,
}: InstitutionMultiSelectProps) {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')

  useEffect(() => {
    const timer = setTimeout(() => setQuery(search.trim()), 300)

    return () => clearTimeout(timer)
  }, [search])

  const result = useQuery({
    queryKey: ['institution-multi', query],
    queryFn: () => loadInstitutionOptions(query),
    retry: false,
    enabled: !disabled,
    placeholderData: (previous) => previous,
  })

  const selectedIds = new Set(selected.map((item) => item.id))
  const options = (result.data ?? []).filter((option) => !selectedIds.has(option.id))

  const add = (option: { id: number; label: string }) => {
    onChange([...selected, { id: option.id, name: option.label }])
    setSearch('')
    setQuery('')
  }

  const remove = (institutionId: number) => {
    onChange(selected.filter((item) => item.id !== institutionId))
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

      {selected.length > 0 ? (
        <ul className="mt-2 flex flex-wrap gap-1">
          {selected.map((institution) => (
            <li
              key={institution.id}
              className="flex items-center gap-1 rounded-md border bg-muted px-2 py-1 text-xs font-normal"
            >
              <span>{institution.name}</span>
              {!disabled ? (
                <button
                  type="button"
                  aria-label={t('common.removeItem', { name: institution.name })}
                  className="text-muted-foreground hover:text-foreground"
                  onClick={() => remove(institution.id)}
                >
                  ×
                </button>
              ) : null}
            </li>
          ))}
        </ul>
      ) : null}

      {!disabled && query.trim().length >= 2 ? (
        <div className="mt-1 max-h-40 overflow-auto rounded-md border">
          {result.isLoading ? <Spinner /> : null}
          <ul>
            {options.slice(0, 20).map((option) => (
              <li key={option.id}>
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  className="w-full justify-start text-left text-xs font-normal"
                  onClick={() => add(option)}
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
