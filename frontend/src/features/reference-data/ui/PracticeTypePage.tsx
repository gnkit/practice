import { useTranslation } from 'react-i18next'
import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { PracticeType } from '../api/referenceApi'
import { canManageReference } from '../model/roles'
import { practiceTypeSchema } from '../model/schemas'
import { ReferencePage } from './ReferencePage'

export function PracticeTypePage() {
  const { user } = useUser()
  const { t } = useTranslation()

  const columns: DataColumn<PracticeType>[] = [
    { key: 'code', header: t('reference.field.code'), render: (row) => row.code },
    { key: 'name_ru', header: t('reference.name.ru'), render: (row) => row.name_ru },
    { key: 'name_kk', header: t('reference.name.kk'), render: (row) => row.name_kk ?? '—' },
  ]

  return (
    <ReferencePage<PracticeType>
      resource="practice-types"
      title={t('reference.practiceType.title')}
      description={t('reference.practiceType.description')}
      entityLabel={t('reference.practiceType.entity')}
      createLabel={t('reference.practiceType.create')}
      columns={columns}
      fields={[
        { name: 'code', label: t('reference.field.code'), required: true },
        { name: 'name_ru', label: t('reference.name.ru'), required: true },
        { name: 'name_kk', label: t('reference.name.kk') },
        { name: 'name_en', label: t('reference.name.en') },
      ]}
      schema={practiceTypeSchema}
      emptyValues={{ code: '', name_ru: '', name_kk: '', name_en: '' }}
      toValues={(row) => ({
        code: row.code,
        name_ru: row.name_ru,
        name_kk: row.name_kk ?? '',
        name_en: row.name_en ?? '',
      })}
      canWrite={canManageReference(user?.permissions ?? [])}
      emptyDescription={t('reference.practiceType.emptyDescription')}
    />
  )
}
