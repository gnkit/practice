import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'
import type { PracticeTypeItem } from '../api/ordersApi'
import { practiceTypeSchema } from '../model/schemas'
import { ReferencePage } from '@/features/reference-data/ui/ReferencePage'

const columns: DataColumn<PracticeTypeItem>[] = [
  { key: 'code', header: 'Код', render: (row) => row.code },
  { key: 'name_ru', header: 'Название (ru)', render: (row) => row.name_ru },
  { key: 'name_en', header: 'Название (en)', render: (row) => row.name_en ?? '—' },
  {
    key: 'is_active',
    header: 'Активен',
    render: (row) => (row.is_active ? 'да' : 'нет'),
  },
]

export function PracticeTypesPage() {
  const { user } = useUser()

  return (
    <ReferencePage<PracticeTypeItem>
      resource="practice-types"
      title="Типы практик"
      description="Учебная, производственная и другие виды практик."
      entityLabel="Тип практики"
      createLabel="Добавить тип"
      columns={columns}
      fields={[
        { name: 'code', label: 'Код', required: true, placeholder: 'PROD' },
        { name: 'name_ru', label: 'Название (ru)', required: true },
        { name: 'name_kz', label: 'Название (kz)' },
        { name: 'name_en', label: 'Название (en)' },
      ]}
      schema={practiceTypeSchema}
      emptyValues={{ code: '', name_ru: '', name_kz: '', name_en: '' }}
      toValues={(row) => ({
        code: row.code,
        name_ru: row.name_ru,
        name_kz: row.name_kz ?? '',
        name_en: row.name_en ?? '',
      })}
      canWrite={can(user?.permissions ?? [], PERMISSIONS.ordersManage)}
      emptyDescription="Создайте тип практики, чтобы назначать её студентам."
    />
  )
}
