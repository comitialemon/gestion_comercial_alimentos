<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, computed, inject, onMounted, onUnmounted, watch } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    producto: { type: Object, required: true },
    precioBase: { type: Number, required: true },
    preciosSucursal: { type: Array, default: () => [] },
    preciosMayorista: { type: Array, default: () => [] },
    sucursales: { type: Array, default: () => [] },
    comisionistas: { type: Array, default: () => [] },
    solicitudesPendientes: { type: Array, default: () => [] },
})

const toast = inject('toast')

// ========== ESTADO DE CAMBIOS ==========
const nuevoPrecioBase = ref(props.precioBase)
const cambiosSucursal = ref({}) 
const cambiosMayorista = ref({}) 
const motivo = ref('')
const observacion = ref('')
const enviando = ref(false)

// 🔥 FECHA DE VIGENCIA
const fechaVigencia = ref(new Date().toISOString().split('T')[0])

// Inicializar sucursal
props.preciosSucursal.forEach(p => {
    cambiosSucursal.value[p.IdSucursal] = {
        anterior: Number(p.Precio),
        nuevo: Number(p.Precio),
        esNuevo: false,
        sucursal_nombre: p.sucursal_nombre,
        sucursal_numero: p.sucursal_numero,
    }
})

// Inicializar mayorista
props.preciosMayorista.forEach(p => {
    const key = `${p.IdSucursal}__${p.IdIdentificador}`
    cambiosMayorista.value[key] = {
        anterior: Number(p.Precio),
        nuevo: Number(p.Precio),
        esNuevo: false,
        IdSucursal: p.IdSucursal,
        IdIdentificador: p.IdIdentificador,
        sucursal_nombre: p.sucursal_nombre,
        comisionista_nombre: p.comisionista_nombre,
        comisionista_ci: p.comisionista_ci,
    }
})

// ========== AUTOCOMPLETE SUCURSAL ==========
const busquedaSucursal = ref('')
const showSucursalDropdown = ref(false)
const sucursalInputRef = ref(null)
const sucursalDropdownRef = ref(null)

const sucursalesFiltradas = computed(() => {
    if (!busquedaSucursal.value.trim()) return props.sucursales
    const term = busquedaSucursal.value.toLowerCase()
    return props.sucursales.filter(s => s.nombre.toLowerCase().includes(term))
})

const seleccionarSucursalNueva = (s) => {
    nuevaSucursalId.value = s.id
    busquedaSucursal.value = s.nombre
    showSucursalDropdown.value = false
}

const seleccionarSucursalMayorista = (s) => {
    nuevaMayoristaSucursal.value = s.id
    busquedaSucursal.value = s.nombre
    showSucursalDropdown.value = false
}

const limpiarSeleccionSucursal = () => {
    nuevaSucursalId.value = ''
    nuevaMayoristaSucursal.value = ''
    busquedaSucursal.value = ''
    showSucursalDropdown.value = false
}

// ========== AUTOCOMPLETE COMISIONISTA (SERVER SIDE) ==========
const busquedaComisionista = ref('')
const showComisionistaDropdown = ref(false)
const comisionistaInputRef = ref(null)
const comisionistaDropdownRef = ref(null)
const comisionistasResultados = ref([])
const buscandoComisionista = ref(false)
let timeoutComisionista = null

const buscarComisionistas = async () => {
    buscandoComisionista.value = true
    try {
        const { data } = await axios.get('/api/precios/buscar-comisionistas', {
            params: { q: busquedaComisionista.value }
        })
        comisionistasResultados.value = data
    } catch (error) {
        console.error('Error buscando comisionistas', error)
    } finally {
        buscandoComisionista.value = false
    }
}

watch(busquedaComisionista, () => {
    clearTimeout(timeoutComisionista)
    timeoutComisionista = setTimeout(() => {
        buscarComisionistas()
    }, 300)
})

const abrirBusquedaComisionista = () => {
    showComisionistaDropdown.value = true
    if (comisionistasResultados.value.length === 0) {
        buscarComisionistas()
    }
}

const seleccionarComisionista = (c) => {
    nuevaMayoristaComisionista.value = c.id
    busquedaComisionista.value = `${c.ci} - ${c.nombre}`
    showComisionistaDropdown.value = false
}

const limpiarSeleccionComisionista = () => {
    nuevaMayoristaComisionista.value = ''
    busquedaComisionista.value = ''
    showComisionistaDropdown.value = false
    comisionistasResultados.value = []
}

// CLICK OUTSIDE
const handleClickOutside = (event) => {
    if (sucursalInputRef.value && !sucursalInputRef.value.contains(event.target) && 
        sucursalDropdownRef.value && !sucursalDropdownRef.value.contains(event.target)) {
        showSucursalDropdown.value = false
    }
    if (comisionistaInputRef.value && !comisionistaInputRef.value.contains(event.target) && 
        comisionistaDropdownRef.value && !comisionistaDropdownRef.value.contains(event.target)) {
        showComisionistaDropdown.value = false
    }
}

onMounted(() => { document.addEventListener('click', handleClickOutside) })
onUnmounted(() => { document.removeEventListener('click', handleClickOutside) })

// ========== AGREGAR NUEVOS ==========
const mostrarNuevaSucursal = ref(false)
const nuevaSucursalId = ref('')
const nuevaSucursalPrecio = ref(0)

const agregarSucursal = () => {
    if (!nuevaSucursalId.value) { toast?.warning('Atención', 'Selecciona una sucursal'); return }
    if (cambiosSucursal.value[nuevaSucursalId.value]) {
        toast?.warning('Atención', 'Esa sucursal ya tiene precio configurado');
        return
    }
    const suc = props.sucursales.find(s => s.id === nuevaSucursalId.value)
    cambiosSucursal.value[nuevaSucursalId.value] = {
        anterior: 0,
        nuevo: Number(nuevaSucursalPrecio.value) || 0,
        esNuevo: true,
        sucursal_nombre: suc?.nombre || '',
        sucursal_numero: suc?.numero || null,
    }
    nuevaSucursalId.value = ''
    busquedaSucursal.value = ''
    nuevaSucursalPrecio.value = 0
    mostrarNuevaSucursal.value = false
}

const mostrarNuevaMayorista = ref(false)
const nuevaMayoristaSucursal = ref('')
const nuevaMayoristaComisionista = ref('')
const nuevaMayoristaPrecio = ref(0)

const agregarMayorista = () => {
    if (!nuevaMayoristaSucursal.value || !nuevaMayoristaComisionista.value) {
        toast?.warning('Atención', 'Selecciona sucursal y comisionista')
        return
    }
    const key = `${nuevaMayoristaSucursal.value}__${nuevaMayoristaComisionista.value}`
    if (cambiosMayorista.value[key]) {
        toast?.warning('Atención', 'Esa combinación ya existe')
        return
    }
    const suc = props.sucursales.find(s => s.id === nuevaMayoristaSucursal.value)
    const com = comisionistasResultados.value.find(c => c.id === nuevaMayoristaComisionista.value) || 
                props.comisionistas.find(c => c.id === nuevaMayoristaComisionista.value)
                
    cambiosMayorista.value[key] = {
        anterior: 0,
        nuevo: Number(nuevaMayoristaPrecio.value) || 0,
        esNuevo: true,
        IdSucursal: nuevaMayoristaSucursal.value,
        IdIdentificador: nuevaMayoristaComisionista.value,
        sucursal_nombre: suc?.nombre || '',
        comisionista_nombre: com?.nombre || '',
        comisionista_ci: com?.ci || '',
    }
    nuevaMayoristaSucursal.value = ''
    nuevaMayoristaComisionista.value = ''
    busquedaSucursal.value = ''
    busquedaComisionista.value = ''
    nuevaMayoristaPrecio.value = 0
    mostrarNuevaMayorista.value = false
}

const quitarSucursal = (idSucursal) => {
    if (cambiosSucursal.value[idSucursal]?.esNuevo) {
        delete cambiosSucursal.value[idSucursal]
    }
}
const quitarMayorista = (key) => {
    if (cambiosMayorista.value[key]?.esNuevo) {
        delete cambiosMayorista.value[key]
    }
}

// ========== CAMBIOS DETECTADOS ==========
const cambiosDetectados = computed(() => {
    const lista = []

    if (Number(nuevoPrecioBase.value) !== Number(props.precioBase)) {
        lista.push({
            tipo: 'BASE',
            sucursal: null,
            identificador: null,
            anterior: Number(props.precioBase),
            nuevo: Number(nuevoPrecioBase.value),
            accion: 'ACTUALIZAR',
        })
    }

    Object.entries(cambiosSucursal.value).forEach(([idSuc, data]) => {
        if (data.esNuevo || Number(data.nuevo) !== Number(data.anterior)) {
            lista.push({
                tipo: 'SUCURSAL',
                sucursal: Number(idSuc),
                identificador: null,
                anterior: Number(data.anterior),
                nuevo: Number(data.nuevo),
                accion: data.esNuevo ? 'CREAR' : 'ACTUALIZAR',
            })
        }
    })

    Object.entries(cambiosMayorista.value).forEach(([key, data]) => {
        if (data.esNuevo || Number(data.nuevo) !== Number(data.anterior)) {
            lista.push({
                tipo: 'MAYORISTA',
                sucursal: Number(data.IdSucursal),
                identificador: Number(data.IdIdentificador),
                anterior: Number(data.anterior),
                nuevo: Number(data.nuevo),
                accion: data.esNuevo ? 'CREAR' : 'ACTUALIZAR',
            })
        }
    })

    return lista
})

const totalCambios = computed(() => cambiosDetectados.value.length)

// ========== ENVIAR ==========
const enviar = async () => {
    if (totalCambios.value === 0) {
        toast?.warning('Atención', 'No hay cambios para enviar');
        return
    }
    if (!confirm(`¿Enviar ${totalCambios.value} cambio(s) a aprobación?`)) return

    enviando.value = true
    try {
        const { data } = await axios.post(
            `/gestion/inventario/precios/${props.producto.IdDetalleProducto}/solicitar`,
            {
                cambios: cambiosDetectados.value,
                motivo: motivo.value || null,
                observacion: observacion.value || null,
                fecha_vigencia: fechaVigencia.value,
            }
        )
        if (data.success) {
            toast?.success('✅ Enviado', 'Solicitud enviada a aprobación');
            setTimeout(() => router.get('/gestion/inventario/precios'), 800)
        } else {
            toast?.error('Error', data.message || 'No se pudo enviar')
        }
    } catch (err) {
        toast?.error('Error', err.response?.data?.message || 'Error de conexión')
    } finally {
        enviando.value = false
    }
}
</script>

<template>
    <div class="min-h-screen" :style="{ backgroundColor: `var(--color-primary-50)` }">
        <div class="py-3 px-3 sm:py-4 sm:px-4 lg:py-5 lg:px-6">
            <div class="max-w-5xl mx-auto">
                <!-- Header -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
                    <div class="flex items-center gap-2">
                        <Link href="/gestion/inventario/precios"
                              class="w-8 h-8 rounded-lg flex items-center justify-center hover:bg-gray-200 transition"
                              :style="{ backgroundColor: `var(--color-primary-100)` }">
                            <i class="fas fa-arrow-left text-sm" :style="{ color: `var(--color-primary-600)` }"></i>
                        </Link>
                        <div>
                            <h1 class="text-base sm:text-lg font-bold text-gray-800">{{ producto.Detalle }}</h1>
                            <p class="text-[10px] sm:text-xs text-gray-500 font-mono">{{ producto.Codigo }}</p>
                        </div>
                    </div>
                    <button @click="enviar" :disabled="enviando || totalCambios === 0"
                            class="px-4 py-2 text-white rounded-lg text-xs font-semibold flex items-center gap-1.5 transition disabled:opacity-50 w-full sm:w-auto justify-center"
                            :style="{ backgroundColor: `var(--color-primary-600)` }">
                        <i :class="enviando ? 'fas fa-spinner fa-spin' : 'fas fa-paper-plane'" class="text-[10px]"></i>
                        {{ enviando ? 'Enviando...' : `Enviar a aprobación (${totalCambios})` }}
                    </button>
                </div>

                <!-- 🔥 FECHA DE VIGENCIA (ARRIBA) -->
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-3 shadow-sm">
                    <div class="flex items-center gap-2 mb-2">
                        <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center text-blue-600">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-blue-900">Fecha de Vigencia</h2>
                            <p class="text-[10px] text-blue-700">¿A partir de cuándo deben aplicarse estos precios?</p>
                        </div>
                    </div>
                    <input type="date" v-model="fechaVigencia" required
                           class="w-full px-3 py-2 border border-blue-300 rounded text-sm focus:ring-1 focus:ring-blue-500 outline-none bg-white font-semibold text-blue-900">
                    <p class="text-[10px] text-blue-600 mt-2">
                        <i class="fas fa-info-circle mr-1"></i> Si la fecha es hoy, se aplicará en cuanto sea aprobado. Si es futura, se aplicará automáticamente ese día.
                    </p>
                </div>

                <!-- Solicitudes pendientes (aviso) -->
                <div v-if="solicitudesPendientes.length > 0" class="mb-3 bg-amber-50 border border-amber-200 rounded-lg p-3">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-clock text-amber-600 text-xs mt-0.5"></i>
                        <div class="flex-1">
                            <p class="text-xs font-semibold text-amber-800">
                                Hay {{ solicitudesPendientes.length }} solicitud(es) pendiente(s) para este producto
                            </p>
                            <p class="text-[10px] text-amber-700 mt-0.5">
                                Puedes enviar otra, se aplicarán en orden cronológico.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- SECCIÓN: PRECIO BASE -->
                <div class="bg-white rounded-lg shadow-sm p-4 mb-3">
                    <div class="flex items-center gap-2 mb-3">
                        <div class="w-7 h-7 rounded-lg flex items-center justify-center"
                             :style="{ backgroundColor: `var(--color-primary-100)` }">
                            <i class="fas fa-dollar-sign text-[11px]" :style="{ color: `var(--color-primary-600)` }"></i>
                        </div>
                        <h2 class="text-sm font-bold text-gray-800">Precio Base</h2>
                        <span class="text-[10px] text-gray-400">(aplica a cualquier sucursal)</span>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] text-gray-500 mb-1">Actual</label>
                            <div class="px-3 py-2 bg-gray-50 border rounded text-sm text-gray-700 font-mono">
                                Bs. {{ Number(precioBase).toFixed(2) }}
                            </div>
                        </div>
                        <div>
                            <label class="block text-[10px] text-gray-500 mb-1">Nuevo</label>
                            <input type="number" step="0.01" min="0" v-model.number="nuevoPrecioBase"
                                   class="w-full px-3 py-2 border rounded text-sm font-mono focus:ring-1 focus:outline-none"
                                   :style="{ borderColor: `var(--color-primary-300)` }">
                        </div>
                    </div>
                </div>

                <!-- SECCIÓN: PRECIOS POR SUCURSAL -->
                <div class="bg-white rounded-lg shadow-sm p-4 mb-3">
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-7 h-7 rounded-lg flex items-center justify-center"
                                 :style="{ backgroundColor: `var(--color-primary-100)` }">
                                <i class="fas fa-store text-[11px]" :style="{ color: `var(--color-primary-600)` }"></i>
                            </div>
                            <h2 class="text-sm font-bold text-gray-800">Precios por Sucursal</h2>
                        </div>
                        <button @click="mostrarNuevaSucursal = !mostrarNuevaSucursal"
                                class="px-2 py-1 bg-emerald-600 text-white rounded text-[10px] font-medium hover:bg-emerald-700">
                            <i class="fas fa-plus mr-1 text-[9px]"></i> Agregar
                        </button>
                    </div>

                    <!-- Form nueva sucursal -->
                    <div v-if="mostrarNuevaSucursal" class="bg-emerald-50 border border-emerald-200 rounded p-2 mb-3">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div class="relative" ref="sucursalInputRef">
                                <input 
                                    type="text" 
                                    v-model="busquedaSucursal"
                                    @focus="showSucursalDropdown = true"
                                    @input="showSucursalDropdown = true"
                                    placeholder="Buscar sucursal..."
                                    class="px-2 py-1.5 border rounded text-xs w-full focus:ring-1 focus:outline-none"
                                >
                                <button v-if="busquedaSucursal" @click="limpiarSeleccionSucursal" class="absolute right-2 top-1.5 text-gray-400">
                                    <i class="fas fa-times text-[10px]"></i>
                                </button>
                                <div v-if="showSucursalDropdown && busquedaSucursal && sucursalesFiltradas.length > 0" 
                                     ref="sucursalDropdownRef"
                                     class="absolute z-50 mt-1 w-full bg-white border rounded shadow-lg max-h-40 overflow-y-auto">
                                    <div v-for="s in sucursalesFiltradas" :key="s.id" @click="seleccionarSucursalNueva(s)" @mousedown.prevent
                                         class="px-3 py-1.5 hover:bg-gray-50 cursor-pointer text-xs border-b last:border-0 flex items-center gap-2">
                                        <i class="fas fa-store text-gray-400 text-[10px]"></i>
                                        <span class="truncate">{{ s.nombre }}</span>
                                    </div>
                                </div>
                            </div>
                            <input type="number" step="0.01" min="0" v-model.number="nuevaSucursalPrecio"
                                   placeholder="Precio" class="px-2 py-1.5 border rounded text-xs focus:ring-1 focus:outline-none">
                            <button @click="agregarSucursal"
                                    class="px-3 py-1.5 bg-emerald-600 text-white rounded text-xs hover:bg-emerald-700">
                                Agregar
                            </button>
                        </div>
                    </div>

                    <!-- Lista -->
                    <div v-if="Object.keys(cambiosSucursal).length === 0" class="text-center py-4 text-xs text-gray-400">
                        No hay precios por sucursal configurados.
                    </div>
                    <div v-else class="space-y-1">
                        <div v-for="(data, idSuc) in cambiosSucursal" :key="idSuc"
                             class="flex items-center gap-2 px-2 py-1.5 border rounded hover:bg-gray-50">
                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-medium text-gray-700 truncate">{{ data.sucursal_nombre }}</p>
                                <p v-if="data.esNuevo" class="text-[9px] text-emerald-600 font-semibold">NUEVO</p>
                            </div>
                            <div class="text-[10px] text-gray-500 w-16 sm:w-20 text-right font-mono">
                                {{ Number(data.anterior).toFixed(2) }}
                            </div>
                            <i class="fas fa-arrow-right text-[9px] text-gray-300"></i>
                            <input type="number" step="0.01" min="0" v-model.number="data.nuevo"
                                   class="w-20 sm:w-24 px-2 py-1 border rounded text-xs font-mono text-right focus:ring-1 focus:outline-none">
                            <button v-if="data.esNuevo" @click="quitarSucursal(idSuc)"
                                    class="text-red-500 hover:text-red-700 p-1">
                                <i class="fas fa-times text-[10px]"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- SECCIÓN: PRECIOS MAYORISTA / COMISIONISTA -->
                <div class="bg-white rounded-lg shadow-sm p-4 mb-3">
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-7 h-7 rounded-lg flex items-center justify-center"
                                 :style="{ backgroundColor: `var(--color-primary-100)` }">
                                <i class="fas fa-user-tie text-[11px]" :style="{ color: `var(--color-primary-600)` }"></i>
                            </div>
                            <h2 class="text-sm font-bold text-gray-800">Precios Mayorista / Comisionista</h2>
                        </div>
                        <button @click="mostrarNuevaMayorista = !mostrarNuevaMayorista"
                                class="px-2 py-1 bg-emerald-600 text-white rounded text-[10px] font-medium hover:bg-emerald-700">
                            <i class="fas fa-plus mr-1 text-[9px]"></i> Agregar
                        </button>
                    </div>

                    <!-- Form nuevo mayorista -->
                    <div v-if="mostrarNuevaMayorista" class="bg-emerald-50 border border-emerald-200 rounded p-2 mb-3">
                        <div class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                            <div class="relative">
                                <input 
                                    type="text" 
                                    v-model="busquedaSucursal"
                                    @focus="showSucursalDropdown = true"
                                    @input="showSucursalDropdown = true"
                                    placeholder="Buscar sucursal..."
                                    class="px-2 py-1.5 border border-gray-300 rounded text-xs w-full focus:ring-1 focus:ring-primary-500 outline-none"
                                >
                                <button v-if="busquedaSucursal" @click="limpiarSeleccionSucursal" class="absolute right-2 top-1.5 text-gray-400">
                                    <i class="fas fa-times text-[10px]"></i>
                                </button>
                                <div v-if="showSucursalDropdown && busquedaSucursal && sucursalesFiltradas.length > 0" 
                                    class="absolute z-50 mt-1 w-full bg-white border rounded shadow-lg max-h-40 overflow-y-auto">
                                    <div v-for="s in sucursalesFiltradas" :key="s.id" @click="seleccionarSucursalMayorista(s)" @mousedown.prevent
                                        class="px-3 py-1.5 hover:bg-gray-50 cursor-pointer text-xs border-b last:border-0">
                                        {{ s.nombre }}
                                    </div>
                                </div>
                            </div>

                            <div class="relative" ref="comisionistaInputRef">
                                <input 
                                    type="text" 
                                    v-model="busquedaComisionista"
                                    @focus="abrirBusquedaComisionista"
                                    @input="showComisionistaDropdown = true"
                                    placeholder="Buscar comisionista..."
                                    class="px-2 py-1.5 border border-gray-300 rounded text-xs w-full focus:ring-1 focus:ring-primary-500 outline-none"
                                >
                                <button v-if="busquedaComisionista" @click="limpiarSeleccionComisionista" class="absolute right-2 top-1.5 text-gray-400">
                                    <i class="fas fa-times text-[10px]"></i>
                                </button>

                                <div v-if="showComisionistaDropdown" 
                                    ref="comisionistaDropdownRef"
                                    class="absolute z-50 mt-1 w-full bg-white border rounded shadow-lg max-h-40 overflow-y-auto">
                                    
                                    <div v-if="buscandoComisionista" class="px-3 py-2 text-center text-gray-400 text-xs">
                                        <i class="fas fa-spinner fa-spin mr-1"></i> Buscando...
                                    </div>
                                    
                                    <div v-else-if="comisionistasResultados.length === 0" class="px-3 py-2 text-center text-gray-400 text-xs">
                                        No se encontraron resultados
                                    </div>

                                    <div v-else v-for="c in comisionistasResultados" :key="c.id" @click="seleccionarComisionista(c)" @mousedown.prevent
                                        class="px-3 py-1.5 hover:bg-gray-50 cursor-pointer text-xs border-b last:border-0 flex flex-col">
                                        <span class="font-bold">{{ c.nombre }}</span>
                                        <span class="text-[10px] text-gray-500">{{ c.ci }}</span>
                                    </div>
                                </div>
                            </div>

                            <input type="number" step="0.01" min="0" v-model.number="nuevaMayoristaPrecio"
                                placeholder="Precio" class="px-2 py-1.5 border border-gray-300 rounded text-xs w-full focus:ring-1 focus:ring-primary-500 outline-none">
                            
                            <button @click="agregarMayorista"
                                    class="px-3 py-1.5 bg-emerald-600 text-white rounded text-xs hover:bg-emerald-700 transition font-medium">
                                Agregar
                            </button>
                        </div>
                    </div>

                    <!-- Lista de precios mayoristas -->
                    <div v-if="Object.keys(cambiosMayorista).length === 0" class="text-center py-4 text-xs text-gray-400">
                        No hay precios mayoristas configurados.
                    </div>
                    <div v-else class="space-y-1">
                        <div v-for="(data, key) in cambiosMayorista" :key="key"
                             class="flex items-center gap-2 px-2 py-1.5 border rounded hover:bg-gray-50">
                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-medium text-gray-700 truncate">{{ data.sucursal_nombre }}</p>
                                <p class="text-[10px] text-gray-500 truncate">{{ data.comisionista_nombre }} ({{ data.comisionista_ci }})</p>
                                <p v-if="data.esNuevo" class="text-[9px] text-emerald-600 font-semibold">NUEVO</p>
                            </div>
                            <div class="text-[10px] text-gray-500 w-16 sm:w-20 text-right font-mono">
                                {{ Number(data.anterior).toFixed(2) }}
                            </div>
                            <i class="fas fa-arrow-right text-[9px] text-gray-300"></i>
                            <input type="number" step="0.01" min="0" v-model.number="data.nuevo"
                                   class="w-20 sm:w-24 px-2 py-1 border rounded text-xs font-mono text-right focus:ring-1 focus:outline-none">
                            <button v-if="data.esNuevo" @click="quitarMayorista(key)"
                                    class="text-red-500 hover:text-red-700 p-1">
                                <i class="fas fa-times text-[10px]"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- MOTIVO / OBSERVACIÓN -->
                <div class="bg-white rounded-lg shadow-sm p-4 mb-3">
                    <label class="block text-[10px] font-medium text-gray-600 mb-1">Motivo (opcional)</label>
                    <textarea v-model="motivo" rows="2" maxlength="500"
                              placeholder="Ej. Ajuste por inflación, promoción, etc."
                              class="w-full px-3 py-2 border rounded text-xs mb-2 focus:ring-1 focus:outline-none"
                              :style="{ borderColor: `var(--color-primary-300)` }"></textarea>
                    <label class="block text-[10px] font-medium text-gray-600 mb-1">Observación (opcional)</label>
                    <textarea v-model="observacion" rows="2" maxlength="500"
                              placeholder="Comentarios adicionales"
                              class="w-full px-3 py-2 border rounded text-xs focus:ring-1 focus:outline-none"
                              :style="{ borderColor: `var(--color-primary-300)` }"></textarea>
                </div>

                <!-- RESUMEN -->
                <div v-if="totalCambios > 0" class="bg-blue-50 border border-blue-200 rounded-lg p-3 mb-3">
                    <p class="text-xs font-semibold text-blue-800 mb-1">
                        <i class="fas fa-info-circle mr-1"></i> Resumen: {{ totalCambios }} cambio(s) a enviar
                    </p>
                    <ul class="text-[10px] text-blue-700 space-y-0.5">
                        <li v-for="(c, i) in cambiosDetectados" :key="i">
                            <strong>{{ c.tipo }}</strong>
                            <span v-if="c.tipo === 'SUCURSAL'"> ({{ sucursales.find(s => s.id === c.sucursal)?.nombre }})</span>
                            <span v-if="c.tipo === 'MAYORISTA'"> ({{ sucursales.find(s => s.id === c.sucursal)?.nombre }} · {{ comisionistas.find(x => x.id === c.identificador)?.nombre }})</span>
                            : {{ c.anterior.toFixed(2) }} → {{ c.nuevo.toFixed(2) }}
                            <span v-if="c.accion === 'CREAR'" class="text-emerald-700 font-bold">(NUEVO)</span>
                        </li>
                    </ul>
                </div>

                <!-- Botón inferior -->
                <div class="flex justify-end gap-2">
                    <Link href="/gestion/inventario/precios"
                          class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-xs hover:bg-gray-300">
                        Cancelar
                    </Link>
                    <button @click="enviar" :disabled="enviando || totalCambios === 0"
                            class="px-4 py-2 text-white rounded-lg text-xs font-semibold flex items-center gap-1.5 transition disabled:opacity-50"
                            :style="{ backgroundColor: `var(--color-primary-600)` }">
                        <i :class="enviando ? 'fas fa-spinner fa-spin' : 'fas fa-paper-plane'" class="text-[10px]"></i>
                        {{ enviando ? 'Enviando...' : 'Enviar a aprobación' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>