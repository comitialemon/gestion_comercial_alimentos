<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    productos: { type: Array, default: () => [] },
    filtros: { type: Object, default: () => ({}) },
})

const search = ref(props.filtros?.search || '')
const productosLocal = ref(props.productos || [])
const actualizando = ref(false)
const ultimaActualizacion = ref(new Date())
const errorCarga = ref('')

const cargarStock = async (manual = false) => {
    if (manual) actualizando.value = true
    try {
        const { data } = await axios.get('/api/productos-horneados/stock-lista', {
            params: { search: search.value || undefined }
        })
        if (data.success) {
            productosLocal.value = data.productos
            ultimaActualizacion.value = new Date()
            errorCarga.value = ''
        }
    } catch (e) {
        errorCarga.value = 'No se pudo actualizar. Reintentando...'
    } finally {
        if (manual) actualizando.value = false
    }
}

const refrescar = () => cargarStock(true)

let intervalo
onMounted(() => {
    cargarStock(false)
    intervalo = setInterval(() => cargarStock(false), 15000)   // 15s
})
onUnmounted(() => { if (intervalo) clearInterval(intervalo) })

let timeout
const onBuscar = () => {
    clearTimeout(timeout)
    timeout = setTimeout(() => cargarStock(false), 350)
}

const getStockClass = (n) => {
    const x = Number(n) || 0
    if (x <= 0) return 'text-red-600 font-bold'
    if (x < 10) return 'text-amber-600 font-semibold'
    return 'text-emerald-600 font-bold'
}
</script>

<template>
    <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100">
        <div class="py-4 px-3 sm:py-5 sm:px-5 lg:px-6">
            <div class="max-w-6xl mx-auto">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-fire-burner text-primary-600 text-sm"></i>
                        </div>
                        <div>
                            <h1 class="text-base sm:text-lg font-bold text-gray-800">Productos cocidos</h1>
                            <p class="text-[10px] sm:text-xs text-gray-500">
                                Stock disponible · actualizado {{ ultimaActualizacion.toLocaleTimeString() }}
                            </p>
                        </div>
                    </div>
                    <div class="flex gap-2 w-full sm:w-auto">
                        <button
                            @click="refrescar"
                            :disabled="actualizando"
                            class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-1.5 rounded text-xs flex items-center gap-1 flex-1 sm:flex-initial justify-center transition disabled:opacity-50"
                        >
                            <i :class="actualizando ? 'fas fa-spinner fa-spin' : 'fas fa-sync-alt'"></i>
                            <span>Actualizar</span>
                        </button>
                        <Link
                            href="/gestion/inventario/productos-horneados/cargar"
                            class="bg-primary-600 hover:bg-primary-700 text-white px-3 py-1.5 rounded text-xs flex items-center gap-1 flex-1 sm:flex-initial justify-center transition"
                        >
                            <i class="fas fa-plus"></i>
                            <span>Cargar horneados</span>
                        </Link>
                    </div>
                </div>

                <div v-if="errorCarga" class="mb-2 text-[10px] text-amber-700 bg-amber-50 border border-amber-200 rounded px-2 py-1">
                    <i class="fas fa-exclamation-triangle mr-1"></i> {{ errorCarga }}
                </div>

                <div class="bg-white rounded-lg shadow-sm p-3 mb-3">
                    <div class="relative">
                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input
                            type="text"
                            v-model="search"
                            @input="onBuscar"
                            placeholder="Buscar por código o nombre..."
                            class="w-full border rounded-md pl-9 pr-3 py-1.5 text-xs focus:ring-1 focus:ring-primary-400 focus:outline-none"
                        >
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs">
                            <thead class="bg-primary-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-primary-700 font-semibold">Código</th>
                                    <th class="px-3 py-2 text-left text-primary-700 font-semibold">Producto</th>
                                    <th class="px-3 py-2 text-right text-primary-700 font-semibold">Precio</th>
                                    <th class="px-3 py-2 text-center text-primary-700 font-semibold">Disponible</th>
                                    <th class="px-3 py-2 text-center text-primary-700 font-semibold">Actualizado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="p in productosLocal" :key="p.IdProductoVendible" class="hover:bg-gray-50">
                                    <td class="px-3 py-1.5 font-mono text-gray-500">{{ p.Codigo || '-' }}</td>
                                    <td class="px-3 py-1.5 font-medium text-gray-800">{{ p.nombre }}</td>
                                    <td class="px-3 py-1.5 text-right text-gray-600">
                                        Bs. {{ Number(p.precio || 0).toFixed(2) }}
                                    </td>
                                    <td class="px-3 py-1.5 text-center">
                                        <span class="text-sm" :class="getStockClass(p.CantidadDisponible)">
                                            {{ Number(p.CantidadDisponible || 0).toFixed(2) }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-1.5 text-center text-[10px] text-gray-400">
                                        {{ p.FechaActualiza ? new Date(p.FechaActualiza).toLocaleString() : '-' }}
                                    </td>
                                </tr>
                                <tr v-if="productosLocal.length === 0">
                                    <td colspan="5" class="px-4 py-8 text-center text-gray-400 text-xs">
                                        <i class="fas fa-box-open text-xl mb-2 block text-gray-300"></i>
                                        No hay productos cocidos cargados aún.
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