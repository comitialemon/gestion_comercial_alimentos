<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, onMounted, watch, inject, computed } from 'vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const toast = inject('toast')

// ==================== ESTADO ====================
const loading = ref(false)
const guardando = ref(false)
const operadores = ref([])
const buscar = ref('')

// Modal state
const mostrarModal = ref(false)
const modoEdicion = ref(false)
const form = ref({
    IdSucursalEntrega: null,
    IdOperador: null,
    Nombre: '',
    Direccion: '',
    Ubicacion: '',
})
const operadorActual = ref(null)

let timerBuscar = null

// ==================== CARGAR OPERADORES ====================
const cargarOperadores = async () => {
    loading.value = true
    try {
        const { data } = await axios.get('/operacion/pedidos/clientes-mayoristas/sucursales-entrega/operadores', {
            params: { q: buscar.value.trim() || undefined }
        })
        if (data.success) {
            operadores.value = data.data || []
        } else {
            operadores.value = []
            toast?.error('Error', data.message || 'No se pudo cargar la lista')
        }
    } catch (e) {
        console.error(e)
        operadores.value = []
        toast?.error('Error', 'No se pudo cargar la lista')
    } finally {
        loading.value = false
    }
}

// ==================== MODALES ====================
const abrirCrear = (operador) => {
    modoEdicion.value = false
    operadorActual.value = operador
    form.value = {
        IdSucursalEntrega: null,
        IdOperador: operador.IdOperador,
        Nombre: '',
        Direccion: '',
        Ubicacion: '',
    }
    mostrarModal.value = true
}

const abrirEditar = (operador, sucursal) => {
    modoEdicion.value = true
    operadorActual.value = operador
    form.value = {
        IdSucursalEntrega: sucursal.IdSucursalEntrega,
        IdOperador: operador.IdOperador,
        Nombre: sucursal.Nombre,
        Direccion: sucursal.Direccion,
        Ubicacion: sucursal.Ubicacion || '',
    }
    mostrarModal.value = true
}

const cerrarModal = () => {
    mostrarModal.value = false
    form.value = { IdSucursalEntrega: null, IdOperador: null, Nombre: '', Direccion: '', Ubicacion: '' }
    operadorActual.value = null
}

// ==================== GUARDAR SUCURSAL ====================
const guardarSucursal = async () => {
    if (guardando.value) return
    guardando.value = true
    try {
        let res
        if (modoEdicion.value) {
            res = await axios.put(`/operacion/pedidos/clientes-mayoristas/sucursales-entrega/${form.value.IdSucursalEntrega}`, form.value)
        } else {
            res = await axios.post('/operacion/pedidos/clientes-mayoristas/sucursales-entrega', form.value)
        }

        if (res.data.success) {
            toast?.success('Éxito', res.data.message || 'Guardado correctamente')
            cerrarModal()
            cargarOperadores() // Recargar lista
        } else {
            toast?.error('Error', res.data.message || 'No se pudo guardar')
        }
    } catch (e) {
        toast?.error('Error', e.response?.data?.message || 'No se pudo guardar')
    } finally {
        guardando.value = false
    }
}

// ==================== TOGGLE ACTIVO ====================
const toggleActivo = async (sucursal) => {
    try {
        const { data } = await axios.patch(`/operacion/pedidos/clientes-mayoristas/sucursales-entrega/${sucursal.IdSucursalEntrega}/toggle`)
        if (data.success) {
            toast?.success('Éxito', data.message)
            cargarOperadores()
        }
    } catch (e) {
        toast?.error('Error', 'Error al cambiar estado')
    }
}

// ==================== UTILS ====================
const abrirMapa = (ubicacion) => {
    if (ubicacion) window.open(ubicacion, '_blank')
}

watch(buscar, () => {
    clearTimeout(timerBuscar)
    timerBuscar = setTimeout(() => cargarOperadores(), 300)
})

const totalSucursales = computed(() => {
    return operadores.value.reduce((acc, op) => acc + (op.Sucursales?.length || 0), 0)
})

onMounted(() => {
    cargarOperadores()
})
</script>

<template>
    <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100 pb-20">
        <div class="py-4 px-4 sm:py-5 sm:px-6 lg:py-6 lg:px-8">
            <div class="max-w-full mx-auto">

                <!-- HEADER -->
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 bg-primary-100 rounded-xl flex items-center justify-center">
                            <i class="fas fa-map-marker-alt text-primary-600 text-base"></i>
                        </div>
                        <div>
                            <h1 class="text-base lg:text-lg font-bold text-gray-800">Sucursales de Entrega</h1>
                            <p class="text-xs text-gray-500">Configura los puntos de entrega para operadores de Ciudad</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button @click="cargarOperadores" :disabled="loading"
                            class="bg-white hover:bg-gray-50 border border-gray-200 text-gray-700 px-3 py-1.5 rounded-md text-xs font-medium flex items-center gap-1.5 transition shadow-sm disabled:opacity-60">
                            <i class="fas fa-sync-alt text-[10px]" :class="{ 'fa-spin': loading }"></i>
                            {{ loading ? 'Cargando...' : 'Actualizar' }}
                        </button>
                    </div>
                </div>

                <!-- INFO -->
                <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 mb-4 flex items-start gap-2">
                    <i class="fas fa-info-circle text-blue-500 text-sm flex-shrink-0 mt-0.5"></i>
                    <div class="text-xs text-blue-700">
                        <p class="font-medium mb-0.5">Gestión de Sucursales</p>
                        <p>Agrega y edita los puntos de entrega de cada operador. Solo aparecen operadores asignados a <strong>Ciudad</strong>.</p>
                    </div>
                </div>

                <!-- FILTROS -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-3 p-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative flex-1 min-w-[180px]">
                            <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[11px]"></i>
                            <input v-model="buscar" type="text" placeholder="Buscar operador por nombre o CI/NIT..."
                                class="w-full border border-gray-300 rounded-md pl-7 pr-2.5 py-1.5 text-sm sm:text-xs outline-none focus:border-primary-500" />
                        </div>
                        <span class="text-[11px] text-gray-500 px-2">
                            <b>{{ operadores.length }}</b> operadores · 
                            <span class="text-primary-600 font-bold">{{ totalSucursales }}</span> sucursales
                        </span>
                    </div>
                </div>

                <!-- LISTA / TABLA DE OPERADORES -->
                <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                    <div class="relative overflow-x-auto" style="max-height: 75vh; overflow-y: auto;">
                        
                        <!-- Loading -->
                        <div v-if="loading" class="flex justify-center py-12">
                            <i class="fas fa-spinner fa-spin text-primary-500 text-2xl"></i>
                        </div>

                        <!-- VACÍO -->
                        <div v-else-if="operadores.length === 0" class="text-center py-12 text-gray-400">
                            <i class="fas fa-map-marked-alt text-3xl mb-2 block"></i>
                            <p class="text-sm font-semibold">No hay operadores</p>
                            <p class="text-xs mt-1">No se encontraron operadores en Ciudad con este filtro.</p>
                        </div>

                        <!-- ACORDEÓN -->
                        <div v-else class="p-3 space-y-2">
                            <div v-for="op in operadores" :key="op.IdOperador" class="border border-gray-200 rounded-lg overflow-hidden">
                                <!-- Header Operador -->
                                <div class="bg-gray-50 px-4 py-3 flex items-center justify-between">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-primary-100 text-primary-600 flex items-center justify-center font-bold text-xs">
                                            {{ (op.Nombre || '?').charAt(0).toUpperCase() }}
                                        </div>
                                        <div>
                                            <div class="text-xs font-bold text-gray-800">{{ op.Nombre }}</div>
                                            <div class="text-[10px] text-gray-500">CI/NIT: {{ op.CI_NIT || '-' }} · {{ op.Sucursales?.length || 0 }} sucursal(es)</div>
                                        </div>
                                    </div>
                                    <button @click="abrirCrear(op)" class="bg-primary-600 hover:bg-primary-700 text-white px-3 py-1 rounded text-[10px] font-medium flex items-center gap-1 transition shadow-sm">
                                        <i class="fas fa-plus"></i> Agregar Sucursal
                                    </button>
                                </div>
                                
                                <!-- Tabla de Sucursales -->
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-white">
                                        <tr>
                                            <th class="px-3 py-2 text-left text-[10px] font-bold text-gray-500 uppercase">Nombre</th>
                                            <th class="px-3 py-2 text-left text-[10px] font-bold text-gray-500 uppercase">Dirección</th>
                                            <th class="px-3 py-2 text-center text-[10px] font-bold text-gray-500 uppercase">Mapa</th>
                                            <th class="px-3 py-2 text-center text-[10px] font-bold text-gray-500 uppercase">Estado</th>
                                            <th class="px-3 py-2 text-right text-[10px] font-bold text-gray-500 uppercase">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-100">
                                        <tr v-if="!op.Sucursales?.length">
                                            <td colspan="5" class="px-3 py-4 text-center text-xs text-gray-400 italic">Sin sucursales configuradas</td>
                                        </tr>
                                        <tr v-for="s in op.Sucursales" :key="s.IdSucursalEntrega" class="hover:bg-gray-50">
                                            <td class="px-3 py-2 text-xs font-bold text-gray-800">{{ s.Nombre }}</td>
                                            <td class="px-3 py-2 text-xs text-gray-600">{{ s.Direccion }}</td>
                                            <td class="px-3 py-2 text-center">
                                                <button v-if="s.Ubicacion" @click="abrirMapa(s.Ubicacion)" class="text-[10px] text-blue-600 hover:underline">
                                                    <i class="fas fa-map-marker-alt mr-0.5"></i> Ver
                                                </button>
                                                <span v-else class="text-[10px] text-gray-400">-</span>
                                            </td>
                                            <td class="px-3 py-2 text-center">
                                                <span :class="[ 'text-[10px] px-2 py-1 rounded-full font-bold', s.ActivoInactivo === 1 ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500' ]">
                                                    {{ s.ActivoInactivo === 1 ? 'Activa' : 'Inactiva' }}
                                                </span>
                                            </td>
                                            <td class="px-3 py-2 text-right">
                                                <div class="flex items-center justify-end gap-1">
                                                    <button @click="abrirEditar(op, s)" class="p-1.5 text-blue-600 hover:bg-blue-50 rounded transition" title="Editar">
                                                        <i class="fas fa-edit text-[11px]"></i>
                                                    </button>
                                                    <button @click="toggleActivo(s)" :class="['p-1.5 rounded transition', s.ActivoInactivo === 1 ? 'text-rose-600 hover:bg-rose-50' : 'text-emerald-600 hover:bg-emerald-50']" :title="s.ActivoInactivo === 1 ? 'Inactivar' : 'Activar'">
                                                        <i :class="s.ActivoInactivo === 1 ? 'fas fa-ban text-[11px]' : 'fas fa-check text-[11px]'"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL -->
        <div v-if="mostrarModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="cerrarModal">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                    <div>
                        <h2 class="text-sm font-bold text-gray-800">{{ modoEdicion ? 'Editar Sucursal' : 'Nueva Sucursal' }}</h2>
                        <p class="text-[10px] text-gray-500">Operador: {{ operadorActual?.Nombre }}</p>
                    </div>
                    <button @click="cerrarModal" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <div class="p-4 space-y-3">
                    <div>
                        <label class="block text-[11px] font-bold text-gray-700 mb-1">Nombre <span class="text-rose-500">*</span></label>
                        <input v-model="form.Nombre" type="text" placeholder="Ej: Sucursal Centro" maxlength="100"
                            class="w-full border border-gray-300 rounded-md px-3 py-1.5 text-xs outline-none focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-700 mb-1">Dirección <span class="text-rose-500">*</span></label>
                        <input v-model="form.Direccion" type="text" placeholder="Ej: Av. Principal #123" maxlength="255"
                            class="w-full border border-gray-300 rounded-md px-3 py-1.5 text-xs outline-none focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-gray-700 mb-1">Ubicación (Link Google Maps)</label>
                        <input v-model="form.Ubicacion" type="url" placeholder="https://maps.google.com/..." maxlength="500"
                            class="w-full border border-gray-300 rounded-md px-3 py-1.5 text-xs outline-none focus:border-primary-500" />
                    </div>
                </div>

                <div class="px-4 py-3 bg-gray-50 border-t border-gray-200 flex justify-end gap-2">
                    <button @click="cerrarModal" class="px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-100 transition">
                        Cancelar
                    </button>
                    <button @click="guardarSucursal" :disabled="guardando"
                        class="px-4 py-1.5 bg-primary-600 hover:bg-primary-700 text-white text-xs font-medium rounded transition disabled:opacity-60 flex items-center gap-1.5">
                        <i :class="guardando ? 'fas fa-spinner fa-spin' : 'fas fa-save'" class="text-[10px]"></i>
                        {{ guardando ? 'Guardando...' : 'Guardar' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>