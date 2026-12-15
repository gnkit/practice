import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useSearchParams } from 'react-router-dom'

export interface UseListUrlStateOptions {
  /** Filter query keys mirrored into the URL (e.g. `status`, `faculty_id`). */
  filterKeys: readonly string[]
  /** Search query key. Defaults to `q`. */
  searchKey?: string
  /** Debounced `query` stays empty until the trimmed search reaches this length. */
  minSearchLength?: number
  /** Page size written to the URL as `per_page` when it differs from this. */
  defaultPerPage?: number
  /** Fallback filter values used while a key is absent from the URL. */
  initialFilters?: Record<string, string> | undefined
}

const PAGE_PARAM = 'page'
const PER_PAGE_PARAM = 'per_page'
const SORT_PARAM = 'sort'
const SEARCH_DEBOUNCE_MS = 300

/**
 * List state (page, page size, search, sort, filters) backed by the URL, so
 * refresh, sharing a link and Back from a detail page restore the same view.
 * Defaults are omitted from the query string to keep URLs short.
 */
export function useListUrlState(options: UseListUrlStateOptions) {
  const { filterKeys, initialFilters } = options
  const searchKey = options.searchKey ?? 'q'
  const minSearchLength = options.minSearchLength ?? 0
  const defaultPerPage = options.defaultPerPage ?? 20
  const filterKeysKey = filterKeys.join(',')

  const [searchParams, setSearchParams] = useSearchParams()

  const updateParams = useCallback(
    (mutate: (next: URLSearchParams) => void, resetPage: boolean) => {
      setSearchParams(
        (previous) => {
          const next = new URLSearchParams(previous)
          mutate(next)

          if (resetPage) {
            next.delete(PAGE_PARAM)
          }

          return next
        },
        { replace: true },
      )
    },
    [setSearchParams],
  )

  const page = Math.max(1, Number.parseInt(searchParams.get(PAGE_PARAM) ?? '', 10) || 1)
  const perPageParam = Number.parseInt(searchParams.get(PER_PAGE_PARAM) ?? '', 10)
  const perPage =
    Number.isInteger(perPageParam) && perPageParam >= 1 && perPageParam <= 100
      ? perPageParam
      : defaultPerPage
  const sort = searchParams.get(SORT_PARAM) ?? ''
  const search = searchParams.get(searchKey) ?? ''

  const filters = useMemo(() => {
    const values: Record<string, string> = { ...(initialFilters ?? {}) }

    for (const key of filterKeysKey === '' ? [] : filterKeysKey.split(',')) {
      const value = searchParams.get(key)

      if (value !== null) {
        values[key] = value
      } else if (!(key in values)) {
        values[key] = ''
      }
    }

    return values
    // initialFilters is read once per mount by design (page-level defaults).
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams, filterKeysKey])

  const setPage = useCallback(
    (nextPage: number) => {
      updateParams((next) => {
        if (nextPage <= 1) {
          next.delete(PAGE_PARAM)
        } else {
          next.set(PAGE_PARAM, String(nextPage))
        }
      }, false)
    },
    [updateParams],
  )

  const setPerPage = useCallback(
    (nextPerPage: number) => {
      updateParams((next) => {
        if (nextPerPage === defaultPerPage) {
          next.delete(PER_PAGE_PARAM)
        } else {
          next.set(PER_PAGE_PARAM, String(nextPerPage))
        }
      }, true)
    },
    [updateParams, defaultPerPage],
  )

  const setSort = useCallback(
    (nextSort: string) => {
      updateParams((next) => {
        if (nextSort === '') {
          next.delete(SORT_PARAM)
        } else {
          next.set(SORT_PARAM, nextSort)
        }
      }, true)
    },
    [updateParams],
  )

  const setSearch = useCallback(
    (value: string) => {
      // Reset the page immediately: keeping the old page while the debounced
      // query is pending (or after clearing) can request an out-of-range page.
      updateParams((next) => {
        if (value === '') {
          next.delete(searchKey)
        } else {
          next.set(searchKey, value)
        }
      }, true)
    },
    [updateParams, searchKey],
  )

  const setFilter = useCallback(
    (key: string, value: string) => {
      updateParams((next) => {
        if (value === '') {
          next.delete(key)
        } else {
          next.set(key, value)
        }
      }, true)
    },
    [updateParams],
  )

  /** Sets several filters at once (cascading resets), resetting the page. */
  const setFilters = useCallback(
    (patch: Record<string, string>) => {
      updateParams((next) => {
        for (const [key, value] of Object.entries(patch)) {
          if (value === '') {
            next.delete(key)
          } else {
            next.set(key, value)
          }
        }
      }, true)
    },
    [updateParams],
  )

  const reset = useCallback(() => {
    updateParams((next) => {
      for (const key of filterKeysKey === '' ? [] : filterKeysKey.split(',')) {
        next.delete(key)
      }

      next.delete(searchKey)
      next.delete(SORT_PARAM)
      next.delete(PER_PAGE_PARAM)
      next.delete(PAGE_PARAM)
    }, false)
  }, [updateParams, filterKeysKey, searchKey])

  const deriveQuery = useCallback(
    (raw: string) => (raw.trim().length >= minSearchLength ? raw.trim() : ''),
    [minSearchLength],
  )

  const [query, setQuery] = useState(() => deriveQuery(search))
  const queryRef = useRef(query)

  useEffect(() => {
    const timer = setTimeout(() => {
      const nextQuery = deriveQuery(search)

      if (nextQuery !== queryRef.current) {
        queryRef.current = nextQuery
        setQuery(nextQuery)
        // A new search is a new result set: jump back to the first page.
        updateParams((next) => next.delete(PAGE_PARAM), false)
      }
    }, SEARCH_DEBOUNCE_MS)

    return () => clearTimeout(timer)
  }, [search, deriveQuery, updateParams])

  return {
    page,
    setPage,
    perPage,
    setPerPage,
    sort,
    setSort,
    search,
    setSearch,
    query,
    filters,
    setFilter,
    setFilters,
    reset,
  }
}
