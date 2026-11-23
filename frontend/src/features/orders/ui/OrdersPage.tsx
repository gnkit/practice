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
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { useReferenceList } from '@/features/reference-data/model/useReference'
import type { Faculty } from '@/features/reference-data/api/referenceApi'
import { can } from '@/lib/access'
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import {
  orderDocumentUrl,
  type OrderItem,
} from '../api/ordersApi'
import { orderSchema } from '../model/schemas'
import {
  ordersKeys,
  useCreateResource,
  useDeleteResource,
  useResourceList,
  useUpdateResource,
} from '../model/useOrders'
import { uploadOrderDocument } from '../api/ordersApi'

interface OrderValues {
  number: string
  order_date: string
  faculty_id?: string
  default_starts_on?: string
  default_ends_on?: string
}

const emptyValues: OrderValues = {
  number: '',
  order_date: '',
  faculty_id: '',
  default_starts_on: '',
  default_ends_on: '',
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
  const [formError, setFormError] = useState<string | null>(null)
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

  const { rows: faculties } = useReferenceList<Faculty>('faculties', { perPage: 100 })

  const createMutation = useCreateResource<OrderItem>('orders')
  const updateMutation = useUpdateResource<OrderItem>('orders')
  const deleteMutation = useDeleteResource('orders')

  const form = useForm<OrderValues>({
    resolver: zodResolver(orderSchema),
    defaultValues: emptyValues,
  })

  const openCreate = () => {
    setEditing(null)
    setFormError(null)
    form.reset(emptyValues)
    setDialogOpen(true)
  }

  const openEdit = (order: OrderItem) => {
    setEditing(order)
    setFormError(null)
    form.reset({
      number: order.number,
      order_date: order.order_date,
      faculty_id: order.faculty_id ? String(order.faculty_id) : '',
      default_starts_on: order.default_starts_on ?? '',
      default_ends_on: order.default_ends_on ?? '',
    })
    setDialogOpen(true)
  }

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    const payload = {
      number: values.number,
      order_date: values.order_date,
      faculty_id: values.faculty_id ? Number(values.faculty_id) : null,
      default_starts_on: values.default_starts_on || null,
      default_ends_on: values.default_ends_on || null,
    }

    try {
      if (editing) {
        await updateMutation.mutateAsync({ id: editing.id, payload })
        toast.success('Приказ обновлён.')
      } else {
        await createMutation.mutateAsync(payload)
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
    {
      key: 'number',
      header: 'Приказ',
      render: (row) => (
        <div>
          <p className="font-medium">{row.number}</p>
          <p className="text-xs text-muted-foreground">
            {new Date(row.order_date).toLocaleDateString('ru-RU')}
          </p>
        </div>
      ),
    },
    { key: 'faculty', header: 'Факультет', render: (row) => row.faculty?.name ?? '—' },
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
        description="Приказы о практике. Документ приказа хранится в приватном хранилище."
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
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? 'Изменить приказ' : 'Новый приказ'}</DialogTitle>
            <DialogDescription>
              Номер и дата приказа. Документ можно загрузить из списка.
            </DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={onSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="order-number">Номер</Label>
                <Input id="order-number" {...form.register('number')} />
                <FieldError message={form.formState.errors.number?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="order-date">Дата</Label>
                <Input id="order-date" type="date" {...form.register('order_date')} />
                <FieldError message={form.formState.errors.order_date?.message} />
              </div>

              <div className="space-y-2 sm:col-span-2">
                <Label htmlFor="order-faculty">Факультет</Label>
                <Select id="order-faculty" {...form.register('faculty_id')}>
                  <option value="">Не выбран</option>
                  {faculties.map((faculty) => (
                    <option key={faculty.id} value={faculty.id}>
                      {faculty.name}
                    </option>
                  ))}
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="order-start">Начало по умолчанию</Label>
                <Input id="order-start" type="date" {...form.register('default_starts_on')} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="order-end">Окончание по умолчанию</Label>
                <Input id="order-end" type="date" {...form.register('default_ends_on')} />
              </div>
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
