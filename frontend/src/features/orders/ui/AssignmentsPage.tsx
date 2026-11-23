import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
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
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { useUsers } from '@/features/users/model/useUsers'
import { can } from '@/lib/access'
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import type {
  AssignmentItem,
  InstitutionItem,
  OrderItem,
} from '../api/ordersApi'
import { cancelAssignmentSchema, assignmentSchema } from '../model/schemas'
import {
  useCancelAssignment,
  useCreateResource,
  useResourceList,
} from '../model/useOrders'

interface AssignmentValues {
  order_id: string
  student_id: string
  institution_id: string
}

export function AssignmentsPage() {
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.assignmentsManage)
  const [searchParams] = useSearchParams()

  const initialOrder = searchParams.get('order_id') ?? ''

  const [page, setPage] = useState(1)
  const [orderFilter, setOrderFilter] = useState(initialOrder)
  const [dialogOpen, setDialogOpen] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)
  const [selectedReviewers, setSelectedReviewers] = useState<number[]>([])
  const [cancelling, setCancelling] = useState<AssignmentItem | null>(null)
  const [cancelError, setCancelError] = useState<string | null>(null)
  const [cancelReason, setCancelReason] = useState('')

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

  const createMutation = useCreateResource<AssignmentItem>('assignments')
  const cancelMutation = useCancelAssignment()

  const form = useForm<AssignmentValues>({
    resolver: zodResolver(assignmentSchema),
    defaultValues: { order_id: initialOrder, student_id: '', institution_id: '' },
  })

  const openCreate = () => {
    setFormError(null)
    setSelectedReviewers([])
    form.reset({ order_id: orderFilter, student_id: '', institution_id: '' })
    setDialogOpen(true)
  }

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    try {
      await createMutation.mutateAsync({
        order_id: Number(values.order_id),
        student_id: Number(values.student_id),
        institution_id: Number(values.institution_id),
        reviewers: selectedReviewers,
      })

      toast.success('Назначение создано.')
      setDialogOpen(false)
    } catch (failure) {
      const apiError = toApiError(failure)
      form.setError('root', { message: apiError.message })
      setFormError(apiError.message)
    }
  })

  const submitCancel = async () => {
    if (!cancelling) {
      return
    }

    const parsed = cancelAssignmentSchema.safeParse({ reason: cancelReason })

    if (!parsed.success) {
      setCancelError(parsed.error.issues[0]?.message ?? 'Проверьте причину')
      return
    }

    setCancelError(null)

    try {
      await cancelMutation.mutateAsync({ id: cancelling.id, reason: parsed.data.reason })
      toast.success('Назначение отменено.')
      setCancelling(null)
      setCancelReason('')
      await refetch()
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
    { key: 'order', header: 'Приказ', render: (row) => row.order?.number ?? '—' },
    {
      key: 'institution',
      header: 'Организация',
      render: (row) => row.institution?.name ?? '—',
    },
    {
      key: 'reviewers',
      header: 'Оценивающих',
      render: (row) =>
        row.reviewers.length === 0
          ? '—'
          : row.reviewers.map((reviewer) => reviewer.user?.full_name ?? '—').join(', '),
    },
  ]

  if (canManage) {
    columns.push({
      key: 'actions',
      header: '',
      className: 'text-right',
      render: (row) => (
        <Button
          variant="ghost"
          size="sm"
          onClick={() => {
            setCancelError(null)
            setCancelReason('')
            setCancelling(row)
          }}
        >
          Отменить
        </Button>
      ),
    })
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Назначения"
        description="Студент, приказ и организация практики."
        actions={
          canManage ? <Button onClick={openCreate}>Добавить назначение</Button> : null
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
        emptyDescription="Создайте назначение для студента."
      />

      <Dialog
        open={dialogOpen}
        onOpenChange={(next) => (next ? undefined : setDialogOpen(false))}
      >
        <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
          <DialogHeader>
            <DialogTitle>Новое назначение</DialogTitle>
            <DialogDescription>
              Приказ, студент и организация. Оценивающих можно добавить сразу.
            </DialogDescription>
          </DialogHeader>

          <form className="space-y-4" noValidate onSubmit={onSubmit}>
            {formError ? <Alert variant="destructive">{formError}</Alert> : null}

            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="a-order">Приказ</Label>
                <Select id="a-order" {...form.register('order_id')}>
                  <option value="">Выберите</option>
                  {orders.map((order) => (
                    <option key={order.id} value={order.id}>
                      {order.number}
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

              <div className="space-y-2 sm:col-span-2">
                <Label htmlFor="a-institution">Организация</Label>
                <Select id="a-institution" {...form.register('institution_id')}>
                  <option value="">Выберите</option>
                  {institutions.map((institution) => (
                    <option key={institution.id} value={institution.id}>
                      {institution.name}
                    </option>
                  ))}
                </Select>
                <FieldError message={form.formState.errors.institution_id?.message} />
              </div>
            </div>

            <div className="space-y-2">
              <p className="text-sm font-medium">Оценивающие из университета</p>
              <p className="text-xs text-muted-foreground">
                Внешних преподавателей студент добавит сам позже.
              </p>

              <div className="max-h-48 space-y-1 overflow-y-auto rounded-md border p-2">
                {teachers.length === 0 ? (
                  <p className="text-sm text-muted-foreground">Преподавателей нет.</p>
                ) : null}

                {teachers.map((teacher) => (
                  <label key={teacher.id} className="flex items-center gap-2 text-sm">
                    <input
                      type="checkbox"
                      checked={selectedReviewers.includes(teacher.id)}
                      onChange={(event) =>
                        setSelectedReviewers((current) =>
                          event.target.checked
                            ? [...current, teacher.id]
                            : current.filter((id) => id !== teacher.id),
                        )
                      }
                    />
                    <span>{teacher.full_name}</span>
                  </label>
                ))}
              </div>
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

      <Dialog
        open={cancelling !== null}
        onOpenChange={(next) => {
          if (!next) {
            setCancelling(null)
            setCancelReason('')
            setCancelError(null)
          }
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Отменить назначение?</DialogTitle>
            <DialogDescription>
              {cancelling?.student?.full_name ?? ''} · {cancelling?.order?.number ?? ''}.
              Запись сохранится в истории, но исчезнет из списка.
            </DialogDescription>
          </DialogHeader>

          {cancelError ? <Alert variant="destructive">{cancelError}</Alert> : null}

          <div className="space-y-2">
            <Label htmlFor="cancel-reason">Причина</Label>
            <textarea
              id="cancel-reason"
              rows={3}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              placeholder="Например: студент отказался от практики"
              value={cancelReason}
              onChange={(event) => setCancelReason(event.target.value)}
            />
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setCancelling(null)}>
              Не отменять
            </Button>
            <Button
              variant="destructive"
              disabled={cancelMutation.isPending}
              onClick={() => void submitCancel()}
            >
              {cancelMutation.isPending ? <Spinner /> : null}
              Отменить назначение
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
