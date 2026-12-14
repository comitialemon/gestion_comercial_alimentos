<script setup>
import { ref, computed, inject } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const toast = inject('toast')

const props = defineProps({
    tabInicial: { type: String, default: 'ciudad' },
    busqueda: { type: String, default: '' },
    gruposCiudad: { type: Array, default: () => [] },
    gruposProvincia: { type: Array, default: () => [] },
    totales: { type: Object, default: () => ({ ciudad: {}, provincia: {} }) },
})

// ==================== ESTADO ====================
const tabActiva = ref(props.tabInicial || 'ciudad')
const busquedaLocal = ref(props.busqueda || '')
const reabriendo = ref(null)
const modalConfirmVisible = ref(false)
const pedidoSeleccionado = ref(null)
const operadorSeleccionado = ref(null)

// ==================== COMPUTED ====================
const gruposActivos = computed(() =>
    tabActiva.value === 'provincia' ? props.gruposProvincia : props.gruposCiudad
)

const hayGrupos = computed(() => gruposActivos.value.length > 0)

// ==================== FORMATEO ====================
const formatearPrecio = (valor) => {
    const n = parseFloat(valor)
    return isNaN(n) ? '0.00' : n.toFixed(2)
}

const formatearFecha = (fecha) => {
    if (!fecha) return '-'
    const d = new Date(fecha)
    if (isNaN(d.getTime())) return '-'
    return d.toLocaleString('es-BO', {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit'
    })
}

const badgeEstado = (estado) => {
    if (estado === 'Pendiente') return 'bg-blue-100 text-blue-700 border-blue-200'
    if (estado === 'Esperando Pago') return 'bg-purple-100 text-purple-700 border-purple-200'
    return 'bg-gray-100 text-gray-700 border-gray-200'
}

// ==================== TABS ====================
const cambiarTab = (tab) => {
    if (tabActiva.value === tab) return
    tabActiva.value = tab
    router.get(
        '/operacion/pedidos/clientes-mayoristas/pedidos-clientes/reabrir',
        { tab, buscar: busquedaLocal.value },
        { preserveState: true, preserveScroll: true, replace: true }
    )
}

// ==================== BÚSQUEDA ====================
const buscar = () => {
    router.get(
        '/operacion/pedidos/clientes-mayoristas/pedidos-clientes/reabrir',
        { tab: tabActiva.value, buscar: busquedaLocal.value },
        { preserveState: true, preserveScroll: true, replace: true }
    )
}

const limpiarBusqueda = () => {
    busquedaLocal.value = ''
    buscar()
}

// ==================== REABRIR ====================
const abrirConfirmacion = (pedido, operador) => {
    pedidoSeleccionado.value = pedido
    operadorSeleccionado.value = operador
    modalConfirmVisible.value = true
}

const cerrarConfirmacion = () => {
    if (reabriendo.value) return
    modalConfirmVisible.value = false
    pedidoSeleccionado.value = null
    operadorSeleccionado.value = null
}

const confirmarReabrir = async () => {
    const pedido = pedidoSeleccionado.value
    if (!pedido || reabriendo.value) return

    reabriendo.value = pedido.IdPedidoCliente

    try {
        const response = await axios.post(
            `/operacion/pedidos/clientes-mayoristas/pedidos-clientes/${pedido.IdPedidoCliente}/reabrir`
        )

        if (response.data.success) {
            toast?.success('Pedido reabierto', response.data.message)

            modalConfirmVisible.value = false
            pedidoSeleccionado.value = null
            operadorSeleccionado.value = null

            router.reload({ only: ['gruposCiudad', 'gruposProvincia', 'totales'] })
        } else {
            toast?.error('Error', response.data.message || 'No se pudo reabrir')
        }
    } catch (error) {
        console.error('Error al reabrir:', error)
        const data = error.response?.data
        toast?.error('Error', data?.message || 'Error al reabrir el pedido')
    } finally {
        reabriendo.value = null
    }
}

const volver = () => {
    router.visit('/operacion/pedidos/clientes-mayoristas/pedidos-clientes', {
        replace: true,
    })
}
</script>

<template>
    <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100 pb-20">
        <div class="py-4 px-4 sm:py-5 sm:px-6 lg:py-6 lg:px-8">
            <div class="max-w-6xl mx-auto">

                <!-- HEADER -->
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div class="flex items-center gap-3">
                        <button
                            @click="volver"
                            class="w-8 h-8 rounded-lg bg-white border border-gray-200 flex items-center justify-center text-gray-500 hover:text-primary-600 hover:border-primary-300 transition flex-shrink-0"
                        >
                            <i class="fas fa-arrow-left text-xs"></i>
                        </button>
                        <div>
                            <h1 class="text-base lg:text-lg font-bold text-gray-800 flex items-center gap-2">
                                <i class="fas fa-unlock text-amber-600 text-sm"></i>
                                Reabrir Pedidos
                                <span class="text-[9px] bg-amber-100 text-amber-700 px-1.5 py-0.5 rounded-full font-bold">
                                    Admin
                                </span>
                            </h1>
                            <p class="text-xs text-gray-500">
                                Reabre un pedido para que el operador corrija contenedores incompletos.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- TABS -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-1.5 mb-3 flex gap-1">
                    <button
                        @click="cambiarTab('ciudad')"
                        class="flex-1 px-3 py-2 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5"
                        :class="tabActiva === 'ciudad'
                            ? 'bg-primary-600 text-white shadow-sm'
                            : 'text-gray-600 hover:bg-gray-100'"
                    >
                        <i class="fas fa-city text-[10px]"></i>
                        Ciudad
                        <span
                            class="text-[9px] px-1.5 py-0.5 rounded-full font-bold"
                            :class="tabActiva === 'ciudad'
                                ? 'bg-white/20 text-white'
                                : 'bg-gray-200 text-gray-600'"
                        >
                            {{ totales.ciudad?.pedidos || 0 }}
                        </span>
                        <span
                            v-if="(totales.ciudad?.incompletos || 0) > 0"
                            class="text-[9px] px-1.5 py-0.5 rounded-full font-bold bg-amber-500 text-white"
                        >
                            <i class="fas fa-exclamation-triangle text-[7px] mr-0.5"></i>
                            {{ totales.ciudad.incompletos }}
                        </span>
                    </button>

                    <button
                        @click="cambiarTab('provincia')"
                        class="flex-1 px-3 py-2 rounded-lg text-xs font-bold transition flex items-center justify-center gap-1.5"
                        :class="tabActiva === 'provincia'
                            ? 'bg-primary-600 text-white shadow-sm'
                            : 'text-gray-600 hover:bg-gray-100'"
                    >
                        <i class="fas fa-map-marked-alt text-[10px]"></i>
                        Provincia
                        <span
                            class="text-[9px] px-1.5 py-0.5 rounded-full font-bold"
                            :class="tabActiva === 'provincia'
                                ? 'bg-white/20 text-white'
                                : 'bg-gray-200 text-gray-600'"
                        >
                            {{ totales.provincia?.pedidos || 0 }}
                        </span>
                        <span
                            v-if="(totales.provincia?.incompletos || 0) > 0"
                            class="text-[9px] px-1.5 py-0.5 rounded-full font-bold bg-amber-500 text-white"
                        >
                            <i class="fas fa-exclamation-triangle text-[7px] mr-0.5"></i>
                            {{ totales.provincia.incompletos }}
                        </span>
                    </button>
                </div>

                <!-- BUSCADOR -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-3 mb-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative flex-1 min-w-[200px]">
                            <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[10px]"></i>
                            <input
                                type="text"
                                v-model="busquedaLocal"
                                @keyup.enter="buscar"
                                placeholder="Buscar por N° pedido u observaciones..."
                                class="w-full border border-gray-300 rounded-md pl-7 pr-2 py-1 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none"
                            />
                        </div>
                        <button
                            @click="buscar"
                            class="px-3 py-1.5 bg-primary-600 hover:bg-primary-700 text-white rounded-md text-xs font-medium flex items-center gap-1.5"
                        >
                            <i class="fas fa-search text-[10px]"></i>
                            Buscar
                        </button>
                        <button
                            v-if="busqueda"
                            @click="limpiarBusqueda"
                            class="px-3 py-1.5 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-md text-xs font-medium"
                        >
                            <i class="fas fa-times text-[10px] mr-1"></i>
                            Limpiar
                        </button>
                    </div>
                </div>

                <!-- LISTA -->
                <div v-if="!hayGrupos" class="bg-white rounded-xl shadow-sm border border-gray-200 p-10 text-center text-gray-400">
                    <i class="fas fa-inbox text-3xl mb-2 block"></i>
                    <p class="text-sm">No hay pedidos reabribles en {{ tabActiva === 'ciudad' ? 'Ciudad' : 'Provincia' }}</p>
                    <p class="text-[10px] mt-1">
                        Solo se muestran pedidos en estado <strong>Pendiente</strong> o <strong>Esperando Pago</strong>.
                    </p>
                </div>

                <div v-else class="space-y-3">
                    <div
                        v-for="grupo in gruposActivos"
                        :key="grupo.IdOperador"
                        class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden"
                    >
                        <!-- Cabecera operador -->
                        <div class="px-3 py-2 bg-gradient-to-r from-primary-50 to-indigo-50 border-b border-primary-100 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <div class="w-8 h-8 rounded-full bg-primary-500 text-white flex items-center justify-center flex-shrink-0 text-xs font-bold">
                                    <i class="fas fa-user"></i>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="font-bold text-sm text-gray-800 truncate">
                                        {{ grupo.NombreOperador }}
                                    </h3>
                                    <p class="text-[10px] text-gray-500">
                                        <i class="fas fa-shopping-bag text-[8px] mr-1"></i>
                                        {{ grupo.TotalPedidos }} pedido(s)
                                        <span class="mx-1">·</span>
                                        <span class="text-primary-600 font-semibold">
                                            Bs. {{ formatearPrecio(grupo.TotalGeneral) }}
                                        </span>
                                    </p>
                                </div>
                            </div>
                            <span
                                v-if="grupo.TotalConIncompletos > 0"
                                class="text-[9px] px-2 py-0.5 rounded-full font-bold bg-amber-100 text-amber-700 border border-amber-200 flex items-center gap-1"
                            >
                                <i class="fas fa-exclamation-triangle text-[8px]"></i>
                                {{ grupo.TotalConIncompletos }} con incompletos
                            </span>
                        </div>

                        <!-- Pedidos -->
                        <div class="divide-y divide-gray-100">
                            <div
                                v-for="pedido in grupo.Pedidos"
                                :key="pedido.IdPedidoCliente"
                                class="p-3 hover:bg-gray-50/50 transition"
                            >
                                <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-bold text-sm text-gray-800">
                                                #{{ pedido.NumeroPedido }}
                                            </span>
                                            <span
                                                class="text-[9px] px-1.5 py-0.5 rounded-full font-bold border"
                                                :class="badgeEstado(pedido.EstadoPedido)"
                                            >
                                                {{ pedido.EstadoPedido }}
                                            </span>
                                            <span
                                                v-if="pedido.TieneIncompletos"
                                                class="text-[9px] px-1.5 py-0.5 rounded-full font-bold bg-amber-100 text-amber-700 border border-amber-200"
                                            >
                                                <i class="fas fa-exclamation-triangle mr-0.5 text-[8px]"></i>
                                                Incompleto
                                            </span>
                                        </div>
                                        <div class="text-[10px] text-gray-500 mt-0.5">
                                            <i class="fas fa-calendar text-[8px] mr-1"></i>
                                            {{ formatearFecha(pedido.FechaPedido) }}
                                            <span class="mx-1">·</span>
                                            <i class="fas fa-boxes text-[8px] mr-1"></i>
                                            {{ pedido.TotalContenedores }} cont.
                                            <span class="mx-1">·</span>
                                            <i class="fas fa-cubes text-[8px] mr-1"></i>
                                            {{ pedido.TotalUnidades }} und
                                        </div>
                                    </div>

                                    <div class="text-right flex-shrink-0">
                                        <p class="text-[9px] text-gray-400 uppercase font-semibold">Total</p>
                                        <p class="text-sm font-bold text-primary-700 tabular-nums">
                                            Bs. {{ formatearPrecio(pedido.TotalGeneral) }}
                                        </p>
                                    </div>

                                    <div class="flex-shrink-0">
                                        <button
                                            @click="abrirConfirmacion(pedido, grupo)"
                                            :disabled="reabriendo === pedido.IdPedidoCliente"
                                            class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-md text-xs font-medium transition flex items-center gap-1.5 disabled:opacity-50"
                                        >
                                            <i v-if="reabriendo === pedido.IdPedidoCliente" class="fas fa-spinner fa-spin text-[10px]"></i>
                                            <i v-else class="fas fa-unlock text-[10px]"></i>
                                            Reabrir
                                        </button>
                                    </div>
                                </div>

                                <!-- Contenedores incompletos -->
                                <div
                                    v-if="pedido.TieneIncompletos"
                                    class="mt-2 bg-amber-50 border border-amber-100 rounded-lg p-2"
                                >
                                    <p class="text-[10px] font-bold text-amber-800 mb-1">
                                        <i class="fas fa-box-open mr-1"></i>
                                        Contenedores incompletos:
                                    </p>
                                    <ul class="space-y-0.5">
                                        <li
                                            v-for="c in pedido.ContenedoresIncompletos"
                                            :key="c.Codigo"
                                            class="text-[10px] text-amber-700 flex items-start gap-1.5"
                                        >
                                            <i class="fas fa-circle text-[5px] mt-1.5 flex-shrink-0"></i>
                                            <span>
                                                <strong>Contenedor {{ c.Codigo }}:</strong>
                                                tiene {{ c.Actual }} und de {{ c.Capacidad }} und
                                                <span class="opacity-70">(faltan {{ c.Faltante }} und)</span>
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- MODAL CONFIRMACIÓN -->
        <div
            v-if="modalConfirmVisible"
            class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4"
            @click.self="cerrarConfirmacion"
        >
            <div class="bg-white rounded-xl w-full max-w-md overflow-hidden shadow-2xl">
                <div class="px-4 py-3 bg-amber-600 flex items-center gap-2.5">
                    <div class="w-9 h-9 bg-white/20 rounded-lg flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-unlock text-white text-base"></i>
                    </div>
                    <div class="flex-1 min-w-0">
                        <h3 class="font-bold text-white text-sm">Reabrir Pedido</h3>
                        <p class="text-[10px] text-white/80">
                            #{{ pedidoSeleccionado?.NumeroPedido }}
                            <span v-if="operadorSeleccionado">· {{ operadorSeleccionado.NombreOperador }}</span>
                        </p>
                    </div>
                    <button
                        @click="cerrarConfirmacion"
                        :disabled="!!reabriendo"
                        class="text-white/80 hover:text-white p-1.5 rounded-lg hover:bg-white/10 transition disabled:opacity-50"
                    >
                        <i class="fas fa-times text-sm"></i>
                    </button>
                </div>

                <div class="p-4 space-y-2.5 text-xs text-gray-700">
                    <p>
                        El pedido volverá a estado <strong class="text-amber-700">Borrador</strong>
                        y el operador podrá editarlo en su carrito.
                    </p>
                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-2.5">
                        <p class="text-[10px] text-amber-800 flex items-start gap-1.5">
                            <i class="fas fa-info-circle mt-0.5"></i>
                            <span>
                                <strong>Importante:</strong> al reabrir <strong>no se devuelve</strong> el saldo.
                                Cuando el operador finalice de nuevo, se cobrará solo la
                                <strong>diferencia</strong> entre el total nuevo y el total ya pagado.
                            </span>
                        </p>
                    </div>
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-2.5">
                        <div class="flex items-center justify-between text-[10px]">
                            <span class="text-gray-500">Total ya cobrado:</span>
                            <span class="font-bold text-gray-800 tabular-nums">
                                Bs. {{ formatearPrecio(pedidoSeleccionado?.TotalGeneral) }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="px-4 py-2.5 bg-gray-50 flex justify-end gap-2">
                    <button
                        @click="cerrarConfirmacion"
                        :disabled="!!reabriendo"
                        class="px-3 py-1.5 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-md text-xs font-medium disabled:opacity-50"
                    >
                        Cancelar
                    </button>
                    <button
                        @click="confirmarReabrir"
                        :disabled="!!reabriendo"
                        class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-md text-xs font-medium flex items-center gap-1.5 disabled:opacity-50"
                    >
                        <i v-if="reabriendo" class="fas fa-spinner fa-spin text-[10px]"></i>
                        <i v-else class="fas fa-unlock text-[10px]"></i>
                        {{ reabriendo ? 'Reabriendo...' : 'Sí, reabrir' }}
                    </button>
                </div>
            </div>
        </div>

    </div>
</template>

<style scoped>
.tabular-nums {
    font-variant-numeric: tabular-nums;
}

@media (min-width: 1024px) {
    input, button {
        font-size: 13px !important;
    }
}
</style>