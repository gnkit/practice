import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef, useState } from 'react'
import { useForm } from 'react-hook-form'
import { toast } from 'sonner'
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
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { orderDocumentUrl, uploadOrderDocument, type OrderItem } from '../api/ordersApi'
import { orderSchema } from '../model/schemas'
import {
  ordersKeys,
  useCreateResource,
  useDeleteResource,
  useResourceList,
  useUpdateResource,
} from '../model/useOrders'

interface OrderValues {
  number: string
}

interface PeriodValue {
  starts_on: string
  ends_on: string
}

export function OrdersPage() {
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.ordersManage)
  const queryClient = useQueryClient()

  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [dialogOpen, setDialogOpen] = useState(false)
  const [editing, setEditing] = useState<OrderItem | null>(null)
  const [periods, setPeriods] = useState<PeriodValue[]>([])
  const [formError, setFormError] = useState<string | null>(null)
  const [periodsError, setPeriodsError] = useState<string | null>(null)
  const [deleting, setDeleting] = useState<OrderItem | null>(null)
  const [deleteError, setDeleteError] = useState<string | null>(null)
  const [uploadTarget, setUploadTarget] = useState<OrderItem | null>(null)
  const [uploading, setUploading] = useState(false)
  const fileInput = useRef<HTMLInputElement | null>(null)

  useEffect(() => {
    const timer = setTimeout(() => {
      setQuery(search)
      setPage(1)
    }, 300)

    return () => clearTimeout(timer)
  }, [search])

  const { rows, meta, isLoading, error, refetch } = useResourceList<OrderItem>('orders', {
    page,
    q: query || undefined,
  })

  const createMutation = useCreateResource<OrderItem>('orders')
  const updateMutation = useUpdateResource<OrderItem>('orders')
  const deleteMutation = useDeleteResource('orders')

  const form = useForm<OrderValues>({
    resolver: zodResolver(orderSchema),
    defaultValues: { number: '' },
  })

  const openCreate = () => {
    setEditing(null)
    setFormError(null)
    setPeriodsError(null)
    setPeriods([])
    form.reset({ number: '' })
    setDialogOpen(true)
  }

  const openEdit = (order: OrderItem) => {
    setEditing(order)
    setFormError(null)
    setPeriodsError(null)
    setPeriods(
      order.periods.map((period) => ({
        starts_on: period.starts_on,
        ends_on: period.ends_on,
      })),
    )
    form.reset({ number: order.number })
    setDialogOpen(true)
  }

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)
    setPeriodsError(null)

    const incomplete = periods.some(
      (period) => (period.starts_on === '') !== (period.ends_on === ''),
    )

    if (incomplete) {
      setPeriodsError('У периода должны быть обе даты.')
      return
    }

    const clean = periods.filter((period) => period.starts_on !== '' && period.ends_on !== '')

    if (clean.some((period) => period.ends_on < period.starts_on)) {
      setPeriodsError('Дата окончания периода раньше даты начала.')
      return
    }

    try {
      if (editing) {
        await updateMutation.mutateAsync({
          id: editing.id,
          payload: { number: values.number, periods: clean },
        })
        toast.success('Приказ обновлён.')
      } else {
        await createMutation.mutateAsync({ number: values.number, periods: clean })
        toast.success('Приказ создан.')
      }

      setDialogOpen(false)
    } catch (failure) {
      const apiError = toApiError(failure)
      const numberError = apiError.errors?.number?.[0]

      if (numberError) {
        form.setError('number', { type: 'server', message: numberError })
      }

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
      toast.success('Приказ удалён.')
      setDeleting(null)
    } catch (failure) {
      setDeleteError(toApiError(failure).message)
    }
  }

  const handleUpload = async (file: File) => {
    if (!uploadTarget) {
      return
    }

    setUploading(true)

    try {
      await uploadOrderDocument(uploadTarget.id, file)
      await queryClient.invalidateQueries({ queryKey: ordersKeys.all })
      toast.success('Документ загружен.')
    } catch (failure) {
      toast.error(toApiError(failure).message)
    } finally {
      setUploading(false)
      setUploadTarget(null)

      if (fileInput.current) {
        fileInput.current.value = ''
      }
    }
  }

  const columns: DataColumn<OrderItem>[] = [
    { key: 'number', header: 'Номер приказа', render: (row) => row.number },
    {
      key: 'periods',
      header: 'Периоды',
      render: (row) =>
        row.periods.length === 0
          ? '—'
          : row.periods
              .map((period) => `${formatIsoDate(period.starts_on)} — ${formatIsoDate(period.ends_on)}`)
              .join('; '),
    },
    { key: 'assignments', header: 'Назначений', render: (row) => row.assignments_count },
    {
      key: 'document',
      header: 'Документ',
      render: (row) => (row.has_document ? 'загружен' : 'нет'),
    },
  ]

  columns.push({
    key: 'actions',
    header: '',
    className: 'text-right',
    render: (row) => (
      <div className="flex flex-wrap justify-end gap-2">
        {canManage ? (
          <>
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                setUploadTarget(row)
                fileInput.current?.click()
              }}
            >
              {row.has_document ? 'Заменить' : 'Документ'}
            </Button>
            <Button variant="outline" size="sm" onClick={() => openEdit(row)}>
              Изменить
            </Button>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => {
                setDeleteError(null)
                setDeleting(row)
              }}
            >
              Удалить
            </Button>
          </>
        ) : null}
        <a className="text-sm underline" href={`/assignments?order_id=${row.id}`}>
          Назначения
        </a>
        {row.has_document ? (
          <a
            className="text-sm underline"
            href={orderDocumentUrl(row.id)}
            target="_blank"
            rel="noreferrer"
          >
            Скачать
          </a>
        ) : null}
      </div>
    ),
  })

  return (
    <div className="space-y-6">
      <PageHeader
        title="Приказы"
        description="Приказы о практике и периоды, из которых создаются дневники."
        actions={canManage ? <Button onClick={openCreate}>Добавить приказ</Button> : null}
      />

      <input
        ref={fileInput}
        type="file"
        className="hidden"
        accept=".pdf,.doc,.docx"
        onChange={(event) => {
          const file = event.target.files?.[0]

          if (file) {
            void handleUpload(file)
          }
        }}
      />

      <div className="max-w-sm space-y-2">
        <Label htmlFor="orders-search">Поиск по номеру</Label>
        <Input
          id="orders-search"
          value={search}
          onChange={(event) => setSearch(event.target.value)}
          placeholder="123-П"
        />
      </div>

      {uploading ? (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
          <Spinner />
          Загрузка документа…
        </p>
      ) : null}

      <DataTable<OrderItem>
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        error={error?.message ?? null}
        meta={meta}
        onPageChange={setPage}
        onRetry={() => {
          void refetch()
        }}
        emptyTitle="Приказов нет"
        emptyDescription="Создайте приказ, чтобы добавлять назначения."
      />

      <Dialog
        open={dialogOpen}
        onOpenChange={(next) => {
          if (!next) {
            setDialogOpen(false)
            setEditing(null)
          }
        }}
      >
        <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{editing ? 'Изменить приказ' : 'Новый приказ'}</DialogTitle>
            <DialogDescription>
              Номер, документ и периоды практики. Даты можно добавить позже.
            </DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={onSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            <div className="space-y-2">
              <Label htmlFor="order-number">Номер</Label>
              <Input id="order-number" {...form.register('number')} />
              <FieldError message={form.formState.errors.number?.message} />
            </div>

            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <p className="text-sm font-medium">Периоды практики</p>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => setPeriods((current) => [...current, { starts_on: '', ends_on: '' }])}
                >
                  Добавить период
                </Button>
              </div>

              {periods.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                  Периодов нет. Можно добавить позже.
                </p>
              ) : null}

              {periods.map((period, index) => (
                <div key={index} className="flex items-end gap-2">
                  <div className="flex-1 space-y-1">
                    <Label htmlFor={`period-start-${index}`}>С</Label>
                    <Input
                      id={`period-start-${index}`}
                      type="date"
                      value={period.starts_on}
                      onChange={(event) =>
                        setPeriods((current) =>
                          current.map((item, position) =>
                            position === index ? { ...item, starts_on: event.target.value } : item,
                          ),
                        )
                      }
                    />
                  </div>
                  <div className="flex-1 space-y-1">
                    <Label htmlFor={`period-end-${index}`}>По</Label>
                    <Input
                      id={`period-end-${index}`}
                      type="date"
                      value={period.ends_on}
                      onChange={(event) =>
                        setPeriods((current) =>
                          current.map((item, position) =>
                            position === index ? { ...item, ends_on: event.target.value } : item,
                          ),
                        )
                      }
                    />
                  </div>
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() =>
                      setPeriods((current) => current.filter((_, position) => position !== index))
                    }
                  >
                    Удалить
                  </Button>
                </div>
              ))}

              <FieldError message={periodsError ?? undefined} />
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Отмена
              </Button>
              <Button type="submit" disabled={form.formState.isSubmitting}>
                {form.formState.isSubmitting ? <Spinner /> : null}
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
        title="Удалить приказ?"
        description={`Приказ «${deleting?.number ?? ''}» будет удалён, если у него нет назначений.`}
        isPending={deleteMutation.isPending}
        errorMessage={deleteError ?? undefined}
        onConfirm={() => {
          void confirmDelete()
        }}
      />
    </div>
  )
}
