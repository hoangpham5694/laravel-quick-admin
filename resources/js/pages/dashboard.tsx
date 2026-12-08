import { Head, Link, usePage } from '@inertiajs/react'
import { Bell, LayoutDashboard } from 'lucide-react'
import { AdminLayout } from '@lqa/components/admin-layout'
import { CountChart } from '@lqa/components/ui/count-chart'
import type { NotificationInbox } from '@lqa/components/notification-inbox'

export default function Dashboard() {
    const { admin, notificationInbox, template, links } = usePage<{
        admin: { name: string }
        template?: string
        links: { profile?: string | null }
        notificationInbox?: NotificationInbox | null
    }>().props

    return (
        <>
            <Head title="Dashboard" />
            <h1 className="text-3xl font-semibold tracking-tight">Dashboard</h1>
            <p className="mt-1.5 text-sm text-muted-foreground">Signed in as {admin.name}.</p>
            {template === 'shadcn-admin' ? (
                <div className="mt-7 grid gap-4 sm:grid-cols-2">
                    {notificationInbox && <Link href={notificationInbox.index}
                        className="rounded-xl border border-border bg-card p-5 shadow-xs hover:bg-accent">
                        <div className="flex items-center justify-between gap-3">
                            <h2 className="text-sm font-medium">Unread notifications</h2>
                            <Bell size={17} aria-hidden="true" />
                        </div>
                        <p className="mt-3 text-2xl font-semibold tabular-nums">{notificationInbox.unread}</p>
                    </Link>}
                    {links.profile && <Link href={links.profile}
                        className="rounded-xl border border-border bg-card p-5 shadow-xs hover:bg-accent">
                        <h2 className="text-sm font-medium">Profile</h2>
                        <p className="mt-3 break-words text-xl font-semibold">{admin.name}</p>
                    </Link>}
                    {notificationInbox && <div className="min-w-0 sm:col-span-2">
                        <CountChart title="Recent notifications" data={notificationInbox.recent?.length ? [
                            { label: 'Read', count: notificationInbox.recent.filter((entry) => entry.readAt !== null).length },
                            { label: 'Unread', count: notificationInbox.recent.filter((entry) => entry.readAt === null).length },
                        ] : []} />
                    </div>}
                </div>
            ) : notificationInbox && notificationInbox.unread > 0 ? (
                <Link href={notificationInbox.index}
                    className="mt-7 flex max-w-sm items-center gap-4 rounded-xl border border-border bg-card p-5 hover:bg-accent">
                    <span className="grid size-10 place-items-center rounded-lg bg-accent text-accent-foreground">
                        <Bell size={20} aria-hidden="true" />
                    </span>
                    <div>
                        <h2 className="text-sm font-semibold">Notifications</h2>
                        <p className="mt-1 text-sm text-muted-foreground">{notificationInbox.unread} unread</p>
                    </div>
                </Link>
            ) : (
                <section aria-labelledby="dashboard-empty" className="mt-7 grid min-h-48 place-items-center rounded-xl border border-dashed border-border bg-card p-6 text-center">
                    <div>
                        <span className="mx-auto mb-3 grid size-10 place-items-center rounded-lg bg-accent text-accent-foreground">
                            <LayoutDashboard size={20} aria-hidden="true" />
                        </span>
                        <h2 id="dashboard-empty" className="text-sm font-semibold">No dashboard widgets yet</h2>
                    </div>
                </section>
            )}
        </>
    )
}

Dashboard.layout = AdminLayout
