import { useUser } from '@/features/auth/model/useUser'
import { ReferencePage } from '@/features/reference-data/ui/ReferencePage'
import type { DataColumn } from '@/shared/ui/DataTable'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'
import type { PracticeTypeItem } from '../api/ordersApi'
import { practiceTypeSchema } from '../model/schemas'

const columns: DataColumn<PracticeTypeItem>[] = [
  { key: 'name_ru', header: 'Название (ru)', render: (row) => row.name_ru },
  { key: 'name_kz', header: 'Название (kz)', render: (row) => row.name_kz ?? '—' },
  { key: 'name_en', header: 'Название (en)', render: (row) => row.name_en ?? '—' },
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
        { name: 'name_ru', label: 'Название (ru)', required: true },
        { name: 'name_kz', label: 'Название (kz)' },
        { name: 'name_en', label: 'Название (en)' },
      ]}
      schema={practiceTypeSchema}
      emptyValues={{ name_ru: '', name_kz: '', name_en: '' }}
      toValues={(row) => ({
        name_ru: row.name_ru,
        name_kz: row.name_kz ?? '',
        name_en: row.name_en ?? '',
      })}
      canWrite={can(user?.permissions ?? [], PERMISSIONS.ordersManage)}
      emptyDescription="Создайте тип практики, чтобы выбирать его в дневнике."
    />
  )
}
