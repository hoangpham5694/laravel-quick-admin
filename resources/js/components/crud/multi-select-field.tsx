import { Command } from 'cmdk'
import { Check } from 'lucide-react'
import { button } from '@lqa/components/account-fields'
import { control } from './types'

export function MultiSelectField({ label, value, choices, invalid, describedBy, onChange }: {
    label: string; value: string; choices: readonly (string | number)[]
    invalid: boolean; describedBy?: string; onChange: (value: string) => void
}) {
    const parsed: unknown = value ? JSON.parse(value) : []
    const selected = Array.isArray(parsed) ? parsed.filter((item): item is string => typeof item === 'string') : []
    const options = [...new Set([...choices.map(String), ...selected])]
    const toggle = (item: string) => onChange(JSON.stringify(
        selected.includes(item) ? selected.filter((current) => current !== item) : [...selected, item],
    ))
    return <div className={control}>
        <div className="flex flex-wrap gap-1">
            {selected.map((item) => <button type="button" key={item} className={button}
                aria-label={'Remove ' + item} onClick={() => toggle(item)}>{item} ×</button>)}
        </div>
        <Command label={label}>
            <Command.Input aria-invalid={invalid} aria-describedby={describedBy}
                className="min-h-9 w-full outline-none" placeholder="Find a choice" />
            <Command.List className="max-h-36 overflow-auto">
                <Command.Empty className="text-muted-foreground">No choices found.</Command.Empty>
                {options.map((item) => <Command.Item key={item} value={item} onSelect={() => toggle(item)}
                    className="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 aria-selected:bg-accent">
                    <Check size={14} className={selected.includes(item) ? '' : 'invisible'} aria-hidden="true" />
                    {item}<span className="sr-only">{selected.includes(item) ? ' (selected)' : ''}</span>
                </Command.Item>)}
            </Command.List>
        </Command>
    </div>
}
