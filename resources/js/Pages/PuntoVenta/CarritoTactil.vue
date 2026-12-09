<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { router } from '@inertiajs/vue3'
import { ref, inject, onMounted, computed } from 'vue'
import axios from 'axios'
import ConfirmModal from './Components/ConfirmModal.vue'

defineOptions({ layout: AppLayout })

const toast = inject('toast')

const props = defineProps({
    modoMesa: { type: Boolean, default: false },
    ventaId: { type: [Number, String], default: null },
    mesaId: { type: [Number, String], default: null }
})

const carrito = ref([])
const total = ref(0)
const loading = ref(false)
const enviandoComanda = ref(false)

const modalEliminar = ref(false)
const modalCancelarVenta = ref(false)
const itemAEliminar = ref(null)

// 🔥 Cuenta cuántos ítems están sin enviar
const itemsSinEnviar = computed(() =>
    carrito.value.filter(i => i.estado_cocina === 'sin_enviar').reduce((s, i) => s + i.cantidad, 0)
)

const hayItemsEnCocina = computed(() =>
    carrito.value.some(i => i.estado_cocina === 'en_cocina' || i.estado_cocina === 'listo')
)

const cargarCarrito = async () => {
    loading.value = true
    try {
        const response = await axios.get('/api/venta-tactil/carrito')
        if (response.data.success) {
            carrito.value = response.data.items.map(item => ({
                id: item.id,
                id_producto: item.id_producto,
                nombre: item.nombre,
                precio: parseFloat(item.precio),
                cantidad: parseInt(item.unidades),
                subtotal: parseFloat(item.subtotal),
                // 🔥 NUEVO
                estado_cocina: item.estado_cocina || 'sin_enviar',
                numero_comanda: item.numero_comanda || null,
            }))
            total.value = parseFloat(response.data.total)
        }
    } catch (error) {
        console.error('Error cargando carrito:', error)
        toast?.error('Error', 'No se pudo cargar el carrito')
    } finally {
        loading.value = false
    }
}

const actualizarCantidad = async (item, delta) => {
    const nuevaCantidad = item.cantidad + delta
    
    if (nuevaCantidad < 1) {
        itemAEliminar.value = item
        modalEliminar.value = true
        return
    }
    
    const cantidadAnterior = item.cantidad
    const subtotalAnterior = item.subtotal
    
    item.cantidad = nuevaCantidad
    item.subtotal = item.precio * nuevaCantidad
    
    try {
        const response = await axios.put(`/api/venta-tactil/carrito/${item.id}`, { 
            unidades: nuevaCantidad
        })
        
        if (response.data.success) {
            await cargarCarrito()
            toast?.success('Cantidad actualizada', `${item.nombre} x ${nuevaCantidad}`)
        } else {
            item.cantidad = cantidadAnterior
            item.subtotal = subtotalAnterior
            toast?.error('Error', response.data.message || 'Error al actualizar')
        }
    } catch (error) {
        item.cantidad = cantidadAnterior
        item.subtotal = subtotalAnterior
        toast?.error('Error', error.response?.data?.message || error.message)
    }
}

const eliminarProducto = (item) => {
    itemAEliminar.value = item
    modalEliminar.value = true
}

const confirmarEliminar = async () => {
    if (!itemAEliminar.value) return
    
    try {
        const response = await axios.delete(`/api/venta-tactil/carrito/${itemAEliminar.value.id}`)
        if (response.data.success) {
            await cargarCarrito()
            toast?.success('Producto eliminado', itemAEliminar.value.nombre)
        } else {
            toast?.error('Error', response.data.message || 'Error al eliminar')
        }
    } catch (error) {
        toast?.error('Error', 'No se pudo eliminar el producto')
    } finally {
        itemAEliminar.value = null
        modalEliminar.value = false
    }
}

const confirmarCancelarVenta = async () => {
    try {
        const response = await axios.delete('/api/venta-tactil/cancelar')
        if (response.data.success) {
            toast?.success('Venta cancelada', 'Puedes iniciar una nueva venta')
            carrito.value = []
            total.value = 0
            setTimeout(() => {
                router.get(props.modoMesa ? '/mesas' : '/venta-tactil/nueva')
            }, 500)
        } else {
            toast?.error('Error', response.data.message || 'Error al cancelar')
        }
    } catch (error) {
        toast?.error('Error', 'No se pudo cancelar la venta')
    } finally {
        modalCancelarVenta.value = false
    }
}

// 🔥 Enviar comanda desde el carrito (sin volver al menú)
const enviarComandaDesdeCarrito = async () => {
    if (enviandoComanda.value || !props.ventaId) return
    enviandoComanda.value = true
    try {
        const response = await axios.post('/comandas/enviar', { venta_id: props.ventaId })
        if (response.data.success) {
            toast?.success('Comanda enviada', `${response.data.items_enviados} producto(s) a cocina`)
            await cargarCarrito()
        } else {
            toast?.warning('Aviso', response.data.message)
        }
    } catch (error) {
        toast?.error('Error', error.response?.data?.message || 'No se pudo enviar')
    } finally {
        enviandoComanda.value = false
    }
}

const seguirAgregando = () => router.get('/venta-tactil')
const irAPagar = () => router.get('/venta-tactil/pago')
const verCocina = () => router.get('/cocina')

// 🔥 Config del badge según estado
const badgeEstado = (estado) => {
    switch (estado) {
        case 'sin_enviar': return { texto: 'Sin enviar', icon: '🟡', clase: 'bg-yellow-100 text-yellow-700 border-yellow-300' }
        case 'en_cocina': return { texto: 'En cocina', icon: '🔥', clase: 'bg-orange-100 text-orange-700 border-orange-300' }
        case 'listo': return { texto: 'Listo', icon: '✅', clase: 'bg-green-100 text-green-700 border-green-300' }
        case 'entregado': return { texto: 'Entregado', icon: '🍽️', clase: 'bg-gray-100 text-gray-600 border-gray-300' }
        default: return { texto: 'Sin enviar', icon: '🟡', clase: 'bg-yellow-100 text-yellow-700 border-yellow-300' }
    }
}

onMounted(() => cargarCarrito())
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <div class="max-w-4xl mx-auto p-3 sm:p-4">
            
            <!-- Header -->
            <div class="bg-white rounded-lg shadow-sm p-2.5 mb-3 flex items-center justify-between">
                <button @click="seguirAgregando" class="px-3 py-1.5 bg-gray-100 rounded-md text-gray-600 text-xs hover:bg-gray-200 flex items-center gap-1">
                    <i class="fas fa-arrow-left text-[10px]"></i> Seguir agregando
                </button>
                <h1 class="text-base font-bold text-gray-800">
                    {{ modoMesa ? `Pedido Mesa ${mesaId}` : 'Mi Pedido' }}
                </h1>
                <button @click="modalCancelarVenta = true" class="px-3 py-1.5 bg-red-50 text-red-600 rounded-md text-xs hover:bg-red-100 flex items-center gap-1">
                    <i class="fas fa-trash-alt text-[10px]"></i> Cancelar
                </button>
            </div>

            <!-- 🔥 AVISO: modo mesa con resumen de estados -->
            <div v-if="modoMesa && carrito.length > 0" class="bg-white rounded-lg shadow-sm p-3 mb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3 text-xs">
                        <span v-if="itemsSinEnviar > 0" class="flex items-center gap-1 text-yellow-700">
                            🟡 <strong>{{ itemsSinEnviar }}</strong> sin enviar
                        </span>
                        <span v-if="hayItemsEnCocina" class="flex items-center gap-1 text-orange-700">
                            🔥 <strong>En cocina</strong>
                        </span>
                        <span v-if="itemsSinEnviar === 0 && hayItemsEnCocina" class="text-green-600 font-medium">
                            ✅ Todo enviado
                        </span>
                    </div>
                    <div class="flex gap-2">
                        <button 
                            v-if="hayItemsEnCocina"
                            @click="verCocina"
                            class="px-2 py-1 bg-gray-100 text-gray-700 rounded text-xs hover:bg-gray-200 flex items-center gap-1"
                        >
                            <i class="fas fa-fire text-[10px]"></i> Ver cocina
                        </button>
                        <button 
                            v-if="itemsSinEnviar > 0"
                            @click="enviarComandaDesdeCarrito"
                            :disabled="enviandoComanda"
                            class="px-3 py-1 bg-amber-500 text-white rounded text-xs font-semibold hover:bg-amber-600 disabled:opacity-50 flex items-center gap-1"
                        >
                            <i :class="enviandoComanda ? 'fas fa-spinner fa-spin' : 'fas fa-paper-plane'" class="text-[10px]"></i>
                            Enviar {{ itemsSinEnviar }} a cocina
                        </button>
                    </div>
                </div>
            </div>

            <!-- Carrito -->
            <div class="bg-white rounded-lg shadow-sm overflow-hidden">
                <div v-if="loading" class="text-center py-8">
                    <i class="fas fa-spinner fa-spin text-2xl text-primary-500"></i>
                    <p class="mt-2 text-xs text-gray-500">Cargando carrito...</p>
                </div>
                
                <div v-else-if="carrito.length === 0" class="text-center py-10">
                    <i class="fas fa-shopping-cart text-4xl text-gray-300 mb-2 block"></i>
                    <p class="text-sm text-gray-500">Tu carrito está vacío</p>
                    <button @click="seguirAgregando" class="mt-3 px-4 py-1.5 bg-primary-600 text-white rounded-md text-xs hover:bg-primary-700">
                        Agregar productos
                    </button>
                </div>

                <div v-else>
                    <!-- Items -->
                    <div v-for="item in carrito" :key="item.id" class="p-3 border-b hover:bg-gray-50">
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="flex-1 min-w-[120px]">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <p class="font-medium text-gray-800 text-sm">{{ item.nombre }}</p>
                                    <!-- 🔥 BADGE DE ESTADO (solo modo mesa) -->
                                    <span 
                                        v-if="modoMesa"
                                        class="text-[10px] px-1.5 py-0.5 rounded-full border font-medium"
                                        :class="badgeEstado(item.estado_cocina).clase"
                                    >
                                        {{ badgeEstado(item.estado_cocina).icon }} {{ badgeEstado(item.estado_cocina).texto }}
                                        <span v-if="item.numero_comanda" class="opacity-70">#{{ item.numero_comanda }}</span>
                                    </span>
                                </div>
                                <p class="text-[10px] text-gray-400">{{ item.precio.toFixed(2) }} Bs c/u</p>
                            </div>
                            
                            <div class="flex items-center gap-2 bg-gray-50 rounded-lg px-2 py-1">
                                <button @click="actualizarCantidad(item, -1)" class="w-6 h-6 rounded-full bg-gray-200 text-gray-600 text-xs hover:bg-gray-300 flex items-center justify-center">
                                    <i class="fas fa-minus text-[10px]"></i>
                                </button>
                                <span class="w-8 text-center font-semibold text-gray-800 text-sm">{{ item.cantidad }}</span>
                                <button @click="actualizarCantidad(item, 1)" class="w-6 h-6 rounded-full bg-gray-200 text-gray-600 text-xs hover:bg-gray-300 flex items-center justify-center">
                                    <i class="fas fa-plus text-[10px]"></i>
                                </button>
                            </div>
                            
                            <div class="min-w-[85px] text-right">
                                <span class="font-bold text-primary-600 text-sm">{{ item.subtotal.toFixed(2) }} Bs</span>
                            </div>
                            
                            <button 
                                @click="eliminarProducto(item)" 
                                class="text-red-400 hover:text-red-600 w-6 h-6 rounded-full flex items-center justify-center hover:bg-red-50"
                            >
                                <i class="fas fa-trash-alt text-xs"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Total -->
                    <div class="p-3 bg-gray-50 border-t">
                        <div class="flex flex-wrap justify-between items-center gap-2">
                            <div class="text-[10px] text-gray-500">
                                <p>Total productos: {{ carrito.length }}</p>
                                <p>Total unidades: {{ carrito.reduce((s, i) => s + i.cantidad, 0) }}</p>
                            </div>
                            <div class="text-right">
                                <p class="text-[10px] text-gray-500">TOTAL</p>
                                <p class="text-xl font-bold text-primary-700">{{ total.toFixed(2) }} Bs</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Botones -->
            <div v-if="carrito.length > 0" class="mt-3 flex flex-col sm:flex-row gap-2">
                <button @click="seguirAgregando" class="flex-1 py-2 rounded-lg bg-gray-100 text-gray-700 text-sm font-medium hover:bg-gray-200 flex items-center justify-center gap-1">
                    <i class="fas fa-plus text-xs"></i> Seguir agregando
                </button>
                <button @click="irAPagar" class="flex-1 py-2 rounded-lg bg-primary-600 text-white text-sm font-medium hover:bg-primary-700 flex items-center justify-center gap-1">
                    <i class="fas fa-credit-card text-xs"></i> Ir a pagar
                </button>
            </div>

            <div class="mt-3 text-center text-[9px] text-gray-400">
                <i class="fas fa-shield-alt"></i> Datos seguros
            </div>
        </div>

        <!-- MODAL ELIMINAR -->
        <ConfirmModal
            v-model="modalEliminar"
            title="Eliminar producto"
            :message="`¿Estás seguro de eliminar '${itemAEliminar?.nombre || 'este producto'}' del carrito?`"
            confirm-text="Eliminar"
            cancel-text="Cancelar"
            type="danger"
            :item-name="itemAEliminar?.nombre || ''"
            @confirm="confirmarEliminar"
            @cancel="modalEliminar = false"
        />

        <!-- MODAL CANCELAR -->
        <ConfirmModal
            v-model="modalCancelarVenta"
            title="Cancelar Venta"
            :is-cancel-venta="true"
            confirm-text="Sí, cancelar venta"
            cancel-text="No, seguir comprando"
            type="danger"
            :show-items="true"
            :total-items="carrito.length"
            @confirm="confirmarCancelarVenta"
            @cancel="modalCancelarVenta = false"
        />
    </div>
</template>