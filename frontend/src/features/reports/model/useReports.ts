import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { toApiError } from '@/lib/api-error'
import {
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

export function useReportFilterState(initial: ReportFilters) {
  const [filters, setFilters] = useState<ReportFilters>(initial)
  const [page, setPage] = useState(1)

  const update = (key: ReportFilterKey, value: string) => {
    setPage(1)
    setFilters((previous) => {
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

      return next
    })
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
