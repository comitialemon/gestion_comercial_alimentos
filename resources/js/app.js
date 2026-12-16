import '../css/app.css'
import { createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import { ZiggyVue } from 'ziggy-js'
import { Ziggy } from './ziggy'
import { createPinia } from 'pinia'
import axios from 'axios'

// 🔥 IMPORTAR LA DIRECTIVA
import noCerrarFuera from './directives/noCerrarFuera'

// 🔥 CONFIGURAR AXIOS (colocar ANTES de createInertiaApp)
const actualizarTokenCSRF = () => {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
    if (token) {
        axios.defaults.headers.common['X-CSRF-TOKEN'] = token
    }
}

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest'
actualizarTokenCSRF()

axios.interceptors.response.use(
    response => response,
    error => {
        if (error.response?.status === 401 || error.response?.status === 419) {
            window.location.href = '/login'
        }
        return Promise.reject(error)
    }
)

import AppLayout from '@/Layouts/AppLayout.vue'

createInertiaApp({
  resolve: (name) => {
    const pages = import.meta.glob('./Pages/**/*.vue', { eager: true })
    const page = pages[`./Pages/${name}.vue`]

    if (!page) {
      console.error('Página no encontrada:', name)
      return
    }

    const sinLayout = [
      'Gestion/Todos/Operador/Login',
      'Contexto/Index',
      'Contexto/PuntoVenta',
    ]

    if (!sinLayout.includes(name)) {
      page.default.layout ??= AppLayout
    }

    return page
  },

  setup({ el, App, props, plugin }) {
    const pinia = createPinia()

    const app = createApp({ render: () => h(App, props) })
      .use(plugin)
      .use(ZiggyVue, Ziggy)
      .use(pinia)

    // 🔥 REGISTRAR LA DIRECTIVA GLOBAL
    app.directive('no-cerrar-fuera', noCerrarFuera)

    app.config.globalProperties.$inertia?.on('navigate', () => {
        actualizarTokenCSRF()
    })

    app.mount(el)
  },
})