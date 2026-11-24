import { zodResolver } from '@hookform/resolvers/zod'
import { useMemo, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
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
import { useUsers } from '@/features/users/model/useUsers'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import type {
  AssignmentItem,
  BulkPreviewResult,
  InstitutionItem,
  OrderItem,
} from '../api/ordersApi'
import { assignmentSchema, type AssignmentValues } from '../model/schemas'
import {
  useBulkCreate,
  useBulkPreview,
  useDeleteResource,
  useResourceList,
  useUpdateResource,
} from '../model/useOrders'

const SKIP_REASONS: Record<string, string> = {
  already_assigned: 'уже назначен по этому приказу',
  overlap_same_institution: 'пересечение дат в этой организации',
  overlap_other_institution: 'пересечение дат в другой организации',
  not_a_student: 'пользователь не студент',
  inactive_student: 'учётная запись не активирована',
}

export function AssignmentsPage() {
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.assignmentsManage)
  const [searchParams] = useSearchParams()

  const initialOrder = searchParams.get('order_id') ?? ''

  const [page, setPage] = useState(1)
  const [orderFilter, setOrderFilter] = useState(initialOrder)

  const [bulkOpen, setBulkOpen] = useState(false)
  const [orderId, setOrderId] = useState(initialOrder)
  const [periodId, setPeriodId] = useState('')
  const [startsOn, setStartsOn] = useState('')
  const [endsOn, setEndsOn] = useState('')
  const [institutionId, setInstitutionId] = useState('')
  const [tutorId, setTutorId] = useState('')
  const [groupFilter, setGroupFilter] = useState('')
  const [studentSearch, setStudentSearch] = useState('')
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
      filter: { order_id: orderFilter || undefined },
    },
  )

  const { rows: orders } = useResourceList<OrderItem>('orders', { perPage: 100 })
  const { rows: institutions } = useResourceList<InstitutionItem>('institutions', {
    perPage: 100,
  })
  const { rows: students } = useUsers({ perPage: 100, role: 'student' })
  const { rows: teachers } = useUsers({ perPage: 100, role: 'teacher' })

  const updateMutation = useUpdateResource<AssignmentItem>('assignments')
  const deleteMutation = useDeleteResource('assignments')
  const previewMutation = useBulkPreview()
  const bulkCreateMutation = useBulkCreate()

  const selectedOrder = orders.find((order) => String(order.id) === orderId)
  const availablePeriods = selectedOrder?.periods ?? []

  const groups = useMemo(() => {
    const map = new Map<number, string>()

    for (const student of students) {
      if (student.group && student.status === 'active') {
        map.set(student.group.id, student.group.code)
      }
    }

    return [...map.entries()].map(([id, code]) => ({ id, code }))
  }, [students])

  const visibleStudents = useMemo(() => {
    const query = studentSearch.trim().toLowerCase()

    return students.filter((student) => {
      if (student.status !== 'active') {
        return false
      }

      if (groupFilter !== '' && String(student.group?.id ?? '') !== groupFilter) {
        return false
      }

      if (query === '') {
        return true
      }

      return (
        student.full_name.toLowerCase().includes(query) ||
        (student.iin ?? '').includes(query)
      )
    })
  }, [students, groupFilter, studentSearch])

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
    setGroupFilter('')
    setStudentSearch('')
    setSelectedStudents([])
    resetPreview()
    setFormError(null)
    setBulkOpen(true)
  }

  const editForm = useForm<AssignmentValues>({
    resolver: zodResolver(assignmentSchema),
    defaultValues: { order_id: '', student_id: '', institution_id: '', tutor_id: '' },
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
        },
      })
      toast.success('Назначение обновлено.')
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
    if (!orderId) return 'Выберите приказ.'
    if (!startsOn || !endsOn) return 'Укажите период практики.'
    if (endsOn < startsOn) return 'Дата окончания раньше даты начала.'
    if (!institutionId) return 'Выберите организацию.'
    if (!tutorId) return 'Выберите тьютора.'
    if (selectedStudents.length === 0) return 'Отметьте хотя бы одного студента.'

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
      setBulkError('Подтвердите создание с пересечениями.')
      return
    }

    setBulkError(null)

    try {
      const result = await bulkCreateMutation.mutateAsync(bulkPayload())
      toast.success(
        `Создано назначений: ${result.created.length}. Пропущено: ${result.skipped.length}.`,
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
      toast.success('Назначение удалено.')
      setDeleting(null)
      await refetch()
    } catch (failure) {
      setDeleteError(toApiError(failure).message)
    }
  }

  const toggleStudent = (id: number) => {
    resetPreview()
    setSelectedStudents((current) =>
      current.includes(id) ? current.filter((value) => value !== id) : [...current, id],
    )
  }

  const columns: DataColumn<AssignmentItem>[] = [
    {
      key: 'student',
      header: 'Студент',
      render: (row) => (
        <div>
          <p className="font-medium">{row.student?.full_name ?? '—'}</p>
          <p className="text-xs text-muted-foreground">{row.student?.iin ?? ''}</p>
        </div>
      ),
    },
    { key: 'order', header: 'Приказ', render: (row) => row.order?.number ?? '—' },
    {
      key: 'institution',
      header: 'Организация',
      render: (row) => row.institution?.name ?? '—',
    },
    {
      key: 'tutor',
      header: 'Тьютор',
      render: (row) => (
        <div>
          <p className="font-medium">{row.tutor?.full_name ?? '—'}</p>
          <p className="text-xs text-muted-foreground">{row.tutor?.iin ?? ''}</p>
        </div>
      ),
    },
  ]

  if (canManage) {
    columns.push({
      key: 'actions',
      header: '',
      className: 'text-right',
      render: (row) => (
        <div className="flex flex-wrap justify-end gap-2">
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
        </div>
      ),
    })
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Назначения"
        description="Приказ, период практики, организация, тьютор и студенты."
        actions={
          canManage ? <Button onClick={openBulk}>Добавить назначение</Button> : null
        }
      />

      <div className="w-full max-w-xs space-y-2">
        <Label htmlFor="assignments-order">Приказ</Label>
        <Select
          id="assignments-order"
          value={orderFilter}
          onChange={(event) => {
            setOrderFilter(event.target.value)
            setPage(1)
          }}
        >
          <option value="">Все</option>
          {orders.map((order) => (
            <option key={order.id} value={order.id}>
              {order.number}
            </option>
          ))}
        </Select>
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
        emptyTitle="Назначений нет"
        emptyDescription="Создайте назначение для группы или студента."
      />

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
            <DialogTitle>Новое назначение</DialogTitle>
            <DialogDescription>
              Период вводится один раз для всей группы. Даты можно переопределить.
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4">
            {bulkError ? <Alert variant="destructive">{bulkError}</Alert> : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="bulk-order">Приказ</Label>
                <Select
                  id="bulk-order"
                  value={orderId}
                  onChange={(event) => {
                    setOrderId(event.target.value)
                    setPeriodId('')
                    setStartsOn('')
                    setEndsOn('')
                    resetPreview()
                  }}
                >
                  <option value="">Выберите</option>
                  {orders.map((order) => (
                    <option key={order.id} value={order.id}>
                      {order.number}
                    </option>
                  ))}
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="bulk-period">Период из приказа</Label>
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
                    {availablePeriods.length === 0 ? 'Периодов нет' : 'Выберите'}
                  </option>
                  {availablePeriods.map((period) => (
                    <option key={period.id} value={period.id}>
                      {formatIsoDate(period.starts_on)} — {formatIsoDate(period.ends_on)}
                    </option>
                  ))}
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="bulk-starts">С</Label>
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
                <Label htmlFor="bulk-ends">По</Label>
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

              <div className="space-y-2">
                <Label htmlFor="bulk-institution">Организация</Label>
                <Select
                  id="bulk-institution"
                  value={institutionId}
                  onChange={(event) => {
                    setInstitutionId(event.target.value)
                    resetPreview()
                  }}
                >
                  <option value="">Выберите</option>
                  {institutions.map((institution) => (
                    <option key={institution.id} value={institution.id}>
                      {institution.name}
                    </option>
                  ))}
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="bulk-tutor">Тьютор</Label>
                <Select
                  id="bulk-tutor"
                  value={tutorId}
                  onChange={(event) => {
                    setTutorId(event.target.value)
                    resetPreview()
                  }}
                >
                  <option value="">Выберите</option>
                  {teachers.map((teacher) => (
                    <option key={teacher.id} value={teacher.id}>
                      {teacher.full_name} · {teacher.iin}
                    </option>
                  ))}
                </Select>
              </div>
            </div>

            <div className="space-y-2">
              <div className="flex flex-wrap items-end justify-between gap-2">
                <p className="text-sm font-medium">
                  Студенты <span className="text-muted-foreground">({selectedStudents.length})</span>
                </p>
                <div className="flex flex-wrap items-end gap-2">
                  <div className="space-y-1">
                    <Label htmlFor="bulk-group">Группа</Label>
                    <Select
                      id="bulk-group"
                      value={groupFilter}
                      onChange={(event) => setGroupFilter(event.target.value)}
                    >
                      <option value="">Все</option>
                      {groups.map((group) => (
                        <option key={group.id} value={group.id}>
                          {group.code}
                        </option>
                      ))}
                    </Select>
                  </div>
                  <div className="space-y-1">
                    <Label htmlFor="bulk-search">Поиск</Label>
                    <Input
                      id="bulk-search"
                      value={studentSearch}
                      onChange={(event) => setStudentSearch(event.target.value)}
                      placeholder="ФИО или ИИН"
                    />
                  </div>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => {
                      resetPreview()
                      setSelectedStudents((current) => [
                        ...new Set([...current, ...visibleStudents.map((student) => student.id)]),
                      ])
                    }}
                  >
                    Выбрать всех
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => {
                      resetPreview()
                      setSelectedStudents([])
                    }}
                  >
                    Снять
                  </Button>
                </div>
              </div>

              <div className="max-h-56 space-y-1 overflow-y-auto rounded-md border p-2">
                {visibleStudents.length === 0 ? (
                  <p className="text-sm text-muted-foreground">Студентов нет.</p>
                ) : null}

                {visibleStudents.map((student) => (
                  <label key={student.id} className="flex items-center gap-2 text-sm">
                    <input
                      type="checkbox"
                      checked={selectedStudents.includes(student.id)}
                      onChange={() => toggleStudent(student.id)}
                    />
                    <span>
                      {student.full_name}
                      {student.group ? ` · ${student.group.code}` : ''}
                      {student.iin ? ` · ${student.iin}` : ''}
                    </span>
                  </label>
                ))}
              </div>
            </div>

            {preview ? (
              <div className="space-y-2 rounded-md border p-3">
                <p className="text-sm font-medium">
                  К созданию: {preview.summary.create + preview.summary.warning} · пропущено:{' '}
                  {preview.summary.skip} · предупреждений: {preview.summary.warning} · недель:{' '}
                  {preview.summary.weeks}
                </p>

                <div className="max-h-56 overflow-y-auto">
                  <table className="w-full text-sm">
                    <thead>
                      <tr className="text-left text-muted-foreground">
                        <th className="py-1">Студент</th>
                        <th className="py-1">Статус</th>
                        <th className="py-1">Недель</th>
                      </tr>
                    </thead>
                    <tbody>
                      {preview.students.map((row, index) => (
                        <tr key={row.student?.id ?? index} className="border-t">
                          <td className="py-1">{row.student?.full_name ?? '—'}</td>
                          <td className="py-1">
                            {row.status === 'create'
                              ? 'создать'
                              : SKIP_REASONS[row.reason ?? ''] ?? row.reason}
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
                    Создать несмотря на пересечения по датам
                  </label>
                ) : null}
              </div>
            ) : null}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setBulkOpen(false)}>
                Отмена
              </Button>
              {preview === null ? (
                <Button
                  type="button"
                  variant="outline"
                  disabled={previewMutation.isPending}
                  onClick={() => void runPreview()}
                >
                  {previewMutation.isPending ? <Spinner /> : null}
                  Проверить
                </Button>
              ) : null}
              {preview !== null && preview.summary.create + preview.summary.warning > 0 ? (
                <Button
                  type="button"
                  disabled={bulkCreateMutation.isPending}
                  onClick={() => void runCreate()}
                >
                  {bulkCreateMutation.isPending ? <Spinner /> : null}
                  Создать {preview.summary.create + preview.summary.warning}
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
            <DialogTitle>Изменить назначение</DialogTitle>
            <DialogDescription>
              Приказ, студент, организация и тьютор от университета.
            </DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={editOnSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="edit-order">Приказ</Label>
                <Select id="edit-order" {...editForm.register('order_id')}>
                  <option value="">Выберите</option>
                  {editOrderValue &&
                  editing?.order &&
                  !orders.some((order) => String(order.id) === editOrderValue) ? (
                    <option value={editOrderValue}>{editing.order.number}</option>
                  ) : null}
                  {orders.map((order) => (
                    <option key={order.id} value={order.id}>
                      {order.number}
                    </option>
                  ))}
                </Select>
                <FieldError message={editForm.formState.errors.order_id?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="edit-student">Студент</Label>
                <Select id="edit-student" {...editForm.register('student_id')}>
                  <option value="">Выберите</option>
                  {editStudentValue &&
                  editing?.student &&
                  !students.some((student) => String(student.id) === editStudentValue) ? (
                    <option value={editStudentValue}>
                      {editing.student.full_name} · {editing.student.iin}
                    </option>
                  ) : null}
                  {students.map((student) => (
                    <option key={student.id} value={student.id}>
                      {student.full_name} · {student.iin}
                    </option>
                  ))}
                </Select>
                <FieldError message={editForm.formState.errors.student_id?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="edit-institution">Организация</Label>
                <Select id="edit-institution" {...editForm.register('institution_id')}>
                  <option value="">Выберите</option>
                  {editInstitutionValue &&
                  editing?.institution &&
                  !institutions.some((item) => String(item.id) === editInstitutionValue) ? (
                    <option value={editInstitutionValue}>{editing.institution.name}</option>
                  ) : null}
                  {institutions.map((institution) => (
                    <option key={institution.id} value={institution.id}>
                      {institution.name}
                    </option>
                  ))}
                </Select>
                <FieldError message={editForm.formState.errors.institution_id?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="edit-tutor">Тьютор</Label>
                <Select id="edit-tutor" {...editForm.register('tutor_id')}>
                  <option value="">Выберите</option>
                  {editTutorValue &&
                  editing?.tutor &&
                  !teachers.some((teacher) => String(teacher.id) === editTutorValue) ? (
                    <option value={editTutorValue}>
                      {editing.tutor.full_name} · {editing.tutor.iin}
                    </option>
                  ) : null}
                  {teachers.map((teacher) => (
                    <option key={teacher.id} value={teacher.id}>
                      {teacher.full_name} · {teacher.iin}
                    </option>
                  ))}
                </Select>
                <FieldError message={editForm.formState.errors.tutor_id?.message} />
              </div>
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setEditOpen(false)}>
                Отмена
              </Button>
              <Button type="submit" disabled={editForm.formState.isSubmitting}>
                {editForm.formState.isSubmitting ? <Spinner /> : null}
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
        title="Удалить назначение?"
        description={`${deleting?.student?.full_name ?? ''} · ${
          deleting?.order?.number ?? ''
        }. Запись исчезнет из списков.`}
        isPending={deleteMutation.isPending}
        errorMessage={deleteError ?? undefined}
        onConfirm={() => {
          void confirmDelete()
        }}
      />
    </div>
  )
}
