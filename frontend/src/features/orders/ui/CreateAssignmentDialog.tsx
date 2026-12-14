import { zodResolver } from '@hookform/resolvers/zod'
import { useId, useState } from 'react'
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
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import type { AssignmentItem } from '../api/ordersApi'
import { formatIsoDate } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import { applyFieldErrors } from '@/lib/form-errors'
import { RemoteSelect } from '@/shared/ui/RemoteSelect'
import {
  loadInstitutionOptions,
  loadOrderOptions,
  loadTeacherOptions,
} from '../model/remoteOptions'
import { assignmentPeriods } from '../model/assignmentPeriods'
import { assignmentSchema, type AssignmentValues } from '../model/schemas'
import { useCreateResource, useOrderDetails } from '../model/useOrders'
import { StudentPicker } from './StudentPicker'

interface CreateAssignmentDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
}

const emptyValues: AssignmentValues = {
  period_id: '',
  order_id: '',
  student_id: '',
  institution_id: '',
  tutor_id: '',
  starts_on: '',
  ends_on: '',
}

export function CreateAssignmentDialog({ open, onOpenChange }: CreateAssignmentDialogProps) {
  const { t } = useTranslation()
  const fieldId = useId()
  const form = useForm<AssignmentValues>({
    resolver: zodResolver(assignmentSchema),
    defaultValues: emptyValues,
  })

  const createMutation = useCreateResource<AssignmentItem>('assignments')
  const orderId = useWatch({ control: form.control, name: 'order_id' })
  const periodId = useWatch({ control: form.control, name: 'period_id' }) ?? ''
  const startsOn = useWatch({ control: form.control, name: 'starts_on' })
  const endsOn = useWatch({ control: form.control, name: 'ends_on' })
  const institutionId = useWatch({ control: form.control, name: 'institution_id' })
  const tutorId = useWatch({ control: form.control, name: 'tutor_id' })
  const studentId = useWatch({ control: form.control, name: 'student_id' })
  const { order: selectedOrder } = useOrderDetails(Number(orderId))
  const availablePeriods = assignmentPeriods(selectedOrder)
  const [error, setError] = useState<string | null>(null)
  const submit = async (values: AssignmentValues) => {
    setError(null)

    try {
      await createMutation.mutateAsync({
        order_id: Number(values.order_id),
        institution_id: Number(values.institution_id),
        tutor_id: Number(values.tutor_id),
        student_id: Number(values.student_id),
        starts_on: values.starts_on,
        ends_on: values.ends_on,
      })
      toast.success(t('orders.assignment.createdToast'))
      onOpenChange(false)
    } catch (failure) {
      const apiError = toApiError(failure)

      applyFieldErrors(apiError, form.setError, [
        'order_id',
        'student_id',
        'institution_id',
        'tutor_id',
        'starts_on',
        'ends_on',
      ] as const)
      setError(apiError.message)
    }
  }

  const onSubmit = form.handleSubmit((values) => submit(values))

  const handleOpenChange = (next: boolean) => {
    if (createMutation.isPending && !next) {
      return
    }

    onOpenChange(next)
  }

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{t('orders.assignment.single')}</DialogTitle>
          <DialogDescription>{t('orders.assignment.singleDescription')}</DialogDescription>
        </DialogHeader>

        <form className="space-y-4" noValidate onSubmit={onSubmit}>
          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-2">
              <RemoteSelect
                id={`${fieldId}-order`}
                label={t('orders.label.order')}
                value={orderId}
                placeholder={t('orders.validation.chooseOrder')}
                queryKey="orders"
                load={loadOrderOptions}
                disabled={createMutation.isPending}
                onChange={(value) => {
                  form.setValue('order_id', value, { shouldDirty: true })
                  form.setValue('period_id', '')
                  form.setValue('starts_on', '')
                  form.setValue('ends_on', '')
                }}
              />
              <FieldError message={form.formState.errors.order_id?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor={`${fieldId}-period`}>{t('orders.label.periodFromOrder')}</Label>
              <Select
                id={`${fieldId}-period`}
                value={periodId}
                disabled={createMutation.isPending || availablePeriods.length === 0}
                onChange={(event) => {
                  const value = event.target.value
                  form.setValue('period_id', value, { shouldDirty: true })

                  const period = availablePeriods.find((item) => item.key === value)

                  if (period) {
                    form.setValue('starts_on', period.starts_on, {
                      shouldDirty: true,
                      shouldValidate: true,
                    })
                    form.setValue('ends_on', period.ends_on, {
                      shouldDirty: true,
                      shouldValidate: true,
                    })
                  }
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
              <Label htmlFor={`${fieldId}-starts`}>{t('orders.label.from')}</Label>
              <DateField
                id={`${fieldId}-starts`}
                aria-label={t('orders.label.from')}
                value={startsOn}
                disabled={createMutation.isPending}
                onChange={(value) => {
                  form.setValue('starts_on', value, {
                    shouldDirty: true,
                    shouldValidate: true,
                  })
                }}
              />
              <FieldError message={form.formState.errors.starts_on?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor={`${fieldId}-ends`}>{t('orders.label.to')}</Label>
              <DateField
                id={`${fieldId}-ends`}
                aria-label={t('orders.label.to')}
                value={endsOn}
                min={startsOn || undefined}
                disabled={createMutation.isPending}
                onChange={(value) => {
                  form.setValue('ends_on', value, {
                    shouldDirty: true,
                    shouldValidate: true,
                  })
                }}
              />
              <FieldError message={form.formState.errors.ends_on?.message} />
            </div>

            <div className="space-y-2">
              <RemoteSelect
                id={`${fieldId}-institution`}
                label={t('orders.label.institution')}
                value={institutionId}
                placeholder={t('orders.validation.chooseInstitution')}
                queryKey="institutions"
                load={loadInstitutionOptions}
                disabled={createMutation.isPending}
                onChange={(value) => {
                  form.setValue('institution_id', value, { shouldDirty: true })
                }}
              />
              <FieldError message={form.formState.errors.institution_id?.message} />
            </div>

            <div className="space-y-2">
              <RemoteSelect
                id={`${fieldId}-tutor`}
                label={t('orders.label.tutor')}
                value={tutorId}
                placeholder={t('orders.validation.chooseTutor')}
                queryKey="teachers"
                load={loadTeacherOptions}
                disabled={createMutation.isPending}
                onChange={(value) => {
                  form.setValue('tutor_id', value, { shouldDirty: true })
                }}
              />
              <FieldError message={form.formState.errors.tutor_id?.message} />
            </div>
          </div>

          <div className="space-y-2">
            <p className="text-sm font-medium">{t('orders.label.student')}</p>
            <StudentPicker
              multiple={false}
              selectedIds={studentId ? [Number(studentId)] : []}
              onChange={(ids) => {
                form.setValue('student_id', ids[0] ? String(ids[0]) : '', {
                  shouldDirty: true,
                  shouldValidate: true,
                })
              }}
              disabled={createMutation.isPending}
            />
            <FieldError message={form.formState.errors.student_id?.message} />
          </div>

          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              disabled={createMutation.isPending}
              onClick={() => handleOpenChange(false)}
            >
              {t('common.cancel')}
            </Button>
            <Button type="submit" disabled={createMutation.isPending}>
              {createMutation.isPending ? <Spinner /> : null}
              {t('orders.assignment.createSingle')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
