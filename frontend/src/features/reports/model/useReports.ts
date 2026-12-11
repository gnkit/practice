import { useMutation, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { toApiError } from '@/lib/api-error'
import {
  createReportExport,
  fetchReportExport,
  fetchReportFilters,
  listReport,
  type ReportFilterKey,
  type FacultyProgressRow,
  type GradeSheetRow,
  type PerformanceRow,
  type ReportFilters,
  type ReportPath,
} from '../api/reportsApi'

export function useReportFilters() {
  const result = useQuery({
    queryKey: ['reports', 'filters'],
    queryFn: fetchReportFilters,
    staleTime: 60_000,
    retry: false,
  })

  return {
    options: result.data,
    isLoading: result.isPending,
    error: result.error ? toApiError(result.error) : null,
  }
}

function useReport<T>(path: ReportPath, filters: ReportFilters, page: number) {
  const result = useQuery({
    queryKey: ['reports', path, filters, page],
    queryFn: () => listReport<T>(path, filters, page),
    placeholderData: (previous) => previous,
    retry: false,
  })

  return {
    rows: result.data?.data ?? [],
    meta: result.data?.meta,
    isLoading: result.isPending,
    error: result.error ? toApiError(result.error) : null,
    refetch: result.refetch,
  }
}

export interface ReportFilterStateOptions {
  resetMinOverdueOnStatus?: boolean | undefined
}

export function applyReportFilterChange(
  previous: ReportFilters,
  key: ReportFilterKey,
  value: string,
  options: ReportFilterStateOptions = {},
): ReportFilters {
  const next: ReportFilters = { ...previous }

  if (value === '') {
    delete next[key]
  } else {
    next[key] = value
  }

  if (key === 'faculty_id') {
    delete next.department_id
    delete next.program_id
    delete next.group_id
  }

  if (key === 'department_id') {
    delete next.program_id
    delete next.group_id
  }

  if (key === 'program_id') {
    delete next.group_id
  }

  // Completed statuses almost never have overdue weeks, so the default
  // laggards threshold would hide them. Select "all" when a status is picked.
  if (options.resetMinOverdueOnStatus && key === 'status' && value !== '') {
    next.min_overdue = '0'
  }

  return next
}

export function useReportFilterState(
  initial: ReportFilters,
  options: ReportFilterStateOptions = {},
) {
  const [filters, setFilters] = useState<ReportFilters>(initial)
  const [page, setPage] = useState(1)

  const update = (key: ReportFilterKey, value: string) => {
    setPage(1)
    setFilters((previous) => applyReportFilterChange(previous, key, value, options))
  }

  return { filters, page, setPage, update }
}

export function usePerformanceReport(filters: ReportFilters, page: number) {
  return useReport<PerformanceRow>('performance', filters, page)
}

export function useGradeSheet(filters: ReportFilters, page: number) {
  return useReport<GradeSheetRow>('grade-sheet', filters, page)
}

export function useFacultyProgress(filters: ReportFilters, page: number) {
  return useReport<FacultyProgressRow>('faculty-progress', filters, page)
}

export function useFullReportExport(path: ReportPath, filters: ReportFilters) {
  const [exportId, setExportId] = useState<number | null>(null)

  const start = useMutation({
    mutationFn: () => createReportExport(path, filters),
    onSuccess: (result) => setExportId(result.id),
  })

  const activeExportId = exportId ?? 0

  const status = useQuery({
    queryKey: ['report-export', activeExportId],
    queryFn: () => fetchReportExport(activeExportId),
    enabled: exportId !== null,
    refetchInterval: (query) => {
      const value = query.state.data?.status

      return value === 'pending' || value === 'processing' ? 1000 : false
    },
    retry: false,
  })

  return {
    start: () => start.mutate(),
    status: status.data,
    isStarting: start.isPending,
    isPolling:
      status.isFetching &&
      (status.data?.status === 'pending' || status.data?.status === 'processing'),
    error: (start.error ?? status.error) ? toApiError(start.error ?? status.error) : null,
  }
}
