import * as Dialog from '@radix-ui/react-dialog'
import { CalendarDays } from 'lucide-react'
import { DayPicker } from 'react-day-picker'
import { useState, type ComponentProps } from 'react'
import { button, panel } from '@lqa/components/account-fields'
import 'react-day-picker/style.css'

function dateString(date: Date) {
    return [date.getFullYear(), date.getMonth() + 1, date.getDate()]
        .map((part, index) => String(part).padStart(index === 0 ? 4 : 2, '0')).join('-')
}

export function DateField({ value, type, onValueChange, ...props }: Omit<ComponentProps<'input'>, 'onChange' | 'value'> & {
    value: string
    onValueChange: (value: string) => void
}) {
    const [open, setOpen] = useState(false)
    const selected = value ? new Date(value.slice(0, 10) + 'T12:00:00') : undefined

    return (
        <div className="flex items-center gap-2">
            <input {...props} value={value} type={type} onChange={(event) => onValueChange(event.target.value)} />
            <Dialog.Root open={open} onOpenChange={setOpen}>
                <Dialog.Trigger asChild>
                    <button type="button" className={button} aria-label="Open calendar"><CalendarDays size={18} /></button>
                </Dialog.Trigger>
                <Dialog.Portal>
                    <Dialog.Overlay className="fixed inset-0 z-50 bg-black/40" />
                    <Dialog.Content className={panel + ' fixed left-1/2 top-1/2 z-50 max-h-[90dvh] -translate-x-1/2 -translate-y-1/2 overflow-auto bg-card'} aria-describedby={undefined}>
                        <Dialog.Title className="text-sm font-semibold">Choose a date</Dialog.Title>
                        <DayPicker mode="single" autoFocus selected={selected} defaultMonth={selected}
                            onSelect={(next) => {
                                const time = type === 'datetime-local' ? value.slice(10) || 'T00:00' : ''
                                onValueChange(next ? dateString(next) + time : '')
                                setOpen(false)
                            }} />
                        <Dialog.Close className={button}>Close</Dialog.Close>
                    </Dialog.Content>
                </Dialog.Portal>
            </Dialog.Root>
        </div>
    )
}
