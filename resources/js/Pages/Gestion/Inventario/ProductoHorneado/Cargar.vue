<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    productosVendibles: { type: Array, default: () => [] },
    historial: { type: Array, default: () => [] },
})

// Autocomplete
const busquedaProducto = ref('')
const productoSeleccionado = ref(null)

const productosFiltrados = computed(() => {
    if (!busquedaProducto.value || busquedaProducto.value.length < 2) return []
    const termino = busquedaProducto.value.toLowerCase()
    return (props.productosVendibles || []).filter(p =>
        (p.Codigo || '').toLowerCase().includes(termino) ||
        (p.nombre || '').toLowerCase().includes(termino)
    )
})

const seleccionarProducto = (p) => {
    productoSeleccionado.value = p
    busquedaProducto.value = `${p.Codigo} - ${p.nombre}`
}
const limpiarSeleccion = () => {
    productoSeleccionado.value = null
    busquedaProducto.value = ''
}

// Formulario
const unidades = ref('')
const glosa = ref('')
const enviando = ref(false)
const errorMsg = ref('')
const okMsg = ref('')

const guardar = async () => {
    errorMsg.value = ''
    okMsg.value = ''

    if (!productoSeleccionado.value) { errorMsg.value = 'Selecciona un producto.'; return }
    const u = parseFloat(unidades.value)
    if (!u || u <= 0) { errorMsg.value = 'Ingresa unidades mayores a 0.'; return }

    enviando.value = true
    try {
        const { data } = await axios.post('/gestion/inventario/productos-horneados/cargar', {
            id_producto_vendible: productoSeleccionado.value.id,
            unidades: u,
            glosa: glosa.value || null,
        })
        if (data.success) {
            okMsg.value = `✅ Sumado. Nuevo saldo: ${Number(data.saldo).toFixed(2)}`
            unidades.value = ''
            glosa.value = ''
            limpiarSeleccion()
            await cargarHistorial()
        } else {
            errorMsg.value = data.message || 'Error al guardar.'
        }
    } catch (e) {
        errorMsg.value = e.response?.data?.message || 'Error al guardar.'
    } finally {
        enviando.value = false
    }
}

// Polling historial
const historialLocal = ref(props.historial || [])
const actualizando = ref(false)

const cargarHistorial = async (manual = false) => {
    if (manual) actualizando.value = true
    try {
        const { data } = await axios.get('/api/productos-horneados/historial-lista')
        if (data.success) historialLocal.value = data.historial
    } catch (e) { /* silencioso */ }
    finally { if (manual) actualizando.value = false }
}

const refrescar = () => cargarHistorial(true)

let intervalo
onMounted(() => {
    cargarHistorial(false)
    intervalo = setInterval(() => cargarHistorial(false), 15000)   // 15s
})
onUnmounted(() => { if (intervalo) clearInterval(intervalo) })

const tipoBadge = (tipo) => {
    const map = {
        PRODUCCION: 'bg-emerald-100 text-emerald-700',
        VENTA: 'bg-red-100 text-red-700',
        AJUSTE: 'bg-amber-100 text-amber-700',
        MERMA: 'bg-gray-200 text-gray-700',
        REINICIO_DIA: 'bg-blue-100 text-blue-700', // 🔥 NUEVO
    }
    return map[tipo] || 'bg-gray-100 text-gray-700'
}
</script>

<template>
    <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100">
        <div class="py-4 px-3 sm:py-5 sm:px-5 lg:px-6">
            <div class="max-w-4xl mx-auto">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-plus-circle text-primary-600 text-sm"></i>
                        </div>
                        
                        <div>
                            <h1 class="text-base sm:text-lg font-bold text-gray-800">Cargar horneados</h1>
                            <p class="text-[10px] sm:text-xs text-gray-500">Suma cantidades al stock de productos cocidos</p>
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
                            href="/gestion/inventario/productos-horneados"
                            class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-3 py-1.5 rounded text-xs flex items-center gap-1 flex-1 sm:flex-initial justify-center transition"
                        >
                            <i class="fas fa-arrow-left"></i>
                            <span>Volver</span>
                        </Link>
                    </div>
                </div>
                <div class="mb-3 bg-blue-50 border border-blue-200 rounded-lg p-2 text-[10px] text-blue-800 flex items-center gap-2">
                    <i class="fas fa-info-circle"></i>
                    <span>El stock de horneados se reinicia automáticamente cada día. Carga los horneados frescos al inicio de tu turno.</span>
                </div>
                <div class="bg-white rounded-lg shadow-sm p-3 mb-3">
                    <h2 class="text-xs font-semibold text-gray-700 mb-2">Nuevo horneado</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                        <div class="md:col-span-2">
                            <label class="block text-[10px] text-gray-600 mb-0.5">Producto *</label>
                            <div class="relative">
                                <input
                                    type="text"
                                    v-model="busquedaProducto"
                                    class="w-full border rounded-md px-2 py-1.5 text-xs focus:ring-1 focus:ring-primary-400 focus:outline-none"
                                    placeholder="Buscar por código o nombre..."
                                >
                                <div v-if="busquedaProducto && productosFiltrados.length"
                                     class="absolute z-10 mt-1 w-full bg-white border rounded-md shadow-lg max-h-48 overflow-y-auto">
                                    <div
                                        v-for="p in productosFiltrados"
                                        :key="p.id"
                                        @click="seleccionarProducto(p)"
                                        @mousedown.prevent
                                        class="px-2 py-1.5 hover:bg-primary-50 cursor-pointer border-b last:border-0 text-xs flex justify-between items-center gap-2"
                                    >
                                        <div class="min-w-0 truncate">
                                            <span class="font-mono text-gray-500">{{ p.Codigo }}</span> - {{ p.nombre }}
                                        </div>
                                        <span class="text-[10px] font-bold whitespace-nowrap"
                                              :class="Number(p.stock_actual) > 0 ? 'text-emerald-600' : 'text-red-500'">
                                            Stock: {{ Number(p.stock_actual || 0).toFixed(2) }}
                                        </span>
                                    </div>
                                </div>
                                <p v-if="busquedaProducto && busquedaProducto.length >= 2 && productosFiltrados.length === 0"
                                   class="absolute z-10 mt-1 w-full bg-white border rounded-md shadow-lg p-2 text-center text-gray-400 text-[10px]">
                                    No se encontraron coincidencias
                                </p>
                            </div>
                            <p v-if="productoSeleccionado" class="mt-1 text-[10px] text-emerald-700">
                                <i class="fas fa-check-circle"></i> {{ productoSeleccionado.nombre }}
                                (Stock: {{ Number(productoSeleccionado.stock_actual || 0).toFixed(2) }})
                                <button @click="limpiarSeleccion" class="ml-1 text-red-600 hover:underline">quitar</button>
                            </p>
                        </div>
                        <div>
                            <label class="block text-[10px] text-gray-600 mb-0.5">Unidades *</label>
                            <input type="number" step="0.001" min="0.001" v-model="unidades"
                                class="w-full border rounded-md px-2 py-1.5 text-xs focus:ring-1 focus:ring-primary-400 focus:outline-none"
                                placeholder="0">
                        </div>
                        <div class="md:col-span-3">
                            <label class="block text-[10px] text-gray-600 mb-0.5">Glosa (opcional)</label>
                            <input type="text" v-model="glosa" maxlength="200"
                                class="w-full border rounded-md px-2 py-1.5 text-xs focus:ring-1 focus:ring-primary-400 focus:outline-none"
                                placeholder="Ej: Lote mañana">
                        </div>
                    </div>

                    <div v-if="errorMsg" class="mt-2 bg-red-50 border border-red-200 text-red-700 text-xs rounded p-2">
                        {{ errorMsg }}
                    </div>
                    <div v-if="okMsg" class="mt-2 bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs rounded p-2">
                        {{ okMsg }}
                    </div>

                    <div class="mt-2 text-right">
                        <button @click="guardar" :disabled="enviando"
                            class="bg-primary-600 hover:bg-primary-700 text-white px-3 py-1.5 rounded text-xs font-medium flex items-center gap-1 ml-auto transition disabled:opacity-50">
                            <i :class="enviando ? 'fas fa-spinner fa-spin' : 'fas fa-save'"></i>
                            {{ enviando ? 'Guardando...' : 'Guardar horneado' }}
                        </button>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm overflow-hidden">
                    <div class="px-3 py-2 border-b bg-gray-50 flex justify-between items-center">
                        <h2 class="text-xs font-semibold text-gray-700">Últimos movimientos</h2>
                        <span class="text-[10px] text-gray-400">últimos 200</span>
                    </div>
                    <div class="max-h-[500px] overflow-y-auto">
                        <table class="min-w-full text-xs">
                            <thead class="bg-primary-50 sticky top-0">
                                <tr>
                                    <th class="px-2 py-1.5 text-left text-primary-700 font-semibold">#</th>
                                    <th class="px-2 py-1.5 text-left text-primary-700 font-semibold">Producto</th>
                                    <th class="px-2 py-1.5 text-center text-primary-700 font-semibold">Tipo</th>
                                    <th class="px-2 py-1.5 text-center text-primary-700 font-semibold">Unidades</th>
                                    <th class="px-2 py-1.5 text-center text-primary-700 font-semibold">Saldo</th>
                                    <th class="px-2 py-1.5 text-left text-primary-700 font-semibold">Glosa</th>
                                    <th class="px-2 py-1.5 text-left text-primary-700 font-semibold">Fecha</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="m in historialLocal" :key="m.IdMovimiento" class="hover:bg-gray-50">
                                    <td class="px-2 py-1 text-[10px] text-gray-400 font-mono">#{{ m.IdMovimiento }}</td>
                                    <td class="px-2 py-1 text-gray-800 truncate max-w-[200px]">{{ m.producto_nombre }}</td>
                                    <td class="px-2 py-1 text-center">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold"
                                            :class="tipoBadge(m.Tipo)">{{ m.Tipo }}</span>
                                    </td>
                                    <td class="px-2 py-1 text-center font-semibold"
                                        :class="Number(m.Unidades) >= 0 ? 'text-emerald-600' : 'text-red-600'">
                                        {{ Number(m.Unidades) >= 0 ? '+' : '' }}{{ Number(m.Unidades).toFixed(2) }}
                                    </td>
                                    <td class="px-2 py-1 text-center text-gray-700">
                                        {{ Number(m.SaldoResultante).toFixed(2) }}
                                    </td>
                                    <td class="px-2 py-1 text-[10px] text-gray-500 truncate max-w-[150px]">{{ m.Glosa || '-' }}</td>
                                    <td class="px-2 py-1 text-[10px] text-gray-400 whitespace-nowrap">
                                        {{ new Date(m.FechaHora).toLocaleString() }}
                                    </td>
                                </tr>
                                <tr v-if="historialLocal.length === 0">
                                    <td colspan="7" class="px-4 py-6 text-center text-gray-400 text-xs">
                                        <i class="fas fa-inbox text-lg mb-1 block text-gray-300"></i>
                                        Sin movimientos registrados.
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