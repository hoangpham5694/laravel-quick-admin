import * as Select from '@radix-ui/react-select'
import { Check, ChevronDown, ChevronUp } from 'lucide-react'

type Option = { value: string; label: string; disabled?: boolean }

const itemClass = 'relative flex cursor-default select-none items-center rounded-sm py-1.5 pl-2 pr-8 text-sm outline-none data-[highlighted]:bg-accent data-[highlighted]:text-accent-foreground data-[disabled]:opacity-50'

export function SelectField({ id, name, value, options, required, invalid, describedBy, onChange, placeholder = 'Choose a value', allowClear = true }: {
    id: string
    name: string
    value: string
    options: Option[]
    required: boolean
    invalid: boolean
    describedBy?: string
    placeholder?: string
    allowClear?: boolean
    onChange: (value: string) => void
}) {
    return (
        <Select.Root name={name} required={required} value={value ? 'value:' + value : ''}
            onValueChange={(next) => onChange(next === 'clear' ? '' : next.slice('value:'.length))}>
            <Select.Trigger id={id} aria-invalid={invalid} aria-describedby={describedBy}
                className="flex h-9 w-full min-w-[120px] items-center justify-between gap-2 rounded-md border border-border bg-background px-3 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring aria-invalid:border-destructive data-[placeholder]:text-muted-foreground sm:w-auto">
                <Select.Value placeholder={placeholder} />
                <Select.Icon asChild><ChevronDown size={16} className="shrink-0 opacity-60" aria-hidden="true" /></Select.Icon>
            </Select.Trigger>
            <Select.Portal>
                <Select.Content position="item-aligned" className="z-50 max-h-[var(--radix-select-content-available-height)] overflow-hidden rounded-md border border-border bg-card text-foreground shadow-md">
                    <Select.ScrollUpButton className="flex justify-center py-1"><ChevronUp size={16} /></Select.ScrollUpButton>
                    <Select.Viewport className="min-w-[var(--radix-select-trigger-width)] p-1">
                        {allowClear && <Select.Item value="clear" className={itemClass}><Select.ItemText>{placeholder}</Select.ItemText></Select.Item>}
                        {options.filter((option) => option.value !== '').map((option) => (
                            <Select.Item key={option.value} value={'value:' + option.value} disabled={option.disabled} className={itemClass}>
                                <Select.ItemText>{option.label}</Select.ItemText>
                                <Select.ItemIndicator className="absolute right-2"><Check size={16} aria-hidden="true" /></Select.ItemIndicator>
                            </Select.Item>
                        ))}
                    </Select.Viewport>
                    <Select.ScrollDownButton className="flex justify-center py-1"><ChevronDown size={16} /></Select.ScrollDownButton>
                </Select.Content>
            </Select.Portal>
        </Select.Root>
    )
}
