import { useTranslation } from 'react-i18next'
import { useUser } from '@/features/auth/model/useUser'
import { formatIsoDate } from '@/lib/dates'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { AcademicYear } from '../api/referenceApi'
import { canManageReference } from '../model/roles'
import { academicYearSchema } from '../model/schemas'
import { ReferencePage } from './ReferencePage'

export function AcademicYearPage() {
  const { user } = useUser()
  const { t } = useTranslation()

  const columns: DataColumn<AcademicYear>[] = [
    { key: 'year', header: t('reference.field.year'), render: (row) => row.year },
    {
      key: 'starts_on',
      header: t('reference.field.startsOn'),
      render: (row) => (row.starts_on ? formatIsoDate(row.starts_on) : '—'),
    },
    {
      key: 'ends_on',
      header: t('reference.field.endsOn'),
      render: (row) => (row.ends_on ? formatIsoDate(row.ends_on) : '—'),
    },
  ]

  return (
    <ReferencePage<AcademicYear>
      resource="academic-years"
      title={t('reference.academicYear.title')}
      description={t('reference.academicYear.description')}
      entityLabel={t('reference.academicYear.entity')}
      createLabel={t('reference.academicYear.create')}
      columns={columns}
      fields={[
        {
          name: 'year',
          label: t('reference.field.year'),
          required: true,
          placeholder: '2026-2027',
        },
        { name: 'starts_on', label: t('reference.field.startsOn'), type: 'date', required: true },
        { name: 'ends_on', label: t('reference.field.endsOn'), type: 'date', required: true },
      ]}
      schema={academicYearSchema}
      emptyValues={{ year: '', starts_on: '', ends_on: '' }}
      toValues={(row) => ({
        year: row.year,
        starts_on: row.starts_on,
        ends_on: row.ends_on,
      })}
      canWrite={canManageReference(user?.permissions ?? [])}
      emptyDescription={t('reference.academicYear.emptyDescription')}
    />
  )
}
