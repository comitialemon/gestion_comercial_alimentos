<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, watch } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import ModalReportePrecios from './Components/ModalReportePrecios.vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
    productos: { type: Object, required: true },
    filtros: { type: Object, default: () => ({}) },
})

const search = ref(props.filtros?.search || '')
const modalReporteVisible = ref(false)
const actualizando = ref(false)

const refrescar = () => {
    actualizando.value = true
    router.reload({
        only: ['productos'],
        preserveScroll: true,
        preserveState: true,
        onFinish: () => { actualizando.value = false }
    })
}

let timeout
watch(search, () => {
    clearTimeout(timeout)
    timeout = setTimeout(() => {
        router.get('/gestion/inventario/precios', { search: search.value || undefined }, {
            preserveState: true,
            replace: true,
        })
    }, 400)
})

const irAEditar = (id) => router.get(`/gestion/inventario/precios/${id}/editar`)
const irAHistorial = (id) => router.get(`/gestion/inventario/precios/${id}/historial`)
</script>

<template>
    <div class="min-h-screen" :style="{ backgroundColor: `var(--color-primary-50)` }">
        <div class="py-3 px-3 sm:py-4 sm:px-4 lg:py-5 lg:px-6">
            <div class="max-w-6xl mx-auto">
                <!-- Header -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 mb-4">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg flex items-center justify-center"
                             :style="{ backgroundColor: `var(--color-primary-100)` }">
                            <i class="fas fa-tags text-sm" :style="{ color: `var(--color-primary-600)` }"></i>
                        </div>
                        <div>
                            <h1 class="text-base sm:text-lg font-bold text-gray-800">Cambio de Precios</h1>
                            <p class="text-[10px] sm:text-xs text-gray-500">Selecciona un producto para proponer cambios</p>
                        </div>
                    </div>
                    
                    <!-- 🔥 BOTONES DE CABECERA -->
                    <div class="flex flex-wrap gap-2 w-full sm:w-auto">
                        
                        <!-- Botón Actualizar -->
                        <button @click="refrescar" :disabled="actualizando"
                                class="px-3 py-1.5 bg-white border border-gray-300 text-gray-700 rounded-lg text-xs flex items-center gap-1.5 hover:bg-gray-50 transition flex-1 sm:flex-initial justify-center disabled:opacity-50">
                            <i :class="actualizando ? 'fas fa-spinner fa-spin' : 'fas fa-sync-alt'"></i>
                            <span>Actualizar</span>
                        </button>

                        <button @click="modalReporteVisible = true"
                                class="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs flex items-center gap-1.5 hover:bg-blue-700 transition flex-1 sm:flex-initial justify-center">
                            <i class="fas fa-file-invoice text-[10px]"></i>
                            <span>Reporte PDF</span>
                        </button>

                        <!-- 🔥 MIS SOLICITUDES (Reemplaza al de pendientes) -->
                        <Link href="/gestion/inventario/precios/mis-solicitudes"
                              class="px-3 py-1.5 bg-white border rounded-lg text-xs flex items-center gap-1.5 hover:bg-gray-50 transition flex-1 sm:flex-initial justify-center"
                              :style="{ borderColor: `var(--color-primary-300)` }">
                            <i class="fas fa-list-alt text-[10px]" :style="{ color: `var(--color-primary-600)` }"></i>
                            <span>Solicitudes</span>
                        </Link>
                    </div>
                </div>

                <!-- Buscador -->
                <div class="bg-white rounded-lg shadow-sm p-3 mb-3">
                    <div class="relative">
                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                        <input
                            type="text"
                            v-model="search"
                            placeholder="Buscar por código o nombre..."
                            class="w-full border rounded-md pl-9 pr-3 py-1.5 text-xs focus:ring-1 focus:outline-none"
                            :style="{ borderColor: `var(--color-primary-300)` }"
                        >
                    </div>
                </div>

                <!-- Tabla -->
                <div class="bg-white rounded-lg shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-xs">
                            <thead :style="{ backgroundColor: `var(--color-primary-50)` }">
                                <tr>
                                    <th class="px-3 py-2 text-left font-semibold" :style="{ color: `var(--color-primary-700)` }">Código</th>
                                    <th class="px-3 py-2 text-left font-semibold" :style="{ color: `var(--color-primary-700)` }">Producto</th>
                                    <th class="px-3 py-2 text-right font-semibold" :style="{ color: `var(--color-primary-700)` }">Precio Base</th>
                                    <th class="px-3 py-2 text-center font-semibold" :style="{ color: `var(--color-primary-700)` }">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="p in productos.data" :key="p.IdDetalleProducto" class="hover:bg-gray-50">
                                    <td class="px-3 py-2 font-mono text-gray-500">{{ p.Codigo || '-' }}</td>
                                    
                                    <!-- NOMBRE CON PUNTITO DE TRÁMITE -->
                                    <td class="px-3 py-2 font-medium text-gray-800">
                                        <div class="flex items-center gap-1.5">
                                            {{ p.Detalle }}
                                            <span v-if="p.tiene_tramite" 
                                                  class="inline-block w-2.5 h-2.5 bg-amber-400 rounded-full cursor-help" 
                                                  title="Este producto tiene un cambio de precio pendiente o programado en curso.">
                                            </span>
                                        </div>
                                    </td>
                                    
                                    <td class="px-3 py-2 text-right text-gray-700">
                                        Bs. {{ Number(p.PrecioVenta).toFixed(2) }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <div class="flex gap-1.5 justify-center">
                                            <button @click="irAEditar(p.IdDetalleProducto)"
                                                    class="px-2 py-1 rounded text-white text-[10px] font-medium transition flex items-center gap-1"
                                                    :style="{ backgroundColor: `var(--color-primary-600)` }">
                                                <i class="fas fa-edit text-[9px]"></i> Cambiar
                                            </button>
                                            <button @click="irAHistorial(p.IdDetalleProducto)"
                                                    class="px-2 py-1 rounded bg-gray-100 text-gray-700 text-[10px] font-medium hover:bg-gray-200 transition flex items-center gap-1">
                                                <i class="fas fa-history text-[9px]"></i> Historial
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="productos.data.length === 0">
                                    <td colspan="4" class="px-4 py-8 text-center text-gray-400 text-xs">
                                        <i class="fas fa-box-open text-xl mb-2 block text-gray-300"></i>
                                        No hay productos.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Paginación -->
                    <div v-if="productos.links && productos.links.length > 1" class="px-3 py-2 border-t">
                        <div class="flex flex-wrap justify-between items-center gap-2">
                            <div class="text-[10px] text-gray-500">
                                Mostrando {{ productos.from || 0 }} a {{ productos.to || 0 }} de {{ productos.total || 0 }}
                            </div>
                            <div class="flex gap-1 flex-wrap">
                                <Link v-for="link in productos.links" :key="link.label"
                                      :href="link.url || '#'"
                                      class="px-2 py-1 rounded border text-[10px]"
                                      :class="{
                                          'text-white border-transparent': link.active,
                                          'bg-white text-gray-700 hover:bg-gray-50': !link.active && link.url,
                                          'opacity-50 cursor-not-allowed': !link.url
                                      }"
                                      :style="link.active ? { backgroundColor: `var(--color-primary-600)` } : {}"
                                      v-html="link.label" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL REPORTE PDF -->
        <ModalReportePrecios v-model:visible="modalReporteVisible" />
    </div>
</template>