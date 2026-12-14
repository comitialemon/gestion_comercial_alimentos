<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { Link, router } from '@inertiajs/vue3'
import { ref } from 'vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
    pendientes: { type: Object, required: true },
    aprobadas: { type: Object, required: true },
    filtros: { type: Object, default: () => ({}) },
})

const search = ref(props.filtros?.search || '')
const actualizando = ref(false)
const tabActiva = ref('pendientes')

const refrescar = () => {
    actualizando.value = true
    router.reload({
        only: ['pendientes', 'aprobadas'],
        preserveScroll: true,
        preserveState: true,
        onFinish: () => { actualizando.value = false }
    })
}

let timeout
const onSearch = () => {
    clearTimeout(timeout)
    timeout = setTimeout(() => {
        router.get('/gestion/inventario/precios/mis-solicitudes', 
            { search: search.value || undefined }, 
            { preserveState: true, replace: true }
        )
    }, 400)
}

const tipoLabel = (tipo) => {
    if (tipo === 'BASE') return 'Base'
    if (tipo === 'SUCURSAL') return 'Sucursal'
    if (tipo === 'MAYORISTA') return 'Mayorista'
    return tipo
}

const formatearFecha = (fecha) => {
    if (!fecha) return '-'
    return new Date(fecha).toLocaleDateString('es-BO', { year: 'numeric', month: 'short', day: 'numeric' })
}

const getEstadoBadge = (estado) => {
    switch (estado) {
        case 'pendiente': return 'bg-amber-100 text-amber-800 border-amber-200'
        case 'aprobada': return 'bg-green-100 text-green-800 border-green-200'
        case 'rechazada': return 'bg-red-100 text-red-800 border-red-200'
        default: return 'bg-gray-100 text-gray-800'
    }
}

const getEstadoTexto = (estado) => {
    switch (estado) {
        case 'pendiente': return 'PENDIENTE'
        case 'aprobada': return 'APROBADA'
        case 'rechazada': return 'RECHAZADA'
        default: return estado
    }
}
</script>

<template>
    <div class="min-h-screen" :style="{ backgroundColor: `var(--color-primary-50)` }">
        <div class="py-3 px-3 sm:py-4 sm:px-4 lg:py-5 lg:px-6">
            <div class="max-w-6xl mx-auto">
                <!-- Header -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
                    <div class="flex items-center gap-2">
                        <Link href="/gestion/inventario/precios"
                              class="w-8 h-8 rounded-lg flex items-center justify-center hover:bg-gray-200 transition flex-shrink-0"
                              :style="{ backgroundColor: `var(--color-primary-100)` }">
                            <i class="fas fa-arrow-left text-sm" :style="{ color: `var(--color-primary-600)` }"></i>
                        </Link>
                        <div class="min-w-0">
                            <h1 class="text-base sm:text-lg font-bold text-gray-800 truncate">Mis Solicitudes</h1>
                            <p class="text-[10px] sm:text-xs text-gray-500">Seguimiento de cambios de esta sucursal</p>
                        </div>
                    </div>
                    
                    <div class="flex gap-2 w-full sm:w-auto">
                        <button @click="refrescar" :disabled="actualizando"
                                class="w-full sm:w-auto px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg text-xs font-semibold flex items-center justify-center gap-1.5 transition hover:bg-gray-50 disabled:opacity-50">
                            <i :class="actualizando ? 'fas fa-spinner fa-spin' : 'fas fa-sync-alt'"></i>
                            {{ actualizando ? 'Actualizando...' : 'Actualizar' }}
                        </button>
                    </div>
                </div>

                <!-- Buscador -->
                <div class="bg-white rounded-lg shadow-sm p-3 mb-4">
                    <div class="relative">
                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input type="text" v-model="search" @input="onSearch" placeholder="Buscar por código o nombre..."
                            class="w-full border rounded-md pl-9 pr-3 py-1.5 text-xs focus:ring-1 focus:outline-none"
                            :style="{ borderColor: `var(--color-primary-300)` }">
                    </div>
                </div>

                <!-- Pestañas -->
                <div class="flex border-b border-gray-200 mb-4 overflow-x-auto">
                    <button @click="tabActiva = 'pendientes'"
                            class="px-4 py-2 text-xs sm:text-sm font-medium border-b-2 transition whitespace-nowrap"
                            :class="tabActiva === 'pendientes' ? 'border-amber-500 text-amber-600' : 'border-transparent text-gray-500 hover:text-gray-700'">
                        <i class="fas fa-hourglass-half mr-1"></i> En Proceso
                        <span v-if="pendientes.total > 0" class="ml-1 bg-amber-100 text-amber-700 px-1.5 py-0.5 rounded-full text-[10px]">{{ pendientes.total }}</span>
                    </button>
                    <button @click="tabActiva = 'aprobadas'"
                            class="px-4 py-2 text-xs sm:text-sm font-medium border-b-2 transition whitespace-nowrap"
                            :class="tabActiva === 'aprobadas' ? 'border-green-600 text-green-700' : 'border-transparent text-gray-500 hover:text-gray-700'">
                        <i class="fas fa-check-circle mr-1"></i> Aprobadas
                        <span v-if="aprobadas.total > 0" class="ml-1 bg-green-100 text-green-700 px-1.5 py-0.5 rounded-full text-[10px]">{{ aprobadas.total }}</span>
                    </button>
                </div>

                <!-- CONTENIDO: PENDIENTES / EN PROCESO -->
                <div v-show="tabActiva === 'pendientes'" class="bg-white rounded-lg shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs">
                            <thead :style="{ backgroundColor: `var(--color-primary-50)` }">
                                <tr>
                                    <th class="px-3 py-2 text-left font-semibold text-[10px] uppercase text-gray-600">Fecha Sol.</th>
                                    <th class="px-3 py-2 text-left font-semibold text-[10px] uppercase text-gray-600">Producto</th>
                                    <th class="px-3 py-2 text-left font-semibold text-[10px] uppercase text-gray-600">Solicitó</th>
                                    <th class="px-3 py-2 text-center font-semibold text-[10px] uppercase text-gray-600">Vigencia</th>
                                    <th class="px-3 py-2 text-center font-semibold text-[10px] uppercase text-gray-600">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template v-for="s in pendientes.data" :key="s.IdSolicitud">
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2 text-gray-600 whitespace-nowrap">{{ formatearFecha(s.FechaSolicitud) }}</td>
                                        <td class="px-3 py-2">
                                            <p class="font-bold text-gray-800">{{ s.producto?.Detalle }}</p>
                                            <p class="text-[10px] text-gray-500 font-mono">{{ s.producto?.Codigo }}</p>
                                        </td>
                                        <td class="px-3 py-2 text-gray-600">{{ s.solicitante_nombre }}</td>
                                        <td class="px-3 py-2 text-center text-blue-600 font-semibold whitespace-nowrap">{{ formatearFecha(s.FechaVigencia) }}</td>
                                        <td class="px-3 py-2 text-center">
                                            <span class="px-2 py-1 rounded border text-[9px] font-bold" :class="getEstadoBadge(s.Estado)">
                                                {{ getEstadoTexto(s.Estado) }}
                                            </span>
                                        </td>
                                    </tr>
                                    <tr class="bg-gray-50/50">
                                        <td colspan="5" class="px-3 py-2 border-b border-gray-200">
                                            <div class="flex flex-wrap gap-2">
                                                <div v-for="d in s.detalles" :key="d.IdSolicitudDetalle" class="flex items-center gap-1 bg-white border rounded px-2 py-1 shadow-sm text-[10px]">
                                                    <span class="font-bold" :style="{ color: `var(--color-primary-600)` }">
                                                        {{ tipoLabel(d.TipoPrecio) }}
                                                        <!-- 🔥 AQUÍ VAN LOS NOMBRES -->
                                                        <span v-if="d.sucursal_afectada" class="text-gray-600 font-normal"> · {{ d.sucursal_afectada.Nombre }}</span>
                                                        <span v-if="d.comisionista_afectado" class="text-gray-600 font-normal"> · {{ d.comisionista_afectado.Nombre }}</span>
                                                    </span>
                                                    <span class="text-gray-400">|</span>
                                                    <span class="text-gray-600">{{ Number(d.PrecioAnterior).toFixed(2) }} → <strong class="text-gray-900">{{ Number(d.PrecioNuevo).toFixed(2) }}</strong></span>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                                <tr v-if="pendientes.data.length === 0">
                                    <td colspan="5" class="px-4 py-8 text-center text-gray-400 text-xs">
                                        <i class="fas fa-inbox text-xl mb-2 block text-gray-300"></i> No hay solicitudes en proceso.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <!-- Paginación Pendientes -->
                    <div v-if="pendientes.links && pendientes.links.length > 3" class="px-3 py-2 border-t bg-gray-50">
                        <div class="flex justify-center flex-wrap gap-1">
                            <Link v-for="link in pendientes.links" :key="link.label" :href="link.url || '#'"
                                  class="px-2.5 py-1 rounded border text-[11px]"
                                  :class="{'text-white border-transparent': link.active, 'bg-white text-gray-700 hover:bg-gray-100': !link.active && link.url, 'opacity-50': !link.url}"
                                  :style="link.active ? { backgroundColor: `var(--color-primary-600)` } : {}"
                                  v-html="link.label" />
                        </div>
                    </div>
                </div>

                <!-- CONTENIDO: APROBADAS -->
                <div v-show="tabActiva === 'aprobadas'" class="bg-white rounded-lg shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs">
                            <thead :style="{ backgroundColor: `var(--color-primary-50)` }">
                                <tr>
                                    <th class="px-3 py-2 text-left font-semibold text-[10px] uppercase text-gray-600">Fecha Sol.</th>
                                    <th class="px-3 py-2 text-left font-semibold text-[10px] uppercase text-gray-600">Producto</th>
                                    <th class="px-3 py-2 text-left font-semibold text-[10px] uppercase text-gray-600">Solicitó</th>
                                    <th class="px-3 py-2 text-center font-semibold text-[10px] uppercase text-gray-600">Vigencia</th>
                                    <th class="px-3 py-2 text-center font-semibold text-[10px] uppercase text-gray-600">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template v-for="s in aprobadas.data" :key="s.IdSolicitud">
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-3 py-2 text-gray-600 whitespace-nowrap">{{ formatearFecha(s.FechaSolicitud) }}</td>
                                        <td class="px-3 py-2">
                                            <p class="font-bold text-gray-800">{{ s.producto?.Detalle }}</p>
                                            <p class="text-[10px] text-gray-500 font-mono">{{ s.producto?.Codigo }}</p>
                                        </td>
                                        <td class="px-3 py-2 text-gray-600">{{ s.solicitante_nombre }}</td>
                                        <td class="px-3 py-2 text-center text-blue-600 font-semibold whitespace-nowrap">{{ formatearFecha(s.FechaVigencia) }}</td>
                                        <td class="px-3 py-2 text-center">
                                            <span class="px-2 py-1 rounded border text-[9px] font-bold" :class="getEstadoBadge(s.Estado)">
                                                {{ getEstadoTexto(s.Estado) }}
                                            </span>
                                        </td>
                                    </tr>
                                    <tr class="bg-gray-50/50">
                                        <td colspan="5" class="px-3 py-2 border-b border-gray-200">
                                            <div class="flex flex-wrap gap-2">
                                                <div v-for="d in s.detalles" :key="d.IdSolicitudDetalle" class="flex items-center gap-1 bg-white border rounded px-2 py-1 shadow-sm text-[10px]">
                                                    <span class="font-bold" :style="{ color: `var(--color-primary-600)` }">
                                                        {{ tipoLabel(d.TipoPrecio) }}
                                                        <!-- 🔥 AQUÍ VAN LOS NOMBRES -->
                                                        <span v-if="d.sucursal_afectada" class="text-gray-600 font-normal"> · {{ d.sucursal_afectada.Nombre }}</span>
                                                        <span v-if="d.comisionista_afectado" class="text-gray-600 font-normal"> · {{ d.comisionista_afectado.Nombre }}</span>
                                                    </span>
                                                    <span class="text-gray-400">|</span>
                                                    <span class="text-gray-600">{{ Number(d.PrecioAnterior).toFixed(2) }} → <strong class="text-gray-900">{{ Number(d.PrecioNuevo).toFixed(2) }}</strong></span>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                                <tr v-if="aprobadas.data.length === 0">
                                    <td colspan="5" class="px-4 py-8 text-center text-gray-400 text-xs">
                                        <i class="fas fa-check-circle text-xl mb-2 block text-gray-300"></i> No hay solicitudes aprobadas aún.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <!-- Paginación Aprobadas -->
                    <div v-if="aprobadas.links && aprobadas.links.length > 3" class="px-3 py-2 border-t bg-gray-50">
                        <div class="flex justify-center flex-wrap gap-1">
                            <Link v-for="link in aprobadas.links" :key="link.label" :href="link.url || '#'"
                                  class="px-2.5 py-1 rounded border text-[11px]"
                                  :class="{'text-white border-transparent': link.active, 'bg-white text-gray-700 hover:bg-gray-100': !link.active && link.url, 'opacity-50': !link.url}"
                                  :style="link.active ? { backgroundColor: `var(--color-primary-600)` } : {}"
                                  v-html="link.label" />
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</template>