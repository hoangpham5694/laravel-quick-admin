import * as AlertDialog from '@radix-ui/react-alert-dialog'
import type { ReactElement } from 'react'
import { button, panel } from '@lqa/components/account-fields'

export function ConfirmDialog({ trigger, title, description, action, onConfirm, open, onOpenChange, busy = false, error }: {
    trigger: ReactElement
    title: string
    description: string
    action: string
    onConfirm: () => void
    open: boolean
    onOpenChange: (open: boolean) => void
    busy?: boolean
    error?: string
}) {
    return (
        <AlertDialog.Root open={open} onOpenChange={(next) => { if (!busy) onOpenChange(next) }}>
            <AlertDialog.Trigger asChild>{trigger}</AlertDialog.Trigger>
            <AlertDialog.Portal>
                <AlertDialog.Overlay className="fixed inset-0 z-50 bg-black/50" />
                <AlertDialog.Content className={panel + ' fixed left-1/2 top-1/2 z-50 w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 bg-card shadow-lg'} aria-busy={busy}>
                    <AlertDialog.Title className="text-lg font-semibold">{title}</AlertDialog.Title>
                    <AlertDialog.Description className="text-sm text-muted-foreground">{description}</AlertDialog.Description>
                    {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
                    <div className="flex justify-end gap-2">
                        <AlertDialog.Cancel className={button} disabled={busy}>Cancel</AlertDialog.Cancel>
                        <button type="button" className={button + ' text-destructive'} disabled={busy} onClick={onConfirm}>{action}</button>
                    </div>
                </AlertDialog.Content>
            </AlertDialog.Portal>
        </AlertDialog.Root>
    )
}
