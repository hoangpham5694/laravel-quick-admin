import type { ComponentProps } from 'react'

export type AdminAccount = {
    id: number
    first_name: string
    last_name: string
    email: string
    is_super_user: boolean
}

export const panel = 'grid gap-4 rounded-xl border border-border bg-card p-5 sm:p-6'
export const button = 'inline-flex min-h-9 items-center justify-center rounded-md border border-border px-3 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50'
export const primary = 'inline-flex min-h-9 items-center justify-center rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50'

export function AccountField({ label, error, id, ...input }: ComponentProps<'input'> & {
    id: string
    label: string
    error?: string
}) {
    return (
        <div className="grid gap-1.5">
            <label htmlFor={id} className="text-sm font-medium">{label}</label>
            <input {...input} id={id} aria-invalid={Boolean(error)} aria-describedby={error ? id + '-error' : undefined}
                className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm" />
            {error && <p id={id + '-error'} role="alert" className="text-sm text-destructive">{error}</p>}
        </div>
    )
}
