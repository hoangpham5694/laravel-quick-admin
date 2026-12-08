import { flexRender, type Cell, type Table } from '@tanstack/react-table'
import { useVirtualizer } from '@tanstack/react-virtual'
import { useRef, type ReactNode } from 'react'

export function DataTable<T>({ table, label, empty, loading = false, virtualize = false, rowHeader, onSort, renderCell }: {
    table: Table<T>
    label: string
    empty: string
    loading?: boolean
    virtualize?: boolean
    rowHeader?: string
    onSort?: (column: string, direction: 'asc' | 'desc') => void
    renderCell?: (cell: Cell<T, unknown>) => ReactNode
}) {
    const rows = table.getRowModel().rows
    const scrollArea = useRef<HTMLDivElement>(null)
    const virtual = useVirtualizer({
        count: rows.length,
        getScrollElement: () => scrollArea.current,
        getItemKey: (index) => rows[index].id,
        estimateSize: () => 64,
        overscan: 8,
        enabled: virtualize,
    })
    const visible = virtual.getVirtualItems()
    const before = visible[0]?.start ?? 0
    const after = visible.length ? virtual.getTotalSize() - (visible.at(-1)?.end ?? 0) : 0
    const colSpan = table.getVisibleLeafColumns().length

    return (
        <div ref={scrollArea} className={'overflow-x-auto rounded-xl border border-border bg-card' + (virtualize ? ' max-h-[65vh] overflow-y-auto' : '')} aria-busy={loading}>
            <table aria-label={label} className="w-full text-left text-sm">
                <thead className="border-b border-border text-muted-foreground">
                    {table.getHeaderGroups().map((group) => (
                        <tr key={group.id}>
                            {group.headers.map((header) => {
                                const direction = header.column.getIsSorted()
                                const content = flexRender(header.column.columnDef.header, header.getContext())
                                return <th key={header.id} scope="col" className="px-4 py-3"
                                    aria-sort={header.column.getCanSort() ? direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : 'none' : undefined}>
                                    {onSort && header.column.getCanSort()
                                        ? <button type="button" onClick={() => onSort(header.column.id, direction === 'asc' ? 'desc' : 'asc')}>
                                            {content}<span aria-hidden="true"> {direction === 'asc' ? '↑' : direction === 'desc' ? '↓' : '↕'}</span>
                                        </button>
                                        : content}
                                </th>
                            })}
                        </tr>
                    ))}
                </thead>
                <tbody className="divide-y divide-border">
                    {before > 0 && <tr aria-hidden="true"><td colSpan={colSpan} style={{ height: before, padding: 0 }} /></tr>}
                    {(virtualize && visible.length ? visible.map(({ index }) => rows[index]) : rows).map((row) => (
                        <tr key={row.id} data-index={row.index} ref={virtualize ? virtual.measureElement : undefined}>
                            {row.getVisibleCells().map((cell) => {
                                const content = renderCell ? renderCell(cell) : flexRender(cell.column.columnDef.cell, cell.getContext())
                                return cell.column.id === rowHeader
                                    ? <th key={cell.id} scope="row" className="max-w-xs break-words px-4 py-3 font-medium">{content}</th>
                                    : <td key={cell.id} className="max-w-xs break-words px-4 py-3">{content}</td>
                            })}
                        </tr>
                    ))}
                    {after > 0 && <tr aria-hidden="true"><td colSpan={colSpan} style={{ height: after, padding: 0 }} /></tr>}
                    {!rows.length && <tr><td colSpan={colSpan} className="px-4 py-8 text-center">{empty}</td></tr>}
                </tbody>
            </table>
        </div>
    )
}
