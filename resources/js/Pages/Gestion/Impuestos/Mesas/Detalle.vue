<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { router } from '@inertiajs/vue3'

defineOptions({ layout: AppLayout })

const props = defineProps({
  mesa: { type: Object, required: true },
  venta_id: { type: Number, required: true },
  productos: { type: Array, default: () => [] },
  total: { type: Number, default: 0 }
})

const volver = () => router.get('/mesas')
const irAlMenu = () => router.get('/venta-tactil')
const irAPagar = () => router.get('/venta-tactil/pago')
</script>

<template>
  <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100">
    <div class="py-8 px-4 sm:px-6 lg:px-8">
      <div class="max-w-3xl mx-auto">

        <!-- Header -->
        <div class="flex items-center gap-3 mb-6">
          <button @click="volver" class="w-10 h-10 rounded-xl bg-white shadow-sm flex items-center justify-center hover:bg-gray-50">
            <i class="fas fa-arrow-left text-gray-600"></i>
          </button>
          <div>
            <h1 class="text-2xl font-bold text-gray-900">Mesa {{ mesa.numero }}</h1>
            <p class="text-sm text-gray-500">{{ mesa.nombre || 'Consumo actual' }}</p>
          </div>
        </div>

        <!-- Lista de productos -->
        <div class="bg-white rounded-2xl shadow-sm overflow-hidden mb-4">
          <div class="px-6 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-900">Productos</h2>
          </div>

          <div v-if="productos.length > 0" class="divide-y divide-gray-100">
            <div
              v-for="p in productos"
              :key="p.id"
              class="px-6 py-3 flex items-center justify-between"
            >
              <div class="flex-1 min-w-0">
                <div class="font-medium text-gray-900 truncate">{{ p.nombre }}</div>
                <div class="text-xs text-gray-500">
                  {{ Number(p.unidades) }} × Bs {{ Number(p.preciounidades).toFixed(2) }}
                </div>
              </div>
              <div class="font-semibold text-gray-900 ml-4">
                Bs {{ Number(p.totalbolivianos).toFixed(2) }}
              </div>
            </div>
          </div>

          <div v-else class="px-6 py-12 text-center text-gray-400">
            <i class="fas fa-receipt text-3xl mb-2"></i>
            <p class="text-sm">Aún no hay productos en esta mesa</p>
          </div>
        </div>

        <!-- Total -->
        <div class="bg-white rounded-2xl shadow-sm p-6 mb-4">
          <div class="flex items-center justify-between">
            <span class="text-gray-600">Total</span>
            <span class="text-2xl font-bold text-gray-900">Bs {{ Number(total).toFixed(2) }}</span>
          </div>
        </div>

        <!-- Acciones -->
        <div class="space-y-2">
          <button
            @click="irAlMenu"
            class="w-full py-3 rounded-xl bg-gradient-to-r from-blue-500 to-indigo-500 text-white font-medium shadow-sm hover:shadow-md transition-all flex items-center justify-center gap-2"
          >
            <i class="fas fa-plus-circle"></i> Agregar productos
          </button>

          <button
            @click="irAPagar"
            :disabled="total <= 0"
            class="w-full py-3 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 text-white font-medium shadow-sm hover:shadow-md transition-all disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
          >
            <i class="fas fa-cash-register"></i> Cobrar
          </button>
        </div>

      </div>
    </div>
  </div>
</template>