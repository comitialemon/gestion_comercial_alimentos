<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { router } from '@inertiajs/vue3'
import { ref, computed, watch } from 'vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
  ventas: { type: Object, required: true },
  filtros: { type: Object, default: () => ({}) }
})

const q = ref(props.filtros.q || '')
const desde = ref(props.filtros.desde || '')
const hasta = ref(props.filtros.hasta || '')

const listaVentas = computed(() => props.ventas.data || [])
const totalFiltrado = computed(() =>
  listaVentas.value.reduce((s, v) => s + v.total, 0)
)

const aplicarFiltros = () => {
  router.get('/caja/historial', {
    q: q.value || undefined,
    desde: desde.value || undefined,
    hasta: hasta.value || undefined,
  }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

const limpiarFiltros = () => {
  q.value = ''
  desde.value = ''
  hasta.value = ''
  aplicarFiltros()
}

let timer = null
watch(q, () => {
  if (timer) clearTimeout(timer)
  timer = setTimeout(() => aplicarFiltros(), 500)
})

watch([desde, hasta], () => aplicarFiltros())

const irAFacturar = () => router.get('/caja/ventas-por-facturar')
</script>

<template>
  <div class="min-h-screen bg-gray-100">
    <div class="max-w-7xl mx-auto p-2 sm:p-3">

      <!-- Header compacto -->
      <div class="bg-white rounded-lg shadow-sm p-2 sm:p-2.5 mb-2 flex flex-wrap items-center justify-between gap-2 border-b-2 border-primary-200">
        <div class="flex items-center gap-2">
          <div class="w-8 h-8 rounded-lg bg-primary-100 flex items-center justify-center flex-shrink-0">
            <i class="fas fa-history text-sm text-primary-600"></i>
          </div>
          <div>
            <h1 class="text-sm sm:text-base font-bold text-primary-800">Historial Facturas</h1>
            <p class="text-[9px] text-gray-500">Ventas de mesa facturadas</p>
          </div>
        </div>

        <div class="flex items-center gap-1.5">
          <div class="px-2 py-1 bg-gray-50 rounded border border-gray-200 text-center">
            <div class="text-[8px] text-gray-500 uppercase">Total</div>
            <div class="text-xs font-bold text-primary-700">Bs {{ totalFiltrado.toFixed(2) }}</div>
          </div>
          <div class="px-2 py-1 bg-gray-50 rounded border border-gray-200 text-center">
            <div class="text-[8px] text-gray-500 uppercase">Reg.</div>
            <div class="text-xs font-bold text-gray-800">{{ ventas.total }}</div>
          </div>
          <button
            @click="irAFacturar"
            class="px-2 py-1.5 rounded-lg bg-primary-100 text-primary-700 hover:bg-primary-200 text-[10px] font-medium flex items-center gap-1 transition"
          >
            <i class="fas fa-arrow-left text-[8px]"></i>
            Por facturar
          </button>
        </div>
      </div>

      <!-- Filtros compactos -->
      <div class="bg-white rounded-lg shadow-sm p-2 mb-2">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-1.5">
          <div class="relative">
            <i class="fas fa-search absolute left-2 top-1/2 -translate-y-1/2 text-gray-400 text-[10px]"></i>
            <input
              v-model="q"
              type="text"
              placeholder="Ticket, factura, mesa..."
              class="w-full pl-6 pr-2 py-1 rounded border border-gray-200 focus:border-primary-400 focus:ring-1 focus:ring-primary-200 text-[11px]"
            />
          </div>
          <input
            v-model="desde"
            type="date"
            class="px-2 py-1 rounded border border-gray-200 focus:border-primary-400 focus:ring-1 focus:ring-primary-200 text-[11px]"
          />
          <input
            v-model="hasta"
            type="date"
            class="px-2 py-1 rounded border border-gray-200 focus:border-primary-400 focus:ring-1 focus:ring-primary-200 text-[11px]"
          />
        </div>
        <div class="flex justify-end mt-1">
          <button
            @click="limpiarFiltros"
            class="text-[9px] text-gray-500 hover:text-primary-600 flex items-center gap-0.5"
          >
            <i class="fas fa-times text-[8px]"></i>
            Limpiar
          </button>
        </div>
      </div>

      <!-- Lista compacta -->
      <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <div v-if="listaVentas.length === 0" class="p-6 text-center">
          <i class="fas fa-file-invoice text-3xl text-gray-300 mb-2"></i>
          <p class="text-gray-500 font-medium text-xs">No hay ventas facturadas</p>
        </div>

        <div v-else class="divide-y divide-gray-100">
          <div
            v-for="venta in listaVentas"
            :key="venta.id_facturacion"
            class="px-2 py-1.5 hover:bg-gray-50 transition flex flex-wrap items-center gap-1.5"
          >
            <!-- Ticket -->
            <div class="w-10 text-center flex-shrink-0">
              <div class="text-[8px] text-gray-400 uppercase">Tkt</div>
              <div class="text-xs font-bold text-primary-700">#{{ venta.ticket }}</div>
            </div>

            <!-- Info -->
            <div class="flex-1 min-w-[140px]">
              <div class="text-[11px] font-medium text-gray-900 flex items-center gap-1">
                <i class="fas fa-chair text-primary-500 text-[9px]"></i>
                {{ venta.lugar }}
                <span class="text-gray-400">·</span>
                <span class="text-gray-600 truncate">
                  {{ venta.cliente_nombre || 'SIN NOMBRE' }}
                  <span v-if="venta.nit" class="text-gray-400 text-[9px]">({{ venta.nit }})</span>
                </span>
              </div>
              <div class="text-[9px] text-gray-400 mt-0.5">
                <i class="fas fa-clock text-[8px] mr-0.5"></i>
                {{ venta.fecha }}
              </div>
            </div>

            <!-- Factura -->
            <div class="min-w-[85px] px-1.5 py-1 rounded bg-primary-50 border border-primary-200 text-center">
              <div class="text-[8px] text-primary-600 uppercase">Factura</div>
              <div class="text-xs font-bold text-primary-800">#{{ venta.numero_factura }}</div>
              <div class="text-[8px] text-gray-500">{{ venta.fecha_factura }}</div>
            </div>

            <!-- Total -->
            <div class="text-right min-w-[70px]">
              <div class="text-[8px] text-gray-400 uppercase">Total</div>
              <div class="text-xs font-bold text-gray-900">Bs {{ venta.total.toFixed(2) }}</div>
            </div>

            <!-- Operador -->
            <div class="text-[9px] text-gray-400 min-w-[60px] hidden md:block truncate">
              <i class="fas fa-user-check text-[8px] mr-0.5"></i>
              {{ venta.facturado_por || '—' }}
            </div>
          </div>
        </div>

        <!-- Paginación compacta -->
        <div v-if="ventas.last_page > 1" class="px-2 py-1.5 border-t border-gray-100 flex flex-wrap items-center justify-between gap-1.5 bg-gray-50">
          <div class="text-[9px] text-gray-500">
            {{ ventas.from }}–{{ ventas.to }} de {{ ventas.total }}
          </div>
          <div class="flex gap-0.5">
            <template v-for="link in ventas.links" :key="link.label">
              <button
                v-if="link.url"
                @click="router.get(link.url, {}, { preserveScroll: true })"
                class="px-1.5 py-0.5 rounded text-[9px] font-medium transition"
                :class="link.active 
                  ? 'bg-primary-600 text-white' 
                  : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50'"
                v-html="link.label"
              />
              <span
                v-else
                class="px-1.5 py-0.5 rounded text-[9px] text-gray-400 bg-gray-100"
                v-html="link.label"
              />
            </template>
          </div>
        </div>
      </div>

    </div>
  </div>
</template>