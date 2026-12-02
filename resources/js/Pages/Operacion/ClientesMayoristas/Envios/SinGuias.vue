<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, reactive, computed, inject, onMounted, nextTick, onUnmounted } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    transportadoras: { type: Array, default: () => [] },
    fechasAbiertas:  { type: Array, default: () => [] },
})

const toast = inject('toast')

// ==================== ESTADO ====================
const loading      = ref(false)
const pedidos      = ref([])
const buscar       = ref('')
let timerBuscar = null

// ==================== MODAL GUÍAS ====================
const modalVisible       = ref(false)
const pedidoSeleccionado = ref(null)
const guias              = ref([])
const guiasAutocomplete  = ref([])
const guiaInputRefs      = ref([])
const guardando          = ref(false)

// ==================== HELPERS FECHA ====================
const toYMD = (fecha) => {
    if (!fecha) return null
    if (typeof fecha === 'string') return fecha.slice(0, 10)
    const d = new Date(fecha)
    if (isNaN(d.getTime())) return null
    return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`
}

const formatoFecha = (fecha) => {
    if (!fecha) return '-'
    const ymd = toYMD(fecha); if (!ymd) return '-'
    const [y, m, d] = ymd.split('-')
    return `${d}/${m}/${y}`
}

const formatoFechaHora = (fecha) => {
    if (!fecha) return '-'
    const d = new Date(fecha)
    if (isNaN(d.getTime())) return '-'
    return d.toLocaleString('es-BO', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' })
}

// ==================== CARGAR ====================
const cargar = async () => {
    loading.value = true
    try {
        const { data } = await axios.get('/operacion/pedidos/clientes-mayoristas/envios/sin-guias/listar', {
            params: { q: buscar.value.trim() || undefined },
        })
        if (data.success) pedidos.value = data.data || []
    } catch (e) {
        toast?.error('Error', 'No se pudo cargar la lista')
    } finally {
        loading.value = false
    }
}

// ==================== MODAL ====================
const crearGuiaVacia = () => ({
    busqueda: '',
    transportadoraObj: null,
    numero_guia: '',
    costo_envio: 0,
    id_fecha_envio: props.fechasAbiertas[0]?.IdFecha || null,
    observacion: '',
})

const abrirModal = (pedido) => {
    pedidoSeleccionado.value = pedido
    guias.value = [crearGuiaVacia()]
    guiasAutocomplete.value = [{ resultados: [], indiceActivo: -1, dropdownStyle: {} }]
    guiaInputRefs.value = []
    modalVisible.value = true
    nextTick(() => guiaInputRefs.value[0]?.focus())
}

const cerrarModal = () => {
    modalVisible.value = false
    pedidoSeleccionado.value = null
}

const agregarFilaGuia = () => {
    guias.value.push(crearGuiaVacia())
    guiasAutocomplete.value.push({ resultados: [], indiceActivo: -1, dropdownStyle: {} })
    nextTick(() => {
        const idx = guias.value.length - 1
        guiaInputRefs.value[idx]?.focus()
    })
}

const eliminarFilaGuia = (idx) => {
    if (guias.value.length <= 1) return
    guias.value.splice(idx, 1)
    guiasAutocomplete.value.splice(idx, 1)
    guiaInputRefs.value.splice(idx, 1)
}

// ==================== AUTOCOMPLETE ====================
const setGuiaInputRef = (el, idx) => {
    if (el) guiaInputRefs.value[idx] = el
}

const calcularPosicion = (el, alturaMax = 240) => {
    if (!el) return {}
    const rect = el.getBoundingClientRect()
    const espacioAbajo = window.innerHeight - rect.bottom
    if (espacioAbajo < alturaMax && rect.top > alturaMax) {
        return {
            position: 'fixed', left: `${Math.max(8, rect.left)}px`,
            width: `${Math.min(rect.width, window.innerWidth - 16)}px`,
            bottom: `${window.innerHeight - rect.top + 4}px`,
            maxHeight: `${Math.min(alturaMax, rect.top - 8)}px`, zIndex: 9999,
        }
    }
    return {
        position: 'fixed', left: `${Math.max(8, rect.left)}px`,
        width: `${Math.min(rect.width, window.innerWidth - 16)}px`,
        top: `${rect.bottom + 4}px`,
        maxHeight: `${Math.min(alturaMax, espacioAbajo - 8)}px`, zIndex: 9999,
    }
}

const filtrarGuias = (idx) => {
    const g = guias.value[idx]
    const q = (g.busqueda || '').trim().toLowerCase()
    if (q.length < 1) {
        guiasAutocomplete.value[idx].resultados = []
        guiasAutocomplete.value[idx].indiceActivo = -1
        return
    }
    guiasAutocomplete.value[idx].resultados = props.transportadoras
        .filter(t => {
            const nombre = (t.identificador?.Nombre || '').toLowerCase()
            const ciNit  = String(t.identificador?.CI_NIT || '').toLowerCase()
            return nombre.includes(q) || ciNit.includes(q)
        })
        .slice(0, 15)
    guiasAutocomplete.value[idx].indiceActivo = -1
    nextTick(() => {
        const el = guiaInputRefs.value[idx]
        if (el) guiasAutocomplete.value[idx].dropdownStyle = calcularPosicion(el)
    })
}

const seleccionarGuiaTransportadora = (idx, t) => {
    guias.value[idx].transportadoraObj = t
    guias.value[idx].busqueda = `${t.identificador?.Nombre || 'Sin nombre'} (${t.identificador?.CI_NIT || '-'})`
    guiasAutocomplete.value[idx].resultados = []
    guiasAutocomplete.value[idx].indiceActivo = -1
}

const limpiarGuiaTransportadora = (idx) => {
    guias.value[idx].transportadoraObj = null
    guias.value[idx].busqueda = ''
    guiasAutocomplete.value[idx].resultados = []
    nextTick(() => guiaInputRefs.value[idx]?.focus())
}

const onKeydownGuia = (e, idx) => {
    const ac = guiasAutocomplete.value[idx]
    const total = ac.resultados.length
    if (!total) return
    if (e.key === 'ArrowDown') {
        e.preventDefault()
        ac.indiceActivo = (ac.indiceActivo + 1) % total
    } else if (e.key === 'ArrowUp') {
        e.preventDefault()
        ac.indiceActivo = (ac.indiceActivo - 1 + total) % total
    } else if (e.key === 'Enter') {
        e.preventDefault()
        const item = ac.resultados[ac.indiceActivo]
        if (item) seleccionarGuiaTransportadora(idx, item)
    } else if (e.key === 'Escape') {
        ac.resultados = []
        ac.indiceActivo = -1
    }
}

// ==================== GUARDAR ====================
const guardarGuias = async () => {
    const guiasValidas = guias.value.filter(g => g.transportadoraObj)
    if (guiasValidas.length === 0) {
        toast?.error('Atención', 'Agrega al menos una guía con transportadora.')
        return
    }
    if (guiasValidas.some(g => !g.id_fecha_envio)) {
        toast?.error('Atención', 'Selecciona la fecha de envío real en todas las guías.')
        return
    }

    guardando.value = true
    try {
        const { data } = await axios.post(
            `/operacion/pedidos/clientes-mayoristas/envios/${pedidoSeleccionado.value.IdPedidoCliente}/agregar-guias`,
            {
                guias: guiasValidas.map(g => ({
                    id_transportadora: g.transportadoraObj.IdTransportadora,
                    numero_guia: g.numero_guia || null,
                    costo_envio: Number(g.costo_envio) || 0,
                    id_fecha_envio: g.id_fecha_envio || null,
                    observacion: g.observacion || null,
                })),
            }
        )
        if (data.success) {
            toast?.success('Éxito', data.message)
            cerrarModal()
            cargar()
        }
    } catch (e) {
        toast?.error('Error', e.response?.data?.message || 'No se pudo guardar')
    } finally {
        guardando.value = false
    }
}

// ==================== WATCHERS ====================
import { watch } from 'vue'
watch(buscar, () => {
    clearTimeout(timerBuscar)
    timerBuscar = setTimeout(() => cargar(), 300)
})

const onScrollOrResize = () => {
    guias.value.forEach((_, idx) => {
        const ac = guiasAutocomplete.value[idx]
        if (ac?.resultados?.length && guiaInputRefs.value[idx]) {
            ac.dropdownStyle = calcularPosicion(guiaInputRefs.value[idx])
        }
    })
}

onMounted(() => {
    cargar()
    window.addEventListener('resize', onScrollOrResize)
    window.addEventListener('scroll', onScrollOrResize, true)
})

onUnmounted(() => {
    window.removeEventListener('resize', onScrollOrResize)
    window.removeEventListener('scroll', onScrollOrResize, true)
    clearTimeout(timerBuscar)
})
</script>

<template>
    <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100 pb-20">
        <div class="py-4 px-4 sm:py-5 sm:px-6 lg:py-6 lg:px-8">
            <div class="max-w-full mx-auto">

                <!-- HEADER -->
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 bg-orange-100 rounded-xl flex items-center justify-center">
                            <i class="fas fa-exclamation-triangle text-orange-600 text-base"></i>
                        </div>
                        <div>
                            <h1 class="text-base lg:text-lg font-bold text-gray-800">Pedidos sin Guías</h1>
                            <p class="text-xs text-gray-500">Regulariza pedidos en transportadora que no tienen guías registradas</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button @click="cargar" :disabled="loading"
                            class="bg-white hover:bg-gray-50 border border-gray-200 text-gray-700 px-3 py-1.5 rounded-md text-xs font-medium flex items-center gap-1.5 transition shadow-sm disabled:opacity-60">
                            <i class="fas fa-sync-alt text-[10px]" :class="{ 'fa-spin': loading }"></i>
                            {{ loading ? 'Cargando...' : 'Actualizar' }}
                        </button>
                        <span class="text-[11px] text-gray-500 bg-white border border-gray-200 px-2.5 py-1 rounded-md shadow-sm">
                            <b>{{ pedidos.length }}</b> pedido(s) sin guías
                        </span>
                    </div>
                </div>

                <!-- INFO -->
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 mb-3 flex items-start gap-2">
                    <i class="fas fa-info-circle text-amber-500 text-sm flex-shrink-0 mt-0.5"></i>
                    <div class="text-xs text-amber-800">
                        <p class="font-medium mb-0.5">¿Por qué aparecen estos pedidos?</p>
                        <p>Son pedidos que se despacharon a transportadora <strong>antes de la validación actual</strong> y no tienen guías. Aquí puedes agregarles las guías y sus costos.</p>
                    </div>
                </div>

                <!-- FILTROS -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-3 p-2">
                    <div class="relative">
                        <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[11px]"></i>
                        <input v-model="buscar" type="text" placeholder="Buscar por #pedido..."
                            class="w-full border border-gray-300 rounded-md pl-7 pr-2.5 py-1.5 text-sm sm:text-xs outline-none focus:border-primary-500" />
                    </div>
                </div>

                <!-- LISTA -->
                <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                    <div v-if="loading" class="flex justify-center py-12">
                        <i class="fas fa-spinner fa-spin text-primary-500 text-2xl"></i>
                    </div>

                    <div v-else-if="pedidos.length === 0" class="text-center py-12 text-gray-400">
                        <i class="fas fa-check-circle text-emerald-400 text-3xl mb-2 block"></i>
                        <p class="text-sm font-semibold">¡Todo al día!</p>
                        <p class="text-xs mt-1">No hay pedidos pendientes de guías.</p>
                    </div>

                    <div v-else class="relative overflow-x-auto" style="max-height: 75vh; overflow-y: auto;">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50 sticky top-0 z-10">
    <tr>
        <th class="px-4 py-3 text-left text-[10px] font-bold text-gray-500 uppercase w-24">Pedido</th>
        <th class="px-4 py-3 text-left text-[10px] font-bold text-gray-500 uppercase w-32">Estado</th>
        <th class="px-4 py-3 text-left text-[10px] font-bold text-gray-500 uppercase">Operador</th>
        <th class="px-4 py-3 text-left text-[10px] font-bold text-gray-500 uppercase w-32">Fecha Pedido</th>
        <th class="px-4 py-3 text-left text-[10px] font-bold text-gray-500 uppercase w-32">Fecha Entrega</th>
        <th class="px-4 py-3 text-left text-[10px] font-bold text-gray-500 uppercase w-20">Zona</th>
        <th class="px-4 py-3 text-left text-[10px] font-bold text-gray-500 uppercase w-16">Cont.</th>
        <th class="px-4 py-3 text-right text-[10px] font-bold text-gray-500 uppercase w-40">Acciones</th>
    </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <tr v-for="p in pedidos" :key="p.IdPedidoCliente" class="hover:bg-gray-50 transition">
                                    <td class="px-4 py-3 text-xs font-mono font-bold text-primary-700">#{{ p.NumeroPedido }}</td>
                                    <td class="px-4 py-3">
                                        <span v-if="p.EstadoPedido === 'Recibido'"
                                            class="text-[9px] bg-emerald-100 text-emerald-700 px-2 py-1 rounded font-bold">
                                            RECIBIDO
                                        </span>
                                        <span v-else
                                            class="text-[9px] bg-cyan-100 text-cyan-700 px-2 py-1 rounded font-bold">
                                            EN TRANSPORTADORA
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-800"><b>{{ p.OperadorNombre }}</b></td>
                                    <td class="px-4 py-3 text-[11px] text-gray-600 whitespace-nowrap">{{ formatoFechaHora(p.FechaPedido) }}</td>
                                    <td class="px-4 py-3 text-[11px] text-gray-600 whitespace-nowrap">{{ formatoFecha(p.FechaEntrega) }}</td>
                                    <td class="px-4 py-3">
                                        <span v-if="p.Ciudad" class="text-[8px] bg-primary-100 text-primary-700 px-1.5 py-0.5 rounded font-bold border border-primary-200">CIUDAD</span>
                                        <span v-else-if="p.Provincia" class="text-[8px] bg-purple-100 text-purple-700 px-1.5 py-0.5 rounded font-bold border border-purple-200">PROVINCIA</span>
                                        <span v-else class="text-[8px] bg-gray-100 text-gray-500 px-1.5 py-0.5 rounded font-bold border border-gray-200">SIN ZONA</span>
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-600 font-medium">{{ p.TotalContenedores }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <button @click="abrirModal(p)"
                                            class="inline-flex items-center gap-1.5 bg-primary-600 hover:bg-primary-700 text-white px-3 py-1.5 rounded-md text-[10px] font-bold transition shadow-sm">
                                            <i class="fas fa-plus text-[9px]"></i> Agregar guías
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>

        <!-- MODAL GUÍAS -->
        <div v-if="modalVisible" class="fixed inset-0 bg-black/50 flex items-end sm:items-center justify-center z-50 p-0 sm:p-3"
            @click.self="cerrarModal">
            <div class="bg-white w-full sm:max-w-md sm:rounded-xl rounded-t-2xl shadow-xl overflow-hidden max-h-[92vh] flex flex-col">
                <div class="px-4 py-2.5 bg-primary-600 flex items-center justify-between flex-shrink-0">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-white flex items-center gap-1.5">
                            <i class="fas fa-truck text-xs"></i> Agregar Guías
                        </h3>
                        <p class="text-[9px] text-white/80 truncate">
                            Pedido #{{ pedidoSeleccionado?.NumeroPedido }}
                            <span v-if="guias.length > 1"> · {{ guias.length }} guías</span>
                        </p>
                    </div>
                    <button @click="cerrarModal" class="text-white/80 hover:text-white p-1">
                        <i class="fas fa-times text-sm"></i>
                    </button>
                </div>

                <div class="p-4 space-y-3 overflow-y-auto flex-1">
                    <div v-for="(g, idx) in guias" :key="idx"
                        :class="idx > 0 ? 'pt-3 border-t border-dashed border-gray-200' : ''">

                        <div v-if="idx > 0" class="flex items-center justify-between mb-2">
                            <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wide">
                                <i class="fas fa-tag text-primary-600 mr-1"></i> Guía #{{ idx + 1 }}
                            </p>
                            <button @click="eliminarFilaGuia(idx)"
                                class="text-rose-500 hover:text-rose-700 text-[10px] font-medium flex items-center gap-0.5">
                                <i class="fas fa-trash-alt text-[9px]"></i> Quitar
                            </button>
                        </div>

                        <div>
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Transportadora *</label>
                            <div class="flex gap-1">
                                <input :ref="el => setGuiaInputRef(el, idx)" v-model="g.busqueda"
                                    @input="filtrarGuias(idx)" @focus="filtrarGuias(idx)" @keydown="onKeydownGuia($event, idx)"
                                    type="text" placeholder="Busca por nombre o CI/NIT..." autocomplete="off"
                                    class="flex-1 min-w-0 border border-gray-300 rounded-md px-2.5 py-1.5 text-base sm:text-sm outline-none focus:border-primary-500" />
                                <button v-if="g.transportadoraObj" @click="limpiarGuiaTransportadora(idx)"
                                    class="px-2.5 min-w-[40px] min-h-[40px] sm:min-w-0 sm:min-h-0 bg-gray-200 hover:bg-gray-300 rounded-md text-xs flex items-center justify-center">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2 mt-2">
                            <div>
                                <label class="text-[10px] text-gray-500 font-medium block mb-0.5">N° Guía</label>
                                <input v-model="g.numero_guia" type="text"
                                    class="w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-base sm:text-sm outline-none focus:border-primary-500"
                                    placeholder="Ej: ABC-123" />
                            </div>
                            <div>
                                <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Costo (Bs.)</label>
                                <input v-model.number="g.costo_envio" type="number" inputmode="decimal" min="0" step="0.01"
                                    class="w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-base sm:text-sm outline-none focus:border-primary-500"
                                    placeholder="0.00" />
                            </div>
                        </div>

                        <div class="mt-2">
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Fecha de envío real *</label>
                            <select v-model.number="g.id_fecha_envio"
                                class="w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-base sm:text-sm outline-none focus:border-primary-500 bg-white">
                                <option :value="null" disabled>Selecciona una fecha...</option>
                                <option v-for="f in fechasAbiertas" :key="f.IdFecha" :value="f.IdFecha">
                                    {{ formatoFecha(f.Fecha) }}
                                </option>
                            </select>
                        </div>

                        <div class="mt-2">
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Observaciones</label>
                            <input v-model="g.observacion" type="text"
                                class="w-full border border-gray-300 rounded-md px-2.5 py-1.5 text-base sm:text-sm outline-none focus:border-primary-500"
                                placeholder="Opcional..." />
                        </div>

                        <div v-if="g.transportadoraObj" class="mt-2 bg-green-50 border border-green-200 rounded-md p-2 text-[11px] text-green-800 break-words">
                            <i class="fas fa-check-circle mr-1"></i>
                            <b>{{ g.transportadoraObj.identificador?.Nombre || 'Sin nombre' }}</b>
                            <span class="text-green-600">— CI/NIT: {{ g.transportadoraObj.identificador?.CI_NIT || '-' }}</span>
                        </div>
                    </div>

                    <button @click="agregarFilaGuia"
                        class="w-full border-2 border-dashed border-primary-300 text-primary-700 hover:bg-primary-50 rounded-md py-2 text-xs font-bold flex items-center justify-center gap-1.5 transition">
                        <i class="fas fa-plus text-[10px]"></i> Agregar otra guía
                    </button>
                </div>

                <div class="px-4 py-2.5 bg-gray-50 border-t border-gray-200 flex justify-end gap-2 flex-shrink-0">
                    <button @click="cerrarModal" class="px-3 py-2 sm:py-1.5 text-xs text-gray-700 bg-gray-200 hover:bg-gray-300 rounded-md transition min-h-[40px] sm:min-h-0">
                        Cancelar
                    </button>
                    <button @click="guardarGuias" :disabled="guardando"
                        class="px-3 py-2 sm:py-1.5 text-xs bg-primary-600 hover:bg-primary-700 text-white rounded-md transition flex items-center gap-1.5 font-medium min-h-[40px] sm:min-h-0 disabled:opacity-50">
                        <i :class="guardando ? 'fas fa-spinner fa-spin' : 'fas fa-save'" class="text-[10px]"></i>
                        {{ guardando ? 'Guardando...' : `Guardar (${guias.length})` }}
                    </button>
                </div>
            </div>
        </div>

        <!-- DROPDOWNS -->
        <Teleport to="body">
            <template v-for="(g, idx) in guias" :key="'dd-' + idx">
                <div v-if="guiasAutocomplete[idx]?.resultados?.length && !g.transportadoraObj && modalVisible"
                    :style="guiasAutocomplete[idx].dropdownStyle"
                    class="bg-white border border-gray-200 rounded-md shadow-xl overflow-y-auto">
                    <button v-for="(t, i) in guiasAutocomplete[idx].resultados" :key="t.IdTransportadora"
                        @click="seleccionarGuiaTransportadora(idx, t)"
                        @mouseenter="guiasAutocomplete[idx].indiceActivo = i"
                        class="w-full text-left px-3 py-2.5 text-xs flex justify-between items-center gap-2 border-b border-gray-100 last:border-b-0 hover:bg-gray-50 active:bg-gray-100 cursor-pointer transition"
                        :class="guiasAutocomplete[idx].indiceActivo === i ? 'bg-primary-50' : ''">
                        <span class="truncate min-w-0 flex-1">
                            <b>{{ t.identificador?.Nombre || 'Sin nombre' }}</b>
                            <span class="text-gray-400 ml-1">— {{ t.identificador?.CI_NIT || '-' }}</span>
                        </span>
                    </button>
                </div>
            </template>
        </Teleport>
    </div>
</template>

<style scoped>
@media (max-width: 640px) { input, select, textarea { font-size: 16px !important; } }
@media (min-width: 1024px) { input, select, button { font-size: 13px !important; } }
.overflow-x-auto { -webkit-overflow-scrolling: touch; scrollbar-width: thin; }
.overflow-x-auto::-webkit-scrollbar { height: 4px; }
.overflow-x-auto::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
.overflow-x-auto::-webkit-scrollbar-track { background: #f1f5f9; }
.overflow-y-auto::-webkit-scrollbar { width: 4px; }
.overflow-y-auto::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 4px; }
.overflow-y-auto::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 4px; }
.overflow-y-auto::-webkit-scrollbar-thumb:hover { background: #9ca3af; }
</style>