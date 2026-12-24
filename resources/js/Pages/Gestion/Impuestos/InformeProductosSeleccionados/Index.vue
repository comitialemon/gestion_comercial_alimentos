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
const fechaInicial = ref('')
const fechaFinal = ref('')
const guardando = ref(false)
const exportando = ref(false)
const error = ref('')
const mensaje = ref('')

// Filtro de productos
const productosFiltrados = computed(() => {
    const q = busqueda.value.trim().toLowerCase()
    if (!q) return props.productosDetalle
    return props.productosDetalle.filter(p =>
        p.nombre?.toLowerCase().includes(q) || p.codigo?.toLowerCase().includes(q)
    )
})

const toggleProducto = (id) => {
    const idx = seleccionadosLocales.value.indexOf(id)
    if (idx === -1) {
        seleccionadosLocales.value.push(id)
    } else {
        seleccionadosLocales.value.splice(idx, 1)
    }
}

const seleccionarTodos = () => {
    const ids = productosFiltrados.value.map(p => p.id)
    ids.forEach(id => {
        if (!seleccionadosLocales.value.includes(id)) {
            seleccionadosLocales.value.push(id)
        }
    })
}

const limpiarSeleccion = () => {
    seleccionadosLocales.value = []
}

// Guardar selección en la BD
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
            mensaje.value = `Selección guardada (${data.total} productos)`
            setTimeout(() => mensaje.value = '', 3000)
        }
    } catch (e) {
        console.error(e)
        error.value = e.response?.data?.error || 'Error al guardar la selección'
    } finally {
        guardando.value = false
    }
}

// Exportar Excel
const exportar = async () => {
    if (seleccionadosLocales.value.length === 0) {
        error.value = 'Selecciona al menos un producto'
        return
    }

    if (fechaInicial.value && fechaFinal.value && fechaFinal.value < fechaInicial.value) {
        error.value = 'La fecha final no puede ser menor a la inicial'
        return
    }

    error.value = ''
    mensaje.value = ''
    exportando.value = true

    try {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')

        // Guardar la selección antes de exportar (para asegurar que esté actualizada)
        await axios.post('/gestion/impuestos/informe-productos-seleccionados/guardar-seleccion', {
            _token: token,
            productos: seleccionadosLocales.value,
        })

        // Exportar
        const response = await axios.post(
            '/gestion/impuestos/informe-productos-seleccionados/exportar',
            {
                _token: token,
                fecha_inicial: fechaInicial.value || null,
                fecha_final: fechaFinal.value || null,
            },
            { responseType: 'blob' }
        )

        // Descargar
        const blob = new Blob([response.data])
        const url = window.URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = `InformeProductosDetalle_${new Date().toISOString().slice(0, 10)}.xlsx`
        document.body.appendChild(link)
        link.click()
        document.body.removeChild(link)
        window.URL.revokeObjectURL(url)

        mensaje.value = 'Informe descargado correctamente'
        setTimeout(() => mensaje.value = '', 3000)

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
        exportando.value = false
    }
}
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <div class="py-4 px-3 sm:px-5 lg:px-6">
            <div class="max-w-5xl mx-auto">
                <!-- Header -->
                <div class="flex items-center gap-2 mb-6">
                    <div class="w-10 h-10 bg-primary-100 rounded-xl flex items-center justify-center">
                        <i class="fas fa-chart-bar text-primary-600 text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold text-gray-800">Informe de Productos Detalle</h1>
                        <p class="text-xs text-gray-500">
                            Selecciona productos y guarda tu configuración para exportar el informe
                        </p>
                    </div>
                </div>

                <!-- Contexto -->
                <div class="bg-white rounded-xl shadow-sm p-4 mb-5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                        <div>
                            <span class="text-gray-500">Sucursal:</span>
                            <span class="font-medium text-gray-800 ml-1">{{ sucursalNombre || 'No definida' }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500">Turno:</span>
                            <span class="font-medium text-gray-800 ml-1">{{ turnoNombre || 'No aplica' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Card principal -->
                <div class="bg-white rounded-xl shadow-sm p-6 mb-5">
                    <!-- Filtros de fecha -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-5">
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

                    <!-- Selección de productos -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-sm font-medium text-gray-700">
                                Productos detalle <span class="text-red-500">*</span>
                            </label>
                            <div class="flex gap-2">
                                <button
                                    @click="seleccionarTodos"
                                    class="text-xs px-2 py-1 border border-gray-300 rounded hover:bg-gray-50"
                                >
                                    Seleccionar todos ({{ productosFiltrados.length }})
                                </button>
                                <button
                                    v-if="seleccionadosLocales.length > 0"
                                    @click="limpiarSeleccion"
                                    class="text-xs px-2 py-1 border border-red-300 text-red-600 rounded hover:bg-red-50"
                                >
                                    Limpiar ({{ seleccionadosLocales.length }})
                                </button>
                            </div>
                        </div>

                        <!-- Buscador -->
                        <input
                            v-model="busqueda"
                            type="text"
                            placeholder="Buscar por nombre o código..."
                            class="w-full border rounded-lg px-3 py-2 text-sm mb-3 focus:ring-primary-500 focus:border-primary-500"
                        />

                        <!-- Lista -->
                        <div class="border border-gray-200 rounded-lg max-h-96 overflow-y-auto">
                            <div v-if="productosFiltrados.length === 0" class="p-4 text-center text-sm text-gray-500">
                                No se encontraron productos
                            </div>
                            <div v-else class="divide-y divide-gray-100">
                                <label
                                    v-for="p in productosFiltrados"
                                    :key="p.id"
                                    class="flex items-center gap-3 px-3 py-2 hover:bg-primary-50 cursor-pointer"
                                    :class="{ 'bg-primary-50': seleccionadosLocales.includes(p.id) }"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="seleccionadosLocales.includes(p.id)"
                                        @change="toggleProducto(p.id)"
                                        class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                    />
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-800 truncate">{{ p.nombre }}</p>
                                        <p class="text-xs text-gray-500">{{ p.codigo }}</p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <p class="text-xs text-gray-500 mt-2">
                            {{ seleccionadosLocales.length }} producto{{ seleccionadosLocales.length !== 1 ? 's' : '' }} seleccionado{{ seleccionadosLocales.length !== 1 ? 's' : '' }}
                        </p>
                    </div>

                    <!-- Mensajes -->
                    <div v-if="mensaje" class="mt-4 bg-emerald-50 border border-emerald-200 rounded-lg p-2">
                        <p class="text-emerald-700 text-xs">
                            <i class="fas fa-check-circle mr-1"></i>
                            {{ mensaje }}
                        </p>
                    </div>

                    <div v-if="error" class="mt-4 bg-red-50 border border-red-200 rounded-lg p-2">
                        <p class="text-red-600 text-xs">{{ error }}</p>
                    </div>

                    <!-- Botones -->
                    <div class="flex flex-col sm:flex-row justify-end gap-2 pt-5">
                        <button
                            @click="guardarSeleccion"
                            :disabled="guardando || seleccionadosLocales.length === 0"
                            class="px-4 py-2 border border-primary-600 text-primary-600 hover:bg-primary-50 rounded-lg text-sm font-medium transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2 justify-center"
                        >
                            <i v-if="guardando" class="fas fa-spinner fa-spin"></i>
                            <i v-else class="fas fa-save"></i>
                            {{ guardando ? 'Guardando...' : 'Guardar selección' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>