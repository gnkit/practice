import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { DataTable, type DataColumn } from './DataTable'

interface Row {
  id: number
  name: string
}

const columns: DataColumn<Row>[] = [{ key: 'name', header: 'Название', render: (row) => row.name }]

describe('DataTable', () => {
  it('renders rows', () => {
    render(
      <DataTable columns={columns} rows={[{ id: 1, name: 'Экономика' }]} rowKey={(r) => r.id} />,
    )

    expect(screen.getByText('Экономика')).toBeInTheDocument()
  })

  it('shows the empty state without rows', () => {
    render(
      <DataTable columns={columns} rows={[]} rowKey={(r: Row) => r.id} emptyTitle="Записей нет" />,
    )

    expect(screen.getByText('Записей нет')).toBeInTheDocument()
  })

  it('shows a skeleton with a loading announcement instead of rows', () => {
    render(<DataTable columns={columns} rows={[]} rowKey={(r: Row) => r.id} isLoading />)

    expect(screen.getByRole('status')).toHaveTextContent('Загрузка')
    expect(screen.getByText('Название')).toBeInTheDocument()
  })

  it('renders the empty action when provided', () => {
    render(
      <DataTable
        columns={columns}
        rows={[]}
        rowKey={(r: Row) => r.id}
        emptyAction={<button type="button">Сбросить фильтры</button>}
      />,
    )

    expect(screen.getByRole('button', { name: 'Сбросить фильтры' })).toBeInTheDocument()
  })

  it('cycles the sort on a sortable header', () => {
    const onSortChange = vi.fn()
    const sortableColumns: DataColumn<Row>[] = [
      { key: 'name', header: 'Название', sortKey: 'name', render: (row) => row.name },
    ]

    render(
      <DataTable
        columns={sortableColumns}
        rows={[{ id: 1, name: 'Экономика' }]}
        rowKey={(r) => r.id}
        sort=""
        onSortChange={onSortChange}
      />,
    )

    fireEvent.click(screen.getByRole('button', { name: /Сортировка: Название/ }))
    expect(onSortChange).toHaveBeenLastCalledWith('name')
  })

  it('reports a page size change', () => {
    const onPerPageChange = vi.fn()

    render(
      <DataTable
        columns={columns}
        rows={[{ id: 1, name: 'Экономика' }]}
        rowKey={(r) => r.id}
        meta={{ current_page: 1, last_page: 2, per_page: 20, total: 25 }}
        perPage={20}
        onPerPageChange={onPerPageChange}
      />,
    )

    fireEvent.change(screen.getByLabelText('Строк на странице'), { target: { value: '50' } })
    expect(onPerPageChange).toHaveBeenCalledWith(50)
  })

  it('shows an error with a retry button', () => {
    render(
      <DataTable
        columns={columns}
        rows={[]}
        rowKey={(r: Row) => r.id}
        error="Сервер недоступен"
        onRetry={() => {}}
      />,
    )

    expect(screen.getByText('Сервер недоступен')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Повторить' })).toBeInTheDocument()
  })

  it('paginates on the server', () => {
    let requested = 0

    render(
      <DataTable
        columns={columns}
        rows={[{ id: 1, name: 'Экономика' }]}
        rowKey={(r) => r.id}
        meta={{ current_page: 1, last_page: 2, per_page: 20, total: 25 }}
        onPageChange={(page) => {
          requested = page
        }}
      />,
    )

    screen.getByRole('button', { name: 'Вперёд' }).click()

    expect(requested).toBe(2)
  })
})
