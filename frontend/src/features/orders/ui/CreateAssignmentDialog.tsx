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
import type { AssignmentItem, AssignmentOverlapWarning } from '../api/ordersApi'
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

function isOverlapWarning(value: unknown): value is AssignmentOverlapWarning {
  if (typeof value !== 'object' || value === null) {
    return false
  }

  const warning = value as Record<string, unknown>

  return (
    typeof warning.student_id === 'number' &&
    warning.status === 'warning' &&
    'student' in warning &&
    (warning.student === null || typeof warning.student === 'object')
  )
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
  const [warnings, setWarnings] = useState<AssignmentOverlapWarning[]>([])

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

  const submit = async (confirmOverlaps = false) => {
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
        ...(confirmOverlaps ? { confirm_overlaps: true } : {}),
      })
      setWarnings([])
      toast.success(t('orders.assignment.createdToast'))
      onOpenChange(false)
    } catch (failure) {
      const apiError = toApiError(failure)

      if (
        apiError.status === 409 &&
        apiError.code === 'overlaps_require_confirmation'
      ) {
        const bodyWarnings = apiError.body?.warnings

        if (Array.isArray(bodyWarnings)) {
          const parsed = bodyWarnings.filter(isOverlapWarning)

          if (parsed.length > 0 && parsed.length === bodyWarnings.length) {
            setWarnings(parsed)
            setError(null)

            return
          }
        }
      }

      setWarnings([])
      setError(apiError.message)
    }
  }

  const handleOpenChange = (next: boolean) => {
    if (createMutation.isPending && !next) {
      return
    }

    if (!next) {
      setWarnings([])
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
              disabled={createMutation.isPending}
              onChange={(value) => {
                setOrderId(value)
                setPeriodId('')
                setStartsOn('')
                setEndsOn('')
                setWarnings([])
              }}
            />

            <div className="space-y-2">
              <Label htmlFor={`${fieldId}-period`}>{t('orders.label.periodFromOrder')}</Label>
              <Select
                id={`${fieldId}-period`}
                value={periodId}
                disabled={createMutation.isPending || availablePeriods.length === 0}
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

                  setWarnings([])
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
                disabled={createMutation.isPending}
                onChange={(value) => {
                  setStartsOn(value)
                  setWarnings([])
                }}
              />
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
                  setEndsOn(value)
                  setWarnings([])
                }}
              />
            </div>

            <RemoteSelect
              id={`${fieldId}-institution`}
              label={t('orders.label.institution')}
              value={institutionId}
              placeholder={t('orders.validation.chooseInstitution')}
              queryKey="institutions"
              load={loadInstitutionOptions}
              disabled={createMutation.isPending}
              onChange={(value) => {
                setInstitutionId(value)
                setWarnings([])
              }}
            />

            <RemoteSelect
              id={`${fieldId}-tutor`}
              label={t('orders.label.tutor')}
              value={tutorId}
              placeholder={t('orders.validation.chooseTutor')}
              queryKey="teachers"
              load={loadTeacherOptions}
              disabled={createMutation.isPending}
              onChange={setTutorId}
            />
          </div>

          <div className="space-y-2">
            <p className="text-sm font-medium">{t('orders.label.student')}</p>
            <StudentPicker
              multiple={false}
              selectedIds={studentIds}
              onChange={(ids) => {
                setStudentIds(ids)
                setWarnings([])
              }}
              disabled={createMutation.isPending}
            />
          </div>

          {warnings.length > 0 ? (
            <Alert variant="warning">
              <p className="font-medium">{t('orders.assignment.overlapsTitle')}</p>
              <p className="text-sm">{t('orders.assignment.overlapsDescription')}</p>
              <ul className="list-disc space-y-1 pl-5 text-sm">
                {warnings.map((warning, index) => (
                  <li key={`${warning.student_id}-${index}`}>
                    {warning.student?.full_name ?? '—'} —{' '}
                    {warning.reason
                      ? t(`orders.assignment.skip.${warning.reason}`, {
                          defaultValue: warning.reason,
                        })
                      : t('orders.assignment.skip.overlap_other_institution')}
                  </li>
                ))}
              </ul>
            </Alert>
          ) : null}

          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              disabled={createMutation.isPending}
              onClick={() => handleOpenChange(false)}
            >
              {t('common.cancel')}
            </Button>
            {warnings.length > 0 ? (
              <Button
                type="button"
                disabled={createMutation.isPending}
                onClick={() => void submit(true)}
              >
                {createMutation.isPending ? <Spinner /> : null}
                {t('orders.assignment.createDespiteOverlaps')}
              </Button>
            ) : (
              <Button
                type="button"
                disabled={createMutation.isPending}
                onClick={() => void submit()}
              >
                {createMutation.isPending ? <Spinner /> : null}
                {t('orders.assignment.createSingle')}
              </Button>
            )}
          </DialogFooter>
        </div>
      </DialogContent>
    </Dialog>
  )
}
