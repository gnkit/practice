import { useTranslation } from 'react-i18next'
import type { Program } from '../api/referenceApi'
import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import { canManageReference } from '../model/roles'
import { programSchema, programsLevels } from '../model/schemas'
import { ReferencePage } from './ReferencePage'

export function ProgramPage() {
  const { user } = useUser()
  const { t } = useTranslation()
  const canWrite = canManageReference(user?.permissions ?? [])
  const levels = programsLevels()

  const columns: DataColumn<Program>[] = [
    { key: 'code', header: t('reference.field.code'), render: (row) => row.code },
    { key: 'name_ru', header: t('reference.name.ru'), render: (row) => row.name_ru },
    {
      key: 'department',
      header: t('reference.field.department'),
      render: (row) => row.department?.name ?? '—',
    },
    {
      key: 'program_group',
      header: t('reference.field.programGroup'),
      render: (row) =>
        row.program_group ? `${row.program_group.code} · ${row.program_group.name}` : '—',
    },
    {
      key: 'level',
      header: t('reference.field.level'),
      render: (row) => levels.find((level) => level.value === row.level)?.label ?? '—',
    },
  ]

  return (
    <ReferencePage<Program>
      resource="programs"
      title={t('reference.program.title')}
      description={t('reference.program.description')}
      entityLabel={t('reference.program.entity')}
      createLabel={t('reference.program.create')}
      columns={columns}
      fields={[
        {
          name: 'department_id',
          label: t('reference.field.department'),
          type: 'remote',
          resource: 'departments',
          required: true,
        },
        {
          name: 'program_group_id',
          label: t('reference.field.programGroup'),
          type: 'remote',
          resource: 'program-groups',
          dependsOn: ['department_id'],
          withCode: true,
        },
        {
          name: 'code',
          label: t('reference.field.programCode'),
          required: true,
          placeholder: '6B01501',
        },
        { name: 'name_ru', label: t('reference.name.ru'), required: true },
        { name: 'name_kk', label: t('reference.name.kk') },
        { name: 'name_en', label: t('reference.name.en') },
        {
          name: 'level',
          label: t('reference.field.level'),
          type: 'select',
          options: levels,
          required: true,
        },
      ]}
      schema={programSchema}
      emptyValues={{
        department_id: '',
        program_group_id: '',
        code: '',
        name_ru: '',
        name_kk: '',
        name_en: '',
        level: 'bachelor',
      }}
      toValues={(row) => ({
        department_id: String(row.department_id),
        program_group_id: row.program_group_id ? String(row.program_group_id) : '',
        code: row.code,
        name_ru: row.name_ru,
        name_kk: row.name_kk ?? '',
        name_en: row.name_en ?? '',
        level: row.level ?? 'bachelor',
      })}
      canWrite={canWrite}
      parentFilter={{
        key: 'department_id',
        label: t('reference.field.department'),
        options: [],
        resource: 'departments',
      }}
      emptyDescription={t('reference.program.emptyDescription')}
    />
  )
}
