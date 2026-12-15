import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { axiosApi } from '@/shared/api/axiosApi'
import {
  addDiaryReviewer,
  applyBulkAssignmentUpdate,
  bulkOpenSubmission,
  confirmSchoolWeek,
  correctDiaryPeriod,
  createOrderAssignments,
  deleteDiaryReviewer,
  deleteSchoolCharacteristicFile,
  listReviewerOptions,
  openWeekSubmission,
  previewBulkAssignmentUpdate,
  previewOrderAssignments,
  removeSchoolConfirmation,
  uploadSchoolCharacteristicFile,
} from './ordersApi'

interface CapturedCall {
  method?: string | undefined
  url?: string | undefined
  data: unknown
  params?: unknown | undefined
  skipAuthRedirect?: boolean | undefined
}

function body(call: CapturedCall): unknown {
  return typeof call.data === 'string' ? JSON.parse(call.data) : call.data
}

describe('school confirmation and characteristic scan API', () => {
  const originalAdapter = axiosApi.defaults.adapter
  let calls: CapturedCall[] = []

  beforeEach(() => {
    calls = []
    axiosApi.defaults.adapter = async (config) => {
      calls.push({
        method: config.method,
        url: config.url,
        data: config.data,
        params: config.params,
        skipAuthRedirect: config.skipAuthRedirect,
      })

      return { data: { data: {} }, status: 200, statusText: 'OK', headers: {}, config }
    }
  })

  afterEach(() => {
    axiosApi.defaults.adapter = originalAdapter!
  })

  it('confirms a week with a comment', async () => {
    await confirmSchoolWeek(5, 'Замечаний нет')

    expect(calls[0]!).toMatchObject({
      method: 'put',
      url: '/api/v1/diary-weeks/5/school-confirmation',
    })
    expect(body(calls[0]!)).toEqual({ comment: 'Замечаний нет' })
  })

  it('sends null for an empty confirmation comment', async () => {
    await confirmSchoolWeek(5, '')

    expect(body(calls[0]!)).toEqual({ comment: null })
  })

  it('removes the current confirmation', async () => {
    await removeSchoolConfirmation(5)

    expect(calls[0]!).toMatchObject({
      method: 'delete',
      url: '/api/v1/diary-weeks/5/school-confirmation',
    })
  })

  it('uploads the scan as multipart form data', async () => {
    const file = new File(['scan'], 'scan.pdf', { type: 'application/pdf' })

    await uploadSchoolCharacteristicFile(7, file)

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/diaries/7/school-characteristic/file',
    })
    expect(calls[0]!.data).toBeInstanceOf(FormData)
    expect((calls[0]!.data as FormData).get('file')).toBe(file)
  })

  it('deletes the scan', async () => {
    await deleteSchoolCharacteristicFile(7)

    expect(calls[0]!).toMatchObject({
      method: 'delete',
      url: '/api/v1/diaries/7/school-characteristic/file',
    })
  })

  it('sends the period correction with weeks only', async () => {
    const weeks = [
      { id: 10, starts_on: '2026-09-08', ends_on: '2026-09-14' },
      { id: 11, starts_on: '2026-09-15', ends_on: '2026-09-21' },
    ]

    await correctDiaryPeriod(7, { weeks })

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/diaries/7/period-correction',
    })
    expect(body(calls[0]!)).toEqual({ weeks })
  })

  it('sends trailing deletion and added weeks', async () => {
    const weeks = [{ id: 10, starts_on: '2026-09-08', ends_on: '2026-09-14' }]

    await correctDiaryPeriod(7, {
      weeks,
      delete_week_ids: [11],
      add_weeks: [{ starts_on: '2026-09-15', ends_on: '2026-09-21' }],
    })

    expect(body(calls[0]!)).toEqual({
      weeks,
      delete_week_ids: [11],
      add_weeks: [{ starts_on: '2026-09-15', ends_on: '2026-09-21' }],
    })
  })
})

describe('reviewer composition API', () => {
  const originalAdapter = axiosApi.defaults.adapter
  let calls: CapturedCall[] = []

  beforeEach(() => {
    calls = []
    axiosApi.defaults.adapter = async (config) => {
      calls.push({
        method: config.method,
        url: config.url,
        data: config.data,
        params: config.params,
        skipAuthRedirect: config.skipAuthRedirect,
      })

      return { data: { data: {} }, status: 200, statusText: 'OK', headers: {}, config }
    }
  })

  afterEach(() => {
    axiosApi.defaults.adapter = originalAdapter!
  })

  it('loads diary-scoped reviewer options with the search query', async () => {
    await listReviewerOptions(7, 'Иванов')

    expect(calls[0]!).toMatchObject({
      method: 'get',
      url: '/api/v1/diaries/7/reviewer-options',
    })
    expect(calls[0]!.data).toBeUndefined()
    expect(calls[0]!).toMatchObject({ params: { q: 'Иванов' } })
  })

  it('sends the post-publication reason and confirmation when adding', async () => {
    await addDiaryReviewer(7, {
      user_id: 12,
      reason: 'Новый представитель школы',
      confirm: true,
    })

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/diaries/7/reviewers',
    })
    expect(body(calls[0]!)).toEqual({
      user_id: 12,
      reason: 'Новый представитель школы',
      confirm: true,
    })
  })

  it('sends the post-publication reason and confirmation when removing', async () => {
    await deleteDiaryReviewer(21, {
      reason: 'Ошибочно добавленный оценивающий',
      confirm: true,
    })

    expect(calls[0]!).toMatchObject({
      method: 'delete',
      url: '/api/v1/diary-reviewers/21',
    })
    expect(body(calls[0]!)).toEqual({
      reason: 'Ошибочно добавленный оценивающий',
      confirm: true,
    })
  })
})

describe('submission window API', () => {
  const originalAdapter = axiosApi.defaults.adapter
  let calls: CapturedCall[] = []

  beforeEach(() => {
    calls = []
    axiosApi.defaults.adapter = async (config) => {
      calls.push({
        method: config.method,
        url: config.url,
        data: config.data,
        params: config.params,
        skipAuthRedirect: config.skipAuthRedirect,
      })

      return { data: { data: {} }, status: 200, statusText: 'OK', headers: {}, config }
    }
  })

  afterEach(() => {
    axiosApi.defaults.adapter = originalAdapter!
  })

  it('opens a single week with until', async () => {
    await openWeekSubmission(5, '2026-12-11')

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/diary-weeks/5/open-submission',
    })
    expect(body(calls[0]!)).toEqual({
      until: '2026-12-11',
    })
  })

  it('bulk-opens submission for the selected diaries', async () => {
    await bulkOpenSubmission({
      diary_ids: [10, 11, 12],
      until: '2026-12-11',
    })

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/diaries/open-submission/bulk',
      skipAuthRedirect: true,
    })
    expect(body(calls[0]!)).toEqual({
      diary_ids: [10, 11, 12],
      until: '2026-12-11',
    })
  })
})

describe('assignments workflow API', () => {
  const originalAdapter = axiosApi.defaults.adapter
  let calls: CapturedCall[] = []

  beforeEach(() => {
    calls = []
    axiosApi.defaults.adapter = async (config) => {
      calls.push({
        method: config.method,
        url: config.url,
        data: config.data,
        params: config.params,
        skipAuthRedirect: config.skipAuthRedirect,
      })

      return { data: { data: {} }, status: 200, statusText: 'OK', headers: {}, config }
    }
  })

  afterEach(() => {
    axiosApi.defaults.adapter = originalAdapter!
  })

  it('previews assignments from an order', async () => {
    await previewOrderAssignments(3, { section_id: 5 })

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/orders/3/assignments/preview',
    })
    expect(body(calls[0]!)).toEqual({ section_id: 5 })
  })

  it('creates assignments from an order', async () => {
    await createOrderAssignments(3, { group_id: 9 })

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/orders/3/assignments',
    })
    expect(body(calls[0]!)).toEqual({ group_id: 9 })
  })

  it('previews a bulk assignment update', async () => {
    await previewBulkAssignmentUpdate({
      ids: [1, 2],
      institution_id: 7,
      reason: 'Новая организация',
    })

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/assignments/bulk-update/preview',
    })
    expect(body(calls[0]!)).toEqual({
      ids: [1, 2],
      institution_id: 7,
      reason: 'Новая организация',
    })
  })

  it('applies a bulk assignment update with confirmation', async () => {
    await applyBulkAssignmentUpdate({
      ids: [1],
      tutor_id: 4,
      reason: 'Замена руководителя',
      confirm: true,
    })

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/assignments/bulk-update',
    })
    expect(body(calls[0]!)).toEqual({
      ids: [1],
      tutor_id: 4,
      reason: 'Замена руководителя',
      confirm: true,
    })
  })
})
