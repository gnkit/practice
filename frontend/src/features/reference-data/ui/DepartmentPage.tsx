import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { Department, Faculty } from '../api/referenceApi'
import { canManageReference } from '../model/roles'
import { departmentSchema } from '../model/schemas'
import { useReferenceList } from '../model/useReference'
import { ReferencePage } from './ReferencePage'

const columns: DataColumn<Department>[] = [
  { key: 'name_ru', header: 'Название (ru)', render: (row) => row.name_ru },
  { key: 'faculty', header: 'Факультет', render: (row) => row.faculty?.name ?? '—' },
  { key: 'name_en', header: 'Название (en)', render: (row) => row.name_en ?? '—' },
]

export function DepartmentPage() {
  const { user } = useUser()
  const canWrite = canManageReference(user?.permissions ?? [])

  const { rows: faculties } = useReferenceList<Faculty>('faculties', { perPage: 100 })
  const facultyOptions = faculties.map((faculty) => ({
    value: String(faculty.id),
    label: faculty.name,
  }))

  return (
    <ReferencePage<Department>
      resource="departments"
      title="Кафедры"
      description="Кафедры внутри факультетов."
      entityLabel="Кафедра"
      createLabel="Добавить кафедру"
      columns={columns}
      fields={[
        {
          name: 'faculty_id',
          label: 'Факультет',
          type: 'select',
          options: facultyOptions,
          required: true,
        },
        { name: 'name_ru', label: 'Название (ru)', required: true },
        { name: 'name_kz', label: 'Название (kz)' },
        { name: 'name_en', label: 'Название (en)' },
      ]}
      schema={departmentSchema}
      emptyValues={{ faculty_id: '', name_ru: '', name_kz: '', name_en: '' }}
      toValues={(row) => ({
        faculty_id: String(row.faculty_id),
        name_ru: row.name_ru,
        name_kz: row.name_kz ?? '',
        name_en: row.name_en ?? '',
      })}
      canWrite={canWrite}
      parentFilter={{ key: 'faculty_id', label: 'Факультет', options: facultyOptions }}
      emptyDescription="Сначала создайте факультет, затем добавьте кафедру."
    />
  )
}
