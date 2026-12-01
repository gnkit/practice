import { useTranslation } from 'react-i18next'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'
import { ReferencePage } from '@/features/reference-data/ui/ReferencePage'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { InstitutionItem } from '../api/ordersApi'
import { institutionSchema } from '../model/schemas'

export function InstitutionsPage() {
  const { user } = useUser()
  const { t } = useTranslation()

  const columns: DataColumn<InstitutionItem>[] = [
    {
      key: 'name',
      header: t('orders.label.institution'),
      render: (row) => row.name,
    },
    { key: 'bin', header: t('orders.institution.bin'), render: (row) => row.bin ?? '—' },
    {
      key: 'region',
      header: t('orders.institution.region'),
      render: (row) => row.region ?? '—',
    },
    {
      key: 'address',
      header: t('orders.institution.address'),
      render: (row) => row.address ?? '—',
    },
  ]

  return (
    <ReferencePage<InstitutionItem>
      resource="institutions"
      title={t('nav.institutions')}
      description={t('orders.institution.description')}
      entityLabel={t('orders.institution.entity')}
      createLabel={t('orders.institution.create')}
      columns={columns}
      fields={[
        { name: 'name', label: t('orders.institution.name'), required: true },
        { name: 'bin', label: t('orders.institution.bin'), placeholder: '123456789012' },
        { name: 'region', label: t('orders.institution.region') },
        { name: 'address', label: t('orders.institution.address') },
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
      canDelete={(row) => row.can_delete}
      emptyDescription={t('orders.institution.emptyDescription')}
    />
  )
}
