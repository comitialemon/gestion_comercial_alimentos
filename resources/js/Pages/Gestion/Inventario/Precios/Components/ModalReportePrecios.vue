<script setup>
import { ref } from 'vue'

const props = defineProps({
    visible: { type: Boolean, default: false },
})
const emit = defineEmits(['update:visible'])

// Fecha por defecto (hoy)
const fecha = ref(new Date().toISOString().split('T')[0])

const generarPdf = () => {
    if (!fecha.value) return
    // Abre el PDF en una pestaña nueva. 
    // Si tu navegador está configurado para descargar PDFs, se descargará directo.
    window.open(`/api/precios/reporte?fecha=${fecha.value}`, '_blank')
    // Opcionalmente puedes cerrar el modal aquí: emit('update:visible', false)
}

const cerrar = () => emit('update:visible', false)
</script>

<template>
    <div v-if="visible" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4" @click.self="cerrar">
        <div class="bg-white rounded-lg shadow-2xl w-full max-w-md p-6">
            
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-bold text-gray-800">Exportar Reporte PDF</h2>
                <button @click="cerrar" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>

            <div class="mb-4">
                <label class="block text-xs font-semibold text-gray-600 mb-2">Fecha de Modificación</label>
                <input type="date" v-model="fecha" class="w-full border rounded px-3 py-2 text-sm focus:ring-1 focus:ring-blue-500 outline-none">
            </div>

            <button @click="generarPdf" class="w-full py-2 bg-blue-600 text-white rounded font-semibold text-sm hover:bg-blue-700 transition flex items-center justify-center gap-2">
                <i class="fas fa-file-pdf"></i>
                Generar y Abrir PDF
            </button>
            
            <p class="text-[10px] text-gray-500 mt-3 text-center">
                Se abrirá en una nueva pestaña. Desde ahí podrás imprimirlo o guardarlo.
            </p>
        </div>
    </div>
</template>