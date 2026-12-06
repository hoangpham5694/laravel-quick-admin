import { defineConfig } from '@playwright/test'

export default defineConfig({
    testDir: './tests/browser',
    use: { baseURL: 'http://laravel-quick-admin.test/' },
})
