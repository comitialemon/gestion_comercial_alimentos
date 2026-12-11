<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, inject } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    solicitudes: { type: Array, default: () => [] },
})

const toast = inject('toast')

const modalRechazoOpen = ref(false)
const solicitudSeleccionada = ref(null)
const comentario = ref('')
const loading = ref(false)

const tipoLabel = (tipo) => {
    if (tipo === 'BASE') return 'Base'
    if (tipo === 'SUCURSAL') return 'Sucursal'
    if (tipo === 'MAYORISTA') return 'Mayorista'
    return tipo
}

const aprobar = async (solicitud) => {
    const voto = solicitud.votos?.[0]
    if (!voto) return
    loading.value = true
    try {
        const { data } = await axios.post(`/gestion/inventario/precios/votar/${voto.IdVoto}`, {
            estado: 'aprobado',
            comentario: '',
        })
        if (data.success) {
            toast?.success('✅ Aprobado', `Estado: ${data.estado_solicitud}`)
            setTimeout(() => router.reload({ only: ['solicitudes'] }), 600)
        } else {
            toast?.error('Error', data.message)
        }
    } catch (err) {
        toast?.error('Error', err.response?.data?.message || 'Error al aprobar')
    } finally {
        loading.value = false
    }
}

const abrirModalRechazo = (solicitud) => {
    solicitudSeleccionada.value = solicitud
    comentario.value = ''
    modalRechazoOpen.value = true
}

const procesarRechazo = async () => {
    const voto = solicitudSeleccionada.value?.votos?.[0]
    if (!voto) return
    loading.value = true
    try {
        const { data } = await axios.post(`/gestion/inventario/precios/votar/${voto.IdVoto}`, {
            estado: 'rechazado',
            comentario: comentario.value,
        })
        if (data.success) {
            toast?.success('Rechazado', 'El cambio fue rechazado')
            modalRechazoOpen.value = false
            setTimeout(() => router.reload({ only: ['solicitudes'] }), 600)
        } else {
            toast?.error('Error', data.message)
        }
    } catch (err) {
        toast?.error('Error', err.response?.data?.message || 'Error al rechazar')
    } finally {
        loading.value = false
    }
}

const formatearFecha = (fecha) => {
    if (!fecha) return '-'
    return new Date(fecha).toLocaleString()
}
</script>

<template>
    <div class="min-h-screen" :style="{ backgroundColor: `var(--color-primary-50)` }">
        <div class="py-3 px-3 sm:py-4 sm:px-4 lg:py-5 lg:px-6">
            <div class="max-w-4xl mx-auto">
                <!-- Header -->
                <div class="flex items-center gap-2 mb-4">
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center"
                         :style="{ backgroundColor: `var(--color-primary-100)` }">
                        <i class="fas fa-clock text-sm" :style="{ color: `var(--color-primary-600)` }"></i>
                    </div>
                    <div>
                        <h1 class="text-base sm:text-lg font-bold text-gray-800">Cambios de Precio Pendientes</h1>
                        <p class="text-[10px] sm:text-xs text-gray-500">Revisa y aprueba o rechaza los cambios</p>
                    </div>
                </div>

                <!-- Lista -->
                <div class="space-y-3">
                    <div v-for="s in solicitudes" :key="s.IdSolicitud"
                         class="bg-white rounded-lg shadow-sm p-3">
                        <div class="flex justify-between items-start mb-2">
                            <div class="flex-1 min-w-0">
                                <h2 class="text-sm font-bold text-gray-800 truncate">{{ s.producto?.Detalle }}</h2>
                                <p class="text-[10px] text-gray-500 font-mono">{{ s.producto?.Codigo }}</p>
                                <p class="text-[10px] text-gray-500 mt-1">
                                    <i class="fas fa-user mr-1"></i> Solicitó: <strong>{{ s.solicitante_nombre }}</strong>
                                </p>
                                <p class="text-[10px] text-gray-400">{{ formatearFecha(s.FechaSolicitud) }}</p>
                                <p v-if="s.Motivo" class="text-[10px] text-gray-500 mt-1 italic">"{{ s.Motivo }}"</p>
                            </div>
                            <div class="flex flex-col gap-1 ml-2">
                                <button @click="aprobar(s)" :disabled="loading"
                                        class="px-2 py-1 bg-green-600 text-white rounded text-[10px] font-medium hover:bg-green-700 disabled:opacity-50">
                                    <i class="fas fa-check mr-1"></i>Aprobar
                                </button>
                                <button @click="abrirModalRechazo(s)"
                                        class="px-2 py-1 bg-red-600 text-white rounded text-[10px] font-medium hover:bg-red-700">
                                    <i class="fas fa-times mr-1"></i>Rechazar
                                </button>
                            </div>
                        </div>

                        <!-- Líneas de cambio -->
                        <div class="border-t pt-2 mt-2 space-y-1">
                            <div v-for="d in s.detalles" :key="d.IdSolicitudDetalle"
                                 class="flex items-center justify-between text-[11px] px-2 py-1 bg-gray-50 rounded">
                                <div class="flex-1">
                                    <span class="font-bold">{{ tipoLabel(d.TipoPrecio) }}</span>
                                    <span v-if="d.sucursal_afectada" class="text-gray-500">
                                        · {{ d.sucursal_afectada.Nombre }}
                                    </span>
                                    <span v-if="d.comisionista_afectado" class="text-gray-500">
                                        · {{ d.comisionista_afectado.Nombre }}
                                    </span>
                                    <span v-if="d.Accion === 'CREAR'"
                                          class="ml-1 px-1 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[9px] font-bold">
                                        NUEVO
                                    </span>
                                </div>
                                <div class="font-mono text-gray-600">
                                    {{ Number(d.PrecioAnterior).toFixed(2) }} → 
                                    <strong class="text-gray-900">{{ Number(d.PrecioNuevo).toFixed(2) }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sin solicitudes -->
                    <div v-if="solicitudes.length === 0" class="bg-white rounded-lg shadow-sm p-6 text-center">
                        <i class="fas fa-check-circle text-3xl text-green-500 mb-2 block"></i>
                        <p class="text-xs text-gray-500">No hay cambios de precio pendientes</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Rechazo -->
        <div v-if="modalRechazoOpen" class="fixed inset-0 z-50 flex items-center justify-center p-3 bg-black/50" @click.self="modalRechazoOpen = false">
            <div class="bg-white rounded-lg shadow-xl max-w-md w-full">
                <div class="px-4 py-3 border-b bg-red-600 rounded-t-lg">
                    <h3 class="text-sm font-semibold text-white flex items-center gap-2">
                        <i class="fas fa-times-circle"></i> Rechazar cambio
                    </h3>
                </div>
                <div class="p-4">
                    <p class="text-xs text-gray-700 mb-2">
                        Producto: <strong>{{ solicitudSeleccionada?.producto?.Detalle }}</strong>
                    </p>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Comentario (opcional)</label>
                    <textarea v-model="comentario" rows="3"
                              class="w-full px-2 py-1.5 border rounded text-xs mb-3"
                              placeholder="Motivo del rechazo..."></textarea>
                    <div class="flex justify-end gap-2">
                        <button @click="modalRechazoOpen = false"
                                class="px-3 py-1.5 border rounded text-xs text-gray-700 hover:bg-gray-50">
                            Cancelar
                        </button>
                        <button @click="procesarRechazo" :disabled="loading"
                                class="px-3 py-1.5 bg-red-600 text-white rounded text-xs hover:bg-red-700 disabled:opacity-50">
                            <i :class="loading ? 'fas fa-spinner fa-spin' : 'fas fa-times'" class="mr-1"></i>
                            Rechazar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>