import { useId, useState } from 'react'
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
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import type { AssignmentItem } from '../api/ordersApi'
import { formatIsoDate } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import { RemoteSelect } from '@/shared/ui/RemoteSelect'
import {
  loadInstitutionOptions,
  loadOrderOptions,
  loadTeacherOptions,
} from '../model/remoteOptions'
import { useCreateResource, useOrderDetails } from '../model/useOrders'
import { StudentPicker } from './StudentPicker'

interface CreateAssignmentDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
}

export function CreateAssignmentDialog({
  open,
  onOpenChange,
}: CreateAssignmentDialogProps) {
  const { t } = useTranslation()
  const fieldId = useId()
  const [orderId, setOrderId] = useState('')
  const [periodId, setPeriodId] = useState('')
  const [startsOn, setStartsOn] = useState('')
  const [endsOn, setEndsOn] = useState('')
  const [institutionId, setInstitutionId] = useState('')
  const [tutorId, setTutorId] = useState('')
  const [studentIds, setStudentIds] = useState<number[]>([])
  const [error, setError] = useState<string | null>(null)

  const createMutation = useCreateResource<AssignmentItem>('assignments')
  const { order: selectedOrder } = useOrderDetails(Number(orderId))
  const availablePeriods = selectedOrder?.periods ?? []

  const validate = (): string | null => {
    if (!orderId) return t('orders.validation.chooseOrder')
    if (!startsOn || !endsOn) return t('orders.validation.choosePeriod')
    if (endsOn < startsOn) return t('orders.validation.endBeforeStart')
    if (!institutionId) return t('orders.validation.chooseInstitution')
    if (!tutorId) return t('orders.validation.chooseTutor')
    if (studentIds.length === 0) return t('orders.validation.chooseStudent')

    return null
  }

  const submit = async () => {
    const invalid = validate()

    if (invalid) {
      setError(invalid)
      return
    }

    setError(null)

    try {
      await createMutation.mutateAsync({
        order_id: Number(orderId),
        institution_id: Number(institutionId),
        tutor_id: Number(tutorId),
        student_id: studentIds[0],
        starts_on: startsOn,
        ends_on: endsOn,
      })
      toast.success(t('orders.assignment.createdToast'))
      onOpenChange(false)
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{t('orders.assignment.single')}</DialogTitle>
          <DialogDescription>{t('orders.assignment.singleDescription')}</DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="grid gap-4 sm:grid-cols-2">
            <RemoteSelect
              id={`${fieldId}-order`}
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
              }}
            />

            <div className="space-y-2">
              <Label htmlFor={`${fieldId}-period`}>{t('orders.label.periodFromOrder')}</Label>
              <Select
                id={`${fieldId}-period`}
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
              <Label htmlFor={`${fieldId}-starts`}>{t('orders.label.from')}</Label>
              <DateField
                id={`${fieldId}-starts`}
                aria-label={t('orders.label.from')}
                value={startsOn}
                onChange={setStartsOn}
              />
            </div>

            <div className="space-y-2">
              <Label htmlFor={`${fieldId}-ends`}>{t('orders.label.to')}</Label>
              <DateField
                id={`${fieldId}-ends`}
                aria-label={t('orders.label.to')}
                value={endsOn}
                min={startsOn || undefined}
                onChange={setEndsOn}
              />
            </div>

            <RemoteSelect
              id={`${fieldId}-institution`}
              label={t('orders.label.institution')}
              value={institutionId}
              placeholder={t('orders.validation.chooseInstitution')}
              queryKey="institutions"
              load={loadInstitutionOptions}
              onChange={setInstitutionId}
            />

            <RemoteSelect
              id={`${fieldId}-tutor`}
              label={t('orders.label.tutor')}
              value={tutorId}
              placeholder={t('orders.validation.chooseTutor')}
              queryKey="teachers"
              load={loadTeacherOptions}
              onChange={setTutorId}
            />
          </div>

          <div className="space-y-2">
            <p className="text-sm font-medium">{t('orders.label.student')}</p>
            <StudentPicker
              multiple={false}
              selectedIds={studentIds}
              onChange={setStudentIds}
              disabled={createMutation.isPending}
            />
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              {t('common.cancel')}
            </Button>
            <Button
              type="button"
              disabled={createMutation.isPending}
              onClick={() => void submit()}
            >
              {createMutation.isPending ? <Spinner /> : null}
              {t('orders.assignment.createSingle')}
            </Button>
          </DialogFooter>
        </div>
      </DialogContent>
    </Dialog>
  )
}
