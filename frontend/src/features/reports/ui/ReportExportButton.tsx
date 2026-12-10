import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { useFullReportExport } from '../model/useReports'
import type { ReportFilters, ReportPath } from '../api/reportsApi'

interface Props {
  path: ReportPath
  filters: ReportFilters
}

export function ReportExportButton({ path, filters }: Props) {
  const { t } = useTranslation()
  const { start, status, isStarting, isPolling, error } = useFullReportExport(path, filters)

  return (
    <div className="flex flex-col items-end gap-1">
      <Button
        type="button"
        variant="outline"
        disabled={isStarting || isPolling}
        onClick={start}
      >
        {isPolling ? t('reports.export.running') : t('reports.export.full')}
      </Button>
      {status?.status === 'completed' && status.download_url ? (
        <a
          className="text-xs text-foreground underline"
          href={status.download_url}
        >
          {t('reports.export.download')}
        </a>
      ) : null}
      {status?.status === 'failed' ? (
        <span className="text-xs text-destructive">
          {status.error ?? t('reports.export.failed')}
        </span>
      ) : null}
      {error ? <span className="text-xs text-destructive">{error.message}</span> : null}
    </div>
  )
}
