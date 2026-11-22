import { zodResolver } from '@hookform/resolvers/zod'
import { useEffect, useState } from 'react'
import { useForm, type FieldValues, type Path, type Resolver } from 'react-hook-form'
import { toast } from 'sonner'
import type { z } from 'zod'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { FieldError } from '@/components/ui/field-error'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import { applyFieldErrors } from '@/lib/form-errors'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import type { NamedEntity, ReferenceResource } from '../api/referenceApi'
import {
  useCreateReference,
  useDeleteReference,
  useReferenceList,
  useUpdateReference,
} from '../model/useReference'

export interface ReferenceField {
  name: string
  label: string
  type?: 'text' | 'number' | 'select'
  options?: { value: string; label: string }[]
  placeholder?: string
  hint?: string
  required?: boolean
}

export interface ParentFilter {
  key: string
  label: string
  options: { value: string; label: string }[]
}

export interface ReferencePageProps<T extends NamedEntity> {
  resource: ReferenceResource
  title: string
  description: string
  entityLabel: string
  createLabel: string
  columns: DataColumn<T>[]
  fields: ReferenceField[]
  schema: z.ZodType<unknown, FieldValues>
  emptyValues: FieldValues
  toValues: (row: T) => FieldValues
  canWrite: boolean
  parentFilter?: ParentFilter
  emptyDescription: string
}

export function ReferencePage<T extends NamedEntity>({
  resource,
  title,
  description,
  entityLabel,
  createLabel,
  columns,
  fields,
  schema,
  emptyValues,
  toValues,
  canWrite,
  parentFilter,
  emptyDescription,
}: ReferencePageProps<T>) {
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [parentValue, setParentValue] = useState('')
  const [dialogOpen, setDialogOpen] = useState(false)
  const [editing, setEditing] = useState<T | null>(null)
  const [formError, setFormError] = useState<string | null>(null)
  const [deleting, setDeleting] = useState<T | null>(null)
  const [deleteError, setDeleteError] = useState<string | null>(null)

  useEffect(() => {
    const timer = setTimeout(() => {
      setQuery(search)
      setPage(1)
    }, 300)

    return () => clearTimeout(timer)
  }, [search])

  const filter = parentFilter && parentValue !== '' ? { [parentFilter.key]: parentValue } : undefined

  const { rows, meta, isLoading, error, refetch } = useReferenceList<T>(resource, {
    page,
    q: query || undefined,
    filter,
  })

  const createMutation = useCreateReference<T>(resource)
  const updateMutation = useUpdateReference<T>(resource)
  const deleteMutation = useDeleteReference(resource)

  // Each page passes its own schema; the generic form values stay untyped
  // because the page owns the concrete shape.
  const resolver = zodResolver(schema) as unknown as Resolver<FieldValues>

  const form = useForm<FieldValues>({
    resolver,
    defaultValues: emptyValues,
  })

  const fieldNames = fields.map((field) => field.name) as Path<FieldValues>[]

  const openCreate = () => {
    setEditing(null)
    setFormError(null)
    form.reset(emptyValues)
    setDialogOpen(true)
  }

  const openEdit = (row: T) => {
    setEditing(row)
    setFormError(null)
    form.reset(toValues(row))
    setDialogOpen(true)
  }

  const closeDialog = () => {
    setDialogOpen(false)
    setEditing(null)
    setFormError(null)
    form.reset(emptyValues)
  }

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      if (editing) {
        await updateMutation.mutateAsync({ id: editing.id, payload: values })
        toast.success('Изменения сохранены.')
      } else {
        await createMutation.mutateAsync(values)
        toast.success(`${entityLabel} создан(а).`)
      }

      closeDialog()
    } catch (submitError) {
      const apiError = toApiError(submitError)
      applyFieldErrors(apiError, form.setError, fieldNames)
      setFormError(apiError.message)
    }
  })

  const confirmDelete = async () => {
    if (!deleting) {
      return
    }

    setDeleteError(null)

    try {
      await deleteMutation.mutateAsync(deleting.id)
      toast.success(`${entityLabel} удалён(а).`)
      setDeleting(null)
    } catch (deleteFailure) {
      setDeleteError(toApiError(deleteFailure).message)
    }
  }

  const tableColumns: DataColumn<T>[] = [...columns]

  if (canWrite) {
    tableColumns.push({
      key: 'actions',
      header: '',
      className: 'text-right',
      render: (row) => (
        <div className="flex justify-end gap-2">
          <Button variant="outline" size="sm" onClick={() => openEdit(row)}>
            Изменить
          </Button>
          <Button variant="ghost" size="sm" onClick={() => setDeleting(row)}>
            Удалить
          </Button>
        </div>
      ),
    })
  }

  const isSubmitting = form.formState.isSubmitting

  return (
    <div className="space-y-6">
      <PageHeader
        title={title}
        description={description}
        actions={
          canWrite ? <Button onClick={openCreate}>{createLabel}</Button> : null
        }
      />

      <div className="flex flex-wrap items-end gap-3">
        <div className="w-full max-w-sm space-y-2">
          <Label htmlFor="reference-search">Поиск</Label>
          <Input
            id="reference-search"
            value={search}
            placeholder="Название…"
            onChange={(event) => setSearch(event.target.value)}
          />
        </div>

        {parentFilter ? (
          <div className="w-full max-w-sm space-y-2">
            <Label htmlFor="reference-parent">{parentFilter.label}</Label>
            <Select
              id="reference-parent"
              value={parentValue}
              onChange={(event) => {
                setParentValue(event.target.value)
                setPage(1)
              }}
            >
              <option value="">Все</option>
              {parentFilter.options.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
          </div>
        ) : null}
      </div>

      <DataTable<T>
        columns={tableColumns}
        rows={rows}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        error={error?.message ?? null}
        meta={meta}
        onPageChange={setPage}
        onRetry={() => {
          void refetch()
        }}
        emptyTitle="Записей нет"
        emptyDescription={emptyDescription}
      />

      <Dialog open={dialogOpen} onOpenChange={(open) => (open ? setDialogOpen(true) : closeDialog())}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? `Изменить: ${editing.name}` : createLabel}</DialogTitle>
            <DialogDescription>
              Поля с названием заполняются на русском языке, остальные языки опциональны.
            </DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={onSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            {fields.map((field) => {
              const fieldError = form.formState.errors[field.name]
              const message = typeof fieldError?.message === 'string' ? fieldError.message : undefined

              return (
                <div key={field.name} className="space-y-2">
                  <Label htmlFor={`reference-${field.name}`}>{field.label}</Label>

                  {field.type === 'select' ? (
                    <Select
                      id={`reference-${field.name}`}
                      aria-invalid={Boolean(fieldError)}
                      {...form.register(field.name)}
                    >
                      {field.required ? null : <option value="">Не выбрано</option>}
                      {(field.options ?? []).map((option) => (
                        <option key={option.value} value={option.value}>
                          {option.label}
                        </option>
                      ))}
                    </Select>
                  ) : (
                    <Input
                      id={`reference-${field.name}`}
                      type={field.type === 'number' ? 'number' : 'text'}
                      placeholder={field.placeholder}
                      aria-invalid={Boolean(fieldError)}
                      {...form.register(field.name)}
                    />
                  )}

                  {field.hint ? (
                    <p className="text-xs text-muted-foreground">{field.hint}</p>
                  ) : null}

                  <FieldError message={message} />
                </div>
              )
            })}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={closeDialog}>
                Отмена
              </Button>
              <Button type="submit" disabled={isSubmitting}>
                {isSubmitting ? <Spinner /> : null}
                Сохранить
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <ConfirmDialog
        open={deleting !== null}
        onOpenChange={(open) => {
          if (!open) {
            setDeleting(null)
            setDeleteError(null)
          }
        }}
        title={`Удалить запись?`}
        description={`${entityLabel} «${deleting?.name ?? ''}» будет скрыт(а) из списков.`}
        isPending={deleteMutation.isPending}
        errorMessage={deleteError ?? undefined}
        onConfirm={() => {
          void confirmDelete()
        }}
      />
    </div>
  )
}
