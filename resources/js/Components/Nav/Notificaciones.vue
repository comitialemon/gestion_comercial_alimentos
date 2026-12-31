<script setup>
import { ref, onMounted, onUnmounted, computed, inject } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import axios from 'axios'

const page = usePage()
const toast = inject('toast')

const API_MIS_NOTIFICACIONES = '/gestion/menu/mis-notificaciones'

const theme = computed(() => page.props?.theme || {
    primary: '#1f2937', primary_rgb: '31, 41, 55', secondary: '#4b5563', hasCustomTheme: false, text_light: '#ffffff'
})

const notificaciones = ref({ total: 0, modulos: [] })
const productosPendientes = ref([])
const preciosPendientes = ref([])
const personalizadas = ref({ total: 0, items: [] })

const cargando = ref(false)
const abierto = ref(false)
const isMobile = ref(window.innerWidth < 768)
const tabActiva = ref('sistema')
const procesando = ref(false)

const handleResize = () => { isMobile.value = window.innerWidth < 768 }

const tieneNotificacionesSistema = computed(() => notificaciones.value.total > 0 || notificaciones.value.modulos.length > 0)
const tieneNotificacionesProductos = computed(() => productosPendientes.value.length > 0)
const tieneNotificacionesPrecios = computed(() => preciosPendientes.value.length > 0)
const tieneNotificacionesPersonalizadas = computed(() => (personalizadas.value?.items?.length || 0) > 0)

const inicializarTab = () => {
    if (tieneNotificacionesPersonalizadas.value) tabActiva.value = 'personalizadas'
    else if (tieneNotificacionesSistema.value) tabActiva.value = 'sistema'
    else if (tieneNotificacionesProductos.value) tabActiva.value = 'productos'
    else if (tieneNotificacionesPrecios.value) tabActiva.value = 'precios'
}

const hayNotificaciones = computed(() =>
    notificaciones.value.total > 0 ||
    productosPendientes.value.length > 0 ||
    preciosPendientes.value.length > 0 ||
    (personalizadas.value?.total || 0) > 0
)

const totalGlobal = computed(() =>
    notificaciones.value.total +
    productosPendientes.value.length +
    preciosPendientes.value.length +
    (personalizadas.value?.total || 0)
)

const buttonStyle = computed(() => ({ backgroundColor: 'rgba(255,255,255,0.1)', color: 'var(--color-text-light)' }))
const buttonActiveStyle = computed(() => ({ backgroundColor: 'rgba(255,255,255,0.25)', color: 'var(--color-text-light)' }))
const headerStyle = computed(() => ({ backgroundColor: `rgba(var(--color-primary-rgb), 0.1)`, borderBottomColor: `rgba(var(--color-primary-rgb), 0.2)` }))
const headerTextStyle = computed(() => ({ color: `var(--color-primary)` }))
const badgeStyle = computed(() => ({ backgroundColor: `var(--color-primary)`, color: `var(--color-text-light)` }))
const badgePendienteStyle = computed(() => ({ backgroundColor: `var(--color-primary)`, color: `var(--color-text-light)` }))
const spinnerStyle = computed(() => ({ color: `var(--color-primary)` }))

const cargarNotificaciones = async () => {
    cargando.value = true
    try {
        const [resSistema, resProductos, resPrecios, resPersonalizadas] = await Promise.allSettled([
            axios.get('/api/mis-notificaciones'),
            axios.get('/api/notificaciones/pendientes'),
            axios.get('/api/precios/pendientes-aprobador'),
            axios.get(API_MIS_NOTIFICACIONES),
        ])

        notificaciones.value = (resSistema.status === 'fulfilled' && resSistema.value.data) ? resSistema.value.data : { total: 0, modulos: [] }
        productosPendientes.value = (resProductos.status === 'fulfilled' && resProductos.value.data) ? resProductos.value.data : []
        preciosPendientes.value = (resPrecios.status === 'fulfilled' && resPrecios.value.data) ? resPrecios.value.data : []
        personalizadas.value = (resPersonalizadas.status === 'fulfilled' && resPersonalizadas.value.data) ? resPersonalizadas.value.data : { total: 0, items: [] }

        inicializarTab()
    } catch (error) {
        console.error('Error cargando notificaciones:', error)
    } finally {
        cargando.value = false
    }
}

const aprobarProducto = async (votoId) => {
    try {
        await axios.post(`/gestion/inventario/productos-aprobacion/votar/${votoId}`, { estado: 'aprobado' })
        await cargarNotificaciones()
        toast?.success('✅ Aprobado', 'Producto aprobado correctamente')
    } catch (error) { toast?.error('❌ Error', 'Error al aprobar el producto') }
}

const rechazarProducto = async (votoId) => {
    const comentario = prompt('Ingrese un motivo de rechazo (opcional):')
    try {
        await axios.post(`/gestion/inventario/productos-aprobacion/votar/${votoId}`, { estado: 'rechazado', comentario: comentario || '' })
        await cargarNotificaciones()
        toast?.success('✅ Rechazado', 'Producto rechazado correctamente')
    } catch (error) { toast?.error('❌ Error', 'Error al rechazar el producto') }
}

const aprobarPrecio = async (votoId) => {
    if (procesando.value) return
    procesando.value = true
    try {
        const { data } = await axios.post(`/gestion/inventario/precios/votar/${votoId}`, { estado: 'aprobado', comentario: '' })
        if (data.success) {
            await cargarNotificaciones()
            toast?.success('✅ Aprobado', `Cambio de precio aprobado. Estado: ${data.estado_solicitud}`)
        } else {
            toast?.error('Error', data.message)
        }
    } catch (error) {
        toast?.error('Error', error.response?.data?.message || 'Error al aprobar')
    } finally {
        procesando.value = false
    }
}

const rechazarPrecio = async (votoId) => {
    const comentario = prompt('Motivo del rechazo (opcional):')
    if (comentario === null) return

    if (procesando.value) return
    procesando.value = true
    try {
        const { data } = await axios.post(`/gestion/inventario/precios/votar/${votoId}`, { estado: 'rechazado', comentario: comentario })
        if (data.success) {
            await cargarNotificaciones()
            toast?.success('Rechazado', 'Cambio de precio rechazado')
        } else {
            toast?.error('Error', data.message)
        }
    } catch (error) {
        toast?.error('Error', error.response?.data?.message || 'Error al rechazar')
    } finally {
        procesando.value = false
    }
}

// 🔥 Navega y marca leída (clic en contenido)
const abrirPersonalizada = async (item) => {
    abierto.value = false
    if (!item.Leida) {
        await marcarLeidaPersonalizada(item, { navegar: false })
    }
    if (item.Url) router.visit(item.Url)
}

// 🔥 Marca leída. Si navegar=false, solo desaparece y se queda en la página.
const marcarLeidaPersonalizada = async (item, { navegar = false } = {}) => {
    if (item.Leida) {
        if (navegar && item.Url) router.visit(item.Url)
        return
    }

    const idx = personalizadas.value.items.findIndex(
        i => i.IdNotificacionPersonalizada === item.IdNotificacionPersonalizada
    )
    if (idx >= 0) personalizadas.value.items.splice(idx, 1)
    personalizadas.value.total = Math.max(0, (personalizadas.value.total || 1) - 1)

    try {
        await axios.post(`${API_MIS_NOTIFICACIONES}/${item.IdNotificacionPersonalizada}/leer`)
        if (navegar && item.Url) router.visit(item.Url)
    } catch (e) {
        toast?.error('Error', 'No se pudo marcar como leída')
        await cargarNotificaciones()
    }
}

const marcarTodasPersonalizadas = async () => {
    try {
        await axios.post(`${API_MIS_NOTIFICACIONES}/leer-todas`)
        personalizadas.value.items = []
        personalizadas.value.total = 0
        toast?.success('Listo', 'Notificaciones marcadas como leídas')
    } catch (e) {
        toast?.error('Error', 'No se pudieron marcar como leídas')
    }
}

const irANotificacion = (url) => {
    abierto.value = false
    router.visit(url)
}

const toggleDropdown = () => {
    if (!abierto.value) cargarNotificaciones()
    abierto.value = !abierto.value
}

const handleClickOutside = (event) => {
    const element = document.querySelector('.notificaciones-dropdown')
    if (element && !element.contains(event.target)) abierto.value = false
}

const formatearFecha = (fecha) => {
    if (!fecha) return ''
    const date = new Date(fecha)
    const hoy = new Date()
    const diff = hoy - date
    const dias = Math.floor(diff / (1000 * 60 * 60 * 24))
    if (dias === 0) return 'Hoy'
    if (dias === 1) return 'Ayer'
    if (dias < 7) return `Hace ${dias} días`
    return date.toLocaleDateString('es-BO')
}

const tipoLabel = (tipo) => {
    if (tipo === 'BASE') return 'Base'
    if (tipo === 'SUCURSAL') return 'Sucursal'
    if (tipo === 'MAYORISTA') return 'Mayorista'
    return tipo
}

let intervalo
onMounted(() => {
    document.addEventListener('click', handleClickOutside)
    window.addEventListener('resize', handleResize)
    cargarNotificaciones()
    intervalo = setInterval(cargarNotificaciones, 30000)
})

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside)
    window.removeEventListener('resize', handleResize)
    if (intervalo) clearInterval(intervalo)
})
</script>

<template>
    <div class="relative notificaciones-dropdown">
        <button
            @click="toggleDropdown"
            class="relative p-1.5 sm:p-2 rounded-lg transition flex-shrink-0"
            :class="{ 'animate-pulse ring-2 ring-yellow-400 ring-opacity-75': hayNotificaciones }"
            :style="hayNotificaciones ? buttonActiveStyle : buttonStyle"
            title="Notificaciones"
        >
            <i class="fas fa-bell text-xs sm:text-sm"></i>
            <span
                v-if="totalGlobal > 0"
                class="absolute -top-1 -right-1 text-white text-[9px] sm:text-[10px] font-bold rounded-full min-w-[16px] sm:min-w-[18px] h-[16px] sm:h-[18px] flex items-center justify-center px-0.5 sm:px-1 animate-bounce"
                :style="badgePendienteStyle"
            >
                {{ totalGlobal > 99 ? '99+' : totalGlobal }}
            </span>
        </button>

        <div
            v-if="abierto"
            :class="isMobile
                ? 'fixed left-1/2 -translate-x-1/2 top-16 w-[calc(100vw-1rem)] max-h-[calc(100vh-5rem)]'
                : 'absolute right-0 mt-2 w-[440px] max-h-[520px]'"
            class="bg-white rounded-lg shadow-xl z-[60] overflow-hidden border border-gray-200 flex flex-col"
        >
            <div class="border-b flex-shrink-0" :style="headerStyle">
                <div class="flex items-center justify-between px-3 pt-2.5 pb-1">
                    <h3 class="text-xs sm:text-sm font-semibold" :style="headerTextStyle">
                        <i class="fas fa-bell mr-1 sm:mr-2 text-xs sm:text-sm"></i> Notificaciones
                    </h3>
                    <span v-if="totalGlobal > 0" class="text-[10px] sm:text-xs text-white px-1.5 sm:px-2 py-0.5 rounded-full" :style="badgeStyle">{{ totalGlobal }}</span>
                </div>

                <div class="flex gap-1 px-2 mt-1 overflow-x-auto">
                    <button
                        @click="tabActiva = 'personalizadas'"
                        class="px-3 py-1.5 text-xs font-medium rounded-t-lg transition-colors whitespace-nowrap"
                        :class="tabActiva === 'personalizadas' ? 'bg-white text-gray-800 shadow-sm' : 'text-gray-600 hover:bg-white/50'"
                    >
                        <i class="fas fa-user-check mr-1 text-[10px]"></i>
                        Mis Pedidos
                        <span v-if="personalizadas.total > 0" class="ml-1 text-[9px] bg-blue-500 text-white px-1.5 py-0.5 rounded-full">{{ personalizadas.total }}</span>
                    </button>
                    <button
                        @click="tabActiva = 'sistema'"
                        class="px-3 py-1.5 text-xs font-medium rounded-t-lg transition-colors whitespace-nowrap"
                        :class="tabActiva === 'sistema' ? 'bg-white text-gray-800 shadow-sm' : 'text-gray-600 hover:bg-white/50'"
                    >
                        Sistema
                        <span v-if="notificaciones.total > 0" class="ml-1 text-[9px] bg-red-500 text-white px-1.5 py-0.5 rounded-full">{{ notificaciones.total }}</span>
                    </button>
                    <button
                        @click="tabActiva = 'productos'"
                        class="px-3 py-1.5 text-xs font-medium rounded-t-lg transition-colors whitespace-nowrap"
                        :class="tabActiva === 'productos' ? 'bg-white text-gray-800 shadow-sm' : 'text-gray-600 hover:bg-white/50'"
                    >
                        Productos
                        <span v-if="productosPendientes.length > 0" class="ml-1 text-[9px] bg-amber-500 text-white px-1.5 py-0.5 rounded-full">{{ productosPendientes.length }}</span>
                    </button>
                    <button
                        @click="tabActiva = 'precios'"
                        class="px-3 py-1.5 text-xs font-medium rounded-t-lg transition-colors whitespace-nowrap"
                        :class="tabActiva === 'precios' ? 'bg-white text-gray-800 shadow-sm' : 'text-gray-600 hover:bg-white/50'"
                    >
                        Precios
                        <span v-if="preciosPendientes.length > 0" class="ml-1 text-[9px] bg-emerald-500 text-white px-1.5 py-0.5 rounded-full">{{ preciosPendientes.length }}</span>
                    </button>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto bg-white">
                <div v-if="cargando" class="flex justify-center py-6">
                    <i class="fas fa-spinner fa-spin text-base" :style="spinnerStyle"></i>
                </div>

                <div v-else-if="tabActiva === 'personalizadas'">
                    <div v-if="!tieneNotificacionesPersonalizadas" class="text-center py-8 text-gray-400">
                        <i class="fas fa-check-circle text-2xl mb-1 block text-emerald-400"></i>
                        <p class="text-xs">No tienes notificaciones personalizadas pendientes.</p>
                    </div>
                    <div v-else>
                        <div
                            v-for="item in personalizadas.items"
                            :key="item.IdNotificacionPersonalizada"
                            class="flex items-start gap-2.5 px-3 py-2.5 border-b border-gray-100 hover:bg-blue-50/40 bg-blue-50/20 transition"
                        >
                            <div
                                @click="abrirPersonalizada(item)"
                                class="w-7 h-7 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5 cursor-pointer"
                                :class="item.Tipo?.Color || 'text-blue-600 bg-blue-100'"
                            >
                                <i :class="['fas', item.Tipo?.Icono || 'fa-bell', 'text-[10px]']"></i>
                            </div>

                            <div class="flex-1 min-w-0 cursor-pointer" @click="abrirPersonalizada(item)">
                                <div class="flex items-center gap-1.5">
                                    <p class="text-[11px] font-bold text-gray-800 truncate">{{ item.Titulo }}</p>
                                    <span class="w-1.5 h-1.5 rounded-full bg-blue-500 flex-shrink-0" title="No leída"></span>
                                </div>
                                <p v-if="item.Mensaje" class="text-[10px] text-gray-600 truncate">{{ item.Mensaje }}</p>
                                <p class="text-[9px] text-gray-400 mt-0.5 flex items-center gap-1">
                                    <i class="far fa-clock"></i>
                                    {{ formatearFecha(item.FechaCreacion) }}
                                    <span v-if="item.Tipo?.Nombre" class="ml-1 px-1.5 py-0.5 rounded-full bg-gray-100 text-gray-500 text-[8px] uppercase tracking-wide">
                                        {{ item.Tipo.Nombre }}
                                    </span>
                                </p>
                            </div>

                            <!-- Botón Leída: NO navega, solo desaparece -->
                            <button
                                @click.stop="marcarLeidaPersonalizada(item)"
                                class="flex-shrink-0 mt-1 px-1.5 sm:px-2 py-1 text-[9px] font-semibold rounded-md bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 transition"
                                title="Marcar como leída"
                            >
                                <i class="fas fa-check"></i>
                                <span class="hidden sm:inline ml-0.5">Leída</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div v-else-if="tabActiva === 'sistema'">
                    <div v-if="notificaciones.modulos.length === 0" class="text-center py-8 text-gray-400">
                        <i class="fas fa-check-circle text-2xl mb-1 block text-emerald-400"></i>
                        <p class="text-xs">Todo al día en el sistema.</p>
                    </div>
                    <div v-else>
                        <div v-for="mod in notificaciones.modulos" :key="mod.tipo" class="mb-1">
                            <div class="px-3 py-1.5 bg-gray-50 border-y border-gray-100 flex justify-between items-center sticky top-0 z-10">
                                <span class="text-[10px] font-bold text-gray-500 uppercase flex items-center gap-1.5">
                                    <i :class="['fas', mod.icono, 'text-[10px]']"></i> {{ mod.titulo }}
                                </span>
                                <span class="text-[9px] bg-gray-200 text-gray-600 px-1.5 py-0.5 rounded-full font-bold">{{ mod.cantidad }} en total</span>
                            </div>

                            <div
                                v-for="item in mod.items"
                                :key="item.id"
                                @click="irANotificacion(item.url || mod.url)"
                                class="flex items-start gap-2.5 px-3 py-2.5 border-b border-gray-100 hover:bg-gray-50 cursor-pointer transition"
                            >
                                <div class="w-7 h-7 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5" :class="mod.color">
                                    <i :class="['fas', mod.icono, 'text-[10px]']"></i>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-[11px] font-bold text-gray-800 truncate">{{ item.titulo }}</p>
                                    <p class="text-[10px] text-gray-600 truncate">{{ item.subtitulo }}</p>
                                    <p class="text-[9px] text-gray-400 mt-0.5"><i class="far fa-clock mr-1"></i>{{ item.tiempo }}</p>
                                </div>
                                <i class="fas fa-chevron-right text-[8px] text-gray-300 mt-2.5"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else-if="tabActiva === 'productos'">
                    <div v-if="productosPendientes.length === 0" class="text-center py-8 text-gray-400">
                        <i class="fas fa-check-circle text-2xl mb-1 block text-emerald-400"></i>
                        <p class="text-xs">No hay productos pendientes.</p>
                    </div>
                    <div v-else>
                        <div v-for="notif in productosPendientes" :key="notif.IdProductoAprobacionSolicitud" class="p-3 border-b border-gray-100 hover:bg-gray-50 transition">
                            <div class="flex justify-between items-start mb-2">
                                <div class="flex-1">
                                    <p class="text-[11px] font-bold text-gray-800 line-clamp-2">{{ notif.producto?.Detalle || 'Producto' }}</p>
                                    <p class="text-[10px] text-gray-500 mt-0.5"><i class="fas fa-box mr-1"></i> Cód: {{ notif.producto?.Codigo }}</p>
                                    <p class="text-[10px] text-gray-400 mt-0.5"><i class="far fa-clock mr-1"></i> {{ formatearFecha(notif.FechaSolicitud) }}</p>
                                </div>
                            </div>
                            <div class="flex gap-2 mt-1">
                                <button @click="aprobarProducto(notif.IdProductoAprobacionVoto)" class="flex-1 px-2 py-1.5 bg-green-600 text-white text-[10px] rounded hover:bg-green-700 transition"><i class="fas fa-check mr-1"></i> Aprobar</button>
                                <button @click="rechazarProducto(notif.IdProductoAprobacionVoto)" class="flex-1 px-2 py-1.5 bg-red-600 text-white text-[10px] rounded hover:bg-red-700 transition"><i class="fas fa-times mr-1"></i> Rechazar</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else-if="tabActiva === 'precios'">
                    <div v-if="preciosPendientes.length === 0" class="text-center py-8 text-gray-400">
                        <i class="fas fa-check-circle text-2xl mb-1 block text-emerald-400"></i>
                        <p class="text-xs">No hay cambios de precio pendientes.</p>
                    </div>
                    <div v-else>
                        <div v-for="sol in preciosPendientes" :key="sol.IdSolicitud" class="p-3 border-b border-gray-100 hover:bg-gray-50 transition">
                            <div class="flex justify-between items-start mb-2">
                                <div class="flex-1">
                                    <p class="text-[11px] font-bold text-gray-800 line-clamp-2">{{ sol.producto?.Detalle || 'Producto' }}</p>
                                    <p class="text-[10px] text-gray-500 mt-0.5"><i class="fas fa-box mr-1"></i> Cód: {{ sol.producto?.Codigo }}</p>
                                    <p class="text-[10px] text-gray-500 mt-0.5"><i class="fas fa-user mr-1"></i> Solicitó: <strong>{{ sol.solicitante }}</strong></p>
                                    <p class="text-[10px] text-gray-400 mt-0.5"><i class="far fa-clock mr-1"></i> {{ formatearFecha(sol.FechaSolicitud) }}</p>
                                </div>
                            </div>

                            <div class="bg-gray-50 rounded p-1.5 mb-2 space-y-0.5">
                                <div v-for="d in sol.detalles" :key="d.IdSolicitudDetalle" class="flex justify-between text-[9px] text-gray-600">
                                    <span>
                                        <strong>{{ tipoLabel(d.TipoPrecio) }}</strong>
                                        <span v-if="d.sucursal_nombre"> · {{ d.sucursal_nombre }}</span>
                                        <span v-if="d.comisionista_nombre"> · {{ d.comisionista_nombre }}</span>
                                        <span v-if="d.Accion === 'CREAR'" class="ml-1 text-emerald-700 font-bold">(NUEVO)</span>
                                    </span>
                                    <span class="font-mono">{{ Number(d.PrecioAnterior).toFixed(2) }} → {{ Number(d.PrecioNuevo).toFixed(2) }}</span>
                                </div>
                            </div>

                            <div class="flex gap-2 mt-1">
                                <button
                                    @click="aprobarPrecio(sol.IdVoto)"
                                    :disabled="procesando"
                                    class="flex-1 px-2 py-1.5 bg-green-600 text-white text-[10px] rounded hover:bg-green-700 transition disabled:opacity-50"
                                >
                                    <i class="fas fa-check mr-1"></i> Aprobar
                                </button>
                                <button
                                    @click="rechazarPrecio(sol.IdVoto)"
                                    :disabled="procesando"
                                    class="flex-1 px-2 py-1.5 bg-red-600 text-white text-[10px] rounded hover:bg-red-700 transition disabled:opacity-50"
                                >
                                    <i class="fas fa-times mr-1"></i> Rechazar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="tabActiva === 'personalizadas' && personalizadas.total > 0" class="px-3 py-2 border-t bg-gray-50 text-center flex-shrink-0 flex items-center justify-between gap-2">
                <span class="text-[10px] text-gray-500">{{ personalizadas.total }} sin leer</span>
                <button
                    @click="marcarTodasPersonalizadas"
                    class="text-[10px] sm:text-xs font-medium transition hover:underline"
                    :style="{ color: 'var(--color-primary)' }"
                >
                    Marcar todas como leídas
                </button>
            </div>
            <div v-if="tabActiva === 'productos'" class="px-3 py-2 border-t bg-gray-50 text-center flex-shrink-0">
                <Link href="/gestion/inventario/productos-aprobacion/pendientes" class="text-[10px] sm:text-xs font-medium transition hover:underline" :style="{ color: 'var(--color-primary)' }">
                    Ver todos los productos <i class="fas fa-arrow-right ml-1 text-[8px]"></i>
                </Link>
            </div>
            <div v-if="tabActiva === 'precios'" class="px-3 py-2 border-t bg-gray-50 text-center flex-shrink-0">
                <Link href="/gestion/inventario/precios/pendientes" class="text-[10px] sm:text-xs font-medium transition hover:underline" :style="{ color: 'var(--color-primary)' }">
                    Ver todos los cambios de precio <i class="fas fa-arrow-right ml-1 text-[8px]"></i>
                </Link>
            </div>
        </div>
    </div>
</template>

<style scoped>
.line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
@keyframes pulse-ring { 0% { box-shadow: 0 0 0 0 rgba(234, 179, 8, 0.7); } 70% { box-shadow: 0 0 0 6px rgba(234, 179, 8, 0); } 100% { box-shadow: 0 0 0 0 rgba(234, 179, 8, 0); } }
.animate-pulse { animation: pulse-ring 1.5s cubic-bezier(0.4, 0, 0.6, 1) infinite; }
</style>