<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
    importaciones: { type: Array, default: () => [] },
    sucursalNombre: { type: String, default: '' },
    turnoNombre: { type: String, default: '' },
})

const formatFecha = (f) => {
    if (!f) return ''
    const d = new Date(f)
    return d.toLocaleDateString('es-BO', { day: '2-digit', month: '2-digit', year: 'numeric' }) +
           ' ' + d.toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit' })
}

const formatMonto = (m) => {
    return Number(m || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const reimprimirPdf = (imp) => {
    const params = new URLSearchParams({
        archivo: imp.archivo,
        fecha_importacion: imp.fecha_importacion,
    })
    window.open(`/gestion/impuestos/mis-importaciones-externas/recibo-pdf?${params.toString()}`, '_blank')
}

const reimprimirExcel = (imp) => {
    const params = new URLSearchParams({
        archivo: imp.archivo,
        fecha_importacion: imp.fecha_importacion,
    })
    window.open(`/gestion/impuestos/mis-importaciones-externas/revision-excel?${params.toString()}`, '_blank')
}
</script>

<template>
    <div class="min-h-screen bg-gray-100">
        <div class="py-4 px-3 sm:px-5 lg:px-6">
            <div class="max-w-6xl mx-auto">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
                    <div class="flex items-center gap-2">
                        <div class="w-10 h-10 bg-primary-100 rounded-xl flex items-center justify-center">
                            <i class="fas fa-history text-primary-600 text-xl"></i>
                        </div>
                        <div>
                            <h1 class="text-xl font-bold text-gray-800">Mis Importaciones Externas</h1>
                            <p class="text-xs text-gray-500">
                                Historial de importaciones que realizaste · Reimprime PDF y Excel
                            </p>
                        </div>
                    </div>
                    <a
                        href="/gestion/impuestos/ventas-externas-importacion"
                        class="px-4 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm font-medium transition flex items-center gap-2 justify-center"
                    >
                        <i class="fas fa-file-import"></i>
                        Importar nuevo
                    </a>
                </div>

                <div class="bg-white rounded-xl shadow-sm p-4 mb-5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                        <div>
                            <span class="text-gray-500">Sucursal:</span>
                            <span class="font-medium text-gray-800 ml-1">{{ sucursalNombre || 'No definida' }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500">Turno actual:</span>
                            <span class="font-medium text-gray-800 ml-1">{{ turnoNombre || 'No aplica' }}</span>
                        </div>
                    </div>
                </div>

                <div v-if="importaciones.length === 0" class="bg-white rounded-xl shadow-sm p-10 text-center">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-primary-100 flex items-center justify-center">
                        <i class="fas fa-file-import text-2xl text-primary-600"></i>
                    </div>
                    <h3 class="text-lg font-medium text-gray-700">No has hecho importaciones aún</h3>
                    <p class="text-sm text-gray-500 mt-1">
                        Cuando importes un Excel de ventas externas, aparecerá aquí
                    </p>
                    <a
                        href="/gestion/impuestos/ventas-externas-importacion"
                        class="inline-flex items-center gap-2 mt-4 px-5 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm font-medium transition"
                    >
                        <i class="fas fa-file-import"></i>
                        Ir a importar
                    </a>
                </div>

                <div v-else class="space-y-3">
                    <div
                        v-for="(imp, idx) in importaciones"
                        :key="idx"
                        class="bg-white rounded-xl shadow-sm overflow-hidden p-5"
                    >
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-3">
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-semibold text-gray-800 truncate">
                                    <i class="fas fa-file-excel text-emerald-600 mr-1"></i>
                                    {{ imp.archivo }}
                                </p>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    <i class="far fa-calendar mr-1"></i>
                                    {{ formatFecha(imp.fecha_importacion) }}
                                    <span v-if="imp.turno_nombre"> · Turno: {{ imp.turno_nombre }}</span>
                                </p>
                            </div>
                            <div class="flex gap-2">
                                <button
                                    @click="reimprimirPdf(imp)"
                                    class="px-3 py-1.5 text-xs rounded-lg border border-red-600 text-red-600 hover:bg-red-50 transition flex items-center gap-1"
                                >
                                    <i class="fas fa-file-pdf"></i>
                                    Reimprimir PDF
                                </button>
                                <button
                                    @click="reimprimirExcel(imp)"
                                    class="px-3 py-1.5 text-xs rounded-lg border border-emerald-600 text-emerald-600 hover:bg-emerald-50 transition flex items-center gap-1"
                                >
                                    <i class="fas fa-file-excel"></i>
                                    Re-descargar Excel
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-3">
                            <div class="bg-gray-50 rounded-lg p-2">
                                <p class="text-xs text-gray-500">Registros</p>
                                <p class="text-sm font-medium text-gray-800 mt-0.5">
                                    {{ imp.total_registros.toLocaleString('es-BO') }}
                                </p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-2">
                                <p class="text-xs text-gray-500">Unidades</p>
                                <p class="text-sm font-medium text-gray-800 mt-0.5">
                                    {{ imp.total_unidades.toLocaleString('es-BO', { maximumFractionDigits: 0 }) }}
                                </p>
                            </div>
                            <div class="bg-gray-50 rounded-lg p-2">
                                <p class="text-xs text-gray-500">Monto</p>
                                <p class="text-sm font-medium text-gray-800 mt-0.5">
                                    Bs {{ formatMonto(imp.total_monto) }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>