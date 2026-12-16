import { useTranslation } from 'react-i18next'
import { DateField } from '@/components/ui/date-field'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { UserSelect } from '@/features/users/ui/UserSelect'
import { FiltersBar } from '@/shared/ui/FiltersBar'
import { ListSearchInput } from '@/shared/ui/ListSearchInput'
import { ENTITY_TYPE_SUGGESTIONS } from '../model/auditFormat'

export interface AuditFilterValues {
  action: string
  entityType: string
  entityId: string
  userId: string
  requestId: string
  dateFrom: string
  dateTo: string
}

export interface AuditFiltersProps {
  values: AuditFilterValues
  resetActive: boolean
  onActionChange: (value: string) => void
  onFilterChange: (
    key: 'entity_type' | 'entity_id' | 'user_id' | 'request_id' | 'date_from' | 'date_to',
    value: string,
  ) => void
  onReset: () => void
}

export function AuditFilters({
  values,
  resetActive,
  onActionChange,
  onFilterChange,
  onReset,
}: AuditFiltersProps) {
  const { t } = useTranslation()

  return (
    <FiltersBar
      onReset={onReset}
      resetActive={resetActive}
      columnsClassName="sm:grid-cols-2 lg:grid-cols-4"
    >
      <div className="space-y-2">
        <ListSearchInput
          id="audit-action"
          label={t('audit.filter.action')}
          value={values.action}
          placeholder={t('audit.filter.actionPlaceholder')}
          onChange={onActionChange}
        />
      </div>

      <div className="space-y-2">
        <Label htmlFor="audit-entity-type">{t('audit.filter.entityType')}</Label>
        <Input
          id="audit-entity-type"
          list="audit-entity-types"
          value={values.entityType}
          placeholder={t('audit.filter.entityTypePlaceholder')}
          onChange={(event) => onFilterChange('entity_type', event.target.value)}
        />
        <datalist id="audit-entity-types">
          {ENTITY_TYPE_SUGGESTIONS.map((value) => (
            <option key={value} value={value} />
          ))}
        </datalist>
      </div>

      <UserSelect
        id="audit-user"
        label={t('audit.filter.user')}
        value={values.userId}
        onChange={(value) => onFilterChange('user_id', value)}
        placeholder={t('audit.filter.userPlaceholder')}
        resolveSelectedLabel
      />

      <div className="space-y-2">
        <Label htmlFor="audit-entity-id">{t('audit.filter.entityId')}</Label>
        <Input
          id="audit-entity-id"
          type="number"
          min={1}
          value={values.entityId}
          onChange={(event) => onFilterChange('entity_id', event.target.value)}
        />
      </div>

      <div className="space-y-2">
        <Label htmlFor="audit-request-id">{t('audit.filter.requestId')}</Label>
        <Input
          id="audit-request-id"
          maxLength={64}
          value={values.requestId}
          onChange={(event) => onFilterChange('request_id', event.target.value)}
        />
      </div>

      <div className="space-y-2">
        <Label htmlFor="audit-date-from">{t('audit.filter.dateFrom')}</Label>
        <DateField
          id="audit-date-from"
          value={values.dateFrom}
          max={values.dateTo || undefined}
          aria-label={t('audit.filter.dateFrom')}
          onChange={(value) => onFilterChange('date_from', value)}
        />
      </div>

      <div className="space-y-2">
        <Label htmlFor="audit-date-to">{t('audit.filter.dateTo')}</Label>
        <DateField
          id="audit-date-to"
          value={values.dateTo}
          min={values.dateFrom || undefined}
          aria-label={t('audit.filter.dateTo')}
          onChange={(value) => onFilterChange('date_to', value)}
        />
      </div>
    </FiltersBar>
  )
}
