import { Link, useForm } from '@inertiajs/react'
import { useEffect, useId, useRef } from 'react'
import { button, panel, primary } from '@lqa/components/account-fields'
import { control, type CrudField, type CrudFormProps } from './types'

type Input = Record<string, string>

function initialValue(field: CrudField, value: unknown): string {
    if (value === null || value === undefined) return ''
    if (field.input === 'json') return JSON.stringify(value, null, 2)
    if (field.input === 'datetime') return String(value).replace(/Z$/, '').slice(0, 23)

    return String(value)
}

export function CrudForm<T extends object>({ fields, record, actions, relations }: CrudFormProps<T> & { fields: readonly CrudField[] }) {
    const editing = record !== undefined
    const defaults: Input = Object.fromEntries(fields.map((field) => [field.name, initialValue(field, record?.[field.name as keyof T])]))
    const form = useForm<Input>(defaults)
    const prefix = useId()
    const errorSummary = useRef<HTMLParagraphElement>(null)
    const submitting = useRef(false)

    useEffect(() => {
        if (!form.isDirty) return
        function warn(event: BeforeUnloadEvent) {
            if (!submitting.current) event.preventDefault()
        }
        window.addEventListener('beforeunload', warn)
        return () => window.removeEventListener('beforeunload', warn)
    }, [form.isDirty])

    return (
        <form className={panel} aria-busy={form.processing} noValidate onSubmit={(event) => {
            event.preventDefault()
            if (form.processing || submitting.current) return
            submitting.current = true
            form.transform((data) => Object.fromEntries(fields.flatMap<[string, string | boolean | null]>((field) => {
                const value = data[field.name]
                if ((editing && defaults[field.name] === value) || (!editing && value === '' && field.hasDefault)) return []
                if (value === '' && field.nullable) return [[field.name, null]]
                if (field.input === 'switch' && value !== '') return [[field.name, value === 'true']]
                if (field.input === 'datetime' && value !== '') return [[field.name, (value.length === 16 ? value + ':00' : value) + 'Z']]
                if (field.input === 'time' && value.length === 5) return [[field.name, value + ':00']]
                return [[field.name, value]]
            })))
            const options = {
                onError: () => requestAnimationFrame(() => errorSummary.current?.focus()),
                onFinish: () => { submitting.current = false },
            }
            if (editing) form.patch(actions.save, options)
            else form.post(actions.save, options)
        }}>
            {Object.keys(form.errors).length > 0 && <p ref={errorSummary} tabIndex={-1} role="alert" className="text-sm text-destructive">
                {form.errors.record ?? 'Check the highlighted fields.'}
            </p>}
            {fields.map((field) => {
                const id = prefix + '-' + field.name
                const error = form.errors[field.name]
                const value = form.data[field.name]
                const relation = field.input === 'relation-select'
                const available = relations[field.name] ?? []
                const props = {
                    id, value, className: control + ' w-full',
                    required: field.required && !editing,
                    'aria-invalid': Boolean(error),
                    'aria-describedby': error ? id + '-error' : undefined,
                }
                const type = field.input === 'datetime' ? 'datetime-local'
                    : ['date', 'time', 'number'].includes(field.input) ? field.input : 'text'

                return (
                    <div key={field.name} className="grid gap-1.5">
                        <label htmlFor={id} className="text-sm font-medium">{field.label}{field.input === 'datetime' ? ' (UTC)' : ''}</label>
                        {relation || field.input === 'select' || field.input === 'switch' ? (
                            <select {...props} onChange={(event) => form.setData(field.name, event.target.value)}>
                                <option value="">Choose a value</option>
                                {relation && value && !available.includes(value) && <option value={value} disabled>{value} (current)</option>}
                                {(relation ? available : field.input === 'switch' ? ['true', 'false'] : field.choices)
                                    .map((option) => <option key={option} value={option}>
                                        {field.input === 'switch' ? option === 'true' ? 'Yes' : 'No' : option}
                                    </option>)}
                            </select>
                        ) : field.input === 'textarea' || field.input === 'json' ? (
                            <textarea {...props} rows={4} onChange={(event) => form.setData(field.name, event.target.value)} />
                        ) : (
                            <input {...props} type={type} maxLength={field.length ?? undefined}
                                inputMode={field.input === 'decimal' ? 'decimal' : field.input === 'integer' ? 'numeric' : undefined}
                                step={type === 'time' ? 1 : type === 'datetime-local' ? 0.001 : type === 'number' ? 'any' : undefined}
                                onChange={(event) => form.setData(field.name, event.target.value)} />
                        )}
                        {error && <p id={id + '-error'} className="text-sm text-destructive">{error}</p>}
                    </div>
                )
            })}
            <div className="flex gap-2">
                <button className={primary} disabled={form.processing}>{form.processing ? 'Saving…' : 'Save record'}</button>
                {actions.index && <Link href={actions.index} className={button} onClick={(event) => {
                    if (form.isDirty && !window.confirm('Discard unsaved changes?')) event.preventDefault()
                }}>Cancel</Link>}
            </div>
        </form>
    )
}
