<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, computed } from 'vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
    sucursales: Array,
    sucursalSeleccionada: Number,
    fecha: String,
    tipoOperador: Number,
})

const sucursal = ref(props.sucursalSeleccionada || '')
const fecha = ref(props.fecha || new Date().toISOString().slice(0, 10))
const generando = ref(false)
const error = ref('')

// Modal
const mostrarModal = ref(false)
const modalTitulo = ref('')
const modalMensaje = ref('')
const modalTipo = ref('warning') // warning | error | info

const sucursalBloqueada = computed(() => props.tipoOperador === 11)

const abrirModal = (titulo, mensaje, tipo = 'warning') => {
    modalTitulo.value = titulo
    modalMensaje.value = mensaje
    modalTipo.value = tipo
    mostrarModal.value = true
}

const cerrarModal = () => {
    mostrarModal.value = false
}

const generarReporte = async () => {
    if (!sucursal.value) {
        error.value = 'Seleccione una sucursal'
        return
    }
    if (!fecha.value) {
        error.value = 'Seleccione una fecha'
        return
    }

    error.value = ''
    generando.value = true

    try {
        // 🔥 Verificar primero si hay datos
        const verifyUrl = `/gestion/impuestos/liquidacion-vendedor/verificar-sucursal?sucursal=${sucursal.value}&fecha=${fecha.value}`
        const response = await fetch(verifyUrl, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        })

        const data = await response.json()

        if (!data.success) {
            abrirModal('Error', data.message || 'No se pudo verificar la fecha', 'error')
            return
        }

        if (!data.hay_datos) {
            abrirModal(
                'Sin liquidaciones',
                `No hay liquidaciones cerradas para la fecha ${fecha.value}. Verifique que los vendedores hayan realizado el cierre.`,
                'warning'
            )
            return
        }

        // 🔥 Si hay datos, descargar el Excel
        const url = `/gestion/impuestos/liquidacion-vendedor/exportar-sucursal-excel?sucursal=${sucursal.value}&fecha=${fecha.value}`
        window.open(url, '_blank')
    } catch (e) {
        abrirModal('Error', 'Ocurrió un error al verificar los datos: ' + e.message, 'error')
    } finally {
        generando.value = false
    }
}
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <div class="py-4 px-3 sm:px-5 lg:px-6">
            <div class="max-w-2xl mx-auto">
                <!-- Cabecera -->
                <div class="flex items-center gap-2 mb-6">
                    <div class="w-10 h-10 bg-primary-100 rounded-xl flex items-center justify-center">
                        <i class="fas fa-file-excel text-primary-600 text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold text-gray-800">Liquidaciones por Sucursal</h1>
                        <p class="text-xs text-gray-500">
                            Informe consolidado de todos los vendedores por fecha
                        </p>
                    </div>
                </div>

                <!-- Card principal -->
                <div class="bg-white rounded-xl shadow-sm p-6">
                    <div class="space-y-5">
                        <!-- Sucursal -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Sucursal *
                            </label>
                            <select
                                v-model="sucursal"
                                :disabled="sucursalBloqueada"
                                class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                                :class="{ 'bg-gray-100': sucursalBloqueada }"
                            >
                                <option value="">Seleccione una sucursal</option>
                                <option v-for="s in sucursales" :key="s.id" :value="s.id">
                                    {{ s.nombre }}
                                </option>
                            </select>
                            <p v-if="sucursalBloqueada" class="text-xs text-gray-400 mt-1">
                                <i class="fas fa-lock mr-1"></i> Sucursal fijada por su perfil de usuario
                            </p>
                        </div>

                        <!-- Fecha -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Fecha de liquidación *
                            </label>
                            <input
                                type="date"
                                v-model="fecha"
                                class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-primary-500 focus:border-primary-500"
                            >
                            <p class="text-xs text-gray-400 mt-1">
                                <i class="fas fa-info-circle mr-1"></i>
                                Se incluirán todas las liquidaciones cerradas de ese día
                            </p>
                        </div>

                        <!-- Error -->
                        <div v-if="error" class="bg-red-50 border border-red-200 rounded-lg p-2">
                            <p class="text-red-600 text-xs">
                                <i class="fas fa-exclamation-triangle mr-1"></i> {{ error }}
                            </p>
                        </div>

                        <!-- Botón -->
                        <div class="flex justify-end pt-2">
                            <button
                                @click="generarReporte"
                                :disabled="generando || !sucursal || !fecha"
                                class="px-5 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm font-medium transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                            >
                                <i v-if="generando" class="fas fa-spinner fa-spin"></i>
                                <i v-else class="fas fa-file-excel"></i>
                                {{ generando ? 'Generando...' : 'Generar Informe Excel' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Info adicional -->
                <div class="mt-4 bg-blue-50 border border-blue-200 rounded-lg p-3">
                    <p class="text-xs text-blue-700">
                        <i class="fas fa-lightbulb mr-1"></i>
                        <strong>El informe incluye:</strong>
                        resumen por vendedor y tipo de pago, y resumen consolidado por concepto.
                    </p>
                </div>
            </div>
        </div>

        <!-- 🔥 MODAL -->
        <div
            v-if="mostrarModal"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            style="background-color: rgba(0,0,0,0.5);"
            @click.self="cerrarModal"
        >
            <div class="bg-white rounded-xl shadow-2xl max-w-md w-full overflow-hidden">
                <!-- Header -->
                <div
                    class="px-5 py-4 flex items-center gap-3"
                    :class="{
                        'bg-yellow-50': modalTipo === 'warning',
                        'bg-red-50': modalTipo === 'error',
                        'bg-blue-50': modalTipo === 'info',
                    }"
                >
                    <div
                        class="w-10 h-10 rounded-full flex items-center justify-center"
                        :class="{
                            'bg-yellow-100 text-yellow-600': modalTipo === 'warning',
                            'bg-red-100 text-red-600': modalTipo === 'error',
                            'bg-blue-100 text-blue-600': modalTipo === 'info',
                        }"
                    >
                        <i v-if="modalTipo === 'warning'" class="fas fa-exclamation-triangle"></i>
                        <i v-else-if="modalTipo === 'error'" class="fas fa-times-circle"></i>
                        <i v-else class="fas fa-info-circle"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800">{{ modalTitulo }}</h3>
                </div>

                <!-- Body -->
                <div class="px-5 py-4">
                    <p class="text-sm text-gray-600">{{ modalMensaje }}</p>
                </div>

                <!-- Footer -->
                <div class="px-5 py-3 bg-gray-50 flex justify-end">
                    <button
                        @click="cerrarModal"
                        class="px-4 py-2 bg-gray-600 hover:bg-gray-700 text-white rounded-lg text-sm font-medium transition"
                    >
                        Entendido
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>