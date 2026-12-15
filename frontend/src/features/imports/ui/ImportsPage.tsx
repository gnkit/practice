import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { toApiError } from '@/lib/api-error'
import { IMPORT_FILE_RULES, validateFile } from '@/lib/file-validation'
import { PageHeader } from '@/shared/ui/PageHeader'
import {
  actionLabels,
  fetchImport,
  importTypeLabels,
  type ImportBatch,
  type ImportRowAction,
  type ImportStatus,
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
  const { t } = useTranslation()
  const [type, setType] = useState<ImportType>('students')
  const [file, setFile] = useState<File | null>(null)
  const [batch, setBatch] = useState<ImportBatch | null>(null)
  const [error, setError] = useState<string | null>(null)
  const fileInput = useRef<HTMLInputElement | null>(null)

  const preview = usePreviewImport()
  const commit = useCommitImport()

  const statusLabel = (status: ImportStatus): string => {
    switch (status) {
      case 'queued':
        return t('imports.status.queued')
      case 'processing':
        return t('imports.status.processing')
      case 'committed':
        return t('imports.status.committed')
      case 'failed':
        return t('imports.status.failed')
      default:
        return t('imports.status.preview')
    }
  }

  const poll = async (initial: ImportBatch) => {
    let current = initial
    const started = Date.now()

    while (
      (current.status === 'queued' || current.status === 'processing') &&
      Date.now() - started < 60_000
    ) {
      await new Promise((resolve) => setTimeout(resolve, 2_000))

      try {
        current = await fetchImport(current.id)
        setBatch(current)
      } catch (pollError) {
        setError(toApiError(pollError).message)

        return
      }
    }

    if (current.status === 'previewed') {
      toast.success(t('imports.previewToast'))
    } else if (current.status === 'committed') {
      toast.success(t('imports.committedToast'))
    } else if (current.status === 'failed') {
      setError(current.error ?? t('imports.failed'))
    }
  }

  const handlePreview = async () => {
    if (!file) {
      setError(t('imports.chooseFile'))
      return
    }

    const validation = validateFile(file, IMPORT_FILE_RULES)

    if (validation !== null) {
      setError(validation)
      return
    }

    setError(null)

    try {
      const result = await preview.mutateAsync({ type, file })
      setBatch(result)

      if (result.status === 'queued' || result.status === 'processing') {
        void poll(result)
      } else if (result.status === 'previewed') {
        toast.success(t('imports.previewToast'))
      } else if (result.status === 'failed') {
        setError(result.error ?? t('imports.failed'))
      }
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

      if (result.status === 'queued' || result.status === 'processing') {
        void poll(result)
      } else if (result.status === 'committed') {
        toast.success(t('imports.committedToast'))
      }
    } catch (commitError) {
      setError(toApiError(commitError).message)
    }
  }

  const rows = batch?.rows ?? []
  const counts = batch?.counts

  return (
    <div className="space-y-6">
      <PageHeader title={t('nav.imports')} description={t('imports.description')} />

      <Card>
        <CardHeader>
          <CardTitle>{t('imports.upload.title')}</CardTitle>
          <CardDescription>{t('imports.upload.columnsHint')}</CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="flex flex-wrap items-end gap-3">
            <div className="w-full max-w-48 space-y-2">
              <Label htmlFor="import-type">{t('imports.upload.type')}</Label>
              <Select
                id="import-type"
                value={type}
                onChange={(event) => {
                  setType(event.target.value as ImportType)
                  setBatch(null)
                }}
              >
                {Object.entries(importTypeLabels()).map(([value, label]) => (
                  <option key={value} value={value}>
                    {label}
                  </option>
                ))}
              </Select>
            </div>

            <div className="w-full max-w-sm space-y-2">
              <Label htmlFor="import-file">{t('imports.upload.file')}</Label>
              <input
                ref={fileInput}
                id="import-file"
                type="file"
                className="sr-only"
                accept=".xls,.xlsx,.csv"
                onChange={(event) => {
                  setFile(event.target.files?.[0] ?? null)
                  setBatch(null)
                }}
              />
              <div className="flex items-center gap-2">
                <Button type="button" variant="outline" onClick={() => fileInput.current?.click()}>
                  {t('imports.upload.chooseFile')}
                </Button>
                <span className="min-w-0 truncate text-sm text-muted-foreground">
                  {file ? file.name : t('imports.upload.noFileSelected')}
                </span>
              </div>
            </div>

            <Button disabled={preview.isPending || !file} onClick={() => void handlePreview()}>
              {preview.isPending ? <Spinner /> : null}
              {t('imports.upload.check')}
            </Button>
          </div>

          <p className="text-xs text-muted-foreground">{t('imports.upload.sizeHint')}</p>
        </CardContent>
      </Card>

      {batch ? (
        <Card>
          <CardHeader>
            <CardTitle>
              {batch.file_name} · {statusLabel(batch.status)}
            </CardTitle>
            <CardDescription>
              {counts
                ? t('imports.counts', {
                    created: counts.created,
                    updated: counts.updated,
                    errors: counts.errors,
                  })
                : t('imports.status.queuedHint')}
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            {batch.error ? <Alert variant="destructive">{batch.error}</Alert> : null}

            {rows.length > 0 ? (
              <div className="max-h-96 overflow-auto rounded-lg border" tabIndex={0}>
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>{t('imports.table.line')}</TableHead>
                      <TableHead>{t('imports.table.fullName')}</TableHead>
                      <TableHead>{t('imports.table.iin')}</TableHead>
                      <TableHead>{t('imports.table.action')}</TableHead>
                      <TableHead>{t('imports.table.errors')}</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {rows.map((row) => (
                      <TableRow key={`${row.line}-${row.iin}`}>
                        <TableCell>{row.line}</TableCell>
                        <TableCell>{row.full_name || '—'}</TableCell>
                        <TableCell className="font-mono text-xs">{row.iin || '—'}</TableCell>
                        <TableCell className={actionClass(row.action)}>
                          {actionLabels()[row.action]}
                        </TableCell>
                        <TableCell className="text-xs text-muted-foreground">
                          {row.errors.length > 0 ? row.errors.join(' ') : '—'}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            ) : (
              <p className="text-sm text-muted-foreground">
                {batch.rows_truncated
                  ? t('imports.rowsTruncated', { total: batch.rows_total })
                  : t('imports.rowsNotStored')}
              </p>
            )}

            <div className="flex flex-wrap items-center gap-3">
              <Button
                disabled={commit.isPending || batch.status !== 'previewed'}
                onClick={() => void handleCommit()}
              >
                {commit.isPending ? <Spinner /> : null}
                {batch.status === 'committed' ? t('imports.committedTitle') : t('imports.apply')}
              </Button>
              <p className="text-xs text-muted-foreground">{t('imports.note')}</p>
            </div>
          </CardContent>
        </Card>
      ) : null}
    </div>
  )
}
