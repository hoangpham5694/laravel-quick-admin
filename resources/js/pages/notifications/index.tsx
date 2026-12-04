import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { Bell } from 'lucide-react'
import { button } from '@lqa/components/account-fields'
import { AdminLayout } from '@lqa/components/admin-layout'
import { NotificationTime, type NotificationEntry, type NotificationInbox } from '@lqa/components/notification-inbox'

export default function Notifications({ entries, pagination }: {
    entries: NotificationEntry[]
    pagination: { page: number; lastPage: number; previous: string | null; next: string | null }
}) {
    const { notificationInbox } = usePage<{ notificationInbox: NotificationInbox }>().props
    const read = useForm({ page: pagination.page })
    const unread = notificationInbox.unread

    return (
        <div className="grid max-w-3xl gap-5">
            <Head title="Notifications" />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-3xl font-semibold tracking-tight">Notifications</h1>
                    <p className="mt-1 text-sm text-muted-foreground" aria-live="polite">{unread} unread</p>
                </div>
                <button type="button" className={button} disabled={unread === 0 || read.processing}
                    onClick={() => read.patch(notificationInbox.readAll, { preserveScroll: true })}>Mark all as read</button>
            </header>
            {entries.length === 0 ? (
                <div className="grid min-h-40 place-content-center justify-items-center gap-2 rounded-xl border border-dashed border-border bg-card p-6 text-center">
                    <Bell size={22} aria-hidden="true" className="text-muted-foreground" />
                    <p className="font-medium">{pagination.page === 1 ? 'No notifications yet.' : 'No notifications on this page.'}</p>
                </div>
            ) : (
                <ul className="divide-y divide-border rounded-xl border border-border bg-card" aria-label="Notifications">
                    {entries.map((entry) => (
                        <li key={entry.id} className="grid items-center gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_auto]">
                            <div className="min-w-0">
                                <p className={`break-words ${entry.readAt === null ? 'font-semibold' : ''}`}>{entry.title}</p>
                                <p className="mt-1 flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                                    <span>{entry.readAt === null ? 'Unread' : 'Read'}</span>
                                    <NotificationTime date={entry.createdAt} />
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {entry.open && <button type="button" className={button} disabled={read.processing}
                                    aria-label={'Open ' + entry.title}
                                    onClick={() => { if (entry.open) read.post(entry.open) }}>Open</button>}
                                {entry.readAt === null && <button type="button" className={button} disabled={read.processing}
                                    aria-label={'Mark ' + entry.title + ' as read'}
                                    onClick={() => read.patch(entry.read, { preserveScroll: true })}>Mark as read</button>}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {(pagination.previous || pagination.next) && (
                <nav aria-label="Notification pages" className="flex flex-wrap items-center gap-3">
                    {pagination.previous && <Link href={pagination.previous} className={button}>Previous</Link>}
                    {entries.length > 0 && <span className="text-sm text-muted-foreground">Page {pagination.page} of {pagination.lastPage}</span>}
                    {pagination.next && <Link href={pagination.next} className={button}>Next</Link>}
                </nav>
            )}
        </div>
    )
}

Notifications.layout = AdminLayout
