<script setup>
import { ref, computed, inject, onMounted } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const toast = inject('toast')

const props = defineProps({
    contratos: { type: Object, default: () => ({ data: [] }) },
    operadoresAsignados: { type: Array, default: () => [] },
    filtros: { type: Object, default: () => ({ search: '', estado: '' }) },
})

// ==================== ESTADO ====================
const buscador = ref(props.filtros?.search || '')
const estadoFiltro = ref(props.filtros?.estado || '')

const modalCrearVisible = ref(false)
const modalEditarVisible = ref(false)
const modalCancelarVisible = ref(false)
const modalDetalleVisible = ref(false)

const contratoSeleccionado = ref(null)
const contratoDetalle = ref(null)
const guardando = ref(false)

const formCrear = ref({
    IdIdentificador: '',
    FechaInicio: '',
    FechaFin: '',
    NumeroContrato: '',
    Observaciones: '',
})

const formEditar = ref({
    FechaInicio: '',
    FechaFin: '',
    NumeroContrato: '',
    Observaciones: '',
})

const formCancelar = ref({
    MotivoCancelacion: '',
})

// ==================== AUTOCOMPLETE OPERADOR ====================
const busquedaOperador = ref('')
const mostrarListaOperadores = ref(false)
const operadorSeleccionado = ref(null)

const operadoresFiltrados = computed(() => {
    if (!busquedaOperador.value) return props.operadoresAsignados
    const termino = busquedaOperador.value.toLowerCase()
    return props.operadoresAsignados.filter(op =>
        (op.Nombre || '').toLowerCase().includes(termino) ||
        (op.CI_NIT || '').toString().toLowerCase().includes(termino) ||
        (op.Sucursal || '').toLowerCase().includes(termino) ||
        (op.NombreAcceso || '').toLowerCase().includes(termino)
    )
})

const seleccionarOperador = (op) => {
    formCrear.value.IdIdentificador = op.IdIdentificador
    busquedaOperador.value = `${op.Nombre} - ${op.CI_NIT}`
    operadorSeleccionado.value = op
    mostrarListaOperadores.value = false
}

// ==================== COMPUTED ====================
const contratosFiltrados = computed(() => {
    if (!props.contratos?.data) return []
    let filtrados = props.contratos.data
    if (buscador.value) {
        const termino = buscador.value.toLowerCase()
        filtrados = filtrados.filter(c => {
            const nombre = c.identificador?.Nombre || ''
            const ci = c.identificador?.CI_NIT || ''
            const numero = c.NumeroContrato || ''
            return nombre.toLowerCase().includes(termino) ||
                   ci.toString().toLowerCase().includes(termino) ||
                   numero.toLowerCase().includes(termino)
        })
    }
    if (estadoFiltro.value) {
        filtrados = filtrados.filter(c => c.Estado === estadoFiltro.value)
    }
    return filtrados
})

const totalContratos = computed(() => props.contratos?.total || 0)

// ==================== FORMATEO ====================
const formatearFecha = (fecha) => {
    if (!fecha) return '-'
    return new Date(fecha).toLocaleDateString('es-BO', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

const formatearFechaHora = (fecha) => {
    if (!fecha) return '-'
    return new Date(fecha).toLocaleString('es-BO', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

const getEstadoBadge = (estado) => {
    const badges = {
        'VIGENTE': 'bg-emerald-100 text-emerald-700 border-emerald-300',
        'VENCIDO': 'bg-gray-200 text-gray-700 border-gray-300',
        'CANCELADO': 'bg-red-100 text-red-700 border-red-300',
    }
    return badges[estado] || 'bg-gray-100 text-gray-700 border-gray-300'
}

const getEstadoIcono = (estado) => {
    const iconos = {
        'VIGENTE': 'fa-check-circle',
        'VENCIDO': 'fa-clock',
        'CANCELADO': 'fa-times-circle',
    }
    return iconos[estado] || 'fa-circle'
}

// ==================== ACCIONES ====================
const aplicarFiltros = () => {
    router.get('/operacion/pedidos/clientes-mayoristas/contratos', {
        search: buscador.value || undefined,
        estado: estadoFiltro.value || undefined,
    }, { preserveState: true, replace: true })
}

const limpiarFiltros = () => {
    buscador.value = ''
    estadoFiltro.value = ''
    aplicarFiltros()
}

const abrirModalCrear = () => {
    formCrear.value = {
        IdIdentificador: '',
        FechaInicio: '',
        FechaFin: '',
        NumeroContrato: '',
        Observaciones: '',
    }
    busquedaOperador.value = ''
    operadorSeleccionado.value = null
    mostrarListaOperadores.value = false
    modalCrearVisible.value = true
}

const cerrarModalCrear = () => {
    modalCrearVisible.value = false
    mostrarListaOperadores.value = false
}

const guardarCrear = async () => {
    if (!formCrear.value.IdIdentificador) {
        toast?.error('Error', 'Debes seleccionar un operador.')
        return
    }
    if (!formCrear.value.FechaInicio || !formCrear.value.FechaFin) {
        toast?.error('Error', 'Debes indicar fecha de inicio y fin.')
        return
    }
    if (formCrear.value.FechaFin < formCrear.value.FechaInicio) {
        toast?.error('Error', 'La fecha de fin no puede ser anterior a la de inicio.')
        return
    }

    guardando.value = true
    try {
        const response = await axios.post('/operacion/pedidos/clientes-mayoristas/contratos', formCrear.value)
        if (response.data.success) {
            toast?.success('Éxito', response.data.message)
            modalCrearVisible.value = false
            router.reload({ only: ['contratos', 'operadoresAsignados'] })
        }
    } catch (error) {
        const msg = error.response?.data?.message || 'Error al crear contrato'
        toast?.error('Error', msg)
    } finally {
        guardando.value = false
    }
}

const abrirModalEditar = (contrato) => {
    contratoSeleccionado.value = contrato
    formEditar.value = {
        FechaInicio: contrato.FechaInicio ? contrato.FechaInicio.substring(0, 10) : '',
        FechaFin: contrato.FechaFin ? contrato.FechaFin.substring(0, 10) : '',
        NumeroContrato: contrato.NumeroContrato || '',
        Observaciones: contrato.Observaciones || '',
    }
    modalEditarVisible.value = true
}

const cerrarModalEditar = () => {
    modalEditarVisible.value = false
    contratoSeleccionado.value = null
}

const guardarEditar = async () => {
    if (!contratoSeleccionado.value) return
    if (!formEditar.value.FechaInicio || !formEditar.value.FechaFin) {
        toast?.error('Error', 'Debes indicar fecha de inicio y fin.')
        return
    }
    if (formEditar.value.FechaFin < formEditar.value.FechaInicio) {
        toast?.error('Error', 'La fecha de fin no puede ser anterior a la de inicio.')
        return
    }

    guardando.value = true
    try {
        const response = await axios.put(`/operacion/pedidos/clientes-mayoristas/contratos/${contratoSeleccionado.value.IdContrato}`, formEditar.value)
        if (response.data.success) {
            toast?.success('Éxito', response.data.message)
            modalEditarVisible.value = false
            router.reload({ only: ['contratos'] })
        }
    } catch (error) {
        const msg = error.response?.data?.message || 'Error al actualizar contrato'
        toast?.error('Error', msg)
    } finally {
        guardando.value = false
    }
}

const abrirModalCancelar = (contrato) => {
    contratoSeleccionado.value = contrato
    formCancelar.value = { MotivoCancelacion: '' }
    modalCancelarVisible.value = true
}

const cerrarModalCancelar = () => {
    modalCancelarVisible.value = false
    contratoSeleccionado.value = null
}

const confirmarCancelar = async () => {
    if (!contratoSeleccionado.value) return
    if (!formCancelar.value.MotivoCancelacion || formCancelar.value.MotivoCancelacion.trim().length < 5) {
        toast?.error('Error', 'Debes indicar el motivo (mínimo 5 caracteres).')
        return
    }

    guardando.value = true
    try {
        const response = await axios.post(
            `/operacion/pedidos/clientes-mayoristas/contratos/${contratoSeleccionado.value.IdContrato}/cancelar`,
            formCancelar.value
        )
        if (response.data.success) {
            toast?.success('Éxito', response.data.message)
            modalCancelarVisible.value = false
            router.reload({ only: ['contratos'] })
        }
    } catch (error) {
        const msg = error.response?.data?.message || 'Error al cancelar contrato'
        toast?.error('Error', msg)
    } finally {
        guardando.value = false
    }
}

const verDetalle = (contrato) => {
    contratoDetalle.value = contrato
    modalDetalleVisible.value = true
}

const cerrarDetalle = () => {
    modalDetalleVisible.value = false
    contratoDetalle.value = null
}

const irANuevoPedido = () => {
    router.visit('/operacion/pedidos/clientes-mayoristas/pedidos-clientes')
}

// ==================== LIFECYCLE ====================
onMounted(() => {
    const urlParams = new URLSearchParams(window.location.search)
    if (urlParams.get('search')) buscador.value = urlParams.get('search')
    if (urlParams.get('estado')) estadoFiltro.value = urlParams.get('estado')
})
</script>

<template>
    <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100 pb-20">
        <div class="py-4 px-3 sm:py-5 sm:px-6 lg:py-6 lg:px-8">
            <div class="max-w-7xl mx-auto">

                <!-- HEADER -->
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 bg-primary-100 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-file-contract text-primary-600 text-base"></i>
                        </div>
                        <div>
                            <h1 class="text-base lg:text-lg font-bold text-gray-800">Contratos de Operadores</h1>
                            <p class="text-xs text-gray-500">{{ totalContratos }} contrato(s) registrados</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <button
                            @click="abrirModalCrear"
                            class="bg-primary-600 hover:bg-primary-700 text-white px-3 py-1.5 rounded-md text-xs font-medium transition flex items-center gap-1.5 shadow-sm"
                        >
                            <i class="fas fa-plus text-[10px]"></i> Nuevo Contrato
                        </button>
                        <button
                            @click="irANuevoPedido"
                            class="bg-white hover:bg-gray-50 border border-gray-200 text-gray-700 px-3 py-1.5 rounded-md text-xs font-medium transition flex items-center gap-1.5 shadow-sm"
                        >
                            <i class="fas fa-arrow-left text-[10px]"></i> Ir a Pedidos
                        </button>
                    </div>
                </div>

                <!-- FILTROS -->
                <div class="bg-white rounded-xl shadow-sm p-3 mb-4 border border-gray-200">
                    <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-end gap-2">
                        <div class="flex-1 min-w-0 sm:min-w-[180px] sm:max-w-[320px]">
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Buscar</label>
                            <div class="relative">
                                <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[10px]"></i>
                                <input type="text" v-model="buscador" @input="aplicarFiltros" placeholder="Nombre, CI/NIT o número..." class="w-full border border-gray-300 rounded-md pl-7 pr-7 py-1 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none" />
                                <button v-if="buscador" @click="buscador = ''; aplicarFiltros()" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                                    <i class="fas fa-times text-[10px]"></i>
                                </button>
                            </div>
                        </div>
                        <div class="w-full sm:w-auto">
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Estado</label>
                            <select v-model="estadoFiltro" @change="aplicarFiltros" class="w-full sm:w-40 border border-gray-300 rounded-md px-2 py-1 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none">
                                <option value="">Todos</option>
                                <option value="VIGENTE">Vigente</option>
                                <option value="VENCIDO">Vencido</option>
                                <option value="CANCELADO">Cancelado</option>
                            </select>
                        </div>
                        <button v-if="buscador || estadoFiltro" @click="limpiarFiltros" class="w-full sm:w-auto px-2.5 py-1 text-[10px] text-gray-600 hover:text-gray-800 bg-gray-100 rounded-md transition flex items-center justify-center gap-1">
                            <i class="fas fa-eraser text-[9px]"></i> Limpiar
                        </button>
                    </div>
                </div>

                <!-- LISTA -->
                <div v-if="contratosFiltrados.length > 0" class="space-y-3">

                    <!-- Vista tabla en desktop / cards en mobile -->
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-xs hidden sm:table">
                                <thead class="bg-gray-50 border-b border-gray-200">
                                    <tr>
                                        <th class="text-left px-3 py-2 font-semibold text-gray-600">Operador</th>
                                        <th class="text-left px-3 py-2 font-semibold text-gray-600">CI/NIT</th>
                                        <th class="text-left px-3 py-2 font-semibold text-gray-600">N° Contrato</th>
                                        <th class="text-left px-3 py-2 font-semibold text-gray-600">Inicio</th>
                                        <th class="text-left px-3 py-2 font-semibold text-gray-600">Fin</th>
                                        <th class="text-left px-3 py-2 font-semibold text-gray-600">Estado</th>
                                        <th class="text-right px-3 py-2 font-semibold text-gray-600">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="contrato in contratosFiltrados" :key="contrato.IdContrato" class="border-b border-gray-100 hover:bg-gray-50 transition">
                                        <td class="px-3 py-2">
                                            <div class="font-medium text-gray-800">{{ contrato.identificador?.Nombre || 'Sin nombre' }}</div>
                                            <div v-if="contrato.Observaciones" class="text-[10px] text-gray-400 truncate max-w-[200px]">{{ contrato.Observaciones }}</div>
                                        </td>
                                        <td class="px-3 py-2 text-gray-600 font-mono">{{ contrato.identificador?.CI_NIT || '-' }}</td>
                                        <td class="px-3 py-2 text-gray-600">{{ contrato.NumeroContrato || '-' }}</td>
                                        <td class="px-3 py-2 text-gray-600">{{ formatearFecha(contrato.FechaInicio) }}</td>
                                        <td class="px-3 py-2 text-gray-600">{{ formatearFecha(contrato.FechaFin) }}</td>
                                        <td class="px-3 py-2">
                                            <span class="px-1.5 py-0.5 text-[9px] rounded-full font-bold border" :class="getEstadoBadge(contrato.Estado)">
                                                <i :class="getEstadoIcono(contrato.Estado)" class="mr-0.5 text-[8px]"></i>
                                                {{ contrato.Estado }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-2 text-right">
                                            <div class="flex items-center justify-end gap-1">
                                                <button @click="verDetalle(contrato)" class="px-2 py-1 text-[10px] bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-md transition flex items-center gap-1 font-medium">
                                                    <i class="fas fa-eye text-[9px]"></i> Ver
                                                </button>
                                                <button
                                                    v-if="contrato.Estado === 'VIGENTE'"
                                                    @click="abrirModalEditar(contrato)"
                                                    class="px-2 py-1 text-[10px] bg-blue-50 hover:bg-blue-100 text-blue-600 rounded-md transition flex items-center gap-1 font-medium"
                                                >
                                                    <i class="fas fa-edit text-[9px]"></i> Editar
                                                </button>
                                                <button
                                                    v-if="contrato.Estado === 'VIGENTE'"
                                                    @click="abrirModalCancelar(contrato)"
                                                    class="px-2 py-1 text-[10px] bg-red-50 hover:bg-red-100 text-red-600 rounded-md transition flex items-center gap-1 font-medium"
                                                >
                                                    <i class="fas fa-times-circle text-[9px]"></i> Cancelar
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Cards mobile -->
                        <div class="sm:hidden divide-y divide-gray-100">
                            <div v-for="contrato in contratosFiltrados" :key="contrato.IdContrato" class="p-3">
                                <div class="flex items-start justify-between gap-2 mb-1.5">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-gray-800 text-sm truncate">{{ contrato.identificador?.Nombre || 'Sin nombre' }}</div>
                                        <div class="text-[10px] text-gray-500 font-mono">{{ contrato.identificador?.CI_NIT || '-' }}</div>
                                    </div>
                                    <span class="px-1.5 py-0.5 text-[9px] rounded-full font-bold border flex-shrink-0" :class="getEstadoBadge(contrato.Estado)">
                                        <i :class="getEstadoIcono(contrato.Estado)" class="mr-0.5 text-[8px]"></i>
                                        {{ contrato.Estado }}
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 gap-1 text-[10px] text-gray-600 mb-2">
                                    <div><span class="text-gray-400">Inicio:</span> {{ formatearFecha(contrato.FechaInicio) }}</div>
                                    <div><span class="text-gray-400">Fin:</span> {{ formatearFecha(contrato.FechaFin) }}</div>
                                    <div v-if="contrato.NumeroContrato" class="col-span-2"><span class="text-gray-400">N°:</span> {{ contrato.NumeroContrato }}</div>
                                </div>
                                <div class="flex gap-1 flex-wrap">
                                    <button @click="verDetalle(contrato)" class="flex-1 px-2 py-1 text-[10px] bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-md transition flex items-center justify-center gap-1 font-medium">
                                        <i class="fas fa-eye text-[9px]"></i> Ver
                                    </button>
                                    <button
                                        v-if="contrato.Estado === 'VIGENTE'"
                                        @click="abrirModalEditar(contrato)"
                                        class="flex-1 px-2 py-1 text-[10px] bg-blue-50 hover:bg-blue-100 text-blue-600 rounded-md transition flex items-center justify-center gap-1 font-medium"
                                    >
                                        <i class="fas fa-edit text-[9px]"></i> Editar
                                    </button>
                                    <button
                                        v-if="contrato.Estado === 'VIGENTE'"
                                        @click="abrirModalCancelar(contrato)"
                                        class="flex-1 px-2 py-1 text-[10px] bg-red-50 hover:bg-red-100 text-red-600 rounded-md transition flex items-center justify-center gap-1 font-medium"
                                    >
                                        <i class="fas fa-times-circle text-[9px]"></i> Cancelar
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- PAGINACIÓN -->
                    <div v-if="props.contratos?.total > 0" class="bg-white rounded-xl shadow-sm px-3 py-2.5 border border-gray-200">
                        <div class="flex flex-col sm:flex-row justify-between items-center gap-2">
                            <div class="text-[11px] text-gray-600">
                                Mostrando <b>{{ props.contratos.from || 0 }}</b>–<b>{{ props.contratos.to || 0 }}</b> de <b>{{ props.contratos.total || 0 }}</b>
                            </div>
                            <div class="flex gap-1 flex-wrap justify-center">
                                <Link
                                    v-for="(link, i) in props.contratos.links"
                                    :key="i"
                                    :href="link.url || '#'"
                                    class="px-2.5 py-1 rounded-lg border text-[10px] transition"
                                    :class="{
                                        'bg-primary-600 text-white border-primary-600': link.active,
                                        'bg-white text-gray-700 hover:bg-gray-50 border-gray-300': !link.active && link.url,
                                        'opacity-50 cursor-not-allowed bg-gray-100 text-gray-400': !link.url,
                                    }"
                                    v-html="link.label"
                                    preserve-state
                                    preserve-scroll
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SIN CONTRATOS -->
                <div v-else class="bg-white rounded-xl shadow-sm p-10 text-center border border-gray-200">
                    <div class="w-16 h-16 bg-primary-50 rounded-full flex items-center justify-center mx-auto mb-3">
                        <i class="fas fa-file-contract text-primary-400 text-3xl"></i>
                    </div>
                    <h3 class="text-sm font-semibold text-gray-700">No hay contratos</h3>
                    <p class="text-xs text-gray-400 mt-1">{{ buscador || estadoFiltro ? 'No hay contratos que coincidan con los filtros' : 'Aún no se ha creado ningún contrato' }}</p>
                    <button v-if="!buscador && !estadoFiltro" @click="abrirModalCrear" class="inline-block mt-3 px-3 py-1.5 bg-primary-600 hover:bg-primary-700 text-white rounded-md text-xs font-medium transition">
                        <i class="fas fa-plus mr-1 text-[10px]"></i> Crear primer contrato
                    </button>
                </div>
            </div>
        </div>

        <!-- ==================== MODAL CREAR ==================== -->
        <Teleport to="body">
            <div v-if="modalCrearVisible" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-end sm:items-center justify-center z-50 p-0 sm:p-3 animate-fade-in" @click.self="cerrarModalCrear">
                <div class="bg-white rounded-t-2xl sm:rounded-xl w-full sm:max-w-lg shadow-2xl overflow-hidden animate-scale-in max-h-[92vh] flex flex-col">
                    <div class="bg-primary-600 px-4 py-3 flex items-center justify-between flex-shrink-0">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 bg-white/20 rounded-lg flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-file-contract text-white text-base"></i>
                            </div>
                            <h3 class="font-bold text-sm text-white">Nuevo Contrato</h3>
                        </div>
                        <button @click="cerrarModalCrear" class="text-white/80 hover:text-white p-1.5 rounded-lg hover:bg-white/10 transition">
                            <i class="fas fa-times text-sm"></i>
                        </button>
                    </div>
                    <div class="p-4 space-y-3 overflow-y-auto">
                        <div>
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Operador (con Operador PedidoClientes) *</label>
                            <div class="relative">
                                <input
                                    type="text"
                                    v-model="busquedaOperador"
                                    @focus="busquedaOperador = ''; mostrarListaOperadores = true"
                                    @input="mostrarListaOperadores = true"
                                    @blur="setTimeout(() => mostrarListaOperadores = false, 200)"
                                    placeholder="Buscar por nombre, CI/NIT o sucursal..."
                                    class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none"
                                    autocomplete="off"
                                />
                                <div
                                    v-if="mostrarListaOperadores && operadoresFiltrados.length"
                                    class="absolute z-20 mt-1 w-full bg-white border border-gray-200 rounded-md shadow-lg max-h-48 overflow-y-auto"
                                >
                                    <div
                                        v-for="op in operadoresFiltrados"
                                        :key="op.IdIdentificador"
                                        @mousedown.prevent="seleccionarOperador(op)"
                                        class="px-2.5 py-1.5 hover:bg-primary-50 cursor-pointer border-b border-gray-100 last:border-b-0"
                                    >
                                        <div class="text-xs font-medium text-gray-800 truncate">{{ op.Nombre }}</div>
                                        <div class="text-[10px] text-gray-500">
                                            <span class="font-mono">{{ op.CI_NIT }}</span> · {{ op.Sucursal }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p v-if="formCrear.IdIdentificador" class="text-[10px] text-emerald-600 mt-0.5">
                                <i class="fas fa-check-circle mr-0.5"></i> Seleccionado: {{ operadorSeleccionado?.Nombre }} — {{ operadorSeleccionado?.CI_NIT }}
                            </p>
                            <p v-else class="text-[10px] text-gray-400 mt-0.5">Solo se muestran operadores con asignación PedidoClientes en esta empresa.</p>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Fecha Inicio *</label>
                                <input type="date" v-model="formCrear.FechaInicio" class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Fecha Fin *</label>
                                <input type="date" v-model="formCrear.FechaFin" class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none" />
                            </div>
                        </div>
                        <div>
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">N° Contrato (opcional)</label>
                            <input type="text" v-model="formCrear.NumeroContrato" placeholder="Ej: CT-2025-001" class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none" />
                        </div>
                        <div>
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Observaciones (opcional)</label>
                            <textarea v-model="formCrear.Observaciones" rows="2" class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none"></textarea>
                        </div>
                    </div>
                    <div class="px-4 py-2.5 bg-gray-50 border-t border-gray-200 flex justify-end gap-2 flex-shrink-0">
                        <button @click="cerrarModalCrear" class="px-3 py-1.5 text-xs text-gray-700 bg-gray-200 hover:bg-gray-300 rounded-md transition">Cancelar</button>
                        <button @click="guardarCrear" :disabled="guardando" class="px-3 py-1.5 text-xs bg-primary-600 hover:bg-primary-700 text-white rounded-md transition flex items-center gap-1.5 font-medium disabled:opacity-60">
                            <i class="fas fa-save text-[10px]"></i> {{ guardando ? 'Guardando...' : 'Guardar Contrato' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ==================== MODAL EDITAR ==================== -->
        <Teleport to="body">
            <div v-if="modalEditarVisible" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-end sm:items-center justify-center z-50 p-0 sm:p-3 animate-fade-in" @click.self="cerrarModalEditar">
                <div class="bg-white rounded-t-2xl sm:rounded-xl w-full sm:max-w-lg shadow-2xl overflow-hidden animate-scale-in max-h-[92vh] flex flex-col">
                    <div class="bg-blue-600 px-4 py-3 flex items-center justify-between flex-shrink-0">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 bg-white/20 rounded-lg flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-edit text-white text-base"></i>
                            </div>
                            <h3 class="font-bold text-sm text-white">Editar Contrato</h3>
                        </div>
                        <button @click="cerrarModalEditar" class="text-white/80 hover:text-white p-1.5 rounded-lg hover:bg-white/10 transition">
                            <i class="fas fa-times text-sm"></i>
                        </button>
                    </div>
                    <div class="p-4 space-y-3 overflow-y-auto">
                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-2 text-[11px] text-blue-700">
                            <i class="fas fa-info-circle mr-1"></i>
                            {{ contratoSeleccionado?.identificador?.Nombre }} — {{ contratoSeleccionado?.identificador?.CI_NIT }}
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Fecha Inicio *</label>
                                <input type="date" v-model="formEditar.FechaInicio" class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none" />
                            </div>
                            <div>
                                <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Fecha Fin *</label>
                                <input type="date" v-model="formEditar.FechaFin" class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none" />
                            </div>
                        </div>
                        <div>
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">N° Contrato</label>
                            <input type="text" v-model="formEditar.NumeroContrato" class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none" />
                        </div>
                        <div>
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Observaciones</label>
                            <textarea v-model="formEditar.Observaciones" rows="2" class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none"></textarea>
                        </div>
                    </div>
                    <div class="px-4 py-2.5 bg-gray-50 border-t border-gray-200 flex justify-end gap-2 flex-shrink-0">
                        <button @click="cerrarModalEditar" class="px-3 py-1.5 text-xs text-gray-700 bg-gray-200 hover:bg-gray-300 rounded-md transition">Cancelar</button>
                        <button @click="guardarEditar" :disabled="guardando" class="px-3 py-1.5 text-xs bg-blue-600 hover:bg-blue-700 text-white rounded-md transition flex items-center gap-1.5 font-medium disabled:opacity-60">
                            <i class="fas fa-save text-[10px]"></i> {{ guardando ? 'Guardando...' : 'Guardar Cambios' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ==================== MODAL CANCELAR ==================== -->
        <Teleport to="body">
            <div v-if="modalCancelarVisible" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-end sm:items-center justify-center z-50 p-0 sm:p-3 animate-fade-in" @click.self="cerrarModalCancelar">
                <div class="bg-white rounded-t-2xl sm:rounded-xl w-full sm:max-w-md shadow-2xl overflow-hidden animate-scale-in max-h-[92vh] flex flex-col">
                    <div class="bg-red-600 px-4 py-3 flex items-center justify-between flex-shrink-0">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 bg-white/20 rounded-lg flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-times-circle text-white text-base"></i>
                            </div>
                            <h3 class="font-bold text-sm text-white">Cancelar Contrato</h3>
                        </div>
                        <button @click="cerrarModalCancelar" class="text-white/80 hover:text-white p-1.5 rounded-lg hover:bg-white/10 transition">
                            <i class="fas fa-times text-sm"></i>
                        </button>
                    </div>
                    <div class="p-4 space-y-3 overflow-y-auto">
                        <div class="bg-red-50 border border-red-200 rounded-lg p-2 text-[11px] text-red-700">
                            <i class="fas fa-exclamation-triangle mr-1"></i>
                            Vas a cancelar el contrato de <b>{{ contratoSeleccionado?.identificador?.Nombre }}</b>.
                            El operador no podrá hacer pedidos hasta que se cree un contrato nuevo.
                        </div>
                        <div>
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Motivo de cancelación *</label>
                            <textarea
                                v-model="formCancelar.MotivoCancelacion"
                                rows="3"
                                placeholder="Ej: Incumplimiento de pago, renuncia, cambio de zona..."
                                class="w-full border border-gray-300 rounded-md px-2 py-1.5 text-sm focus:ring-red-500 focus:border-red-500 outline-none"
                            ></textarea>
                            <p class="text-[10px] text-gray-400 mt-0.5">Mínimo 5 caracteres.</p>
                        </div>
                    </div>
                    <div class="px-4 py-2.5 bg-gray-50 border-t border-gray-200 flex justify-end gap-2 flex-shrink-0">
                        <button @click="cerrarModalCancelar" class="px-3 py-1.5 text-xs text-gray-700 bg-gray-200 hover:bg-gray-300 rounded-md transition">Volver</button>
                        <button @click="confirmarCancelar" :disabled="guardando" class="px-3 py-1.5 text-xs bg-red-600 hover:bg-red-700 text-white rounded-md transition flex items-center gap-1.5 font-medium disabled:opacity-60">
                            <i class="fas fa-times-circle text-[10px]"></i> {{ guardando ? 'Cancelando...' : 'Confirmar Cancelación' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ==================== MODAL DETALLE ==================== -->
        <Teleport to="body">
            <div v-if="modalDetalleVisible" class="fixed inset-0 bg-black/60 backdrop-blur-sm flex items-end sm:items-center justify-center z-50 p-0 sm:p-3 animate-fade-in" @click.self="cerrarDetalle">
                <div class="bg-white rounded-t-2xl sm:rounded-xl w-full sm:max-w-md shadow-2xl overflow-hidden animate-scale-in max-h-[92vh] flex flex-col">
                    <div class="bg-primary-600 px-4 py-3 flex items-center justify-between flex-shrink-0">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 bg-white/20 rounded-lg flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-file-contract text-white text-base"></i>
                            </div>
                            <h3 class="font-bold text-sm text-white">Detalle del Contrato</h3>
                        </div>
                        <button @click="cerrarDetalle" class="text-white/80 hover:text-white p-1.5 rounded-lg hover:bg-white/10 transition">
                            <i class="fas fa-times text-sm"></i>
                        </button>
                    </div>
                    <div class="p-4 space-y-2 text-xs overflow-y-auto">
                        <div class="flex justify-between border-b border-gray-100 pb-1.5">
                            <span class="text-gray-500">Operador</span>
                            <span class="font-medium text-gray-800 text-right">{{ contratoDetalle?.identificador?.Nombre || '-' }}</span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-1.5">
                            <span class="text-gray-500">CI/NIT</span>
                            <span class="font-mono text-gray-800">{{ contratoDetalle?.identificador?.CI_NIT || '-' }}</span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-1.5">
                            <span class="text-gray-500">N° Contrato</span>
                            <span class="text-gray-800">{{ contratoDetalle?.NumeroContrato || '-' }}</span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-1.5">
                            <span class="text-gray-500">Fecha Inicio</span>
                            <span class="text-gray-800">{{ formatearFecha(contratoDetalle?.FechaInicio) }}</span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-1.5">
                            <span class="text-gray-500">Fecha Fin</span>
                            <span class="text-gray-800">{{ formatearFecha(contratoDetalle?.FechaFin) }}</span>
                        </div>
                        <div class="flex justify-between border-b border-gray-100 pb-1.5">
                            <span class="text-gray-500">Estado</span>
                            <span class="px-1.5 py-0.5 text-[9px] rounded-full font-bold border" :class="getEstadoBadge(contratoDetalle?.Estado)">
                                {{ contratoDetalle?.Estado }}
                            </span>
                        </div>
                        <div v-if="contratoDetalle?.Observaciones" class="border-b border-gray-100 pb-1.5">
                            <span class="text-gray-500 block mb-0.5">Observaciones</span>
                            <span class="text-gray-800 text-[11px]">{{ contratoDetalle.Observaciones }}</span>
                        </div>
                        <div v-if="contratoDetalle?.Estado === 'CANCELADO'" class="bg-red-50 border border-red-200 rounded-lg p-2">
                            <p class="text-[10px] text-red-600 font-semibold mb-0.5">Cancelado el {{ formatearFechaHora(contratoDetalle?.FechaCancelacion) }}</p>
                            <p class="text-[11px] text-red-700">{{ contratoDetalle?.MotivoCancelacion }}</p>
                        </div>
                    </div>
                    <div class="px-4 py-2.5 bg-gray-50 border-t border-gray-200 flex justify-end flex-shrink-0">
                        <button @click="cerrarDetalle" class="px-3 py-1.5 text-xs bg-primary-600 hover:bg-primary-700 text-white rounded-md transition flex items-center gap-1.5 font-medium">
                            <i class="fas fa-check text-[10px]"></i> Cerrar
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<style scoped>
@keyframes fadeInUp { from { opacity: 0; transform: translateY(20px) scale(0.95); } to { opacity: 1; transform: translateY(0) scale(1); } }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
@keyframes scaleIn { from { opacity: 0; transform: scale(0.9); } to { opacity: 1; transform: scale(1); } }
.animate-fade-in-up { animation: fadeInUp 0.25s ease-out; }
.animate-fade-in { animation: fadeIn 0.2s ease-out; }
.animate-scale-in { animation: scaleIn 0.25s cubic-bezier(0.16, 1, 0.3, 1); }
@media (min-width: 1024px) { input, select, button, textarea { font-size: 13px !important; } }
</style>