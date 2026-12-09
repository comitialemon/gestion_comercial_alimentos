<script setup>
import { ref, onMounted, onUnmounted, watch } from 'vue'
import axios from 'axios'

const props = defineProps({
    visible: { type: Boolean, default: false },
})
const emit = defineEmits(['update:visible'])

const productos = ref([])
const cargando = ref(false)
const actualizando = ref(false)
const errorCarga = ref('')
const ultimaActualizacion = ref(new Date())
const search = ref('')

const cerrar = () => emit('update:visible', false)

const cargarStock = async (manual = false) => {
    if (manual) actualizando.value = true
    else cargando.value = true
    try {
        const { data } = await axios.get('/api/productos-horneados/stock-lista', {
            params: { search: search.value || undefined }
        })
        if (data.success) {
            productos.value = data.productos || []
            ultimaActualizacion.value = new Date()
            errorCarga.value = ''
        }
    } catch (e) {
        errorCarga.value = 'No se pudo actualizar el stock.'
    } finally {
        cargando.value = false
        actualizando.value = false
    }
}

const refrescar = () => cargarStock(true)

let intervalo
const iniciarPolling = () => {
    cargarStock(false)
    intervalo = setInterval(() => cargarStock(false), 15000)
}
const detenerPolling = () => {
    if (intervalo) clearInterval(intervalo)
    intervalo = null
}

// Polling activo solo cuando el modal está visible
watch(() => props.visible, (v) => {
    if (v) iniciarPolling()
    else detenerPolling()
}, { immediate: true })

let timeoutBusqueda
watch(search, () => {
    clearTimeout(timeoutBusqueda)
    timeoutBusqueda = setTimeout(() => cargarStock(false), 350)
})

onUnmounted(detenerPolling)

const getStockClass = (n) => {
    const x = Number(n) || 0
    if (x <= 0) return 'text-red-600 font-bold'
    if (x < 10) return 'text-amber-600 font-semibold'
    return 'text-emerald-600 font-bold'
}
</script>

<template>
    <div v-if="visible" class="fixed inset-0 bg-black/50 flex items-center justify-center z-[100] p-3" @click.self="cerrar">
        <div class="bg-white rounded-xl w-full max-w-2xl shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
            <!-- Header -->
            <div class="bg-primary-700 px-4 py-3 flex justify-between items-center">
                <div class="flex items-center gap-2">
                    <i class="fas fa-fire-burner text-white"></i>
                    <h3 class="text-white font-bold text-sm">Productos cocidos disponibles</h3>
                </div>
                <button @click="cerrar" class="text-white hover:text-gray-200 transition">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <!-- Barra superior (buscador + actualizar) -->
            <div class="p-3 border-b bg-gray-50 flex items-center gap-2">
                <div class="relative flex-1">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input
                        type="text"
                        v-model="search"
                        placeholder="Buscar por código o nombre..."
                        class="w-full border rounded-md pl-9 pr-3 py-1.5 text-xs focus:ring-1 focus:ring-primary-400 focus:outline-none"
                    >
                </div>
                <button
                    @click="refrescar"
                    :disabled="actualizando"
                    class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-1.5 rounded text-xs flex items-center gap-1 transition disabled:opacity-50"
                >
                    <i :class="actualizando ? 'fas fa-spinner fa-spin' : 'fas fa-sync-alt'"></i>
                    <span class="hidden sm:inline">Actualizar</span>
                </button>
            </div>

            <!-- Aviso error -->
            <div v-if="errorCarga" class="mx-3 mt-2 text-[10px] text-amber-700 bg-amber-50 border border-amber-200 rounded px-2 py-1">
                <i class="fas fa-exclamation-triangle mr-1"></i> {{ errorCarga }}
            </div>

            <!-- Lista -->
            <div class="flex-1 overflow-y-auto p-3">
                <div v-if="cargando && productos.length === 0" class="text-center py-8 text-gray-400 text-sm">
                    <i class="fas fa-spinner fa-spin text-xl mb-2 block"></i>
                    Cargando...
                </div>
                <div v-else-if="productos.length === 0" class="text-center py-8 text-gray-400 text-sm">
                    <i class="fas fa-box-open text-2xl mb-2 block text-gray-300"></i>
                    No hay productos cocidos cargados.
                </div>
                <div v-else class="space-y-1">
                    <div
                        v-for="p in productos"
                        :key="p.IdProductoVendible"
                        class="flex items-center justify-between px-3 py-2 rounded-md hover:bg-gray-50 border border-gray-100"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-medium text-gray-800 truncate">{{ p.nombre }}</p>
                            <p class="text-[10px] text-gray-400 font-mono">{{ p.Codigo || '-' }}</p>
                        </div>
                        <div class="text-right ml-3">
                            <span class="text-sm" :class="getStockClass(p.CantidadDisponible)">
                                {{ Number(p.CantidadDisponible || 0).toFixed(2) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-3 py-2 border-t bg-gray-50 flex justify-between items-center">
                <span class="text-[10px] text-gray-400">
                    Actualizado: {{ ultimaActualizacion.toLocaleTimeString() }}
                </span>
                <button @click="cerrar" class="px-4 py-1.5 bg-primary-600 hover:bg-primary-700 text-white text-xs rounded transition">
                    Cerrar
                </button>
            </div>
        </div>
    </div>
</template>