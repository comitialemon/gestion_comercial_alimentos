<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
    producto: { type: Object, required: true },
    bitacora: { type: Array, default: () => [] },
    pendientes: { type: Array, default: () => [] },
})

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
</script>

<template>
    <div class="min-h-screen" :style="{ backgroundColor: `var(--color-primary-50)` }">
        <div class="py-3 px-3 sm:py-4 sm:px-4 lg:py-5 lg:px-6">
            <div class="max-w-5xl mx-auto">
                <!-- Header -->
                <div class="flex items-center gap-2 mb-4">
                    <Link href="/gestion/inventario/precios"
                          class="w-8 h-8 rounded-lg flex items-center justify-center hover:bg-gray-200"
                          :style="{ backgroundColor: `var(--color-primary-100)` }">
                        <i class="fas fa-arrow-left text-sm" :style="{ color: `var(--color-primary-600)` }"></i>
                    </Link>
                    <div class="flex-1">
                        <h1 class="text-base sm:text-lg font-bold text-gray-800">{{ producto?.Detalle }}</h1>
                        <p class="text-[10px] sm:text-xs text-gray-500 font-mono">{{ producto?.Codigo }}</p>
                    </div>
                </div>

                <!-- Pendientes -->
                <div v-if="pendientes.length > 0" class="mb-3 bg-amber-50 border border-amber-200 rounded-lg p-3">
                    <p class="text-xs font-semibold text-amber-800 mb-1">
                        <i class="fas fa-clock mr-1"></i> {{ pendientes.length }} solicitud(es) pendiente(s) de aprobación
                    </p>
                    <p class="text-[10px] text-amber-700">Los cambios aparecerán aquí cuando se aprueben.</p>
                </div>

                <!-- Tabla bitácora -->
                <div class="bg-white rounded-lg shadow-sm overflow-hidden">
                    <div class="px-3 py-2 border-b bg-gray-50">
                        <h2 class="text-xs font-semibold text-gray-700">
                            <i class="fas fa-history mr-1"></i> Historial de cambios aplicados
                        </h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs">
                            <thead :style="{ backgroundColor: `var(--color-primary-50)` }">
                                <tr>
                                    <th class="px-2 py-2 text-left font-semibold text-[10px]" :style="{ color: `var(--color-primary-700)` }">Fecha</th>
                                    <th class="px-2 py-2 text-left font-semibold text-[10px]" :style="{ color: `var(--color-primary-700)` }">Tipo</th>
                                    <th class="px-2 py-2 text-left font-semibold text-[10px]" :style="{ color: `var(--color-primary-700)` }">Sucursal</th>
                                    <th class="px-2 py-2 text-left font-semibold text-[10px]" :style="{ color: `var(--color-primary-700)` }">Comisionista</th>
                                    <th class="px-2 py-2 text-right font-semibold text-[10px]" :style="{ color: `var(--color-primary-700)` }">Antes</th>
                                    <th class="px-2 py-2 text-right font-semibold text-[10px]" :style="{ color: `var(--color-primary-700)` }">Después</th>
                                    <th class="px-2 py-2 text-left font-semibold text-[10px]" :style="{ color: `var(--color-primary-700)` }">Solicitó</th>
                                    <th class="px-2 py-2 text-left font-semibold text-[10px]" :style="{ color: `var(--color-primary-700)` }">Aprobó</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="b in bitacora" :key="b.IdBitacora" class="hover:bg-gray-50">
                                    <td class="px-2 py-1.5 text-gray-600 whitespace-nowrap">
                                        {{ new Date(b.FechaAplicado).toLocaleString() }}
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold" :class="tipoBadgeClass(b.TipoPrecio)">
                                            {{ tipoLabel(b.TipoPrecio) }}
                                        </span>
                                        <span v-if="b.Accion === 'CREAR'" class="ml-1 text-[9px] text-emerald-600 font-bold">NUEVO</span>
                                    </td>
                                    <td class="px-2 py-1.5 text-gray-600">
                                        {{ b.sucursal_afectada?.Nombre || '-' }}
                                    </td>
                                    <td class="px-2 py-1.5 text-gray-600">
                                        {{ b.comisionista_afectado?.Nombre || '-' }}
                                    </td>
                                    <td class="px-2 py-1.5 text-right font-mono text-gray-500">
                                        {{ Number(b.PrecioAnterior).toFixed(2) }}
                                    </td>
                                    <td class="px-2 py-1.5 text-right font-mono font-semibold text-gray-800">
                                        {{ Number(b.PrecioNuevo).toFixed(2) }}
                                    </td>
                                    <td class="px-2 py-1.5 text-gray-600">
                                        {{ b.operador_solicita?.identificador?.Nombre || '-' }}
                                    </td>
                                    <td class="px-2 py-1.5 text-gray-600">
                                        {{ b.operador_aprueba?.identificador?.Nombre || '-' }}
                                    </td>
                                </tr>
                                <tr v-if="bitacora.length === 0">
                                    <td colspan="8" class="px-4 py-8 text-center text-gray-400 text-xs">
                                        <i class="fas fa-history text-xl mb-2 block text-gray-300"></i>
                                        Aún no hay cambios aplicados para este producto.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>