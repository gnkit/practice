import { useState } from 'react'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { toApiError } from '@/lib/api-error'
import { PageHeader } from '@/shared/ui/PageHeader'
import {
  actionLabels,
  importTypeLabels,
  type ImportBatch,
  type ImportRowAction,
  type ImportType,
} from '../api/importsApi'
import { useCommitImport, usePreviewImport } from '../model/useImports'

function actionClass(action: ImportRowAction): string {
  switch (action) {
    case 'create':
      return 'text-emerald-700 dark:text-emerald-300'
    case 'update':
      return 'text-sky-700 dark:text-sky-300'
    default:
      return 'text-destructive'
  }
}

export function ImportsPage() {
  const [type, setType] = useState<ImportType>('students')
  const [file, setFile] = useState<File | null>(null)
  const [batch, setBatch] = useState<ImportBatch | null>(null)
  const [error, setError] = useState<string | null>(null)

  const preview = usePreviewImport()
  const commit = useCommitImport()

  const handlePreview = async () => {
    if (!file) {
      setError('Выберите файл.')
      return
    }

    setError(null)

    try {
      const result = await preview.mutateAsync({ type, file })
      setBatch(result)
      toast.success('Файл проверен. Проверьте отчёт перед применением.')
    } catch (previewError) {
      setBatch(null)
      setError(toApiError(previewError).message)
    }
  }

  const handleCommit = async () => {
    if (!batch) {
      return
    }

    setError(null)

    try {
      const result = await commit.mutateAsync(batch.id)
      setBatch(result)
      toast.success('Импорт применён.')
    } catch (commitError) {
      setError(toApiError(commitError).message)
    }
  }

  const rows = batch?.rows ?? []
  const counts = batch?.counts

  return (
    <div className="space-y-6">
      <PageHeader
        title="Импорт"
        description="Студенты и преподаватели из Excel. Сначала проверка, потом применение."
      />

      <Card>
        <CardHeader>
          <CardTitle>Загрузка файла</CardTitle>
          <CardDescription>
            Колонки ищутся по заголовкам: ИИН, Фамилия, Имя, Отчество, Телефон, Группа,
            Кафедра, Факультет, Должность.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="flex flex-wrap items-end gap-3">
            <div className="w-full max-w-48 space-y-2">
              <Label htmlFor="import-type">Тип</Label>
              <Select
                id="import-type"
                value={type}
                onChange={(event) => {
                  setType(event.target.value as ImportType)
                  setBatch(null)
                }}
              >
                {Object.entries(importTypeLabels).map(([value, label]) => (
                  <option key={value} value={value}>
                    {label}
                  </option>
                ))}
              </Select>
            </div>

            <div className="w-full max-w-sm space-y-2">
              <Label htmlFor="import-file">Файл</Label>
              <Input
                id="import-file"
                type="file"
                accept=".xls,.xlsx,.csv"
                onChange={(event) => {
                  setFile(event.target.files?.[0] ?? null)
                  setBatch(null)
                }}
              />
            </div>

            <Button disabled={preview.isPending || !file} onClick={() => void handlePreview()}>
              {preview.isPending ? <Spinner /> : null}
              Проверить файл
            </Button>
          </div>
        </CardContent>
      </Card>

      {batch && counts ? (
        <Card>
          <CardHeader>
            <CardTitle>
              {batch.file_name} · {batch.status === 'committed' ? 'применён' : 'предпросмотр'}
            </CardTitle>
            <CardDescription>
              Создать: {counts.created} · Обновить: {counts.updated} · Ошибки: {counts.errors}
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="max-h-96 overflow-auto rounded-lg border">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Строка</TableHead>
                    <TableHead>ФИО</TableHead>
                    <TableHead>ИИН</TableHead>
                    <TableHead>Действие</TableHead>
                    <TableHead>Ошибки</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {rows.map((row) => (
                    <TableRow key={`${row.line}-${row.iin}`}>
                      <TableCell>{row.line}</TableCell>
                      <TableCell>{row.full_name || '—'}</TableCell>
                      <TableCell className="font-mono text-xs">{row.iin || '—'}</TableCell>
                      <TableCell className={actionClass(row.action)}>
                        {actionLabels[row.action]}
                      </TableCell>
                      <TableCell className="text-xs text-muted-foreground">
                        {row.errors.length > 0 ? row.errors.join(' ') : '—'}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>

            <div className="flex flex-wrap items-center gap-3">
              <Button
                disabled={commit.isPending || batch.status === 'committed'}
                onClick={() => void handleCommit()}
              >
                {commit.isPending ? <Spinner /> : null}
                {batch.status === 'committed' ? 'Импорт применён' : 'Применить импорт'}
              </Button>
              <p className="text-xs text-muted-foreground">
                Строки с ошибками пропускаются. Существующие пользователи обновляются по ИИН;
                роль и пароль не меняются.
              </p>
            </div>
          </CardContent>
        </Card>
      ) : null}
    </div>
  )
}
