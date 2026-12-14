import { describe, expect, it, vi } from 'vitest'
import { listReference } from '@/features/reference-data/api/referenceApi'
import {
  loadAcademicYears,
  loadDepartmentOptions,
  loadFacultyOptions,
  loadPracticeTypeOptions,
} from './remoteOptions'

vi.mock('@/features/reference-data/api/referenceApi', () => ({
  listReference: vi.fn(),
}))

const meta = { current_page: 1, last_page: 1, per_page: 50, total: 1 }

describe('reference remote options', () => {
  it('uses the locale-resolved faculty name', async () => {
    vi.mocked(listReference).mockResolvedValue({
      data: [
        {
          id: 1,
          name: 'Faculty KK',
          name_ru: 'Факультет',
          name_kk: 'Faculty KK',
          name_en: 'Faculty EN',
          created_at: null,
        },
      ],
      meta,
    })

    await expect(loadFacultyOptions('')).resolves.toEqual([{ id: 1, label: 'Faculty KK' }])
  })

  it('uses the locale-resolved department name', async () => {
    vi.mocked(listReference).mockResolvedValue({
      data: [
        {
          id: 2,
          name: 'Department EN',
          name_ru: 'Кафедра',
          name_kk: 'Department KK',
          name_en: 'Department EN',
          faculty_id: 1,
          created_at: null,
        },
      ],
      meta,
    })

    await expect(loadDepartmentOptions('', '1')).resolves.toEqual([
      { id: 2, label: 'Department EN' },
    ])
  })

  it('loads academic years from the paginated list', async () => {
    vi.mocked(listReference).mockResolvedValue({
      data: [
        {
          id: 1,
          name: '2026-2027',
          year: '2026-2027',
          starts_on: '2026-09-01',
          ends_on: '2027-08-31',
          created_at: null,
        },
      ],
      meta,
    })

    await expect(loadAcademicYears()).resolves.toEqual([
      { year: '2026-2027', starts_on: '2026-09-01', ends_on: '2027-08-31' },
    ])
    expect(listReference).toHaveBeenCalledWith('academic-years', { perPage: 100 })
  })

  it('loads practice type options from the paginated list', async () => {
    vi.mocked(listReference).mockResolvedValue({
      data: [
        {
          id: 3,
          name: 'Study',
          name_ru: 'Учебная',
          name_kk: null,
          name_en: null,
          code: 'study',
          created_at: null,
        },
      ],
      meta,
    })

    await expect(loadPracticeTypeOptions('Study')).resolves.toEqual([{ id: 3, label: 'Study' }])
    expect(listReference).toHaveBeenCalledWith('practice-types', { perPage: 50, q: 'Study' })
  })
})
