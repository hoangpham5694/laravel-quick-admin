import * as Dropdown from '@radix-ui/react-dropdown-menu'
import { Link, useForm } from '@inertiajs/react'
import { Bell } from 'lucide-react'

export type NotificationEntry = {
    id: string
    title: string
    createdAt: string | null
    readAt: string | null
    read: string
    open: string | null
}

export type NotificationInbox = {
    unread: number
    recent: NotificationEntry[]
    index: string
    readAll: string
}

export function NotificationTime({ date }: { date: string | null }) {
    if (date === null) return null

    return <time dateTime={date}>{new Date(date).toLocaleString()}</time>
}

export function NotificationDropdown({ inbox, triggerClass }: { inbox: NotificationInbox; triggerClass: string }) {
    const action = useForm({})
    const itemClass = 'flex cursor-default items-center gap-2 rounded px-2 py-2 text-sm outline-none data-highlighted:bg-accent data-disabled:opacity-50'

    return (
        <Dropdown.Root>
            <Dropdown.Trigger asChild>
                <button type="button" aria-label={`Notifications, ${inbox.unread} unread`} className={triggerClass}>
                    <Bell size={16} aria-hidden="true" />
                    {inbox.unread > 0 && (
                        <span aria-hidden="true" className="rounded-full bg-primary px-1.5 py-0.5 text-[10px] text-primary-foreground">
                            {inbox.unread > 99 ? '99+' : inbox.unread}
                        </span>
                    )}
                </button>
            </Dropdown.Trigger>
            <Dropdown.Portal>
                <Dropdown.Content align="end" sideOffset={6}
                    className="z-40 max-h-[min(27rem,var(--radix-dropdown-menu-content-available-height))] w-[min(21rem,calc(100vw-2rem))] overflow-y-auto rounded-lg border border-border bg-card p-1.5 text-foreground shadow-lg">
                    <Dropdown.Label className="flex justify-between gap-2 px-2 py-1.5 text-sm font-semibold">
                        <span>Notifications</span>
                        <span className="font-normal text-muted-foreground">{inbox.unread} unread</span>
                    </Dropdown.Label>
                    <Dropdown.Separator className="my-1 h-px bg-border" />
                    {inbox.recent.length === 0 && <Dropdown.Label className="px-2 py-3 text-sm text-muted-foreground">No notifications yet.</Dropdown.Label>}
                    {inbox.recent.map((entry) => (
                        <Dropdown.Item key={entry.id} className={itemClass}
                            disabled={action.processing || (entry.open === null && entry.readAt !== null)}
                            onSelect={() => {
                                if (entry.open) action.post(entry.open)
                                else action.patch(entry.read)
                            }}>
                            <span className="min-w-0 flex-1 break-words">
                                <span className={entry.readAt === null ? 'font-semibold' : ''}>{entry.title}</span>
                                <span className="block text-xs text-muted-foreground"><NotificationTime date={entry.createdAt} /></span>
                            </span>
                            {entry.readAt === null && <span className="text-xs text-primary">Unread</span>}
                        </Dropdown.Item>
                    ))}
                    <Dropdown.Separator className="my-1 h-px bg-border" />
                    <Dropdown.Item className={itemClass} disabled={inbox.unread === 0 || action.processing}
                        onSelect={() => action.patch(inbox.readAll)}>Mark all as read</Dropdown.Item>
                    <Dropdown.Item asChild className={itemClass}><Link href={inbox.index}>View all notifications</Link></Dropdown.Item>
                </Dropdown.Content>
            </Dropdown.Portal>
        </Dropdown.Root>
    )
}
