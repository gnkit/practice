import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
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
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { useUsers } from '@/features/users/model/useUsers'
import { can } from '@/lib/access'
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import type { AssignmentItem, InstitutionItem, OrderItem } from '../api/ordersApi'
import { assignmentSchema, type AssignmentValues } from '../model/schemas'
import {
  useCreateResource,
  useDeleteResource,
  useResourceList,
  useUpdateResource,
} from '../model/useOrders'

export function AssignmentsPage() {
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.assignmentsManage)
  const [searchParams] = useSearchParams()

  const initialOrder = searchParams.get('order_id') ?? ''

  const [page, setPage] = useState(1)
  const [orderFilter, setOrderFilter] = useState(initialOrder)
  const [dialogOpen, setDialogOpen] = useState(false)
  const [editing, setEditing] = useState<AssignmentItem | null>(null)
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

  const createMutation = useCreateResource<AssignmentItem>('assignments')
  const updateMutation = useUpdateResource<AssignmentItem>('assignments')
  const deleteMutation = useDeleteResource('assignments')

  const form = useForm<AssignmentValues>({
    resolver: zodResolver(assignmentSchema),
    defaultValues: { order_id: initialOrder, student_id: '', institution_id: '', tutor_id: '' },
  })

  const studentValue = useWatch({ control: form.control, name: 'student_id' })
  const tutorValue = useWatch({ control: form.control, name: 'tutor_id' })

  const openCreate = () => {
    setEditing(null)
    setFormError(null)
    form.reset({
      order_id: orderFilter,
      student_id: '',
      institution_id: '',
      tutor_id: '',
    })
    setDialogOpen(true)
  }

  const openEdit = (row: AssignmentItem) => {
    setEditing(row)
    setFormError(null)
    form.reset({
      order_id: row.order ? String(row.order.id) : '',
      student_id: row.student ? String(row.student.id) : '',
      institution_id: row.institution ? String(row.institution.id) : '',
      tutor_id: row.tutor ? String(row.tutor.id) : '',
    })
    setDialogOpen(true)
  }

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null)

    const payload = {
      order_id: Number(values.order_id),
      student_id: Number(values.student_id),
      institution_id: Number(values.institution_id),
      tutor_id: Number(values.tutor_id),
    }

    try {
      if (editing) {
        await updateMutation.mutateAsync({ id: editing.id, payload })
        toast.success('Назначение обновлено.')
      } else {
        await createMutation.mutateAsync(payload)
        toast.success('Назначение создано.')
      }

      setDialogOpen(false)
      setEditing(null)
    } catch (failure) {
      const apiError = toApiError(failure)

      for (const [field, message] of Object.entries(apiError.errors ?? {})) {
        if (
          field === 'order_id' ||
          field === 'student_id' ||
          field === 'institution_id' ||
          field === 'tutor_id'
        ) {
          form.setError(field, { type: 'server', message: message[0] })
        }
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
      toast.success('Назначение удалено.')
      setDeleting(null)
      await refetch()
    } catch (failure) {
      setDeleteError(toApiError(failure).message)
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
        description="Студент, приказ, организация и тьютор от университета."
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
        onOpenChange={(next) => {
          if (!next) {
            setDialogOpen(false)
            setEditing(null)
          }
        }}
      >
        <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{editing ? 'Изменить назначение' : 'Новое назначение'}</DialogTitle>
            <DialogDescription>
              Приказ, студент, организация и тьютор от университета.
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
                  {studentValue &&
                  editing?.student &&
                  !students.some((student) => String(student.id) === studentValue) ? (
                    <option value={studentValue}>{editing.student.full_name}</option>
                  ) : null}
                  {students.map((student) => (
                    <option key={student.id} value={student.id}>
                      {student.full_name} · {student.iin}
                    </option>
                  ))}
                </Select>
                <FieldError message={form.formState.errors.student_id?.message} />
              </div>

              <div className="space-y-2">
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

              <div className="space-y-2">
                <Label htmlFor="a-tutor">Тьютор</Label>
                <Select id="a-tutor" {...form.register('tutor_id')}>
                  <option value="">Выберите</option>
                  {tutorValue &&
                  editing?.tutor &&
                  !teachers.some((teacher) => String(teacher.id) === tutorValue) ? (
                    <option value={tutorValue}>{editing.tutor.full_name}</option>
                  ) : null}
                  {teachers.map((teacher) => (
                    <option key={teacher.id} value={teacher.id}>
                      {teacher.full_name} · {teacher.iin}
                    </option>
                  ))}
                </Select>
                <FieldError message={form.formState.errors.tutor_id?.message} />
              </div>
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Отмена
              </Button>
              <Button type="submit" disabled={form.formState.isSubmitting}>
                {form.formState.isSubmitting ? <Spinner /> : null}
                {editing ? 'Сохранить' : 'Создать'}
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
