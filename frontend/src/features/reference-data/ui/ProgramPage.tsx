import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { Department, Program } from '../api/referenceApi'
import { canManageReference } from '../model/roles'
import { programSchema, programsLevels } from '../model/schemas'
import { useReferenceList } from '../model/useReference'
import { ReferencePage } from './ReferencePage'

const columns: DataColumn<Program>[] = [
  { key: 'code', header: 'Код', render: (row) => row.code },
  { key: 'name_ru', header: 'Название (ru)', render: (row) => row.name_ru },
  { key: 'department', header: 'Кафедра', render: (row) => row.department?.name ?? '—' },
  {
    key: 'level',
    header: 'Уровень',
    render: (row) =>
      programsLevels.find((level) => level.value === row.level)?.label ?? '—',
  },
]

export function ProgramPage() {
  const { user } = useUser()
  const canWrite = canManageReference(user?.permissions ?? [])

  const { rows: departments } = useReferenceList<Department>('departments', { perPage: 100 })
  const departmentOptions = departments.map((department) => ({
    value: String(department.id),
    label: department.name,
  }))

  return (
    <ReferencePage<Program>
      resource="programs"
      title="Программы"
      description="Образовательные программы кафедр."
      entityLabel="Программа"
      createLabel="Добавить программу"
      columns={columns}
      fields={[
        {
          name: 'department_id',
          label: 'Кафедра',
          type: 'select',
          options: departmentOptions,
          required: true,
        },
        { name: 'code', label: 'Код программы', required: true, placeholder: '6B01501' },
        { name: 'name_ru', label: 'Название (ru)', required: true },
        { name: 'name_kz', label: 'Название (kz)' },
        { name: 'name_en', label: 'Название (en)' },
        { name: 'level', label: 'Уровень', type: 'select', options: programsLevels, required: true },
      ]}
      schema={programSchema}
      emptyValues={{
        department_id: '',
        code: '',
        name_ru: '',
        name_kz: '',
        name_en: '',
        level: 'bachelor',
      }}
      toValues={(row) => ({
        department_id: String(row.department_id),
        code: row.code,
        name_ru: row.name_ru,
        name_kz: row.name_kz ?? '',
        name_en: row.name_en ?? '',
        level: row.level ?? 'bachelor',
      })}
      canWrite={canWrite}
      parentFilter={{ key: 'department_id', label: 'Кафедра', options: departmentOptions }}
      emptyDescription="Сначала создайте кафедру, затем добавьте программу."
    />
  )
}
