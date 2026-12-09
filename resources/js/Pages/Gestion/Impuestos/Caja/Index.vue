<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, computed, inject } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const toast = inject('toast')

const props = defineProps({
  ventas: { type: Array, default: () => [] },
  fecha_hoy: { type: String, default: '' }
})

const modalFacturar = ref(false)
const ventaSeleccionada = ref(null)
const numeroFactura = ref('')
const procesando = ref(false)
const filtroBusqueda = ref('')

const ventasFiltradas = computed(() => {
  if (!filtroBusqueda.value) return props.ventas
  const q = filtroBusqueda.value.toLowerCase()
  return props.ventas.filter(v =>
    String(v.ticket).includes(q) ||
    (v.cliente_nombre || '').toLowerCase().includes(q) ||
    (v.lugar || '').toLowerCase().includes(q)
  )
})

const totalDelDia = computed(() =>
  props.ventas.reduce((s, v) => s + v.total, 0)
)

const abrirModalFacturar = (venta) => {
  ventaSeleccionada.value = venta
  numeroFactura.value = ''
  modalFacturar.value = true
}

const cerrarModal = () => {
  modalFacturar.value = false
  ventaSeleccionada.value = null
  numeroFactura.value = ''
}

const guardarFactura = async () => {
  if (!numeroFactura.value.trim()) {
    toast?.error('Error', 'Debes ingresar el número de factura')
    return
  }

  procesando.value = true
  try {
    const response = await axios.post(
      `/caja/ventas/${ventaSeleccionada.value.id}/facturar`,
      { numero_factura: numeroFactura.value.trim() }
    )

    if (response.data.success) {
      toast?.success('Facturada', `Venta #${ventaSeleccionada.value.ticket} facturada`)
      cerrarModal()
      router.reload({ only: ['ventas'] })
    } else {
      toast?.error('Error', response.data.message)
    }
  } catch (error) {
    toast?.error('Error', error.response?.data?.message || 'No se pudo facturar')
  } finally {
    procesando.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-gray-100">
    <div class="max-w-7xl mx-auto p-3 sm:p-4">

      <!-- Header -->
      <div class="bg-white rounded-xl shadow-md p-3 sm:p-4 mb-4 flex flex-wrap items-center justify-between gap-3 border-b-2 border-primary-200">
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-primary-100 flex items-center justify-center flex-shrink-0">
            <i class="fas fa-cash-register text-lg sm:text-xl text-primary-600"></i>
          </div>
          <div>
            <h1 class="text-lg sm:text-xl font-bold text-primary-800">Caja · Por Facturar</h1>
            <p class="text-[10px] sm:text-xs text-gray-500">Ventas de mesa pagadas</p>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <div class="px-3 py-1.5 bg-gray-50 rounded-lg border border-gray-200 text-center">
            <div class="text-[9px] sm:text-[10px] text-gray-500 uppercase">Total</div>
            <div class="text-sm sm:text-base font-bold text-primary-700">Bs {{ totalDelDia.toFixed(2) }}</div>
          </div>
          <div class="px-3 py-1.5 bg-gray-50 rounded-lg border border-gray-200 text-center">
            <div class="text-[9px] sm:text-[10px] text-gray-500 uppercase">Pendientes</div>
            <div class="text-sm sm:text-base font-bold text-gray-800">{{ ventas.length }}</div>
          </div>
        </div>
      </div>

      <!-- Buscador -->
      <div class="bg-white rounded-xl shadow-sm p-3 mb-3">
        <div class="relative">
          <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
          <input
            v-model="filtroBusqueda"
            type="text"
            placeholder="Buscar por ticket, cliente o mesa..."
            class="w-full pl-8 pr-3 py-2 rounded-lg border border-gray-200 focus:border-primary-400 focus:ring-1 focus:ring-primary-200 text-xs sm:text-sm"
          />
        </div>
      </div>

      <!-- Lista -->
      <div class="bg-white rounded-xl shadow-sm overflow-hidden">
        <div v-if="ventasFiltradas.length === 0" class="p-10 sm:p-12 text-center">
          <i class="fas fa-check-circle text-4xl sm:text-5xl text-green-400 mb-3"></i>
          <p class="text-gray-500 font-medium text-sm">¡Todo facturado!</p>
          <p class="text-xs text-gray-400 mt-1">No hay ventas de mesa pendientes de facturar</p>
        </div>

        <div v-else class="divide-y divide-gray-100">
          <div
            v-for="venta in ventasFiltradas"
            :key="venta.id"
            class="p-3 sm:p-4 hover:bg-gray-50 transition flex flex-wrap items-center gap-3"
          >
            <!-- Ticket -->
            <div class="w-14 sm:w-16 text-center flex-shrink-0">
              <div class="text-[9px] sm:text-[10px] text-gray-400 uppercase">Ticket</div>
              <div class="text-base sm:text-lg font-bold text-primary-700">#{{ venta.ticket }}</div>
            </div>

            <!-- Info -->
            <div class="flex-1 min-w-[160px]">
              <div class="font-medium text-gray-900 text-xs sm:text-sm flex items-center gap-1.5">
                <i class="fas fa-chair text-primary-500 text-[10px]"></i>
                {{ venta.lugar }}
              </div>
              <div class="text-[10px] sm:text-xs text-gray-500 mt-0.5 truncate">
                <i class="fas fa-user text-[9px] mr-1"></i>
                {{ venta.cliente_nombre || 'SIN NOMBRE' }}
                <span v-if="venta.nit" class="text-gray-400">· NIT {{ venta.nit }}</span>
              </div>
              <div class="text-[10px] sm:text-[11px] text-gray-400 mt-0.5">
                <i class="fas fa-clock text-[9px] mr-1"></i>
                {{ venta.fecha }}
                <span v-if="venta.operador_nombre"> · {{ venta.operador_nombre }}</span>
              </div>
            </div>

            <!-- Total -->
            <div class="text-right min-w-[90px]">
              <div class="text-[9px] sm:text-[10px] text-gray-400 uppercase">Total</div>
              <div class="text-base sm:text-lg font-bold text-gray-900">Bs {{ venta.total.toFixed(2) }}</div>
            </div>

            <!-- Botón facturar -->
            <button
              @click="abrirModalFacturar(venta)"
              class="px-3 sm:px-4 py-1.5 sm:py-2 rounded-lg bg-gradient-to-r from-primary-500 to-primary-600 text-white text-xs sm:text-sm font-medium shadow-sm hover:shadow-md flex items-center gap-1.5 sm:gap-2 transition"
            >
              <i class="fas fa-file-invoice text-[10px] sm:text-xs"></i>
              Facturar
            </button>
          </div>
        </div>
      </div>

    </div>

    <!-- Modal facturar -->
    <div v-if="modalFacturar" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-4" @click.self="cerrarModal">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
        <div class="px-4 sm:px-6 py-3 sm:py-4 border-b border-gray-100 flex items-center justify-between">
          <h2 class="text-base sm:text-lg font-bold text-primary-800">Facturar venta</h2>
          <button @click="cerrarModal" class="text-gray-400 hover:text-gray-600">
            <i class="fas fa-times"></i>
          </button>
        </div>

        <div class="p-4 sm:p-6 space-y-4">
          <div class="bg-gray-50 rounded-lg p-3 text-xs sm:text-sm border border-gray-200">
            <div class="flex justify-between">
              <span class="text-gray-500">Ticket:</span>
              <span class="font-bold text-primary-700">#{{ ventaSeleccionada?.ticket }}</span>
            </div>
            <div class="flex justify-between mt-1">
              <span class="text-gray-500">Mesa:</span>
              <span class="font-medium">{{ ventaSeleccionada?.lugar }}</span>
            </div>
            <div class="flex justify-between mt-1">
              <span class="text-gray-500">Cliente:</span>
              <span class="font-medium truncate ml-2">{{ ventaSeleccionada?.cliente_nombre || 'SIN NOMBRE' }}</span>
            </div>
            <div class="flex justify-between mt-1 pt-1 border-t border-gray-200">
              <span class="text-gray-500">Total:</span>
              <span class="font-bold text-primary-700">Bs {{ ventaSeleccionada?.total.toFixed(2) }}</span>
            </div>
          </div>

          <div>
            <label class="block text-xs sm:text-sm font-medium text-gray-700 mb-1">
              Número de factura externa <span class="text-rose-500">*</span>
            </label>
            <input
              v-model="numeroFactura"
              type="text"
              placeholder="Ej: 000123"
              class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:border-primary-400 focus:ring-2 focus:ring-primary-100 text-sm"
              @keyup.enter="guardarFactura"
            />
            <p class="text-[10px] sm:text-[11px] text-gray-400 mt-1">
              Este número quedará registrado y la venta desaparecerá de la lista.
            </p>
          </div>
        </div>

        <div class="px-4 sm:px-6 py-3 sm:py-4 bg-gray-50 border-t border-gray-100 flex gap-2">
          <button
            @click="cerrarModal"
            class="flex-1 py-2 sm:py-2.5 rounded-lg bg-gray-100 text-gray-700 font-medium text-xs sm:text-sm hover:bg-gray-200 transition"
          >
            Cancelar
          </button>
          <button
            @click="guardarFactura"
            :disabled="procesando || !numeroFactura.trim()"
            class="flex-1 py-2 sm:py-2.5 rounded-lg bg-gradient-to-r from-primary-500 to-primary-600 text-white font-medium text-xs sm:text-sm shadow-sm hover:shadow-md disabled:opacity-50 flex items-center justify-center gap-1.5 transition"
          >
            <i :class="procesando ? 'fas fa-spinner fa-spin' : 'fas fa-check'" class="text-[10px] sm:text-xs"></i>
            {{ procesando ? 'Guardando...' : 'Guardar' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>