<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, computed } from 'vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    productosDetalle: { type: Array, default: () => [] },
    seleccionados: { type: Array, default: () => [] },
    sucursalNombre: { type: String, default: '' },
    turnoNombre: { type: String, default: '' },
})

const seleccionadosLocales = ref([...props.seleccionados])
const busqueda = ref('')
const guardando = ref(false)
const error = ref('')
const mensaje = ref('')

// 🔥 Seleccionados arriba + búsqueda + orden alfabético
const productosFiltrados = computed(() => {
    const q = busqueda.value.trim().toLowerCase()
    let lista = props.productosDetalle

    if (q) {
        lista = lista.filter(p =>
            p.nombre?.toLowerCase().includes(q) || p.codigo?.toLowerCase().includes(q)
        )
    }

    return [...lista].sort((a, b) => {
        const aSel = seleccionadosLocales.value.includes(a.id) ? 0 : 1
        const bSel = seleccionadosLocales.value.includes(b.id) ? 0 : 1
        if (aSel !== bSel) return aSel - bSel
        return (a.nombre || '').localeCompare(b.nombre || '')
    })
})

const toggleProducto = (id) => {
    const idx = seleccionadosLocales.value.indexOf(id)
    if (idx === -1) seleccionadosLocales.value.push(id)
    else seleccionadosLocales.value.splice(idx, 1)
}

const seleccionarTodos = () => {
    productosFiltrados.value.forEach(p => {
        if (!seleccionadosLocales.value.includes(p.id)) {
            seleccionadosLocales.value.push(p.id)
        }
    })
}

const limpiarSeleccion = () => {
    seleccionadosLocales.value = []
}

const guardarSeleccion = async () => {
    error.value = ''
    mensaje.value = ''
    guardando.value = true

    try {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        const { data } = await axios.post('/gestion/impuestos/informe-productos-seleccionados/guardar-seleccion', {
            _token: token,
            productos: seleccionadosLocales.value,
        })

        if (data.success) {
            mensaje.value = `Selección guardada (${data.total} productos) · Aplica a todas las sucursales`
            setTimeout(() => mensaje.value = '', 3000)
        }
    } catch (e) {
        console.error(e)
        error.value = e.response?.data?.error || 'Error al guardar la selección'
    } finally {
        guardando.value = false
    }
}
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <div class="py-3 px-3 sm:px-4 lg:px-5">
            <div class="max-w-4xl mx-auto">
                <!-- Header -->
                <div class="flex items-center gap-2 mb-4">
                    <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-chart-bar text-primary-600 text-base"></i>
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-base sm:text-lg font-bold text-gray-800 leading-tight">
                            Configuración de Productos Detalle
                        </h1>
                        <p class="text-[11px] sm:text-xs text-gray-500 leading-tight">
                            Selecciona los productos que quieres ver · Aplica a todas las sucursales
                        </p>
                    </div>
                </div>

                <!-- Card principal -->
                <div class="bg-white rounded-xl shadow-sm p-3 sm:p-4 lg:p-5">
                    <!-- 🔥 Botón Guardar ARRIBA -->
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4 pb-3 border-b border-gray-100">
                        <p class="text-[11px] sm:text-xs text-gray-600">
                            <i class="fas fa-info-circle text-primary-600 mr-1"></i>
                            <span class="font-medium text-gray-800">{{ seleccionadosLocales.length }}</span>
                            producto{{ seleccionadosLocales.length !== 1 ? 's' : '' }} seleccionado{{ seleccionadosLocales.length !== 1 ? 's' : '' }}
                            · Todas las sucursales
                        </p>
                        <div class="flex gap-2 justify-end">
                            <button
                                @click="seleccionarTodos"
                                class="text-[11px] sm:text-xs px-2.5 py-1.5 border border-gray-300 rounded-lg hover:bg-gray-50 transition whitespace-nowrap"
                            >
                                <i class="fas fa-check-double mr-1"></i>
                                Todos ({{ productosFiltrados.length }})
                            </button>
                            <button
                                v-if="seleccionadosLocales.length > 0"
                                @click="limpiarSeleccion"
                                class="text-[11px] sm:text-xs px-2.5 py-1.5 border border-red-300 text-red-600 rounded-lg hover:bg-red-50 transition whitespace-nowrap"
                            >
                                <i class="fas fa-times mr-1"></i>
                                Limpiar
                            </button>
                            <button
                                @click="guardarSeleccion"
                                :disabled="guardando || seleccionadosLocales.length === 0"
                                class="text-[11px] sm:text-xs px-3 py-1.5 bg-primary-600 hover:bg-primary-700 text-white rounded-lg font-medium transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-1.5 whitespace-nowrap"
                            >
                                <i v-if="guardando" class="fas fa-spinner fa-spin"></i>
                                <i v-else class="fas fa-save"></i>
                                <span>{{ guardando ? 'Guardando...' : 'Guardar selección' }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Mensajes -->
                    <div v-if="mensaje" class="mb-3 bg-emerald-50 border border-emerald-200 rounded-lg p-2">
                        <p class="text-emerald-700 text-[11px] sm:text-xs">
                            <i class="fas fa-check-circle mr-1"></i>
                            {{ mensaje }}
                        </p>
                    </div>

                    <div v-if="error" class="mb-3 bg-red-50 border border-red-200 rounded-lg p-2">
                        <p class="text-red-600 text-[11px] sm:text-xs">{{ error }}</p>
                    </div>

                    <!-- Buscador -->
                    <div class="mb-3">
                        <div class="relative">
                            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                            <input
                                v-model="busqueda"
                                type="text"
                                placeholder="Buscar por nombre o código..."
                                class="w-full border border-gray-300 rounded-lg pl-8 pr-3 py-2 text-xs sm:text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 focus:outline-none"
                            />
                            <button
                                v-if="busqueda"
                                @click="busqueda = ''"
                                class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 text-xs"
                            >
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Lista de productos -->
                    <div class="border border-gray-200 rounded-lg max-h-[60vh] overflow-y-auto">
                        <div v-if="productosFiltrados.length === 0" class="p-6 text-center text-xs text-gray-500">
                            <i class="fas fa-inbox text-2xl text-gray-300 block mb-2"></i>
                            No se encontraron productos
                        </div>
                        <div v-else class="divide-y divide-gray-100">
                            <label
                                v-for="p in productosFiltrados"
                                :key="p.id"
                                class="flex items-center gap-2 sm:gap-3 px-2.5 sm:px-3 py-2 hover:bg-primary-50 cursor-pointer transition"
                                :class="{ 'bg-primary-50': seleccionadosLocales.includes(p.id) }"
                            >
                                <input
                                    type="checkbox"
                                    :checked="seleccionadosLocales.includes(p.id)"
                                    @change="toggleProducto(p.id)"
                                    class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 flex-shrink-0 w-4 h-4"
                                />
                                <div class="flex-1 min-w-0">
                                    <p class="text-xs sm:text-sm font-medium text-gray-800 truncate leading-tight">
                                        {{ p.nombre }}
                                    </p>
                                    <p class="text-[10px] sm:text-[11px] text-gray-500 leading-tight mt-0.5">
                                        {{ p.codigo }}
                                    </p>
                                </div>
                                <i
                                    v-if="seleccionadosLocales.includes(p.id)"
                                    class="fas fa-check text-primary-600 text-xs flex-shrink-0"
                                ></i>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>