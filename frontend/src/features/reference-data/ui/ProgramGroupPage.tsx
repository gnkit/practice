import { useTranslation } from 'react-i18next'
import type { ProgramGroup } from '../api/referenceApi'
import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import { canManageReference } from '../model/roles'
import { programGroupSchema } from '../model/schemas'
import { ReferencePage } from './ReferencePage'

export function ProgramGroupPage() {
  const { user } = useUser()
  const { t } = useTranslation()
  const canWrite = canManageReference(user?.permissions ?? [])

  const columns: DataColumn<ProgramGroup>[] = [
    { key: 'code', header: t('reference.field.code'), render: (row) => row.code },
    { key: 'name_ru', header: t('reference.name.ru'), render: (row) => row.name_ru },
    {
      key: 'department',
      header: t('reference.field.department'),
      render: (row) => row.department?.name ?? '—',
    },
  ]

  return (
    <ReferencePage<ProgramGroup>
      resource="program-groups"
      title={t('reference.programGroup.title')}
      description={t('reference.programGroup.description')}
      entityLabel={t('reference.programGroup.entity')}
      createLabel={t('reference.programGroup.create')}
      columns={columns}
      fields={[
        {
          name: 'department_id',
          label: t('reference.field.department'),
          type: 'remote',
          resource: 'departments',
        },
        {
          name: 'code',
          label: t('reference.field.programGroupCode'),
          required: true,
          placeholder: 'B031',
        },
        { name: 'name_ru', label: t('reference.name.ru'), required: true },
        { name: 'name_kk', label: t('reference.name.kk') },
        { name: 'name_en', label: t('reference.name.en') },
      ]}
      schema={programGroupSchema}
      emptyValues={{
        department_id: '',
        code: '',
        name_ru: '',
        name_kk: '',
        name_en: '',
      }}
      toValues={(row) => ({
        department_id: row.department_id ? String(row.department_id) : '',
        code: row.code,
        name_ru: row.name_ru,
        name_kk: row.name_kk ?? '',
        name_en: row.name_en ?? '',
      })}
      canWrite={canWrite}
      parentFilter={{
        key: 'department_id',
        label: t('reference.field.department'),
        options: [],
        resource: 'departments',
      }}
      emptyDescription={t('reference.programGroup.emptyDescription')}
    />
  )
}
