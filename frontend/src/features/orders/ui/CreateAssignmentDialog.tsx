import { useId, useState } from 'react'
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
import { Input } from '@/components/ui/input'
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
    if (!orderId) return 'Выберите приказ.'
    if (!startsOn || !endsOn) return 'Укажите период практики.'
    if (endsOn < startsOn) return 'Дата окончания раньше даты начала.'
    if (!institutionId) return 'Выберите организацию.'
    if (!tutorId) return 'Выберите тьютора.'
    if (studentIds.length === 0) return 'Выберите студента.'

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
      toast.success('Назначение создано вместе с дневником.')
      onOpenChange(false)
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>Одно назначение</DialogTitle>
          <DialogDescription>
            Дневник и недели создаются сразу. Период можно взять из приказа или
            указать вручную.
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="grid gap-4 sm:grid-cols-2">
            <RemoteSelect
              id={`${fieldId}-order`}
              label="Приказ"
              value={orderId}
              placeholder="Выберите приказ"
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
              <Label htmlFor={`${fieldId}-period`}>Период из приказа</Label>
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
              <Label htmlFor={`${fieldId}-starts`}>С</Label>
              <Input
                id={`${fieldId}-starts`}
                type="date"
                value={startsOn}
                onChange={(event) => setStartsOn(event.target.value)}
              />
            </div>

            <div className="space-y-2">
              <Label htmlFor={`${fieldId}-ends`}>По</Label>
              <Input
                id={`${fieldId}-ends`}
                type="date"
                value={endsOn}
                onChange={(event) => setEndsOn(event.target.value)}
              />
            </div>

            <RemoteSelect
              id={`${fieldId}-institution`}
              label="Организация"
              value={institutionId}
              placeholder="Выберите организацию"
              queryKey="institutions"
              load={loadInstitutionOptions}
              onChange={setInstitutionId}
            />

            <RemoteSelect
              id={`${fieldId}-tutor`}
              label="Тьютор"
              value={tutorId}
              placeholder="Выберите тьютора"
              queryKey="teachers"
              load={loadTeacherOptions}
              onChange={setTutorId}
            />
          </div>

          <div className="space-y-2">
            <p className="text-sm font-medium">Студент</p>
            <StudentPicker
              multiple={false}
              selectedIds={studentIds}
              onChange={setStudentIds}
              disabled={createMutation.isPending}
            />
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Отмена
            </Button>
            <Button
              type="button"
              disabled={createMutation.isPending}
              onClick={() => void submit()}
            >
              {createMutation.isPending ? <Spinner /> : null}
              Создать назначение
            </Button>
          </DialogFooter>
        </div>
      </DialogContent>
    </Dialog>
  )
}
