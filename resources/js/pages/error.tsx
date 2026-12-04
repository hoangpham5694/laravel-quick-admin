import { Head, Link, usePage } from '@inertiajs/react'

const errors = {
    403: { title: 'Access denied', message: 'You do not have permission to view this page.' },
    404: { title: 'Page not found', message: 'This admin page could not be found.' },
    500: { title: 'Something went wrong', message: 'Try again in a moment.' },
}

export default function ErrorPage({ status }: { status: keyof typeof errors }) {
    const { links } = usePage<{ links: { dashboard: string } }>().props
    const { title, message } = errors[status] ?? errors[500]

    return (
        <main className="grid min-h-dvh place-items-center bg-background px-4 text-center text-foreground">
            <Head title={title} />
            <div className="max-w-md rounded-xl border border-border bg-card p-8 shadow-sm">
                <p className="text-sm font-medium text-muted-foreground">{status}</p>
                <h1 className="mt-2 text-2xl font-semibold tracking-tight">{title}</h1>
                <p className="mt-2 text-sm text-muted-foreground">{message}</p>
                <Link href={links.dashboard} className="mt-6 inline-flex rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground">
                    Back to dashboard
                </Link>
            </div>
        </main>
    )
}
