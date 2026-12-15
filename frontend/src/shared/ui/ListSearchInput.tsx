import { Search, X } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

export interface ListSearchInputProps {
  id: string
  label: string
  value: string
  onChange: (value: string) => void
  placeholder?: string | undefined
}

/** Text search field for list pages: search icon, clear button, label above. */
export function ListSearchInput({ id, label, value, onChange, placeholder }: ListSearchInputProps) {
  const { t } = useTranslation()

  return (
    <div className="space-y-2">
      <Label htmlFor={id}>{label}</Label>
      <div className="relative">
        <Search
          className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
          aria-hidden="true"
        />
        <Input
          id={id}
          value={value}
          placeholder={placeholder}
          className="pl-9 pr-10"
          onChange={(event) => onChange(event.target.value)}
        />
        {value !== '' ? (
          <button
            type="button"
            aria-label={t('common.clear')}
            className="absolute right-1 top-1/2 flex size-8 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            onClick={() => onChange('')}
          >
            <X className="size-4" aria-hidden="true" />
          </button>
        ) : null}
      </div>
    </div>
  )
}
