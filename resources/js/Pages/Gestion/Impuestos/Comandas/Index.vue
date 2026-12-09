<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, onMounted, onUnmounted, inject } from 'vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const toast = inject('toast')

const comandas = ref([])
const loading = ref(false)
const ultimaActualizacion = ref(null)
let intervalo = null

const cargarComandas = async (silencioso = false) => {
    if (!silencioso) loading.value = true
    try {
        const response = await axios.get('/cocina/pendientes')
        if (response.data.success) {
            comandas.value = response.data.comandas
            ultimaActualizacion.value = new Date().toLocaleTimeString('es-BO', {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            })
        }
    } catch (error) {
        console.error('Error cargando comandas:', error)
        if (!silencioso) toast?.error('Error', 'No se pudieron cargar las comandas')
    } finally {
        loading.value = false
    }
}

const cambiarEstado = async (comanda, nuevoEstado) => {
    try {
        const response = await axios.patch(`/cocina/${comanda.id}/estado`, {
            estado: nuevoEstado
        })
        if (response.data.success) {
            await cargarComandas(true)
        } else {
            toast?.error('Error', response.data.message)
        }
    } catch (error) {
        toast?.error('Error', error.response?.data?.message || 'No se pudo cambiar el estado')
    }
}

// 🔥 Colores por estado con paleta de la empresa
const colorBorde = (estado) => {
    switch (estado) {
        case 'pendiente': return 'border-yellow-400'
        case 'preparando': return 'border-orange-400'
        case 'listo': return 'border-green-400'
        default: return 'border-gray-200'
    }
}

const colorHeader = (estado) => {
    switch (estado) {
        case 'pendiente': return 'bg-yellow-50 text-yellow-800'
        case 'preparando': return 'bg-orange-50 text-orange-800'
        case 'listo': return 'bg-green-50 text-green-800'
        default: return 'bg-gray-50 text-gray-800'
    }
}

const badgeEstado = (estado) => {
    switch (estado) {
        case 'pendiente': return { texto: 'Pendiente', clase: 'bg-yellow-100 text-yellow-800 border border-yellow-300' }
        case 'preparando': return { texto: 'Preparando', clase: 'bg-orange-100 text-orange-800 border border-orange-300' }
        case 'listo': return { texto: 'Listo', clase: 'bg-green-100 text-green-800 border border-green-300' }
        default: return { texto: estado, clase: 'bg-gray-100 text-gray-700 border border-gray-300' }
    }
}

const siguienteAccion = (estado) => {
    switch (estado) {
        case 'pendiente': return { label: 'Empezar', estado: 'preparando', icon: 'fa-play', color: 'bg-orange-500 hover:bg-orange-600' }
        case 'preparando': return { label: 'Listo', estado: 'listo', icon: 'fa-check', color: 'bg-green-500 hover:bg-green-600' }
        case 'listo': return { label: 'Entregado', estado: 'entregado', icon: 'fa-hand-holding', color: 'bg-primary-600 hover:bg-primary-700' }
        default: return null
    }
}

onMounted(() => {
    cargarComandas()
    intervalo = setInterval(() => cargarComandas(true), 10000)
})

onUnmounted(() => {
    if (intervalo) clearInterval(intervalo)
})
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <div class="max-w-7xl mx-auto p-3 sm:p-4">

            <!-- Header -->
            <div class="bg-white rounded-xl shadow-md p-4 mb-4 border-b-2 border-primary-200 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 rounded-xl bg-primary-100 flex items-center justify-center">
                        <i class="fas fa-fire text-2xl text-primary-600"></i>
                    </div>
                    <div>
                        <h1 class="text-xl sm:text-2xl font-bold text-primary-800">Cocina</h1>
                        <p class="text-xs text-gray-500">
                            {{ comandas.length }} comanda{{ comandas.length !== 1 ? 's' : '' }} activa{{ comandas.length !== 1 ? 's' : '' }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 text-sm">
                    <div v-if="ultimaActualizacion" class="text-xs text-gray-500">
                        <i class="fas fa-sync-alt text-[10px] mr-1"></i>
                        {{ ultimaActualizacion }}
                    </div>
                    <button
                        @click="cargarComandas()"
                        :disabled="loading"
                        class="px-3 py-2 bg-primary-100 text-primary-700 hover:bg-primary-200 rounded-lg text-xs font-medium disabled:opacity-50 flex items-center gap-1.5 transition"
                    >
                        <i :class="loading ? 'fas fa-spinner fa-spin' : 'fas fa-sync-alt'"></i>
                        Refrescar
                    </button>
                </div>
            </div>

            <!-- Loading -->
            <div v-if="loading && comandas.length === 0" class="text-center py-16 bg-white rounded-xl shadow-sm">
                <i class="fas fa-spinner fa-spin text-4xl text-primary-500 mb-3"></i>
                <p class="text-sm text-gray-500">Cargando comandas...</p>
            </div>

            <!-- Vacío -->
            <div v-else-if="comandas.length === 0" class="text-center py-16 bg-white rounded-xl shadow-sm">
                <i class="fas fa-check-circle text-6xl text-green-400 mb-4"></i>
                <h2 class="text-xl font-bold text-gray-800 mb-1">¡Todo al día!</h2>
                <p class="text-sm text-gray-500">No hay comandas pendientes</p>
            </div>

            <!-- Grid -->
            <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3 sm:gap-4">
                <div
                    v-for="comanda in comandas"
                    :key="comanda.id"
                    class="bg-white rounded-xl shadow-md border-2 overflow-hidden flex flex-col"
                    :class="colorBorde(comanda.estado)"
                >
                    <!-- Header tarjeta -->
                    <div class="p-3 flex items-start justify-between" :class="colorHeader(comanda.estado)">
                        <div class="bg-white rounded-lg px-3 py-1.5 shadow-sm border border-gray-200 text-center min-w-[64px]">
                            <div class="text-[9px] text-gray-500 uppercase font-medium">Mesa</div>
                            <div class="text-2xl font-bold text-primary-800 leading-none">
                                {{ comanda.numero_mesa || '—' }}
                            </div>
                        </div>
                        <div class="text-right">
                            <span class="inline-block px-2 py-0.5 rounded-full text-[9px] font-bold uppercase" :class="badgeEstado(comanda.estado).clase">
                                {{ badgeEstado(comanda.estado).texto }}
                            </span>
                            <div class="text-[10px] text-gray-600 mt-1">
                                <i class="fas fa-clock mr-1"></i>{{ comanda.fecha_pedido }}
                            </div>
                            <div class="text-[11px] font-bold mt-0.5" :class="comanda.minutos_transcurridos > 15 ? 'text-red-500' : 'text-gray-600'">
                                <i class="fas fa-hourglass-half mr-1 text-[10px]"></i>{{ comanda.minutos_transcurridos }} min
                            </div>
                        </div>
                    </div>

                    <!-- Body -->
                    <div class="p-3 flex-1 flex flex-col">
                        <div class="text-[10px] text-gray-400 mb-2 font-mono">
                            Comanda #{{ comanda.id }}
                        </div>

                        <!-- Productos -->
                        <div class="flex-1 space-y-1.5 mb-3">
                            <div
                                v-for="item in comanda.items"
                                :key="item.id"
                                class="flex items-start gap-2 bg-gray-50 rounded-lg px-2 py-1.5 border border-gray-100"
                            >
                                <span class="text-sm font-bold text-primary-700 leading-tight min-w-[24px]">
                                    {{ item.unidades }}×
                                </span>
                                <div class="flex-1 min-w-0">
                                    <div class="text-xs font-medium text-gray-800">
                                        {{ item.producto }}
                                    </div>
                                    <div v-if="item.notas" class="text-[10px] text-gray-500 italic">
                                        {{ item.notas }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Notas generales -->
                        <div v-if="comanda.notas" class="mb-2 bg-yellow-50 border border-yellow-200 rounded-lg px-2 py-1.5">
                            <p class="text-[10px] text-yellow-800">
                                <i class="fas fa-sticky-note mr-1"></i>
                                {{ comanda.notas }}
                            </p>
                        </div>

                        <!-- Botón acción -->
                        <button
                            v-if="siguienteAccion(comanda.estado)"
                            @click="cambiarEstado(comanda, siguienteAccion(comanda.estado).estado)"
                            class="w-full py-2 rounded-lg text-white font-medium text-xs shadow-sm hover:shadow-md transition-all flex items-center justify-center gap-1.5"
                            :class="siguienteAccion(comanda.estado).color"
                        >
                            <i class="fas text-[10px]" :class="siguienteAccion(comanda.estado).icon"></i>
                            {{ siguienteAccion(comanda.estado).label }}
                        </button>
                    </div>
                </div>
            </div>

        </div>
    </div>
</template>