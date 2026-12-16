import type * as ReactRouter from 'react-router-dom'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { ActiveRoleScope } from '@/features/auth/api/authApi'
import type { RemoteSelectProps } from '@/shared/ui/RemoteSelect'
import type { OrderDetailItem, OrderGroupStudentItem } from '../api/ordersApi'
import { OrderEditorPage } from './OrderEditorPage'

const mocks = vi.hoisted(() => ({
  paramsId: '5',
  permissions: ['orders.manage'] as string[],
  activeRoleScope: 'placement' as ActiveRoleScope | null,
  createOrderGroup: vi.fn(),
  bulkAddOrderStudents: vi.fn(),
  updateOrderStudent: vi.fn(),
  updateOrderSection: vi.fn(),
  updateOrderGroup: vi.fn(),
  listGroupStudents: vi.fn(),
  getInstitution: vi.fn(),
  getUser: vi.fn(),
}))

vi.mock('@/shared/ui/RemoteSelect', () => ({
  RemoteSelect: ({ id, label, value, onChange, disabled }: RemoteSelectProps) => (
    <div>
      <label htmlFor={id}>{label}</label>
      <select
        id={id}
        value={value}
        disabled={disabled}
        onChange={(event) => onChange(event.target.value)}
      >
        <option value="">—</option>
        <option value="31">Группа 31</option>
        <option value="32">Группа 32</option>
        <option value="26">Учреждение 26</option>
        <option value="620">Преподаватель 620</option>
      </select>
    </div>
  ),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({
    user: { id: 1, permissions: mocks.permissions, active_role_scope: mocks.activeRoleScope },
  }),
}))

vi.mock('../model/remoteOptions', () => ({
  loadGroupOptions: vi.fn(async () => [
    { id: 31, label: 'Группа 31' },
    { id: 32, label: 'Группа 32' },
  ]),
  loadTeacherOptions: vi.fn(async () => [{ id: 620, label: 'Макарова Елена Александровна · 620' }]),
  loadInstitutionOptions: vi.fn(async () => [
    { id: 26, label: 'Школа № 5' },
    { id: 47, label: 'Школа № 47' },
  ]),
  loadOrderOptions: vi.fn(async () => []),
  loadAcademicYears: vi.fn(async () => [{ year: '2025-2026', starts_on: null, ends_on: null }]),
  loadPracticeTypeOptions: vi.fn(async () => [{ id: 1, label: 'Учебная' }]),
}))

vi.mock('@/features/users/api/usersApi', () => ({
  getUser: mocks.getUser,
  listUsers: vi.fn(),
}))

vi.mock('../api/ordersApi', () => ({
  getOrderDetail: vi.fn(),
  getOrderWarnings: vi.fn(async () => []),
  generateOrderDocument: vi.fn(),
  signOrder: vi.fn(),
  submitOrder: vi.fn(),
  approveOrder: vi.fn(),
  returnOrder: vi.fn(),
  withdrawOrder: vi.fn(),
  reopenOrder: vi.fn(),
  revertSignOrder: vi.fn(),
  createOrder: vi.fn(),
  updateOrder: vi.fn(),
  createOrderSection: vi.fn(),
  deleteOrderSection: vi.fn(),
  createOrderGroup: mocks.createOrderGroup,
  bulkAddOrderStudents: mocks.bulkAddOrderStudents,
  deleteOrderGroup: vi.fn(),
  deleteOrderStudent: vi.fn(),
  updateOrderStudent: mocks.updateOrderStudent,
  updateOrderSection: mocks.updateOrderSection,
  updateOrderGroup: mocks.updateOrderGroup,
  listGroupStudents: mocks.listGroupStudents,
  getInstitution: mocks.getInstitution,
  orderGeneratedDocumentUrl: () => '#',
  orderDocumentPreviewUrl: (orderId: number) => `/api/v1/orders/${orderId}/document/pdf/preview`,
  loadGroupOptions: vi.fn(),
  loadInstitutionOptions: vi.fn(),
  loadOrderOptions: vi.fn(),
}))

vi.mock('react-router-dom', async (importOriginal) => {
  const actual = await importOriginal<typeof ReactRouter>()

  return {
    ...actual,
    useParams: () => ({ id: mocks.paramsId }),
    useNavigate: () => vi.fn(),
  }
})

function row(overrides: Partial<OrderGroupStudentItem> = {}): OrderGroupStudentItem {
  return {
    id: 1001,
    row_no: 1,
    student_id: 1001,
    student_name: 'Иванов Иван',
    institution_id: 26,
    place_label: 'Место А',
    tutor_id: 620,
    tutor_name: null,
    supervisor_label: 'Руководитель А',
    ...overrides,
  }
}

function order(overrides: Partial<OrderDetailItem> = {}): OrderDetailItem {
  return {
    id: 5,
    number: null,
    type: 'direction',
    status: 'draft',
    faculty_id: 6,
    department_id: 33,
    academic_year: '2025-2026',
    semester: 2,
    practice_type_id: null,
    locale: 'kk',
    title: 'Заголовок',
    registered_at: null,
    document_status: 'none',
    document_error: null,
    has_document: false,
    has_docx: false,
    has_pdf: false,
    assignments_count: 0,
    students_count: 1,
    sections_count: 1,
    can_edit: true,
    can_delete: true,
    author: null,
    periods: [],
    created_at: '2026-01-01T00:00:00Z',
    preamble: 'БҰЙЫРАМЫН:',
    basis: null,
    signatory_label: 'Подписант',
    approval_route: [
      { role: 'department_head', user_id: 201, user_name: 'Зав. кафедрой' },
      { role: 'dean', user_id: 202, user_name: 'Декан' },
      { role: 'academic_office', user_id: 203, user_name: 'Учебный отдел' },
      { role: 'rector', user_id: 204, user_name: 'Ректор' },
    ],
    sections: [
      {
        id: 11,
        sort_order: 1,
        number_label: '1',
        body: 'Текст пункта',
        starts_on: '2026-01-19',
        ends_on: '2026-05-01',
        groups: [
          {
            id: 21,
            sort_order: 1,
            group_id: 31,
            group_label: 'Группа 31',
            students: [row()],
          },
        ],
      },
    ],
    ...overrides,
  } as OrderDetailItem
}

async function renderEditor(detail: OrderDetailItem, queryClient?: QueryClient) {
  const api = await import('../api/ordersApi')
  vi.mocked(api.getOrderDetail).mockResolvedValue(detail)

  const client =
    queryClient ??
    new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    })

  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <OrderEditorPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )

  await screen.findByRole('heading', { name: 'Пункты и группы' })
}

async function renderEditorRaw(queryClient?: QueryClient) {
  const client =
    queryClient ??
    new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    })

  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <OrderEditorPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

async function pickSearchOption(inputId: string, query: string, optionName: string) {
  fireEvent.change(document.getElementById(inputId)!, { target: { value: query } })
  // SearchSelect debounces input; under full-suite parallel load the default
  // 1s findBy timeout occasionally lapses before options render.
  fireEvent.click(await screen.findByRole('button', { name: optionName }, { timeout: 5000 }))
}

async function addBlock() {
  const button = screen.getByTestId('add-block')

  await waitFor(() => expect(button).toBeEnabled())
  fireEvent.click(button)
}

beforeEach(() => {
  vi.clearAllMocks()
  mocks.paramsId = '5'
  mocks.permissions = ['orders.manage']
  mocks.activeRoleScope = 'placement'
  mocks.listGroupStudents.mockResolvedValue([
    { id: 1001, full_name: 'Иванов Иван', iin: '1' },
    { id: 1002, full_name: 'Петров Пётр', iin: '2' },
    { id: 1003, full_name: 'Сидоров Сидор', iin: '3' },
  ])
  mocks.getInstitution.mockResolvedValue({ id: 26, name: 'Школа № 5' })
  mocks.getUser.mockResolvedValue({
    id: 620,
    full_name: 'Макарова Елена Александровна',
    degree: 'Кандидат наук',
    academic_title: 'Доцент',
    position: 'доцент',
  })
  mocks.createOrderGroup.mockResolvedValue({
    id: 99,
    sort_order: 2,
    group_id: 31,
    group_label: 'Группа 31',
    students: [],
  })
  mocks.bulkAddOrderStudents.mockResolvedValue([])
  mocks.updateOrderStudent.mockResolvedValue(row())
  mocks.updateOrderSection.mockResolvedValue({})
  mocks.updateOrderGroup.mockResolvedValue({})
})

describe('OrderEditorPage group card', () => {
  it('adds the whole roster but skips students already in the order', async () => {
    await renderEditor(order())

    await pickSearchOption('group-11', 'Группа', 'Группа 32')

    expect(await screen.findByText(/3 студентов, новых 2, уже в приказе 1/)).toBeInTheDocument()

    const groupPlace = document.getElementById('group-place-11')!.parentElement as HTMLElement
    fireEvent.change(document.getElementById('group-place-11')!, { target: { value: 'Школа' } })
    fireEvent.click(await within(groupPlace).findByRole('button', { name: 'Школа № 5' }))
    await pickSearchOption('group-tutor-11', 'Макарова', 'Макарова Елена Александровна · 620')
    await addBlock()

    const button = screen.getByTestId('add-group')

    await waitFor(() => expect(button).toBeEnabled())
    expect(button).toHaveTextContent('Добавить группу и 2 студентов')
    fireEvent.click(button)

    await waitFor(() => expect(mocks.createOrderGroup).toHaveBeenCalledTimes(1))
    expect(mocks.createOrderGroup).toHaveBeenCalledWith(5, 11, {
      group_id: 32,
      group_label: null,
      blocks: [
        {
          student_ids: [1002, 1003],
          institution_id: 26,
          extra_institution_ids: [],
          place_label: 'Школа № 5',
          tutor_id: 620,
          supervisor_label: 'Макарова Е.А.\nКандидат наук, Доцент',
        },
      ],
    })
  })

  it('distributes students into two blocks with different main places', async () => {
    await renderEditor(order())

    await pickSearchOption('group-11', 'Группа', 'Группа 32')
    await screen.findByText(/студентов, новых 2/)

    // First block: only Петров (untick Сидоров), Школа № 5.
    fireEvent.click(screen.getByLabelText('Сидоров Сидор'))
    const groupPlace = document.getElementById('group-place-11')!.parentElement as HTMLElement

    fireEvent.change(document.getElementById('group-place-11')!, { target: { value: 'Школа' } })
    fireEvent.click(await within(groupPlace).findByRole('button', { name: 'Школа № 5' }))
    await pickSearchOption('group-tutor-11', 'Макарова', 'Макарова Елена Александровна · 620')
    await addBlock()

    // Second block: remaining Сидоров, Школа № 47 as the main place.
    fireEvent.change(document.getElementById('group-place-11')!, { target: { value: '47' } })
    fireEvent.click(await within(groupPlace).findByRole('button', { name: 'Школа № 47' }))
    await pickSearchOption('group-tutor-11', 'Макарова', 'Макарова Елена Александровна · 620')
    await addBlock()

    const button = screen.getByTestId('add-group')

    await waitFor(() => expect(button).toBeEnabled())
    fireEvent.click(button)

    await waitFor(() => expect(mocks.createOrderGroup).toHaveBeenCalledTimes(1))
    expect(mocks.createOrderGroup).toHaveBeenCalledWith(5, 11, {
      group_id: 32,
      group_label: null,
      blocks: [
        expect.objectContaining({ student_ids: [1002], institution_id: 26 }),
        expect.objectContaining({ student_ids: [1003], institution_id: 47 }),
      ],
    })
  })

  it('appends new students to a group already in the section', async () => {
    await renderEditor(order())

    await pickSearchOption('group-11', 'Группа', 'Группа 31')

    expect(
      await screen.findByText('Группа уже есть в пункте. Новые студенты будут добавлены в неё.'),
    ).toBeInTheDocument()

    const groupPlace = document.getElementById('group-place-11')!.parentElement as HTMLElement

    fireEvent.change(document.getElementById('group-place-11')!, { target: { value: 'Школа' } })
    fireEvent.click(await within(groupPlace).findByRole('button', { name: 'Школа № 5' }))
    await pickSearchOption('group-tutor-11', 'Макарова', 'Макарова Елена Александровна · 620')
    await addBlock()

    const button = screen.getByTestId('add-group')

    await waitFor(() => expect(button).toBeEnabled())
    expect(button).toHaveTextContent('Дополнить группу и студентов: 2')
    fireEvent.click(button)

    await waitFor(() => expect(mocks.bulkAddOrderStudents).toHaveBeenCalledTimes(1))
    expect(mocks.bulkAddOrderStudents).toHaveBeenCalledWith(5, 21, {
      blocks: [
        {
          student_ids: [1002, 1003],
          institution_id: 26,
          extra_institution_ids: [],
          place_label: 'Школа № 5',
          tutor_id: 620,
          supervisor_label: 'Макарова Е.А.\nКандидат наук, Доцент',
        },
      ],
    })
    expect(mocks.createOrderGroup).not.toHaveBeenCalled()
  })

  it('hides the group card when the section has no dates', async () => {
    const base = order()

    await renderEditor(
      order({
        sections: [
          {
            ...base.sections[0]!,
            starts_on: null,
            ends_on: null,
            groups: [],
          },
        ],
      }),
    )

    expect(screen.queryByTestId('add-block')).not.toBeInTheDocument()
    expect(screen.getByText('Укажите даты пункта, чтобы добавить группу.')).toBeInTheDocument()
  })

  it('applies one place and supervisor to the selected rows', async () => {
    await renderEditor(order())

    fireEvent.click(screen.getByLabelText('Выбрать Иванов Иван'))
    const bulkPlace = document.getElementById('bulk-place-21')!.parentElement as HTMLElement
    fireEvent.change(document.getElementById('bulk-place-21')!, { target: { value: 'Школа' } })
    fireEvent.click(
      await within(bulkPlace).findByRole('button', { name: 'Школа № 5' }, { timeout: 5000 }),
    )
    await pickSearchOption('bulk-tutor-21', 'Макарова', 'Макарова Елена Александровна · 620')

    const apply = screen.getByTestId('bulk-apply')

    await waitFor(() => expect(apply).toBeEnabled(), { timeout: 5000 })
    fireEvent.click(apply)

    await waitFor(() => expect(mocks.updateOrderStudent).toHaveBeenCalledTimes(1), {
      timeout: 5000,
    })
    expect(mocks.updateOrderStudent).toHaveBeenCalledWith(5, 21, 1001, {
      institution_id: 26,
      place_label: 'Школа № 5',
      tutor_id: 620,
      supervisor_label: 'Макарова Е.А.\nКандидат наук, Доцент',
    })
  })

  it('hides the composition controls for a signed order', async () => {
    await renderEditor(order({ status: 'signed' }))

    expect(
      await screen.findByText('Приказ подписан: редактирование недоступно.'),
    ).toBeInTheDocument()
    expect(screen.queryByLabelText('Группа')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Добавить группу/ })).not.toBeInTheDocument()
  })
  it('paginates the student table ten rows at a time', async () => {
    const base = order()
    const students = Array.from({ length: 25 }, (_, index) =>
      row({
        id: 2000 + index,
        row_no: index + 1,
        student_id: 2000 + index,
        student_name: `Студент ${index + 1}`,
      }),
    )

    await renderEditor(
      order({
        sections: [
          {
            ...base.sections[0]!,
            groups: [{ ...base.sections[0]!.groups[0]!, students }],
          },
        ],
      }),
    )

    expect(screen.getByText('Студент 1')).toBeInTheDocument()
    expect(screen.queryByText('Студент 11')).not.toBeInTheDocument()
    expect(screen.getByText(/Страница 1 из 3/)).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: '2' }))

    expect(screen.getByText('Студент 11')).toBeInTheDocument()
    expect(screen.queryByText('Студент 1')).not.toBeInTheDocument()
  })

  it('switches between the editor tabs', async () => {
    await renderEditor(order())

    fireEvent.click(screen.getByRole('tab', { name: /Проверка и документ/ }))

    expect(await screen.findByRole('heading', { name: 'Проверка готовности' })).toBeInTheDocument()
    expect(screen.queryByRole('heading', { name: 'Пункты и группы' })).not.toBeInTheDocument()

    fireEvent.click(screen.getByRole('tab', { name: /Документ/ }))

    expect(await screen.findByRole('heading', { name: 'Документ' })).toBeInTheDocument()
  })

  it('prefills a new order from placement even when a view_all permission is present', async () => {
    const api = await import('../api/ordersApi')
    mocks.paramsId = ''
    mocks.permissions = ['orders.manage', 'reports.view_all']
    mocks.activeRoleScope = 'department'
    mocks.getUser.mockResolvedValue({
      id: 1,
      full_name: 'Сотрудник Кафедры',
      faculty: { id: 6, name: 'Мой факультет' },
      department: { id: 33, name: 'Моя кафедра' },
    })
    vi.mocked(api.createOrder).mockResolvedValue(order())

    renderEditorRaw()

    await waitFor(() => expect(screen.getByDisplayValue('Мой факультет')).toBeDisabled())
    expect(screen.getByDisplayValue('Моя кафедра')).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Сохранить документ' })).toBeEnabled()

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить документ' }))

    await waitFor(() => expect(api.createOrder).toHaveBeenCalledTimes(1))
    expect(api.createOrder).toHaveBeenCalledWith(
      expect.objectContaining({
        faculty_id: 6,
        department_id: 33,
      }),
    )
  })

  it('locks scoped placement fields and save while the placement request is pending', async () => {
    mocks.paramsId = ''
    mocks.activeRoleScope = 'department'
    let resolvePlacement: ((value: unknown) => void) | undefined
    mocks.getUser.mockReturnValue(
      new Promise((resolve) => {
        resolvePlacement = resolve
      }),
    )

    renderEditorRaw()

    const save = await screen.findByRole('button', { name: 'Сохранить документ' })
    expect(save).toBeDisabled()
    expect(screen.getByLabelText('Факультет')).toBeDisabled()
    expect(screen.getByLabelText('Кафедра')).toBeDisabled()

    resolvePlacement?.({
      id: 1,
      full_name: 'Сотрудник Кафедры',
      faculty: { id: 6, name: 'Мой факультет' },
      department: { id: 33, name: 'Моя кафедра' },
    })

    await waitFor(() =>
      expect(screen.getByRole('button', { name: 'Сохранить документ' })).toBeEnabled(),
    )
    expect(screen.getByDisplayValue('Мой факультет')).toBeDisabled()
    expect(screen.getByDisplayValue('Моя кафедра')).toBeDisabled()
  })

  it('shows an error and keeps save disabled when the placement request fails', async () => {
    mocks.paramsId = ''
    mocks.activeRoleScope = 'department'
    mocks.getUser.mockRejectedValue(new Error('boom'))

    renderEditorRaw()

    expect(
      await screen.findByText(
        'Не удалось загрузить вашу область доступа. Обновите страницу и попробуйте снова.',
      ),
    ).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Сохранить документ' })).toBeDisabled()
    expect(screen.getByLabelText('Факультет')).toBeDisabled()
    expect(screen.getByLabelText('Кафедра')).toBeDisabled()
  })

  it('keeps placement fields editable for a global role with a placement profile', async () => {
    const api = await import('../api/ordersApi')
    mocks.paramsId = ''
    mocks.permissions = ['orders.manage', 'orders.view_all']
    mocks.activeRoleScope = 'global'
    mocks.getUser.mockResolvedValue({
      id: 1,
      full_name: 'Администратор',
      faculty: { id: 6, name: 'Мой факультет' },
      department: { id: 33, name: 'Моя кафедра' },
    })
    vi.mocked(api.createOrder).mockResolvedValue(order())

    const client = new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    })
    renderEditorRaw(client)

    await waitFor(() => expect(client.getQueryData(['order-placement', 1])).toBeDefined())

    expect(screen.getByLabelText('Факультет')).toBeEnabled()
    expect(screen.getByLabelText('Кафедра')).toBeEnabled()
    expect(screen.queryByDisplayValue('Мой факультет')).not.toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить документ' }))

    await waitFor(() => expect(api.createOrder).toHaveBeenCalledTimes(1))
    expect(api.createOrder).toHaveBeenCalledWith(
      expect.objectContaining({
        faculty_id: null,
        department_id: null,
      }),
    )
  })

  it('does not send draft number or registration date with the header payload', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.updateOrder).mockResolvedValue(order())

    await renderEditor(order({ number: '582', registered_at: '2025-12-19' }))

    fireEvent.click(screen.getByRole('tab', { name: /Документ/ }))
    fireEvent.change(screen.getByLabelText('Заголовок'), { target: { value: 'Новый заголовок' } })
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить документ' }))

    await waitFor(() => expect(api.updateOrder).toHaveBeenCalledTimes(1))

    const payload = vi.mocked(api.updateOrder).mock.calls[0]?.[1] as Record<string, unknown>

    expect(payload).not.toHaveProperty('number')
    expect(payload).not.toHaveProperty('registered_at')
  })

  it('shows the existing order placement in locked fields for a scoped editor', async () => {
    mocks.getUser.mockResolvedValue({
      id: 1,
      full_name: 'Сотрудник Кафедры',
      degree: 'Кандидат наук',
      academic_title: 'Доцент',
      position: 'доцент',
      faculty: { id: 6, name: 'Мой факультет' },
      department: { id: 33, name: 'Моя кафедра' },
    })

    await renderEditor(
      order({
        faculty_id: 6,
        department_id: 44,
        faculty: { id: 6, name: 'Факультет приказа' },
        department: { id: 44, name: 'Кафедра приказа' },
      }),
    )

    fireEvent.click(screen.getByRole('tab', { name: /Документ/ }))

    expect(await screen.findByDisplayValue('Факультет приказа')).toBeDisabled()
    expect(screen.getByDisplayValue('Кафедра приказа')).toBeDisabled()
    expect(screen.queryByDisplayValue('Моя кафедра')).not.toBeInTheDocument()
  })

  it('stores extra places only in the label, main place as the FK', async () => {
    await renderEditor(order())

    await pickSearchOption('group-11', 'Группа', 'Группа 32')

    expect(await screen.findByText(/студентов, новых 2/)).toBeInTheDocument()

    const groupPlace = document.getElementById('group-place-11')!.parentElement as HTMLElement

    fireEvent.change(document.getElementById('group-place-11')!, { target: { value: 'Школа' } })
    fireEvent.click(await within(groupPlace).findByRole('button', { name: 'Школа № 5' }))

    const extraPlaces = document.getElementById('group-extra-places-11')!
      .parentElement as HTMLElement

    fireEvent.change(document.getElementById('group-extra-places-11')!, {
      target: { value: '47' },
    })
    fireEvent.click(await within(extraPlaces).findByRole('button', { name: 'Школа № 47' }))

    await pickSearchOption('group-tutor-11', 'Макарова', 'Макарова Елена Александровна · 620')
    await addBlock()

    const button = screen.getByTestId('add-group')

    await waitFor(() => expect(button).toBeEnabled())
    fireEvent.click(button)

    await waitFor(() => expect(mocks.createOrderGroup).toHaveBeenCalledTimes(1))
    expect(mocks.createOrderGroup).toHaveBeenCalledWith(
      5,
      11,
      expect.objectContaining({
        blocks: [
          expect.objectContaining({
            institution_id: 26,
            extra_institution_ids: [47],
            place_label: 'Школа № 5, Школа № 47',
          }),
        ],
      }),
    )
  })

  it('shows the practice type as a plain select', async () => {
    await renderEditor(order())

    fireEvent.click(screen.getByRole('tab', { name: /Документ/ }))

    const select = await screen.findByLabelText('Вид практики')
    expect(select).toBeInTheDocument()
    expect(
      within(select as HTMLElement).getByRole('option', { name: 'Учебная' }),
    ).toBeInTheDocument()
  })

  it('does not fill header text from the practice type', async () => {
    await renderEditor(order({ title: 'Мой заголовок' }))

    fireEvent.click(screen.getByRole('tab', { name: /Документ/ }))

    fireEvent.change(await screen.findByLabelText('Вид практики'), {
      target: { value: '1' },
    })

    expect(screen.getByLabelText('Заголовок')).toHaveProperty('value', 'Мой заголовок')
  })

  it('rotates the section chevron when the section is open', async () => {
    await renderEditor(order())

    expect(screen.getByTestId('section-chevron-11').getAttribute('class')).toContain('rotate-90')
  })

  it('edits the section text inline', async () => {
    await renderEditor(order())

    fireEvent.click(screen.getAllByRole('button', { name: /Изменить/ })[0]!)

    const body = (await screen.findAllByLabelText('Текст пункта'))[1]!
    fireEvent.change(body, { target: { value: 'Обновлённый текст пункта' } })
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    await waitFor(() => expect(mocks.updateOrderSection).toHaveBeenCalledTimes(1))
    expect(mocks.updateOrderSection).toHaveBeenCalledWith(
      5,
      11,
      expect.objectContaining({ body: 'Обновлённый текст пункта', number_label: '1' }),
    )
  })

  it('clears section dates on save', async () => {
    await renderEditor(order())

    fireEvent.click(screen.getAllByRole('button', { name: /Изменить/ })[0]!)

    fireEvent.click(screen.getAllByRole('button', { name: 'Очистить дату' })[0]!)
    fireEvent.click(screen.getAllByRole('button', { name: 'Очистить дату' })[0]!)
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    await waitFor(() => expect(mocks.updateOrderSection).toHaveBeenCalledTimes(1))
    expect(mocks.updateOrderSection).toHaveBeenCalledWith(
      5,
      11,
      expect.objectContaining({ starts_on: null, ends_on: null }),
    )
  })

  it('edits the group label inline', async () => {
    await renderEditor(order())

    fireEvent.click(screen.getAllByRole('button', { name: /Изменить/ })[1]!)

    const label = (await screen.findAllByLabelText('Заголовок группы'))[1]!
    fireEvent.change(label, { target: { value: 'Новый заголовок группы' } })
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    await waitFor(() => expect(mocks.updateOrderGroup).toHaveBeenCalledTimes(1))
    expect(mocks.updateOrderGroup).toHaveBeenCalledWith(5, 11, 21, {
      group_label: 'Новый заголовок группы',
    })
  })

  it('groups warnings by institution in an expandable list', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.getOrderWarnings).mockResolvedValue([
      {
        code: 'contract_missing',
        message: 'Договор не заполнен',
        student_id: 1001,
        student_name: 'Иванов Иван',
        section_id: 11,
        institution_id: 26,
        institution_name: 'Школа № 5',
      },
      {
        code: 'contract_missing',
        message: 'Договор не заполнен',
        student_id: 1002,
        student_name: 'Петров Пётр',
        section_id: 11,
        institution_id: 26,
        institution_name: 'Школа № 5',
      },
    ])

    await renderEditor(order())

    fireEvent.click(screen.getByRole('tab', { name: /Проверка и документ/ }))

    expect(await screen.findByText('Предупреждения по учреждениям')).toBeInTheDocument()
    expect(screen.getByText('Школа № 5')).toBeInTheDocument()
    expect(screen.getByText(/Договор не заполнен: 2/)).toBeInTheDocument()
    expect(screen.getByText(/Иванов Иван — Договор не заполнен/)).toBeInTheDocument()
    expect(screen.getByText(/Петров Пётр — Договор не заполнен/)).toBeInTheDocument()
  })

  it('shows a pdf preview and stale banner in the review tab', async () => {
    await renderEditor(order({ has_pdf: true, document_status: 'ready', document_stale: true }))

    fireEvent.click(screen.getByRole('tab', { name: /Проверка и документ/ }))

    const frame = await screen.findByTitle('Предпросмотр документа')
    expect(frame.getAttribute('src')).toContain('/api/v1/orders/5/document/pdf/preview')
    expect(screen.getByText(/Документ устарел/)).toBeInTheDocument()

    // rel=noreferrer would suppress Referer and break Sanctum stateful auth
    // on the new-tab navigation (500 Route [login] not defined).
    const openLink = screen.getByRole('link', { name: 'Открыть в новой вкладке' })
    expect(openLink.getAttribute('rel')).toContain('noopener')
    expect(openLink.getAttribute('rel')).not.toContain('noreferrer')
  })

  it('invalidates the warnings query after a composition write', async () => {
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    })
    const invalidate = vi.spyOn(client, 'invalidateQueries')

    await renderEditor(order(), client)

    await pickSearchOption('group-11', 'Группа', 'Группа 32')

    const groupPlace = document.getElementById('group-place-11')!.parentElement as HTMLElement
    fireEvent.change(document.getElementById('group-place-11')!, { target: { value: 'Школа' } })
    fireEvent.click(await within(groupPlace).findByRole('button', { name: 'Школа № 5' }))
    await pickSearchOption('group-tutor-11', 'Макарова', 'Макарова Елена Александровна · 620')
    await addBlock()

    const button = screen.getByTestId('add-group')

    await waitFor(() => expect(button).toBeEnabled())
    fireEvent.click(button)

    await waitFor(() =>
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['order-warnings', 5] }),
    )
  })

  it('does not render a controller field', async () => {
    await renderEditor(order())

    fireEvent.click(screen.getByRole('tab', { name: /Документ/ }))

    expect(screen.queryByLabelText('Контролирующий')).not.toBeInTheDocument()
  })

  it('defaults a new order to the current academic year', async () => {
    mocks.paramsId = ''

    renderEditorRaw()

    fireEvent.click(await screen.findByRole('tab', { name: /Документ/ }))

    await waitFor(() => expect(screen.getByLabelText('Учебный год')).toHaveValue('2025-2026'))
  })

  it('shows a load error screen instead of an editable form', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.getOrderDetail).mockRejectedValue({
      isAxiosError: true,
      response: { status: 404, data: { message: 'Приказ не найден' } },
    })

    renderEditorRaw()

    expect(await screen.findByText('Приказ не найден')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'К списку' })).toBeInTheDocument()
    expect(screen.queryByRole('tab', { name: /Пункты и группы/ })).not.toBeInTheDocument()
  })

  it('registers and signs an approved order after confirmation', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.signOrder).mockResolvedValue(order({ status: 'signed' }))

    await renderEditor(
      order({
        status: 'approved',
        number: '582',
        registered_at: '2025-12-19',
        can_sign: true,
      }),
    )

    fireEvent.click(screen.getByRole('tab', { name: /Согласование/ }))
    fireEvent.click(screen.getByRole('button', { name: 'Зарегистрировать и подписать' }))

    const dialog = await screen.findByRole('dialog')
    fireEvent.click(within(dialog).getByRole('button', { name: 'Зарегистрировать и подписать' }))

    await waitFor(() =>
      expect(api.signOrder).toHaveBeenCalledWith(5, {
        number: '582',
        registered_at: '2025-12-19',
      }),
    )
  })

  it('saves the approval route from its own tab', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.updateOrder).mockResolvedValue(order({ status: 'draft' }))

    await renderEditor(order())

    fireEvent.click(screen.getByRole('tab', { name: /Согласование/ }))
    fireEvent.click(screen.getByRole('checkbox', { name: 'Проректор' }))
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить маршрут' }))

    await waitFor(() =>
      expect(api.updateOrder).toHaveBeenCalledWith(
        5,
        expect.objectContaining({
          approval_route: expect.arrayContaining([
            expect.objectContaining({ role: 'vice_rector' }),
          ]),
        }),
      ),
    )
  })

  it('blocks submit until a dirty approval route is saved and keeps it across tabs', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.updateOrder).mockResolvedValue(order({ status: 'draft' }))

    await renderEditor(order({ can_submit: true }))

    fireEvent.click(screen.getByRole('tab', { name: /Согласование/ }))
    const submit = screen.getByRole('button', { name: 'Отправить на согласование' })
    expect(submit).toBeEnabled()

    fireEvent.click(screen.getByRole('checkbox', { name: 'Проректор' }))
    expect(submit).toBeDisabled()
    expect(submit).toHaveAttribute('aria-describedby', 'approval-route-dirty-hint')
    expect(screen.getByText('Сначала сохраните маршрут согласования.')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('tab', { name: /Документ/ }))
    fireEvent.click(screen.getByRole('tab', { name: /Согласование/ }))

    expect(screen.getByRole('checkbox', { name: 'Проректор' })).toBeChecked()
    expect(screen.getByRole('button', { name: 'Отправить на согласование' })).toBeDisabled()
  })

  it('supports arrow-key tab navigation and does not mark an unfilled route complete', async () => {
    await renderEditor(
      order({
        approval_route: [
          { role: 'department_head', user_id: null, user_name: null },
          { role: 'rector', user_id: 204, user_name: 'Ректор' },
        ],
      }),
    )

    const approvalTab = screen.getByRole('tab', { name: /Согласование/ })
    expect(within(approvalTab).queryByText('✓')).not.toBeInTheDocument()

    const contentTab = screen.getByRole('tab', { name: /Пункты и группы/ })
    expect(contentTab).toHaveAttribute('aria-selected', 'true')
    fireEvent.keyDown(contentTab, { key: 'ArrowRight' })
    expect(screen.getByRole('tab', { name: /Согласование/ })).toHaveAttribute(
      'aria-selected',
      'true',
    )
  })

  it('maps approval route 422 errors to the approver field', async () => {
    const { ApiError } = await import('@/lib/api-error')
    const api = await import('../api/ordersApi')
    vi.mocked(api.updateOrder).mockRejectedValue(
      new ApiError('Ошибка маршрута', 422, 'approver_invalid', {
        'approval_route.0.user_id': ['Проверьте согласующего'],
      }),
    )

    await renderEditor(order())

    fireEvent.click(screen.getByRole('tab', { name: /Согласование/ }))
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить маршрут' }))

    expect(await screen.findByText('Проверьте согласующего')).toBeInTheDocument()
    expect(screen.getByText('Ошибка маршрута')).toBeInTheDocument()
  })

  it('keeps unsaved route edits when the header is saved separately', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.updateOrder).mockResolvedValue(order({ status: 'draft' }))

    await renderEditor(order())

    fireEvent.click(screen.getByRole('tab', { name: /Согласование/ }))
    fireEvent.click(screen.getByRole('checkbox', { name: 'Проректор' }))
    fireEvent.click(screen.getByRole('tab', { name: /Документ/ }))
    fireEvent.change(screen.getByLabelText('Заголовок'), { target: { value: 'Новый заголовок' } })
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить документ' }))

    await waitFor(() => expect(api.updateOrder).toHaveBeenCalled())

    fireEvent.click(screen.getByRole('tab', { name: /Согласование/ }))
    expect(screen.getByRole('checkbox', { name: 'Проректор' })).toBeChecked()
  })

  it('confirms a row deletion and catches the failure', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.deleteOrderStudent).mockResolvedValue(undefined)

    await renderEditor(order())

    fireEvent.click(screen.getByRole('button', { name: 'Удалить' }))

    expect(await screen.findByText('Удалить студента?')).toBeInTheDocument()

    const dialog = screen.getByRole('dialog')
    fireEvent.click(within(dialog).getByRole('button', { name: 'Удалить' }))

    await waitFor(() => expect(api.deleteOrderStudent).toHaveBeenCalledWith(5, 21, 1001))
  })

  it('confirms a section deletion before the request', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.deleteOrderSection).mockResolvedValue(undefined)

    await renderEditor(order())

    fireEvent.click(screen.getByRole('button', { name: 'Удалить пункт' }))

    expect(await screen.findByText('Удалить пункт?')).toBeInTheDocument()
    expect(api.deleteOrderSection).not.toHaveBeenCalled()

    const dialog = screen.getByRole('dialog')
    fireEvent.click(within(dialog).getByRole('button', { name: 'Удалить' }))

    await waitFor(() => expect(api.deleteOrderSection).toHaveBeenCalledWith(5, 11))
  })

  it('confirms a group deletion before the request', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.deleteOrderGroup).mockResolvedValue(undefined)

    await renderEditor(order())

    fireEvent.click(screen.getByRole('button', { name: 'Удалить группу' }))

    expect(await screen.findByText('Удалить группу?')).toBeInTheDocument()
    expect(api.deleteOrderGroup).not.toHaveBeenCalled()

    const dialog = screen.getByRole('dialog')
    fireEvent.click(within(dialog).getByRole('button', { name: 'Удалить' }))

    await waitFor(() => expect(api.deleteOrderGroup).toHaveBeenCalledWith(5, 11, 21))
  })

  it('remounts the preview iframe when the document is regenerated', async () => {
    const api = await import('../api/ordersApi')
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    })

    await renderEditor(
      order({
        has_pdf: true,
        document_status: 'ready',
        document_generated_at: '2026-01-01T00:00:00.000Z',
      }),
      client,
    )

    fireEvent.click(screen.getByRole('tab', { name: /Проверка и документ/ }))

    const first = await screen.findByTitle('Предпросмотр документа')

    vi.mocked(api.getOrderDetail).mockResolvedValue(
      order({
        has_pdf: true,
        document_status: 'ready',
        document_generated_at: '2026-01-02T00:00:00.000Z',
      }),
    )
    await client.invalidateQueries({ queryKey: ['order-editor', 5] })

    await waitFor(() => expect(screen.getByTitle('Предпросмотр документа')).not.toBe(first))
  })

  it('submits a draft order for approval after confirmation', async () => {
    const api = await import('../api/ordersApi')
    vi.mocked(api.submitOrder).mockResolvedValue(order({ status: 'on_approval' }))

    await renderEditor(order({ can_submit: true }))

    fireEvent.click(screen.getByRole('tab', { name: /Согласование/ }))
    fireEvent.click(screen.getByRole('button', { name: 'Отправить на согласование' }))
    const dialogs = await screen.findAllByRole('dialog')
    const confirm = dialogs[dialogs.length - 1]!
    fireEvent.click(within(confirm).getByRole('button', { name: 'Отправить на согласование' }))

    await waitFor(() => expect(api.submitOrder).toHaveBeenCalledWith(5))
  })
})
