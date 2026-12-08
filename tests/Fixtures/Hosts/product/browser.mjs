// Prefix this script with the taskSpaceId and fixtureDirectory declarations.
const task = await taskSpace(taskSpaceId)
const page = task.page('p1')
const { readFile } = await import('node:fs/promises')
const { writer, reader } = JSON.parse(await readFile(fixtureDirectory + '/credentials.json', 'utf8'))
const base = 'http://laravel-quick-admin.test'
const listing = '/admin/products'
const role = (type, name) => 'loc=role:' + type + "[name='" + name + "']"
const exact = (value) => 'text=' + JSON.stringify(value)
const button = (name) => role('button', name)
const link = (name) => role('link', name)

async function check(condition, message) {
    if (!(await condition)) throw new Error(message)
}

async function login(account) {
    await page.goto(base + listing)
    await page.waitForSelector('#email')
    await page.fill('#email', account.email)
    await page.fill('#password', account.password)
    await page.click(button('Sign in'), { label: 'Sign in to Product fixture' })
    await page.waitForSelector(role('heading', 'Dashboard'))
}

async function logout() {
    await page.goto(base + "/admin")
    await page.waitForSelector(role("heading", "Dashboard"))
    await page.click(button('Admin account'), { label: 'Open admin account menu' })
    await page.click(role('menuitem', 'Sign out'), { label: 'Sign out of Product fixture' })
    await page.waitForSelector('#email')
}

async function openListing() {
    await page.click(link('Products'), { label: 'Open Product menu entry' })
    await page.waitForSelector(role('heading', 'Products'))
    await page.waitForSelector('tbody tr td')
}

async function query(name, value) {
    await page.waitForFunction(({ name, value }) =>
        new URLSearchParams(location.search).get(name) === value, { name, value })
}

await page.goto(base + listing)
if ((await page.info()).url === base + listing) await logout()
await login(reader)
await openListing()
await check(page.evaluate(() => ![...document.querySelectorAll('main a, main button')]
    .some((element) => ['Add record', 'Edit', 'Delete'].includes(element.textContent.trim()))), 'Reader received a mutation action.')
await check(page.fetch(listing + '/create', { headers: { Accept: 'application/json' } }).then((response) => response.status === 403),
    'Reader was not forbidden from the create route.')
await logout()
console.log('Reader: menu and list allowed; create, edit and delete controls suppressed; create HTTP 403.')

await login(writer)
await openListing()
const search = role('searchbox', 'Search')
await page.fill(search, 'Seed item 1')
await query('q', 'Seed item 1')
await page.waitForFunction(() => document.querySelectorAll('main tbody tr').length === 3)
await page.click(button('Name'), { label: 'Sort Product names ascending' })
await query('direction', 'asc')
await page.click(button('Name'), { label: 'Sort Product names descending' })
await query('direction', 'desc')
await page.waitForFunction(() => document.querySelector('main tbody tr td:nth-child(2)')?.textContent === 'Seed item 12')
await page.selectOption(role('combobox', 'Filter by'), 'slug')
await page.fill(role('textbox', 'Exact value'), 'seed-11')
await page.click(button('Apply filter'), { label: 'Apply exact slug filter' })
await query('filter[slug]', 'seed-11')
await page.waitForFunction(() => document.querySelectorAll('main tbody tr').length === 1)
await page.waitForSelector(exact('Seed item 11'))
await page.click(button('Clear filters'), { label: 'Clear Product slug filter' })
await query('filter[slug]', null)
await page.fill(search, '')
await query('q', null)
await page.selectOption(role('combobox', 'Rows per page'), '10')
await query('per_page', '10')
await page.waitForFunction(() => document.querySelectorAll('main tbody tr').length === 10)
await page.click(button('Next'), { label: 'Open second Product page' })
await query('page', '2')
await page.waitForFunction(() => document.querySelectorAll('main tbody tr').length === 2)
await page.click(button('Previous'), { label: 'Return to first Product page' })
await page.waitForFunction(() => document.querySelectorAll('main tbody tr').length === 10)
console.log('Writer: list, search, descending sort, exact filter and server pagination passed.')

await page.click(link('Add record'), { label: 'Open new Product form' })
await page.waitForSelector(role('heading', 'Add record · Products'))
const field = (name) => role('textbox', name)
const category = role('combobox', 'Category Id')
const active = role('combobox', 'Is Active')
await page.fill(field('Name'), 'Browser Product')
await page.fill(field('Slug'), 'seed-01')
await page.fill(field('Price'), '123.45')
await page.click(active, { label: 'Open active status choices' })
await page.click(role('option', 'No'), { label: 'Select inactive status' })
await page.click(category, { label: 'Open Product category choices' })
await page.waitForSelector(role('option', '2'))
await page.click(role('option', '1'), { label: 'Select the first category' })
await page.click(button('Save record'), { label: 'Submit duplicate Product slug' })
await page.waitForFunction(() => [...document.querySelectorAll('main input')].some((input) =>
    input.value === 'seed-01' && input.getAttribute('aria-invalid') === 'true'))
await check(page.evaluate(() => [...document.querySelectorAll('main input')].some((input) =>
    input.value === 'Browser Product')), 'Duplicate submission did not preserve the name.')
await page.fill(field('Slug'), 'browser-product')
await page.click(button('Save record'), { label: 'Save unique Product record' })
await page.waitForSelector(role('heading', 'Products'))
await page.waitForSelector(exact('Browser Product'))

async function showProduct(name) {
    const href = await page.evaluate((name) => [...document.querySelectorAll('main tbody tr')]
        .find((row) => [...row.cells].some((cell) => cell.textContent === name))
        ?.querySelector('a')?.getAttribute('href'), name)
    if (!href) throw new Error('Product details URL not found.')
    await page.click('loc=href:' + href, { label: 'Open Product details' })
    await page.waitForSelector(role('heading', 'Record details · Products'))
}

await showProduct('Browser Product')
await page.waitForSelector(exact('123.45'))
await page.click(link('Edit'), { label: 'Open Product edit form' })
await page.waitForSelector(role('heading', 'Edit record · Products'))
await page.fill(field('Name'), 'Browser Product Updated')
await page.fill(field('Price'), '17.25')
await page.fill(field('Description'), 'Updated in browser')
await page.click(active, { label: 'Open active status choices' })
await page.click(role('option', 'Yes'), { label: 'Select active status' })
await page.click(category, { label: 'Open Product category choices' })
await page.click(role('option', 'Choose a value'), { label: 'Clear the Product category' })
await page.click(button('Save record'), { label: 'Save Product changes' })
await page.waitForSelector(exact('Browser Product Updated'))
await showProduct('Browser Product Updated')
await page.waitForSelector(exact('17.25'))
await page.click(button('Delete'), { label: 'Request Product deletion' })
await page.click(button('Delete record'), { label: 'Confirm Product deletion' })
await page.waitForSelector(role('heading', 'Products'))
await page.waitForFunction(() => !document.querySelector('main table')?.textContent.includes('Browser Product Updated'))
await logout()
console.log('Writer: duplicate slug validation, FK selection, create, view, update, confirm delete and logout passed.')
console.log((await page.snapshot()).split('\n').slice(0, 15).join('\n'))
