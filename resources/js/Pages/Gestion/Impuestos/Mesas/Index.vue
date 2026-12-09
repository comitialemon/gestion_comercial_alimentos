<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { router } from '@inertiajs/vue3'
import { ref, computed } from 'vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
  mesas: {
    type: Array,
    required: true,
    default: () => []
  }
})

const filtroEstado = ref('todas')

const mesasFiltradas = computed(() => {
  if (filtroEstado.value === 'todas') return props.mesas
  return props.mesas.filter(m => m.estado === filtroEstado.value)
})

const resumen = computed(() => ({
  total: props.mesas.length,
  libres: props.mesas.filter(m => m.estado === 'libre').length,
  ocupadas: props.mesas.filter(m => m.estado === 'ocupada').length,
  porCobrar: props.mesas.filter(m => m.estado === 'por_cobrar').length,
}))

const colorMesa = (estado) => {
  if (estado === 'libre') return 'bg-emerald-500 hover:bg-emerald-600'
  if (estado === 'ocupada') return 'bg-rose-500 hover:bg-rose-600'
  if (estado === 'por_cobrar') return 'bg-amber-500 hover:bg-amber-600'
  return 'bg-gray-400'
}

const textoEstado = (estado) => {
  if (estado === 'libre') return 'Libre'
  if (estado === 'ocupada') return 'Ocupada'
  if (estado === 'por_cobrar') return 'Por cobrar'
  return estado
}

const seleccionarMesa = (mesa) => {
  // 🔥 Directo: siempre abre o reanuda y redirige al menú táctil
  router.get(`/mesas/${mesa.id}/abrir`)
}
</script>

<template>
  <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100">
    <div class="py-8 px-4 sm:px-6 lg:px-8">
      <div class="max-w-7xl mx-auto">

        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
          <div class="flex items-center gap-3">
            <div class="inline-flex items-center justify-center w-12 h-12 bg-emerald-100 rounded-xl">
              <i class="fas fa-chair text-xl text-emerald-600"></i>
            </div>
            <div>
              <h1 class="text-2xl font-bold text-gray-900">Mesas</h1>
              <p class="text-sm text-gray-500">Toca una mesa para iniciar o continuar una venta</p>
            </div>
          </div>

          <div class="flex items-center gap-2">
            <a href="/mesas/gestion" class="px-4 py-2 rounded-xl bg-white border border-gray-200 text-gray-700 text-sm font-medium hover:bg-gray-50 flex items-center gap-2">
              <i class="fas fa-cog"></i> Administrar
            </a>
          </div>
        </div>

        <!-- Resumen -->
        <div class="flex gap-2 text-xs font-medium mb-4">
          <span class="px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-700">
            {{ resumen.libres }} libres
          </span>
          <span class="px-3 py-1.5 rounded-lg bg-rose-100 text-rose-700">
            {{ resumen.ocupadas }} ocupadas
          </span>
          <span class="px-3 py-1.5 rounded-lg bg-amber-100 text-amber-700">
            {{ resumen.porCobrar }} por cobrar
          </span>
        </div>

        <!-- Filtros -->
        <div class="flex gap-2 mb-6 overflow-x-auto pb-2">
          <button
            v-for="f in [
              { key: 'todas', label: 'Todas' },
              { key: 'libre', label: 'Libres' },
              { key: 'ocupada', label: 'Ocupadas' },
              { key: 'por_cobrar', label: 'Por cobrar' },
            ]"
            :key="f.key"
            @click="filtroEstado = f.key"
            class="px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-all"
            :class="filtroEstado === f.key
              ? 'bg-gray-900 text-white shadow-sm'
              : 'bg-white text-gray-600 hover:bg-gray-50 border border-gray-200'"
          >
            {{ f.label }}
          </button>
        </div>

        <!-- Grid de mesas -->
        <div v-if="mesasFiltradas.length > 0" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
          <button
            v-for="mesa in mesasFiltradas"
            :key="mesa.id"
            @click="seleccionarMesa(mesa)"
            class="relative aspect-square rounded-2xl text-white shadow-md transition-all duration-200 hover:scale-[1.03] hover:shadow-lg p-4 flex flex-col justify-between text-left"
            :class="colorMesa(mesa.estado)"
          >
            <div class="flex items-start justify-between">
              <div>
                <div class="text-xs font-medium opacity-90">Mesa</div>
                <div class="text-3xl font-bold leading-none">{{ mesa.numero }}</div>
              </div>
              <i
                class="fas text-lg opacity-80"
                :class="mesa.estado === 'libre' ? 'fa-chair' : 'fa-user-group'"
              ></i>
            </div>

            <div class="mt-auto">
              <div class="text-xs font-medium opacity-90 truncate">
                {{ mesa.nombre || textoEstado(mesa.estado) }}
              </div>
              <div v-if="mesa.capacidad" class="text-[11px] opacity-80">
                👥 {{ mesa.capacidad }} pers.
              </div>
              <div v-if="mesa.estado !== 'libre'" class="mt-1 text-xs font-semibold">
                💰 Bs {{ Number(mesa.total_consumido || 0).toFixed(2) }}
              </div>
              <div v-if="mesa.tiempo_abierto" class="text-[11px] opacity-80">
                ⏱️ {{ mesa.tiempo_abierto }}
              </div>
            </div>
          </button>
        </div>

        <div v-else class="bg-white rounded-2xl shadow-sm p-12 text-center">
          <i class="fas fa-chair text-4xl text-gray-300 mb-3"></i>
          <p class="text-gray-500">No hay mesas para mostrar</p>
        </div>

      </div>
    </div>
  </div>
</template>