<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref } from 'vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    sucursales: { type: Array, default: () => [] },
    turnos: { type: Array, default: () => [] },
    fechaHoy: { type: String, default: '' },
})

const sucursalIds = ref([])
const turnoId = ref('')
const fechaInicial = ref(props.fechaHoy || '')
const fechaFinal = ref(props.fechaHoy || '')
const generando = ref(false)
const error = ref('')

const toggleSucursal = (id) => {
    const idx = sucursalIds.value.indexOf(id)
    if (idx === -1) sucursalIds.value.push(id)
    else sucursalIds.value.splice(idx, 1)
}

const seleccionarTodas = () => {
    sucursalIds.value = props.sucursales.map(s => s.id)
}

const limpiarSucursales = () => {
    sucursalIds.value = []
}

const exportar = async () => {
    if (fechaInicial.value && fechaFinal.value && fechaFinal.value < fechaInicial.value) {
        error.value = 'La fecha final no puede ser menor a la inicial'
        return
    }

    error.value = ''
    generando.value = true

    try {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')

        const payload = {
            _token: token,
            fecha_inicial: fechaInicial.value || null,
            fecha_final: fechaFinal.value || null,
            sucursal_ids: sucursalIds.value,
            turno_id: turnoId.value || null,
        }

        const response = await axios.post(
            '/gestion/impuestos/informe-ventas-externas-por-sucursal/exportar',
            payload,
            { responseType: 'blob' }
        )

        const blob = new Blob([response.data])
        const url = window.URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = `InformeVentasExternasPorSucursal_${new Date().toISOString().slice(0, 10)}.xlsx`
        document.body.appendChild(link)
        link.click()
        document.body.removeChild(link)
        window.URL.revokeObjectURL(url)
    } catch (e) {
        console.error('Error:', e)
        if (e.response?.data) {
            try {
                const text = await e.response.data.text()
                const data = JSON.parse(text)
                error.value = data.error || 'Error al generar el informe'
            } catch {
                error.value = 'Error al generar el informe'
            }
        } else {
            error.value = 'Error al generar el informe'
        }
    } finally {
        generando.value = false
    }
}
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <div class="py-4 px-3 sm:px-5 lg:px-6">
            <div class="max-w-4xl mx-auto">
                <div class="flex items-center gap-2 mb-6">
                    <div class="w-10 h-10 bg-primary-100 rounded-xl flex items-center justify-center">
                        <i class="fas fa-store text-primary-600 text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold text-gray-800">Ventas Externas por Sucursal</h1>
                        <p class="text-xs text-gray-500">
                            Informe agrupado por sucursal, turno y producto
                        </p>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm p-6">
                    <div class="space-y-5">
                        <!-- Sucursales -->
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="block text-sm font-medium text-gray-700">Sucursales</label>
                                <div class="flex gap-2">
                                    <button
                                        @click="seleccionarTodas"
                                        class="text-xs px-2 py-1 border border-gray-300 rounded hover:bg-gray-50"
                                    >
                                        Todas
                                    </button>
                                    <button
                                        v-if="sucursalIds.length > 0"
                                        @click="limpiarSucursales"
                                        class="text-xs px-2 py-1 border border-red-300 text-red-600 rounded hover:bg-red-50"
                                    >
                                        Limpiar
                                    </button>
                                </div>
                            </div>
                            <div class="border border-gray-200 rounded-lg max-h-48 overflow-y-auto">
                                <div class="divide-y divide-gray-100">
                                    <label
                                        v-for="s in sucursales"
                                        :key="s.id"
                                        class="flex items-center gap-3 px-3 py-2 hover:bg-primary-50 cursor-pointer"
                                        :class="{ 'bg-primary-50': sucursalIds.includes(s.id) }"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="sucursalIds.includes(s.id)"
                                            @change="toggleSucursal(s.id)"
                                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                        />
                                        <span class="text-sm text-gray-800">
                                            {{ s.nombre }}
                                            <span v-if="s.numero" class="text-xs text-gray-500">(N° {{ s.numero }})</span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <p class="text-xs text-gray-500 mt-1">
                                {{ sucursalIds.length === 0 ? 'Se incluirán todas las sucursales' : sucursalIds.length + ' sucursal(es) seleccionada(s)' }}
                            </p>
                        </div>

                        <!-- Turno -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Turno (opcional)</label>
                            <select
                                v-model="turnoId"
                                class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                            >
                                <option value="">Todos los turnos</option>
                                <option v-for="t in turnos" :key="t.id" :value="t.id">{{ t.nombre }}</option>
                            </select>
                        </div>

                        <!-- Fechas -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Fecha inicial (opcional)</label>
                                <input
                                    type="date"
                                    v-model="fechaInicial"
                                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                                >
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Fecha final (opcional)</label>
                                <input
                                    type="date"
                                    v-model="fechaFinal"
                                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                                >
                            </div>
                        </div>

                        <!-- Error -->
                        <div v-if="error" class="bg-red-50 border border-red-200 rounded-lg p-2">
                            <p class="text-red-600 text-xs">{{ error }}</p>
                        </div>

                        <!-- Botón -->
                        <div class="flex justify-end pt-2">
                            <button
                                @click="exportar"
                                :disabled="generando"
                                class="px-5 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm font-medium transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                            >
                                <i v-if="generando" class="fas fa-spinner fa-spin"></i>
                                <i v-else class="fas fa-file-excel"></i>
                                {{ generando ? 'Generando...' : 'Generar Excel' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>