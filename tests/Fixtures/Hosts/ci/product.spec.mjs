import { expect, test } from '@playwright/test'

async function signIn(page, role) {
    await page.goto('/admin/login')
    await page.getByLabel('Email').fill(role + '@lqa-ci.test')
    await page.locator('#password').fill(process.env.LQA_CI_PASSWORD)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page.getByRole('heading', { name: 'Dashboard', exact: true })).toBeVisible()
}

test('signs in and persists generated Product changes', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })
    await signIn(page, 'admin')
    const theme = page.getByRole('combobox', { name: 'Color theme' })
    await theme.selectOption('dark')
    await page.reload()
    await expect(theme).toHaveValue('dark')

    await page.getByRole('button', { name: 'Open navigation' }).click()
    const drawer = page.getByRole('dialog')
    await drawer.getByRole('link', { name: 'Products', exact: true }).click()
    await expect(drawer).toBeHidden()
    await page.setViewportSize({ width: 1280, height: 800 })
    await expect(page.getByRole('heading', { name: 'Products', exact: true })).toBeVisible()
    await page.getByRole('link', { name: 'Add record' }).click()
    await page.getByLabel('Name', { exact: true }).fill('CI Product')
    await page.getByLabel('Slug', { exact: true }).fill('ci-product')
    await page.getByLabel('Price', { exact: true }).fill('123.45')
    await page.getByRole('button', { name: 'Save record' }).click()

    const row = page.getByRole('row').filter({ hasText: 'CI Product' })
    await expect(row).toBeVisible()
    const search = page.getByRole('searchbox', { name: 'Search' })
    await search.fill('no matching product')
    await expect(row).toHaveCount(0)
    await search.fill('CI Product')
    await expect(row).toBeVisible()
    await row.getByRole('link', { name: 'View' }).click()
    await expect(page.getByText('123.45', { exact: true })).toBeVisible()
    await page.getByRole('link', { name: 'Edit' }).click()
    await page.getByLabel('Price', { exact: true }).fill('17.25')
    await page.getByRole('button', { name: 'Save record' }).click()

    await expect(row.getByText('17.25', { exact: true })).toBeVisible()
    await page.reload()
    await expect(row.getByText('17.25', { exact: true })).toBeVisible()
    await row.getByRole('button', { name: 'Delete' }).click()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete record', exact: true }).click()
    await expect(row).toHaveCount(0)
    await page.reload()
    await expect(row).toHaveCount(0)

    await page.goto('/admin')
    await page.getByRole('button', { name: 'Admin account' }).click()
    await page.getByRole('menuitem', { name: 'Sign out' }).click()
    await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible()
})

test('lets a reader browse Products while rejecting writes', async ({ page }) => {
    await signIn(page, 'reader')
    await page.getByRole('link', { name: 'Products', exact: true }).click()
    await expect(page.getByRole('heading', { name: 'Products', exact: true })).toBeVisible()
    await expect(page.getByRole('link', { name: 'Add record' })).toHaveCount(0)

    const response = await page.goto('/admin/products/create')
    expect(response?.status()).toBe(403)
})
