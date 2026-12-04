import * as Dialog from '@radix-ui/react-dialog'
import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { AdminLayout } from '@lqa/components/admin-layout'
import { AccountField, button, panel, primary, type AdminAccount } from '@lqa/components/account-fields'

export default function EditAdmin({ account, actions }: {
    account: AdminAccount | null
    actions: { save: string; delete: string | null }
}) {
    const { admin, links } = usePage<{ admin: { id: number }; links: { admins: string } }>().props
    const editingSelf = admin.id === account?.id
    const form = useForm({
        first_name: account?.first_name ?? '',
        last_name: account?.last_name ?? '',
        email: account?.email ?? '',
        is_super_user: account?.is_super_user ?? false,
        password: '',
        password_confirmation: '',
    })
    const removal = useForm({})
    const title = account ? 'Edit admin' : 'Add admin'

    return (
        <div className="grid max-w-2xl gap-5">
            <Head title={title} />
            <div>
                <Link href={links.admins} className="text-sm text-muted-foreground underline hover:text-foreground">Admin accounts</Link>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight">{title}</h1>
            </div>
            <form className={panel} onSubmit={(event) => {
                event.preventDefault()
                const options = { onSuccess: () => form.reset('password', 'password_confirmation') }
                if (account) form.patch(actions.save, options)
                else form.post(actions.save, options)
            }}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <AccountField id="first-name" label="First name" required maxLength={255}
                        value={form.data.first_name} error={form.errors.first_name}
                        onChange={(event) => form.setData('first_name', event.target.value)} />
                    <AccountField id="last-name" label="Last name" required maxLength={255}
                        value={form.data.last_name} error={form.errors.last_name}
                        onChange={(event) => form.setData('last_name', event.target.value)} />
                </div>
                <AccountField id="email" label="Email" type="email" autoComplete="off" required maxLength={255}
                    value={form.data.email} error={form.errors.email}
                    onChange={(event) => form.setData('email', event.target.value)} />
                <div className="grid gap-1.5">
                    <label className="flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" disabled={editingSelf} checked={form.data.is_super_user}
                            onChange={(event) => form.setData('is_super_user', event.target.checked)} />
                        Super user
                    </label>
                    {editingSelf && <p className="text-sm text-muted-foreground">Manage your password from Profile.</p>}
                    {form.errors.is_super_user && <p role="alert" className="text-sm text-destructive">{form.errors.is_super_user}</p>}
                </div>
                {!editingSelf && (
                    <>
                        <AccountField id="password" label={account ? 'New password (optional)' : 'Password'}
                            type="password" autoComplete="new-password" required={!account} minLength={12}
                            value={form.data.password} error={form.errors.password}
                            onChange={(event) => form.setData('password', event.target.value)} />
                        <AccountField id="password-confirmation" label="Confirm password" type="password"
                            autoComplete="new-password" required={Boolean(form.data.password)}
                            value={form.data.password_confirmation}
                            onChange={(event) => form.setData('password_confirmation', event.target.value)} />
                    </>
                )}
                <div className="flex flex-wrap items-center gap-3">
                    <button className={primary} disabled={form.processing}>{account ? 'Save admin' : 'Create admin'}</button>
                    {form.recentlySuccessful && <p role="status" className="text-sm text-muted-foreground">Admin saved.</p>}
                </div>
            </form>
            {actions.delete && (
                <Dialog.Root>
                    <Dialog.Trigger className={button + ' justify-self-start text-destructive'}>Remove admin</Dialog.Trigger>
                    <Dialog.Portal>
                        <Dialog.Overlay className="fixed inset-0 z-40 bg-black/40" />
                        <Dialog.Content className="fixed top-1/3 left-1/2 z-50 grid w-[min(28rem,calc(100%-2rem))] -translate-x-1/2 gap-4 rounded-xl border border-border bg-card p-5 shadow-xl">
                            <Dialog.Title className="text-lg font-semibold">Remove admin?</Dialog.Title>
                            <Dialog.Description className="text-sm text-muted-foreground">{account?.email} will lose access to the admin area.</Dialog.Description>
                            <div className="flex justify-end gap-2">
                                <Dialog.Close className={button}>Cancel</Dialog.Close>
                                <button type="button" className={button + ' text-destructive'} disabled={removal.processing}
                                    onClick={() => { if (actions.delete) removal.delete(actions.delete) }}>Remove account</button>
                            </div>
                        </Dialog.Content>
                    </Dialog.Portal>
                </Dialog.Root>
            )}
        </div>
    )
}

EditAdmin.layout = AdminLayout
