import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { Group, Program } from '../api/referenceApi'
import { canManageReference } from '../model/roles'
import { courseOptions, groupLanguages, groupSchema } from '../model/schemas'
import { useReferenceList } from '../model/useReference'
import { ReferencePage } from './ReferencePage'

const columns: DataColumn<Group>[] = [
  { key: 'code', header: 'Код', render: (row) => row.code },
  { key: 'name_ru', header: 'Название (ru)', render: (row) => row.name_ru },
  { key: 'program', header: 'Программа', render: (row) => row.program?.name ?? '—' },
  { key: 'course', header: 'Курс', render: (row) => row.course },
  {
    key: 'language',
    header: 'Язык',
    render: (row) => groupLanguages.find((item) => item.value === row.language)?.label ?? row.language,
  },
]

export function GroupPage() {
  const { user } = useUser()
  const canWrite = canManageReference(user?.permissions ?? [])

  const { rows: programs } = useReferenceList<Program>('programs', { perPage: 100 })
  const programOptions = programs.map((program) => ({
    value: String(program.id),
    label: `${program.code} · ${program.name}`,
  }))

  return (
    <ReferencePage<Group>
      resource="groups"
      title="Группы"
      description="Учебные группы программ."
      entityLabel="Группа"
      createLabel="Добавить группу"
      columns={columns}
      fields={[
        {
          name: 'program_id',
          label: 'Программа',
          type: 'select',
          options: programOptions,
          required: true,
        },
        { name: 'code', label: 'Код группы', required: true, placeholder: 'ПИ-21-1' },
        { name: 'name_ru', label: 'Название (ru)', required: true },
        { name: 'name_kz', label: 'Название (kz)' },
        { name: 'name_en', label: 'Название (en)' },
        { name: 'course', label: 'Курс', type: 'select', options: courseOptions, required: true },
        {
          name: 'language',
          label: 'Язык обучения',
          type: 'select',
          options: groupLanguages,
          required: true,
        },
      ]}
      schema={groupSchema}
      emptyValues={{
        program_id: '',
        code: '',
        name_ru: '',
        name_kz: '',
        name_en: '',
        course: '1',
        language: 'ru',
      }}
      toValues={(row) => ({
        program_id: String(row.program_id),
        code: row.code,
        name_ru: row.name_ru,
        name_kz: row.name_kz ?? '',
        name_en: row.name_en ?? '',
        course: String(row.course),
        language: row.language,
      })}
      canWrite={canWrite}
      parentFilter={{ key: 'program_id', label: 'Программа', options: programOptions }}
      emptyDescription="Сначала создайте программу, затем добавьте группу."
    />
  )
}
