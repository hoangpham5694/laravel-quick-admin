import * as Dialog from '@radix-ui/react-dialog'
import { router } from '@inertiajs/react'
import { Command } from 'cmdk'
import { Search, X } from 'lucide-react'
import { useEffect, useRef, useState, type ReactNode } from 'react'

export type SearchSettings = { url: string; minLength: number; maxLength: number }
type Result = { title: string; description: string | null; url: string; provider_label: string }
type Destination = { label: string; href: string; internal: boolean; icon: ReactNode; detail?: string }

const optionClass = 'block w-full cursor-pointer rounded-md px-3 py-2 text-sm hover:bg-accent aria-selected:bg-accent focus-visible:outline-2 focus-visible:outline-ring'

function PaletteOptions({ destinations, search, close }: {
    destinations: Destination[]; search?: SearchSettings | null; close: () => void
}) {
    const [query, setQuery] = useState('')
    const [response, setResponse] = useState<{ key: string; results: Result[]; failed: boolean }>()
    const term = query.trim()
    const endpoint = search?.url
    const enabled = Boolean(endpoint && term.length >= (search?.minLength ?? 2))
    const key = enabled ? endpoint + '?' + new URLSearchParams({ q: term }) : ''
    const current = response?.key === key ? response : undefined

    useEffect(() => {
        if (!key) return

        const controller = new AbortController()
        const timer = window.setTimeout(async () => {
            try {
                const request = await fetch(key, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                })
                if (!request.ok) throw new Error('Search unavailable')
                const data: { query: string; results: Result[] } = await request.json()
                if (!controller.signal.aborted && data.query === term) {
                    setResponse({ key, results: data.results, failed: false })
                }
            } catch {
                if (!controller.signal.aborted) setResponse({ key, results: [], failed: true })
            }
        }, 250)

        return () => {
            window.clearTimeout(timer)
            controller.abort()
        }
    }, [key, term])

    const items: Destination[] = [
        ...destinations.filter(({ label }) => label.toLowerCase().includes(term.toLowerCase())),
        ...(current?.results ?? []).map((result) => ({
            label: result.title,
            href: result.url,
            internal: false,
            icon: <Search size={16} aria-hidden="true" />,
            detail: [result.provider_label, result.description].filter(Boolean).join(' · '),
        })),
    ]
    return (
        <Command label="Filter destinations" shouldFilter={false} loop>
            <Command.Input autoFocus aria-label="Filter destinations"
                placeholder="Find a destination or record" maxLength={search?.maxLength}
                value={query} onValueChange={(next) => {
                    if (next.trim() !== term) setResponse(undefined)
                    setQuery(next)
                }}
                className="my-3 w-full rounded-md border border-border bg-background px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-ring" />
            {enabled && !current && <p role="status" className="px-3 py-2 text-sm text-muted-foreground">Searching…</p>}
            {current?.failed && <p role="status" className="px-3 py-2 text-sm text-destructive">Search is unavailable. Try again.</p>}
            {items.length === 0 && (!enabled || (current && !current.failed))
                && <p className="px-3 py-2 text-sm text-muted-foreground" role="status">No destinations found.</p>}
            <Command.List label="Search results" className="max-h-[min(20rem,50vh)] overflow-y-auto">
                {items.map(({ label, href, internal, icon, detail }, index) => (
                    <Command.Item key={href + ':' + index} value={href + ':' + index} asChild
                        onSelect={() => {
                            close()
                            if (internal) router.visit(href)
                            else window.location.assign(href)
                        }}>
                        <a href={href} className={optionClass} onClick={(event) => event.preventDefault()}>
                            <span className="flex items-start gap-2">
                                {icon}
                                <span className="min-w-0 break-words">
                                    {label}
                                    {detail && <span className="block text-xs text-muted-foreground">{detail}</span>}
                                </span>
                            </span>
                        </a>
                    </Command.Item>
                ))}
            </Command.List>
        </Command>
    )

}

export function CommandPalette({ destinations, search, shortcutDisabled, buttonClass }: {
    destinations: Destination[]; search?: SearchSettings | null; shortcutDisabled: boolean; buttonClass: string
}) {
    const [open, setOpen] = useState(false)
    const trigger = useRef<HTMLButtonElement>(null)

    useEffect(() => {
        function shortcut(event: globalThis.KeyboardEvent) {
            if (!shortcutDisabled && !event.repeat && (event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault()
                setOpen((value) => !value)
            }
        }
        document.addEventListener('keydown', shortcut)
        return () => document.removeEventListener('keydown', shortcut)
    }, [shortcutDisabled])

    return (
        <Dialog.Root open={open} onOpenChange={setOpen}>
            <Dialog.Trigger asChild>
                <button ref={trigger} type="button" aria-label="Open quick navigation" className={buttonClass + ' px-2.5'}>
                    <Search size={16} aria-hidden="true" />
                    <span className="hidden sm:inline">Quick navigation</span>
                    <kbd className="hidden rounded border border-border bg-muted px-1 text-[10px] text-muted-foreground lg:inline">Ctrl / ⌘ K</kbd>
                </button>
            </Dialog.Trigger>
            <Dialog.Portal>
                <Dialog.Overlay className="fixed inset-0 z-40 bg-black/40" />
                <Dialog.Content
                    className="fixed top-[18%] left-1/2 z-50 w-[min(28rem,calc(100%-2rem))] -translate-x-1/2 rounded-xl border border-border bg-card p-4 shadow-xl"
                    onCloseAutoFocus={(event) => { event.preventDefault(); trigger.current?.focus() }}
                >
                    <div className="flex items-center justify-between gap-2">
                        <Dialog.Title className="font-semibold">Quick navigation</Dialog.Title>
                        <Dialog.Close asChild>
                            <button type="button" aria-label="Close quick navigation" className={buttonClass + ' px-2.5'}>
                                <X size={16} aria-hidden="true" />
                            </button>
                        </Dialog.Close>
                    </div>
                    <Dialog.Description className="sr-only">Search destinations and records. Use the arrow keys and Enter to select a result.</Dialog.Description>
                    <PaletteOptions destinations={destinations} search={search} close={() => setOpen(false)} />
                </Dialog.Content>
            </Dialog.Portal>
        </Dialog.Root>
    )
}
