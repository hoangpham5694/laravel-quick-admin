import { Link, router, usePage } from '@inertiajs/react'
import { flexRender, getCoreRowModel, useReactTable, type ColumnDef, type SortingState } from '@tanstack/react-table'
import { useEffect, useId, useMemo, useRef, useState } from 'react'
import { button, primary } from '@lqa/components/account-fields'
import { CrudRecordActions } from './record-actions'
import { control, displayValue, type CrudColumn, type CrudIndexProps } from './types'

function listUrl(base: string, values: {
    q: string; sort: string; direction: string; perPage: number; field: string; value: string
}, filters: Record<string, string | null>) {
    const url = new URL(base, window.location.origin)
    for (const key of [...url.searchParams.keys()]) {
        if (['page', 'q', 'sort', 'direction', 'per_page'].includes(key) || key.startsWith('filter[')) url.searchParams.delete(key)
    }
    if (values.q.trim()) url.searchParams.set('q', values.q.trim())
    if (values.sort) {
        url.searchParams.set('sort', values.sort)
        url.searchParams.set('direction', values.direction)
    }
    url.searchParams.set('per_page', String(values.perPage))
    const merged = { ...filters }
    if (values.field !== '') merged[values.field] = values.value
    for (const [field, filter] of Object.entries(merged)) {
        if (filter !== null && filter !== '') url.searchParams.set('filter[' + field + ']', filter)
    }

    return url.pathname + url.search
}

export function CrudTable<T extends object>({ columns, primaryKey, records, rowActions, actions, pagination, filters: inputFilters }: CrudIndexProps<T> & {
    columns: readonly CrudColumn[]
    primaryKey: keyof T & string
}) {
    const filters = Array.isArray(inputFilters) ? {} : inputFilters
    const { url } = usePage()
    const controls = useId()
    const serverFilters = (filters.filter ?? {}) as Record<string, string | null>
    const initialField = Object.keys(serverFilters)[0] ?? ''
    const [search, setSearch] = useState(filters.q ?? '')
    const [filterField, setFilterField] = useState(initialField)
    const [filterValue, setFilterValue] = useState(serverFilters[initialField] ?? '')
    const [loading, setLoading] = useState(false)
    const [error, setError] = useState('')
    const [selection, setSelection] = useState<string[]>([])
    const [deleting, setDeleting] = useState(false)
    const deletingRef = useRef(false)
    const visit = useRef<{ token?: { cancel: () => void }; timer?: number; id: number }>({ id: 0 })

    function cancelPending() {
        const state = visit.current
        state.id++
        window.clearTimeout(state.timer)
        state.token?.cancel()
        state.token = undefined
    }

    useEffect(() => {
        cancelPending()
        setLoading(false)
        setSelection([])
        const params = new URL(url, window.location.origin).searchParams
        setSearch(params.get('q') ?? '')
        const field = [...params.keys()].find((name) => /^filter\[.+\]$/.test(name))
        setFilterField(field?.slice(7, -1) ?? '')
        setFilterValue(field ? params.get(field) ?? '' : '')
        return cancelPending
    }, [url])

    function go(href: string, replace = false) {
        cancelPending()
        const id = visit.current.id
        setError('')
        setLoading(true)
        router.visit(href, {
            method: 'get', replace, preserveState: true, preserveScroll: true,
            onCancelToken: (token) => { if (visit.current.id === id) visit.current.token = token; else token.cancel() },
            onError: (errors) => {
                if (visit.current.id === id) setError(Object.values(errors).flat()[0] ?? 'Could not load records.')
            },
            onFinish: () => { if (visit.current.id === id) setLoading(false) },
        })
    }

    function deleteSelected() {
        if (!actions.bulkDelete || deletingRef.current || !selection.length
            || !window.confirm('Delete the selected records?')) return
        deletingRef.current = true
        cancelPending()
        setLoading(false)
        setDeleting(true)
        setError('')
        router.visit(actions.bulkDelete, {
            method: 'post', data: { records: selection }, preserveScroll: true,
            onSuccess: () => setSelection([]),
            onError: (errors) => setError(Object.values(errors).flat()[0] ?? 'Could not delete selected records.'),
            onFinish: () => {
                deletingRef.current = false
                setDeleting(false)
            },
        })
    }

    function address(overrides: Partial<Parameters<typeof listUrl>[1]> = {}, activeFilters = serverFilters) {
        return listUrl(actions.index, {
            q: search, sort: filters.sort ?? '', direction: filters.direction ?? 'asc',
            perPage: pagination.perPage, field: '', value: '', ...overrides,
        }, activeFilters)
    }

    const definitions: ColumnDef<T>[] = useMemo(() => columns.map((column) => ({
        id: column.name,
        accessorFn: (record) => record[column.name as keyof T],
        header: column.label,
        enableSorting: column.sortable,
        cell: (cell) => displayValue(cell.getValue()),
    })), [columns])

    const sorting: SortingState = filters.sort ? [{ id: filters.sort, desc: filters.direction === 'desc' }] : []
    const table = useReactTable({
        data: records,
        columns: definitions,
        getCoreRowModel: getCoreRowModel(),
        getRowId: (record) => String(record[primaryKey]),
        state: { sorting, pagination: { pageIndex: pagination.page - 1, pageSize: pagination.perPage } },
        manualSorting: true, manualFiltering: true, manualPagination: true,
    })

    return (
        <div className="grid gap-4">
            <div className="flex flex-wrap items-end gap-3">
                {columns.some(({ searchable }) => searchable) && <label className="grid gap-1 text-sm">
                    Search
                    <input className={control} type="search" value={search} maxLength={200} onChange={(event) => {
                        const q = event.target.value
                        cancelPending()
                        setLoading(false)
                        setSearch(q)
                        visit.current.timer = window.setTimeout(() => go(address({ q }), true), 250)
                    }} />
                </label>}
                <form aria-label="Filter records" className="flex flex-wrap items-end gap-2" onSubmit={(event) => {
                    event.preventDefault()
                    go(address({ field: filterField, value: filterValue }), false)
                }}>
                    <label className="grid gap-1 text-sm">Filter by
                        <select className={control} value={filterField} onChange={(event) => setFilterField(event.target.value)}>
                            <option value="">Choose a field</option>
                            {columns.filter(({ sortable }) => sortable).map((column) =>
                                <option key={column.name} value={column.name}>{column.label}</option>)}
                        </select>
                    </label>
                    <label className="grid gap-1 text-sm">Exact value
                        <input className={control} value={filterValue} maxLength={255} onChange={(event) => setFilterValue(event.target.value)} />
                    </label>
                    <button className={button} disabled={!filterField}>Apply filter</button>
                    {Object.keys(serverFilters).length > 0 && <button type="button" className={button}
                        onClick={() => { setFilterField(''); setFilterValue(''); go(address({}, {})) }}>Clear filters</button>}
                </form>
                <label className="grid gap-1 text-sm">Rows per page
                    <select className={control} value={pagination.perPage}
                        onChange={(event) => go(address({ perPage: Number(event.target.value) }))}>
                        {[...new Set([10, 25, 50, 100, pagination.perPage])].sort((a, b) => a - b)
                            .map((size) => <option key={size} value={size}>{size}</option>)}
                    </select>
                </label>
                {actions.bulkDelete && <button type="button" className={button}
                    disabled={deleting || !selection.length} onClick={deleteSelected}>
                    {deleting ? 'Deleting…' : 'Delete selected (' + selection.length + ')'}
                </button>}
                {actions.create && <Link href={actions.create} className={primary + ' ml-auto'} onClick={cancelPending}>Add record</Link>}
            </div>
            {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
            {loading && <p role="status" className="text-sm text-muted-foreground">Loading records…</p>}
            <div className="overflow-x-auto rounded-xl border border-border bg-card" aria-busy={loading}>
                <table aria-label="Records" className="w-full text-left text-sm">
                    <thead className="border-b border-border text-muted-foreground">
                        {table.getHeaderGroups().map((group) => (
                            <tr key={group.id}>
                                {actions.bulkDelete && <th scope="col" className="px-4 py-3">Select</th>}
                                {group.headers.map((header) => {
                                    const direction = header.column.getIsSorted()
                                    return <th key={header.id} scope="col" className="px-4 py-3"
                                        aria-sort={header.column.getCanSort() ? direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : 'none' : undefined}>
                                        {header.column.getCanSort()
                                            ? <button type="button" onClick={() => go(address({
                                                sort: header.column.id, direction: direction === 'asc' ? 'desc' : 'asc',
                                            }))}>
                                                {flexRender(header.column.columnDef.header, header.getContext())}
                                                <span aria-hidden="true"> {direction === 'asc' ? '↑' : direction === 'desc' ? '↓' : '↕'}</span>
                                            </button>
                                            : flexRender(header.column.columnDef.header, header.getContext())}
                                    </th>
                                })}
                                <th scope="col" className="px-4 py-3">Actions</th>
                            </tr>
                        ))}
                    </thead>
                    <tbody className="divide-y divide-border">
                        {table.getRowModel().rows.map((row) => (
                            <tr key={row.id}>
                                {actions.bulkDelete && <td className="px-4 py-3">{rowActions[row.index]?.delete &&
                                    <input type="checkbox" aria-label={'Select record ' + row.id}
                                        checked={selection.includes(row.id)}
                                        disabled={deleting || (selection.length >= 50 && !selection.includes(row.id))}
                                        onChange={(event) => {
                                            const checked = event.target.checked
                                            setSelection((items) => checked ? [...items, row.id] : items.filter((id) => id !== row.id))
                                        }} />}</td>}
                                {row.getVisibleCells().map((cell) =>
                                    <td key={cell.id} className="max-w-xs break-words px-4 py-3">{flexRender(cell.column.columnDef.cell, cell.getContext())}</td>)}
                                <td className="px-4 py-3">{rowActions[row.index] && <CrudRecordActions actions={rowActions[row.index]} beforeNavigate={cancelPending} />}</td>
                            </tr>
                        ))}
                        {!records.length && <tr><td colSpan={columns.length + (actions.bulkDelete ? 2 : 1)} className="px-4 py-8 text-center">No records found.</td></tr>}
                    </tbody>
                </table>
            </div>
            <nav aria-label="Record pages" className="flex items-center gap-3 text-sm" id={controls}>
                {pagination.previous && <button type="button" className={button}
                    onClick={() => { if (pagination.previous) go(pagination.previous) }}>Previous</button>}
                <span>Page {pagination.page}</span>
                {pagination.next && <button type="button" className={button}
                    onClick={() => { if (pagination.next) go(pagination.next) }}>Next</button>}
            </nav>
        </div>
    )
}
