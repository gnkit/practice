import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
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
import type { Group } from '@/features/reference-data/api/referenceApi'
import { useReferenceList } from '@/features/reference-data/model/useReference'
import { useUsers } from '@/features/users/model/useUsers'
import { can } from '@/lib/access'
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import {
  assignmentStatusLabels,
  languageLabels,
  reviewerLabelLabels,
  type AssignmentItem,
  type InstitutionItem,
  type OrderItem,
  type PracticeTypeItem,
} from '../api/ordersApi'
import { assignmentSchema, courseOptions } from '../model/schemas'
import {
  useCreateResource,
  useDeleteResource,
  useResourceList,
} from '../model/useOrders'

interface AssignmentValues {
  order_id: string
  student_id: string
  practice_type_id: string
  institution_id?: string
  group_id?: string
  course: string
  language: 'kz' | 'ru' | 'en'
  starts_on: string
  ends_on: string
  submission_deadline?: string
  place_name: string
  section_label?: string
  note?: string
}

interface ReviewerDraft {
  user_id: string
  label: string
}

const emptyValues: AssignmentValues = {
  order_id: '',
  student_id: '',
  practice_type_id: '',
  institution_id: '',
  group_id: '',
  course: '2',
  language: 'ru',
  starts_on: '',
  ends_on: '',
  submission_deadline: '',
  place_name: '',
  section_label: '',
  note: '',
}

function statusBadge(status: string): string {
  switch (status) {
    case 'active':
      return 'rounded-md bg-emerald-500/10 px-2 py-1 text-xs text-emerald-700 dark:text-emerald-300'
    case 'cancelled':
      return 'rounded-md bg-destructive/10 px-2 py-1 text-xs text-destructive'
    default:
      return 'rounded-md bg-muted px-2 py-1 text-xs text-muted-foreground'
  }
}

export function AssignmentsPage() {
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.assignmentsManage)

  const [page, setPage] = useState(1)
  const [orderFilter, setOrderFilter] = useState('')
  const [statusFilter, setStatusFilter] = useState('')

  const [dialogOpen, setDialogOpen] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)
  const [conflicts, setConflicts] = useState<Array<Record<string, unknown>>>([])
  const [reviewers, setReviewers] = useState<ReviewerDraft[]>([])
  const [cancelling, setCancelling] = useState<AssignmentItem | null>(null)
  const [cancelError, setCancelError] = useState<string | null>(null)

  const { rows, meta, isLoading, error, refetch } = useResourceList<AssignmentItem>(
    'assignments',
    {
      page,
      filter: {
        order_id: orderFilter || undefined,
        status: statusFilter || undefined,
      },
    },
  )

  const { rows: orders } = useResourceList<OrderItem>('orders', { perPage: 100 })
  const { rows: practiceTypes } = useResourceList<PracticeTypeItem>('practice-types', {
    perPage: 100,
  })
  const { rows: institutions } = useResourceList<InstitutionItem>('institutions', {
    perPage: 100,
  })
  const { rows: groups } = useReferenceList<Group>('groups', { perPage: 100 })
  const { rows: students } = useUsers({ perPage: 100, role: 'student' })
  const { rows: teachers } = useUsers({ perPage: 100, role: 'teacher' })

  const createMutation = useCreateResource<AssignmentItem>('assignments')
  const cancelMutation = useDeleteResource('assignments')

  const form = useForm<AssignmentValues>({
    resolver: zodResolver(assignmentSchema),
    defaultValues: emptyValues,
  })

  const openCreate = () => {
    setFormError(null)
    setConflicts([])
    setReviewers([])
    form.reset(emptyValues)
    setDialogOpen(true)
  }

  const submit = async (confirmOverlap = false) => {
    const values = form.getValues()
    setFormError(null)

    try {
      await createMutation.mutateAsync({
        ...values,
        institution_id: values.institution_id || null,
        group_id: values.group_id || null,
        submission_deadline: values.submission_deadline || null,
        section_label: values.section_label || null,
        note: values.note || null,
        confirm_overlap: confirmOverlap,
        reviewers: reviewers
          .filter((reviewer) => reviewer.user_id !== '')
          .map((reviewer) => ({
            user_id: Number(reviewer.user_id),
            label: reviewer.label,
          })),
      })

      toast.success('Назначение создано.')
      setDialogOpen(false)
      setConflicts([])
    } catch (failure) {
      const apiError = toApiError(failure)

      if (apiError.code === 'overlap_warning' || apiError.code === 'assignment_overlap' || apiError.code === 'duplicate_assignment') {
        const list = (apiError.body as { conflicts?: Array<Record<string, unknown>> } | undefined)
          ?.conflicts
        setConflicts(list ?? [])
      }

      form.setError('root', { message: apiError.message })
      setFormError(apiError.message)
    }
  }

  const onSubmit = form.handleSubmit(() => submit(false))

  const confirmCancel = async () => {
    if (!cancelling) {
      return
    }

    setCancelError(null)

    try {
      await cancelMutation.mutateAsync(cancelling.id)
      toast.success('Назначение отменено.')
      setCancelling(null)
    } catch (failure) {
      setCancelError(toApiError(failure).message)
    }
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
    {
      key: 'order',
      header: 'Приказ',
      render: (row) => row.order?.number ?? '—',
    },
    {
      key: 'practice',
      header: 'Практика',
      render: (row) => row.practice_type?.name ?? '—',
    },
    {
      key: 'place',
      header: 'Место',
      render: (row) => row.institution?.name ?? row.place_name,
    },
    {
      key: 'dates',
      header: 'Период',
      render: (row) => `${row.starts_on} — ${row.ends_on}`,
    },
    {
      key: 'status',
      header: 'Статус',
      render: (row) => (
        <span className={statusBadge(row.status)}>
          {assignmentStatusLabels[row.status] ?? row.status}
        </span>
      ),
    },
    {
      key: 'reviewers',
      header: 'Оценивающих',
      render: (row) => row.reviewers.length,
    },
  ]

  if (canManage) {
    columns.push({
      key: 'actions',
      header: '',
      className: 'text-right',
      render: (row) =>
        row.status === 'active' ? (
          <Button
            variant="ghost"
            size="sm"
            onClick={() => {
              setCancelError(null)
              setCancelling(row)
            }}
          >
            Отменить
          </Button>
        ) : null,
    })
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Назначения"
        description="Студент, место практики, даты и оценивающие."
        actions={canManage ? <Button onClick={openCreate}>Добавить назначение</Button> : null}
      />

      <div className="flex flex-wrap items-end gap-3">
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

        <div className="w-full max-w-48 space-y-2">
          <Label htmlFor="assignments-status">Статус</Label>
          <Select
            id="assignments-status"
            value={statusFilter}
            onChange={(event) => {
              setStatusFilter(event.target.value)
              setPage(1)
            }}
          >
            <option value="">Все</option>
            {Object.entries(assignmentStatusLabels).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </Select>
        </div>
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
        emptyDescription="Создайте назначение для студента."
      />

      <Dialog
        open={dialogOpen}
        onOpenChange={(next) => (next ? undefined : setDialogOpen(false))}
      >
        <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
          <DialogHeader>
            <DialogTitle>Новое назначение</DialogTitle>
            <DialogDescription>
              Даты и место практики. Оценивающих можно добавить сразу.
            </DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={onSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            {conflicts.length > 0 ? (
              <Alert variant="warning">
                <p className="font-medium">Пересечения по датам:</p>
                <ul className="list-disc pl-5 text-sm">
                  {conflicts.map((conflict, index) => (
                    <li key={index}>
                      Приказ {String(conflict.order_number ?? '—')}, {String(conflict.institution ?? '')},{' '}
                      {String(conflict.starts_on ?? '')} — {String(conflict.ends_on ?? '')}
                    </li>
                  ))}
                </ul>
                <Button
                  type="button"
                  size="sm"
                  className="mt-3"
                  onClick={() => void submit(true)}
                >
                  Всё равно назначить
                </Button>
              </Alert>
            ) : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="a-order">Приказ</Label>
                <Select id="a-order" {...form.register('order_id')}>
                  <option value="">Выберите</option>
                  {orders.map((order) => (
                    <option key={order.id} value={order.id}>
                      {order.number} от {order.order_date}
                    </option>
                  ))}
                </Select>
                <FieldError message={form.formState.errors.order_id?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-student">Студент</Label>
                <Select id="a-student" {...form.register('student_id')}>
                  <option value="">Выберите</option>
                  {students.map((student) => (
                    <option key={student.id} value={student.id}>
                      {student.full_name} · {student.iin}
                    </option>
                  ))}
                </Select>
                <FieldError message={form.formState.errors.student_id?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-type">Тип практики</Label>
                <Select id="a-type" {...form.register('practice_type_id')}>
                  <option value="">Выберите</option>
                  {practiceTypes.map((type) => (
                    <option key={type.id} value={type.id}>
                      {type.name}
                    </option>
                  ))}
                </Select>
                <FieldError message={form.formState.errors.practice_type_id?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-institution">Организация</Label>
                <Select id="a-institution" {...form.register('institution_id')}>
                  <option value="">Не выбрана</option>
                  {institutions.map((institution) => (
                    <option key={institution.id} value={institution.id}>
                      {institution.name}
                    </option>
                  ))}
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-group">Группа</Label>
                <Select id="a-group" {...form.register('group_id')}>
                  <option value="">Не выбрана</option>
                  {groups.map((group) => (
                    <option key={group.id} value={group.id}>
                      {group.code}
                    </option>
                  ))}
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-course">Курс</Label>
                <Select id="a-course" {...form.register('course')}>
                  {courseOptions.map((option) => (
                    <option key={option.value} value={option.value}>
                      {option.label}
                    </option>
                  ))}
                </Select>
                <FieldError message={form.formState.errors.course?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-language">Язык</Label>
                <Select id="a-language" {...form.register('language')}>
                  {Object.entries(languageLabels).map(([value, label]) => (
                    <option key={value} value={value}>
                      {label}
                    </option>
                  ))}
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-place">Место практики</Label>
                <Input id="a-place" {...form.register('place_name')} />
                <FieldError message={form.formState.errors.place_name?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-start">Начало</Label>
                <Input id="a-start" type="date" {...form.register('starts_on')} />
                <FieldError message={form.formState.errors.starts_on?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-end">Окончание</Label>
                <Input id="a-end" type="date" {...form.register('ends_on')} />
                <FieldError message={form.formState.errors.ends_on?.message} />
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-deadline">Дедлайн сдачи</Label>
                <Input id="a-deadline" type="date" {...form.register('submission_deadline')} />
                <p className="text-xs text-muted-foreground">
                  Пусто — окончание + 7 дней.
                </p>
              </div>

              <div className="space-y-2">
                <Label htmlFor="a-section">Пункт приказа</Label>
                <Input id="a-section" placeholder="1.2" {...form.register('section_label')} />
              </div>

              <div className="space-y-2 sm:col-span-2">
                <Label htmlFor="a-note">Примечание</Label>
                <Input id="a-note" {...form.register('note')} />
              </div>
            </div>

            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <p className="text-sm font-medium">Оценивающие</p>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() =>
                    setReviewers((current) => [...current, { user_id: '', label: 'supervisor' }])
                  }
                >
                  Добавить
                </Button>
              </div>

              {reviewers.length === 0 ? (
                <p className="text-xs text-muted-foreground">
                  Можно добавить позже. Итог публикуется, когда оценят все.
                </p>
              ) : null}

              {reviewers.map((reviewer, index) => (
                <div key={index} className="flex flex-wrap items-end gap-2">
                  <div className="min-w-56 flex-1 space-y-1">
                    <Label htmlFor={`reviewer-${index}`}>Преподаватель</Label>
                    <Select
                      id={`reviewer-${index}`}
                      value={reviewer.user_id}
                      onChange={(event) =>
                        setReviewers((current) =>
                          current.map((item, itemIndex) =>
                            itemIndex === index ? { ...item, user_id: event.target.value } : item,
                          ),
                        )
                      }
                    >
                      <option value="">Выберите</option>
                      {teachers.map((teacher) => (
                        <option key={teacher.id} value={teacher.id}>
                          {teacher.full_name}
                        </option>
                      ))}
                    </Select>
                  </div>

                  <div className="w-52 space-y-1">
                    <Label htmlFor={`reviewer-label-${index}`}>Роль</Label>
                    <Select
                      id={`reviewer-label-${index}`}
                      value={reviewer.label}
                      onChange={(event) =>
                        setReviewers((current) =>
                          current.map((item, itemIndex) =>
                            itemIndex === index ? { ...item, label: event.target.value } : item,
                          ),
                        )
                      }
                    >
                      {Object.entries(reviewerLabelLabels).map(([value, label]) => (
                        <option key={value} value={value}>
                          {label}
                        </option>
                      ))}
                    </Select>
                  </div>

                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() =>
                      setReviewers((current) => current.filter((_, itemIndex) => itemIndex !== index))
                    }
                  >
                    Удалить
                  </Button>
                </div>
              ))}
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Отмена
              </Button>
              <Button type="submit" disabled={form.formState.isSubmitting}>
                {form.formState.isSubmitting ? <Spinner /> : null}
                Создать
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <ConfirmDialog
        open={cancelling !== null}
        onOpenChange={(open) => {
          if (!open) {
            setCancelling(null)
            setCancelError(null)
          }
        }}
        title="Отменить назначение?"
        description="Данные сохранятся, но практика будет помечена как отменённая."
        confirmLabel="Отменить назначение"
        isPending={cancelMutation.isPending}
        errorMessage={cancelError ?? undefined}
        onConfirm={() => {
          void confirmCancel()
        }}
      />
    </div>
  )
}
