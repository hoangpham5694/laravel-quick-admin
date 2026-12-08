import { DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors } from '@dnd-kit/core'
import { SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import { GripVertical } from 'lucide-react'
import type { ReactNode } from 'react'
import { button } from '@lqa/components/account-fields'

type MenuTreeItem = { id: number; parent_id: number | null; title: string }
export type TreeRow<T extends MenuTreeItem> = { item: T; level: number; position: number; count: number }

export function treeRows<T extends MenuTreeItem>(items: T[]): TreeRow<T>[] {
    const children = new Map<number | null, T[]>()
    for (const item of items) {
        const group = children.get(item.parent_id) ?? []
        group.push(item)
        children.set(item.parent_id, group)
    }
    function walk(parent: number | null, level: number): TreeRow<T>[] {
        const siblings = children.get(parent) ?? []
        return siblings.flatMap((item, position) => [
            { item, position, level, count: siblings.length },
            ...walk(item.id, level + 1),
        ])
    }
    return walk(null, 0)
}

function SortableMenuRow({ row, disabled, children }: { row: TreeRow<MenuTreeItem>; disabled: boolean; children: ReactNode }) {
    const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition } = useSortable({
        id: row.item.id,
        disabled,
    })

    return (
        <li ref={setNodeRef} style={{ paddingInlineStart: Math.min(row.level, 8) * 12, transform: CSS.Transform.toString(transform), transition }}
            className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-1 py-2 last:border-0">
            <button type="button" className={button + ' touch-none'} ref={setActivatorNodeRef} {...attributes} {...listeners}
                disabled={disabled} aria-label={'Drag ' + row.item.title}><GripVertical size={16} aria-hidden="true" /></button>
            {children}
        </li>
    )
}

export function SortableMenuTree<T extends MenuTreeItem>({ items, disabled = false, onMove, renderItem }: {
    items: T[]
    disabled?: boolean
    onMove: (id: number, parent: number | null, position: number) => void
    renderItem?: (item: T) => ReactNode
}) {
    const rows = treeRows(items)
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    )

    return (
        <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={({ active, over }) => {
            if (!over || active.id === over.id || disabled) return
            const source = rows.find(({ item }) => item.id === active.id)
            const target = rows.find(({ item }) => item.id === over.id)
            if (!source || !target) return
            let parent = target.item.parent_id
            while (parent !== null) {
                if (parent === source.item.id) return
                parent = items.find((item) => item.id === parent)?.parent_id ?? null
            }
            onMove(source.item.id, target.item.parent_id, target.position)
        }}>
            <SortableContext items={rows.map(({ item }) => item.id)} strategy={verticalListSortingStrategy}>
                <ul className="grid gap-1">
                    {rows.map((row) => {
                        const { item, position, count } = row
                        return (
                            <SortableMenuRow key={item.id} row={row} disabled={disabled}>
                                {renderItem ? renderItem(item) : <span className="mr-auto text-sm font-medium">{item.title}</span>}
                                <div className="flex gap-1">
                                    <button type="button" className={button} aria-label={'Move ' + item.title + ' up'}
                                        disabled={disabled || position === 0} onClick={() => onMove(item.id, item.parent_id, position - 1)}>↑</button>
                                    <button type="button" className={button} aria-label={'Move ' + item.title + ' down'}
                                        disabled={disabled || position + 1 === count} onClick={() => onMove(item.id, item.parent_id, position + 1)}>↓</button>
                                </div>
                            </SortableMenuRow>
                        )
                    })}
                </ul>
            </SortableContext>
        </DndContext>
    )
}
