<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { ref, computed } from 'vue'
import axios from 'axios'

defineOptions({ layout: AppLayout })

const props = defineProps({
    contexto: { type: Object, default: () => ({}) },
    sucursalUsaTurnos: { type: Boolean, default: false },
    faltaTurno: { type: Boolean, default: false },
    importacionesRecientes: { type: Array, default: () => [] },
})

const archivo = ref(null)
const importando = ref(false)
const progreso = ref(0)
const fase = ref('')
const error = ref('')
const resultado = ref(null)
const recientes = ref([...props.importacionesRecientes])

const nombreArchivo = computed(() => archivo.value?.name ?? '')

const onFileChange = (e) => {
    const f = e.target.files[0]
    if (!f) return
    archivo.value = f
    error.value = ''
    resultado.value = null
    progreso.value = 0
    fase.value = ''
}

const limpiarArchivo = () => {
    archivo.value = null
    const input = document.getElementById('archivo-input')
    if (input) input.value = ''
}

const importar = async () => {
    if (!archivo.value) { error.value = 'Seleccione un archivo Excel'; return }
    if (props.faltaTurno) { error.value = 'Debes seleccionar un turno en el contexto'; return }

    error.value = ''
    resultado.value = null
    importando.value = true
    progreso.value = 0
    fase.value = 'Preparando archivo...'

    try {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        const formData = new FormData()
        formData.append('archivo', archivo.value)
        formData.append('_token', token)

        const { data } = await axios.post('/gestion/impuestos/ventas-externas-importacion/importar', formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
            onUploadProgress: (e) => {
                if (e.total) {
                    progreso.value = Math.min(30, Math.round((e.loaded / e.total) * 30))
                    fase.value = 'Subiendo archivo...'
                }
            },
        })

        fase.value = 'Procesando...'
        for (let i = progreso.value; i <= 100; i += 10) {
            progreso.value = i
            await new Promise(r => setTimeout(r, 60))
        }

        resultado.value = data
        if (data.success) {
            const nombreSubido = archivo.value?.name
            if (nombreSubido) {
                const existenteIdx = recientes.value.findIndex(r => r.ArchivoOrigen === nombreSubido)
                if (existenteIdx !== -1) {
                    recientes.value[existenteIdx].total_registros = 
                        (parseInt(recientes.value[existenteIdx].total_registros) || 0) + (data.insertados || 0)
                } else {
                    recientes.value.unshift({
                        ArchivoOrigen: nombreSubido,
                        total_registros: data.insertados || 0,
                        fecha_importacion: new Date().toISOString(),
                    })
                }

                const urlRecibo = `/gestion/impuestos/ventas-externas-importacion/recibo?archivo=${encodeURIComponent(nombreSubido)}`
                window.open(urlRecibo, '_blank')
            }
            limpiarArchivo()
        } else {
            error.value = data.error || 'Error al importar'
        }
    } catch (e) {
        console.error(e)
        error.value = e.response?.data?.error || e.response?.data?.message || 'Error al importar el archivo'
    } finally {
        importando.value = false
    }
}
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <div class="py-4 px-3 sm:px-5 lg:px-6">
            <div class="max-w-4xl mx-auto">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
                    <div class="flex items-center gap-2">
                        <div class="w-10 h-10 bg-primary-100 rounded-xl flex items-center justify-center">
                            <i class="fas fa-file-import text-primary-600 text-xl"></i>
                        </div>
                        <div>
                            <h1 class="text-xl font-bold text-gray-800">Importar Ventas Externas</h1>
                            <p class="text-xs text-gray-500">Sube el Excel de ventas facturadas de otro sistema</p>
                        </div>
                    </div>
                    <a
                        href="/gestion/impuestos/mis-importaciones-externas"
                        class="px-4 py-2 border border-primary-600 text-primary-600 hover:bg-primary-50 rounded-lg text-sm font-medium transition flex items-center gap-2 justify-center"
                    >
                        <i class="fas fa-history"></i>
                        Ver mis importaciones
                    </a>
                </div>

                <div v-if="faltaTurno" class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-5">
                    <p class="text-amber-800 text-sm">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        Esta sucursal usa turnos, pero no tienes un turno seleccionado en tu sesión.
                    </p>
                    <p class="text-amber-700 text-xs mt-1">
                        Cierra sesión, vuelve a entrar y selecciona un turno en el contexto.
                    </p>
                </div>

                <div class="bg-white rounded-xl shadow-sm p-5 mb-5">
                    <h2 class="text-sm font-semibold text-gray-700 mb-3">
                        <i class="fas fa-info-circle text-primary-600 mr-1"></i>
                        Contexto actual (se aplicará a todas las filas importadas)
                    </h2>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="bg-gray-50 rounded-lg p-3">
                            <p class="text-xs text-gray-500">Empresa</p>
                            <p class="text-sm font-medium text-gray-800 mt-0.5">
                                {{ contexto.empresa_nombre || 'No definida' }}
                            </p>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3">
                            <p class="text-xs text-gray-500">Sucursal</p>
                            <p class="text-sm font-medium text-gray-800 mt-0.5">
                                {{ contexto.sucursal_nombre || 'No definida' }}
                            </p>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3">
                            <p class="text-xs text-gray-500">Turno</p>
                            <p class="text-sm font-medium text-gray-800 mt-0.5">
                                <span v-if="contexto.turno_nombre">{{ contexto.turno_nombre }}</span>
                                <span v-else-if="sucursalUsaTurnos" class="text-amber-600">Falta seleccionar</span>
                                <span v-else class="text-gray-400 italic">No aplica</span>
                            </p>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm p-6 mb-5">
                    <div class="space-y-5">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Archivo Excel *</label>
                            <div class="flex items-center gap-2">
                                <input
                                    id="archivo-input"
                                    type="file"
                                    accept=".xlsx,.xls,.csv"
                                    @change="onFileChange"
                                    class="hidden"
                                    :disabled="importando"
                                />
                                <label
                                    for="archivo-input"
                                    class="px-4 py-2 border border-primary-600 text-primary-600 rounded-lg text-sm font-medium cursor-pointer hover:bg-primary-50 transition flex items-center gap-2"
                                    :class="{ 'opacity-50 pointer-events-none': importando }"
                                >
                                    <i class="fas fa-upload"></i>
                                    Seleccionar archivo
                                </label>
                                <span v-if="nombreArchivo" class="text-sm text-gray-700 truncate flex-1">
                                    <i class="fas fa-file-excel text-emerald-600 mr-1"></i>
                                    {{ nombreArchivo }}
                                </span>
                                <button
                                    v-if="nombreArchivo && !importando"
                                    @click="limpiarArchivo"
                                    class="text-xs text-red-500 hover:text-red-700"
                                >
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <p class="text-xs text-gray-400 mt-1">
                                Formatos: .xlsx, .xls, .csv — máx 20 MB. Los registros duplicados se omiten automáticamente.
                            </p>
                        </div>

                        <div v-if="importando || progreso > 0" class="space-y-2">
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-gray-600 font-medium">{{ fase }}</span>
                                <span class="text-gray-500">{{ progreso }}%</span>
                            </div>
                            <div class="w-full h-2 bg-gray-200 rounded-full overflow-hidden">
                                <div
                                    class="h-full bg-primary-600 transition-all duration-300 rounded-full"
                                    :style="{ width: progreso + '%' }"
                                ></div>
                            </div>
                        </div>

                        <div v-if="error" class="bg-red-50 border border-red-200 rounded-lg p-2">
                            <p class="text-red-600 text-xs">{{ error }}</p>
                        </div>

                        <div v-if="resultado && resultado.success" class="bg-emerald-50 border border-emerald-200 rounded-lg p-3">
                            <p class="text-emerald-700 text-sm font-medium">
                                <i class="fas fa-check-circle mr-1"></i>
                                {{ resultado.mensaje }}
                            </p>
                            <p class="text-xs text-emerald-600 mt-1">
                                Insertados: {{ resultado.insertados }}
                                <span v-if="resultado.duplicados > 0"> · Duplicados: {{ resultado.duplicados }}</span>
                                <span v-if="resultado.omitidos > 0"> · Vacías: {{ resultado.omitidos }}</span>
                                <span v-if="resultado.encontrados > 0" class="text-emerald-700 font-semibold"> · Encontrados: {{ resultado.encontrados }}</span>
                                <span v-if="resultado.no_encontrados > 0" class="text-amber-700 font-semibold"> · Sin mapeo: {{ resultado.no_encontrados }}</span>
                                <span v-if="resultado.desglosados > 0" class="text-blue-700 font-semibold"> · Desglosados: {{ resultado.desglosados }}</span>
                                <span v-if="resultado.filtrados > 0" class="text-orange-700 font-semibold"> · Descartados por filtro: {{ resultado.filtrados }}</span>
                                <span v-if="resultado.turno"> · Turno: {{ resultado.turno }}</span>
                            </p>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <a
                                href="/gestion/impuestos/ventas-externas-importacion/descargar-revision"
                                target="_blank"
                                class="px-5 py-2 border border-emerald-600 text-emerald-600 hover:bg-emerald-50 rounded-lg text-sm font-medium transition flex items-center gap-2"
                            >
                                <i class="fas fa-file-excel"></i>
                                Descargar revisión de códigos
                            </a>
                            <button
                                @click="importar"
                                :disabled="importando || !archivo || faltaTurno"
                                class="px-5 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm font-medium transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                            >
                                <i v-if="importando" class="fas fa-spinner fa-spin"></i>
                                <i v-else class="fas fa-file-import"></i>
                                {{ importando ? 'Importando...' : 'Importar' }}
                            </button>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                    <div class="px-5 py-3 border-b border-gray-100 bg-primary-50 flex items-center justify-between">
                        <h2 class="font-semibold text-gray-800 text-sm">
                            <i class="fas fa-history text-primary-600 mr-1"></i>
                            Importaciones recientes (esta sucursal)
                        </h2>
                    </div>
                    <div v-if="recientes.length === 0" class="p-6 text-center text-sm text-gray-500">
                        No hay importaciones recientes
                    </div>
                    <div v-else class="divide-y divide-gray-100">
                        <div
                            v-for="r in recientes"
                            :key="r.ArchivoOrigen"
                            class="px-5 py-3 flex items-center gap-3"
                        >
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-gray-800 truncate">
                                    <i class="fas fa-file-excel text-emerald-600 mr-1"></i>
                                    {{ r.ArchivoOrigen }}
                                </p>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    {{ r.total_registros }} registros
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>