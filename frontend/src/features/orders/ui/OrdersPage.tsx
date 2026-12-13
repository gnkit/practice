import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button, buttonVariants } from '@/components/ui/button'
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
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import { ORDER_DOCUMENT_FILE_RULES, validateFile } from '@/lib/file-validation'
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
  const { t } = useTranslation()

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
  const [uploadPercent, setUploadPercent] = useState<number | null>(null)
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
    form.reset({ number: order.number ?? '' })
    setDialogOpen(true)
  }

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)
    setPeriodsError(null)

    const incomplete = periods.some(
      (period) => (period.starts_on === '') !== (period.ends_on === ''),
    )

    if (incomplete) {
      setPeriodsError(t('orders.validation.periodBothDates'))
      return
    }

    const clean = periods.filter((period) => period.starts_on !== '' && period.ends_on !== '')

    if (clean.some((period) => period.ends_on < period.starts_on)) {
      setPeriodsError(t('orders.validation.periodEndBeforeStart'))
      return
    }

    try {
      if (editing) {
        await updateMutation.mutateAsync({
          id: editing.id,
          payload: { number: values.number, periods: clean },
        })
        toast.success(t('orders.order.updatedToast'))
      } else {
        await createMutation.mutateAsync({ number: values.number, periods: clean })
        toast.success(t('orders.order.createdToast'))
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
      toast.success(t('orders.order.deletedToast'))
      setDeleting(null)
    } catch (failure) {
      setDeleteError(toApiError(failure).message)
    }
  }

  const handleUpload = async (file: File) => {
    if (!uploadTarget) {
      return
    }

    const validation = validateFile(file, ORDER_DOCUMENT_FILE_RULES)

    if (validation !== null) {
      toast.error(validation)
      setUploadTarget(null)

      if (fileInput.current) {
        fileInput.current.value = ''
      }

      return
    }

    setUploading(true)
    setUploadPercent(0)

    try {
      await uploadOrderDocument(uploadTarget.id, file, setUploadPercent)
      await queryClient.invalidateQueries({ queryKey: ordersKeys.all })
      toast.success(t('orders.order.documentUploadedToast'))
    } catch (failure) {
      toast.error(toApiError(failure).message)
    } finally {
      setUploading(false)
      setUploadPercent(null)
      setUploadTarget(null)

      if (fileInput.current) {
        fileInput.current.value = ''
      }
    }
  }

  const columns: DataColumn<OrderItem>[] = [
    { key: 'number', header: t('orders.label.number'), render: (row) => row.number ?? '—' },
    {
      key: 'type',
      header: 'Тип',
      render: (row) =>
        ({
          direction: 'Направление',
          base_change: 'Изменение',
          extension: 'Продление',
          dismissal: 'Отчисление',
        })[row.type],
    },
    {
      key: 'status',
      header: 'Статус',
      render: (row) => (row.status === 'signed' ? 'Подписан' : 'Черновик'),
    },
    {
      key: 'students',
      header: 'Студентов',
      render: (row) => row.students_count,
    },
    {
      key: 'periods',
      header: t('orders.label.period'),
      render: (row) =>
        row.periods.length === 0
          ? '—'
          : row.periods
              .map(
                (period) => `${formatIsoDate(period.starts_on)} — ${formatIsoDate(period.ends_on)}`,
              )
              .join('; '),
    },
    {
      key: 'assignments',
      header: t('orders.label.assignmentsCount'),
      render: (row) => row.assignments_count,
    },
    {
      key: 'document',
      header: t('orders.label.document'),
      render: (row) => {
        if (row.has_docx) return 'DOCX'
        if (row.has_pdf) return 'PDF'
        return row.has_document ? t('orders.label.loaded') : t('orders.label.notLoaded')
      },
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
            <Link
              className={buttonVariants({ variant: 'outline', size: 'sm' })}
              to={`/orders/${row.id}/edit`}
            >
              Конструктор
            </Link>
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                setUploadTarget(row)
                fileInput.current?.click()
              }}
            >
              {row.has_document ? t('orders.label.replace') : t('orders.label.document')}
            </Button>
            <Button variant="outline" size="sm" onClick={() => openEdit(row)}>
              {t('common.edit')}
            </Button>
          </>
        ) : null}
        {row.can_delete ? (
          <Button
            variant="ghost"
            size="sm"
            onClick={() => {
              setDeleteError(null)
              setDeleting(row)
            }}
          >
            {t('common.delete')}
          </Button>
        ) : null}
        <a className="text-sm underline" href={`/assignments?order_id=${row.id}`}>
          {t('nav.assignments')}
        </a>
        {row.has_document ? (
          <a
            className="text-sm underline"
            href={orderDocumentUrl(row.id)}
            target="_blank"
            rel="noreferrer"
          >
            {t('orders.label.download')}
          </a>
        ) : null}
      </div>
    ),
  })

  return (
    <div className="space-y-6">
      <PageHeader
        title={t('nav.orders')}
        description={t('orders.order.description')}
        actions={
          canManage ? (
            <div className="flex gap-2">
              <Link className={buttonVariants({ variant: 'outline' })} to="/orders/new">
                Конструктор
              </Link>
              <Button onClick={openCreate}>{t('orders.order.add')}</Button>
            </div>
          ) : null
        }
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
        <Label htmlFor="orders-search">{t('orders.order.searchLabel')}</Label>
        <Input
          id="orders-search"
          value={search}
          onChange={(event) => setSearch(event.target.value)}
          placeholder={t('orders.order.searchPlaceholder')}
        />
      </div>

      {uploading ? (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
          <Spinner />
          {t('orders.order.uploading')}
          {uploadPercent !== null ? ` ${uploadPercent}%` : null}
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
        emptyTitle={t('orders.order.emptyTitle')}
        emptyDescription={t('orders.order.emptyDescription')}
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
            <DialogTitle>
              {editing ? t('orders.order.editTitle') : t('orders.order.createTitle')}
            </DialogTitle>
            <DialogDescription>{t('orders.order.dialogDescription')}</DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={onSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            <div className="space-y-2">
              <Label htmlFor="order-number">{t('orders.label.number')}</Label>
              <Input id="order-number" {...form.register('number')} />
              <FieldError message={form.formState.errors.number?.message} />
            </div>

            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <p className="text-sm font-medium">{t('orders.diary.periodFormTitle')}</p>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() =>
                    setPeriods((current) => [...current, { starts_on: '', ends_on: '' }])
                  }
                >
                  {t('orders.order.addPeriod')}
                </Button>
              </div>

              {periods.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('orders.order.noPeriodsHint')}</p>
              ) : null}

              {periods.map((period, index) => (
                <div key={index} className="flex items-end gap-2">
                  <div className="flex-1 space-y-1">
                    <Label htmlFor={`period-start-${index}`}>{t('orders.label.from')}</Label>
                    <DateField
                      id={`period-start-${index}`}
                      aria-label={t('orders.label.from')}
                      value={period.starts_on}
                      onChange={(value) =>
                        setPeriods((current) =>
                          current.map((item, position) =>
                            position === index ? { ...item, starts_on: value } : item,
                          ),
                        )
                      }
                    />
                  </div>
                  <div className="flex-1 space-y-1">
                    <Label htmlFor={`period-end-${index}`}>{t('orders.label.to')}</Label>
                    <DateField
                      id={`period-end-${index}`}
                      aria-label={t('orders.label.to')}
                      value={period.ends_on}
                      min={period.starts_on || undefined}
                      onChange={(value) =>
                        setPeriods((current) =>
                          current.map((item, position) =>
                            position === index ? { ...item, ends_on: value } : item,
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
                    {t('common.delete')}
                  </Button>
                </div>
              ))}

              <FieldError message={periodsError ?? undefined} />
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                {t('common.cancel')}
              </Button>
              <Button type="submit" disabled={form.formState.isSubmitting}>
                {form.formState.isSubmitting ? <Spinner /> : null}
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
        title={t('orders.order.deleteTitle')}
        description={t('orders.order.deleteDescription', { number: deleting?.number ?? '' })}
        isPending={deleteMutation.isPending}
        errorMessage={deleteError ?? undefined}
        onConfirm={() => {
          void confirmDelete()
        }}
      />
    </div>
  )
}
