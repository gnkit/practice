import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { Faculty } from '../api/referenceApi'
import { canManageReference } from '../model/roles'
import { facultySchema } from '../model/schemas'
import { ReferencePage } from './ReferencePage'

const columns: DataColumn<Faculty>[] = [
  { key: 'name_ru', header: 'Название (ru)', render: (row) => row.name_ru },
  { key: 'name_kz', header: 'Название (kz)', render: (row) => row.name_kz ?? '—' },
  { key: 'name_en', header: 'Название (en)', render: (row) => row.name_en ?? '—' },
]

export function FacultyPage() {
  const { user } = useUser()

  return (
    <ReferencePage<Faculty>
      resource="faculties"
      title="Факультеты"
      description="Верхний уровень структуры вуза."
      entityLabel="Факультет"
      createLabel="Добавить факультет"
      columns={columns}
      fields={[
        { name: 'name_ru', label: 'Название (ru)', required: true },
        { name: 'name_kz', label: 'Название (kz)' },
        { name: 'name_en', label: 'Название (en)' },
      ]}
      schema={facultySchema}
      emptyValues={{ name_ru: '', name_kz: '', name_en: '' }}
      toValues={(row) => ({
        name_ru: row.name_ru,
        name_kz: row.name_kz ?? '',
        name_en: row.name_en ?? '',
      })}
      canWrite={canManageReference(user?.permissions ?? [])}
      emptyDescription="Создайте первый факультет, чтобы добавить кафедры."
    />
  )
}
