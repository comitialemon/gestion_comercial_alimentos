<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, inject } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    solicitudes: { type: Object, required: true }, // Paginado
    aprobadasEsperando: { type: Object, required: true }, // Paginado
})

const toast = inject('toast')

const modalRechazoOpen = ref(false)
const solicitudSeleccionada = ref(null)
const comentario = ref('')
const loading = ref(false)
const actualizando = ref(false)
const tabActiva = ref('pendientes') // Controla la pestaña

const refrescar = () => {
    actualizando.value = true
    router.reload({
        only: ['solicitudes', 'aprobadasEsperando'],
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
            refrescar()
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
            refrescar()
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

const formatearSoloFecha = (fecha) => {
    if (!fecha) return '-'
    return new Date(fecha).toLocaleDateString('es-BO', { year: 'numeric', month: 'long', day: 'numeric' })
}
</script>

<template>
    <div class="min-h-screen" :style="{ backgroundColor: `var(--color-primary-50)` }">
        <div class="py-3 px-3 sm:py-4 sm:px-4 lg:py-5 lg:px-6">
            <div class="max-w-4xl mx-auto">
                <!-- Header -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg flex items-center justify-center"
                             :style="{ backgroundColor: `var(--color-primary-100)` }">
                            <i class="fas fa-check-double text-sm" :style="{ color: `var(--color-primary-600)` }"></i>
                        </div>
                        <div>
                            <h1 class="text-base sm:text-lg font-bold text-gray-800">Aprobación de Precios</h1>
                            <p class="text-[10px] sm:text-xs text-gray-500">Revisa y aprueba los cambios de tu sucursal</p>
                        </div>
                    </div>
                    <button @click="refrescar" :disabled="actualizando"
                            class="w-full sm:w-auto px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg text-xs font-semibold flex items-center justify-center gap-1.5 transition hover:bg-gray-50 disabled:opacity-50">
                        <i :class="actualizando ? 'fas fa-spinner fa-spin' : 'fas fa-sync-alt'"></i>
                        {{ actualizando ? 'Actualizando...' : 'Actualizar' }}
                    </button>
                </div>

                <!-- Pestañas -->
                <div class="flex border-b border-gray-200 mb-4 overflow-x-auto">
                    <button @click="tabActiva = 'pendientes'"
                            class="px-4 py-2 text-xs sm:text-sm font-medium border-b-2 transition whitespace-nowrap"
                            :class="tabActiva === 'pendientes' ? 'border-amber-500 text-amber-600' : 'border-transparent text-gray-500 hover:text-gray-700'">
                        <i class="fas fa-hourglass-half mr-1"></i> Pendientes
                        <span v-if="solicitudes.total > 0" class="ml-1 bg-amber-100 text-amber-700 px-1.5 py-0.5 rounded-full text-[10px]">{{ solicitudes.total }}</span>
                    </button>
                    <button @click="tabActiva = 'aprobadas'"
                            class="px-4 py-2 text-xs sm:text-sm font-medium border-b-2 transition whitespace-nowrap"
                            :class="tabActiva === 'aprobadas' ? 'border-blue-500 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700'">
                        <i class="fas fa-calendar-check mr-1"></i> Programadas
                        <span v-if="aprobadasEsperando.total > 0" class="ml-1 bg-blue-100 text-blue-700 px-1.5 py-0.5 rounded-full text-[10px]">{{ aprobadasEsperando.total }}</span>
                    </button>
                </div>

                <!-- CONTENIDO: PENDIENTES -->
                <div v-show="tabActiva === 'pendientes'">
                    <div class="space-y-3 mb-4">
                        <div v-for="s in solicitudes.data" :key="s.IdSolicitud"
                             class="bg-white rounded-lg shadow-sm p-3 border-l-4 border-amber-400">
                            <div class="flex justify-between items-start mb-2">
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 mb-1">
                                        <h2 class="text-sm font-bold text-gray-800 truncate">{{ s.producto?.Detalle }}</h2>
                                        <span class="px-2 py-0.5 bg-amber-100 text-amber-800 text-[9px] font-bold rounded">PENDIENTE</span>
                                    </div>
                                    <p class="text-[10px] text-gray-500 font-mono">{{ s.producto?.Codigo }}</p>
                                    <p class="text-[10px] text-gray-500 mt-1">
                                        <i class="fas fa-user mr-1"></i> Solicitó: <strong>{{ s.solicitante_nombre }}</strong>
                                    </p>
                                    <p class="text-[10px] text-gray-400">{{ formatearFecha(s.FechaSolicitud) }}</p>
                                    <p class="text-[10px] text-blue-600 font-semibold mt-1">
                                        <i class="fas fa-calendar mr-1"></i> Vigencia: {{ formatearSoloFecha(s.FechaVigencia) }}
                                    </p>
                                    <p v-if="s.Motivo" class="text-[10px] text-gray-500 mt-1 italic">"{{ s.Motivo }}"</p>
                                </div>
                                
                                <div class="flex flex-col gap-1 ml-2">
                                    <template v-if="s.votos && s.votos.length > 0">
                                        <button @click="aprobar(s)" :disabled="loading"
                                                class="px-3 py-1 bg-green-600 text-white rounded text-[10px] font-medium hover:bg-green-700 disabled:opacity-50">
                                            <i class="fas fa-check mr-1"></i>Aprobar
                                        </button>
                                        <button @click="abrirModalRechazo(s)"
                                                class="px-3 py-1 bg-red-600 text-white rounded text-[10px] font-medium hover:bg-red-700">
                                            <i class="fas fa-times mr-1"></i>Rechazar
                                        </button>
                                    </template>
                                    <template v-else>
                                        <span class="px-3 py-1.5 bg-gray-100 text-gray-500 rounded text-[10px] font-medium border border-gray-200 text-center">
                                            <i class="fas fa-info-circle mr-1"></i>En revisión
                                        </span>
                                    </template>
                                </div>
                            </div>

                            <!-- Detalles del cambio -->
                            <div class="border-t pt-2 mt-2 space-y-1">
                                <div v-for="d in s.detalles" :key="d.IdSolicitudDetalle"
                                     class="flex items-center justify-between text-[11px] px-2 py-1 bg-gray-50 rounded">
                                    <div class="flex-1">
                                        <span class="font-bold">{{ tipoLabel(d.TipoPrecio) }}</span>
                                        <span v-if="d.sucursal_afectada" class="text-gray-500"> · {{ d.sucursal_afectada.Nombre }}</span>
                                        <span v-if="d.comisionista_afectado" class="text-gray-500"> · {{ d.comisionista_afectado.Nombre }}</span>
                                        <span v-if="d.Accion === 'CREAR'" class="ml-1 px-1 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[9px] font-bold">NUEVO</span>
                                    </div>
                                    <div class="font-mono text-gray-600">
                                        {{ Number(d.PrecioAnterior).toFixed(2) }} → <strong class="text-gray-900">{{ Number(d.PrecioNuevo).toFixed(2) }}</strong>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Sin solicitudes -->
                        <div v-if="solicitudes.data.length === 0" class="bg-white rounded-lg shadow-sm p-6 text-center border border-gray-100">
                            <i class="fas fa-check-circle text-3xl text-green-500 mb-2 block"></i>
                            <p class="text-xs text-gray-500">No tienes cambios pendientes de aprobar.</p>
                        </div>
                    </div>

                    <!-- Paginación Pendientes -->
                    <div v-if="solicitudes.links && solicitudes.links.length > 3" class="flex justify-center flex-wrap gap-1 mt-4">
                        <Link v-for="link in solicitudes.links" :key="link.label" :href="link.url || '#'"
                              class="px-2.5 py-1 rounded border text-[11px]"
                              :class="{'text-white border-transparent': link.active, 'bg-white text-gray-700 hover:bg-gray-100': !link.active && link.url, 'opacity-50': !link.url}"
                              :style="link.active ? { backgroundColor: `var(--color-primary-600)` } : {}"
                              v-html="link.label" />
                    </div>
                </div>

                <!-- CONTENIDO: APROBADAS ESPERANDO VIGENCIA -->
                <div v-show="tabActiva === 'aprobadas'">
                    <div class="space-y-3 mb-4">
                        <div v-for="s in aprobadasEsperando.data" :key="s.IdSolicitud"
                             class="bg-white rounded-lg shadow-sm p-3 border-l-4 border-blue-400 opacity-90">
                            <div class="flex justify-between items-start">
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 mb-1">
                                        <h2 class="text-sm font-bold text-gray-800 truncate">{{ s.producto?.Detalle }}</h2>
                                        <span class="px-2 py-0.5 bg-blue-100 text-blue-800 text-[9px] font-bold rounded">APROBADO</span>
                                    </div>
                                    <p class="text-[10px] text-gray-500 font-mono">{{ s.producto?.Codigo }}</p>
                                    <p class="text-[10px] text-gray-500 mt-1">
                                        <i class="fas fa-user mr-1"></i> Solicitó: <strong>{{ s.solicitante_nombre }}</strong>
                                    </p>
                                    <p class="text-[11px] text-blue-700 font-bold mt-2 bg-blue-50 px-2 py-1 rounded inline-block">
                                        <i class="fas fa-calendar-alt mr-1"></i> Se aplicará el: {{ formatearSoloFecha(s.FechaVigencia) }}
                                    </p>
                                </div>
                            </div>
                            <div class="border-t pt-2 mt-2 space-y-1">
                                <div v-for="d in s.detalles" :key="d.IdSolicitudDetalle"
                                    class="flex items-center justify-between text-[10px] text-gray-500 bg-gray-50 px-2 py-1 rounded">
                                    <span>
                                        <strong class="text-gray-700">{{ tipoLabel(d.TipoPrecio) }}</strong>
                                        <!-- 🔥 NOMBRE SUCURSAL -->
                                        <span v-if="d.sucursal_afectada"> · {{ d.sucursal_afectada.Nombre }}</span>
                                        <!-- 🔥 NOMBRE COMISIONISTA -->
                                        <span v-if="d.comisionista_afectado"> · {{ d.comisionista_afectado.Nombre }}</span>
                                    </span>
                                    <span class="font-mono text-gray-800 font-semibold">{{ Number(d.PrecioNuevo).toFixed(2) }} Bs</span>
                                </div>
                            </div>
                        </div>

                        <!-- Sin aprobadas -->
                        <div v-if="aprobadasEsperando.data.length === 0" class="bg-white rounded-lg shadow-sm p-6 text-center border border-gray-100">
                            <p class="text-xs text-gray-400">No hay cambios aprobados esperando vigencia.</p>
                        </div>
                    </div>

                    <!-- Paginación Aprobadas -->
                    <div v-if="aprobadasEsperando.links && aprobadasEsperando.links.length > 3" class="flex justify-center flex-wrap gap-1 mt-4">
                        <Link v-for="link in aprobadasEsperando.links" :key="link.label" :href="link.url || '#'"
                              class="px-2.5 py-1 rounded border text-[11px]"
                              :class="{'text-white border-transparent': link.active, 'bg-white text-gray-700 hover:bg-gray-100': !link.active && link.url, 'opacity-50': !link.url}"
                              :style="link.active ? { backgroundColor: `var(--color-primary-600)` } : {}"
                              v-html="link.label" />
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