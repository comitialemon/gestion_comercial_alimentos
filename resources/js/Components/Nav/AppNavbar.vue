<script setup>
import { computed, inject, ref, onMounted, onUnmounted } from 'vue'
import { usePage, router } from '@inertiajs/vue3'
import { useUiStore } from '@/stores/ui'
import Notificaciones from '@/Components/Nav/Notificaciones.vue'
import BilleteraNavbar from '@/Components/Nav/BilleteraNavbar.vue'

const page = usePage()
const ui = useUiStore()
const toast = inject('toast')

// =============================================
// 🔥 NOTIFICACION TIPOS DEL OPERADOR
// =============================================
const notificacionTiposOperador = computed(() => {
    return page.props?.auth?.operador?.notificacion_tipos || []
})

const TIPOS_VENTA = ['ventamostrador', 'ventamayorista']

const puedeMostrarBotonVenta = computed(() => {
    if (!ctxReady.value) return false
    const porTipoOperador =
        page.props?.auth?.operador?.tipo_detalle === 'VentaMostrador' ||
        page.props?.auth?.operador?.tipo_id === 6
    const porNotificacionTipo = notificacionTiposOperador.value.some(t =>
        TIPOS_VENTA.includes(t.toLowerCase())
    )
    return porTipoOperador || porNotificacionTipo
})

const puedeMostrarBotonPedido = computed(() => {
    if (!ctxReady.value) return false
    return notificacionTiposOperador.value.some(t =>
        t.toLowerCase() === 'pedidoclientes'
    )
})

// =============================================
// 🔥 TEMA DINÁMICO
// =============================================
const theme = computed(() => page.props?.theme || {
    primary: '#1f2937',
    primary_rgb: '31, 41, 55',
    secondary: '#4b5563',
    hasCustomTheme: false,
    logo: null
})

// =============================================
// 🔥 RESPONSIVE
// =============================================
const isMobile = ref(window.innerWidth < 768)
const handleResize = () => {
    isMobile.value = window.innerWidth < 768
}
onMounted(() => window.addEventListener('resize', handleResize))
onUnmounted(() => window.removeEventListener('resize', handleResize))

// =============================================
// 🔥 DATOS DE CONTEXTO
// =============================================
const empresaNombre  = computed(() => page.props?.empresaNombre || sessionStorage.getItem('empresaNombre') || '')
const sucursalNombre = computed(() => page.props?.sucursalNombre || sessionStorage.getItem('sucursalNombre') || '')
const operadorNombre = computed(() => page.props?.operadorNombre || sessionStorage.getItem('operadorNombre') || '')
const ctxReady       = computed(() => page.props?.ctx?.ready === true)

const setStorage = () => {
    if (page.props?.empresaNombre) sessionStorage.setItem('empresaNombre', page.props.empresaNombre)
    if (page.props?.sucursalNombre) sessionStorage.setItem('sucursalNombre', page.props.sucursalNombre)
    if (page.props?.operadorNombre) sessionStorage.setItem('operadorNombre', page.props.operadorNombre)
}
setStorage()

// =============================================
// 🔥 ACCIONES
// =============================================
const openMobileSidebar = () => ui.openMobile()
const toggleDesktopSidebar = () => ui.toggleSidebar()

const logout = () => {
    if (toast) toast.info('Cerrando sesión', 'Hasta luego')
    sessionStorage.clear()
    router.post('/logout')
}

const irANuevaVenta = () => {
    if (!ctxReady.value) {
        toast?.warning('Contexto requerido', 'Primero selecciona empresa y sucursal')
        return
    }
    router.get('/venta-tactil/nueva')
}

const irANuevoPedido = () => {
    if (!ctxReady.value) {
        toast?.warning('Contexto requerido', 'Primero selecciona empresa y sucursal')
        return
    }
    router.get('/operacion/pedidos/clientes-mayoristas/pedidos-clientes/create')
}

const irAInicio = () => {
    if (!ctxReady.value) {
        toast?.warning('Contexto requerido', 'Primero selecciona empresa y sucursal')
        return
    }
    router.get('/oficial')
}

const navbarBgStyle = computed(() => {
    if (theme.value.hasCustomTheme) {
        return { backgroundColor: 'var(--color-primary-800)' }
    }
    return { backgroundColor: '#1f2937' }
})
</script>

<template>
    <header
        class="sticky top-0 z-40 w-full shadow-md transition-colors duration-300"
        :style="navbarBgStyle"
    >
        <!-- ============================================= -->
        <!-- FILA 1: Menú + Logo + Empresa + Billetera (móvil) -->
        <!-- ============================================= -->
        <div class="mx-auto flex items-center justify-between gap-2 px-3 sm:px-4 py-2">

            <!-- IZQUIERDA: menú + logo + empresa -->
            <div class="flex items-center gap-2 flex-shrink-0 min-w-0">
                <button
                    v-if="ctxReady"
                    class="lg:hidden p-2 rounded-lg transition flex-shrink-0 text-white"
                    :style="{ backgroundColor: 'rgba(255,255,255,0.15)' }"
                    @click="openMobileSidebar"
                    type="button"
                    aria-label="Abrir menú"
                >
                    <i class="fas fa-bars text-base"></i>
                </button>

                <button
                    v-if="ctxReady"
                    class="hidden lg:inline-flex p-2 rounded-lg transition flex-shrink-0 text-white"
                    :style="{ backgroundColor: 'rgba(255,255,255,0.15)' }"
                    @click="toggleDesktopSidebar"
                    type="button"
                    aria-label="Toggle menú"
                >
                    <i class="fas fa-bars text-lg"></i>
                </button>

                <div v-if="theme.logo" class="flex-shrink-0">
                    <img
                        :src="theme.logo"
                        alt="Logo"
                        class="h-9 md:h-12 w-auto object-contain"
                    />
                </div>

                <div
                    v-else
                    class="w-8 h-8 md:w-10 md:h-10 rounded-xl flex items-center justify-center flex-shrink-0"
                    :style="{ backgroundColor: 'var(--color-secondary)' }"
                >
                    <i class="fas fa-store text-white text-sm md:text-base"></i>
                </div>

                <div class="leading-tight select-none text-white min-w-0 hidden sm:block">
                    <div class="font-semibold uppercase tracking-wide text-[10px] sm:text-sm whitespace-nowrap truncate max-w-[120px] sm:max-w-[220px]">
                        {{ empresaNombre || 'SELECCIONE EMPRESA' }}
                    </div>
                    <div class="text-[9px] sm:text-xs opacity-90 whitespace-nowrap truncate max-w-[120px] sm:max-w-[220px]">
                        {{ sucursalNombre || 'SELECCIONE SUCURSAL' }}
                    </div>
                </div>
            </div>

            <!-- CENTRO (desktop): Botones de acción -->
            <div class="hidden lg:flex flex-1 justify-center items-center gap-2 min-w-0">
                <button
                    v-if="ctxReady && puedeMostrarBotonVenta"
                    @click="irANuevaVenta"
                    class="px-6 py-2 rounded-xl transition text-white font-semibold text-sm flex items-center gap-2 shadow-md hover:shadow-lg whitespace-nowrap"
                    :style="{
                        background: `linear-gradient(135deg, var(--color-secondary) 0%, var(--color-primary) 100%)`
                    }"
                    title="Nueva venta rápida"
                >
                    <i class="fas fa-cash-register text-base"></i>
                    <span class="font-medium">Nueva Venta</span>
                </button>

                <button
                    v-if="ctxReady && puedeMostrarBotonPedido"
                    @click="irANuevoPedido"
                    class="px-6 py-2 rounded-xl transition text-white font-semibold text-sm flex items-center gap-2 shadow-md hover:shadow-lg whitespace-nowrap"
                    :style="{
                        background: `linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%)`
                    }"
                    title="Crear nuevo pedido"
                >
                    <i class="fas fa-clipboard-list text-base"></i>
                    <span class="font-medium">Nuevo Pedido</span>
                </button>
            </div>

            <!-- DERECHA (desktop): Inicio · Billetera · Notif · Operador · Logout -->
            <div class="hidden lg:flex items-center gap-2 flex-shrink-0">
                <button
                    v-if="ctxReady"
                    @click="irAInicio"
                    class="px-3 py-2 rounded-lg transition text-white flex items-center gap-1.5"
                    :style="{ backgroundColor: 'rgba(255,255,255,0.15)' }"
                    @mouseenter="e => e.currentTarget.style.backgroundColor = 'rgba(255,255,255,0.25)'"
                    @mouseleave="e => e.currentTarget.style.backgroundColor = 'rgba(255,255,255,0.15)'"
                    title="Ir al inicio"
                >
                    <i class="fas fa-home text-sm"></i>
                    <span class="font-medium text-xs">Inicio</span>
                </button>

                <BilleteraNavbar v-if="ctxReady" />
                <Notificaciones v-if="ctxReady" />

                <div
                    class="flex items-center gap-2 px-3 py-1.5 rounded-full text-white"
                    :style="{ backgroundColor: 'rgba(0,0,0,0.2)' }"
                >
                    <i class="fas fa-user-circle text-sm"></i>
                    <span class="font-medium text-xs max-w-[180px] md:max-w-[250px] truncate">
                        {{ operadorNombre || 'Operador' }}
                    </span>
                </div>

                <button
                    @click="logout"
                    class="p-2 rounded-lg transition text-white"
                    :style="{ backgroundColor: 'rgba(0,0,0,0.2)' }"
                    @mouseenter="e => e.currentTarget.style.backgroundColor = 'rgba(0,0,0,0.35)'"
                    @mouseleave="e => e.currentTarget.style.backgroundColor = 'rgba(0,0,0,0.2)'"
                    title="Cerrar sesión"
                >
                    <i class="fas fa-sign-out-alt text-sm"></i>
                </button>
            </div>

            <!-- DERECHA (móvil): Billetera -->
            <div v-if="ctxReady" class="lg:hidden flex items-center flex-shrink-0">
                <BilleteraNavbar />
            </div>
        </div>

        <!-- ============================================= -->
        <!-- FILA 2 (móvil/tablet): Botones acción + barra compacta -->
        <!-- ============================================= -->
        <div
            v-if="ctxReady"
            class="lg:hidden border-t"
            :style="{ borderColor: 'rgba(255,255,255,0.1)' }"
        >
            <!-- Botones de acción principales -->
            <div
                v-if="puedeMostrarBotonVenta || puedeMostrarBotonPedido"
                class="px-3 pt-2 pb-1 flex gap-2"
            >
                <button
                    v-if="puedeMostrarBotonVenta"
                    @click="irANuevaVenta"
                    class="flex-1 py-2.5 rounded-xl text-white font-semibold text-sm flex items-center justify-center gap-2 shadow-md active:scale-[0.98] transition"
                    :style="{
                        background: `linear-gradient(135deg, var(--color-secondary) 0%, var(--color-primary) 100%)`
                    }"
                    title="Nueva venta rápida"
                >
                    <i class="fas fa-cash-register"></i>
                    <span>Nueva Venta</span>
                </button>

                <button
                    v-if="puedeMostrarBotonPedido"
                    @click="irANuevoPedido"
                    class="flex-1 py-2.5 rounded-xl text-white font-semibold text-sm flex items-center justify-center gap-2 shadow-md active:scale-[0.98] transition"
                    :style="{
                        background: `linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%)`
                    }"
                    title="Crear nuevo pedido"
                >
                    <i class="fas fa-clipboard-list"></i>
                    <span>Nuevo Pedido</span>
                </button>
            </div>

            <!-- Barra de acciones compacta -->
            <div class="flex items-center justify-between gap-1 px-2 py-1.5">
                <button
                    @click="irAInicio"
                    class="flex-1 min-w-0 flex flex-col items-center justify-center gap-0.5 px-1 py-1.5 rounded-lg text-white transition active:scale-95"
                    :style="{ backgroundColor: 'rgba(255,255,255,0.12)' }"
                    title="Inicio"
                >
                    <i class="fas fa-home text-sm"></i>
                    <span class="text-[9px] font-medium leading-none">Inicio</span>
                </button>

                <div class="flex-1 min-w-0 flex items-center justify-center">
                    <Notificaciones />
                </div>

                <div
                    class="flex-1 min-w-0 flex flex-col items-center justify-center gap-0.5 px-1 py-1.5 rounded-lg text-white"
                    :style="{ backgroundColor: 'rgba(0,0,0,0.2)' }"
                    :title="operadorNombre"
                >
                    <i class="fas fa-user-circle text-sm"></i>
                    <span class="text-[9px] font-medium leading-none truncate max-w-full">
                        {{ operadorNombre || 'Operador' }}
                    </span>
                </div>

                <button
                    @click="logout"
                    class="flex-1 min-w-0 flex flex-col items-center justify-center gap-0.5 px-1 py-1.5 rounded-lg text-white transition active:scale-95"
                    :style="{ backgroundColor: 'rgba(0,0,0,0.2)' }"
                    title="Cerrar sesión"
                >
                    <i class="fas fa-sign-out-alt text-sm"></i>
                    <span class="text-[9px] font-medium leading-none">Salir</span>
                </button>
            </div>
        </div>

        <!-- Indicador de tema default -->
        <div
            v-if="!theme.hasCustomTheme && page.props?.auth?.operador?.tipo_id === 1"
            class="text-center text-[9px] py-0.5 text-white"
            :style="{ backgroundColor: 'rgba(0,0,0,0.3)' }"
        >
            <i class="fas fa-info-circle mr-1"></i>
            Esta empresa usa el tema por defecto. Personaliza los colores en Configuración → Tema.
        </div>
    </header>
</template>

<style scoped>
img {
    max-height: 48px;
    width: auto;
    object-fit: contain;
}

@media (max-width: 640px) {
    img {
        max-height: 36px;
    }
}

button {
    transition: all 0.2s ease;
}
</style>