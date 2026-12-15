import { zodResolver } from '@hookform/resolvers/zod'
import { useEffect, useMemo, useRef, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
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
import { useUser } from '@/features/auth/model/useUser'
import { UserSelect } from '@/features/users/ui/UserSelect'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { useListUrlState } from '@/shared/hooks/useListUrlState'
import { FiltersBar } from '@/shared/ui/FiltersBar'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { RemoteSelect } from '@/shared/ui/RemoteSelect'
import type { AssignmentItem, BulkPreviewResult } from '../api/ordersApi'
import { listResource } from '../api/ordersApi'
import {
  loadInstitutionOptions,
  loadOrderOptions,
  loadTeacherOptions,
} from '../model/remoteOptions'
import { assignmentPeriods } from '../model/assignmentPeriods'
import { assignmentEditSchema, type AssignmentEditValues } from '../model/schemas'
import {
  useBulkCreate,
  useBulkPreview,
  useDeleteResource,
  useOrderDetails,
  useResourceList,
  useUpdateResource,
} from '../model/useOrders'
import { CreateAssignmentDialog } from './CreateAssignmentDialog'
import { BulkAssignmentUpdateDialog } from './BulkAssignmentUpdateDialog'
import { StudentPicker } from './StudentPicker'

/** Page size used while collecting a "select all filtered" selection. */
const SELECTION_PAGE_SIZE = 100

function PageSelectAll({
  checked,
  indeterminate,
  onChange,
  label,
  disabled = false,
}: {
  checked: boolean
  indeterminate: boolean
  onChange: () => void
  label: string
  disabled?: boolean | undefined
}) {
  const ref = useRef<HTMLInputElement | null>(null)

  useEffect(() => {
    if (ref.current !== null) {
      ref.current.indeterminate = indeterminate
    }
  }, [indeterminate])

  return (
    <input
      ref={ref}
      type="checkbox"
      className="size-5 accent-primary sm:size-4"
      aria-label={label}
      checked={checked}
      disabled={disabled}
      onChange={onChange}
    />
  )
}

export function AssignmentsPage() {
  const { user } = useUser()
  const { t } = useTranslation()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.assignmentsManage)
  const {
    page,
    setPage,
    perPage,
    setPerPage,
    sort,
    setSort,
    filters: urlFilters,
    setFilter,
    reset,
  } = useListUrlState({
    filterKeys: ['order_id', 'student_id', 'institution_id', 'tutor_id'],
  })
  const orderFilter = urlFilters.order_id ?? ''
  const studentFilter = urlFilters.student_id ?? ''
  const institutionFilter = urlFilters.institution_id ?? ''
  const tutorFilter = urlFilters.tutor_id ?? ''

  const [singleOpen, setSingleOpen] = useState(false)
  const [bulkOpen, setBulkOpen] = useState(false)
  const [orderId, setOrderId] = useState(orderFilter)
  const [periodId, setPeriodId] = useState('')
  const [startsOn, setStartsOn] = useState('')
  const [endsOn, setEndsOn] = useState('')
  const [institutionId, setInstitutionId] = useState('')
  const [tutorId, setTutorId] = useState('')
  const [selectedStudents, setSelectedStudents] = useState<number[]>([])
  const [preview, setPreview] = useState<BulkPreviewResult | null>(null)
  const [bulkError, setBulkError] = useState<string | null>(null)

  const [editing, setEditing] = useState<AssignmentItem | null>(null)
  const [editOpen, setEditOpen] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)
  const [deleting, setDeleting] = useState<AssignmentItem | null>(null)
  const [deleteError, setDeleteError] = useState<string | null>(null)
  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [bulkUpdateOpen, setBulkUpdateOpen] = useState(false)
  const [selectingAll, setSelectingAll] = useState(false)
  // Guards an in-flight "select all filtered" run from overwriting a newer
  // filter change or a manual clear.
  const selectionToken = useRef(0)

  const clearSelection = () => {
    selectionToken.current += 1
    setSelected(new Set())
  }

  const filters = {
    order_id: orderFilter || undefined,
    student_id: studentFilter || undefined,
    institution_id: institutionFilter || undefined,
    tutor_id: tutorFilter || undefined,
  }

  const { rows, meta, isLoading, error, refetch } = useResourceList<AssignmentItem>('assignments', {
    page,
    perPage,
    sort: sort || undefined,
    filter: filters,
  })

  const resetFilters = () => {
    reset()
    clearSelection()
  }

  const isSelectable = (row: AssignmentItem) => row.can_update || row.can_change_tutor
  const selectableRows = useMemo(() => rows.filter(isSelectable), [rows])

  const toggle = (row: AssignmentItem, checked: boolean) => {
    setSelected((current) => {
      const next = new Set(current)

      if (!checked) {
        next.delete(row.id)

        return next
      }

      next.add(row.id)

      return next
    })
  }

  /**
   * "Select all filtered": collect every selectable id under the current
   * filters, not just the current page. The dialog chunks the result into
   * server-sized requests, so the selection is intentionally not capped.
   */
  const selectAllFiltered = async () => {
    const token = selectionToken.current + 1
    selectionToken.current = token
    setSelectingAll(true)

    try {
      const collected = new Set<number>()
      let currentPage = 1
      let lastPage = 1

      do {
        const result = await listResource<AssignmentItem>('assignments', {
          page: currentPage,
          perPage: SELECTION_PAGE_SIZE,
          filter: filters,
        })

        for (const row of result.data) {
          if (isSelectable(row)) {
            collected.add(row.id)
          }
        }

        lastPage = result.meta.last_page
        currentPage += 1
      } while (currentPage <= lastPage)

      if (selectionToken.current === token) {
        setSelected(collected)
      }
    } catch (failure) {
      toast.error(toApiError(failure).message)
    } finally {
      setSelectingAll(false)
    }
  }

  const allOnPageSelected =
    selectableRows.length > 0 && selectableRows.every((row) => selected.has(row.id))
  const someOnPageSelected = selectableRows.some((row) => selected.has(row.id))

  const toggleAllOnPage = () => {
    setSelected((current) => {
      const next = new Set(current)

      if (allOnPageSelected) {
        for (const row of selectableRows) {
          next.delete(row.id)
        }

        return next
      }

      for (const row of selectableRows) {
        next.add(row.id)
      }

      return next
    })
  }

  const changePage = (nextPage: number) => {
    // Selection survives paging: it can span the whole filtered set.
    setPage(nextPage)
  }

  const updateMutation = useUpdateResource<AssignmentItem>('assignments')
  const deleteMutation = useDeleteResource('assignments')
  const previewMutation = useBulkPreview()
  const bulkCreateMutation = useBulkCreate()

  const { order: selectedBulkOrder } = useOrderDetails(Number(orderId))
  const availablePeriods = assignmentPeriods(selectedBulkOrder)

  const resetPreview = () => {
    setPreview(null)
    setBulkError(null)
  }

  const openBulk = () => {
    setOrderId(orderFilter)
    setPeriodId('')
    setStartsOn('')
    setEndsOn('')
    setInstitutionId('')
    setTutorId('')
    setSelectedStudents([])
    resetPreview()
    setFormError(null)
    setBulkOpen(true)
  }

  const editForm = useForm<AssignmentEditValues>({
    resolver: zodResolver(assignmentEditSchema),
    defaultValues: {
      order_id: '',
      institution_id: '',
      tutor_id: '',
    },
  })

  const editOrderValue = useWatch({ control: editForm.control, name: 'order_id' })
  const editInstitutionValue = useWatch({ control: editForm.control, name: 'institution_id' })
  const editTutorValue = useWatch({ control: editForm.control, name: 'tutor_id' })

  const openEdit = (row: AssignmentItem) => {
    setEditing(row)
    setFormError(null)
    editForm.reset({
      order_id: row.order ? String(row.order.id) : '',
      institution_id: row.institution ? String(row.institution.id) : '',
      tutor_id: row.tutor ? String(row.tutor.id) : '',
    })
    setEditOpen(true)
  }

  const editOnSubmit = editForm.handleSubmit(async (values) => {
    if (!editing) {
      return
    }

    setFormError(null)

    try {
      await updateMutation.mutateAsync({
        id: editing.id,
        payload: {
          order_id: Number(values.order_id),
          institution_id: Number(values.institution_id),
          tutor_id: Number(values.tutor_id),
        },
      })
      toast.success(t('orders.assignment.updatedToast'))
      setEditOpen(false)
      setEditing(null)
    } catch (failure) {
      const apiError = toApiError(failure)
      setFormError(apiError.message)
    }
  })

  const bulkPayload = () => ({
    order_id: Number(orderId),
    institution_id: Number(institutionId),
    tutor_id: Number(tutorId),
    starts_on: startsOn,
    ends_on: endsOn,
    student_ids: selectedStudents,
  })

  const bulkValidation = (): string | null => {
    if (!orderId) return t('orders.validation.chooseOrder')
    if (!startsOn || !endsOn) return t('orders.validation.choosePeriod')
    if (endsOn < startsOn) return t('orders.validation.endBeforeStart')
    if (!institutionId) return t('orders.validation.chooseInstitution')
    if (!tutorId) return t('orders.validation.chooseTutor')
    if (selectedStudents.length === 0) return t('orders.validation.chooseAtLeastOneStudent')

    return null
  }

  const runPreview = async () => {
    const invalid = bulkValidation()

    if (invalid) {
      setBulkError(invalid)
      return
    }

    setBulkError(null)

    try {
      const result = await previewMutation.mutateAsync(bulkPayload())
      setPreview(result)
    } catch (failure) {
      setBulkError(toApiError(failure).message)
    }
  }

  const runCreate = async () => {
    if (!preview) {
      return
    }

    setBulkError(null)

    try {
      const result = await bulkCreateMutation.mutateAsync(bulkPayload())
      toast.success(
        t('orders.assignment.bulkCreatedToast', {
          created: result.created.length,
          skipped: result.skipped.length,
        }),
      )
      setBulkOpen(false)
      await refetch()
    } catch (failure) {
      setBulkError(toApiError(failure).message)
    }
  }

  const confirmDelete = async () => {
    if (!deleting) {
      return
    }

    setDeleteError(null)

    try {
      await deleteMutation.mutateAsync(deleting.id)
      toast.success(t('orders.assignment.deletedToast'))
      setSelected((current) => {
        if (!current.has(deleting.id)) {
          return current
        }

        const next = new Set(current)
        next.delete(deleting.id)

        return next
      })
      setDeleting(null)
      await refetch()
    } catch (failure) {
      setDeleteError(toApiError(failure).message)
    }
  }

  const columns: DataColumn<AssignmentItem>[] = [
    {
      key: 'student',
      header: t('orders.label.student'),
      render: (row) => (
        <div>
          <p className="font-medium">{row.student?.full_name ?? '—'}</p>
          <p className="text-xs text-muted-foreground">{row.student?.iin ?? ''}</p>
        </div>
      ),
    },
    {
      key: 'order',
      header: t('orders.label.order'),
      className: 'hidden md:table-cell',
      render: (row) => row.order?.number ?? '—',
    },
    {
      key: 'institution',
      header: t('orders.label.institution'),
      className: 'hidden lg:table-cell',
      render: (row) => row.institution?.name ?? '—',
    },
    {
      key: 'tutor',
      header: t('orders.label.tutor'),
      render: (row) => (
        <div>
          <p className="font-medium">{row.tutor?.full_name ?? '—'}</p>
          <p className="text-xs text-muted-foreground">{row.tutor?.iin ?? ''}</p>
        </div>
      ),
    },
    {
      key: 'period',
      header: t('orders.label.period'),
      sortKey: 'ends_on',
      className: 'hidden sm:table-cell',
      render: (row) =>
        row.starts_on && row.ends_on
          ? `${formatIsoDate(row.starts_on)} — ${formatIsoDate(row.ends_on)}`
          : '—',
    },
  ]

  if (canManage) {
    columns.unshift({
      key: 'select',
      header: (
        <PageSelectAll
          label={t('orders.assignment.bulkEdit.selectAllOnPage')}
          checked={allOnPageSelected}
          disabled={selectableRows.length === 0}
          indeterminate={someOnPageSelected && !allOnPageSelected}
          onChange={toggleAllOnPage}
        />
      ),
      render: (row) => (
        <input
          type="checkbox"
          className="size-5 accent-primary sm:size-4"
          aria-label={t('orders.assignment.bulkEdit.selectRow', {
            student: row.student?.full_name ?? row.id,
          })}
          checked={selected.has(row.id) && isSelectable(row)}
          disabled={!isSelectable(row)}
          onChange={(event) => toggle(row, event.target.checked)}
        />
      ),
    })
  }

  if (canManage) {
    columns.push({
      key: 'actions',
      header: '',
      className: 'text-right',
      render: (row) =>
        row.can_update || row.can_delete ? (
          <div className="flex flex-wrap justify-end gap-2">
            {row.can_update ? (
              <Button variant="outline" size="sm" onClick={() => openEdit(row)}>
                {t('common.edit')}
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
        ) : (
          '—'
        ),
    })
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title={t('nav.assignments')}
        description={t('orders.assignment.description')}
        actions={
          canManage ? (
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" onClick={() => setSingleOpen(true)}>
                {t('orders.assignment.single')}
              </Button>
              <Button onClick={openBulk}>{t('orders.assignment.bulk')}</Button>
            </div>
          ) : null
        }
      />

      <FiltersBar
        onReset={resetFilters}
        resetActive={
          orderFilter !== '' ||
          studentFilter !== '' ||
          institutionFilter !== '' ||
          tutorFilter !== ''
        }
      >
        <RemoteSelect
          id="assignments-order"
          label={t('orders.label.order')}
          value={orderFilter}
          placeholder={t('orders.label.allOrders')}
          queryKey="orders"
          load={loadOrderOptions}
          onChange={(value) => {
            setFilter('order_id', value)
            clearSelection()
          }}
        />

        <UserSelect
          id="assignments-student"
          label={t('orders.label.student')}
          value={studentFilter}
          role="student"
          placeholder={t('orders.filters.allStudents')}
          onChange={(value) => {
            setFilter('student_id', value)
            clearSelection()
          }}
        />

        <RemoteSelect
          id="assignments-institution"
          label={t('orders.label.institution')}
          value={institutionFilter}
          placeholder={t('orders.filters.allInstitutions')}
          queryKey="institutions"
          load={loadInstitutionOptions}
          onChange={(value) => {
            setFilter('institution_id', value)
            clearSelection()
          }}
        />

        <UserSelect
          id="assignments-tutor"
          label={t('orders.label.tutor')}
          value={tutorFilter}
          role="teacher"
          placeholder={t('orders.filters.allTutors')}
          onChange={(value) => {
            setFilter('tutor_id', value)
            clearSelection()
          }}
        />
      </FiltersBar>

      {canManage ? (
        <div className="flex flex-wrap items-center gap-3 rounded-md border bg-muted/30 px-3 py-2 text-sm">
          {selected.size > 0 ? (
            <>
              <span>{t('orders.assignment.bulkEdit.selected', { count: selected.size })}</span>
              <Button variant="ghost" size="sm" onClick={clearSelection}>
                {t('orders.assignment.bulkEdit.clearSelection')}
              </Button>
              <Button size="sm" onClick={() => setBulkUpdateOpen(true)}>
                {t('orders.assignment.bulkEdit.action')}
              </Button>
            </>
          ) : (
            <span className="text-muted-foreground">
              {t('orders.assignment.bulkEdit.selectionHint')}
            </span>
          )}
          <Button
            variant="outline"
            size="sm"
            disabled={selectingAll || isLoading || (meta?.total ?? 0) === 0}
            onClick={() => {
              void selectAllFiltered()
            }}
          >
            {selectingAll ? (
              <Spinner />
            ) : (
              t('orders.assignment.bulkEdit.selectAllFiltered', { count: meta?.total ?? 0 })
            )}
          </Button>
        </div>
      ) : null}

      <DataTable<AssignmentItem>
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        error={error?.message ?? null}
        meta={meta}
        onPageChange={changePage}
        onRetry={() => {
          void refetch()
        }}
        emptyTitle={t('orders.assignment.emptyTitle')}
        emptyDescription={t('orders.assignment.emptyDescription')}
        perPage={perPage}
        onPerPageChange={setPerPage}
        sort={sort}
        onSortChange={setSort}
        emptyAction={
          <Button variant="outline" size="sm" onClick={resetFilters}>
            {t('orders.filters.reset')}
          </Button>
        }
      />

      {canManage && bulkUpdateOpen ? (
        <BulkAssignmentUpdateDialog
          open
          ids={[...selected]}
          onOpenChange={(open) => {
            setBulkUpdateOpen(open)

            if (!open) {
              clearSelection()
            }
          }}
          onDone={() => {
            void refetch()
          }}
        />
      ) : null}

      {singleOpen ? (
        <CreateAssignmentDialog open={singleOpen} onOpenChange={setSingleOpen} />
      ) : null}

      <Dialog
        open={bulkOpen}
        onOpenChange={(next) => {
          if (!next) {
            setBulkOpen(false)
          }
        }}
      >
        <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{t('orders.assignment.bulk')}</DialogTitle>
            <DialogDescription>{t('orders.assignment.bulkDescription')}</DialogDescription>
          </DialogHeader>

          <div className="space-y-4">
            {bulkError ? <Alert variant="destructive">{bulkError}</Alert> : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <RemoteSelect
                id="bulk-order"
                label={t('orders.label.order')}
                value={orderId}
                placeholder={t('orders.validation.chooseOrder')}
                queryKey="orders"
                load={loadOrderOptions}
                onChange={(value) => {
                  setOrderId(value)
                  setPeriodId('')
                  setStartsOn('')
                  setEndsOn('')
                  resetPreview()
                }}
              />

              <div className="space-y-2">
                <Label htmlFor="bulk-period">{t('orders.label.periodFromOrder')}</Label>
                <Select
                  id="bulk-period"
                  value={periodId}
                  disabled={availablePeriods.length === 0}
                  onChange={(event) => {
                    const value = event.target.value
                    setPeriodId(value)

                    const period = availablePeriods.find((item) => item.key === value)

                    if (period) {
                      setStartsOn(period.starts_on)
                      setEndsOn(period.ends_on)
                    }

                    resetPreview()
                  }}
                >
                  <option value="">
                    {availablePeriods.length === 0
                      ? t('orders.label.noPeriods')
                      : t('orders.label.choose')}
                  </option>
                  {availablePeriods.map((period) => (
                    <option key={period.key} value={period.key}>
                      {formatIsoDate(period.starts_on)} — {formatIsoDate(period.ends_on)}
                    </option>
                  ))}
                </Select>
                <p className="text-xs text-muted-foreground">
                  {t('orders.assignment.datesEditable')}
                </p>
              </div>

              <div className="space-y-2">
                <Label htmlFor="bulk-starts">{t('orders.label.from')}</Label>
                <DateField
                  id="bulk-starts"
                  aria-label={t('orders.label.from')}
                  value={startsOn}
                  onChange={(value) => {
                    setStartsOn(value)
                    resetPreview()
                  }}
                />
              </div>

              <div className="space-y-2">
                <Label htmlFor="bulk-ends">{t('orders.label.to')}</Label>
                <DateField
                  id="bulk-ends"
                  aria-label={t('orders.label.to')}
                  value={endsOn}
                  min={startsOn || undefined}
                  onChange={(value) => {
                    setEndsOn(value)
                    resetPreview()
                  }}
                />
              </div>

              <RemoteSelect
                id="bulk-institution"
                label={t('orders.label.institution')}
                value={institutionId}
                placeholder={t('orders.validation.chooseInstitution')}
                queryKey="institutions"
                load={loadInstitutionOptions}
                onChange={(value) => {
                  setInstitutionId(value)
                  resetPreview()
                }}
              />

              <RemoteSelect
                id="bulk-tutor"
                label={t('orders.label.tutor')}
                value={tutorId}
                placeholder={t('orders.validation.chooseTutor')}
                queryKey="teachers"
                load={loadTeacherOptions}
                onChange={(value) => {
                  setTutorId(value)
                  resetPreview()
                }}
              />
            </div>

            <div className="space-y-2">
              <p className="text-sm font-medium">{t('orders.label.students')}</p>
              <StudentPicker
                multiple
                selectedIds={selectedStudents}
                onChange={(ids) => {
                  resetPreview()
                  setSelectedStudents(ids)
                }}
                disabled={bulkCreateMutation.isPending}
              />
            </div>

            {preview ? (
              <div className="space-y-2 rounded-md border p-3">
                <p className="text-sm font-medium">
                  {t('orders.assignment.previewSummary', {
                    create: preview.summary.create + preview.summary.warning,
                    skip: preview.summary.skip,
                    warning: preview.summary.warning,
                    weeks: preview.summary.weeks,
                  })}
                </p>

                <div className="max-h-56 overflow-y-auto">
                  <table className="w-full text-sm">
                    <thead>
                      <tr className="text-left text-muted-foreground">
                        <th className="py-1">{t('orders.label.student')}</th>
                        <th className="py-1">{t('orders.label.status')}</th>
                        <th className="py-1">{t('orders.label.weeks')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {preview.students.map((row, index) => (
                        <tr key={row.student?.id ?? row.student_id ?? index} className="border-t">
                          <td className="py-1">{row.student?.full_name ?? `#${row.student_id}`}</td>
                          <td className="py-1">
                            {row.status === 'create'
                              ? t('orders.assignment.previewStatusCreate')
                              : t(`orders.assignment.skip.${row.reason ?? ''}`, {
                                  defaultValue: row.reason,
                                })}
                          </td>
                          <td className="py-1">{row.weeks}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            ) : null}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setBulkOpen(false)}>
                {t('common.cancel')}
              </Button>
              {preview === null ? (
                <Button
                  type="button"
                  variant="outline"
                  disabled={previewMutation.isPending}
                  onClick={() => void runPreview()}
                >
                  {previewMutation.isPending ? <Spinner /> : null}
                  {t('orders.assignment.check')}
                </Button>
              ) : null}
              {preview !== null && preview.summary.create + preview.summary.warning > 0 ? (
                <Button
                  type="button"
                  disabled={bulkCreateMutation.isPending}
                  onClick={() => void runCreate()}
                >
                  {bulkCreateMutation.isPending ? <Spinner /> : null}
                  {t('orders.assignment.createCount', {
                    count: preview.summary.create + preview.summary.warning,
                  })}
                </Button>
              ) : null}
            </DialogFooter>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog
        open={editOpen}
        onOpenChange={(next) => {
          if (!next) {
            setEditOpen(false)
            setEditing(null)
          }
        }}
      >
        <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{t('orders.assignment.editTitle')}</DialogTitle>
            <DialogDescription>{t('orders.assignment.editDescription')}</DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={editOnSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <RemoteSelect
                  key={`edit-order-${editing?.id ?? 'none'}`}
                  id="edit-order"
                  label={t('orders.label.order')}
                  value={editOrderValue ?? ''}
                  placeholder={t('orders.validation.chooseOrder')}
                  queryKey="orders"
                  load={loadOrderOptions}
                  initialLabel={editing?.order?.number}
                  onChange={(value) => {
                    editForm.setValue('order_id', value, { shouldValidate: true })
                  }}
                />
                <FieldError message={editForm.formState.errors.order_id?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="edit-student">{t('orders.label.student')}</Label>
                <Input
                  id="edit-student"
                  value={editing?.student?.full_name ?? ''}
                  disabled
                  readOnly
                />
                <p className="text-xs text-muted-foreground">
                  {t('orders.assignment.studentLockedHint')}
                </p>
              </div>

              <div className="space-y-2">
                <RemoteSelect
                  key={`edit-institution-${editing?.id ?? 'none'}`}
                  id="edit-institution"
                  label={t('orders.label.institution')}
                  value={editInstitutionValue ?? ''}
                  placeholder={t('orders.validation.chooseInstitution')}
                  queryKey="institutions"
                  load={loadInstitutionOptions}
                  initialLabel={editing?.institution?.name}
                  onChange={(value) => {
                    editForm.setValue('institution_id', value, { shouldValidate: true })
                  }}
                />
                <FieldError message={editForm.formState.errors.institution_id?.message} />
              </div>

              <div className="space-y-2">
                <RemoteSelect
                  key={`edit-tutor-${editing?.id ?? 'none'}`}
                  id="edit-tutor"
                  label={t('orders.label.tutor')}
                  value={editTutorValue ?? ''}
                  placeholder={t('orders.validation.chooseTutor')}
                  queryKey="teachers"
                  load={loadTeacherOptions}
                  initialLabel={
                    editing?.tutor ? `${editing.tutor.full_name} · ${editing.tutor.iin}` : undefined
                  }
                  onChange={(value) => {
                    editForm.setValue('tutor_id', value, { shouldValidate: true })
                  }}
                />
                <FieldError message={editForm.formState.errors.tutor_id?.message} />
              </div>
            </div>

            <p className="text-sm text-muted-foreground">
              {t('orders.assignment.periodLockedHint')}
            </p>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setEditOpen(false)}>
                {t('common.cancel')}
              </Button>
              <Button type="submit" disabled={editForm.formState.isSubmitting}>
                {editForm.formState.isSubmitting ? <Spinner /> : null}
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
        title={t('orders.assignment.deleteTitle')}
        description={t('orders.assignment.deleteDescription', {
          student: deleting?.student?.full_name ?? '',
          order: deleting?.order?.number ?? '',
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
