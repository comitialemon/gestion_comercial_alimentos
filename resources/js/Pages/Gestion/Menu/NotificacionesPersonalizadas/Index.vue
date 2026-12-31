<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    tipos: { type: Array, default: () => [] },
    eventos: { type: Array, default: () => [] },
    clienteId: Number,
    sucursalId: Number,
})

const API_BASE = '/gestion/menu/notificaciones-personalizadas'

const isMobile = ref(false)
const handleResize = () => { isMobile.value = window.innerWidth < 640 }

const tiposLocal = ref([...props.tipos])
const operadores = ref([])
const busqueda = ref('')
const filtroModulo = ref('todos')
const filtroEstado = ref('todos')

const mostrarModalTipo = ref(false)
const mostrarModalAsig = ref(false)
const tipoAsig = ref(null)
const asignaciones = ref([])
const busquedaOperador = ref('')
const guardando = ref(false)

const modoAsignacion = ref('OPERADOR')
const nuevoGroupId = ref('')

const MODULOS = [
    { value: 'PEDIDOS', label: 'Pedidos' },
    { value: 'RECLAMOS', label: 'Reclamos' },
    { value: 'INVENTARIO', label: 'Inventario' },
    { value: 'TESORERIA', label: 'Tesorería' },
    { value: 'CALIDAD', label: 'Calidad' },
    { value: 'DISTRIBUCION', label: 'Distribución' },
    { value: 'IMPORTACION', label: 'Importación' },
]

const ICONOS = [
    { value: 'fa-city', label: 'Ciudad' },
    { value: 'fa-map', label: 'Mapa' },
    { value: 'fa-qrcode', label: 'QR' },
    { value: 'fa-boxes-stacked', label: 'Cajas' },
    { value: 'fa-truck-fast', label: 'Camión' },
    { value: 'fa-wallet', label: 'Billetera' },
    { value: 'fa-tags', label: 'Etiquetas' },
    { value: 'fa-clipboard-check', label: 'Calidad' },
    { value: 'fa-bell', label: 'Campana' },
    { value: 'fa-user-check', label: 'Usuario' },
    { value: 'fa-file-import', label: 'Importación' },
]

const COLORES = [
    { value: 'text-blue-600 bg-blue-100', label: 'Azul' },
    { value: 'text-emerald-600 bg-emerald-100', label: 'Verde' },
    { value: 'text-rose-600 bg-rose-100', label: 'Rojo' },
    { value: 'text-amber-600 bg-amber-100', label: 'Ámbar' },
    { value: 'text-purple-600 bg-purple-100', label: 'Morado' },
    { value: 'text-orange-600 bg-orange-100', label: 'Naranja' },
    { value: 'text-sky-600 bg-sky-100', label: 'Celeste' },
    { value: 'text-gray-600 bg-gray-100', label: 'Gris' },
]

const formTipo = ref({
    IdNotificacionPersonalizadaTipo: null,
    IdEvento: null,
    Nombre: '',
    Descripcion: '',
    Modulo: null,
    Icono: 'fa-bell',
    Color: 'text-blue-600 bg-blue-100',
    PlantillaWpp: 'Nuevo pedido #{pedido} del operador {operador}. REVISAR PLATAFORMA: {url}',
})

const tiposFiltrados = computed(() => {
    let resultado = tiposLocal.value || []
    if (busqueda.value) {
        const termino = busqueda.value.toLowerCase()
        resultado = resultado.filter(t =>
            t.Nombre?.toLowerCase().includes(termino) ||
            t.CodigoEvento?.toLowerCase().includes(termino) ||
            t.Descripcion?.toLowerCase().includes(termino)
        )
    }
    if (filtroModulo.value !== 'todos') resultado = resultado.filter(t => t.Modulo === filtroModulo.value)
    if (filtroEstado.value === 'activos') resultado = resultado.filter(t => t.ActivoInactivo)
    else if (filtroEstado.value === 'inactivos') resultado = resultado.filter(t => !t.ActivoInactivo)
    return resultado
})

const operadoresFiltrados = computed(() => {
    const q = busquedaOperador.value.trim().toLowerCase()
    if (!q) return operadores.value
    return operadores.value.filter(o => o.Nombre.toLowerCase().includes(q))
})

const limpiarFiltros = () => {
    busqueda.value = ''
    filtroModulo.value = 'todos'
    filtroEstado.value = 'todos'
}

const abrirNuevoTipo = () => {
    formTipo.value = {
        IdNotificacionPersonalizadaTipo: null,
        IdEvento: null,
        Nombre: '',
        Descripcion: '',
        Modulo: null,
        Icono: 'fa-bell',
        Color: 'text-blue-600 bg-blue-100',
        PlantillaWpp: 'Nuevo pedido #{pedido} del operador {operador}. REVISAR PLATAFORMA: {url}',
    }
    mostrarModalTipo.value = true
}

const abrirEditarTipo = (t) => {
    formTipo.value = {
        ...t,
        IdEvento: t.IdEvento,
        Nombre: (t.Nombre || '').toUpperCase(),
    }
    mostrarModalTipo.value = true
}

const guardarTipo = async () => {
    guardando.value = true
    try {
        const payload = {
            ...formTipo.value,
            Nombre: (formTipo.value.Nombre || '').trim().toUpperCase(),
            Modulo: formTipo.value.Modulo ? formTipo.value.Modulo.toUpperCase() : null,
        }
        let res
        if (payload.IdNotificacionPersonalizadaTipo) {
            res = await axios.put(`${API_BASE}/tipos/${payload.IdNotificacionPersonalizadaTipo}`, payload)
            const idx = tiposLocal.value.findIndex(x => x.IdNotificacionPersonalizadaTipo === res.data.IdNotificacionPersonalizadaTipo)
            if (idx >= 0) tiposLocal.value[idx] = { ...tiposLocal.value[idx], ...res.data }
        } else {
            res = await axios.post(`${API_BASE}/tipos`, payload)
            tiposLocal.value.push({ ...res.data, asignaciones_count: 0 })
        }
        mostrarModalTipo.value = false
    } catch (e) {
        alert(e.response?.data?.message || 'Error guardando tipo')
    } finally {
        guardando.value = false
    }
}

const eliminarTipo = async (t) => {
    if (!confirm(`¿Eliminar/desactivar "${t.Nombre}"?`)) return
    try {
        await axios.delete(`${API_BASE}/tipos/${t.IdNotificacionPersonalizadaTipo}`)
        tiposLocal.value = tiposLocal.value.filter(x => x.IdNotificacionPersonalizadaTipo !== t.IdNotificacionPersonalizadaTipo)
    } catch (e) {
        alert(e.response?.data?.message || 'Error eliminando')
    }
}

const toggleTipo = async (t) => {
    try {
        const res = await axios.post(`${API_BASE}/tipos/${t.IdNotificacionPersonalizadaTipo}/toggle`)
        t.ActivoInactivo = res.data.ActivoInactivo
    } catch (e) {
        alert('Error cambiando estado')
    }
}

const cargarOperadores = async () => {
    if (operadores.value.length) return
    const res = await axios.get(`${API_BASE}/operadores`)
    operadores.value = res.data
}

const abrirAsignaciones = async (t) => {
    tipoAsig.value = t
    await cargarOperadores()
    const res = await axios.get(`${API_BASE}/asignaciones/${t.IdNotificacionPersonalizadaTipo}`)
    asignaciones.value = res.data.asignaciones
    modoAsignacion.value = 'OPERADOR'
    nuevoGroupId.value = ''
    mostrarModalAsig.value = true
}

const asignarOperador = async (operador) => {
    try {
        const res = await axios.post(`${API_BASE}/asignaciones`, {
            IdNotificacionPersonalizadaTipo: tipoAsig.value.IdNotificacionPersonalizadaTipo,
            TipoDestinatario: 'OPERADOR',
            IdOperador: operador.IdOperador,
        })
        if (!asignaciones.value.find(a => a.IdAsignacion === res.data.IdAsignacion)) {
            asignaciones.value.push({ ...res.data, NombreOperador: operador.Nombre })
        }
    } catch (e) {
        alert('Error asignando')
    }
}

const asignarGrupo = async () => {
    const gid = (nuevoGroupId.value || '').trim()
    if (!gid) return
    try {
        const res = await axios.post(`${API_BASE}/asignaciones`, {
            IdNotificacionPersonalizadaTipo: tipoAsig.value.IdNotificacionPersonalizadaTipo,
            TipoDestinatario: 'GRUPO',
            GroupId: gid,
        })
        if (!asignaciones.value.find(a => a.IdAsignacion === res.data.IdAsignacion)) {
            asignaciones.value.push(res.data)
            nuevoGroupId.value = ''
        }
    } catch (e) {
        alert('Error asignando grupo')
    }
}

const quitarAsignacion = async (a) => {
    if (!confirm(`¿Quitar "${a.TipoDestinatario === 'GRUPO' ? a.GroupId : a.NombreOperador}"?`)) return
    await axios.delete(`${API_BASE}/asignaciones/${a.IdAsignacion}`)
    asignaciones.value = asignaciones.value.filter(x => x.IdAsignacion !== a.IdAsignacion)
}

const toggleAsignacion = async (a) => {
    const res = await axios.post(`${API_BASE}/asignaciones/${a.IdAsignacion}/toggle`)
    a.ActivoInactivo = res.data.ActivoInactivo
}

const volver = () => router.get('/gestion')

const getEstadoClase = (activo) => activo ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600'
const getEstadoTexto = (activo) => activo ? 'Activo' : 'Inactivo'

onMounted(() => {
    handleResize()
    window.addEventListener('resize', handleResize)
    cargarOperadores()
})

onUnmounted(() => {
    window.removeEventListener('resize', handleResize)
})
</script>

<template>
    <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100 pb-20">
        <div class="py-4 px-4 sm:py-5 sm:px-6 lg:py-6 lg:px-8">
            <div class="max-w-7xl mx-auto">

                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 bg-primary-100 rounded-xl flex items-center justify-center">
                            <i class="fas fa-user-check text-primary-600 text-base"></i>
                        </div>
                        <div>
                            <h1 class="text-base lg:text-lg font-bold text-gray-800">Notificaciones Personalizadas</h1>
                            <p class="text-xs text-gray-500">Tipos, eventos y asignación de operadores o grupos</p>
                        </div>
                    </div>
                    <button
                        @click="abrirNuevoTipo"
                        class="px-3 py-1.5 bg-primary-600 text-white rounded-md text-xs font-medium hover:bg-primary-700 transition flex items-center gap-1.5"
                    >
                        <i class="fas fa-plus text-[10px]"></i> Nuevo tipo
                    </button>
                </div>

                <div class="bg-white rounded-xl shadow-sm p-3 mb-4">
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="flex-1 min-w-[180px] max-w-[280px]">
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Buscar</label>
                            <div class="relative">
                                <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[10px]"></i>
                                <input
                                    type="text"
                                    v-model="busqueda"
                                    placeholder="Evento, nombre..."
                                    class="w-full border border-gray-300 rounded-md pl-7 pr-7 py-1 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none"
                                />
                                <button v-if="busqueda" @click="busqueda = ''" class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                                    <i class="fas fa-times text-[10px]"></i>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Módulo</label>
                            <select v-model="filtroModulo" class="w-36 border border-gray-300 rounded-md px-2 py-1 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none">
                                <option value="todos">Todos</option>
                                <option v-for="m in MODULOS" :key="m.value" :value="m.value">{{ m.label }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Estado</label>
                            <select v-model="filtroEstado" class="w-32 border border-gray-300 rounded-md px-2 py-1 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none">
                                <option value="todos">Todos</option>
                                <option value="activos">Activos</option>
                                <option value="inactivos">Inactivos</option>
                            </select>
                        </div>

                        <div class="flex gap-1.5 ml-auto">
                            <button @click="limpiarFiltros" class="px-3 py-1.5 bg-gray-200 text-gray-700 rounded-md text-xs font-medium hover:bg-gray-300 transition flex items-center gap-1">
                                <i class="fas fa-eraser text-[10px]"></i> Limpiar
                            </button>
                        </div>
                    </div>
                    <div class="mt-2 text-[10px] text-gray-500">
                        Mostrando <strong>{{ tiposFiltrados.length }}</strong> de <strong>{{ tiposLocal.length }}</strong> tipos
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                    <div class="relative overflow-x-auto" style="max-height: 70vh; overflow-y: auto;">
                        <div v-if="isMobile" class="p-2 space-y-2">
                            <div v-for="t in tiposFiltrados" :key="t.IdNotificacionPersonalizadaTipo" class="bg-gray-50 rounded-lg p-2.5 border border-gray-100">
                                <div class="flex justify-between items-start mb-1.5">
                                    <span class="font-mono font-bold text-sm text-primary-700">{{ t.CodigoEvento || '-' }}</span>
                                    <span class="px-1.5 py-0.5 text-[9px] rounded-full" :class="getEstadoClase(t.ActivoInactivo)">{{ getEstadoTexto(t.ActivoInactivo) }}</span>
                                </div>
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="w-6 h-6 rounded-full flex items-center justify-center" :class="t.Color || 'text-blue-600 bg-blue-100'">
                                        <i :class="['fas', t.Icono || 'fa-bell', 'text-[10px]']"></i>
                                    </span>
                                    <p class="text-xs font-semibold text-gray-800">{{ t.Nombre }}</p>
                                </div>
                                <p class="text-[10px] text-gray-500 mb-1.5">{{ t.Descripcion || 'Sin descripción' }}</p>
                                <div class="flex flex-wrap justify-between items-center gap-2 text-[10px] pt-1.5 border-t border-gray-200">
                                    <span class="text-gray-500">Módulo: <strong>{{ t.Modulo || '-' }}</strong></span>
                                    <span class="text-gray-500">Asignados: <strong>{{ t.asignaciones_count || 0 }}</strong></span>
                                    <div class="flex gap-2">
                                        <button @click="abrirAsignaciones(t)" class="text-blue-600 hover:underline">Asignar</button>
                                        <button @click="abrirEditarTipo(t)" class="text-gray-600 hover:underline">Editar</button>
                                        <button @click="eliminarTipo(t)" class="text-red-600 hover:underline">Eliminar</button>
                                    </div>
                                </div>
                            </div>
                            <div v-if="!tiposFiltrados.length" class="text-center text-gray-400 py-8">
                                <i class="fas fa-search text-2xl mb-1 block"></i>
                                <span class="text-xs">No se encontraron tipos</span>
                            </div>
                        </div>

                        <table v-else class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50 sticky top-0 z-10">
                                <tr>
                                    <th class="px-3 py-1.5 text-left text-[9px] font-medium text-gray-500 uppercase">Evento</th>
                                    <th class="px-3 py-1.5 text-left text-[9px] font-medium text-gray-500 uppercase">Nombre</th>
                                    <th class="px-3 py-1.5 text-left text-[9px] font-medium text-gray-500 uppercase">Módulo</th>
                                    <th class="px-3 py-1.5 text-center text-[9px] font-medium text-gray-500 uppercase w-20">Asignados</th>
                                    <th class="px-3 py-1.5 text-center text-[9px] font-medium text-gray-500 uppercase w-24">Estado</th>
                                    <th class="px-3 py-1.5 text-right text-[9px] font-medium text-gray-500 uppercase w-48">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <tr v-for="t in tiposFiltrados" :key="t.IdNotificacionPersonalizadaTipo" class="hover:bg-gray-50 transition">
                                    <td class="px-3 py-2">
                                        <span class="font-mono font-bold text-xs text-primary-700">{{ t.CodigoEvento || '-' }}</span>
                                        <p class="text-[9px] text-gray-400">{{ t.DescripcionEvento || '' }}</p>
                                    </td>
                                    <td class="px-3 py-2">
                                        <div class="flex items-center gap-2">
                                            <span class="w-6 h-6 rounded-full flex items-center justify-center flex-shrink-0" :class="t.Color || 'text-blue-600 bg-blue-100'">
                                                <i :class="['fas', t.Icono || 'fa-bell', 'text-[10px]']"></i>
                                            </span>
                                            <div class="min-w-0">
                                                <p class="text-xs font-semibold text-gray-800 truncate">{{ t.Nombre }}</p>
                                                <p class="text-[10px] text-gray-400 truncate">{{ t.Descripcion || '-' }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-xs text-gray-600">{{ t.Modulo || '—' }}</td>
                                    <td class="px-3 py-2 text-center text-xs text-gray-600">{{ t.asignaciones_count || 0 }}</td>
                                    <td class="px-3 py-2 text-center">
                                        <button @click="toggleTipo(t)" class="px-1.5 py-0.5 text-[9px] rounded-full" :class="getEstadoClase(t.ActivoInactivo)">{{ getEstadoTexto(t.ActivoInactivo) }}</button>
                                    </td>
                                    <td class="px-3 py-2 text-right space-x-2">
                                        <button @click="abrirAsignaciones(t)" class="text-blue-600 text-xs hover:underline">Asignar</button>
                                        <button @click="abrirEditarTipo(t)" class="text-gray-600 text-xs hover:underline">Editar</button>
                                        <button @click="eliminarTipo(t)" class="text-red-600 text-xs hover:underline">Eliminar</button>
                                    </td>
                                </tr>
                                <tr v-if="!tiposFiltrados.length">
                                    <td colspan="6" class="px-4 py-10 text-center text-gray-400 text-sm">
                                        <i class="fas fa-search text-2xl mb-1 block"></i> No se encontraron tipos
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex justify-end pt-3 mt-3">
                    <button type="button" @click="volver" class="px-3 py-1.5 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-100 transition text-xs font-medium flex items-center gap-1.5">
                        <i class="fas fa-arrow-left text-[10px]"></i> Volver al inicio
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL TIPO -->
        <div v-if="mostrarModalTipo" class="fixed inset-0 bg-black/40 flex items-center justify-center z-50 p-4">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-lg p-5 max-h-[90vh] overflow-y-auto">
                <h2 class="text-base font-bold text-gray-800 mb-3">{{ formTipo.IdNotificacionPersonalizadaTipo ? 'Editar tipo' : 'Nuevo tipo' }}</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2">
                        <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Evento que dispara este tipo *</label>
                        <select v-model="formTipo.IdEvento" class="w-full border border-gray-300 rounded-md px-2 py-1 text-sm outline-none focus:ring-primary-500 focus:border-primary-500">
                            <option :value="null">— Seleccionar evento —</option>
                            <option v-for="e in eventos" :key="e.IdEvento" :value="e.IdEvento">
                                {{ e.Descripcion }} ({{ e.CodigoEvento }})
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Módulo</label>
                        <select v-model="formTipo.Modulo" class="w-full border border-gray-300 rounded-md px-2 py-1 text-sm outline-none focus:ring-primary-500 focus:border-primary-500">
                            <option :value="null">— Seleccionar —</option>
                            <option v-for="m in MODULOS" :key="m.value" :value="m.value">{{ m.label }} ({{ m.value }})</option>
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Nombre *</label>
                        <input v-model="formTipo.Nombre" @input="formTipo.Nombre = formTipo.Nombre.toUpperCase()" class="w-full border border-gray-300 rounded-md px-2 py-1 text-sm uppercase outline-none focus:ring-primary-500 focus:border-primary-500" placeholder="PEDIDOS CIUDAD" />
                    </div>
                    <div class="col-span-2">
                        <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Descripción</label>
                        <input v-model="formTipo.Descripcion" class="w-full border border-gray-300 rounded-md px-2 py-1 text-sm outline-none focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                    <div>
                        <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Ícono</label>
                        <select v-model="formTipo.Icono" class="w-full border border-gray-300 rounded-md px-2 py-1 text-sm outline-none focus:ring-primary-500 focus:border-primary-500">
                            <option :value="null">— Seleccionar —</option>
                            <option v-for="i in ICONOS" :key="i.value" :value="i.value">{{ i.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Color</label>
                        <select v-model="formTipo.Color" class="w-full border border-gray-300 rounded-md px-2 py-1 text-sm outline-none focus:ring-primary-500 focus:border-primary-500">
                            <option :value="null">— Seleccionar —</option>
                            <option v-for="c in COLORES" :key="c.value" :value="c.value">{{ c.label }}</option>
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label class="text-[10px] text-gray-500 font-medium block mb-0.5">Plantilla WhatsApp</label>
                        <textarea v-model="formTipo.PlantillaWpp" rows="3" class="w-full border border-gray-300 rounded-md px-2 py-1 text-sm font-mono outline-none focus:ring-primary-500 focus:border-primary-500" placeholder="Nuevo pedido #{pedido} del operador {operador}. REVISAR PLATAFORMA: {url}"></textarea>
                        <p class="text-[10px] text-gray-400 mt-1">Variables: <code>{pedido}</code>, <code>{operador}</code>, <code>{montoRecarga}</code>, <code>{url}</code>, <code>{mensaje}</code></p>
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-4">
                    <button @click="mostrarModalTipo = false" class="px-3 py-1.5 border border-gray-300 rounded-md text-xs text-gray-700 hover:bg-gray-50">Cancelar</button>
                    <button @click="guardarTipo" :disabled="guardando" class="px-3 py-1.5 bg-primary-600 text-white rounded-md text-xs font-medium hover:bg-primary-700 disabled:opacity-50">{{ guardando ? 'Guardando...' : 'Guardar' }}</button>
                </div>
            </div>
        </div>

        <!-- MODAL ASIGNACIONES -->
        <div v-if="mostrarModalAsig" class="fixed inset-0 bg-black/40 flex items-center justify-center z-50 p-4">
            <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl p-5 max-h-[90vh] overflow-y-auto">
                <h2 class="text-base font-bold text-gray-800 mb-1">Asignar destinatarios — {{ tipoAsig?.Nombre }}</h2>
                <p class="text-xs text-gray-500 mb-3">Elige operadores o ingresa el ID de grupo de UltraMsg.</p>

                <div class="flex gap-2 mb-3">
                    <button
                        @click="modoAsignacion = 'OPERADOR'"
                        class="px-3 py-1.5 rounded-md text-xs font-medium border transition"
                        :class="modoAsignacion === 'OPERADOR' ? 'bg-primary-600 text-white border-primary-600' : 'bg-white text-gray-600 border-gray-300 hover:bg-gray-50'"
                    >
                        <i class="fas fa-user mr-1"></i> Operador
                    </button>
                    <button
                        @click="modoAsignacion = 'GRUPO'"
                        class="px-3 py-1.5 rounded-md text-xs font-medium border transition"
                        :class="modoAsignacion === 'GRUPO' ? 'bg-primary-600 text-white border-primary-600' : 'bg-white text-gray-600 border-gray-300 hover:bg-gray-50'"
                    >
                        <i class="fas fa-users mr-1"></i> Grupo
                    </button>
                </div>

                <div v-if="modoAsignacion === 'OPERADOR'">
                    <div class="relative mb-3">
                        <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[10px]"></i>
                        <input v-model="busquedaOperador" placeholder="Buscar operador..." class="w-full border border-gray-300 rounded-md pl-7 pr-2 py-1 text-sm outline-none focus:ring-primary-500 focus:border-primary-500" />
                    </div>
                </div>

                <div v-else class="mb-3">
                    <label class="text-[10px] text-gray-500 font-medium block mb-0.5">ID del grupo (UltraMsg)</label>
                    <div class="flex gap-2">
                        <input
                            v-model="nuevoGroupId"
                            placeholder="ej. 1203630xxxx@g.us"
                            class="flex-1 border border-gray-300 rounded-md px-2 py-1 text-sm outline-none focus:ring-primary-500 focus:border-primary-500"
                        />
                        <button @click="asignarGrupo" class="px-3 py-1.5 bg-primary-600 text-white rounded-md text-xs font-medium hover:bg-primary-700">
                            Agregar
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div v-if="modoAsignacion === 'OPERADOR'" class="border border-gray-200 rounded-lg p-2 max-h-72 overflow-y-auto">
                        <div class="text-[10px] text-gray-500 uppercase font-medium mb-1">Disponibles</div>
                        <div v-for="op in operadoresFiltrados" :key="op.IdOperador" class="flex items-center justify-between px-2 py-1 hover:bg-gray-50 rounded">
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-gray-800 truncate">{{ op.Nombre }}</p>
                                <p class="text-[10px] text-gray-400 truncate"><i class="fas fa-phone mr-1"></i>{{ op.NumeroCelular }}</p>
                            </div>
                            <button
                                v-if="!asignaciones.find(a => a.TipoDestinatario === 'OPERADOR' && a.IdOperador === op.IdOperador && a.ActivoInactivo)"
                                @click="asignarOperador(op)"
                                class="text-[10px] text-blue-600 hover:underline font-medium flex-shrink-0 ml-2"
                            >
                                Asignar
                            </button>
                            <span v-else class="text-[10px] text-emerald-600 font-medium flex-shrink-0 ml-2">✓</span>
                        </div>
                    </div>

                    <div :class="modoAsignacion === 'OPERADOR' ? '' : 'sm:col-span-2'" class="border border-gray-200 rounded-lg p-2 max-h-72 overflow-y-auto">
                        <div class="text-[10px] text-gray-500 uppercase font-medium mb-1">Asignados</div>
                        <div v-for="a in asignaciones" :key="a.IdAsignacion" class="flex items-center justify-between px-2 py-1 hover:bg-gray-50 rounded">
                            <div class="min-w-0">
                                <span class="text-xs text-gray-700" :class="{ 'line-through text-gray-400': !a.ActivoInactivo }">
                                    <template v-if="a.TipoDestinatario === 'GRUPO'">
                                        <i class="fas fa-users mr-1 text-purple-600"></i> Grupo: {{ a.GroupId }}
                                    </template>
                                    <template v-else>
                                        {{ a.NombreOperador }}
                                    </template>
                                </span>
                            </div>
                            <div class="flex gap-1.5 flex-shrink-0">
                                <button @click="toggleAsignacion(a)" class="text-[10px] text-gray-500 hover:underline">{{ a.ActivoInactivo ? 'Pausar' : 'Activar' }}</button>
                                <button @click="quitarAsignacion(a)" class="text-[10px] text-red-600 hover:underline">Quitar</button>
                            </div>
                        </div>
                        <div v-if="!asignaciones.length" class="text-[10px] text-gray-400 px-2 py-4 text-center">Sin asignaciones</div>
                    </div>
                </div>

                <div class="flex justify-end mt-4">
                    <button @click="mostrarModalAsig = false" class="px-3 py-1.5 border border-gray-300 rounded-md text-xs text-gray-700 hover:bg-gray-50">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
@media (min-width: 1024px) {
    input, select, button, textarea { font-size: 13px !important; }
}
.overflow-y-auto::-webkit-scrollbar { width: 4px; }
.overflow-y-auto::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 4px; }
.overflow-y-auto::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 4px; }
.overflow-y-auto::-webkit-scrollbar-thumb:hover { background: #9ca3af; }
</style>