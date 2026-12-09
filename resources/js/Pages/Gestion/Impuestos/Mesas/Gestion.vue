<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { router, useForm } from '@inertiajs/vue3'
import { ref, computed } from 'vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
  mesas: { type: Array, default: () => [] },
  zonas: { type: Array, default: () => [] },
  comisionistas: { type: Array, default: () => [] }   // 🔥 NUEVO
})

const showModalMesa = ref(false)
const showModalZona = ref(false)
const editandoMesa = ref(null)
const mesaAEliminar = ref(null)
const zonaAEliminar = ref(null)

const formMesa = useForm({
  nombre: '',
  id_zona: '',
  capacidad: 4,
  id_comisionista: ''   // 🔥 NUEVO
})

const formZona = useForm({
  nombre: '',
  color: '#10b981'
})

const abrirCrearMesa = () => {
  formMesa.reset()
  formMesa.clearErrors()
  editandoMesa.value = null
  showModalMesa.value = true
}

const abrirEditarMesa = (mesa) => {
  formMesa.nombre = mesa.nombre
  formMesa.id_zona = mesa.id_zona || ''
  formMesa.capacidad = mesa.capacidad || 4
  formMesa.id_comisionista = mesa.id_comisionista || ''   // 🔥 NUEVO
  formMesa.clearErrors()
  editandoMesa.value = mesa
  showModalMesa.value = true
}

const guardarMesa = () => {
  if (editandoMesa.value) {
    formMesa.put(`/mesas/${editandoMesa.value.id}`, {
      preserveScroll: true,
      onSuccess: () => { showModalMesa.value = false; formMesa.reset() }
    })
  } else {
    formMesa.post('/mesas', {
      preserveScroll: true,
      onSuccess: () => { showModalMesa.value = false; formMesa.reset() }
    })
  }
}

const confirmarEliminarMesa = (mesa) => {
  mesaAEliminar.value = mesa
}

const eliminarMesa = () => {
  router.delete(`/mesas/${mesaAEliminar.value.id}`, {
    preserveScroll: true,
    onSuccess: () => { mesaAEliminar.value = null }
  })
}

const abrirCrearZona = () => {
  formZona.reset()
  formZona.clearErrors()
  showModalZona.value = true
}

const guardarZona = () => {
  formZona.post('/mesas/zonas', {
    preserveScroll: true,
    onSuccess: () => { showModalZona.value = false; formZona.reset() }
  })
}

const confirmarEliminarZona = (zona) => {
  zonaAEliminar.value = zona
}

const eliminarZona = () => {
  router.delete(`/mesas/zonas/${zonaAEliminar.value.id}`, {
    preserveScroll: true,
    onSuccess: () => { zonaAEliminar.value = null }
  })
}

const mesasPorZona = computed(() => {
  const grupos = {}
  props.mesas.forEach(m => {
    const key = m.zona_nombre || 'Sin zona'
    if (!grupos[key]) grupos[key] = []
    grupos[key].push(m)
  })
  return grupos
})
</script>

<template>
  <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100">
    <div class="py-8 px-4 sm:px-6 lg:px-8">
      <div class="max-w-7xl mx-auto">

        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
          <div class="flex items-center gap-3">
            <a href="/mesas" class="w-10 h-10 rounded-xl bg-white shadow-sm flex items-center justify-center hover:bg-gray-50">
              <i class="fas fa-arrow-left text-gray-600"></i>
            </a>
            <div>
              <h1 class="text-2xl font-bold text-gray-900">Administrar Mesas</h1>
              <p class="text-sm text-gray-500">Crea, edita y organiza tus mesas y zonas</p>
            </div>
          </div>
          <div class="flex gap-2">
            <button @click="abrirCrearZona" class="px-4 py-2 rounded-xl bg-white border border-gray-200 text-gray-700 text-sm font-medium hover:bg-gray-50 flex items-center gap-2">
              <i class="fas fa-layer-group"></i> Nueva zona
            </button>
            <button @click="abrirCrearMesa" class="px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 text-white text-sm font-medium shadow-sm hover:shadow-md flex items-center gap-2">
              <i class="fas fa-plus"></i> Nueva mesa
            </button>
          </div>
        </div>

        <!-- Zonas -->
        <div class="bg-white rounded-2xl shadow-sm p-4 mb-6">
          <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-gray-900">Zonas</h2>
          </div>
          <div v-if="zonas.length" class="flex flex-wrap gap-2">
            <div
              v-for="z in zonas"
              :key="z.id"
              class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-gray-50 border border-gray-200"
            >
              <span class="w-3 h-3 rounded-full" :style="{ backgroundColor: z.color || '#9ca3af' }"></span>
              <span class="text-sm text-gray-700">{{ z.nombre }}</span>
              <button @click="confirmarEliminarZona(z)" class="text-gray-400 hover:text-rose-500 ml-1">
                <i class="fas fa-times text-xs"></i>
              </button>
            </div>
          </div>
          <p v-else class="text-sm text-gray-400">No hay zonas creadas</p>
        </div>

        <!-- Mesas por zona -->
        <div class="space-y-6">
          <div v-for="(grupo, zonaNombre) in mesasPorZona" :key="zonaNombre">
            <h3 class="text-sm font-semibold text-gray-500 uppercase mb-2">{{ zonaNombre }}</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">
              <div
                v-for="m in grupo"
                :key="m.id"
                class="bg-white rounded-xl shadow-sm p-4 flex items-center justify-between"
              >
                <div>
                  <div class="text-lg font-bold text-gray-900">Mesa {{ m.numero }}</div>
                  <div class="text-xs text-gray-500">{{ m.nombre }}</div>
                  <div class="text-xs text-gray-400 mt-1">
                    👥 {{ m.capacidad }} pers · {{ m.estado }}
                  </div>
                  <!-- 🔥 NUEVO: mostrar comisionista asignado -->
                  <div v-if="m.id_comisionista" class="text-xs text-emerald-600 mt-1">
                    <i class="fas fa-user-tie text-[10px] mr-1"></i>
                    {{ comisionistas.find(c => c.id === m.id_comisionista)?.nombre || 'Comisionista' }}
                  </div>
                  <div v-else class="text-xs text-gray-400 mt-1">
                    <i class="fas fa-user-tie text-[10px] mr-1"></i>Sin comisionista
                  </div>
                </div>
                <div class="flex flex-col gap-1">
                  <button @click="abrirEditarMesa(m)" class="text-blue-500 hover:text-blue-700 p-1">
                    <i class="fas fa-pen text-xs"></i>
                  </button>
                  <button @click="confirmarEliminarMesa(m)" class="text-rose-500 hover:text-rose-700 p-1">
                    <i class="fas fa-trash text-xs"></i>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div v-if="mesas.length === 0" class="bg-white rounded-2xl shadow-sm p-12 text-center">
            <i class="fas fa-chair text-4xl text-gray-300 mb-3"></i>
            <p class="text-gray-500">No hay mesas creadas todavía</p>
            <button @click="abrirCrearMesa" class="mt-3 text-emerald-600 font-medium text-sm">
              Crear la primera mesa
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- MODAL: Crear/Editar Mesa -->
    <div v-if="showModalMesa" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-4" @click.self="showModalMesa = false">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
          <h2 class="text-lg font-bold">
            {{ editandoMesa ? `Editar Mesa ${editandoMesa.numero}` : 'Nueva mesa' }}
          </h2>
          <button @click="showModalMesa = false" class="text-gray-400 hover:text-gray-600">
            <i class="fas fa-times"></i>
          </button>
        </div>
        <div class="p-6 space-y-4">
          <div v-if="!editandoMesa" class="bg-emerald-50 border border-emerald-200 rounded-lg p-3 text-xs text-emerald-700">
            <i class="fas fa-info-circle mr-1"></i>
            El número de mesa se asigna automáticamente.
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nombre (opcional)</label>
            <input v-model="formMesa.nombre" type="text" placeholder="Ej: Mesa ventana" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100" />
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Capacidad (personas)</label>
            <input v-model="formMesa.capacidad" type="number" min="1" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100" />
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Zona</label>
            <select v-model="formMesa.id_zona" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100">
              <option value="">Sin zona</option>
              <option v-for="z in zonas" :key="z.id" :value="z.id">{{ z.nombre }}</option>
            </select>
          </div>

          <!-- 🔥 NUEVO: selector de comisionista -->
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Comisionista (opcional)</label>
            <select v-model="formMesa.id_comisionista" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100">
              <option value="">Sin comisionista</option>
              <option v-for="c in comisionistas" :key="c.id" :value="c.id">{{ c.nombre }}</option>
            </select>
            <p class="text-[11px] text-gray-400 mt-1">
              Se asignará automáticamente al abrir esta mesa.
            </p>
          </div>
        </div>
        <div class="px-6 py-4 bg-gray-50 border-t border-gray-100">
          <button @click="guardarMesa" :disabled="formMesa.processing" class="w-full py-3 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 text-white font-medium shadow-sm hover:shadow-md disabled:opacity-50">
            {{ formMesa.processing ? 'Guardando...' : (editandoMesa ? 'Actualizar' : 'Crear mesa') }}
          </button>
        </div>
      </div>
    </div>

    <!-- MODAL: Crear Zona -->
    <div v-if="showModalZona" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-4" @click.self="showModalZona = false">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
          <h2 class="text-lg font-bold">Nueva zona</h2>
          <button @click="showModalZona = false" class="text-gray-400 hover:text-gray-600">
            <i class="fas fa-times"></i>
          </button>
        </div>
        <div class="p-6 space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nombre *</label>
            <input v-model="formZona.nombre" type="text" placeholder="Ej: Terraza" class="w-full px-3 py-2 rounded-lg border border-gray-200 focus:border-emerald-400 focus:ring-2 focus:ring-emerald-100" />
            <p v-if="formZona.errors.nombre" class="text-xs text-rose-500 mt-1">{{ formZona.errors.nombre }}</p>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Color</label>
            <input v-model="formZona.color" type="color" class="w-full h-10 rounded-lg border border-gray-200" />
          </div>
        </div>
        <div class="px-6 py-4 bg-gray-50 border-t border-gray-100">
          <button @click="guardarZona" :disabled="formZona.processing" class="w-full py-3 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 text-white font-medium shadow-sm hover:shadow-md disabled:opacity-50">
            {{ formZona.processing ? 'Guardando...' : 'Crear zona' }}
          </button>
        </div>
      </div>
    </div>

    <!-- MODAL: Confirmar eliminar mesa -->
    <div v-if="mesaAEliminar" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="mesaAEliminar = null">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6">
        <h3 class="text-lg font-bold mb-2">¿Eliminar mesa {{ mesaAEliminar.numero }}?</h3>
        <p class="text-sm text-gray-500 mb-4">Solo se desactivará si está libre.</p>
        <div class="flex gap-2">
          <button @click="mesaAEliminar = null" class="flex-1 py-2 rounded-xl bg-gray-100 text-gray-700 font-medium">Cancelar</button>
          <button @click="eliminarMesa" class="flex-1 py-2 rounded-xl bg-rose-500 text-white font-medium">Eliminar</button>
        </div>
      </div>
    </div>

    <!-- MODAL: Confirmar eliminar zona -->
    <div v-if="zonaAEliminar" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="zonaAEliminar = null">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6">
        <h3 class="text-lg font-bold mb-2">¿Eliminar zona "{{ zonaAEliminar.nombre }}"?</h3>
        <p class="text-sm text-gray-500 mb-4">Solo se desactivará si no tiene mesas activas.</p>
        <div class="flex gap-2">
          <button @click="zonaAEliminar = null" class="flex-1 py-2 rounded-xl bg-gray-100 text-gray-700 font-medium">Cancelar</button>
          <button @click="eliminarZona" class="flex-1 py-2 rounded-xl bg-rose-500 text-white font-medium">Eliminar</button>
        </div>
      </div>
    </div>
  </div>
</template>