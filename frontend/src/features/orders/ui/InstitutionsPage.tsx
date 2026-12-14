import { useTranslation } from 'react-i18next'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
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
    {
      key: 'contract_starts_on',
      header: t('orders.institution.contractStartsOn'),
      render: (row) => (row.contract_starts_on ? formatIsoDate(row.contract_starts_on) : '—'),
    },
    {
      key: 'contract_ends_on',
      header: t('orders.institution.contractEndsOn'),
      render: (row) => (row.contract_ends_on ? formatIsoDate(row.contract_ends_on) : '—'),
    },
    {
      key: 'quota',
      header: t('orders.institution.quota'),
      render: (row) => (row.quota === null ? '—' : String(row.quota)),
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
        { name: 'contract_number', label: t('orders.institution.contractNumber') },
        {
          name: 'contract_starts_on',
          label: t('orders.institution.contractStartsOn'),
          type: 'date',
        },
        { name: 'contract_ends_on', label: t('orders.institution.contractEndsOn'), type: 'date' },
        { name: 'quota', label: t('orders.institution.quota'), type: 'number' },
      ]}
      schema={institutionSchema}
      emptyValues={{
        name: '',
        bin: '',
        region: '',
        address: '',
        contract_number: '',
        contract_starts_on: '',
        contract_ends_on: '',
        quota: '',
      }}
      toValues={(row) => ({
        name: row.name,
        bin: row.bin ?? '',
        region: row.region ?? '',
        address: row.address ?? '',
        contract_number: row.contract_number ?? '',
        contract_starts_on: row.contract_starts_on ?? '',
        contract_ends_on: row.contract_ends_on ?? '',
        quota: row.quota === null ? '' : String(row.quota),
      })}
      canWrite={can(user?.permissions ?? [], PERMISSIONS.ordersManage)}
      canDelete={(row) => row.can_delete}
      emptyDescription={t('orders.institution.emptyDescription')}
    />
  )
}
