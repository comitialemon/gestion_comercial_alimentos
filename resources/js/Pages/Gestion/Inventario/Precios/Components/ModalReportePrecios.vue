<script setup>
import { ref } from 'vue'

const props = defineProps({
    visible: { type: Boolean, default: false },
})
const emit = defineEmits(['update:visible'])

const fecha = ref(new Date().toISOString().split('T')[0])
const tipoReporte = ref('vigencia') // 'vigencia' o 'solicitud'

const generarPdf = () => {
    if (!fecha.value) return

    // 🔥 Asegurar formato YYYY-MM-DD
    const fechaFormateada = new Date(fecha.value + 'T00:00:00').toISOString().split('T')[0]

    const url = tipoReporte.value === 'vigencia'
        ? `/api/precios/reporte?fecha=${fechaFormateada}`
        : `/api/precios/reporte-solicitud?fecha=${fechaFormateada}`

    window.open(url, '_blank')
}

const cerrar = () => emit('update:visible', false)
</script>

<template>
    <div v-if="visible" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4" @click.self="cerrar">
        <div class="bg-white rounded-lg shadow-2xl w-full max-w-md overflow-hidden">
            
            <!-- Header con color de empresa -->
            <div class="px-5 py-3 flex justify-between items-center"
                 :style="{ backgroundColor: `var(--color-primary-600)` }">
                <div class="flex items-center gap-2">
                    <i class="fas fa-file-pdf text-white"></i>
                    <h2 class="text-base font-bold text-white">Generar Reporte PDF</h2>
                </div>
                <button @click="cerrar" class="text-white/80 hover:text-white transition">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>

            <div class="p-5">
                <!-- Tipo de Reporte -->
                <div class="mb-4">
                    <label class="block text-xs font-bold text-gray-700 mb-2">Tipo de Informe</label>
                    <div class="grid grid-cols-2 gap-2">
                        
                        <button @click="tipoReporte = 'vigencia'"
                                class="px-3 py-2 rounded-lg border text-xs font-medium transition flex flex-col items-center gap-1"
                                :class="tipoReporte === 'vigencia' 
                                    ? 'border-transparent text-white shadow-md' 
                                    : 'bg-white border-gray-300 text-gray-600 hover:bg-gray-50'"
                                :style="tipoReporte === 'vigencia' ? { backgroundColor: `var(--color-primary-600)` } : {}">
                            <i class="fas fa-calendar-alt text-base"></i>
                            <span>Por Vigencia</span>
                            <span class="text-[9px] font-normal opacity-80 text-center leading-tight">
                                Precios que rigen
                            </span>
                        </button>

                        <button @click="tipoReporte = 'solicitud'"
                                class="px-3 py-2 rounded-lg border text-xs font-medium transition flex flex-col items-center gap-1"
                                :class="tipoReporte === 'solicitud' 
                                    ? 'border-transparent text-white shadow-md' 
                                    : 'bg-white border-gray-300 text-gray-600 hover:bg-gray-50'"
                                :style="tipoReporte === 'solicitud' ? { backgroundColor: `var(--color-primary-600)` } : {}">
                            <i class="fas fa-file-signature text-base"></i>
                            <span>Por Solicitud</span>
                            <span class="text-[9px] font-normal opacity-80 text-center leading-tight">
                                Qué se pidió ese día
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Fecha -->
                <div class="mb-4">
                    <label class="block text-xs font-bold text-gray-700 mb-2">Fecha</label>
                    <input type="date" v-model="fecha" 
                           class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-1 focus:outline-none"
                           :style="{ borderColor: `var(--color-primary-300)` }">
                </div>

                <!-- Botón Generar -->
                <button @click="generarPdf" 
                        class="w-full py-2.5 text-white rounded-lg font-semibold text-sm transition flex items-center justify-center gap-2 shadow-md hover:opacity-90"
                        :style="{ backgroundColor: `var(--color-primary-600)` }">
                    <i class="fas fa-file-pdf"></i>
                    Generar y Abrir PDF
                </button>
                
                <p class="text-[10px] text-gray-500 mt-3 text-center">
                    Se abrirá en una nueva pestaña. Desde ahí podrás imprimirlo o guardarlo.
                </p>
            </div>
        </div>
    </div>
</template>