import { zodResolver } from '@hookform/resolvers/zod'
import { useEffect, useState } from 'react'
import { Controller, useForm, type FieldValues, type Path } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import type { z } from 'zod'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { DateField } from '@/components/ui/date-field'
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
import type { ReferenceEntity, ReferenceResource } from '../api/referenceApi'
import { ReferenceSelect } from './ReferenceSelect'
import {
  useCreateReference,
  useDeleteReference,
  useReferenceList,
  useUpdateReference,
} from '../model/useReference'

export interface ReferenceField {
  name: string
  label: string
  type?: 'text' | 'number' | 'date' | 'select' | 'remote' | undefined
  options?: { value: string; label: string }[] | undefined
  resource?: ReferenceResource | undefined
  dependsOn?: string[] | undefined
  withCode?: boolean | undefined
  placeholder?: string | undefined
  hint?: string | undefined
  required?: boolean | undefined
}

export interface ParentFilter {
  key: string
  label: string
  options: { value: string; label: string }[]
  resource?: ReferenceResource | undefined
}

export interface ReferencePageProps<T extends ReferenceEntity> {
  resource: ReferenceResource
  title: string
  description: string
  entityLabel: string
  createLabel: string
  columns: DataColumn<T>[]
  fields: ReferenceField[]
  schema: z.ZodType<FieldValues, FieldValues>
  emptyValues: FieldValues
  toValues: (row: T) => FieldValues
  canWrite: boolean
  canDelete?: ((row: T) => boolean) | undefined
  parentFilter?: ParentFilter | undefined
  emptyDescription: string
}

export function ReferencePage<T extends ReferenceEntity>({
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
  canDelete,
  parentFilter,
  emptyDescription,
}: ReferencePageProps<T>) {
  const { t } = useTranslation()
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
      setQuery(search.trim().length >= 2 ? search.trim() : '')
      setPage(1)
    }, 300)

    return () => clearTimeout(timer)
  }, [search])

  const filter =
    parentFilter && parentValue !== '' ? { [parentFilter.key]: parentValue } : undefined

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
  const resolver = zodResolver(schema)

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
        toast.success(t('reference.page.updatedToast'))
      } else {
        await createMutation.mutateAsync(values)
        toast.success(t('reference.page.createdToast', { entity: entityLabel }))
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
      toast.success(t('reference.page.deletedToast', { entity: entityLabel }))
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
            {t('reference.page.edit')}
          </Button>
          {!canDelete || canDelete(row) ? (
            <Button variant="ghost" size="sm" onClick={() => setDeleting(row)}>
              {t('reference.page.delete')}
            </Button>
          ) : null}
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
        actions={canWrite ? <Button onClick={openCreate}>{createLabel}</Button> : null}
      />

      <div className="flex flex-wrap items-end gap-3">
        <div className="w-full max-w-sm space-y-2">
          <Label htmlFor="reference-search">{t('reference.page.searchLabel')}</Label>
          <Input
            id="reference-search"
            value={search}
            placeholder={t('reference.page.searchPlaceholder')}
            onChange={(event) => setSearch(event.target.value)}
          />
        </div>

        {parentFilter ? (
          parentFilter.resource ? (
            <ReferenceSelect
              id="reference-parent"
              label={parentFilter.label}
              resource={parentFilter.resource}
              value={parentValue}
              onChange={(value) => {
                setParentValue(value)
                setPage(1)
              }}
              placeholder={t('common.all')}
              withCode
            />
          ) : (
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
                <option value="">{t('common.all')}</option>
                {parentFilter.options.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </Select>
            </div>
          )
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
        emptyTitle={t('reference.page.emptyTitle')}
        emptyDescription={emptyDescription}
      />

      <Dialog
        open={dialogOpen}
        onOpenChange={(open) => (open ? setDialogOpen(true) : closeDialog())}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {editing ? t('reference.page.editTitle', { name: editing.name }) : createLabel}
            </DialogTitle>
            <DialogDescription>{t('reference.page.formDescription')}</DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={onSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            {fields.map((field) => {
              const fieldError = form.formState.errors[field.name]
              const message =
                typeof fieldError?.message === 'string' ? fieldError.message : undefined

              return (
                <div key={field.name} className="space-y-2">
                  <Label htmlFor={`reference-${field.name}`}>{field.label}</Label>

                  {field.type === 'remote' && field.resource ? (
                    <ReferenceSelect
                      id={`reference-${field.name}`}
                      label={field.label}
                      resource={field.resource}
                      value={String(form.watch(field.name) ?? '')}
                      onChange={(value) =>
                        form.setValue(field.name as Path<FieldValues>, value, {
                          shouldValidate: true,
                        })
                      }
                      placeholder={
                        field.required ? t('reference.page.notSelected') : t('common.all')
                      }
                      filter={Object.fromEntries(
                        (field.dependsOn ?? []).map((key) => [
                          key,
                          // eslint-disable-next-line react-hooks/incompatible-library
                          String(form.watch(key) ?? '') || undefined,
                        ]),
                      )}
                      withCode={field.withCode}
                    />
                  ) : field.type === 'select' ? (
                    <Select
                      id={`reference-${field.name}`}
                      aria-invalid={Boolean(fieldError)}
                      {...form.register(field.name)}
                    >
                      {field.required ? null : (
                        <option value="">{t('reference.page.notSelected')}</option>
                      )}
                      {(field.options ?? []).map((option) => (
                        <option key={option.value} value={option.value}>
                          {option.label}
                        </option>
                      ))}
                    </Select>
                  ) : field.type === 'date' ? (
                    <Controller
                      control={form.control}
                      name={field.name as Path<FieldValues>}
                      render={({ field: dateField }) => (
                        <DateField
                          id={`reference-${field.name}`}
                          aria-label={field.label}
                          value={String(dateField.value ?? '')}
                          onChange={dateField.onChange}
                        />
                      )}
                    />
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
                {t('common.cancel')}
              </Button>
              <Button type="submit" disabled={isSubmitting}>
                {isSubmitting ? <Spinner /> : null}
                {t('common.save')}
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
        title={t('reference.page.deleteTitle')}
        description={t('reference.page.deleteDescription', {
          entity: entityLabel,
          name: deleting?.name ?? '',
        })}
        isPending={deleteMutation.isPending}
        errorMessage={deleteError ?? undefined}
        onConfirm={() => {
          void confirmDelete()
        }}
      />
    </div>
  )
}
