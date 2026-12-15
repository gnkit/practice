import { useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Button, buttonVariants } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { ReferenceSelect } from '@/features/reference-data/ui/ReferenceSelect'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import { ORDER_DOCUMENT_FILE_RULES, validateFile } from '@/lib/file-validation'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { useListUrlState } from '@/shared/hooks/useListUrlState'
import { FiltersBar } from '@/shared/ui/FiltersBar'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { ListSearchInput } from '@/shared/ui/ListSearchInput'
import { PageHeader } from '@/shared/ui/PageHeader'
import { orderGeneratedDocumentUrl, uploadOrderDocument, type OrderItem } from '../api/ordersApi'
import { ordersKeys, useDeleteResource, useResourceList } from '../model/useOrders'
import { OrderAssignmentsDialog } from './OrderAssignmentsDialog'

function periodLabel(row: OrderItem): string {
  if (row.period_starts_on === null || row.period_starts_on === undefined) {
    return '—'
  }

  if (row.period_ends_on === null || row.period_ends_on === undefined) {
    return formatIsoDate(row.period_starts_on)
  }

  return `${formatIsoDate(row.period_starts_on)} — ${formatIsoDate(row.period_ends_on)}`
}

export function OrdersPage() {
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.ordersManage)
  const canApprove = can(user?.permissions ?? [], PERMISSIONS.ordersApprove)
  const canAssign = can(user?.permissions ?? [], PERMISSIONS.assignmentsManage)
  const queryClient = useQueryClient()
  const { t } = useTranslation()

  const {
    page,
    setPage,
    perPage,
    setPerPage,
    search,
    setSearch,
    query,
    filters,
    setFilter,
    reset,
    sort,
    setSort,
  } = useListUrlState({
    filterKeys: ['type', 'status', 'faculty_id', 'pending_me'],
    minSearchLength: 2,
  })
  const typeFilter = filters.type ?? ''
  const statusFilter = filters.status ?? ''
  const facultyFilter = filters.faculty_id ?? ''
  const pendingMe = canApprove && filters.pending_me === '1'
  const [deleting, setDeleting] = useState<OrderItem | null>(null)
  const [deleteError, setDeleteError] = useState<string | null>(null)
  const [uploadTarget, setUploadTarget] = useState<OrderItem | null>(null)
  const [uploading, setUploading] = useState(false)
  const [uploadPercent, setUploadPercent] = useState<number | null>(null)
  const [assignOrderId, setAssignOrderId] = useState<number | null>(null)
  const fileInput = useRef<HTMLInputElement | null>(null)

  const { rows, meta, isLoading, error, refetch } = useResourceList<OrderItem>('orders', {
    page,
    perPage,
    sort: sort || undefined,
    q: query || undefined,
    filter: {
      type: typeFilter || undefined,
      status: statusFilter || undefined,
      faculty_id: facultyFilter || undefined,
      pending_me: pendingMe ? '1' : undefined,
    },
  })

  const deleteMutation = useDeleteResource('orders')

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
      key: 'registered_at',
      header: t('orders.order.registeredAt'),
      sortKey: 'registered_at',
      className: 'hidden md:table-cell',
      render: (row) => (row.registered_at ? formatIsoDate(row.registered_at) : '—'),
    },
    {
      key: 'type',
      header: t('orders.editor.type'),
      render: (row) => t(`orders.editor.types.${row.type}`),
    },
    {
      key: 'status',
      header: t('orders.label.status'),
      render: (row) => t(`orders.orderStatus.${row.status}`),
    },
    {
      key: 'faculty',
      header: t('orders.editor.faculty'),
      className: 'hidden md:table-cell',
      render: (row) => row.faculty?.name ?? '—',
    },
    {
      key: 'students',
      header: t('orders.label.students'),
      className: 'hidden lg:table-cell',
      render: (row) => row.students_count,
    },
    {
      key: 'period',
      header: t('orders.label.period'),
      className: 'hidden sm:table-cell',
      render: (row) => periodLabel(row),
    },
    {
      key: 'author',
      header: t('orders.order.author'),
      className: 'hidden lg:table-cell',
      render: (row) => row.author?.full_name ?? '—',
    },
    {
      key: 'document',
      header: t('orders.label.document'),
      className: 'hidden md:table-cell',
      render: (row) => (
        <div className="flex flex-wrap gap-2">
          {row.has_docx ? (
            <a
              className="text-sm underline"
              href={orderGeneratedDocumentUrl(row.id, 'docx')}
              target="_blank"
              rel="noopener"
            >
              DOCX
            </a>
          ) : null}
          {row.has_pdf ? (
            <a
              className="text-sm underline"
              href={orderGeneratedDocumentUrl(row.id, 'pdf')}
              target="_blank"
              rel="noopener"
            >
              PDF
            </a>
          ) : null}
          {row.has_document ? (
            <a
              className="text-sm underline"
              href={orderGeneratedDocumentUrl(row.id, 'scan')}
              target="_blank"
              rel="noopener"
            >
              {t('orders.label.scan')}
            </a>
          ) : null}
          {!row.has_docx && !row.has_pdf && !row.has_document ? '—' : null}
        </div>
      ),
    },
  ]

  columns.push({
    key: 'actions',
    header: '',
    className: 'text-right',
    render: (row) => (
      <div className="flex flex-wrap justify-end gap-2">
        <Link
          className={buttonVariants({ variant: 'outline', size: 'sm' })}
          to={`/orders/${row.id}`}
        >
          {t('orders.order.openReview')}
        </Link>
        {canManage ? (
          <>
            <Link
              className={buttonVariants({ variant: 'outline', size: 'sm' })}
              to={`/orders/${row.id}/edit`}
            >
              {t('orders.order.openConstructor')}
            </Link>
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                setUploadTarget(row)
                fileInput.current?.click()
              }}
            >
              {row.has_document ? t('orders.label.replace') : t('orders.label.uploadScan')}
            </Button>
          </>
        ) : null}
        <a className="text-sm underline" href={`/assignments?order_id=${row.id}`}>
          {t('nav.assignments')}
        </a>
        {canAssign && row.status === 'signed' ? (
          <Button variant="outline" size="sm" onClick={() => setAssignOrderId(row.id)}>
            {t('orders.assignment.fromOrder.action')}
          </Button>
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
            <Link className={buttonVariants({ variant: 'outline' })} to="/orders/new">
              {t('orders.order.openConstructor')}
            </Link>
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

      <FiltersBar
        onReset={reset}
        resetActive={
          search !== '' ||
          typeFilter !== '' ||
          statusFilter !== '' ||
          facultyFilter !== '' ||
          pendingMe
        }
      >
        <ListSearchInput
          id="orders-search"
          label={t('orders.order.searchLabel')}
          value={search}
          onChange={setSearch}
          placeholder={t('orders.order.searchPlaceholder')}
        />

        <div className="space-y-2">
          <Label htmlFor="orders-type-filter">{t('orders.editor.type')}</Label>
          <Select
            id="orders-type-filter"
            value={typeFilter}
            onChange={(event) => {
              setFilter('type', event.target.value)
            }}
          >
            <option value="">{t('orders.label.allTypes')}</option>
            {(['direction', 'base_change', 'extension', 'dismissal'] as const).map((type) => (
              <option key={type} value={type}>
                {t(`orders.editor.types.${type}`)}
              </option>
            ))}
          </Select>
        </div>

        <div className="space-y-2">
          <Label htmlFor="orders-status-filter">{t('orders.label.status')}</Label>
          <Select
            id="orders-status-filter"
            value={statusFilter}
            onChange={(event) => {
              setFilter('status', event.target.value)
            }}
          >
            <option value="">{t('orders.filters.allStatuses')}</option>
            <option value="draft">{t('orders.orderStatus.draft')}</option>
            <option value="on_approval">{t('orders.orderStatus.on_approval')}</option>
            <option value="approved">{t('orders.orderStatus.approved')}</option>
            <option value="signed">{t('orders.orderStatus.signed')}</option>
          </Select>
        </div>

        <ReferenceSelect
          id="orders-faculty-filter"
          label={t('orders.editor.faculty')}
          resource="faculties"
          value={facultyFilter}
          onChange={(value) => {
            setFilter('faculty_id', value)
          }}
          placeholder={t('orders.label.allFaculties')}
        />

        {canApprove ? (
          <label className="flex min-h-11 items-center gap-2 text-sm sm:min-h-9">
            <input
              type="checkbox"
              className="size-5 accent-primary sm:size-4"
              checked={pendingMe}
              onChange={(event) => setFilter('pending_me', event.target.checked ? '1' : '')}
            />
            {t('orders.order.pendingMe')}
          </label>
        ) : null}
      </FiltersBar>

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
        perPage={perPage}
        onPerPageChange={setPerPage}
        sort={sort}
        onSortChange={setSort}
        emptyAction={
          <Button variant="outline" size="sm" onClick={reset}>
            {t('orders.filters.reset')}
          </Button>
        }
      />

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

      {assignOrderId !== null ? (
        <OrderAssignmentsDialog
          open
          orderId={assignOrderId}
          onOpenChange={(next) => {
            if (!next) {
              setAssignOrderId(null)
            }
          }}
          onDone={() => {
            void refetch()
          }}
        />
      ) : null}
    </div>
  )
}
