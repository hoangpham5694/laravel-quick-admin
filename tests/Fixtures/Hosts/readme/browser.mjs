// Prefix with taskSpaceId, credentialsFile, prefix and existingHost declarations.
const task = await taskSpace(taskSpaceId)
const page = task.page('p1')
const { readFile } = await import('node:fs/promises')
const accounts = JSON.parse(await readFile(credentialsFile, 'utf8'))
const base = 'http://laravel-quick-admin.test'
const adminPath = '/' + prefix
const products = adminPath + '/products'
const exact = (value) => 'text=' + JSON.stringify(value)
const role = (type, name) => 'loc=role:' + type + '[name=' + JSON.stringify(name) + ']'
const button = (name) => role('button', name)
const link = (name) => role('link', name)
const heading = (name) => role('heading', name)

async function check(condition, message) {
    if (!(await condition)) throw new Error(message)
}

async function status(path, expected) {
    const response = await page.fetch(path, { headers: { Accept: 'application/json' } })
    if (response.status !== expected) throw new Error(path + ' returned ' + response.status + ', expected ' + expected)
}

async function signIn(account) {
    await page.goto(base + adminPath + '/login')
    await page.waitForSelector('#email')
    await page.fill('#email', account.email)
    await page.fill('#password', account.password)
    await page.click(button('Sign in'), { label: 'Sign in to admin' })
    await page.waitForSelector(heading('Dashboard'))
}

async function signOut() {
    await page.goto(base + adminPath)
    await page.waitForSelector(heading('Dashboard'))
    await page.click(button('Admin account'), { label: 'Open admin account menu' })
    await page.click(role('menuitem', 'Sign out'), { label: 'Sign out of admin' })
    await page.waitForSelector(heading('Sign in'))
}

await page.goto(base + '/')
await check(page.evaluate(() => [...document.querySelectorAll('script[src], link[href]')]
    .some((asset) => (asset.src || asset.href).includes('/build/assets/'))), 'Public Blade assets are missing.')
await status(products, 401)
if (existingHost) {
    await page.goto(base + '/workspace')
    await page.waitForSelector(heading('Existing Inertia workspace'))
    await page.goto(base + '/public/account')
    await page.waitForSelector(heading('Host sign in'))
    await page.fill('#host-email', accounts.public.email)
    await page.fill('#host-password', accounts.public.password)
    await page.click(button('Host sign in'), { label: 'Sign in to public host' })
    await page.waitForSelector(heading('Host public account'))
    await status(products, 401)
}

await signIn(accounts.super)
await status(adminPath + '/menu', 200)
await status(adminPath + '/admins', 200)
await status(adminPath + '/readme-restricted', 204)
await page.click(link('Admin accounts'), { label: 'Open admin accounts' })
await page.click(link('Add admin'), { label: 'Open new admin form' })
await page.waitForSelector(heading('Add admin'))
await page.fill('#first-name', 'Readme')
await page.fill('#last-name', 'Regular')
await page.fill('#email', accounts.regular.email)
await check(page.evaluate(() => !document.querySelector('main input[type=checkbox]').checked), 'Super user was checked by default.')
await page.fill('#password', accounts.regular.password)
await page.fill('#password-confirmation', accounts.regular.password)
await page.click(button('Create admin'), { label: 'Create a regular admin' })
await page.waitForSelector(exact(accounts.regular.email))
await signOut()
console.log('Super user: management, restricted route and account creation passed.')

await signIn(accounts.regular)
await status(adminPath + '/menu', 403)
await status(adminPath + '/admins', 403)
await status(adminPath + '/readme-restricted', 403)
await page.click(link('Products'), { label: 'Open Products from sidebar' })
await page.waitForSelector(heading('Products'))
await page.click(link('Add record'), { label: 'Open Product create form' })
await page.waitForSelector(heading('Add record · Products'))
await page.fill(role('textbox', 'Name'), 'README Product')
await page.fill(role('textbox', 'Slug'), 'readme-product')
await page.fill(role('textbox', 'Price'), '123.45')
await page.click(button('Save record'), { label: 'Create README Product' })
await page.waitForSelector(exact('README Product'))
const href = await page.evaluate(() => [...document.querySelectorAll('main tbody tr')]
    .find(row => [...row.cells].some(cell => cell.textContent === 'README Product'))
    ?.querySelector('a')?.getAttribute('href'))
if (!href) throw new Error('Product details URL is missing.')
await page.click('loc=href:' + href, { label: 'View generated Product' })
await page.waitForSelector(heading('Record details · Products'))
await page.waitForSelector(exact('123.45'))
await page.click(link('Edit'), { label: 'Open Product edit form' })
await page.waitForSelector(heading('Edit record · Products'))
await page.fill(role('textbox', 'Price'), '17.25')
await page.click(button('Save record'), { label: 'Update README Product' })
await page.waitForSelector(heading('Products'))
await page.click('loc=href:' + href, { label: 'Check updated Product value' })
await page.waitForSelector(exact('17.25'))
const deletion = await page.click(button('Delete'), { label: 'Request Product deletion' })
if (deletion.dialog || (await page.info()).dialog) await page.acceptDialog()
else throw new Error('Delete confirmation did not open.')
await page.waitForSelector(heading('Products'))
await status(href, 404)
await signOut()
console.log('Regular admin: management denied, Product CRUD and logout passed.')

if (existingHost) {
    await page.goto(base + '/public/account')
    await page.waitForSelector(exact('Readme Web User'))
    await page.goto(base + '/workspace')
    await page.waitForSelector(heading('Existing Inertia workspace'))
    console.log('Existing host: public Inertia and public login survived LQA login/logout.')
}
