import { useTranslation } from 'react-i18next'
import { useUser } from '@/features/auth/model/useUser'
import type { DataColumn } from '@/shared/ui/DataTable'
import type { Group, Program } from '../api/referenceApi'
import { canManageReference } from '../model/roles'
import { courseOptions, groupLanguages, groupSchema } from '../model/schemas'
import { useReferenceList } from '../model/useReference'
import { ReferencePage } from './ReferencePage'

export function GroupPage() {
  const { user } = useUser()
  const { t } = useTranslation()
  const canWrite = canManageReference(user?.permissions ?? [])
  const languages = groupLanguages()

  const { rows: programs } = useReferenceList<Program>('programs', { perPage: 100 })
  const programOptions = programs.map((program) => ({
    value: String(program.id),
    label: `${program.code} · ${program.name}`,
  }))

  const columns: DataColumn<Group>[] = [
    { key: 'code', header: t('reference.field.code'), render: (row) => row.code },
    { key: 'name_ru', header: t('reference.name.ru'), render: (row) => row.name_ru },
    {
      key: 'program',
      header: t('reference.field.program'),
      render: (row) => row.program?.name ?? '—',
    },
    { key: 'course', header: t('reference.field.course'), render: (row) => row.course },
    {
      key: 'language',
      header: t('reference.field.language'),
      render: (row) => languages.find((item) => item.value === row.language)?.label ?? row.language,
    },
  ]

  return (
    <ReferencePage<Group>
      resource="groups"
      title={t('reference.group.title')}
      description={t('reference.group.description')}
      entityLabel={t('reference.group.entity')}
      createLabel={t('reference.group.create')}
      columns={columns}
      fields={[
        {
          name: 'program_id',
          label: t('reference.field.program'),
          type: 'select',
          options: programOptions,
          required: true,
        },
        {
          name: 'code',
          label: t('reference.field.groupCode'),
          required: true,
          placeholder: t('reference.field.groupCodePlaceholder'),
        },
        { name: 'name_ru', label: t('reference.name.ru'), required: true },
        { name: 'name_kk', label: t('reference.name.kk') },
        { name: 'name_en', label: t('reference.name.en') },
        {
          name: 'course',
          label: t('reference.field.course'),
          type: 'select',
          options: courseOptions(),
          required: true,
        },
        {
          name: 'language',
          label: t('reference.field.instructionLanguage'),
          type: 'select',
          options: languages,
          required: true,
        },
      ]}
      schema={groupSchema}
      emptyValues={{
        program_id: '',
        code: '',
        name_ru: '',
        name_kk: '',
        name_en: '',
        course: '1',
        language: 'ru',
      }}
      toValues={(row) => ({
        program_id: String(row.program_id),
        code: row.code,
        name_ru: row.name_ru,
        name_kk: row.name_kk ?? '',
        name_en: row.name_en ?? '',
        course: String(row.course),
        language: row.language,
      })}
      canWrite={canWrite}
      parentFilter={{
        key: 'program_id',
        label: t('reference.field.program'),
        options: programOptions,
      }}
      emptyDescription={t('reference.group.emptyDescription')}
    />
  )
}
