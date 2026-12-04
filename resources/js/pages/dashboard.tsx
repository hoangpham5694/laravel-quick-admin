import { Head, Link, usePage } from '@inertiajs/react'
import { Bell, LayoutDashboard } from 'lucide-react'
import { AdminLayout } from '@lqa/components/admin-layout'
import type { NotificationInbox } from '@lqa/components/notification-inbox'

export default function Dashboard() {
    const { admin, notificationInbox } = usePage<{
        admin: { name: string }
        notificationInbox?: NotificationInbox | null
    }>().props

    return (
        <>
            <Head title="Dashboard" />
            <h1 className="text-3xl font-semibold tracking-tight">Dashboard</h1>
            <p className="mt-1.5 text-sm text-muted-foreground">Signed in as {admin.name}.</p>
            {notificationInbox && notificationInbox.unread > 0 ? (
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
