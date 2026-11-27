import { useTranslation } from 'react-i18next'
import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { Department, Faculty } from '../api/referenceApi'
import { canManageReference } from '../model/roles'
import { departmentSchema } from '../model/schemas'
import { useReferenceList } from '../model/useReference'
import { ReferencePage } from './ReferencePage'

export function DepartmentPage() {
  const { user } = useUser()
  const { t } = useTranslation()
  const canWrite = canManageReference(user?.permissions ?? [])

  const { rows: faculties } = useReferenceList<Faculty>('faculties', { perPage: 100 })
  const facultyOptions = faculties.map((faculty) => ({
    value: String(faculty.id),
    label: faculty.name,
  }))

  const columns: DataColumn<Department>[] = [
    { key: 'name_ru', header: t('reference.name.ru'), render: (row) => row.name_ru },
    {
      key: 'faculty',
      header: t('reference.field.faculty'),
      render: (row) => row.faculty?.name ?? '—',
    },
    { key: 'name_en', header: t('reference.name.en'), render: (row) => row.name_en ?? '—' },
  ]

  return (
    <ReferencePage<Department>
      resource="departments"
      title={t('reference.department.title')}
      description={t('reference.department.description')}
      entityLabel={t('reference.department.entity')}
      createLabel={t('reference.department.create')}
      columns={columns}
      fields={[
        {
          name: 'faculty_id',
          label: t('reference.field.faculty'),
          type: 'select',
          options: facultyOptions,
          required: true,
        },
        { name: 'name_ru', label: t('reference.name.ru'), required: true },
        { name: 'name_kk', label: t('reference.name.kk') },
        { name: 'name_en', label: t('reference.name.en') },
      ]}
      schema={departmentSchema}
      emptyValues={{ faculty_id: '', name_ru: '', name_kk: '', name_en: '' }}
      toValues={(row) => ({
        faculty_id: String(row.faculty_id),
        name_ru: row.name_ru,
        name_kk: row.name_kk ?? '',
        name_en: row.name_en ?? '',
      })}
      canWrite={canWrite}
      parentFilter={{
        key: 'faculty_id',
        label: t('reference.field.faculty'),
        options: facultyOptions,
      }}
      emptyDescription={t('reference.department.emptyDescription')}
    />
  )
}
