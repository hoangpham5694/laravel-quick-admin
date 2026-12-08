import { getCoreRowModel, useReactTable, type ColumnDef } from '@tanstack/react-table'
import { DataTable } from '@lqa/components/ui/data-table'
import { Head, Link } from '@inertiajs/react'
import { AdminLayout } from '@lqa/components/admin-layout'
import { button, primary, type AdminAccount } from '@lqa/components/account-fields'

type AccountRow = AdminAccount & { edit: string }

const columns: ColumnDef<AccountRow>[] = [
    { id: 'name', header: 'Name', cell: ({ row }) => row.original.first_name + ' ' + row.original.last_name },
    { accessorKey: 'email', header: 'Email' },
    { id: 'access', header: 'Access', cell: ({ row }) => row.original.is_super_user ? 'Super user' : 'Admin' },
    {
        id: 'actions',
        header: () => <span className="sr-only">Actions</span>,
        cell: ({ row }) => <Link href={row.original.edit} className={button} aria-label={'Edit ' + row.original.email}>Edit</Link>,
    },
]

export default function Admins({ accounts, pagination, create }: {
    accounts: AccountRow[]
    pagination: { page: number; lastPage: number; previous: string | null; next: string | null }
    create: string
}) {
    const table = useReactTable({
        data: accounts,
        columns,
        getRowId: (account) => String(account.id),
        getCoreRowModel: getCoreRowModel(),
        enableSorting: false,
    })

    return (
        <>
            <Head title="Admin accounts" />
            <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-3xl font-semibold tracking-tight">Admin accounts</h1>
                <Link href={create} className={primary}>Add admin</Link>
            </div>
            <DataTable table={table} label="Admin accounts" empty="No admin accounts on this page." rowHeader="name" />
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
