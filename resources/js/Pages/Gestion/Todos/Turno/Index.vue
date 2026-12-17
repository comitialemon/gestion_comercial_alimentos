<script setup>
import { ref, computed } from 'vue'
import axios from 'axios'

const props = defineProps({
  turnos: { type: Array, default: () => [] },
  sucursales: { type: Array, default: () => [] },
})

// Estado del modal
const mostrarModal = ref(false)
const editando = ref(null) // null = crear, objeto = editar
const guardando = ref(false)
const error = ref('')

const form = ref({
  id_sucursal: '',
  nombre: '',
  hora_inicio: '',
  hora_fin: '',
  activo: true,
})

const turnosLocales = ref([...props.turnos])

// Agrupar turnos por sucursal para mostrar
const turnosPorSucursal = computed(() => {
  const grupos = {}
  turnosLocales.value.forEach(t => {
    const key = t.id_sucursal
    if (!grupos[key]) {
      grupos[key] = {
        id_sucursal: t.id_sucursal,
        sucursal_nombre: t.sucursal_nombre,
        sucursal_numero: t.sucursal_numero,
        turnos: [],
      }
    }
    grupos[key].turnos.push(t)
  })
  return Object.values(grupos)
})

const abrirCrear = () => {
  editando.value = null
  form.value = {
    id_sucursal: '',
    nombre: '',
    hora_inicio: '',
    hora_fin: '',
    activo: true,
  }
  error.value = ''
  mostrarModal.value = true
}

const abrirEditar = (turno) => {
  editando.value = turno
  form.value = {
    id_sucursal: turno.id_sucursal,
    nombre: turno.nombre,
    hora_inicio: turno.hora_inicio ?? '',
    hora_fin: turno.hora_fin ?? '',
    activo: turno.activo,
  }
  error.value = ''
  mostrarModal.value = true
}

const cerrarModal = () => {
  mostrarModal.value = false
  editando.value = null
  error.value = ''
}

const guardar = async () => {
  if (!form.value.id_sucursal || !form.value.nombre.trim()) {
    error.value = 'Sucursal y nombre son obligatorios'
    return
  }

  if (guardando.value) return
  guardando.value = true
  error.value = ''

  try {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')

    const payload = {
      _token: token,
      id_sucursal: form.value.id_sucursal,
      nombre: form.value.nombre.trim(),
      hora_inicio: form.value.hora_inicio || null,
      hora_fin: form.value.hora_fin || null,
      activo: form.value.activo,
    }

    if (editando.value) {
      // Actualizar
      await axios.put(`/gestion/todos/turno/${editando.value.id}`, payload)

      const idx = turnosLocales.value.findIndex(t => t.id === editando.value.id)
      if (idx !== -1) {
        const sucursal = props.sucursales.find(s => s.id === Number(payload.id_sucursal))
        turnosLocales.value[idx] = {
          ...turnosLocales.value[idx],
          id_sucursal: Number(payload.id_sucursal),
          sucursal_nombre: sucursal?.nombre ?? turnosLocales.value[idx].sucursal_nombre,
          sucursal_numero: sucursal?.numero ?? turnosLocales.value[idx].sucursal_numero,
          nombre: payload.nombre,
          hora_inicio: payload.hora_inicio,
          hora_fin: payload.hora_fin,
          activo: payload.activo,
        }
      }
    } else {
      // Crear
      const response = await axios.post('/gestion/todos/turno', payload)
      const t = response.data.turno
      const sucursal = props.sucursales.find(s => s.id === Number(payload.id_sucursal))

      turnosLocales.value.push({
        id: t.id,
        id_sucursal: t.id_sucursal,
        sucursal_nombre: sucursal?.nombre ?? '',
        sucursal_numero: sucursal?.numero ?? '',
        nombre: t.nombre,
        hora_inicio: t.hora_inicio,
        hora_fin: t.hora_fin,
        activo: t.activo,
      })
    }

    cerrarModal()
  } catch (e) {
    console.error('Error guardando turno:', e)
    if (e.response?.status === 419) {
      window.location.reload()
    } else {
      error.value = e.response?.data?.error || e.response?.data?.message || 'Error al guardar'
    }
  } finally {
    guardando.value = false
  }
}

const eliminar = async (turno) => {
  if (!confirm(`¿Eliminar el turno "${turno.nombre}"? Esta acción no se puede deshacer.`)) return

  try {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
    await axios.delete(`/gestion/todos/turno/${turno.id}`, {
      data: { _token: token },
    })
    turnosLocales.value = turnosLocales.value.filter(t => t.id !== turno.id)
  } catch (e) {
    console.error('Error eliminando turno:', e)
    alert(e.response?.data?.error || 'Error al eliminar el turno')
  }
}

const toggleActivo = async (turno) => {
  try {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
    const nuevoEstado = !turno.activo

    await axios.put(`/gestion/todos/turno/${turno.id}`, {
      _token: token,
      id_sucursal: turno.id_sucursal,
      nombre: turno.nombre,
      hora_inicio: turno.hora_inicio,
      hora_fin: turno.hora_fin,
      activo: nuevoEstado,
    })

    turno.activo = nuevoEstado
  } catch (e) {
    console.error('Error cambiando estado:', e)
    alert(e.response?.data?.error || 'Error al cambiar el estado')
  }
}

const nombreSucursal = (s) => {
  return `${s.nombre}${s.numero ? ' (N° ' + s.numero + ')' : ''}`
}
</script>

<template>
  <div class="min-h-screen bg-gray-50 p-4 sm:p-6">
    <div class="max-w-6xl mx-auto">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
        <div>
          <h1 class="text-2xl font-bold text-gray-800">Turnos</h1>
          <p class="text-sm text-gray-500 mt-1">
            Configura los turnos por sucursal. Solo las sucursales con turnos activos pedirán turno en el POS.
          </p>
        </div>
        <button
          @click="abrirCrear"
          class="px-4 py-2.5 rounded-lg text-white font-medium shadow-md transition flex items-center gap-2"
          style="background-color: #25b8f5;"
        >
          <i class="fas fa-plus"></i>
          Nuevo turno
        </button>
      </div>

      <!-- Lista vacía -->
      <div v-if="turnosLocales.length === 0" class="bg-white rounded-2xl shadow-sm p-10 text-center">
        <div class="w-16 h-16 mx-auto mb-4 rounded-full flex items-center justify-center" style="background-color: #e6f7fe;">
          <i class="fas fa-clock text-2xl" style="color: #25b8f5;"></i>
        </div>
        <h3 class="text-lg font-medium text-gray-700">No hay turnos configurados</h3>
        <p class="text-sm text-gray-500 mt-1">
          Crea el primer turno para una sucursal. Si una sucursal no tiene turnos, no pedirá turno en el POS.
        </p>
        <button
          @click="abrirCrear"
          class="mt-4 px-4 py-2 rounded-lg text-white font-medium"
          style="background-color: #25b8f5;"
        >
          Crear primer turno
        </button>
      </div>

      <!-- Turnos agrupados por sucursal -->
      <div v-else class="space-y-6">
        <div
          v-for="grupo in turnosPorSucursal"
          :key="grupo.id_sucursal"
          class="bg-white rounded-2xl shadow-sm overflow-hidden"
        >
          <!-- Header de sucursal -->
          <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between" style="background-color: #f0f9ff;">
            <div class="flex items-center gap-2">
              <i class="fas fa-store" style="color: #25b8f5;"></i>
              <h2 class="font-semibold text-gray-800">
                {{ grupo.sucursal_nombre }}
                <span v-if="grupo.sucursal_numero" class="text-sm text-gray-500">
                  (N° {{ grupo.sucursal_numero }})
                </span>
              </h2>
            </div>
            <span class="text-xs text-gray-500">
              {{ grupo.turnos.length }} turno{{ grupo.turnos.length !== 1 ? 's' : '' }}
            </span>
          </div>

          <!-- Turnos -->
          <div class="divide-y divide-gray-100">
            <div
              v-for="t in grupo.turnos"
              :key="t.id"
              class="px-5 py-3 flex flex-col sm:flex-row sm:items-center gap-3"
            >
              <div class="flex-1">
                <div class="flex items-center gap-2">
                  <span
                    class="w-2 h-2 rounded-full"
                    :class="t.activo ? 'bg-emerald-500' : 'bg-gray-300'"
                  ></span>
                  <span class="font-medium text-gray-800">{{ t.nombre }}</span>
                  <span
                    v-if="!t.activo"
                    class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600"
                  >
                    Inactivo
                  </span>
                </div>
                <div v-if="t.hora_inicio && t.hora_fin" class="text-sm text-gray-500 mt-0.5">
                  <i class="far fa-clock mr-1"></i>
                  {{ t.hora_inicio }} a {{ t.hora_fin }}
                </div>
              </div>

              <div class="flex items-center gap-2">
                <button
                  @click="toggleActivo(t)"
                  class="px-3 py-1.5 text-xs rounded-lg border transition"
                  :class="t.activo
                    ? 'border-gray-300 text-gray-600 hover:bg-gray-50'
                    : 'border-emerald-300 text-emerald-600 hover:bg-emerald-50'"
                >
                  {{ t.activo ? 'Desactivar' : 'Activar' }}
                </button>
                <button
                  @click="abrirEditar(t)"
                  class="px-3 py-1.5 text-xs rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50 transition"
                >
                  <i class="fas fa-edit"></i>
                </button>
                <button
                  @click="eliminar(t)"
                  class="px-3 py-1.5 text-xs rounded-lg border border-red-300 text-red-600 hover:bg-red-50 transition"
                >
                  <i class="fas fa-trash"></i>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal -->
    <div
      v-if="mostrarModal"
      class="fixed inset-0 z-50 flex items-center justify-center p-4"
      style="background-color: rgba(0,0,0,0.5);"
      @click.self="cerrarModal"
    >
      <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden">
        <div class="px-5 py-4" style="background-color: #25b8f5;">
          <h2 class="text-lg font-semibold text-white">
            {{ editando ? 'Editar turno' : 'Nuevo turno' }}
          </h2>
        </div>

        <div class="px-5 py-5 space-y-4">
          <!-- Sucursal -->
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">
              Sucursal <span class="text-red-500">*</span>
            </label>
            <select
              v-model="form.id_sucursal"
              class="w-full rounded-lg border-gray-300 focus:ring-2 focus:ring-[#25b8f5] focus:border-[#25b8f5] py-2 px-3 text-sm"
            >
              <option value="" disabled>Selecciona una sucursal</option>
              <option v-for="s in props.sucursales" :key="s.id" :value="s.id">
                {{ nombreSucursal(s) }}
              </option>
            </select>
          </div>

          <!-- Nombre -->
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">
              Nombre del turno <span class="text-red-500">*</span>
            </label>
            <input
              v-model="form.nombre"
              type="text"
              maxlength="50"
              placeholder="Ej: Turno 1 - Mañana"
              class="w-full rounded-lg border-gray-300 focus:ring-2 focus:ring-[#25b8f5] focus:border-[#25b8f5] py-2 px-3 text-sm"
            />
          </div>

          <!-- Horas -->
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">
                Hora inicio
              </label>
              <input
                v-model="form.hora_inicio"
                type="time"
                class="w-full rounded-lg border-gray-300 focus:ring-2 focus:ring-[#25b8f5] focus:border-[#25b8f5] py-2 px-3 text-sm"
              />
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">
                Hora fin
              </label>
              <input
                v-model="form.hora_fin"
                type="time"
                class="w-full rounded-lg border-gray-300 focus:ring-2 focus:ring-[#25b8f5] focus:border-[#25b8f5] py-2 px-3 text-sm"
              />
            </div>
          </div>
          <p class="text-xs text-gray-500 -mt-2">
            <i class="fas fa-info-circle mr-1"></i>
            Opcional. Sirve para sugerir el turno según la hora actual en el POS.
          </p>

          <!-- Activo -->
          <div v-if="editando" class="flex items-center gap-2">
            <input
              id="activo-check"
              v-model="form.activo"
              type="checkbox"
              class="rounded border-gray-300 text-[#25b8f5] focus:ring-[#25b8f5]"
            />
            <label for="activo-check" class="text-sm text-gray-700">
              Turno activo
            </label>
          </div>

          <!-- Error -->
          <div v-if="error" class="text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2">
            {{ error }}
          </div>
        </div>

        <div class="px-5 py-4 bg-gray-50 flex justify-end gap-2">
          <button
            @click="cerrarModal"
            :disabled="guardando"
            class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm font-medium hover:bg-gray-100 transition disabled:opacity-50"
          >
            Cancelar
          </button>
          <button
            @click="guardar"
            :disabled="guardando"
            class="px-4 py-2 rounded-lg text-white text-sm font-medium shadow-md transition disabled:opacity-50 flex items-center gap-2"
            style="background-color: #25b8f5;"
          >
            <i v-if="guardando" class="fas fa-spinner fa-spin"></i>
            <i v-else class="fas fa-save"></i>
            {{ guardando ? 'Guardando...' : 'Guardar' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>