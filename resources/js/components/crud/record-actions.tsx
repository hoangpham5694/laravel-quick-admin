import { Link, useForm } from '@inertiajs/react'
import { useRef } from 'react'
import { button } from '@lqa/components/account-fields'
import type { RecordActions } from './types'

export function CrudRecordActions({ actions, hideShow, beforeNavigate }: {
    actions: RecordActions
    hideShow?: boolean
    beforeNavigate?: () => void
}) {
    const removal = useForm<Record<string, never>>({})
    const busy = useRef(false)

    function remove(url: string) {
        if (busy.current || removal.processing || !window.confirm('Delete this record?')) return

        busy.current = true
        beforeNavigate?.()
        removal.delete(url, {
            preserveScroll: true,
            onFinish: () => { busy.current = false },
        })
    }

    return (
        <div className="flex flex-wrap items-center gap-2">
            {actions.show && !hideShow && <Link className={button} href={actions.show} onClick={beforeNavigate}>View</Link>}
            {actions.edit && <Link className={button} href={actions.edit} onClick={beforeNavigate}>Edit</Link>}
            {actions.delete && <button type="button" className={button} disabled={removal.processing}
                onClick={() => { if (actions.delete) remove(actions.delete) }}>Delete</button>}
            {removal.errors.record && <p role="alert" className="text-sm text-destructive">{removal.errors.record}</p>}
        </div>
    )
}
