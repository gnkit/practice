import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { axiosApi } from '@/shared/api/axiosApi'
import {
  confirmSchoolWeek,
  deleteSchoolCharacteristicFile,
  removeSchoolConfirmation,
  updateSchoolCharacteristic,
  uploadSchoolCharacteristicFile,
} from './ordersApi'

interface CapturedCall {
  method?: string
  url?: string
  data: unknown
}

function body(call: CapturedCall): unknown {
  return typeof call.data === 'string' ? JSON.parse(call.data) : call.data
}

describe('school confirmation and characteristic API', () => {
  const originalAdapter = axiosApi.defaults.adapter
  let calls: CapturedCall[] = []

  beforeEach(() => {
    calls = []
    axiosApi.defaults.adapter = async (config) => {
      calls.push({ method: config.method, url: config.url, data: config.data })

      return { data: { data: {} }, status: 200, statusText: 'OK', headers: {}, config }
    }
  })

  afterEach(() => {
    axiosApi.defaults.adapter = originalAdapter
  })

  it('confirms a week with a comment', async () => {
    await confirmSchoolWeek(5, 'Замечаний нет')

    expect(calls[0]).toMatchObject({
      method: 'put',
      url: '/api/v1/diary-weeks/5/school-confirmation',
    })
    expect(body(calls[0])).toEqual({ comment: 'Замечаний нет' })
  })

  it('sends null for an empty confirmation comment', async () => {
    await confirmSchoolWeek(5, '')

    expect(body(calls[0])).toEqual({ comment: null })
  })

  it('removes the current confirmation', async () => {
    await removeSchoolConfirmation(5)

    expect(calls[0]).toMatchObject({
      method: 'delete',
      url: '/api/v1/diary-weeks/5/school-confirmation',
    })
  })

  it('saves the characteristic text and sends null for an empty value', async () => {
    await updateSchoolCharacteristic(7, 'Текст')
    await updateSchoolCharacteristic(7, '')

    expect(body(calls[0])).toEqual({ school_characteristic: 'Текст' })
    expect(body(calls[1])).toEqual({ school_characteristic: null })
  })

  it('uploads the scan as multipart form data', async () => {
    const file = new File(['scan'], 'scan.pdf', { type: 'application/pdf' })

    await uploadSchoolCharacteristicFile(7, file)

    expect(calls[0]).toMatchObject({
      method: 'post',
      url: '/api/v1/diaries/7/school-characteristic/file',
    })
    expect(calls[0].data).toBeInstanceOf(FormData)
    expect((calls[0].data as FormData).get('file')).toBe(file)
  })

  it('deletes the scan', async () => {
    await deleteSchoolCharacteristicFile(7)

    expect(calls[0]).toMatchObject({
      method: 'delete',
      url: '/api/v1/diaries/7/school-characteristic/file',
    })
  })
})
