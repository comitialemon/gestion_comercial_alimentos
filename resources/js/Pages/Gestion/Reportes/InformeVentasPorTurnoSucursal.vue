<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, computed } from 'vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    sucursales: { type: Array, default: () => [] },
    turnos: { type: Array, default: () => [] },
    sucursalSeleccionada: { type: Number, default: null },
    fechaHoy: { type: String, default: '' },
    tipoOperador: { type: Number, default: 0 },
})

const sucursal = ref(props.sucursalSeleccionada || '')
const turno = ref('')
const fechaInicial = ref(props.fechaHoy || new Date().toISOString().slice(0, 10))
const fechaFinal = ref(props.fechaHoy || new Date().toISOString().slice(0, 10))
const generando = ref(false)
const error = ref('')

// 🔥 Modal de mensajes
const modal = ref({
    visible: false,
    tipo: 'warning', // 'error' | 'warning' | 'info' | 'success'
    titulo: '',
    mensaje: '',
})

const sucursalBloqueada = computed(() => props.tipoOperador === 11)

const mostrarModal = (tipo, titulo, mensaje) => {
    modal.value = { visible: true, tipo, titulo, mensaje }
}

const cerrarModal = () => {
    modal.value.visible = false
}

const generarReporte = async () => {
    if (!fechaInicial.value || !fechaFinal.value) {
        mostrarModal('warning', 'Faltan fechas', 'Seleccione el rango de fechas para generar el informe.')
        return
    }
    if (fechaFinal.value < fechaInicial.value) {
        mostrarModal('warning', 'Rango inválido', 'La fecha final no puede ser menor a la fecha inicial.')
        return
    }

    error.value = ''
    generando.value = true

    try {
        const params = new URLSearchParams({
            fecha_inicial: fechaInicial.value,
            fecha_final: fechaFinal.value,
        })

        if (sucursal.value) params.append('sucursal_id', sucursal.value)
        if (turno.value) params.append('turno_id', turno.value)

        const response = await axios.get(
            `/gestion/reportes/informe-ventas-turno-sucursal/exportar?${params.toString()}`,
            {
                responseType: 'blob',
                validateStatus: () => true,
            }
        )

        const contentType = response.headers['content-type'] || ''

        if (response.status >= 400 || contentType.includes('application/json')) {
            const text = await response.data.text()
            let mensaje = 'Error al generar el informe.'
            try {
                const data = JSON.parse(text)
                mensaje = data.error || data.message || mensaje
            } catch {}

            const titulo = response.status === 404
                ? 'Sin datos para mostrar'
                : 'No se pudo generar el informe'

            mostrarModal('warning', titulo, mensaje)
            return
        }

        const blob = new Blob([response.data], {
            type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        })
        const url = window.URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = `InformeVentasPorTurnoSucursal_${new Date().toISOString().slice(0, 10)}.xlsx`
        document.body.appendChild(link)
        link.click()
        document.body.removeChild(link)
        window.URL.revokeObjectURL(url)
    } catch (e) {
        console.error(e)
        mostrarModal('error', 'Error inesperado', 'Ocurrió un error al generar el informe. Intente nuevamente.')
    } finally {
        generando.value = false
    }
}
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <div class="py-4 px-3 sm:px-5 lg:px-6">
            <div class="max-w-2xl mx-auto">
                <div class="flex items-center gap-2 mb-6">
                    <div class="w-10 h-10 bg-primary-100 rounded-xl flex items-center justify-center">
                        <i class="fas fa-clock text-primary-600 text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold text-gray-800">Ventas por Turno y Sucursal</h1>
                        <p class="text-xs text-gray-500">Reporte de ventas agrupadas por turno y sucursal</p>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm p-6">
                    <div class="space-y-5">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Sucursal *</label>
                            <select
                                v-model="sucursal"
                                :disabled="sucursalBloqueada"
                                class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                                :class="{ 'bg-gray-100': sucursalBloqueada }"
                            >
                                <option value="">Todas las sucursales</option>
                                <option v-for="s in sucursales" :key="s.id" :value="s.id">
                                    {{ s.nombre }} <span v-if="s.numero">(N° {{ s.numero }})</span>
                                </option>
                            </select>
                            <p v-if="sucursalBloqueada" class="text-xs text-gray-400 mt-1">
                                <i class="fas fa-lock mr-1"></i> Sucursal fijada por su perfil de usuario
                            </p>
                            <p v-else class="text-xs text-gray-400 mt-1">
                                Si deja "Todas las sucursales", el informe incluirá columnas de cada sucursal
                            </p>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Turno (opcional)</label>
                            <select
                                v-model="turno"
                                class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                            >
                                <option value="">Todos los turnos</option>
                                <option v-for="t in turnos" :key="t.id" :value="t.id">{{ t.nombre }}</option>
                            </select>
                            <p class="text-xs text-gray-400 mt-1">
                                Si no selecciona, se incluirán todos los turnos activos
                            </p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Fecha inicial *</label>
                                <input
                                    type="date"
                                    v-model="fechaInicial"
                                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                                >
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Fecha final *</label>
                                <input
                                    type="date"
                                    v-model="fechaFinal"
                                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                                >
                            </div>
                        </div>

                        <div v-if="error" class="bg-red-50 border border-red-200 rounded-lg p-2">
                            <p class="text-red-600 text-xs">{{ error }}</p>
                        </div>

                        <div class="flex justify-end pt-2">
                            <button
                                @click="generarReporte"
                                :disabled="generando || !fechaInicial || !fechaFinal"
                                class="px-5 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm font-medium transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                            >
                                <i v-if="generando" class="fas fa-spinner fa-spin"></i>
                                <i v-else class="fas fa-file-excel"></i>
                                {{ generando ? 'Generando...' : 'Generar Informe' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 🔥 Modal bonito -->
        <div
            v-if="modal.visible"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            style="background-color: rgba(0,0,0,0.5);"
            @click.self="cerrarModal"
        >
            <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden animate-fadeIn">
                <!-- Header -->
                <div
                    class="px-5 py-4 flex items-center gap-3"
                    :class="{
                        'bg-amber-500': modal.tipo === 'warning',
                        'bg-red-500': modal.tipo === 'error',
                        'bg-primary-600': modal.tipo === 'info',
                        'bg-emerald-500': modal.tipo === 'success',
                    }"
                >
                    <div class="w-9 h-9 rounded-full bg-white/20 flex items-center justify-center flex-shrink-0">
                        <i
                            class="text-white text-lg"
                            :class="{
                                'fas fa-exclamation-triangle': modal.tipo === 'warning',
                                'fas fa-times-circle': modal.tipo === 'error',
                                'fas fa-info-circle': modal.tipo === 'info',
                                'fas fa-check-circle': modal.tipo === 'success',
                            }"
                        ></i>
                    </div>
                    <h2 class="text-base font-semibold text-white flex-1">
                        {{ modal.titulo }}
                    </h2>
                    <button
                        @click="cerrarModal"
                        class="text-white/80 hover:text-white transition"
                    >
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <!-- Body -->
                <div class="px-5 py-5">
                    <p class="text-sm text-gray-700 leading-relaxed">
                        {{ modal.mensaje }}
                    </p>
                </div>

                <!-- Footer -->
                <div class="px-5 py-3 bg-gray-50 flex justify-end">
                    <button
                        @click="cerrarModal"
                        class="px-5 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm font-medium transition"
                    >
                        Entendido
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>