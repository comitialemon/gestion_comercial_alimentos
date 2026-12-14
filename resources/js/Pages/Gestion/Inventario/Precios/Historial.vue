<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { Link, router } from '@inertiajs/vue3'
import { ref } from 'vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
    producto: { type: Object, required: true },
    bitacora: { type: Array, default: () => [] },
    aprobadosFuturos: { type: Array, default: () => [] }, // Aquí vienen pendientes y aprobados
    pendientes: { type: Array, default: () => [] },
})

// Pestaña activa por defecto
const tabActiva = ref((props.aprobadosFuturos?.length || 0) > 0 ? 'futuros' : 'bitacora')
const actualizando = ref(false)

const refrescar = () => {
    actualizando.value = true
    router.reload({
        only: ['bitacora', 'aprobadosFuturos', 'pendientes'],
        preserveScroll: true,
        preserveState: true,
        onFinish: () => { actualizando.value = false }
    })
}

const tipoLabel = (tipo) => {
    if (tipo === 'BASE') return 'Base'
    if (tipo === 'SUCURSAL') return 'Sucursal'
    if (tipo === 'MAYORISTA') return 'Mayorista'
    return tipo
}

const tipoBadgeClass = (tipo) => {
    if (tipo === 'BASE') return 'bg-blue-100 text-blue-700'
    if (tipo === 'SUCURSAL') return 'bg-purple-100 text-purple-700'
    if (tipo === 'MAYORISTA') return 'bg-amber-100 text-amber-700'
    return 'bg-gray-100 text-gray-700'
}

const formatearFecha = (fecha) => {
    if (!fecha) return '-'
    return new Date(fecha).toLocaleDateString('es-BO', { year: 'numeric', month: 'short', day: 'numeric' })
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
                            <h1 class="text-base sm:text-lg font-bold text-gray-800 truncate">{{ producto?.Detalle }}</h1>
                            <p class="text-[10px] sm:text-xs text-gray-500 font-mono">{{ producto?.Codigo }}</p>
                        </div>
                    </div>
                    
                    <!-- 🔥 BOTÓN ACTUALIZAR -->
                    <button @click="refrescar" :disabled="actualizando"
                            class="w-full sm:w-auto px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg text-xs font-semibold flex items-center justify-center gap-1.5 transition hover:bg-gray-50 disabled:opacity-50">
                        <i :class="actualizando ? 'fas fa-spinner fa-spin' : 'fas fa-sync-alt'"></i>
                        {{ actualizando ? 'Actualizando...' : 'Actualizar' }}
                    </button>
                </div>

                <!-- Pestañas -->
                <div class="flex border-b border-gray-200 mb-4 overflow-x-auto">
                    <button @click="tabActiva = 'futuros'"
                            class="px-4 py-2 text-xs sm:text-sm font-medium border-b-2 transition whitespace-nowrap"
                            :class="tabActiva === 'futuros' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700'">
                        <i class="fas fa-calendar-alt mr-1"></i> Próximos Cambios
                        <span v-if="aprobadosFuturos.length > 0" class="ml-1 bg-blue-100 text-blue-700 px-1.5 py-0.5 rounded-full text-[10px]">{{ aprobadosFuturos.length }}</span>
                    </button>
                    <button @click="tabActiva = 'bitacora'"
                            class="px-4 py-2 text-xs sm:text-sm font-medium border-b-2 transition whitespace-nowrap"
                            :class="tabActiva === 'bitacora' ? 'border-gray-800 text-gray-800' : 'border-transparent text-gray-500 hover:text-gray-700'">
                        <i class="fas fa-history mr-1"></i> Historial (Aplicados)
                    </button>
                </div>

                <!-- CONTENIDO: PRÓXIMOS CAMBIOS (Pendientes y Aprobados) -->
                <div v-show="tabActiva === 'futuros'">
                    <div class="bg-white rounded-lg shadow-sm overflow-hidden border border-blue-100">
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-xs">
                                <thead class="bg-blue-50 border-b border-blue-100">
                                    <tr>
                                        <th class="px-2 py-2 text-left font-semibold text-blue-800 text-[10px] uppercase">Vigencia</th>
                                        <th class="px-2 py-2 text-left font-semibold text-blue-800 text-[10px] uppercase">Estado</th>
                                        <th class="px-2 py-2 text-left font-semibold text-blue-800 text-[10px] uppercase">Tipo</th>
                                        <th class="px-2 py-2 text-left font-semibold text-blue-800 text-[10px] uppercase">Aplica a</th>
                                        <th class="px-2 py-2 text-right font-semibold text-blue-800 text-[10px] uppercase">Antes</th>
                                        <th class="px-2 py-2 text-right font-semibold text-blue-800 text-[10px] uppercase">Después</th>
                                        <th class="px-2 py-2 text-left font-semibold text-blue-800 text-[10px] uppercase">Operadores</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <template v-for="s in aprobadosFuturos" :key="s.IdSolicitud">
                                        <tr v-for="d in s.detalles" :key="d.IdSolicitudDetalle" class="hover:bg-gray-50">
                                            <td class="px-2 py-1.5 font-bold text-blue-700 whitespace-nowrap text-[10px]">
                                                {{ formatearFecha(s.FechaVigencia) }}
                                            </td>
                                            <td class="px-2 py-1.5 whitespace-nowrap">
                                                <span v-if="s.Estado === 'pendiente'" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-700 border border-amber-200">
                                                    SIN APROBACIÓN
                                                </span>
                                                <span v-else-if="s.Estado === 'aprobada'" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-green-100 text-green-700 border border-green-200">
                                                    APROBADO
                                                </span>
                                                <span v-else-if="s.Estado === 'rechazada'" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-red-100 text-red-700 border border-red-200">
                                                    RECHAZADO
                                                </span>
                                            </td>
                                            <td class="px-2 py-1.5">
                                                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold" :class="tipoBadgeClass(d.TipoPrecio)">
                                                    {{ tipoLabel(d.TipoPrecio) }}
                                                </span>
                                                <span v-if="d.Accion === 'CREAR'" class="ml-1 text-[9px] text-emerald-600 font-bold">NUEVO</span>
                                            </td>
                                            <td class="px-2 py-1.5 text-gray-600 text-[10px]">
                                                <div v-if="d.sucursalAfectada">{{ d.sucursalAfectada.Nombre }}</div>
                                                <div v-if="d.comisionistaAfectado" class="text-gray-500">{{ d.comisionistaAfectado.Nombre }}</div>
                                                <div v-if="!d.sucursalAfectada && !d.comisionistaAfectado">General (Todas)</div>
                                            </td>
                                            <td class="px-2 py-1.5 text-right font-mono text-gray-500 text-[10px]">
                                                {{ Number(d.PrecioAnterior).toFixed(2) }}
                                            </td>
                                            <td class="px-2 py-1.5 text-right font-mono font-bold text-blue-700 text-[10px]">
                                                {{ Number(d.PrecioNuevo).toFixed(2) }}
                                            </td>
                                            <td class="px-2 py-1.5 text-gray-600 text-[10px]">
                                                <div><span class="font-semibold">Sol:</span> {{ s.nombre_solicita }}</div>
                                                <div v-if="s.nombre_aprueba"><span class="font-semibold">Aprob:</span> {{ s.nombre_aprueba }}</div>
                                            </td>
                                        </tr>
                                    </template>
                                    <tr v-if="aprobadosFuturos.length === 0">
                                        <td colspan="7" class="px-4 py-8 text-center text-gray-400 text-xs">
                                            No hay cambios pendientes ni programados para el futuro.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- CONTENIDO: HISTORIAL (BITÁCORA) -->
                <div v-show="tabActiva === 'bitacora'">
                    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-xs">
                                <thead :style="{ backgroundColor: `var(--color-primary-50)` }">
                                    <tr>
                                        <th class="px-2 py-2 text-left font-semibold text-[10px] uppercase" :style="{ color: `var(--color-primary-700)` }">Aplicado</th>
                                        <th class="px-2 py-2 text-left font-semibold text-[10px] uppercase" :style="{ color: `var(--color-primary-700)` }">Vigencia</th>
                                        <th class="px-2 py-2 text-left font-semibold text-[10px] uppercase" :style="{ color: `var(--color-primary-700)` }">Tipo</th>
                                        <th class="px-2 py-2 text-left font-semibold text-[10px] uppercase" :style="{ color: `var(--color-primary-700)` }">Aplica a</th>
                                        <th class="px-2 py-2 text-right font-semibold text-[10px] uppercase" :style="{ color: `var(--color-primary-700)` }">Antes</th>
                                        <th class="px-2 py-2 text-right font-semibold text-[10px] uppercase" :style="{ color: `var(--color-primary-700)` }">Después</th>
                                        <th class="px-2 py-2 text-left font-semibold text-[10px] uppercase" :style="{ color: `var(--color-primary-700)` }">Operadores</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="b in bitacora" :key="b.IdBitacora" class="hover:bg-gray-50">
                                        <td class="px-2 py-1.5 text-gray-600 whitespace-nowrap text-[10px]">
                                            {{ new Date(b.FechaAplicado).toLocaleString() }}
                                        </td>
                                        <td class="px-2 py-1.5 text-gray-500 whitespace-nowrap text-[10px]">
                                            {{ formatearFecha(b.FechaVigencia) }}
                                        </td>
                                        <td class="px-2 py-1.5">
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold" :class="tipoBadgeClass(b.TipoPrecio)">
                                                {{ tipoLabel(b.TipoPrecio) }}
                                            </span>
                                            <span v-if="b.Accion === 'CREAR'" class="ml-1 text-[9px] text-emerald-600 font-bold">NUEVO</span>
                                        </td>
                                        <td class="px-2 py-1.5 text-gray-600 text-[10px]">
                                            <div v-if="b.sucursal_afectada">{{ b.sucursal_afectada.Nombre }}</div>
                                            <div v-if="b.comisionista_afectado" class="text-gray-500">{{ b.comisionista_afectado.Nombre }}</div>
                                            <div v-if="!b.sucursal_afectada && !b.comisionista_afectado">General (Todas)</div>
                                        </td>
                                        <td class="px-2 py-1.5 text-right font-mono text-gray-500 text-[10px]">
                                            {{ Number(b.PrecioAnterior).toFixed(2) }}
                                        </td>
                                        <td class="px-2 py-1.5 text-right font-mono font-bold text-gray-800 text-[10px]">
                                            {{ Number(b.PrecioNuevo).toFixed(2) }}
                                        </td>
                                        <td class="px-2 py-1.5 text-gray-600 text-[10px]">
                                            <div><span class="font-semibold">Sol:</span> {{ b.nombre_solicita }}</div>
                                            <div><span class="font-semibold">Aprob:</span> {{ b.nombre_aprueba }}</div>
                                        </td>
                                    </tr>
                                    <tr v-if="bitacora.length === 0">
                                        <td colspan="7" class="px-4 py-8 text-center text-gray-400 text-xs">
                                            No hay cambios aplicados aún.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</template>