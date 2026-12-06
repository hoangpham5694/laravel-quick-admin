export type CrudColumn = { name: string; label: string; sortable: boolean; searchable: boolean }
export type CrudField = {
    name: string
    label: string
    input: string
    nullable: boolean
    required: boolean
    hasDefault: boolean
    length: number | null
    choices: readonly (number | string)[]
}
export type RecordActions = { show: string | null; edit: string | null; delete: string | null }
export type CrudFilters = {
    q?: string | null
    sort?: string | null
    direction?: 'asc' | 'desc' | null
    per_page?: number | string | null
    filter?: Record<string, string | null> | []
}
export type CrudIndexProps<T> = {
    records: T[]
    rowActions: RecordActions[]
    actions: { index: string; create: string | null; bulkDelete?: string }
    pagination: { page: number; perPage: number; previous: string | null; next: string | null }
    filters: CrudFilters
}
export type CrudFormProps<T> = {
    record?: T
    actions: { index: string | null; save: string }
    relations: Record<string, string[]>
    relationSearch?: Record<string, string>
}

export const control = 'min-h-9 rounded-md border border-border bg-background px-3 py-2 text-sm'

export function displayValue(value: unknown): string {
    if (value === null || value === undefined) return '—'
    if (typeof value === 'boolean') return value ? 'Yes' : 'No'
    if (typeof value === 'object') return JSON.stringify(value)
    return String(value)
}
