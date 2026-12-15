import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react'
import { useId, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { EmptyState } from './EmptyState'

export interface DataColumn<T> {
  key: string
  header: ReactNode
  render: (row: T) => ReactNode
  className?: string | undefined
  /** When set and the table receives `onSortChange`, the header becomes a sort button. */
  sortKey?: string | undefined
}

export interface DataTableMeta {
  current_page: number
  last_page: number
  total: number
  per_page: number
}

export interface DataTableProps<T> {
  columns: DataColumn<T>[]
  rows: T[]
  rowKey: (row: T) => string | number
  isLoading?: boolean | undefined
  error?: string | null | undefined
  meta?: DataTableMeta | undefined
  onPageChange?: ((page: number) => void) | undefined
  onRetry?: (() => void) | undefined
  emptyTitle?: string | undefined
  emptyDescription?: string | undefined
  emptyAction?: ReactNode | undefined
  perPage?: number | undefined
  onPerPageChange?: ((perPage: number) => void) | undefined
  perPageOptions?: readonly number[] | undefined
  /** Effective sort value: `key` ascending, `-key` descending, empty for the server default. */
  sort?: string | undefined
  onSortChange?: ((sort: string) => void) | undefined
}

const DEFAULT_PER_PAGE_OPTIONS = [20, 50, 100] as const
const SKELETON_ROWS = 5

export function DataTable<T>({
  columns,
  rows,
  rowKey,
  isLoading = false,
  error = null,
  meta,
  onPageChange,
  onRetry,
  emptyTitle,
  emptyDescription,
  emptyAction,
  perPage,
  onPerPageChange,
  perPageOptions = DEFAULT_PER_PAGE_OPTIONS,
  sort = '',
  onSortChange,
}: DataTableProps<T>) {
  const { t } = useTranslation()
  const perPageId = useId()

  const cycleSort = (key: string) => {
    if (!onSortChange) {
      return
    }

    if (sort === key) {
      onSortChange(`-${key}`)
    } else if (sort === `-${key}`) {
      onSortChange('')
    } else {
      onSortChange(key)
    }
  }

  if (isLoading) {
    return (
      <div className="space-y-4" role="status">
        <span className="sr-only">{t('common.loading')}</span>
        <div className="rounded-lg border" aria-hidden="true">
          <div className="flex gap-3 border-b px-3 py-2">
            {columns.map((column) => (
              <span
                key={column.key}
                className="min-w-0 flex-1 truncate text-xs font-medium uppercase tracking-wide text-muted-foreground"
              >
                {column.header}
              </span>
            ))}
          </div>
          {Array.from({ length: SKELETON_ROWS }, (_, index) => (
            <div key={index} className="flex items-center gap-3 border-b px-3 py-3 last:border-b-0">
              {columns.map((column) => (
                <div
                  key={column.key}
                  className="h-4 min-w-0 flex-1 animate-pulse rounded bg-muted"
                />
              ))}
            </div>
          ))}
        </div>
      </div>
    )
  }

  if (error) {
    return (
      <div className="flex flex-col items-center gap-3 py-12">
        <p className="text-sm text-destructive">{error}</p>
        {onRetry ? (
          <Button variant="outline" size="sm" onClick={onRetry}>
            {t('common.retry')}
          </Button>
        ) : null}
      </div>
    )
  }

  if (rows.length === 0) {
    return (
      <EmptyState
        title={emptyTitle ?? t('common.emptyTitle')}
        description={emptyDescription}
        action={emptyAction}
      />
    )
  }

  const showFooter = meta !== undefined && (meta.last_page > 1 || onPerPageChange !== undefined)

  return (
    <div className="space-y-4">
      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              {columns.map((column) => {
                const sortable = column.sortKey !== undefined && onSortChange !== undefined
                const isAsc = sortable && sort === column.sortKey
                const isDesc = sortable && sort === `-${column.sortKey ?? ''}`

                return (
                  <TableHead
                    key={column.key}
                    className={column.className}
                    aria-sort={isAsc ? 'ascending' : isDesc ? 'descending' : undefined}
                  >
                    {sortable ? (
                      <button
                        type="button"
                        className="inline-flex items-center gap-1 rounded-sm hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        aria-label={
                          typeof column.header === 'string'
                            ? t('common.sortBy', { column: column.header })
                            : undefined
                        }
                        onClick={() => cycleSort(column.sortKey ?? '')}
                      >
                        {column.header}
                        {isAsc ? (
                          <ArrowUp className="size-3.5" aria-hidden="true" />
                        ) : isDesc ? (
                          <ArrowDown className="size-3.5" aria-hidden="true" />
                        ) : (
                          <ArrowUpDown className="size-3.5 opacity-50" aria-hidden="true" />
                        )}
                      </button>
                    ) : (
                      column.header
                    )}
                  </TableHead>
                )
              })}
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((row) => (
              <TableRow key={rowKey(row)}>
                {columns.map((column) => (
                  <TableCell key={column.key} className={column.className}>
                    {column.render(row)}
                  </TableCell>
                ))}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {showFooter ? (
        <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
          <span>
            {t('common.page', {
              current: meta.current_page,
              last: meta.last_page,
              total: meta.total,
            })}
          </span>

          <div className="flex flex-wrap items-center gap-2">
            {onPerPageChange ? (
              <>
                <Label htmlFor={perPageId}>{t('common.perPage')}</Label>
                <Select
                  id={perPageId}
                  className="h-10 w-auto sm:h-8"
                  value={String(perPage ?? meta.per_page)}
                  onChange={(event) => onPerPageChange(Number(event.target.value))}
                >
                  {perPageOptions.map((option) => (
                    <option key={option} value={option}>
                      {option}
                    </option>
                  ))}
                </Select>
              </>
            ) : null}
            {meta.last_page > 1 ? (
              <>
                <Button
                  variant="outline"
                  size="sm"
                  disabled={meta.current_page <= 1}
                  aria-label={t('common.back')}
                  onClick={() => onPageChange?.(meta.current_page - 1)}
                >
                  {t('common.back')}
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  disabled={meta.current_page >= meta.last_page}
                  aria-label={t('common.next')}
                  onClick={() => onPageChange?.(meta.current_page + 1)}
                >
                  {t('common.next')}
                </Button>
              </>
            ) : null}
          </div>
        </div>
      ) : null}
    </div>
  )
}
