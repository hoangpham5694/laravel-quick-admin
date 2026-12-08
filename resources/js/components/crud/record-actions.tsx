import { Link, useForm } from '@inertiajs/react'
import { useRef, useState } from 'react'
import { button } from '@lqa/components/account-fields'
import { ConfirmDialog } from '@lqa/components/ui/confirm-dialog'
import type { RecordActions } from './types'

export function CrudRecordActions({ actions, hideShow, beforeNavigate }: {
    actions: RecordActions
    hideShow?: boolean
    beforeNavigate?: () => void
}) {
    const removal = useForm<Record<string, never>>({})
    const busy = useRef(false)
    const [open, setOpen] = useState(false)

    function remove(url: string) {
        if (busy.current || removal.processing) return

        busy.current = true
        beforeNavigate?.()
        removal.delete(url, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
            onFinish: () => { busy.current = false },
        })
    }

    return (
        <div className="flex flex-wrap items-center gap-2">
            {actions.show && !hideShow && <Link className={button} href={actions.show} onClick={beforeNavigate}>View</Link>}
            {actions.edit && <Link className={button} href={actions.edit} onClick={beforeNavigate}>Edit</Link>}
            {actions.delete && <ConfirmDialog
                trigger={<button type="button" className={button} disabled={removal.processing}>Delete</button>}
                title="Delete this record?"
                description="This record will be permanently deleted."
                action="Delete record"
                open={open}
                onOpenChange={setOpen}
                onConfirm={() => { if (actions.delete) remove(actions.delete) }}
                busy={removal.processing}
                error={removal.errors.record}
            />}
        </div>
    )
}
