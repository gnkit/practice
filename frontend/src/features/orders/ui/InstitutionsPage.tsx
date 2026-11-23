import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'
import { ReferencePage } from '@/features/reference-data/ui/ReferencePage'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { InstitutionItem } from '../api/ordersApi'
import { institutionSchema } from '../model/schemas'

const columns: DataColumn<InstitutionItem>[] = [
  { key: 'name', header: 'Организация', render: (row) => row.name },
  { key: 'bin', header: 'БИН', render: (row) => row.bin ?? '—' },
  { key: 'region', header: 'Регион', render: (row) => row.region ?? '—' },
  { key: 'address', header: 'Адрес', render: (row) => row.address ?? '—' },
]

export function InstitutionsPage() {
  const { user } = useUser()

  return (
    <ReferencePage<InstitutionItem>
      resource="institutions"
      title="Организации"
      description="Места практики: компании, учреждения, филиалы."
      entityLabel="Организация"
      createLabel="Добавить организацию"
      columns={columns}
      fields={[
        { name: 'name', label: 'Название', required: true },
        { name: 'bin', label: 'БИН', placeholder: '123456789012' },
        { name: 'region', label: 'Регион' },
        { name: 'address', label: 'Адрес' },
      ]}
      schema={institutionSchema}
      emptyValues={{ name: '', bin: '', region: '', address: '' }}
      toValues={(row) => ({
        name: row.name,
        bin: row.bin ?? '',
        region: row.region ?? '',
        address: row.address ?? '',
      })}
      canWrite={can(user?.permissions ?? [], PERMISSIONS.ordersManage)}
      emptyDescription="Добавьте организацию, чтобы указать место практики."
    />
  )
}
