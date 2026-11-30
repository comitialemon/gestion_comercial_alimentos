<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, reactive, computed, inject, onMounted, watch } from 'vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    transportadoras: { type: Array, default: () => [] },
    fechasAbiertas:  { type: Array, default: () => [] },
})

const toast = inject('toast')

// ==================== ESTADO ====================
const loading           = ref(false)
const guardando         = ref(false)
const clientesAgrupados = ref([])
const buscar            = ref('')
const filtroEstado      = ref('todos')
const clientesAbiertos  = ref({})
const modalEditarVisible = ref(false)
const envioEditar       = ref(null)

// Form de edición (SOLO id_fecha_envio es editable)
const editForm = reactive({
    id_fecha_envio: null,
})
const editErrors = ref({})

// Debounce
let timerBuscar = null

// ==================== HELPERS ====================
const formatoFecha = (fecha) => {
    if (!fecha) return '-'
    const ymd = String(fecha).slice(0, 10)
    const [y, m, d] = ymd.split('-')
    if (!y || !m || !d) return fecha
    return `${d}/${m}/${y}`
}

// ==================== CARGAR ====================
const cargar = async () => {
    loading.value = true
    try {
        const { data } = await axios.get('/operacion/pedidos/clientes-mayoristas/envios/listar', {
            params: {
                q: buscar.value.trim() || undefined,
                estado: filtroEstado.value,
            },
        })
        if (data.success) {
            clientesAgrupados.value = data.data || []
        } else {
            clientesAgrupados.value = []
            toast?.error('Error', data.message || 'No se pudo cargar')
        }
    } catch (e) {
        console.error(e)
        toast?.error('Error', 'No se pudo cargar la lista')
    } finally {
        loading.value = false
    }
}

// ==================== TOGGLE ABRIR/CERRAR CLIENTE ====================
const toggleCliente = (c) => {
    clientesAbiertos.value[c.IdIdentificador] = !clientesAbiertos.value[c.IdIdentificador]
}

// ==================== ABRIR/CERRAR EDICIÓN DE UN ENVÍO ====================
const abrirEnvio = async (envio) => {
    try {
        const { data } = await axios.post(`/operacion/pedidos/clientes-mayoristas/envios/${envio.IdEnvio}/abrir`)
        if (data.success) {
            envio.ActivoInactivo = 0
            envio.EsEditable = true
            toast?.success('Éxito', data.message)
        }
    } catch (e) {
        toast?.error('Error', e.response?.data?.message || 'No se pudo abrir')
    }
}

const cerrarEnvio = async (envio) => {
    try {
        const { data } = await axios.post(`/operacion/pedidos/clientes-mayoristas/envios/${envio.IdEnvio}/cerrar`)
        if (data.success) {
            envio.ActivoInactivo = 1
            envio.EsEditable = false
            toast?.success('Éxito', data.message)
        }
    } catch (e) {
        toast?.error('Error', e.response?.data?.message || 'No se pudo cerrar')
    }
}

// ==================== MODAL EDITAR ====================
const abrirModalEditar = (envio) => {
    if (!envio.EsEditable) {
        toast?.warning('Atención', 'Abre el envío primero para poder editarlo.')
        return
    }
    envioEditar.value = envio
    editForm.id_fecha_envio = envio.IdFechaEnvio || props.fechasAbiertas[0]?.IdFecha || null
    editErrors.value = {}
    modalEditarVisible.value = true
}

const cerrarModalEditar = () => {
    modalEditarVisible.value = false
    envioEditar.value = null
}

// ==================== GUARDAR + CIERRE AUTOMÁTICO ====================
const guardarEdicion = async () => {
    guardando.value = true
    editErrors.value = {}
    try {
        // ⚠️ SOLO se envía la fecha. El backend ignora el resto.
        const { data } = await axios.put(
            `/operacion/pedidos/clientes-mayoristas/envios/${envioEditar.value.IdEnvio}`,
            {
                id_fecha_envio: editForm.id_fecha_envio || null,
            }
        )

        if (data.success) {
            // ✅ Cerrar edición automáticamente
            try {
                const { data: closeData } = await axios.post(
                    `/operacion/pedidos/clientes-mayoristas/envios/${envioEditar.value.IdEnvio}/cerrar`
                )
                if (closeData.success) {
                    toast?.success('Éxito', 'Fecha actualizada y envío cerrado automáticamente.')
                } else {
                    toast?.warning('Aviso', 'Fecha actualizada, pero no se pudo cerrar automáticamente.')
                }
            } catch (e) {
                toast?.warning('Aviso', 'Fecha actualizada, pero no se pudo cerrar automáticamente.')
                console.error(e)
            }

            cerrarModalEditar()
            cargar()
        }
    } catch (e) {
        if (e.response?.status === 422) {
            editErrors.value = e.response.data.errors || {}
        }
        toast?.error('Error', e.response?.data?.message || 'No se pudo actualizar')
    } finally {
        guardando.value = false
    }
}

// ==================== WATCHERS ====================
watch(buscar, () => {
    clearTimeout(timerBuscar)
    timerBuscar = setTimeout(() => cargar(), 300)
})
watch(filtroEstado, () => cargar())

// ==================== COMPUTED ====================
const totalEnvios   = computed(() => clientesAgrupados.value.reduce((sum, c) => sum + c.TotalEnvios, 0))
const totalAbiertos = computed(() => clientesAgrupados.value.reduce((sum, c) => sum + c.TotalAbiertos, 0))

// ==================== LIFECYCLE ====================
onMounted(() => cargar())
</script>

<template>
    <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100 pb-20">
        <div class="py-4 px-4 sm:py-5 sm:px-6 lg:py-6 lg:px-8">
            <div class="max-w-full mx-auto">

                <!-- HEADER -->
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 bg-primary-100 rounded-xl flex items-center justify-center">
                            <i class="fas fa-truck text-primary-600 text-base"></i>
                        </div>
                        <div>
                            <h1 class="text-base lg:text-lg font-bold text-gray-800">Envíos por Cliente</h1>
                            <p class="text-xs text-gray-500">Gestiona y edita los envíos agrupados por cliente</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button @click="cargar" :disabled="loading"
                            class="bg-white hover:bg-gray-50 border border-gray-200 text-gray-700 px-3 py-1.5 rounded-md text-xs font-medium flex items-center gap-1.5 transition shadow-sm disabled:opacity-60">
                            <i class="fas fa-sync-alt text-[10px]" :class="{ 'fa-spin': loading }"></i>
                            {{ loading ? 'Cargando...' : 'Actualizar' }}
                        </button>
                        <span class="text-[11px] text-gray-500 bg-white border border-gray-200 px-2.5 py-1 rounded-md shadow-sm">
                            <b>{{ clientesAgrupados.length }}</b> clientes ·
                            <b>{{ totalEnvios }}</b> envíos ·
                            <span class="text-emerald-600 font-bold">{{ totalAbiertos }}</span> abiertos
                        </span>
                    </div>
                </div>

                <!-- FILTROS -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-3 p-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative flex-1 min-w-[180px]">
                            <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[11px]"></i>
                            <input v-model="buscar" type="text" placeholder="Buscar por N° guía o #pedido..."
                                class="w-full border border-gray-300 rounded-md pl-7 pr-2.5 py-1.5 text-sm sm:text-xs outline-none focus:border-primary-500" />
                        </div>
                        <select v-model="filtroEstado"
                            class="border border-gray-300 rounded-md px-2 py-1.5 text-sm sm:text-xs outline-none focus:border-primary-500">
                            <option value="todos">Todos</option>
                            <option value="abiertos">Solo abiertos</option>
                            <option value="cerrados">Solo cerrados</option>
                        </select>
                    </div>
                </div>

                <!-- LISTA AGRUPADA -->
                <div class="space-y-2">
                    <div v-if="loading" class="flex justify-center py-12">
                        <i class="fas fa-spinner fa-spin text-primary-500 text-2xl"></i>
                    </div>

                    <div v-else-if="clientesAgrupados.length === 0" class="bg-white rounded-xl shadow-sm p-12 text-center text-gray-400">
                        <i class="fas fa-inbox text-3xl mb-2 block"></i>
                        <p class="text-sm font-semibold">No hay envíos</p>
                        <p class="text-xs mt-1">Ajusta los filtros o despacha un pedido primero.</p>
                    </div>

                    <div v-for="cliente in clientesAgrupados" :key="cliente.IdIdentificador"
                        class="bg-white rounded-xl shadow-sm overflow-hidden">

                        <!-- HEADER CLIENTE (colapsable) -->
                        <div @click="toggleCliente(cliente)"
                            class="flex items-center justify-between px-4 py-3 cursor-pointer hover:bg-gray-50 transition border-b border-gray-100">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-8 h-8 bg-primary-100 rounded-lg flex items-center justify-center flex-shrink-0">
                                    <i class="fas fa-user text-primary-600 text-xs"></i>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-gray-800 truncate">{{ cliente.ClienteNombre }}</p>
                                    <p class="text-[10px] text-gray-400">CI/NIT: {{ cliente.ClienteCI_NIT || '-' }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="text-[10px] bg-gray-100 text-gray-600 px-2 py-1 rounded-full font-bold">
                                    {{ cliente.TotalEnvios }} envíos
                                </span>
                                <span v-if="cliente.TotalAbiertos > 0" class="text-[10px] bg-emerald-100 text-emerald-700 px-2 py-1 rounded-full font-bold">
                                    {{ cliente.TotalAbiertos }} abiertos
                                </span>
                                <i class="fas text-gray-400 text-xs"
                                    :class="clientesAbiertos[cliente.IdIdentificador] ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                            </div>
                        </div>

                        <!-- ENVÍOS -->
                        <div v-if="clientesAbiertos[cliente.IdIdentificador]" class="divide-y divide-gray-100">
                            <div v-for="envio in cliente.Envios" :key="envio.IdEnvio" class="px-4 py-3">
                                <div class="flex flex-wrap items-start justify-between gap-2 mb-2">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-mono font-bold text-primary-700">#{{ envio.NumeroPedido }}</span>
                                        <span v-if="envio.EsEditable"
                                            class="text-[9px] bg-emerald-100 text-emerald-700 px-1.5 py-0.5 rounded font-bold">
                                            ABIERTO
                                        </span>
                                        <span v-else
                                            class="text-[9px] bg-gray-100 text-gray-500 px-1.5 py-0.5 rounded font-bold">
                                            CERRADO
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <button v-if="!envio.EsEditable" @click="abrirEnvio(envio)"
                                            class="text-[10px] bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 px-2 py-1 rounded font-bold transition">
                                            <i class="fas fa-lock-open mr-0.5"></i> Abrir
                                        </button>
                                        <button v-else @click="cerrarEnvio(envio)"
                                            class="text-[10px] bg-gray-50 hover:bg-gray-100 text-gray-700 border border-gray-200 px-2 py-1 rounded font-bold transition">
                                            <i class="fas fa-lock mr-0.5"></i> Cerrar
                                        </button>
                                        <button @click="abrirModalEditar(envio)"
                                            :disabled="!envio.EsEditable"
                                            class="text-[10px] bg-primary-600 hover:bg-primary-700 text-white px-2 py-1 rounded font-bold transition disabled:opacity-50 disabled:cursor-not-allowed">
                                            <i class="fas fa-pencil-alt mr-0.5"></i> Editar
                                        </button>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1 text-[11px]">
                                    <p><span class="text-gray-400">Transportadora:</span> <b>{{ envio.Transportadora?.Nombre || '-' }}</b></p>
                                    <p><span class="text-gray-400">N° Guía:</span> <b>{{ envio.NumeroGuia || '-' }}</b></p>
                                    <p><span class="text-gray-400">Costo:</span> <b>Bs. {{ envio.CostoEnvio?.toFixed(2) || '0.00' }}</b></p>
                                    <p><span class="text-gray-400">Fecha real de envío:</span> <b>{{ formatoFecha(envio.FechaEnvioReal) }}</b></p>
                                    <p><span class="text-gray-400">Registrado:</span> {{ envio.FechaEnvio || '-' }}</p>
                                    <p><span class="text-gray-400">Entregado:</span> {{ envio.FechaEntregaReal || '-' }}</p>
                                </div>
                                <p v-if="envio.Observaciones" class="text-[10px] text-gray-500 italic mt-1">
                                    Obs: {{ envio.Observaciones }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- MODAL EDITAR (SOLO FECHA) -->
        <div v-if="modalEditarVisible" class="fixed inset-0 bg-black/50 flex items-end sm:items-center justify-center z-50 p-0 sm:p-3"
            @click.self="cerrarModalEditar">
            <div class="bg-white w-full sm:max-w-md sm:rounded-xl rounded-t-2xl shadow-xl overflow-hidden max-h-[92vh] flex flex-col">
                <div class="px-4 py-2.5 bg-primary-600 flex items-center justify-between flex-shrink-0">
                    <div>
                        <h3 class="text-sm font-bold text-white flex items-center gap-1.5">
                            <i class="fas fa-calendar-alt text-xs"></i> Corregir Fecha de Envío
                        </h3>
                        <p class="text-[9px] text-white/80">Pedido #{{ envioEditar?.NumeroPedido }}</p>
                    </div>
                    <button @click="cerrarModalEditar" class="text-white/80 hover:text-white p-1">
                        <i class="fas fa-times text-sm"></i>
                    </button>
                </div>

                <div class="p-4 space-y-3 overflow-y-auto flex-1">

                    <!-- ⚠️ AVISO: solo la fecha es editable -->
                    <div class="bg-amber-50 border border-amber-200 rounded-md px-3 py-2 flex items-start gap-2">
                        <i class="fas fa-info-circle text-amber-600 text-xs mt-0.5"></i>
                        <p class="text-[10px] text-amber-800 leading-snug">
                            Solo puedes corregir la <b>fecha real de envío</b>. El costo, transportadora y guía
                            ya fueron contabilizados en la billetera. Si hay un error en el costo, solicita un
                            <b>ajuste de billetera</b>.
                        </p>
                    </div>

                    <!-- Datos de solo lectura -->
                    <div class="bg-gray-50 rounded-md border border-gray-200 p-2.5 space-y-1.5 text-[11px]">
                        <div class="flex justify-between">
                            <span class="text-gray-500">Transportadora:</span>
                            <b class="text-gray-800 text-right">{{ envioEditar?.Transportadora?.Nombre || '-' }}</b>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">N° Guía:</span>
                            <b class="text-gray-800 text-right">{{ envioEditar?.NumeroGuia || '-' }}</b>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Costo cobrado:</span>
                            <b class="text-gray-800 text-right">Bs. {{ envioEditar?.CostoEnvio?.toFixed(2) || '0.00' }}</b>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Observaciones:</span>
                            <b class="text-gray-800 text-right">{{ envioEditar?.Observaciones || '-' }}</b>
                        </div>
                    </div>

                    <!-- ✅ ÚNICO CAMPO EDITABLE -->
                    <div>
                        <label class="text-[10px] text-gray-500 font-medium block mb-0.5">
                            Fecha de envío real <span class="text-red-500">*</span>
                        </label>
                        <select v-model.number="editForm.id_fecha_envio"
                            class="w-full border rounded-md px-2.5 py-1.5 text-sm outline-none focus:border-primary-500 bg-white"
                            :class="editErrors.id_fecha_envio ? 'border-red-400' : 'border-gray-300'">
                            <option :value="null" disabled>Selecciona una fecha...</option>
                            <option v-for="f in fechasAbiertas" :key="f.IdFecha" :value="f.IdFecha">
                                {{ formatoFecha(f.Fecha) }}
                            </option>
                        </select>
                        <p v-if="editErrors.id_fecha_envio" class="text-[10px] text-red-500 mt-0.5">
                            {{ editErrors.id_fecha_envio[0] }}
                        </p>
                    </div>
                </div>

                <div class="px-4 py-2.5 bg-gray-50 border-t border-gray-200 flex justify-end gap-2 flex-shrink-0">
                    <button @click="cerrarModalEditar"
                        class="px-3 py-2 sm:py-1.5 text-xs text-gray-700 bg-gray-200 hover:bg-gray-300 rounded-md transition">
                        Cancelar
                    </button>
                    <button @click="guardarEdicion" :disabled="guardando"
                        class="px-3 py-2 sm:py-1.5 text-xs bg-primary-600 hover:bg-primary-700 text-white rounded-md transition flex items-center gap-1.5 font-medium disabled:opacity-50">
                        <i :class="guardando ? 'fas fa-spinner fa-spin' : 'fas fa-save'" class="text-[10px]"></i>
                        {{ guardando ? 'Guardando...' : 'Guardar' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
@media (max-width: 640px) { input, select, textarea { font-size: 16px !important; } }
@media (min-width: 1024px) { input, select, button { font-size: 13px !important; } }
</style>