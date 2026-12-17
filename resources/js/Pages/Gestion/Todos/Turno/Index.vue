<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, computed, watch } from 'vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
  turnos: { type: Array, default: () => [] },
  sucursales: { type: Array, default: () => [] },
})

const mostrarModal = ref(false)
const editando = ref(null)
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

// 🔍 Autocomplete de sucursales
const busquedaSucursal = ref('')
const mostrarListaSucursales = ref(false)
const sucursalSeleccionadaObj = ref(null)

const sucursalesFiltradas = computed(() => {
  const q = busquedaSucursal.value.trim().toLowerCase()
  if (!q) return props.sucursales
  return props.sucursales.filter(s => {
    const nombre = `${s.nombre} ${s.numero ?? ''}`.toLowerCase()
    return nombre.includes(q)
  })
})

const seleccionarSucursal = (s) => {
  form.value.id_sucursal = s.id
  sucursalSeleccionadaObj.value = s
  busquedaSucursal.value = nombreSucursal(s)
  mostrarListaSucursales.value = false
}

const limpiarSucursal = () => {
  form.value.id_sucursal = ''
  sucursalSeleccionadaObj.value = null
  busquedaSucursal.value = ''
  mostrarListaSucursales.value = false
}

// Cuando cambia el texto, si no coincide exactamente con la seleccionada, limpiamos el ID
watch(busquedaSucursal, (val) => {
  if (!sucursalSeleccionadaObj.value) return
  const textoSeleccionada = nombreSucursal(sucursalSeleccionadaObj.value)
  if (val !== textoSeleccionada) {
    form.value.id_sucursal = ''
    sucursalSeleccionadaObj.value = null
  }
})

// Agrupar turnos por sucursal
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
  busquedaSucursal.value = ''
  sucursalSeleccionadaObj.value = null
  mostrarListaSucursales.value = false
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
  const suc = props.sucursales.find(s => s.id === Number(turno.id_sucursal))
  sucursalSeleccionadaObj.value = suc || null
  busquedaSucursal.value = suc ? nombreSucursal(suc) : ''
  mostrarListaSucursales.value = false
  error.value = ''
  mostrarModal.value = true
}

const cerrarModal = () => {
  mostrarModal.value = false
  editando.value = null
  error.value = ''
  mostrarListaSucursales.value = false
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
      nombre: form.value.nombre.trim().toUpperCase(), // 🔥 MAYÚSCULAS
      hora_inicio: form.value.hora_inicio || null,
      hora_fin: form.value.hora_fin || null,
      activo: form.value.activo,
    }

    if (editando.value) {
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
    <div class="min-h-screen bg-gray-100">
        <div class="py-4 px-3 sm:px-5 lg:px-6">
            <div class="max-w-4xl mx-auto">
                <!-- Header unificado -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
                    <div class="flex items-center gap-2">
                        <div class="w-10 h-10 bg-primary-100 rounded-xl flex items-center justify-center">
                            <i class="fas fa-clock text-primary-600 text-xl"></i>
                        </div>
                        <div>
                            <h1 class="text-xl font-bold text-gray-800">Turnos</h1>
                            <p class="text-xs text-gray-500">
                                Configura los turnos por sucursal. Solo las sucursales con turnos activos pedirán turno en el POS.
                            </p>
                        </div>
                    </div>
                    <button
                        @click="abrirCrear"
                        class="px-4 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm font-medium transition flex items-center gap-2"
                    >
                        <i class="fas fa-plus"></i>
                        Nuevo turno
                    </button>
                </div>

                <!-- Lista vacía -->
                <div v-if="turnosLocales.length === 0" class="bg-white rounded-xl shadow-sm p-10 text-center">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-primary-100 flex items-center justify-center">
                        <i class="fas fa-clock text-2xl text-primary-600"></i>
                    </div>
                    <h3 class="text-lg font-medium text-gray-700">No hay turnos configurados</h3>
                    <p class="text-sm text-gray-500 mt-1">
                        Crea el primer turno para una sucursal. Si una sucursal no tiene turnos, no pedirá turno en el POS.
                    </p>
                    <button
                        @click="abrirCrear"
                        class="mt-4 px-4 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm font-medium transition"
                    >
                        Crear primer turno
                    </button>
                </div>

                <!-- Turnos agrupados por sucursal -->
                <div v-else class="space-y-5">
                    <div
                        v-for="grupo in turnosPorSucursal"
                        :key="grupo.id_sucursal"
                        class="bg-white rounded-xl shadow-sm overflow-hidden"
                    >
                        <div class="px-5 py-3 border-b border-gray-100 bg-primary-50 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <i class="fas fa-store text-primary-600"></i>
                                <h2 class="font-semibold text-gray-800 text-sm">
                                    {{ grupo.sucursal_nombre }}
                                    <span v-if="grupo.sucursal_numero" class="text-xs text-gray-500">
                                        (N° {{ grupo.sucursal_numero }})
                                    </span>
                                </h2>
                            </div>
                            <span class="text-xs text-gray-500">
                                {{ grupo.turnos.length }} turno{{ grupo.turnos.length !== 1 ? 's' : '' }}
                            </span>
                        </div>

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
                                        <span class="font-medium text-gray-800 text-sm">{{ t.nombre }}</span>
                                        <span
                                            v-if="!t.activo"
                                            class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600"
                                        >
                                            Inactivo
                                        </span>
                                    </div>
                                    <div v-if="t.hora_inicio && t.hora_fin" class="text-xs text-gray-500 mt-0.5">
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
        </div>

        <!-- Modal -->
        <div
            v-if="mostrarModal"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            style="background-color: rgba(0,0,0,0.5);"
            @click.self="cerrarModal"
        >
            <div class="bg-white rounded-xl shadow-xl max-w-md w-full overflow-hidden">
                <div class="px-5 py-4 bg-primary-600">
                    <h2 class="text-base font-semibold text-white">
                        {{ editando ? 'Editar turno' : 'Nuevo turno' }}
                    </h2>
                </div>

                <div class="px-5 py-5 space-y-4">
                    <!-- 🔍 Sucursal con autocomplete -->
                    <div class="relative">
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            Sucursal <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                            <input
                                v-model="busquedaSucursal"
                                type="text"
                                placeholder="Buscar sucursal..."
                                @focus="mostrarListaSucursales = true"
                                @blur="setTimeout(() => mostrarListaSucursales = false, 200)"
                                class="w-full border rounded-lg px-3 py-2 text-sm pr-8 focus:ring-primary-500 focus:border-primary-500"
                            />
                            <button
                                v-if="busquedaSucursal"
                                type="button"
                                @click="limpiarSucursal"
                                class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                            >
                                <i class="fas fa-times text-xs"></i>
                            </button>
                        </div>

                        <!-- Dropdown -->
                        <div
                            v-if="mostrarListaSucursales && sucursalesFiltradas.length > 0"
                            class="absolute z-10 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-56 overflow-y-auto"
                        >
                            <button
                                v-for="s in sucursalesFiltradas"
                                :key="s.id"
                                type="button"
                                @mousedown.prevent="seleccionarSucursal(s)"
                                class="w-full text-left px-3 py-2 text-sm hover:bg-primary-50 flex items-center justify-between"
                                :class="{ 'bg-primary-50': form.id_sucursal === s.id }"
                            >
                                <span>{{ s.nombre }} <span v-if="s.numero" class="text-gray-400">(N° {{ s.numero }})</span></span>
                                <i v-if="form.id_sucursal === s.id" class="fas fa-check text-primary-600 text-xs"></i>
                            </button>
                        </div>
                        <p v-else-if="mostrarListaSucursales && busquedaSucursal && sucursalesFiltradas.length === 0" class="absolute z-10 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg px-3 py-2 text-xs text-gray-500">
                            No se encontraron sucursales
                        </p>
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
                            placeholder="Ej: TURNO 1 - MAÑANA"
                            @input="form.nombre = form.nombre.toUpperCase()"
                            class="w-full border rounded-lg px-3 py-2 text-sm uppercase focus:ring-primary-500 focus:border-primary-500"
                        />
                    </div>

                    <!-- Horas -->
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Hora inicio</label>
                            <input
                                v-model="form.hora_inicio"
                                type="time"
                                class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Hora fin</label>
                            <input
                                v-model="form.hora_fin"
                                type="time"
                                class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                            />
                        </div>
                    </div>
                    <p class="text-xs text-gray-400 -mt-2">
                        <i class="fas fa-info-circle mr-1"></i>
                        Opcional. Sirve para sugerir el turno según la hora actual en el POS.
                    </p>

                    <!-- Activo -->
                    <div v-if="editando" class="flex items-center gap-2">
                        <input
                            id="activo-check"
                            v-model="form.activo"
                            type="checkbox"
                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                        />
                        <label for="activo-check" class="text-sm text-gray-700">Turno activo</label>
                    </div>

                    <!-- Error -->
                    <div v-if="error" class="text-xs text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2">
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
                        class="px-4 py-2 bg-primary-600 hover:bg-primary-700 rounded-lg text-white text-sm font-medium transition disabled:opacity-50 flex items-center gap-2"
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