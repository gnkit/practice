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
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import {
  orderDocumentUrl,
  uploadOrderDocument,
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

interface OrderValues {
  number: string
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
    form.reset({ number: '' })
    setDialogOpen(true)
  }

  const openEdit = (order: OrderItem) => {
    setEditing(order)
    setFormError(null)
    form.reset({ number: order.number })
    setDialogOpen(true)
  }

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      if (editing) {
        await updateMutation.mutateAsync({ id: editing.id, payload: { number: values.number } })
        toast.success('Приказ обновлён.')
      } else {
        await createMutation.mutateAsync({ number: values.number })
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
        <a
          className="text-sm underline"
          href={`/assignments?order_id=${row.id}`}
        >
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
        description="Приказы о практике. Документ хранится в приватном хранилище."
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
              Номер приказа. Документ можно загрузить из списка.
            </DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={onSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            <div className="space-y-2">
              <Label htmlFor="order-number">Номер</Label>
              <Input id="order-number" {...form.register('number')} />
              <FieldError message={form.formState.errors.number?.message} />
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
