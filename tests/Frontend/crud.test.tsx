import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, expect, it, vi } from 'vitest'
import { cloneElement, type ComponentProps } from 'react'
import { CrudForm } from '@lqa/components/crud/form'
import { CrudTable } from '@lqa/components/crud/table'
import { CrudRecordActions } from '@lqa/components/crud/record-actions'

const mocks = vi.hoisted(() => ({
    url: '/admin/products',
    visit: vi.fn(),
    send: vi.fn(),
    remove: vi.fn(),
    errors: {} as Record<string, string>,
}))

vi.mock('@inertiajs/react', async () => {
    const { useRef, useState } = await import('react')
    return {
        Head: () => null,
        Link: (props: ComponentProps<'a'>) => <a {...props} />,
        usePage: () => ({ url: mocks.url }),
        router: { visit: mocks.visit },
        useForm: (initial: Record<string, string>) => {
            const [data, setData] = useState(initial)
            const transform = useRef((value: typeof data): unknown => value)
            return {
                data, errors: mocks.errors, processing: false, isDirty: JSON.stringify(data) !== JSON.stringify(initial),
                setData: (name: string, value: string) => setData((current) => ({ ...current, [name]: value })),
                transform: (callback: typeof transform.current) => { transform.current = callback },
                post: (url: string, options: { onError: () => void }) => mocks.send('post', url, transform.current(data), options),
                patch: (url: string, options: { onError: () => void }) => mocks.send('patch', url, transform.current(data), options),
                delete: mocks.remove,
            }
        },
    }
})

afterEach(() => {
    cleanup()
    vi.clearAllMocks()
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
    vi.useRealTimers()
    mocks.url = '/admin/products'
    mocks.errors = {}
})

const props = {
    columns: [{ name: 'title', label: 'Title', searchable: true, sortable: true }],
    primaryKey: 'id' as const,
    records: [{ id: '9223372036854775807', title: 'Displayed record' }],
    rowActions: [{ show: '/admin/products/1', edit: null, delete: null }],
    actions: { index: '/admin/products', create: null },
    filters: [],
    pagination: { page: 2, perPage: 25, previous: '/admin/products?page=1', next: '/admin/products?page=3' },
}

it('uses server rows and URLs, debounces and cancels superseded searches, and restores controls from history', () => {
    vi.useFakeTimers()
    const page = render(<CrudTable {...props} />)
    const search = screen.getByRole('searchbox')
    expect(screen.getByText('Displayed record')).toBeTruthy()
    expect(screen.queryByRole('link', { name: 'Edit' })).toBeNull()
    expect(screen.queryByRole('link', { name: 'Add record' })).toBeNull()

    fireEvent.change(search, { target: { value: 'first' } })
    act(() => { vi.advanceTimersByTime(249) })
    expect(mocks.visit).not.toHaveBeenCalled()
    act(() => { vi.advanceTimersByTime(1) })
    const cancel = vi.fn()
    mocks.visit.mock.calls[0][1].onCancelToken({ cancel })
    fireEvent.change(search, { target: { value: 'second' } })
    expect(cancel).toHaveBeenCalledOnce()
    act(() => { vi.advanceTimersByTime(250) })
    expect(mocks.visit.mock.calls[1][0]).toBe('/admin/products?q=second&per_page=25')

    fireEvent.click(screen.getByRole('button', { name: 'Title' }))
    expect(mocks.visit.mock.lastCall?.[0]).toContain('sort=title&direction=asc')
    fireEvent.change(screen.getByRole('combobox', { name: 'Filter by' }), { target: { value: 'title' } })
    fireEvent.change(screen.getByRole('textbox', { name: 'Exact value' }), { target: { value: 'Exact' } })
    fireEvent.click(screen.getByRole('button', { name: 'Apply filter' }))
    expect(mocks.visit.mock.lastCall?.[0]).toContain('filter%5Btitle%5D=Exact')
    fireEvent.click(screen.getByRole('button', { name: 'Next' }))
    expect(mocks.visit.mock.lastCall?.[0]).toBe('/admin/products?page=3')

    mocks.url = '/admin/products?q=restored&filter%5Btitle%5D=Kept'
    page.rerender(<CrudTable {...props} />)
    expect((search as HTMLInputElement).value).toBe('restored')
    expect((screen.getByRole('textbox', { name: 'Exact value' }) as HTMLInputElement).value).toBe('Kept')
})

it('renders stored text containing HTML markup as text in the results table', () => {
    const title = '<strong>Displayed record</strong>'
    render(<CrudTable {...props} records={[{ id: '1', title }]} />)

    const cell = screen.getByRole('cell', { name: title })
    expect(cell.textContent).toBe(title)
    expect(cell.querySelector('strong')).toBeNull()
})

it('submits exact values once and keeps the typed input with its accessible validation error', async () => {
    const fields = [
        { name: 'title', label: 'Title', input: 'text', required: true, nullable: false, hasDefault: false, length: 100, choices: [] },
        { name: 'price', label: 'Price', input: 'decimal', required: true, nullable: false, hasDefault: false, length: null, choices: [] },
    ]
    const view = <CrudForm fields={fields} actions={{ index: '/admin/products', save: '/admin/products' }} relations={{}} />
    const page = render(view)
    const title = screen.getByRole('textbox', { name: 'Title' }) as HTMLInputElement
    fireEvent.change(title, { target: { value: 'Retain this value' } })
    fireEvent.change(screen.getByRole('textbox', { name: 'Price' }), { target: { value: '900719925474.1200' } })
    const button = screen.getByRole('button', { name: 'Save record' })
    fireEvent.click(button)
    fireEvent.click(button)
    expect(mocks.send).toHaveBeenCalledTimes(1)
    expect(mocks.send.mock.calls[0].slice(0, 3)).toEqual(['post', '/admin/products', {
        title: 'Retain this value', price: '900719925474.1200',
    }])
    mocks.errors = { title: 'Title already exists.' }
    page.rerender(cloneElement(view))
    act(() => { mocks.send.mock.calls[0][3].onError(); mocks.send.mock.calls[0][3].onFinish() })
    expect(title.value).toBe('Retain this value')
    expect(title.getAttribute('aria-invalid')).toBe('true')
    expect(document.getElementById(title.getAttribute('aria-describedby')!)?.textContent).toBe('Title already exists.')
    await waitFor(() => expect(document.activeElement).toBe(screen.getByRole('alert')))
})

it('asks for confirmation and avoids duplicate delete requests', () => {
    render(<CrudRecordActions actions={{ show: null, edit: null, delete: '/admin/products/1' }} />)
    const trigger = screen.getByRole('button', { name: 'Delete' })
    fireEvent.click(trigger)
    fireEvent.click(screen.getByRole('button', { name: 'Cancel' }))
    expect(mocks.remove).not.toHaveBeenCalled()
    fireEvent.click(trigger)
    const confirm = screen.getByRole('button', { name: 'Delete record' })
    fireEvent.click(confirm)
    fireEvent.click(confirm)
    expect(mocks.remove).toHaveBeenCalledTimes(1)
})

it('limits bulk selection to deletable rows and submits the selected string keys', () => {
    render(<CrudTable {...props}
        records={[...props.records, { id: 'denied', title: 'Denied' }]}
        rowActions={[{ show: null, edit: null, delete: '/admin/products/9223372036854775807' }, props.rowActions[0]]}
        actions={{ ...props.actions, bulkDelete: '/admin/products/bulk-delete' }} />)
    const selected = screen.getByRole('checkbox')
    fireEvent.click(selected)
    fireEvent.click(screen.getByRole('button', { name: 'Delete selected (1)' }))
    fireEvent.click(screen.getByRole('button', { name: 'Delete records' }))
    expect(mocks.visit).toHaveBeenCalledOnce()
    expect(mocks.visit.mock.calls[0]).toEqual(['/admin/products/bulk-delete', expect.objectContaining({
        method: 'post', data: { records: ['9223372036854775807'] },
    })])
})

it('debounces relation lookup and preserves selection when paging', async () => {
    vi.useFakeTimers()
    const fetch = vi.fn()
        .mockResolvedValueOnce({ ok: true, json: async () => ({ values: ['12'], more: true }) })
        .mockResolvedValueOnce({ ok: true, json: async () => ({ values: ['112'], more: false }) })
    vi.stubGlobal('fetch', fetch)
    const fields = [{ name: 'category', label: 'Category', input: 'async-relation-select',
        required: true, nullable: false, hasDefault: false, length: null, choices: [] }]
    render(<CrudForm fields={fields} record={{ category: '12' }} relations={{}}
        relationSearch={{ category: '/relations/category' }} actions={{ index: '/', save: '/1' }} />)
    fireEvent.change(screen.getByRole('searchbox', { name: 'Search Category' }), { target: { value: '12' } })
    await act(() => vi.advanceTimersByTimeAsync(249))
    expect(fetch).not.toHaveBeenCalled()
    await act(() => vi.advanceTimersByTimeAsync(1))
    expect(fetch.mock.calls[0][0]).toBe('/relations/category?q=12&page=1')
    fireEvent.click(screen.getByRole('button', { name: 'Next options' }))
    await act(() => vi.advanceTimersByTimeAsync(250))
    expect(fetch.mock.calls[1][0]).toBe('/relations/category?q=12&page=2')
    expect((screen.getByRole('combobox', { name: 'Category' }) as HTMLSelectElement).value).toBe('12')
})

it('posts upload edits as multipart and keeps existing files when no replacement is selected', async () => {
    const fields = [{ name: 'attachment', label: 'Attachment', input: 'file',
        required: false, nullable: true, hasDefault: false, length: null, choices: [] }]
    render(<CrudForm fields={fields} record={{ attachment: 'lqa/previous.pdf' }}
        relations={{}} actions={{ index: '/', save: '/1' }} />)
    const save = screen.getByRole('button', { name: 'Save record' })
    fireEvent.click(save)
    expect(mocks.send.mock.calls[0]).toEqual(['post', '/1', { _method: 'PATCH' },
        expect.objectContaining({ forceFormData: true })])
    act(() => mocks.send.mock.calls[0][3].onFinish())
    const file = new File(['%PDF-1.4'], 'upload.pdf', { type: 'application/pdf' })
    await act(async () => fireEvent.change(screen.getByLabelText('Attachment'), { target: { files: [file] } }))
    fireEvent.click(save)
    expect(mocks.send.mock.calls[1][2]).toEqual({ _method: 'PATCH', attachment: file })
})
