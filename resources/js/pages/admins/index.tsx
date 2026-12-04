import { Head, Link } from '@inertiajs/react'
import { AdminLayout } from '@lqa/components/admin-layout'
import { button, primary, type AdminAccount } from '@lqa/components/account-fields'

export default function Admins({ accounts, pagination, create }: {
    accounts: (AdminAccount & { edit: string })[]
    pagination: { page: number; lastPage: number; previous: string | null; next: string | null }
    create: string
}) {
    return (
        <>
            <Head title="Admin accounts" />
            <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-3xl font-semibold tracking-tight">Admin accounts</h1>
                <Link href={create} className={primary}>Add admin</Link>
            </div>
            {accounts.length === 0 ? (
                <p className="rounded-xl border border-dashed border-border p-6 text-sm text-muted-foreground">No admin accounts on this page.</p>
            ) : (
                <div className="overflow-x-auto rounded-xl border border-border bg-card">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border text-muted-foreground">
                            <tr>
                                <th scope="col" className="px-4 py-3">Name</th>
                                <th scope="col" className="px-4 py-3">Email</th>
                                <th scope="col" className="px-4 py-3">Access</th>
                                <th scope="col" className="px-4 py-3"><span className="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {accounts.map((account) => (
                                <tr key={account.id}>
                                    <th scope="row" className="px-4 py-3 font-medium">{account.first_name} {account.last_name}</th>
                                    <td className="px-4 py-3">{account.email}</td>
                                    <td className="whitespace-nowrap px-4 py-3">{account.is_super_user ? 'Super user' : 'Admin'}</td>
                                    <td className="px-4 py-3"><Link href={account.edit} className={button}
                                        aria-label={'Edit ' + account.email}>Edit</Link></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {pagination.lastPage > 1 && (
                <nav aria-label="Admin account pages" className="mt-4 flex flex-wrap items-center gap-3">
                    {pagination.previous && <Link href={pagination.previous} className={button}>Previous</Link>}
                    <span className="text-sm text-muted-foreground">Page {pagination.page} of {pagination.lastPage}</span>
                    {pagination.next && <Link href={pagination.next} className={button}>Next</Link>}
                </nav>
            )}
        </>
    )
}

Admins.layout = AdminLayout
