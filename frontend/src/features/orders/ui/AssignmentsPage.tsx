import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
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
import { UserSelect } from '@/features/users/ui/UserSelect'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { RemoteSelect } from '@/shared/ui/RemoteSelect'
import type {
  AssignmentItem,
  BulkPreviewResult,
} from '../api/ordersApi'
import {
  loadInstitutionOptions,
  loadOrderOptions,
  loadStudentOptions,
  loadTeacherOptions,
} from '../model/remoteOptions'
import { assignmentSchema, type AssignmentValues } from '../model/schemas'
import {
  useBulkCreate,
  useBulkPreview,
  useDeleteResource,
  useOrderDetails,
  useResourceList,
  useUpdateResource,
} from '../model/useOrders'
import { CreateAssignmentDialog } from './CreateAssignmentDialog'
import { StudentPicker } from './StudentPicker'

export function AssignmentsPage() {
  const { user } = useUser()
  const { t } = useTranslation()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.assignmentsManage)
  const [searchParams] = useSearchParams()

  const initialOrder = searchParams.get('order_id') ?? ''

  const [page, setPage] = useState(1)
  const [orderFilter, setOrderFilter] = useState(initialOrder)
  const [studentFilter, setStudentFilter] = useState('')
  const [institutionFilter, setInstitutionFilter] = useState('')
  const [tutorFilter, setTutorFilter] = useState('')

  const [singleOpen, setSingleOpen] = useState(false)
  const [bulkOpen, setBulkOpen] = useState(false)
  const [orderId, setOrderId] = useState(initialOrder)
  const [periodId, setPeriodId] = useState('')
  const [startsOn, setStartsOn] = useState('')
  const [endsOn, setEndsOn] = useState('')
  const [institutionId, setInstitutionId] = useState('')
  const [tutorId, setTutorId] = useState('')
  const [selectedStudents, setSelectedStudents] = useState<number[]>([])
  const [preview, setPreview] = useState<BulkPreviewResult | null>(null)
  const [confirmOverlaps, setConfirmOverlaps] = useState(false)
  const [bulkError, setBulkError] = useState<string | null>(null)

  const [editing, setEditing] = useState<AssignmentItem | null>(null)
  const [editOpen, setEditOpen] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)
  const [deleting, setDeleting] = useState<AssignmentItem | null>(null)
  const [deleteError, setDeleteError] = useState<string | null>(null)

  const { rows, meta, isLoading, error, refetch } = useResourceList<AssignmentItem>(
    'assignments',
    {
      page,
      filter: {
        order_id: orderFilter || undefined,
        student_id: studentFilter || undefined,
        institution_id: institutionFilter || undefined,
        tutor_id: tutorFilter || undefined,
      },
    },
  )

  const resetFilters = () => {
    setOrderFilter('')
    setStudentFilter('')
    setInstitutionFilter('')
    setTutorFilter('')
    setPage(1)
  }

  const updateMutation = useUpdateResource<AssignmentItem>('assignments')
  const deleteMutation = useDeleteResource('assignments')
  const previewMutation = useBulkPreview()
  const bulkCreateMutation = useBulkCreate()

  const { order: selectedBulkOrder } = useOrderDetails(Number(orderId))
  const availablePeriods = selectedBulkOrder?.periods ?? []

  const resetPreview = () => {
    setPreview(null)
    setConfirmOverlaps(false)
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

  const editForm = useForm<AssignmentValues>({
    resolver: zodResolver(assignmentSchema),
    defaultValues: {
      order_id: '',
      student_id: '',
      institution_id: '',
      tutor_id: '',
      starts_on: '',
      ends_on: '',
    },
  })

  const editOrderValue = useWatch({ control: editForm.control, name: 'order_id' })
  const editStudentValue = useWatch({ control: editForm.control, name: 'student_id' })
  const editInstitutionValue = useWatch({ control: editForm.control, name: 'institution_id' })
  const editTutorValue = useWatch({ control: editForm.control, name: 'tutor_id' })

  const openEdit = (row: AssignmentItem) => {
    setEditing(row)
    setFormError(null)
    editForm.reset({
      order_id: row.order ? String(row.order.id) : '',
      student_id: row.student ? String(row.student.id) : '',
      institution_id: row.institution ? String(row.institution.id) : '',
      tutor_id: row.tutor ? String(row.tutor.id) : '',
      starts_on: row.starts_on ?? '',
      ends_on: row.ends_on ?? '',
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
          student_id: Number(values.student_id),
          institution_id: Number(values.institution_id),
          tutor_id: Number(values.tutor_id),
          starts_on: values.starts_on,
          ends_on: values.ends_on,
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
    confirm_overlaps: confirmOverlaps,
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
      setConfirmOverlaps(false)
    } catch (failure) {
      setBulkError(toApiError(failure).message)
    }
  }

  const runCreate = async () => {
    if (!preview) {
      return
    }

    if (preview.summary.warning > 0 && !confirmOverlaps) {
      setBulkError(t('orders.validation.confirmOverlaps'))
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
    { key: 'order', header: t('orders.label.order'), render: (row) => row.order?.number ?? '—' },
    {
      key: 'institution',
      header: t('orders.label.institution'),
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
      render: (row) =>
        row.starts_on && row.ends_on
          ? `${formatIsoDate(row.starts_on)} — ${formatIsoDate(row.ends_on)}`
          : '—',
    },
  ]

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

      <div className="space-y-3">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <RemoteSelect
            id="assignments-order"
            label={t('orders.label.order')}
            value={orderFilter}
            placeholder={t('orders.label.allOrders')}
            queryKey="orders"
            load={loadOrderOptions}
            onChange={(value) => {
              setOrderFilter(value)
              setPage(1)
            }}
          />

          <UserSelect
            id="assignments-student"
            label={t('orders.label.student')}
            value={studentFilter}
            role="student"
            placeholder={t('orders.filters.allStudents')}
            onChange={(value) => {
              setStudentFilter(value)
              setPage(1)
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
              setInstitutionFilter(value)
              setPage(1)
            }}
          />

          <UserSelect
            id="assignments-tutor"
            label={t('orders.label.tutor')}
            value={tutorFilter}
            role="teacher"
            placeholder={t('orders.filters.allTutors')}
            onChange={(value) => {
              setTutorFilter(value)
              setPage(1)
            }}
          />
        </div>

        <Button variant="outline" size="sm" onClick={resetFilters}>
          {t('orders.filters.reset')}
        </Button>
      </div>

      <DataTable<AssignmentItem>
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
        emptyTitle={t('orders.assignment.emptyTitle')}
        emptyDescription={t('orders.assignment.emptyDescription')}
      />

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
            <DialogDescription>
              {t('orders.assignment.bulkDescription')}
            </DialogDescription>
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

                    const period = availablePeriods.find(
                      (item) => String(item.id) === value,
                    )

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
                    <option key={period.id} value={period.id}>
                      {formatIsoDate(period.starts_on)} — {formatIsoDate(period.ends_on)}
                    </option>
                  ))}
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="bulk-starts">{t('orders.label.from')}</Label>
                <Input
                  id="bulk-starts"
                  type="date"
                  value={startsOn}
                  onChange={(event) => {
                    setStartsOn(event.target.value)
                    resetPreview()
                  }}
                />
              </div>

              <div className="space-y-2">
                <Label htmlFor="bulk-ends">{t('orders.label.to')}</Label>
                <Input
                  id="bulk-ends"
                  type="date"
                  value={endsOn}
                  onChange={(event) => {
                    setEndsOn(event.target.value)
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
                        <tr key={row.student?.id ?? index} className="border-t">
                          <td className="py-1">{row.student?.full_name ?? '—'}</td>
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

                {preview.summary.warning > 0 ? (
                  <label className="flex items-center gap-2 text-sm">
                    <input
                      type="checkbox"
                      checked={confirmOverlaps}
                      onChange={(event) => setConfirmOverlaps(event.target.checked)}
                    />
                    {t('orders.assignment.confirmOverlapsCheckbox')}
                  </label>
                ) : null}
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
            <DialogDescription>
              {t('orders.assignment.editDescription')}
            </DialogDescription>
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
                <RemoteSelect
                  key={`edit-student-${editing?.id ?? 'none'}`}
                  id="edit-student"
                  label={t('orders.label.student')}
                  value={editStudentValue ?? ''}
                  placeholder={t('orders.validation.chooseStudent')}
                  queryKey="students"
                  load={loadStudentOptions}
                  initialLabel={
                    editing?.student
                      ? `${editing.student.full_name} · ${editing.student.iin ?? ''}`
                      : undefined
                  }
                  onChange={(value) => {
                    editForm.setValue('student_id', value, { shouldValidate: true })
                  }}
                />
                <FieldError message={editForm.formState.errors.student_id?.message} />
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
                    editing?.tutor
                      ? `${editing.tutor.full_name} · ${editing.tutor.iin}`
                      : undefined
                  }
                  onChange={(value) => {
                    editForm.setValue('tutor_id', value, { shouldValidate: true })
                  }}
                />
                <FieldError message={editForm.formState.errors.tutor_id?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="edit-starts">{t('orders.label.from')}</Label>
                <Input id="edit-starts" type="date" {...editForm.register('starts_on')} />
                <FieldError message={editForm.formState.errors.starts_on?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="edit-ends">{t('orders.label.to')}</Label>
                <Input id="edit-ends" type="date" {...editForm.register('ends_on')} />
                <FieldError message={editForm.formState.errors.ends_on?.message} />
              </div>
            </div>

            {editing?.is_locked ? (
              <p className="text-sm text-muted-foreground">
                {t('orders.assignment.periodLockedHint')}
              </p>
            ) : null}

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
