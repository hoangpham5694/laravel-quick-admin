import tseslint from 'typescript-eslint'

export default [
    {
        files: ['resources/js/lqa/**/*.{ts,tsx}', 'tests/frontend/**/*.tsx'],
        languageOptions: { parser: tseslint.parser },
        plugins: { '@typescript-eslint': tseslint.plugin },
        rules: {
            'no-debugger': 'error',
            '@typescript-eslint/ban-ts-comment': ['error', { 'ts-ignore': true, 'ts-nocheck': true }],
        },
    },
]
