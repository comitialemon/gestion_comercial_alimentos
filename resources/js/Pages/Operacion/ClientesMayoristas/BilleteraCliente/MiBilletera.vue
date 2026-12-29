<script setup>
import { computed, inject, ref, onUnmounted } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import { useBilletera } from '@/Composables/useBilletera'

defineOptions({ layout: AppLayout })

const toast = inject('toast')
const page = usePage()
const { consultarSaldo } = useBilletera()

const props = defineProps({
    billetera: { type: Object, default: null },
    movimientos: { type: Object, default: null },
})

// ============================================================
// RECARGA QR
// ============================================================
const mostrarModalRecarga = ref(false)
const montoRecarga = ref('')
const generandoQR = ref(false)
const recargaActiva = ref(null)
const estadoRecarga = ref('PENDIENTE')
const segundosRestantes = ref(0)
const errorRecarga = ref(null)
let pollingInterval = null
let countdownInterval = null

const montosRapidos = [50, 100, 200, 500]

const abrirModalRecarga = () => {
    if (!estaActiva.value) {
        toast?.warning?.('Tu billetera está inactiva. Contacta al encargado.')
        return
    }
    mostrarModalRecarga.value = true
    montoRecarga.value = ''
    recargaActiva.value = null
    estadoRecarga.value = 'PENDIENTE'
    segundosRestantes.value = 0
    errorRecarga.value = null
}

const cerrarModalRecarga = () => {
    detenerPolling()
    mostrarModalRecarga.value = false
    recargaActiva.value = null
    montoRecarga.value = ''
    estadoRecarga.value = 'PENDIENTE'
}

const setMontoRapido = (m) => { montoRecarga.value = String(m) }

const generarQR = async () => {
    const monto = parseFloat(montoRecarga.value)
    if (!monto || monto < 1) {
        errorRecarga.value = 'Ingresa un monto válido (mínimo Bs. 1)'
        return
    }
    if (monto > 11810) {
        errorRecarga.value = 'El monto máximo es Bs. 11.810'
        return
    }

    generandoQR.value = true
    errorRecarga.value = null

    try {
        const url = '/operacion/pedidos/clientes-mayoristas/mi-billetera/recarga-qr/generar'
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ Monto: monto }),
        })
        const data = await res.json()

        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Error al generar QR')
        }

        recargaActiva.value = data.recarga
        estadoRecarga.value = 'PENDIENTE'
        segundosRestantes.value = data.recarga.ExpiraEnSegundos ?? 900
        iniciarPolling()
    } catch (e) {
        errorRecarga.value = e.message
    } finally {
        generandoQR.value = false
    }
}

const iniciarPolling = () => {
    detenerPolling()
    countdownInterval = setInterval(() => {
        if (segundosRestantes.value > 0) segundosRestantes.value--
        if (segundosRestantes.value === 0 && estadoRecarga.value === 'PENDIENTE') {
            estadoRecarga.value = 'EXPIRADO'
            detenerPolling()
        }
    }, 1000)

    pollingInterval = setInterval(async () => {
        if (!recargaActiva.value || estadoRecarga.value !== 'PENDIENTE') return
        try {
            const url = `/operacion/pedidos/clientes-mayoristas/mi-billetera/recarga-qr/${recargaActiva.value.IdRecarga}/estado`
            const res = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
            const data = await res.json()
            if (data.success && data.estado === 'PAGADO') {
                estadoRecarga.value = 'PAGADO'
                detenerPolling()
                consultarSaldo?.()
                toast?.success?.('¡Recarga exitosa! Saldo acreditado.')
                setTimeout(() => cerrarModalRecarga(), 3000)
            } else if (data.estado === 'EXPIRADO' || data.estado === 'ANULADO') {
                estadoRecarga.value = data.estado
                detenerPolling()
            } else if (data.segundos_restantes !== undefined) {
                segundosRestantes.value = data.segundos_restantes
            }
        } catch (e) { /* silencioso */ }
    }, 5000)
}

const detenerPolling = () => {
    if (pollingInterval) { clearInterval(pollingInterval); pollingInterval = null }
    if (countdownInterval) { clearInterval(countdownInterval); countdownInterval = null }
}

const cancelarRecarga = async () => {
    if (!recargaActiva.value) return
    try {
        const url = `/operacion/pedidos/clientes-mayoristas/mi-billetera/recarga-qr/${recargaActiva.value.IdRecarga}/cancelar`
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content
        await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        })
        toast?.info?.('QR cancelado.')
    } catch (e) { /* silencioso */ }
    detenerPolling()
    cerrarModalRecarga()
}

const tiempoFormateado = computed(() => {
    const m = Math.floor(segundosRestantes.value / 60)
    const s = segundosRestantes.value % 60
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
})

onUnmounted(() => detenerPolling())

// ============================================================
// ACTUALIZAR (saldo + historial)
// ============================================================
const actualizando = ref(false)

const actualizarDatos = async () => {
    if (actualizando.value) return
    actualizando.value = true
    try {
        await new Promise((resolve) => {
            router.reload({
                only: ['billetera', 'movimientos'],
                preserveScroll: true,
                preserveState: true,
                onFinish: () => resolve(),
            })
        })
        try { await consultarSaldo?.() } catch (_) {}
        toast?.success?.('Datos actualizados')
    } catch (e) {
        toast?.error?.('No se pudo actualizar')
    } finally {
        actualizando.value = false
    }
}

// ============================================================
// RESTO
// ============================================================
const tieneBilletera = computed(() => props.billetera !== null)
const estaActiva = computed(() => props.billetera?.ActivoInactivo === 0)
const saldoFormateado = computed(() => {
    const s = parseFloat(props.billetera?.SaldoActual || 0)
    return s.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
})

// 🔥 NUEVO: deuda formateada
const deudaFormateada = computed(() => {
    const d = parseFloat(props.billetera?.DeudaPendiente || 0)
    return d.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
})

// 🔥 NUEVO: ¿tiene deuda?
const tieneDeuda = computed(() => parseFloat(props.billetera?.DeudaPendiente || 0) > 0)

const formatearFechaHora = (fecha) => {
    if (!fecha) return '-'
    return new Date(fecha).toLocaleString('es-BO', {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit'
    })
}

const formatearFecha = (fecha) => {
    if (!fecha) return '-'
    const ymd = String(fecha).slice(0, 10)
    const [y, m, d] = ymd.split('-')
    if (!y || !m || !d) return fecha
    return `${d}/${m}/${y}`
}

const tieneEnvio = (mov) => {
    const envios = mov?.pedido?.envios || []
    return envios.some(e => e?.fecha_envio?.Fecha)
}

const getFechaEnvio = (mov) => {
    const envios = mov?.pedido?.envios || []
    const envio = [...envios].reverse().find(e => e?.fecha_envio?.Fecha)
    return envio ? formatearFecha(envio.fecha_envio.Fecha) : '-'
}

const esRecargaQR = (mov) => mov.Tipo === 'ABONO' && mov.OrigenPago === 'QR_BANCO'

const getTipoBadge = (tipo, mov) => {
    if (esRecargaQR(mov)) return 'bg-blue-100 text-blue-800'
    const badges = {
        'ABONO': 'bg-green-100 text-green-800',
        'CARGO': 'bg-red-100 text-red-800',
        'AJUSTE_POSITIVO': 'bg-blue-100 text-blue-800',
        'AJUSTE_NEGATIVO': 'bg-orange-100 text-orange-800',
        'ANULACION': 'bg-purple-100 text-purple-800',
        'DEVOLUCION': 'bg-yellow-100 text-yellow-800',
        'TRANSFERENCIA_OUT': 'bg-orange-100 text-orange-800',
        'TRANSFERENCIA_IN': 'bg-green-100 text-green-800',
        'COBRO_PENDIENTE': 'bg-red-100 text-red-800',       // 🔥 NUEVO
        'COBRO_ENVIO': 'bg-orange-100 text-orange-800',      // 🔥 NUEVO
    }
    return badges[tipo] || 'bg-gray-100 text-gray-800'
}

const getTipoLabel = (tipo, mov) => {
    if (esRecargaQR(mov)) return 'Recarga QR'
    const labels = {
        'ABONO': 'Abono',
        'CARGO': 'Pedido',
        'AJUSTE_POSITIVO': 'Ajuste (+)',
        'AJUSTE_NEGATIVO': 'Ajuste (−)',
        'ANULACION': 'Anulación',
        'DEVOLUCION': 'Devolución',
        'TRANSFERENCIA_OUT': 'Cobro envío',
        'TRANSFERENCIA_IN': 'Transferencia',
        'COBRO_PENDIENTE': 'Cobro pendiente',   // 🔥 NUEVO
        'COBRO_ENVIO': 'Cobro deuda',            // 🔥 NUEVO
    }
    return labels[tipo] || tipo
}

const getTipoIcono = (tipo, mov) => {
    if (esRecargaQR(mov)) return 'fa-qrcode'
    const iconos = {
        'ABONO': 'fa-arrow-down',
        'CARGO': 'fa-shopping-cart',
        'AJUSTE_POSITIVO': 'fa-plus',
        'AJUSTE_NEGATIVO': 'fa-minus',
        'ANULACION': 'fa-undo',
        'DEVOLUCION': 'fa-undo-alt',
        'TRANSFERENCIA_OUT': 'fa-truck',
        'TRANSFERENCIA_IN': 'fa-exchange-alt',
        'COBRO_PENDIENTE': 'fa-exclamation-triangle',   // 🔥 NUEVO
        'COBRO_ENVIO': 'fa-check-double',                // 🔥 NUEVO
    }
    return iconos[tipo] || 'fa-circle'
}

const getIconoColor = (mov) => {
    if (esRecargaQR(mov)) return '#2563eb'
    return esPositivo(mov.Monto) ? '#16a34a' : '#dc2626'
}

const formatearMonto = (monto) => {
    const n = parseFloat(monto)
    const signo = n >= 0 ? '+' : ''
    return signo + n.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const formatearPrecio = (valor) => {
    const n = parseFloat(valor || 0)
    return n.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const esPositivo = (monto) => parseFloat(monto) >= 0

const tieneDesgloseEnvio = (mov) => mov.Tipo === 'CARGO' && mov.pedido != null

const pedidoConCostoEnvio = (mov) => {
    return mov?.pedido && Number(mov.pedido.EnvioGratis) === 0 && Number(mov.pedido.CostoEnvio) > 0
}

const pedidoConEnvioGratis = (mov) => {
    return mov?.pedido && Number(mov.pedido.EnvioGratis) === 1
}

const subtotalPedido = (mov) => {
    if (!mov?.pedido) return 0
    const total = Number(mov.pedido.TotalGeneral) || 0
    const envio = Number(mov.pedido.CostoEnvio) || 0
    return Math.max(0, total - envio)
}

// 🔥 ¿Es cobro de deuda (COBRO_ENVIO) o cobro pendiente (COBRO_PENDIENTE)?
const esCobroEnvio = (mov) => {
    return ['TRANSFERENCIA_OUT', 'COBRO_ENVIO', 'COBRO_PENDIENTE'].includes(mov?.Tipo)
}

// 🔥 Extraer números de guía del pedido asociado
const guiasDelPedido = (mov) => {
    const envios = mov?.pedido?.envios || []
    return envios
        .map(e => e?.NumeroGuia)
        .filter(g => g && String(g).trim() !== '')
}
</script>

<template>
    <div class="min-h-screen bg-gray-100 pb-10">
        <div class="max-w-4xl mx-auto px-3 py-4">

            <!-- SIN BILLETERA -->
            <div v-if="!tieneBilletera" class="bg-white rounded-xl shadow-sm p-8 sm:p-12 text-center">
                <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-wallet text-gray-400 text-3xl"></i>
                </div>
                <h3 class="text-base font-semibold text-gray-700">No tienes billetera</h3>
                <p class="text-sm text-gray-400 mt-1">Contacta al encargado para que te cree una billetera.</p>
                <Link
                    href="/operacion/pedidos/clientes-mayoristas/pedidos-clientes"
                    class="inline-block mt-4 px-4 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm transition"
                >
                    <i class="fas fa-arrow-left mr-1"></i> Volver a pedidos
                </Link>
            </div>

            <!-- CON BILLETERA -->
            <div v-else>

                <!-- 🔥 BANNER DEUDA PENDIENTE -->
                <div
                    v-if="tieneDeuda"
                    class="bg-red-50 border-l-4 border-red-500 text-red-800 p-4 mb-4 rounded-r-lg shadow-sm"
                >
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">⚠️</span>
                        <div>
                            <p class="font-bold text-base">
                                Deuda pendiente: Bs. {{ deudaFormateada }}
                            </p>
                            <p class="text-sm mt-1">
                                Corresponde a cobros de envío no cubiertos. Se descontará automáticamente en tu próxima recarga.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- HEADER -->
                <div
                    class="rounded-2xl shadow-lg p-5 sm:p-6 mb-4 text-white relative overflow-hidden"
                    :class="estaActiva ? 'bg-gradient-to-br from-primary-600 to-primary-800' : 'bg-gradient-to-br from-gray-600 to-gray-800'"
                >
                    <div class="relative z-10">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs uppercase tracking-wider opacity-80 flex items-center gap-2">
                                    <i :class="estaActiva ? 'fas fa-wallet' : 'fas fa-lock'"></i>
                                    {{ estaActiva ? 'Saldo disponible' : 'Billetera inactiva (saldo congelado)' }}
                                </p>
                                <p class="text-3xl sm:text-4xl md:text-5xl font-bold mt-2 break-words">Bs. {{ saldoFormateado }}</p>
                            </div>
                            <div class="sm:text-right">
                                <p class="text-[10px] opacity-70 uppercase">Estado</p>
                                <p class="text-sm font-bold">
                                    <i :class="estaActiva ? 'fas fa-check-circle' : 'fas fa-lock'"></i>
                                    {{ estaActiva ? 'ACTIVA' : 'INACTIVA' }}
                                </p>
                            </div>
                        </div>

                        <div class="mt-4">
                            <button
                                @click="abrirModalRecarga"
                                :disabled="!estaActiva"
                                class="w-full sm:w-auto px-5 py-2.5 bg-white text-primary-700 font-bold rounded-lg hover:bg-gray-100 transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
                            >
                                <i class="fas fa-qrcode"></i>
                                Recargar con QR
                            </button>
                        </div>

                        <div v-if="!estaActiva" class="mt-4 p-3 bg-white/10 rounded-lg text-xs">
                            <i class="fas fa-info-circle mr-1"></i>
                            Tu billetera está inactiva. Contacta al encargado para reactivarla.
                        </div>

                        <div class="grid grid-cols-3 gap-3 mt-4 pt-4 border-t border-white/20">
                            <div>
                                <p class="text-[10px] opacity-70 uppercase">Total cargado</p>
                                <p class="text-sm font-semibold">Bs. {{ parseFloat(billetera.TotalCargado || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] opacity-70 uppercase">Total consumido</p>
                                <p class="text-sm font-semibold">Bs. {{ parseFloat(billetera.TotalConsumido || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] opacity-70 uppercase">Deuda pendiente</p>
                                <p class="text-sm font-semibold" :class="tieneDeuda ? 'text-red-200' : ''">Bs. {{ deudaFormateada }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- HISTORIAL -->
                <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="font-bold text-gray-800 text-sm truncate">
                                <i class="fas fa-history text-primary-500 mr-2"></i> Historial de movimientos
                            </h3>
                            <p class="text-[10px] text-gray-400 truncate">Todos los movimientos de tu billetera</p>
                        </div>
                        <button
                            @click="actualizarDatos"
                            :disabled="actualizando"
                            class="flex-shrink-0 flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-600 bg-gray-50 hover:bg-gray-100 hover:text-gray-800 border border-gray-200 rounded-lg transition disabled:opacity-60 disabled:cursor-not-allowed"
                            title="Actualizar saldo e historial"
                        >
                            <i class="fas fa-sync-alt" :class="{ 'fa-spin': actualizando }"></i>
                            <span class="hidden sm:inline">{{ actualizando ? 'Actualizando…' : 'Actualizar' }}</span>
                        </button>
                    </div>

                    <div v-if="movimientos?.data?.length > 0" class="divide-y divide-gray-100">
                        <div v-for="mov in movimientos.data" :key="mov.IdMovimiento" class="px-3 sm:px-4 py-3 hover:bg-gray-50 transition">
                            <div class="flex items-start gap-3">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0"
                                     :class="esRecargaQR(mov) ? 'bg-blue-100' : (esPositivo(mov.Monto) ? 'bg-green-100' : 'bg-red-100')">
                                    <i :class="getTipoIcono(mov.Tipo, mov)" class="text-sm" :style="{ color: getIconoColor(mov) }"></i>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="px-2 py-0.5 text-[10px] rounded-full font-medium" :class="getTipoBadge(mov.Tipo, mov)">
                                            {{ getTipoLabel(mov.Tipo, mov) }}
                                        </span>
                                        <span v-if="esRecargaQR(mov)" class="text-[10px] text-blue-600 font-mono truncate max-w-[120px]">
                                            {{ mov.ReferenciaPago }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-gray-600 mt-0.5 truncate">{{ mov.Glosa }}</p>

                                    <!-- 🔥 NUEVO: Guías de los envíos para cobros de envío/pendiente -->
                                    <div
                                        v-if="esCobroEnvio(mov) && guiasDelPedido(mov).length > 0"
                                        class="mt-1 flex flex-wrap gap-1.5 text-[10px]"
                                    >
                                        <span
                                            v-for="(guia, idx) in guiasDelPedido(mov)"
                                            :key="idx"
                                            class="px-1.5 py-0.5 bg-sky-100 text-sky-700 rounded font-medium"
                                        >
                                            <i class="fas fa-truck text-[8px] mr-0.5"></i>
                                            Guía: {{ guia }}
                                        </span>
                                    </div>

                                    <div v-if="tieneDesgloseEnvio(mov)" class="mt-1 flex flex-wrap gap-1.5 text-[10px]">
                                        <span class="px-1.5 py-0.5 bg-gray-100 text-gray-700 rounded">
                                            <i class="fas fa-box text-[9px] mr-1"></i> Pedido: Bs. {{ formatearPrecio(subtotalPedido(mov)) }}
                                        </span>
                                        <span v-if="pedidoConEnvioGratis(mov)" class="px-1.5 py-0.5 bg-emerald-100 text-emerald-700 rounded font-medium">
                                            <i class="fas fa-check-circle text-[9px] mr-1"></i> Envío GRATIS
                                        </span>
                                        <span v-else-if="pedidoConCostoEnvio(mov)" class="px-1.5 py-0.5 bg-amber-100 text-amber-700 rounded font-medium">
                                            <i class="fas fa-truck text-[9px] mr-1"></i> Envío: Bs. {{ formatearPrecio(mov.pedido.CostoEnvio) }}
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 mt-1 text-[10px] text-gray-400">
                                        <span v-if="tieneEnvio(mov)">
                                            <i class="fas fa-truck mr-1 text-[9px]"></i>
                                            <strong class="text-gray-500">F. envío:</strong> {{ getFechaEnvio(mov) }}
                                        </span>
                                        <span>
                                            <i class="fas fa-clock mr-1 text-[9px]"></i>
                                            <strong class="text-gray-500">F. registro:</strong> {{ formatearFechaHora(mov.FechaMovimiento) }}
                                        </span>
                                    </div>
                                    <p v-if="mov.pedido" class="text-[10px] text-gray-400 mt-0.5">
                                        <i class="fas fa-receipt mr-1"></i> Pedido #{{ mov.pedido.NumeroPedido || 'Nuevo' }}
                                    </p>
                                </div>
                                <div class="text-right flex-shrink-0">
                                    <p class="text-sm font-bold" :class="esPositivo(mov.Monto) ? 'text-green-600' : 'text-red-600'">
                                        {{ formatearMonto(mov.Monto) }}
                                    </p>
                                    <p class="text-[10px] text-gray-400">
                                        Saldo: Bs. {{ parseFloat(mov.SaldoDespues || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-else class="p-8 sm:p-12 text-center">
                        <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                            <i class="fas fa-inbox text-gray-400 text-xl"></i>
                        </div>
                        <p class="text-sm text-gray-500">No hay movimientos todavía</p>
                        <p class="text-xs text-gray-400 mt-1">Cuando el encargado te cargue saldo o hagas un pedido, aparecerán aquí.</p>
                    </div>

                    <div v-if="movimientos?.links?.length > 3" class="px-3 sm:px-4 py-3 border-t border-gray-100 flex justify-center">
                        <div class="flex gap-1 flex-wrap justify-center">
                            <Link
                                v-for="link in movimientos.links"
                                :key="link.label"
                                :href="link.url || '#'"
                                class="px-2.5 py-1 rounded text-xs transition"
                                :class="{
                                    'bg-primary-600 text-white': link.active,
                                    'bg-gray-100 text-gray-700 hover:bg-gray-200': !link.active && link.url,
                                    'opacity-50 cursor-not-allowed bg-gray-100 text-gray-400': !link.url
                                }"
                                v-html="link.label"
                                preserve-state
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL RECARGA QR -->
        <div v-if="mostrarModalRecarga" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 px-3 py-4 overflow-y-auto" @click.self="cerrarModalRecarga">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden my-auto">

                <div class="px-4 sm:px-5 py-3 sm:py-4 border-b border-gray-100 flex items-center justify-between">
                    <h3 class="font-bold text-gray-800 flex items-center gap-2 text-sm sm:text-base">
                        <i class="fas fa-qrcode text-primary-600"></i> Recargar con QR
                    </h3>
                    <button @click="cerrarModalRecarga" class="text-gray-400 hover:text-gray-600 p-1">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <div v-if="!recargaActiva" class="p-4 sm:p-5">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Monto a recargar (Bs.)</label>
                    <input
                        v-model="montoRecarga"
                        type="number"
                        min="1"
                        max="11810"
                        step="0.01"
                        placeholder="Ej: 100"
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-lg font-semibold"
                        @keyup.enter="generarQR"
                    />
                    <p class="text-[11px] text-gray-400 mt-1">Mínimo Bs. 1 — Máximo Bs. 11.810</p>

                    <div class="grid grid-cols-4 gap-2 mt-3">
                        <button
                            v-for="m in montosRapidos"
                            :key="m"
                            @click="setMontoRapido(m)"
                            class="py-2 text-xs font-semibold rounded-lg border transition"
                            :class="Number(montoRecarga) === m ? 'bg-primary-600 text-white border-primary-600' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100'"
                        >
                            Bs. {{ m }}
                        </button>
                    </div>

                    <div v-if="errorRecarga" class="mt-3 p-2.5 bg-red-50 text-red-700 text-xs rounded-lg">
                        <i class="fas fa-exclamation-circle mr-1"></i> {{ errorRecarga }}
                    </div>

                    <button
                        @click="generarQR"
                        :disabled="generandoQR || !montoRecarga"
                        class="w-full mt-4 py-3 bg-primary-600 hover:bg-primary-700 text-white font-bold rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
                    >
                        <i v-if="generandoQR" class="fas fa-spinner fa-spin"></i>
                        <i v-else class="fas fa-qrcode"></i>
                        {{ generandoQR ? 'Generando...' : 'Generar QR' }}
                    </button>
                </div>

                <div v-else class="p-4 sm:p-5 text-center">
                    <div v-if="estadoRecarga === 'PENDIENTE'">
                        <p class="text-sm text-gray-600 mb-1">Escanea este QR desde tu app bancaria</p>
                        <p class="text-2xl font-bold text-primary-700 mb-3">Bs. {{ formatearPrecio(recargaActiva.Monto) }}</p>

                        <div class="bg-white p-3 rounded-xl border-2 border-gray-200 inline-block">
                            <img :src="'data:image/png;base64,' + recargaActiva.QrImage" alt="QR de recarga" class="w-48 h-48 sm:w-56 sm:h-56 object-contain" />
                        </div>

                        <div class="mt-4 flex items-center justify-center gap-2 text-sm">
                            <i class="fas fa-clock text-amber-500"></i>
                            <span class="font-mono font-bold" :class="segundosRestantes < 60 ? 'text-red-600' : 'text-gray-700'">
                                {{ tiempoFormateado }}
                            </span>
                            <span class="text-gray-400 text-xs">restantes</span>
                        </div>

                        <p class="text-[11px] text-gray-400 mt-3">
                            <i class="fas fa-info-circle mr-1"></i>
                            El saldo se acreditará automáticamente al confirmar el pago.
                        </p>

                        <button @click="cancelarRecarga" class="mt-4 text-xs text-red-600 hover:text-red-700">
                            <i class="fas fa-times-circle mr-1"></i> Cancelar recarga
                        </button>
                    </div>

                    <div v-else-if="estadoRecarga === 'PAGADO'" class="py-6">
                        <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fas fa-check-circle text-green-600 text-4xl"></i>
                        </div>
                        <h4 class="text-lg font-bold text-gray-800">¡Recarga exitosa!</h4>
                        <p class="text-sm text-gray-500 mt-1">
                            Se acreditaron Bs. {{ formatearPrecio(recargaActiva.Monto) }} a tu billetera.
                        </p>
                    </div>

                    <div v-else class="py-6">
                        <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fas fa-clock text-gray-400 text-4xl"></i>
                        </div>
                        <h4 class="text-lg font-bold text-gray-800">
                            {{ estadoRecarga === 'EXPIRADO' ? 'QR expirado' : 'Recarga cancelada' }}
                        </h4>
                        <p class="text-sm text-gray-500 mt-1">Genera un nuevo QR para intentarlo de nuevo.</p>
                        <button @click="recargaActiva = null; estadoRecarga = 'PENDIENTE'" class="mt-4 px-4 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-sm">
                            Intentar de nuevo
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>