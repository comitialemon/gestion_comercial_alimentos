<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, computed } from 'vue'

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

const sucursalBloqueada = computed(() => props.tipoOperador === 11)

const generarReporte = () => {
    if (!fechaInicial.value || !fechaFinal.value) {
        error.value = 'Seleccione el rango de fechas'
        return
    }
    if (fechaFinal.value < fechaInicial.value) {
        error.value = 'La fecha final no puede ser menor a la fecha inicial'
        return
    }

    error.value = ''
    generando.value = true

    const params = new URLSearchParams({
        fecha_inicial: fechaInicial.value,
        fecha_final: fechaFinal.value,
    })

    // Si hay sucursal seleccionada, la enviamos; si no, el backend trae todas
    if (sucursal.value) {
        params.append('sucursal_id', sucursal.value)
    }

    if (turno.value) {
        params.append('turno_id', turno.value)
    }

    const url = `/gestion/reportes/informe-ventas-turno-sucursal/exportar?${params.toString()}`
    window.open(url, '_blank')
    generando.value = false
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
                        <!-- Sucursal -->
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

                        <!-- Turno -->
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

                        <!-- Rango de fechas -->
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

                        <!-- Error -->
                        <div v-if="error" class="bg-red-50 border border-red-200 rounded-lg p-2">
                            <p class="text-red-600 text-xs">{{ error }}</p>
                        </div>

                        <!-- Botón -->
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
    </div>
</template>