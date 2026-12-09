<script setup>
import { router } from '@inertiajs/vue3'
import { ref, onMounted, onUnmounted, inject } from 'vue'
import axios from 'axios'
import ConfirmModal from './ConfirmModal.vue'

const toast = inject('toast')

const props = defineProps({
    comisionista: { type: String, default: 'Sin comisionista' },
    ruta: { type: Array, default: () => [] },
    mostrarRuta: { type: Boolean, default: true },
    mostrarCancelar: { type: Boolean, default: true },
    volverUrl: { type: String, default: null },
    // 🔥 NUEVO
    modoMesa: { type: Boolean, default: false },
    mesaId: { type: [Number, String], default: null },
    ventaId: { type: [Number, String], default: null }
})
const emit = defineEmits(['abrirProductosCocidos'])
const totalItems = ref(0)
const cargandoCarrito = ref(false)
const modalCancelarVisible = ref(false)
const enviandoComanda = ref(false)

const cargarTotalItems = async () => {
    cargandoCarrito.value = true
    try {
        const response = await axios.get('/api/venta-tactil/carrito')
        if (response.data?.success) {
            totalItems.value = response.data.items.reduce((sum, item) => sum + item.unidades, 0)
        }
    } catch (error) {
        console.error('Error cargando carrito:', error)
    } finally {
        cargandoCarrito.value = false
    }
}

const abrirModalCancelar = () => {
    modalCancelarVisible.value = true
}

const cancelarVenta = async () => {
    modalCancelarVisible.value = false
    try {
        const response = await axios.delete('/api/venta-tactil/cancelar')
        if (response.data.success) {
            toast?.success('Venta cancelada', 'Inicia una nueva venta')
            setTimeout(() => {
                router.get(props.modoMesa ? '/mesas' : '/venta-tactil/nueva')
            }, 500)
        } else {
            toast?.error('Error', response.data.message || 'No se pudo cancelar la venta')
        }
    } catch (error) {
        toast?.error('Error', 'No se pudo cancelar la venta')
    }
}

const volver = () => {
    if (props.volverUrl) {
        router.get(props.volverUrl)
    } else {
        window.history.back()
    }
}

// 🔥 Enviar comanda a cocina
const enviarComanda = async () => {
    if (enviandoComanda.value) return
    if (!props.ventaId) {
        toast?.error('Error', 'No hay venta activa')
        return
    }

    enviandoComanda.value = true
    try {
        const response = await axios.post('/comandas/enviar', {
            venta_id: props.ventaId
        })
        if (response.data.success) {
            toast?.success('Comanda enviada', `${response.data.items_enviados} producto(s) enviados a cocina`)
            // 🔥 Recargar la página para que se actualicen los badges
            router.reload({ only: ['categorias'] })
        } else {
            toast?.warning('Aviso', response.data.message)
        }
    } catch (error) {
        toast?.error('Error', error.response?.data?.message || 'No se pudo enviar la comanda')
    } finally {
        enviandoComanda.value = false
    }
}

const irAlCarrito = () => router.get('/venta-tactil/carrito')

let intervalo
onMounted(() => {
    cargarTotalItems()
    intervalo = setInterval(cargarTotalItems, 5000)
})

onUnmounted(() => {
    if (intervalo) clearInterval(intervalo)
})
</script>

<template>
    <!-- 🔥 ENVOLVEMOS TODO EN UN SOLO DIV PADRE PARA QUE EL EVENTO FUNCIONE -->
    <div>
        <div class="bg-white rounded-xl shadow-md p-2 sm:p-3 mb-4 flex flex-wrap items-center justify-between gap-2 border-b-2 border-primary-200">
            
            <!-- Volver -->
            <button 
                @click="volver" 
                class="px-2 sm:px-4 py-1.5 sm:py-2 bg-primary-100 text-primary-700 rounded-lg hover:bg-primary-200 transition flex items-center gap-1 sm:gap-2 font-medium text-xs sm:text-sm"
            >
                <i class="fas fa-arrow-left text-xs sm:text-sm"></i>
                <span class="hidden xs:inline">Volver</span>
            </button>
            
            <!-- Info central -->
            <div class="text-center flex-1 min-w-0 px-2">
                <!-- Modo MESA -->
                <template v-if="modoMesa">
                    <span class="block text-[10px] sm:text-xs text-secondary-600 font-bold uppercase tracking-wide">
                        Mesa
                    </span>
                    <span class="text-xs sm:text-sm font-semibold text-primary-800 truncate block">
                        Mesa {{ mesaId }}
                    </span>
                    <div class="text-[10px] sm:text-xs text-gray-500 mt-0.5 truncate">
                        <i class="fas fa-user-tie text-[9px] mr-0.5"></i>
                        {{ comisionista || 'Sin comisionista' }}
                    </div>
                </template>

                <!-- Modo MOSTRADOR -->
                <template v-else>
                    <span class="block text-[10px] sm:text-xs text-secondary-600 font-bold uppercase tracking-wide">
                        Comisionista
                    </span>
                    <span class="text-xs sm:text-sm font-semibold text-primary-800 truncate block">
                        {{ comisionista }}
                    </span>
                </template>

                <!-- Ruta de categorías -->
                <div v-if="mostrarRuta && ruta.length" class="text-[10px] sm:text-xs text-gray-400 mt-0.5 truncate max-w-[200px] sm:max-w-[300px] mx-auto">
                    <span v-for="(item, idx) in ruta" :key="item.id">
                        <span v-if="idx > 0" class="mx-0.5 sm:mx-1">/</span>
                        <span class="font-medium">{{ item.nombre }}</span>
                    </span>
                </div>
            </div>
                    
            <!-- Acciones -->
            <div class="flex items-center gap-1 sm:gap-2">
                <!-- Cancelar -->
                <button 
                    v-if="mostrarCancelar"
                    @click="abrirModalCancelar"
                    class="px-2 sm:px-3 py-1.5 sm:py-2 bg-red-50 text-red-600 rounded-lg hover:bg-red-100 transition flex items-center gap-1 sm:gap-2 text-xs sm:text-sm"
                    title="Cancelar venta actual"
                >
                    <i class="fas fa-trash-alt text-xs sm:text-sm"></i>
                    <span class="hidden xs:inline">Cancelar</span>
                </button>
                
                <!-- 🔥 Enviar comanda (solo modo mesa) -->
                <button 
                    v-if="modoMesa && ventaId"
                    @click="enviarComanda"
                    :disabled="enviandoComanda"
                    class="px-2 sm:px-4 py-1.5 sm:py-2 bg-amber-500 hover:bg-amber-600 transition rounded-lg flex items-center gap-1 sm:gap-2 font-semibold shadow-md text-white disabled:opacity-50"
                >
                    <i :class="enviandoComanda ? 'fas fa-spinner fa-spin' : 'fas fa-fire'"></i>
                    <span class="text-xs sm:text-sm font-medium">Enviar comanda</span>
                </button>
                <!-- 🔥 Productos cocidos (ahora abre modal) -->
                <button
                    @click="emit('abrirProductosCocidos')"
                    class="relative px-2 sm:px-4 py-1.5 sm:py-2 bg-emerald-500 hover:bg-emerald-600 transition rounded-lg flex items-center gap-1 sm:gap-2 font-semibold shadow-md text-white"
                    title="Ver productos cocidos disponibles"
                >
                    <i class="fas fa-fire-burner text-sm sm:text-lg"></i>
                    <span class="text-xs sm:text-sm font-medium">Productos cocidos</span>
                </button>
                <!-- Carrito -->
                <button 
                    @click="irAlCarrito"
                    class="relative px-2 sm:px-4 py-1.5 sm:py-2 bg-secondary-400 hover:bg-secondary-500 transition rounded-lg flex items-center gap-1 sm:gap-2 font-semibold shadow-md"
                    :class="{ 'bg-secondary-500': totalItems > 0 }"
                >
                    <i class="fas fa-shopping-cart text-sm sm:text-lg" :class="{ 'text-primary-800': totalItems > 0, 'text-secondary-800': totalItems === 0 }"></i>
                    <span class="text-xs sm:text-sm font-medium" :class="{ 'text-primary-800': totalItems > 0, 'text-secondary-800': totalItems === 0 }">
                        Carrito
                    </span>
                    <span 
                        v-if="totalItems > 0" 
                        class="absolute -top-2 -right-2 min-w-[20px] sm:min-w-[24px] h-5 sm:h-6 bg-primary-600 text-white text-[10px] sm:text-xs rounded-full flex items-center justify-center px-1 sm:px-1.5 font-bold shadow-lg border-2 border-white"
                    >
                        {{ totalItems > 99 ? '99+' : totalItems }}
                    </span>
                </button>
            </div>
        </div>

        <!-- 🔥 ACÁ ADENTRO ESTÁ EL MODAL, ASÍ EL DIV PRINCIPAL ES EL ÚNICO ELEMENTO RAÍZ -->
        <ConfirmModal
            v-model="modalCancelarVisible"
            title="Cancelar Venta"
            :is-cancel-venta="true"
            confirm-text="Sí, cancelar venta"
            cancel-text="No, seguir comprando"
            type="danger"
            :show-items="true"
            :total-items="totalItems"
            @confirm="cancelarVenta"
            @cancel="modalCancelarVisible = false"
        />
    </div>
</template>

<style scoped>
@media (min-width: 480px) {
    .xs\:inline {
        display: inline;
    }
}
</style>