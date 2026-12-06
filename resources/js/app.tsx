import { createInertiaApp } from '@inertiajs/react'
import { FlashToasts } from '@lqa/components/flash-toasts'
import { ThemeProvider } from '@lqa/components/theme'
import { resolvePage } from '@lqa/lib/resolve-page'
import { createRoot } from 'react-dom/client'
import '../../css/lqa.css'

void createInertiaApp({
    resolve: resolvePage,
    progress: { color: '#168463', showSpinner: false },
    setup({ el, App, props }) {
        if (props.initialPage.props.template === 'shadcn-admin') {
            document.documentElement.dataset.lqaTemplate = 'shadcn-admin'
        }
        createRoot(el).render(
            <ThemeProvider>
                <App {...props} />
                <FlashToasts initialFlash={props.initialPage.flash} />
            </ThemeProvider>,
        )
    },
})
