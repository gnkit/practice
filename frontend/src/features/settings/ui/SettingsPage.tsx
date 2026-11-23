import { useState } from 'react'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { toApiError } from '@/lib/api-error'
import { PageHeader } from '@/shared/ui/PageHeader'
import { changedSettings, valueOf, type SettingField } from '../api/settingsApi'
import { useSettings, useUpdateSettings } from '../model/useSettings'

function FieldInput({
  field,
  value,
  disabled,
  onChange,
}: {
  field: SettingField
  value: unknown
  disabled: boolean
  onChange: (value: unknown) => void
}) {
  if (field.type === 'bool') {
    return (
      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          className="size-4"
          checked={Boolean(value)}
          disabled={disabled}
          onChange={(event) => onChange(event.target.checked)}
        />
        {field.label}
      </label>
    )
  }

  const inputType = field.type === 'int' ? 'number' : 'text'

  return (
    <div className="space-y-2">
      <Label htmlFor={`setting-${field.key}`}>{field.label}</Label>
      <Input
        id={`setting-${field.key}`}
        type={inputType}
        value={String(value ?? '')}
        disabled={disabled}
        onChange={(event) =>
          onChange(field.type === 'int' ? Number(event.target.value) : event.target.value)
        }
      />
    </div>
  )
}

export function SettingsPage() {
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], 'settings.manage')

  const { groups, isLoading, error, refetch } = useSettings()
  const mutation = useUpdateSettings()

  const [changes, setChanges] = useState<Record<string, unknown>>({})
  const [saveError, setSaveError] = useState<string | null>(null)

  const payload = changedSettings(groups, changes)
  const dirty = Object.keys(payload).length > 0

  const save = async () => {
    setSaveError(null)

    try {
      await mutation.mutateAsync(payload)
      setChanges({})
      toast.success('Настройки сохранены.')
    } catch (failure) {
      setSaveError(toApiError(failure).message)
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Настройки"
        description="Параметры, которые можно менять без выпуска новой версии."
      />

      {error ? (
        <Alert variant="destructive">
          <div className="flex items-center justify-between gap-3">
            <span>{error.message}</span>
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                void refetch()
              }}
            >
              Повторить
            </Button>
          </div>
        </Alert>
      ) : null}

      {saveError ? <Alert variant="destructive">{saveError}</Alert> : null}

      {dirty ? (
        <Alert>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <span>Несохранённых изменений: {Object.keys(payload).length}</span>
            <div className="flex gap-2">
              <Button variant="outline" size="sm" onClick={() => setChanges({})}>
                Сбросить
              </Button>
              <Button size="sm" disabled={mutation.isPending} onClick={() => void save()}>
                {mutation.isPending ? <Spinner /> : null}
                Сохранить
              </Button>
            </div>
          </div>
        </Alert>
      ) : null}

      {isLoading ? (
        <div className="flex items-center gap-2 py-8 text-sm text-muted-foreground">
          <Spinner />
          Загрузка…
        </div>
      ) : (
        groups.map((group) => (
          <Card key={group.key}>
            <CardHeader>
              <CardTitle>{group.label}</CardTitle>
              <CardDescription>
                Изменения применяются сразу после сохранения.
              </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-5 sm:grid-cols-2">
              {group.settings.map((field) => (
                <div key={field.key} className="space-y-1">
                  <FieldInput
                    field={field}
                    value={valueOf(field, changes)}
                    disabled={!canManage}
                    onChange={(value) =>
                      setChanges((previous) => ({ ...previous, [field.key]: value }))
                    }
                  />
                  {field.hint ? (
                    <p className="text-xs text-muted-foreground">{field.hint}</p>
                  ) : null}
                  <p className="font-mono text-[11px] text-muted-foreground">{field.key}</p>
                </div>
              ))}
            </CardContent>
          </Card>
        ))
      )}

      {!canManage ? (
        <p className="text-sm text-muted-foreground">
          У вашей роли нет права изменять настройки.
        </p>
      ) : null}
    </div>
  )
}
