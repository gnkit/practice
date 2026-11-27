import { useTranslation } from 'react-i18next'
import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { Faculty } from '../api/referenceApi'
import { canManageReference } from '../model/roles'
import { facultySchema } from '../model/schemas'
import { ReferencePage } from './ReferencePage'

export function FacultyPage() {
  const { user } = useUser()
  const { t } = useTranslation()

  const columns: DataColumn<Faculty>[] = [
    { key: 'name_ru', header: t('reference.name.ru'), render: (row) => row.name_ru },
    { key: 'name_kk', header: t('reference.name.kk'), render: (row) => row.name_kk ?? '—' },
    { key: 'name_en', header: t('reference.name.en'), render: (row) => row.name_en ?? '—' },
  ]

  return (
    <ReferencePage<Faculty>
      resource="faculties"
      title={t('reference.faculty.title')}
      description={t('reference.faculty.description')}
      entityLabel={t('reference.faculty.entity')}
      createLabel={t('reference.faculty.create')}
      columns={columns}
      fields={[
        { name: 'name_ru', label: t('reference.name.ru'), required: true },
        { name: 'name_kk', label: t('reference.name.kk') },
        { name: 'name_en', label: t('reference.name.en') },
      ]}
      schema={facultySchema}
      emptyValues={{ name_ru: '', name_kk: '', name_en: '' }}
      toValues={(row) => ({
        name_ru: row.name_ru,
        name_kk: row.name_kk ?? '',
        name_en: row.name_en ?? '',
      })}
      canWrite={canManageReference(user?.permissions ?? [])}
      emptyDescription={t('reference.faculty.emptyDescription')}
    />
  )
}
