<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, onMounted, watch, computed, inject } from 'vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    grupos:      { type: Array, default: () => [] },
    grupoFiltro: { type: [String, Number], default: null },
    diasSemana:  { type: Object, default: () => ({
        1: 'Lunes', 2: 'Martes', 3: 'Miércoles', 4: 'Jueves',
        5: 'Viernes', 6: 'Sábado', 7: 'Domingo',
    })},
})

const toast = inject('toast')

const loading          = ref(false)
const guardando        = ref(false)
const operadores       = ref([])
const buscar           = ref('')
const grupoSeleccionado = ref(props.grupoFiltro || '')

let timerBuscar = null

// ==================== CARGAR OPERADORES ====================
const cargarClientes = async () => {
    loading.value = true
    try {
        const { data } = await axios.get('/operacion/pedidos/clientes-mayoristas/envios-gratis/clientes', {
            params: {
                q: buscar.value.trim() || undefined,
                grupo: grupoSeleccionado.value || undefined,
            },
        })
        if (data.success) {
            operadores.value = (data.data || []).map(op => ({
                ...op,
                expandido: false,
                Sucursales: op.Sucursales.map(s => ({
                    ...s,
                    DiasGratis: Array.isArray(s.DiasGratis) ? s.DiasGratis.map(Number) : [],
                    PrecioCobro: s.PrecioCobro !== undefined && s.PrecioCobro !== null ? Number(s.PrecioCobro) : 0,
                }))
            }))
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

// ==================== TOGGLE DÍA ====================
const toggleDia = (sucursal, dia) => {
    const idx = sucursal.DiasGratis.indexOf(dia)
    if (idx >= 0) {
        sucursal.DiasGratis.splice(idx, 1)
    } else {
        sucursal.DiasGratis.push(dia)
        sucursal.DiasGratis.sort((a, b) => a - b)
    }
}

// ==================== GUARDAR ====================
const guardar = async () => {
    if (guardando.value) return
    guardando.value = true

    try {
        const payloadSucursales = []
        operadores.value.forEach(op => {
            op.Sucursales.forEach(s => {
                payloadSucursales.push({
                    IdIdentificador: op.IdIdentificador,
                    IdSucursalEntrega: s.IdSucursalEntrega,
                    DiasGratis: s.DiasGratis,
                    PrecioCobro: (s.PrecioCobro === null || s.PrecioCobro === '' || isNaN(s.PrecioCobro)) ? 0 : Number(s.PrecioCobro),
                })
            })
        })

        const { data } = await axios.post('/operacion/pedidos/clientes-mayoristas/envios-gratis/guardar', { sucursales: payloadSucursales })
        if (data.success) {
            toast?.success('Éxito', data.message || 'Días gratis guardados')
        } else {
            toast?.error('Error', data.message || 'No se pudo guardar')
        }
    } catch (e) {
        console.error(e)
        toast?.error('Error', e.response?.data?.message || 'No se pudo guardar')
    } finally {
        guardando.value = false
    }
}

// ==================== DEBOUNCE BÚSQUEDA ====================
watch(buscar, () => {
    clearTimeout(timerBuscar)
    timerBuscar = setTimeout(() => cargarClientes(), 300)
})

watch(grupoSeleccionado, () => cargarClientes())

const totalConDias = computed(() => operadores.value.filter(op => op.Sucursales.some(s => s.DiasGratis.length > 0)).length)
const totalConCobro = computed(() => operadores.value.filter(op => op.Sucursales.some(s => Number(s.PrecioCobro) > 0)).length)

onMounted(() => {
    cargarClientes()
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
                            <i class="fas fa-calendar-check text-primary-600 text-base"></i>
                        </div>
                        <div>
                            <h1 class="text-base lg:text-lg font-bold text-gray-800">Envíos Gratis por Sucursal</h1>
                            <p class="text-xs text-gray-500">Configura qué días de la semana el envío es gratis y el monto de cobro por sucursal</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button @click="cargarClientes" :disabled="loading"
                            class="bg-white hover:bg-gray-50 border border-gray-200 text-gray-700 px-3 py-1.5 rounded-md text-xs font-medium flex items-center gap-1.5 transition shadow-sm disabled:opacity-60">
                            <i class="fas fa-sync-alt text-[10px]" :class="{ 'fa-spin': loading }"></i>
                            {{ loading ? 'Cargando...' : 'Actualizar' }}
                        </button>
                        <button @click="guardar" :disabled="guardando || operadores.length === 0"
                            class="bg-primary-600 hover:bg-primary-700 text-white px-3 py-1.5 rounded-md text-xs font-medium flex items-center gap-1.5 transition shadow-sm disabled:opacity-60 disabled:cursor-not-allowed">
                            <i :class="guardando ? 'fas fa-spinner fa-spin' : 'fas fa-save'" class="text-[10px]"></i>
                            {{ guardando ? 'Guardando...' : 'Guardar cambios' }}
                        </button>
                    </div>
                </div>

                <!-- INFO -->
                <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 mb-4 flex items-start gap-2">
                    <i class="fas fa-info-circle text-blue-500 text-sm flex-shrink-0 mt-0.5"></i>
                    <div class="text-xs text-blue-700">
                        <p class="font-medium mb-0.5">¿Cómo funciona?</p>
                        <p>Marca los días en que el envío es <strong>GRATIS</strong> para cada sucursal del cliente. En los días <strong>no marcados</strong> se cobrará el monto de envío configurado. Si el monto es <strong>0</strong>, el envío será gratis siempre.</p>
                    </div>
                </div>

                <!-- FILTROS -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-3 p-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative flex-1 min-w-[180px]">
                            <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[11px]"></i>
                            <input v-model="buscar" type="text" placeholder="Buscar cliente por nombre o CI/NIT..."
                                class="w-full border border-gray-300 rounded-md pl-7 pr-2.5 py-1.5 text-sm sm:text-xs outline-none focus:border-primary-500" />
                        </div>
                        <div class="flex items-center gap-1.5">
                            <label class="text-[10px] text-gray-500 font-medium whitespace-nowrap">
                                <i class="fas fa-layer-group text-primary-500 mr-0.5"></i> Grupo:
                            </label>
                            <select v-model="grupoSeleccionado"
                                class="border border-gray-300 rounded-md px-2 py-1.5 text-sm sm:text-xs outline-none focus:border-primary-500">
                                <option value="">Todos</option>
                                <option v-for="g in grupos" :key="g.IdGrupoCliente" :value="g.IdGrupoCliente">
                                    {{ g.Nombre }}
                                </option>
                            </select>
                        </div>
                        <span class="text-[11px] text-gray-500 px-2">
                            <b>{{ operadores.length }}</b> operador(es) ·
                            <span class="text-emerald-600 font-bold">{{ totalConDias }}</span> con días ·
                            <span class="text-amber-600 font-bold">{{ totalConCobro }}</span> con cobro
                        </span>
                    </div>
                </div>

                <!-- LISTADO ACORDEÓN -->
                <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                    <div class="relative overflow-x-auto" style="max-height: 75vh; overflow-y: auto;">
                        
                        <div v-if="loading" class="flex justify-center py-12">
                            <i class="fas fa-spinner fa-spin text-primary-500 text-2xl"></i>
                        </div>

                        <div v-else-if="operadores.length === 0" class="text-center py-12 text-gray-400">
                            <i class="fas fa-users-slash text-3xl mb-2 block"></i>
                            <p class="text-sm font-semibold">No hay clientes</p>
                            <p class="text-xs mt-1">Ajusta los filtros o asigna clientes a un grupo primero.</p>
                        </div>

                        <div v-else class="p-3 space-y-3">
                            <div v-for="op in operadores" :key="op.IdIdentificador" class="border border-gray-200 rounded-lg overflow-hidden">
                                
                                <!-- Cabecera Operador -->
                                <div @click="op.expandido = !op.expandido" class="bg-gray-50 px-4 py-3 flex items-center justify-between cursor-pointer hover:bg-gray-100 transition">
                                    <div class="flex items-center gap-2">
                                        <i class="fas fa-chevron-right text-gray-400 text-[10px] transition-transform" :class="{ 'rotate-90': op.expandido }"></i>
                                        <div>
                                            <div class="text-xs font-bold text-gray-800">{{ op.Nombre }}</div>
                                            <div class="text-[10px] text-gray-500">CI/NIT: {{ op.CI_NIT || '-' }} · {{ op.Sucursales.length }} sucursal(es)</div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Tabla de Sucursales -->
                                <div v-if="op.expandido" class="border-t border-gray-200">
                                    <table class="min-w-full divide-y divide-gray-200">
                                        <thead class="bg-white">
                                            <tr>
                                                <th class="px-3 py-2 text-left text-[10px] font-bold text-gray-500 uppercase min-w-[150px]">Sucursal</th>
                                                <th v-for="(nombre, num) in diasSemana" :key="num" class="px-2 py-2 text-center text-[10px] font-bold text-gray-500 uppercase w-16">
                                                    {{ nombre.slice(0, 3) }}
                                                </th>
                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-gray-500 uppercase w-20">Total</th>
                                                <th class="px-2 py-2 text-center text-[10px] font-bold text-amber-600 uppercase w-28">Monto envío</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-white divide-y divide-gray-100">
                                            <tr v-for="s in op.Sucursales" :key="s.IdSucursalEntrega" class="hover:bg-gray-50">
                                                <td class="px-3 py-2.5">
                                                    <div class="text-xs font-bold text-gray-800">{{ s.Nombre }}</div>
                                                    <div class="text-[10px] text-gray-400">{{ s.Direccion }}</div>
                                                </td>
                                                <td v-for="(nombre, num) in diasSemana" :key="num" class="px-2 py-2.5 text-center">
                                                    <label class="inline-flex items-center cursor-pointer">
                                                        <input type="checkbox" :checked="s.DiasGratis.includes(Number(num))" @change="toggleDia(s, Number(num))"
                                                            class="w-4 h-4 text-primary-600 bg-gray-100 border-gray-300 rounded focus:ring-primary-500 focus:ring-2 cursor-pointer" />
                                                    </label>
                                                </td>
                                                <td class="px-2 py-2.5 text-center">
                                                    <span v-if="s.DiasGratis.length > 0" class="text-[10px] bg-emerald-100 text-emerald-700 px-2 py-1 rounded-full font-bold">{{ s.DiasGratis.length }} día(s)</span>
                                                    <span v-else class="text-[10px] bg-gray-100 text-gray-500 px-2 py-1 rounded-full">Sin gratis</span>
                                                </td>
                                                <td class="px-2 py-2.5 text-center">
                                                    <div class="relative inline-block w-24">
                                                        <span class="absolute left-2 top-1/2 -translate-y-1/2 text-[10px] text-gray-400 font-medium">Bs.</span>
                                                        <input v-model.number="s.PrecioCobro" type="number" step="0.01" min="0" placeholder="0.00"
                                                            class="w-full border border-gray-300 rounded-md pl-7 pr-2 py-1 text-xs text-right outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-200"
                                                            :class="Number(s.PrecioCobro) > 0 ? 'bg-amber-50 border-amber-300 font-semibold text-amber-800' : 'bg-white text-gray-600'" />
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

                <!-- BOTÓN FLOTANTE MOBILE -->
                <div class="sm:hidden fixed bottom-4 right-4 z-40">
                    <button @click="guardar" :disabled="guardando || operadores.length === 0"
                        class="bg-primary-600 hover:bg-primary-700 text-white w-14 h-14 rounded-full shadow-lg flex items-center justify-center disabled:opacity-60">
                        <i :class="guardando ? 'fas fa-spinner fa-spin' : 'fas fa-save'" class="text-lg"></i>
                    </button>
                </div>

            </div>
        </div>
    </div>
</template>

<style scoped>
@media (max-width: 640px) { input, select, textarea { font-size: 16px !important; } }
@media (min-width: 1024px) { input, select, button { font-size: 13px !important; } }
.overflow-x-auto { -webkit-overflow-scrolling: touch; scrollbar-width: thin; }
.overflow-x-auto::-webkit-scrollbar { height: 6px; }
.overflow-x-auto::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
.overflow-x-auto::-webkit-scrollbar-track { background: #f1f5f9; }
.overflow-y-auto::-webkit-scrollbar { width: 6px; }
.overflow-y-auto::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 4px; }
.overflow-y-auto::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 4px; }
.overflow-y-auto::-webkit-scrollbar-thumb:hover { background: #9ca3af; }
input[type="checkbox"] { width: 18px; height: 18px; }
input[type="number"]::-webkit-inner-spin-button, input[type="number"]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
input[type="number"] { -moz-appearance: textfield; appearance: textfield; }
</style>