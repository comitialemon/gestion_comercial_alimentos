<script setup>
import { ref, computed, inject, watch, onMounted, onUnmounted } from 'vue'
import { route } from 'ziggy-js'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import axios from 'axios'
import ConfirmModal from './ConfirmModal.vue'
import CreateModalProductos from './CreateModalProductos.vue'
import CreateModalContenedorProductoUnico from './CreateModalContenedorProductoUnico.vue'
import PagoQRModal from './PagoQRModal.vue'
import { useBilletera } from '@/Composables/useBilletera'

defineOptions({ layout: AppLayout })

const toast = inject('toast')
const { notificarCambioSaldo } = useBilletera()

const props = defineProps({
    pedido: { type: Object, required: true },
    detallesAgrupados: { type: Array, default: () => [] },
    clienteNombre: { type: String, default: '' },
    sucursalNombre: { type: String, default: '' },
    operadorNombre: { type: String, default: '' },
    idIdentificador: { type: [Number, String], default: null },
    progresoGrupos: { type: Array, default: () => [] },
    cumpleMinimos: { type: Boolean, default: true },
    productosSinMinimo: { type: Array, default: () => [] },
    contenedoresIncompletos: { type: Array, default: () => [] },
    tieneContenedoresIncompletos: { type: Boolean, default: false },
    tipoPrecio: { type: String, default: 'sin_factura' },
    subclientes: { type: Array, default: () => [] },
    horaLimite: { type: [Number, String], default: null },
    horaLimiteFormateada: { type: String, default: null },
    pagoPendiente: { type: Object, default: null },
    tieneBilleteraActiva: { type: Boolean, default: false },
    billeteraInfo: { type: Object, default: null },
    envioInfo: { type: Object, default: null },
    esCiudad: { type: Boolean, default: false },
    sucursalesEntrega: { type: Array, default: () => [] },
    esReapertura: { type: Boolean, default: false },
    montoACobrar: { type: Number, default: 0 },
    totalCobradoOriginal: { type: Number, default: 0 },
})

// ==================== ESTADO ====================
const loading = ref(false)
const observaciones = ref(props.pedido?.Observaciones || '')
const fechaEntrega = ref('')
const modalConfirmacionVisible = ref(false)
const errorFechaEntrega = ref('')

const tipoPrecioLocal = ref(props.tipoPrecio || 'sin_factura')
const cambiandoTipoPrecio = ref(false)

const tipoEntrega = ref(props.pedido?.TipoEntrega || 'envio')
const esRecojoFabrica = computed(() => tipoEntrega.value === 'recojo_fabrica')

const idSucursalEntregaSeleccionada = ref(null)

const horaActualCliente = ref(new Date())
const validandoHoraLimite = ref(false)

const pagoPendienteLocal = ref(props.pagoPendiente || null)
const mostrarModalQR = ref(false)
const qrActual = ref(null)

const saldoBilleteraLocal = ref(props.billeteraInfo?.SaldoActual ?? null)

const progresoLocal = ref([...(props.progresoGrupos || [])])
const productosSinMinimoLocal = ref([...(props.productosSinMinimo || [])])
const contenedoresIncompletosLocal = ref([...(props.contenedoresIncompletos || [])])

const detallesLocal = ref(
    (props.detallesAgrupados || []).map(item => ({
        ...item,
        productos: (item.productos || []).map(p => ({
            ...p,
            Cantidad: Number(p.Cantidad) || 0,
            Precio: Number(p.Precio) || 0,
            Subtotal: (Number(p.Cantidad) || 0) * (Number(p.Precio) || 0),
        })),
    }))
)

const productosConsolidados = computed(() => {
    const agrupado = {};
    detallesLocal.value.forEach(contenedor => {
        (contenedor.productos || []).forEach(prod => {
            const id = prod.IdProducto;
            if (!agrupado[id]) {
                agrupado[id] = {
                    IdProducto: id,
                    Codigo: prod.Codigo,
                    Descripcion: prod.Descripcion,
                    CantidadTotal: 0,
                    Precio: prod.Precio,
                    Subtotal: 0,
                    IdGrupoAnalisis: prod.IdGrupoAnalisis || null,
                };
            }
            agrupado[id].CantidadTotal += Number(prod.Cantidad) || 0;
            agrupado[id].Subtotal += Number(prod.Subtotal) || 0;
        });
    });
    return Object.values(agrupado).sort((a, b) => a.Descripcion.localeCompare(b.Descripcion));
})

const modalEdicionVisible = ref(false)
const modalEdicionProductoUnicoVisible = ref(false)
const esProductoUnicoEdicion = ref(false)
const contenedorSeleccionado = ref(null)

const pedidoYaFinalizado = ref(false)
const idempotencyKey = ref(null)

const generarIdempotencyKey = () => {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID()
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
        const r = Math.random() * 16 | 0
        const v = c === 'x' ? r : (r & 0x3 | 0x8)
        return v.toString(16)
    })
}

// ==================== INICIALIZAR ====================
onMounted(() => {
    const handlePopState = () => {
        if (pedidoYaFinalizado.value) {
            window.location.reload()
        }
    }

    window.addEventListener('popstate', handlePopState)

    onUnmounted(() => {
        window.removeEventListener('popstate', handlePopState)
    })

    if (props.pagoPendiente && props.pagoPendiente.Estado === 'PENDIENTE') {
        toast?.warning('Pago pendiente', 'Tienes un pago pendiente. Genera el QR de nuevo para continuar.')
    }

    if (props.pedido?.FechaEntrega) {
        fechaEntrega.value = normalizarFecha(props.pedido.FechaEntrega) || props.pedido.FechaEntrega
    }

    // 🔥 Inicializar sucursal de entrega si viene en el pedido
    if (props.pedido?.IdSucursalEntrega) {
        idSucursalEntregaSeleccionada.value = props.pedido.IdSucursalEntrega
    }
})

// ==================== HELPERS DE FECHAS ====================
const normalizarFecha = (fecha) => {
    if (!fecha) return null
    if (typeof fecha === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(fecha)) {
        return fecha
    }
    const d = new Date(fecha)
    if (isNaN(d.getTime())) return null
    const y = d.getFullYear()
    const m = String(d.getMonth() + 1).padStart(2, '0')
    const day = String(d.getDate()).padStart(2, '0')
    return `${y}-${m}-${day}`
}

const compararFechas = (a, b) => {
    const tsA = new Date(a + 'T00:00:00').getTime()
    const tsB = new Date(b + 'T00:00:00').getTime()
    return tsA - tsB
}

const formatearFechaLocal = (fecha) => {
    if (!fecha) return ''
    const partes = fecha.split('-')
    if (partes.length !== 3) return fecha
    return `${partes[2]}/${partes[1]}/${partes[0]}`
}

// ==================== FECHAS BASE ====================
const fechaHoy = computed(() => normalizarFecha(new Date()))

const fechaManana = computed(() => {
    const m = new Date()
    m.setDate(m.getDate() + 1)
    return normalizarFecha(m)
})

const fechaMinima = computed(() => fechaManana.value)

// ==================== HORA ====================
const horaActualTexto = computed(() => {
    const h = horaActualCliente.value.getHours()
    const m = String(horaActualCliente.value.getMinutes()).padStart(2, '0')
    return `${String(h).padStart(2, '0')}:${m}`
})

const horaFormateada = computed(() => {
    if (props.horaLimiteFormateada) return props.horaLimiteFormateada
    if (props.horaLimite) return `${String(props.horaLimite).padStart(2, '0')}:00`
    return ''
})

// ==================== ESTADOS DE FECHA ====================
const fechaVacia = computed(() => !fechaEntrega.value)

const fechaEsInvalida = computed(() => {
    if (!fechaEntrega.value) return false
    const fSel = normalizarFecha(fechaEntrega.value)
    if (!fSel) return false
    return compararFechas(fSel, fechaHoy.value) <= 0
})

const fechaEsManana = computed(() => {
    if (!fechaEntrega.value) return false
    const fSel = normalizarFecha(fechaEntrega.value)
    if (!fSel) return false
    return compararFechas(fSel, fechaManana.value) === 0
})

const fechaEsLejana = computed(() => {
    if (!fechaEntrega.value) return false
    const fSel = normalizarFecha(fechaEntrega.value)
    if (!fSel) return false
    return compararFechas(fSel, fechaManana.value) > 0
})

// ==================== ESTADOS DE HORA ====================
const fueraDeHoraLimite = computed(() => {
    if (!props.horaLimite) return false
    const hora = parseInt(props.horaLimite)
    if (isNaN(hora)) return false
    return horaActualCliente.value.getHours() >= hora
})

const cercaDeHoraLimite = computed(() => {
    if (!props.horaLimite) return false
    const hora = parseInt(props.horaLimite)
    if (isNaN(hora)) return false

    const minutosActuales = horaActualCliente.value.getHours() * 60 + horaActualCliente.value.getMinutes()
    const minutosLimite = hora * 60
    const diferencia = minutosLimite - minutosActuales

    return diferencia > 0 && diferencia <= 60
})

// ==================== ESTADO UNIFICADO DEL BANNER ====================
const estadoBanner = computed(() => {
    if (fechaVacia.value) return 'sinFecha'
    if (fechaEsInvalida.value) return 'fechaInvalida'
    if (fechaEsLejana.value) return 'lejana'
    if (fueraDeHoraLimite.value) return 'bloqueado'
    if (cercaDeHoraLimite.value) return 'cerca'
    return 'ok'
})

const bloqueaFinalizar = computed(() => {
    return estadoBanner.value === 'fechaInvalida' || estadoBanner.value === 'bloqueado'
})

// ==================== PROPS DEL BANNER ====================
const iconoBanner = computed(() => ({
    sinFecha: '⏰',
    fechaInvalida: '⚠️',
    lejana: '📅',
    ok: '✅',
    cerca: '⚠️',
    bloqueado: '⛔'
}[estadoBanner.value] || '⏰'))

const tituloBanner = computed(() => ({
    sinFecha: 'Hora límite de pedidos',
    fechaInvalida: 'Fecha de entrega inválida',
    lejana: 'Sin restricción de hora',
    ok: 'Aún puedes pedir para mañana',
    cerca: 'Última hora para pedir hoy',
    bloqueado: 'Ya no puedes pedir para mañana'
}[estadoBanner.value] || ''))

const chipBanner = computed(() => ({
    sinFecha: 'Hasta ' + horaFormateada.value,
    fechaInvalida: 'Fecha inválida',
    lejana: 'Fecha lejana',
    ok: 'Hasta ' + horaFormateada.value,
    cerca: 'Hasta ' + horaFormateada.value,
    bloqueado: 'Pasó ' + horaFormateada.value
}[estadoBanner.value] || ''))

const fraseBanner = computed(() => {
    const h = horaActualTexto.value
    const hl = horaFormateada.value
    const fechaSel = formatearFechaLocal(fechaEntrega.value)
    const fechaHoyFmt = formatearFechaLocal(fechaHoy.value)
    const fechaManFmt = formatearFechaLocal(fechaManana.value)

    switch (estadoBanner.value) {
        case 'sinFecha':
            return `Si necesitas entrega <strong>mañana</strong> (${fechaManFmt}), tu pedido debe hacerse antes de las <strong>${hl}</strong>. Después de esa hora, la entrega más próxima será <strong>pasado mañana</strong>.`
        case 'fechaInvalida':
            return `La fecha <strong>${fechaSel}</strong> no es válida. El mínimo es <strong>mañana</strong> (${fechaManFmt}). Cambia la fecha para continuar.`
        case 'lejana':
            return `Elegiste entrega para el <strong>${fechaSel}</strong>. Como es una fecha <strong>posterior a mañana</strong> (${fechaManFmt}), <strong>no aplica la hora límite</strong>. Puedes finalizar sin problema.`
        case 'ok':
            return `Son las <strong>${h}</strong>. Tienes hasta las <strong>${hl}</strong> para hacer tu pedido con entrega <strong>mañana</strong> (${fechaManFmt}). Después de esa hora, la entrega más próxima será <strong>pasado mañana</strong>.`
        case 'cerca':
            return `Son las <strong>${h}</strong>. Te queda <strong>menos de 1 hora</strong> para pedir con entrega <strong>mañana</strong> (${fechaManFmt}). Después de las <strong>${hl}</strong>, la entrega más próxima será <strong>pasado mañana</strong>.`
        case 'bloqueado':
            return `Son las <strong>${h}</strong> y ya pasó la hora límite (<strong>${hl}</strong>). Ya no se aceptan pedidos con entrega <strong>mañana</strong> (${fechaManFmt}). La fecha más próxima disponible es <strong>pasado mañana</strong>.`
        default:
            return ''
    }
})

// ==================== TOTALES ====================
const totalUnidades = computed(() => {
    let total = 0
    detallesLocal.value.forEach(item => {
        (item.productos || []).forEach(p => {
            total += Number(p.Cantidad) || 0
        })
    })
    return total
})

const totalContenedores = computed(() => detallesLocal.value.length)

const totalGeneral = computed(() => {
    let total = 0
    detallesLocal.value.forEach(item => {
        (item.productos || []).forEach(p => {
            total += (Number(p.Cantidad) || 0) * (Number(p.Precio) || 0)
        })
    })
    return total
})

const fechaPedido = computed(() => {
    if (props.pedido?.FechaPedido) {
        return new Date(props.pedido.FechaPedido).toLocaleString('es-BO', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        })
    }
    return new Date().toLocaleString('es-BO')
})

// ==================== ENVÍO ====================
const envioInfo = ref(props.envioInfo || null)
const verificandoEnvio = ref(false)
let verificarEnvioTimeout = null

const sucursalSeleccionadaInfo = computed(() => {
    if (!props.esCiudad || !idSucursalEntregaSeleccionada.value || !props.sucursalesEntrega) return null
    return props.sucursalesEntrega.find(s => s.IdSucursalEntrega === idSucursalEntregaSeleccionada.value) || null
})

const esGratisLocal = computed(() => {
    if (tipoEntrega.value === 'recojo_fabrica' || !props.esCiudad) return false;
    if (!sucursalSeleccionadaInfo.value) return false;

    if (fechaEntrega.value) {
        const date = new Date(fechaEntrega.value + 'T00:00:00');
        let diaSemana = date.getDay();
        if (diaSemana === 0) diaSemana = 7;
        return sucursalSeleccionadaInfo.value.DiasGratis.includes(diaSemana);
    }
    return false;
})

const costoEnvioLocal = computed(() => {
    if (tipoEntrega.value === 'recojo_fabrica' || !props.esCiudad) return 0;
    if (!sucursalSeleccionadaInfo.value) return 0;
    if (esGratisLocal.value) return 0;
    return Number(sucursalSeleccionadaInfo.value.Precio) || 0;
})

const totalConEnvio = computed(() => {
    return Number(totalGeneral.value || 0) + costoEnvioLocal.value;
})

const totalAPagar = computed(() => {
    if (!props.esCiudad) return Number(totalGeneral.value || 0);
    if (esRecojoFabrica.value) return Number(totalGeneral.value || 0);
    return totalConEnvio.value;
})

const verificarEnvio = async () => {
    if (!props.esCiudad || !fechaEntrega.value || esRecojoFabrica.value || !idSucursalEntregaSeleccionada.value) {
        envioInfo.value = null
        return
    }
    verificandoEnvio.value = true
    try {
        const { data } = await axios.post(
            '/operacion/pedidos/clientes-mayoristas/pedidos-clientes/verificar-fecha-envio',
            {
                IdPedidoCliente: props.pedido.IdPedidoCliente,
                FechaEntrega: fechaEntrega.value,
                TipoEntrega: tipoEntrega.value,
                IdSucursalEntrega: idSucursalEntregaSeleccionada.value,
            }
        )
        if (data.success) envioInfo.value = data
    } catch (e) {
        console.error('❌ verificarEnvio falló:', e)
    } finally {
        verificandoEnvio.value = false
    }
}

watch([fechaEntrega, idSucursalEntregaSeleccionada], ([nuevaFecha, nuevaSucursal]) => {
    if (!nuevaFecha || !nuevaSucursal) {
        envioInfo.value = null
        return
    }
    clearTimeout(verificarEnvioTimeout)
    verificarEnvioTimeout = setTimeout(() => {
        verificarEnvio()
    }, 300)
})

watch(tipoEntrega, (nuevo) => {
    if (nuevo === 'recojo_fabrica') {
        envioInfo.value = null
        idSucursalEntregaSeleccionada.value = null;
    } else if (props.esCiudad && fechaEntrega.value && idSucursalEntregaSeleccionada.value) {
        clearTimeout(verificarEnvioTimeout)
        verificarEnvioTimeout = setTimeout(() => {
            verificarEnvio()
        }, 300)
    }
})

// ==================== MÍNIMOS ====================
const faltantesGrupo = computed(() =>
    progresoLocal.value.filter(g => !g.Cumple && g.Tipo === 'grupo')
)

const faltantesProducto = computed(() =>
    progresoLocal.value.filter(g => !g.Cumple && g.Tipo === 'producto')
)

const gruposQueNoCumplen = computed(() => progresoLocal.value.filter(g => !g.Cumple))
const cumpleTodos = computed(() =>
    progresoLocal.value.length === 0 || gruposQueNoCumplen.value.length === 0
)

const tieneProductosSinMinimo = computed(() => productosSinMinimoLocal.value.length > 0)
const tieneContenedoresIncompletos = computed(() => contenedoresIncompletosLocal.value.length > 0)

const getProgresoProducto = (idProducto) => {
    return progresoLocal.value.find(
        p => p.Tipo === 'producto' && Number(p.IdProducto) === Number(idProducto)
    ) || null
}

const getProgresoGrupo = (idGrupo) => {
    return progresoLocal.value.find(
        g => g.Tipo === 'grupo' && Number(g.IdGrupoAnalisis) === Number(idGrupo)
    ) || null
}

// ==================== BILLETERA (CON REAPERTURA) ====================
// 🔥 Monto real a cobrar en billetera (diferencia si es reapertura)
const montoACobrarBilletera = computed(() => {
    if (props.esReapertura) {
        return Math.max(0, Number(props.montoACobrar) || 0)
    }
    return Number(totalAPagar.value) || 0
})

const saldoSuficiente = computed(() => {
    if (!props.tieneBilleteraActiva) return false
    if (saldoBilleteraLocal.value === null) return false
    return saldoBilleteraLocal.value >= montoACobrarBilletera.value
})

const faltanteBilletera = computed(() => {
    if (saldoBilleteraLocal.value === null) return 0
    const faltante = montoACobrarBilletera.value - saldoBilleteraLocal.value
    return faltante > 0 ? faltante : 0
})

const saldoDespues = computed(() => {
    if (saldoBilleteraLocal.value === null) return null
    const despues = saldoBilleteraLocal.value - montoACobrarBilletera.value
    return despues >= 0 ? despues : 0
})

// ==================== BOTÓN ====================
const puedeFinalizar = computed(() => {
    if (pedidoYaFinalizado.value) return false
    if (detallesLocal.value.length === 0) return false
    if (tieneProductosSinMinimo.value) return false
    if (tieneContenedoresIncompletos.value) return false
    if (!cumpleTodos.value) return false
    if (fechaVacia.value) return false
    if (fechaEsInvalida.value) return false
    if (fechaEsManana.value && fueraDeHoraLimite.value) return false
    if (props.esCiudad && tipoEntrega.value === 'envio' && !idSucursalEntregaSeleccionada.value) return false
    if (props.tieneBilleteraActiva && !saldoSuficiente.value) return false
    return true
})

const textoBoton = computed(() => {
    if (pedidoYaFinalizado.value) return 'Pedido ya finalizado'
    if (loading.value) return 'Procesando...'
    if (validandoHoraLimite.value) return 'Validando hora...'
    if (tieneProductosSinMinimo.value) return 'Productos sin mínimo'
    if (tieneContenedoresIncompletos.value) return 'Contenedores incompletos'
    if (fechaVacia.value) return 'Selecciona fecha'
    if (fechaEsInvalida.value) return 'Fecha inválida'
    if (fechaEsManana.value && fueraDeHoraLimite.value) return 'Hora límite excedida'
    if (!cumpleTodos.value) return 'Cumplir mínimos'
    if (props.esCiudad && tipoEntrega.value === 'envio' && !idSucursalEntregaSeleccionada.value) return 'Falta elegir Sucursal'
    if (props.tieneBilleteraActiva && !saldoSuficiente.value) return 'Saldo insuficiente'
    return 'Finalizar Pedido'
})

const tipoPrecioTexto = computed(() => {
    return tipoPrecioLocal.value === 'con_factura' ? 'Con Factura' : 'Sin Factura'
})

// ==================== FORMATEO ====================
const formatearNumero = (valor) => {
    if (valor === undefined || valor === null || valor === '') return '0'
    const numero = parseFloat(valor)
    return isNaN(numero) ? '0' : numero.toFixed(0)
}

const formatearPrecio = (valor) => {
    if (valor === undefined || valor === null || valor === '') return '0.00'
    const numero = parseFloat(valor)
    return isNaN(numero) ? '0.00' : numero.toFixed(2)
}

// ==================== RECARGAR PROGRESO ====================
const recargarProgreso = async () => {
    try {
        const response = await axios.get(
            `/operacion/pedidos/clientes-mayoristas/pedidos-clientes/${props.pedido.IdPedidoCliente}/progreso`
        )

        if (response.data.success) {
            progresoLocal.value = response.data.data.progresoGrupos || []
            productosSinMinimoLocal.value = response.data.data.productosSinMinimo || []
            contenedoresIncompletosLocal.value = response.data.data.contenedoresIncompletos || []
        }
    } catch (error) {
        console.error('❌ Error recargando progreso:', error)
    }
}

// ==================== WATCH VALIDACIÓN FECHA ====================
watch(fechaEntrega, (nueva) => {
    if (!nueva) {
        errorFechaEntrega.value = ''
        return
    }

    const fSel = normalizarFecha(nueva)
    if (!fSel) {
        errorFechaEntrega.value = 'Formato de fecha inválido'
        return
    }

    if (compararFechas(fSel, fechaHoy.value) <= 0) {
        errorFechaEntrega.value = `La fecha debe ser mínimo 1 día después de hoy (${formatearFechaLocal(fechaHoy.value)})`
        return
    }

    errorFechaEntrega.value = ''
})

// ==================== FUNCIONES ====================
const irAtras = () => {
    if (pedidoYaFinalizado.value) {
        window.location.replace('/operacion/pedidos/clientes-mayoristas/pedidos-clientes')
        return
    }
    router.visit('/operacion/pedidos/clientes-mayoristas/pedidos-clientes/create', {
        replace: true,
    })
}

const validarFechaEntrega = () => {
    if (!fechaEntrega.value) {
        errorFechaEntrega.value = 'La fecha de entrega es obligatoria'
        return false
    }

    const fSel = normalizarFecha(fechaEntrega.value)
    if (!fSel || compararFechas(fSel, fechaHoy.value) <= 0) {
        errorFechaEntrega.value = `La fecha debe ser mínimo 1 día después de hoy (${formatearFechaLocal(fechaHoy.value)})`
        return false
    }

    errorFechaEntrega.value = ''
    return true
}

const validarHoraLimite = async () => {
    if (!props.horaLimite) return true
    if (!fechaEsManana.value) return true

    validandoHoraLimite.value = true
    try {
        const response = await axios.post(
            '/operacion/pedidos/clientes-mayoristas/pedidos-clientes/api/validar-hora-limite',
            { FechaEntrega: fechaEntrega.value }
        )

        if (response.data.success && !response.data.valido) {
            toast?.error('Hora límite excedida', response.data.mensaje)
            return false
        }

        return true
    } catch (error) {
        console.error('Error validando hora límite:', error)
        return true
    } finally {
        validandoHoraLimite.value = false
    }
}

const cambiarTipoPrecio = async (nuevoTipo) => {
    if (pedidoYaFinalizado.value) return
    if (nuevoTipo === tipoPrecioLocal.value) return

    cambiandoTipoPrecio.value = true

    try {
        const response = await axios.post(
            `/operacion/pedidos/clientes-mayoristas/pedidos-clientes/${props.pedido.IdPedidoCliente}/recalcular-tipo-precio`,
            { TipoPrecio: nuevoTipo }
        )

        if (response.data.success) {
            tipoPrecioLocal.value = response.data.tipo_precio || nuevoTipo

            if (Array.isArray(response.data.detalles_agrupados)) {
                detallesLocal.value = response.data.detalles_agrupados.map(item => ({
                    ...item,
                    productos: (item.productos || []).map(p => ({
                        ...p,
                        Cantidad: Number(p.Cantidad) || 0,
                        Precio: Number(p.Precio) || 0,
                        Subtotal: (Number(p.Cantidad) || 0) * (Number(p.Precio) || 0),
                    })),
                }))
            }

            await recargarProgreso()
            toast?.success('Éxito', 'Precios recalculados correctamente')
        } else {
            toast?.error('Error', response.data.message || 'Error al cambiar tipo de precio')
        }
    } catch (error) {
        console.error('Error:', error)
        toast?.error('Error', error.response?.data?.message || 'Error al cambiar tipo de precio')
    } finally {
        cambiandoTipoPrecio.value = false
    }
}

// ============================================================
// 🔥 FINALIZAR PEDIDO
// ============================================================
const abrirModalConfirmacion = async () => {
    if (pedidoYaFinalizado.value) {
        toast?.error('Pedido finalizado', 'Este pedido ya fue finalizado y no puede modificarse.')
        return
    }

    if (detallesLocal.value.length === 0) {
        toast?.warning('Carrito vacío', 'Agregue productos antes de finalizar')
        return
    }

    if (tieneProductosSinMinimo.value) {
        const nombres = productosSinMinimoLocal.value.map(p => `${p.Codigo} - ${p.Descripcion}`).join('\n')
        toast?.error('Productos sin mínimo', `Los siguientes productos ya no tienen mínimo configurado:\n${nombres}`)
        return
    }

    if (tieneContenedoresIncompletos.value) {
        const items = contenedoresIncompletosLocal.value
            .map(c => `Contenedor ${c.Codigo}: ${c.Actual}/${c.Capacidad} und (faltan ${c.Faltante})`)
            .join('\n')
        toast?.error('Contenedores incompletos', `No se puede finalizar:\n${items}`)
        return
    }

    if (!cumpleTodos.value) {
        const items = gruposQueNoCumplen.value.map(g => {
            const tipo = g.Tipo === 'producto' ? 'Producto' : 'Grupo'
            return `[${tipo}] ${g.NombreGrupo}: faltan ${g.Falta} und`
        }).join('\n')
        toast?.error('Mínimos incompletos', `No se puede finalizar:\n${items}`)
        return
    }

    if (!validarFechaEntrega()) {
        toast?.error('Error', errorFechaEntrega.value)
        return
    }

    const horaOk = await validarHoraLimite()
    if (!horaOk) return

    if (props.esCiudad && tipoEntrega.value === 'envio' && !idSucursalEntregaSeleccionada.value) {
        toast?.error('Falta Sucursal de Entrega', 'Debes seleccionar a qué sucursal se enviará el pedido.')
        return
    }

    if (props.tieneBilleteraActiva && !saldoSuficiente.value) {
        toast?.error(
            'Saldo insuficiente',
            props.esReapertura
                ? `Necesitas Bs. ${formatearPrecio(montoACobrarBilletera.value)} (diferencia) y tienes Bs. ${formatearPrecio(saldoBilleteraLocal.value)}. Faltan Bs. ${formatearPrecio(faltanteBilletera.value)}.`
                : `Tienes Bs. ${formatearPrecio(saldoBilleteraLocal.value)} y necesitas Bs. ${formatearPrecio(totalAPagar.value)}. Contacta al encargado para recargar.`
        )
        return
    }

    if (!idempotencyKey.value) {
        idempotencyKey.value = generarIdempotencyKey()
    }

    modalConfirmacionVisible.value = true
}

const finalizarPedido = async () => {
    if (pedidoYaFinalizado.value) return
    if (!idempotencyKey.value) {
        toast?.error('Error', 'No se generó la clave de operación. Recargá e intentá de nuevo.')
        return
    }

    modalConfirmacionVisible.value = false
    loading.value = true

    try {
        const response = await axios.post(
            `/operacion/pedidos/clientes-mayoristas/pedidos-clientes/${props.pedido.IdPedidoCliente}/finalizar`,
            {
                FechaEntrega: fechaEntrega.value,
                Observaciones: observaciones.value || null,
                TipoPrecio: tipoPrecioLocal.value,
                IdempotencyKey: idempotencyKey.value,
                TipoEntrega: tipoEntrega.value,
                IdSucursalEntrega: idSucursalEntregaSeleccionada.value,
            }
        )

        if (response.data.success) {
            pedidoYaFinalizado.value = true

            if (
                response.data.tipo_finalizacion === 'QR' ||
                response.data.tipo_finalizacion === 'BILLETERA_QR_ENVIO'
            ) {
                qrActual.value = response.data.qr
                mostrarModalQR.value = true
                if (response.data.saldo_despues !== undefined) {
                    saldoBilleteraLocal.value = response.data.saldo_despues
                    notificarCambioSaldo()
                }
                return
            }

            if (response.data.tipo_finalizacion === 'BILLETERA') {
                if (response.data.saldo_despues !== undefined) {
                    saldoBilleteraLocal.value = response.data.saldo_despues
                }

                // 🔥 Avisar al navbar que el saldo cambió
                notificarCambioSaldo()

                toast?.success(
                    '¡Pedido finalizado!',
                    `${response.data.message} Saldo restante: Bs. ${formatearPrecio(response.data.saldo_despues)}`
                )

                setTimeout(() => {
                    router.visit('/operacion/pedidos/clientes-mayoristas/pedidos-clientes', {
                        replace: true,
                    })
                }, 800)
            }
        } else {
            if (response.data.errores) {
                toast?.error('No se puede finalizar', response.data.errores.join('\n'))
            } else {
                toast?.error('Error', response.data.message || 'Error al finalizar')
            }
        }
    } catch (error) {
        console.error('❌ Error:', error)
        const data = error.response?.data
        if (data?.errores && Array.isArray(data.errores) && data.errores.length > 0) {
            toast?.error(data.message || 'No se puede finalizar', data.errores.join('\n'))
        } else {
            toast?.error('Error', data?.message || 'Error al finalizar')
        }
    } finally {
        loading.value = false
    }
}

const onPagoExitoso = () => {
    pedidoYaFinalizado.value = true
    mostrarModalQR.value = false
    qrActual.value = null
    pagoPendienteLocal.value = null
    idempotencyKey.value = null

    // 🔥 Avisar al navbar que el saldo cambió (si venía de billetera o recarga)
    notificarCambioSaldo()

    toast?.success('¡Pago recibido!', 'El pedido se registró correctamente.')

    setTimeout(() => {
        router.visit('/operacion/pedidos/clientes-mayoristas/pedidos-clientes', {
            replace: true,
        })
    }, 800)
}

const onCancelarQR = () => {
    mostrarModalQR.value = false
    qrActual.value = null
    pagoPendienteLocal.value = null
    idempotencyKey.value = null
    toast?.info('QR cancelado', 'Puedes modificar el pedido y volver a intentar.')
}

const onQRExpirado = () => {
    mostrarModalQR.value = false
    qrActual.value = null
    pagoPendienteLocal.value = null
    idempotencyKey.value = null
    toast?.warning('QR expirado', 'El QR expiró. Genera uno nuevo.')
}

// ==================== EDICIÓN ====================
const abrirModalEdicion = (item) => {
    if (pedidoYaFinalizado.value) {
        toast?.error('Pedido finalizado', 'No se puede editar un pedido ya finalizado.')
        return
    }

    const esRejilla = item.EsProductoUnico === true || item.CapacidadTotal === 0

    contenedorSeleccionado.value = {
        IdContenedor: item.IdContenedor,
        CapacidadTotal: item.CapacidadTotal,
        Codigo: item.Codigo,
        TipoContenedor: item.TipoContenedor || '',
        EsProductoUnico: esRejilla,
        _datosEdicion: {
            IdPedidoCliente: props.pedido.IdPedidoCliente,
            IdContenedor: item.IdContenedor,
            OrdenContenedor: item.Orden,
            IdSubClienteOperador: item.IdSubClienteOperador,
            productos: item.productos.map(p => ({
                IdProducto: p.IdProducto,
                Cantidad: p.Cantidad,
                Precio: p.Precio,
                IdGrupoAnalisis: p.IdGrupoAnalisis || null,
            }))
        }
    }

    if (esRejilla) {
        esProductoUnicoEdicion.value = true
        modalEdicionProductoUnicoVisible.value = true
    } else {
        esProductoUnicoEdicion.value = false
        modalEdicionVisible.value = true
    }
}

const actualizarContenedor = async (data) => {
    if (pedidoYaFinalizado.value) return

    loading.value = true
    try {
        const payload = {
            ...data,
            IdSubClienteOperador: data.IdSubClienteOperador
                ? Number(data.IdSubClienteOperador)
                : null
        }

        const response = await axios.put(
            '/operacion/pedidos/clientes-mayoristas/pedidos-clientes/carrito/contenedor',
            payload
        )

        if (response.data.success) {
            actualizarDetalleLocal(data, payload)
            await recargarProgreso()
            toast?.success('Éxito', 'Contenedor actualizado correctamente')
        } else {
            toast?.error('Error', response.data.message || 'Error al actualizar')
        }
    } catch (error) {
        console.error('Error:', error)
        toast?.error('Error', error.response?.data?.message || 'Error al actualizar el contenedor')
    } finally {
        loading.value = false
        modalEdicionVisible.value = false
        modalEdicionProductoUnicoVisible.value = false
    }
}

const actualizarDetalleLocal = (data, payload) => {
    const orden = Number(data.OrdenContenedor)
    const index = detallesLocal.value.findIndex(item => Number(item.Orden) === orden)

    if (index === -1) return

    const contenedorActual = detallesLocal.value[index]

    const subCliente = props.subclientes.find(
        s => Number(s.IdSubClienteOperador) === Number(payload.IdSubClienteOperador)
    )

    const nuevosProductos = data.productos
        .filter(p => Number(p.Cantidad) > 0)
        .map(p => {
            const productoOriginal = contenedorActual.productos.find(
                op => op.IdProducto === p.IdProducto
            ) || {}

            return {
                ...productoOriginal,
                IdProducto: p.IdProducto,
                Cantidad: Number(p.Cantidad),
                Precio: Number(p.Precio),
                IdGrupoAnalisis: p.IdGrupoAnalisis || productoOriginal.IdGrupoAnalisis || null,
                Subtotal: Number(p.Cantidad) * Number(p.Precio)
            }
        })

    const totalUnidadesCalc = nuevosProductos.reduce((sum, p) => sum + (Number(p.Cantidad) || 0), 0)
    const subtotal = nuevosProductos.reduce((sum, p) => sum + (Number(p.Cantidad) || 0) * (Number(p.Precio) || 0), 0)

    if (nuevosProductos.length === 0) {
        detallesLocal.value = detallesLocal.value.filter(
            d => Number(d.Orden) !== orden
        )
    } else {
        detallesLocal.value[index] = {
            ...contenedorActual,
            IdSubClienteOperador: payload.IdSubClienteOperador,
            SubClienteNombre: subCliente ? subCliente.Nombre : null,
            productos: nuevosProductos,
            total_unidades: totalUnidadesCalc,
            subtotal: subtotal
        }
    }

    detallesLocal.value = [...detallesLocal.value]
}

const eliminarContenedor = async (item) => {
    if (pedidoYaFinalizado.value) {
        toast?.error('Pedido finalizado', 'No se puede eliminar un contenedor de un pedido finalizado.')
        return
    }

    const detalleId = item.productos[0]?.IdPedidoClienteDetalle
    if (!detalleId) {
        toast?.error('Error', 'No se pudo identificar el contenedor')
        return
    }

    if (!confirm('¿Eliminar este contenedor del pedido?')) return

    loading.value = true
    try {
        const response = await axios.delete(
            `/operacion/pedidos/clientes-mayoristas/pedidos-clientes/carrito/detalle/${detalleId}`
        )

        if (response.data.success) {
            detallesLocal.value = detallesLocal.value.filter(
                d => Number(d.Orden) !== Number(item.Orden)
            )
            await recargarProgreso()
            toast?.success('Éxito', 'Contenedor eliminado')

            if (detallesLocal.value.length === 0) {
                router.visit('/operacion/pedidos/clientes-mayoristas/pedidos-clientes/create', {
                    replace: true,
                })
            }
        }
    } catch (error) {
        console.error('Error:', error)
        toast?.error('Error', error.response?.data?.message || 'Error al eliminar el contenedor')
    } finally {
        loading.value = false
    }
}
</script>

<template>
    <div class="min-h-screen bg-gradient-to-br from-slate-50 to-gray-100 pb-20">
        <div class="py-4 px-4 sm:py-5 sm:px-6 lg:py-6 lg:px-8">
            <div class="max-w-5xl mx-auto">

                <!-- HEADER -->
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div class="flex items-center gap-3">
                        <button
                            @click="irAtras"
                            class="w-8 h-8 rounded-lg bg-white border border-gray-200 flex items-center justify-center text-gray-500 hover:text-primary-600 hover:border-primary-300 transition flex-shrink-0"
                        >
                            <i class="fas fa-arrow-left text-xs"></i>
                        </button>
                        <div>
                            <h1 class="text-base lg:text-lg font-bold text-gray-800 flex items-center gap-2">
                                Revisión del Pedido
                                <span class="text-[10px] bg-primary-100 text-primary-700 px-2 py-0.5 rounded-full font-medium">
                                    #{{ pedido?.NumeroPedido && pedido.NumeroPedido !== '0' ? pedido.NumeroPedido : 'Nuevo' }}
                                </span>
                                <span v-if="esReapertura" class="text-[9px] bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full font-bold">
                                    <i class="fas fa-unlock mr-0.5"></i> Reabierto
                                </span>
                            </h1>
                            <p class="text-xs text-gray-500">
                                {{ esReapertura
                                    ? 'Pedido reabierto. Al finalizar se cobrará solo la diferencia.'
                                    : (tieneBilleteraActiva ? 'Confirma los productos y finaliza el pedido' : 'Confirma los productos y genera el QR de pago') }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- BANNER DE BILLETERA -->
                <div
                    v-if="tieneBilleteraActiva"
                    class="mb-3 rounded-xl border-2 overflow-hidden"
                    :class="saldoSuficiente
                        ? 'bg-gradient-to-br from-emerald-50 to-green-50 border-emerald-300'
                        : 'bg-gradient-to-br from-red-50 to-orange-50 border-red-300'"
                >
                    <div class="px-4 py-3 flex items-center gap-3 border-b"
                         :class="saldoSuficiente ? 'bg-emerald-100/50 border-emerald-200' : 'bg-red-100/50 border-red-200'">
                        <div
                            class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0"
                            :class="saldoSuficiente ? 'bg-emerald-500' : 'bg-red-500'"
                        >
                            <i
                                :class="saldoSuficiente ? 'fas fa-wallet' : 'fas fa-exclamation-triangle'"
                                class="text-white text-lg"
                            ></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-[10px] uppercase tracking-wider font-semibold"
                               :class="saldoSuficiente ? 'text-emerald-700' : 'text-red-700'">
                                Saldo disponible en tu billetera
                            </p>
                            <p class="text-2xl font-extrabold tabular-nums"
                               :class="saldoSuficiente ? 'text-emerald-800' : 'text-red-800'">
                                Bs. {{ formatearPrecio(saldoBilleteraLocal) }}
                            </p>
                        </div>
                    </div>

                    <div class="p-4 grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                        <div>
                            <p class="text-[10px] uppercase text-gray-500 font-semibold">Productos</p>
                            <p class="font-bold text-gray-800 tabular-nums">Bs. {{ formatearPrecio(totalGeneral) }}</p>
                        </div>
                        <div v-if="esCiudad && !esRecojoFabrica && costoEnvioLocal > 0">
                            <p class="text-[10px] uppercase text-amber-600 font-semibold">Envío</p>
                            <p class="font-bold text-amber-700 tabular-nums">Bs. {{ formatearPrecio(costoEnvioLocal) }}</p>
                        </div>
                        <div v-if="esReapertura" class="col-span-2 sm:col-span-1">
                            <p class="text-[10px] uppercase text-blue-600 font-semibold">Ya cobrado</p>
                            <p class="font-bold text-blue-700 tabular-nums">Bs. {{ formatearPrecio(totalCobradoOriginal) }}</p>
                        </div>
                        <div>
                            <p class="text-[10px] uppercase text-gray-500 font-semibold">
                                {{ esReapertura ? 'Diferencia a cobrar' : 'Total a pagar' }}
                            </p>
                            <p class="font-bold text-gray-800 tabular-nums">
                                Bs. {{ formatearPrecio(esReapertura ? montoACobrarBilletera : totalAPagar) }}
                            </p>
                        </div>
                        <div v-if="saldoSuficiente">
                            <p class="text-[10px] uppercase text-emerald-600 font-semibold">Saldo después</p>
                            <p class="font-bold text-emerald-700 tabular-nums">Bs. {{ formatearPrecio(saldoDespues) }}</p>
                        </div>
                        <div v-else>
                            <p class="text-[10px] uppercase text-red-600 font-semibold">Faltante</p>
                            <p class="font-bold text-red-700 tabular-nums">Bs. {{ formatearPrecio(faltanteBilletera) }}</p>
                        </div>
                    </div>

                    <div v-if="!saldoSuficiente" class="px-4 pb-3">
                        <div class="bg-red-100 border border-red-200 rounded-lg p-2.5 text-[11px] text-red-800">
                            <i class="fas fa-info-circle mr-1"></i>
                            <strong>Saldo insuficiente.</strong>
                            <span v-if="esReapertura">
                                Necesitas Bs. {{ formatearPrecio(montoACobrarBilletera) }} (diferencia) y tienes Bs. {{ formatearPrecio(saldoBilleteraLocal) }}.
                                Faltan Bs. {{ formatearPrecio(faltanteBilletera) }}.
                            </span>
                            <span v-else>
                                Necesitas Bs. {{ formatearPrecio(totalAPagar) }} y tienes Bs. {{ formatearPrecio(saldoBilleteraLocal) }}.
                                Faltan Bs. {{ formatearPrecio(faltanteBilletera) }}.
                            </span>
                            Contacta al encargado para recargar tu billetera.
                        </div>
                    </div>
                </div>

                <!-- BANNER HORA LÍMITE -->
                <div
                    v-if="horaLimite"
                    class="mb-3 rounded-xl border overflow-hidden transition-all"
                    :class="{
                        'bg-emerald-50 border-emerald-300': estadoBanner === 'ok',
                        'bg-amber-50 border-amber-300': estadoBanner === 'cerca',
                        'bg-red-50 border-red-300': estadoBanner === 'bloqueado' || estadoBanner === 'fechaInvalida',
                        'bg-blue-50 border-blue-300': estadoBanner === 'lejana',
                        'bg-slate-50 border-slate-300': estadoBanner === 'sinFecha'
                    }"
                >
                    <div
                        class="px-3 py-2 flex items-center justify-between gap-2 border-b"
                        :class="{
                            'bg-emerald-100 border-emerald-200': estadoBanner === 'ok',
                            'bg-amber-100 border-amber-200': estadoBanner === 'cerca',
                            'bg-red-100 border-red-200': estadoBanner === 'bloqueado' || estadoBanner === 'fechaInvalida',
                            'bg-blue-100 border-blue-200': estadoBanner === 'lejana',
                            'bg-slate-100 border-slate-200': estadoBanner === 'sinFecha'
                        }"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="text-base flex-shrink-0">{{ iconoBanner }}</span>
                            <span
                                class="text-xs font-bold uppercase tracking-wide truncate"
                                :class="{
                                    'text-emerald-800': estadoBanner === 'ok',
                                    'text-amber-800': estadoBanner === 'cerca',
                                    'text-red-800': estadoBanner === 'bloqueado' || estadoBanner === 'fechaInvalida',
                                    'text-blue-800': estadoBanner === 'lejana',
                                    'text-slate-700': estadoBanner === 'sinFecha'
                                }"
                            >
                                {{ tituloBanner }}
                            </span>
                        </div>
                        <span
                            class="text-[10px] font-mono font-bold px-2 py-0.5 rounded-full flex-shrink-0 whitespace-nowrap"
                            :class="{
                                'bg-emerald-200 text-emerald-800': estadoBanner === 'ok',
                                'bg-amber-200 text-amber-800': estadoBanner === 'cerca',
                                'bg-red-200 text-red-800': estadoBanner === 'bloqueado' || estadoBanner === 'fechaInvalida',
                                'bg-blue-200 text-blue-800': estadoBanner === 'lejana',
                                'bg-slate-200 text-slate-700': estadoBanner === 'sinFecha'
                            }"
                        >
                            {{ chipBanner }}
                        </span>
                    </div>

                    <div class="px-3 py-2.5">
                        <p
                            class="text-[12px] leading-relaxed"
                            :class="{
                                'text-emerald-900': estadoBanner === 'ok',
                                'text-amber-900': estadoBanner === 'cerca',
                                'text-red-900': estadoBanner === 'bloqueado' || estadoBanner === 'fechaInvalida',
                                'text-blue-900': estadoBanner === 'lejana',
                                'text-slate-700': estadoBanner === 'sinFecha'
                            }"
                            v-html="fraseBanner"
                        ></p>
                    </div>
                </div>

                <!-- SELECTOR TIPO DE PRECIO -->
                <div class="bg-white rounded-xl shadow-sm p-3 mb-3 border border-gray-200">
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-tag text-primary-500 text-sm"></i>
                            <span class="text-xs font-medium text-gray-700">Tipo de Precio:</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button
                                @click="cambiarTipoPrecio('sin_factura')"
                                :disabled="cambiandoTipoPrecio || tipoPrecioLocal === 'sin_factura'"
                                class="px-3 py-1.5 rounded-md text-xs font-medium transition flex items-center gap-1.5"
                                :class="tipoPrecioLocal === 'sin_factura'
                                    ? 'bg-primary-600 text-white shadow-sm'
                                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                            >
                                <i class="fas fa-receipt text-[10px]"></i>
                                Sin Factura
                            </button>
                            <button
                                @click="cambiarTipoPrecio('con_factura')"
                                :disabled="cambiandoTipoPrecio || tipoPrecioLocal === 'con_factura'"
                                class="px-3 py-1.5 rounded-md text-xs font-medium transition flex items-center gap-1.5"
                                :class="tipoPrecioLocal === 'con_factura'
                                    ? 'bg-primary-600 text-white shadow-sm'
                                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                            >
                                <i class="fas fa-file-invoice-dollar text-[10px]"></i>
                                Con Factura
                            </button>
                        </div>
                    </div>
                    <p v-if="cambiandoTipoPrecio" class="text-[10px] text-primary-600 mt-2 flex items-center gap-1">
                        <i class="fas fa-sync fa-spin"></i>
                        Recalculando precios...
                    </p>
                </div>

                <!-- ALERTA PAGO PENDIENTE -->
                <div v-if="pagoPendienteLocal" class="bg-purple-50 border-l-4 border-purple-500 rounded-xl p-3 mb-3">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-qrcode text-purple-600 text-2xl"></i>
                        <div class="flex-1">
                            <h3 class="font-bold text-purple-800 text-sm">Tienes un pago pendiente</h3>
                            <p class="text-[11px] text-purple-700">
                                Monto: Bs. {{ Number(pagoPendienteLocal.Monto).toFixed(2) }} — Genera el QR para continuar.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- ALERTA: PRODUCTOS SIN MÍNIMO -->
                <div v-if="tieneProductosSinMinimo" class="bg-red-50 border-l-4 border-red-600 rounded-xl p-3 mb-3">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-ban text-red-600 text-base flex-shrink-0 mt-0.5"></i>
                        <div class="flex-1 min-w-0">
                            <h3 class="font-bold text-red-800 text-xs">Productos sin mínimo configurado</h3>
                            <p class="text-[10px] text-red-700 mt-0.5">
                                Los siguientes productos ya no tienen mínimo configurado. Contacta al administrador:
                            </p>
                            <ul class="mt-1.5 space-y-0.5">
                                <li v-for="prod in productosSinMinimoLocal" :key="prod.IdProducto"
                                    class="text-[10px] text-red-700 flex items-start gap-1.5">
                                    <i class="fas fa-circle text-[5px] mt-1.5 flex-shrink-0"></i>
                                    <span><strong>{{ prod.Codigo }}</strong> - {{ prod.Descripcion }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- ALERTA: CONTENEDORES INCOMPLETOS -->
                <div v-else-if="tieneContenedoresIncompletos" class="bg-amber-50 border-l-4 border-amber-600 rounded-xl p-3 mb-3">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-box-open text-amber-600 text-base flex-shrink-0 mt-0.5"></i>
                        <div class="flex-1 min-w-0">
                            <h3 class="font-bold text-amber-800 text-xs">Contenedores incompletos</h3>
                            <p class="text-[10px] text-amber-700 mt-0.5">
                                Los siguientes contenedores no están llenos. Debes completarlos antes de finalizar:
                            </p>
                            <ul class="mt-1.5 space-y-0.5">
                                <li v-for="c in contenedoresIncompletosLocal" :key="c.Codigo"
                                    class="text-[10px] text-amber-700 flex items-start gap-1.5">
                                    <i class="fas fa-circle text-[5px] mt-1.5 flex-shrink-0"></i>
                                    <span>
                                        <strong>Contenedor {{ c.Codigo }}:</strong>
                                        tiene {{ c.Actual }} und de {{ c.Capacidad }} und
                                        <span class="opacity-70">(faltan {{ c.Faltante }} und)</span>
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- ALERTA DE MÍNIMOS FALTANTES -->
                <div v-else-if="!cumpleTodos" class="bg-red-50 border-l-4 border-red-500 rounded-xl p-3 mb-3">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-exclamation-triangle text-red-500 text-base flex-shrink-0 mt-0.5"></i>
                        <div class="flex-1 min-w-0">
                            <h3 class="font-bold text-red-800 text-xs">No se puede finalizar el pedido</h3>
                            <p class="text-[10px] text-red-700 mt-0.5">Faltan cumplir los siguientes mínimos:</p>

                            <div v-if="faltantesGrupo.length > 0" class="mt-2">
                                <p class="text-[10px] font-bold text-indigo-700 mb-1">
                                    <i class="fas fa-layer-group mr-1"></i>Mínimos de Grupo:
                                </p>
                                <ul class="space-y-0.5">
                                    <li v-for="grupo in faltantesGrupo" :key="'g-' + grupo.IdGrupoAnalisis"
                                        class="text-[10px] text-red-700 flex items-start gap-1.5">
                                        <i class="fas fa-circle text-[5px] mt-1.5 flex-shrink-0"></i>
                                        <span>
                                            <strong>{{ grupo.NombreGrupo }}:</strong>
                                            faltan {{ grupo.Falta }} und
                                            <span class="opacity-70">(tienes {{ grupo.CantidadPedida }}, mínimo {{ grupo.CantidadMinima }})</span>
                                        </span>
                                    </li>
                                </ul>
                            </div>

                            <div v-if="faltantesProducto.length > 0" class="mt-2">
                                <p class="text-[10px] font-bold text-purple-700 mb-1">
                                    <i class="fas fa-box mr-1"></i>Mínimos de Producto:
                                </p>
                                <ul class="space-y-0.5">
                                    <li v-for="prod in faltantesProducto" :key="'p-' + prod.IdProducto"
                                        class="text-[10px] text-red-700 flex items-start gap-1.5">
                                        <i class="fas fa-circle text-[5px] mt-1.5 flex-shrink-0"></i>
                                        <span>
                                            <strong>{{ prod.NombreGrupo }}:</strong>
                                            faltan {{ prod.Falta }} und
                                            <span class="opacity-70">(tienes {{ prod.CantidadPedida }}, mínimo {{ prod.CantidadMinima }})</span>
                                        </span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PROGRESO OK -->
                <div v-else-if="progresoLocal.length > 0" class="bg-emerald-50 border-l-4 border-emerald-500 rounded-xl p-3 mb-3">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-check-circle text-emerald-500 text-base flex-shrink-0"></i>
                        <div class="flex-1">
                            <h3 class="font-bold text-emerald-800 text-xs">¡Todo listo!</h3>
                            <p class="text-[10px] text-emerald-700">
                                {{ esReapertura
                                    ? 'Todos los mínimos están cumplidos. Puedes finalizar y se cobrará la diferencia.'
                                    : (tieneBilleteraActiva
                                        ? 'Todos los mínimos están cumplidos. Puedes finalizar el pedido.'
                                        : 'Todos los mínimos están cumplidos. Puede generar el QR.') }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- CARD PRINCIPAL -->
                <div class="bg-white rounded-xl shadow-sm overflow-hidden border border-gray-200">

                    <!-- CABECERA -->
                    <div class="p-3 border-b border-gray-200 bg-gray-50">
                        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2">
                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                <div class="w-9 h-9 bg-primary-100 rounded-lg flex items-center justify-center flex-shrink-0">
                                    <i class="fas fa-user text-primary-600 text-sm"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-gray-800 truncate">
                                        {{ clienteNombre || 'Sin cliente' }}
                                    </div>
                                    <div class="text-[10px] text-gray-500 truncate mt-0.5">
                                        <i class="fas fa-store text-[8px] mr-1"></i>
                                        {{ sucursalNombre || 'Sin sucursal' }}
                                    </div>
                                </div>
                            </div>
                            <div class="text-[10px] text-gray-500 sm:text-right flex-shrink-0">
                                <p><span class="font-medium">Fecha:</span> {{ fechaPedido }}</p>
                                <p class="mt-0.5">
                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-bold"
                                        :class="tipoPrecioLocal === 'con_factura'
                                            ? 'bg-primary-100 text-primary-700'
                                            : 'bg-gray-200 text-gray-700'">
                                        {{ tipoPrecioTexto }}
                                    </span>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- PRODUCTOS CONSOLIDADOS -->
                    <div class="p-3 border-b border-gray-200 bg-primary-50/20">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <h2 class="text-xs font-semibold text-gray-700 flex items-center gap-1.5">
                                <i class="fas fa-boxes text-primary-500 text-[10px]"></i>
                                Resumen de Productos
                                <span class="text-[10px] text-gray-400 font-normal">
                                    ({{ productosConsolidados.length }} producto{{ productosConsolidados.length !== 1 ? 's' : '' }} · {{ formatearNumero(totalUnidades) }} und)
                                </span>
                            </h2>
                            <span class="text-[10px] font-bold text-primary-600 bg-primary-50 px-2 py-0.5 rounded-full">
                                Subtotal: Bs. {{ formatearPrecio(totalGeneral) }}
                            </span>
                        </div>

                        <div v-if="productosConsolidados.length === 0" class="text-center text-gray-400 py-6">
                            <p class="text-xs">No hay productos en este pedido</p>
                        </div>

                        <div v-else class="border border-gray-200 rounded-lg overflow-hidden bg-white">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="border-b border-gray-200 bg-gray-50/50 text-[9px] font-semibold text-gray-400 uppercase tracking-wider">
                                        <th class="py-2 px-3">Producto</th>
                                        <th class="py-2 px-3 text-center w-24">Estado</th>
                                        <th class="py-2 px-3 text-right w-20">Cant. Total</th>
                                        <th class="py-2 px-3 text-right w-20">Precio</th>
                                        <th class="py-2 px-3 text-right w-24 text-primary-600">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr
                                        v-for="producto in productosConsolidados"
                                        :key="producto.IdProducto"
                                        class="hover:bg-gray-50/80 transition"
                                        :class="{
                                            'bg-orange-50/40': getProgresoProducto(producto.IdProducto) && !getProgresoProducto(producto.IdProducto).Cumple,
                                            'bg-green-50/20': getProgresoProducto(producto.IdProducto) && getProgresoProducto(producto.IdProducto).Cumple
                                        }"
                                    >
                                        <td class="py-2 px-3 text-gray-700">
                                            {{ producto.Descripcion }}
                                        </td>
                                        <td class="py-2 px-3 text-center">
                                            <template v-if="getProgresoProducto(producto.IdProducto)">
                                                <span
                                                    class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-bold whitespace-nowrap"
                                                    :class="getProgresoProducto(producto.IdProducto).Cumple
                                                        ? 'bg-green-100 text-green-700'
                                                        : 'bg-orange-100 text-orange-700'"
                                                >
                                                    <i :class="getProgresoProducto(producto.IdProducto).Cumple ? 'fas fa-check-circle' : 'fas fa-exclamation-circle'"></i>
                                                    {{ getProgresoProducto(producto.IdProducto).Cumple
                                                        ? 'OK'
                                                        : `Falta ${formatearNumero(getProgresoProducto(producto.IdProducto).Falta)}` }}
                                                </span>
                                            </template>
                                            <template v-else>
                                                <span class="text-[9px] text-gray-300">—</span>
                                            </template>
                                        </td>
                                        <td class="py-2 px-3 text-right font-bold text-gray-800 tabular-nums">
                                            {{ formatearNumero(producto.CantidadTotal) }}
                                        </td>
                                        <td class="py-2 px-3 text-right text-gray-600 tabular-nums">
                                            Bs. {{ formatearPrecio(producto.Precio || 0) }}
                                        </td>
                                        <td class="py-2 px-3 text-right font-bold text-primary-600 tabular-nums">
                                            Bs. {{ formatearPrecio(producto.Subtotal || 0) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- DETALLE POR CONTENEDORES -->
                    <div class="p-3 border-b border-gray-200">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <h2 class="text-xs font-semibold text-gray-700 flex items-center gap-1.5">
                                <i class="fas fa-layer-group text-primary-500 text-[10px]"></i>
                                Detalle por Contenedores
                                <span class="text-[10px] text-gray-400 font-normal">
                                    ({{ totalContenedores }} contenedor{{ totalContenedores !== 1 ? 'es' : '' }})
                                </span>
                            </h2>
                        </div>

                        <div v-if="detallesLocal.length === 0" class="text-center text-gray-400 py-8">
                            <i class="fas fa-inbox text-2xl mb-1 block"></i>
                            <p class="text-xs">No hay productos en este pedido</p>
                        </div>

                        <div v-else class="space-y-2">
                            <div
                                v-for="(item, idx) in detallesLocal"
                                :key="idx"
                                class="border border-gray-200 rounded-lg overflow-hidden bg-white"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 bg-gray-50 border-b border-gray-200">
                                    <div class="flex items-center gap-1.5 flex-wrap min-w-0 flex-1">
                                        <span class="text-[9px] font-mono bg-primary-600 text-white px-1.5 py-0.5 rounded font-bold flex-shrink-0">
                                            #{{ idx + 1 }}
                                        </span>
                                        <span class="font-semibold text-gray-800 text-xs truncate">{{ item.Codigo }}</span>
                                        <span class="text-[9px] text-gray-500 bg-white px-1.5 py-0.5 rounded border border-gray-200 flex-shrink-0">
                                            Cap: {{ formatearNumero(item.CapacidadTotal) }}
                                        </span>
                                        <span
                                            v-if="item.SubClienteNombre"
                                            class="text-[9px] text-blue-700 bg-blue-100 px-1.5 py-0.5 rounded-full font-medium flex-shrink-0"
                                        >
                                            <i class="fas fa-user-tag mr-0.5"></i>
                                            {{ item.SubClienteNombre }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-1.5 flex-shrink-0">
                                        <span class="text-[10px] text-gray-500">
                                            {{ formatearNumero(item.total_unidades) }} und
                                        </span>
                                        <span class="text-[10px] font-bold text-emerald-600 bg-emerald-50 px-1.5 py-0.5 rounded-full">
                                            Bs. {{ formatearPrecio(item.subtotal || 0) }}
                                        </span>
                                        <button @click="abrirModalEdicion(item)" class="px-1.5 py-0.5 bg-primary-500 hover:bg-primary-600 text-white rounded text-[9px] transition" title="Editar">
                                            <i class="fas fa-pencil-alt"></i>
                                        </button>
                                        <button @click="eliminarContenedor(item)" class="px-1.5 py-0.5 bg-red-500 hover:bg-red-600 text-white rounded text-[9px] transition" title="Eliminar">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </div>
                                </div>

                                <div
                                    v-if="item.productos.length > 0 && item.productos[0].IdGrupoAnalisis && getProgresoGrupo(item.productos[0].IdGrupoAnalisis)"
                                    class="px-3 py-1.5 border-b flex items-center gap-2 flex-wrap"
                                    :class="getProgresoGrupo(item.productos[0].IdGrupoAnalisis).Cumple
                                        ? 'bg-green-50/40 border-green-100'
                                        : 'bg-indigo-50/40 border-indigo-100'"
                                >
                                    <i class="fas fa-layer-group text-[10px]"
                                       :class="getProgresoGrupo(item.productos[0].IdGrupoAnalisis).Cumple ? 'text-green-500' : 'text-indigo-500'"></i>
                                    <span class="text-[10px] font-bold"
                                          :class="getProgresoGrupo(item.productos[0].IdGrupoAnalisis).Cumple ? 'text-green-700' : 'text-indigo-700'">
                                        Mínimo del grupo:
                                    </span>
                                    <span class="text-[10px] font-bold tabular-nums"
                                          :class="getProgresoGrupo(item.productos[0].IdGrupoAnalisis).Cumple ? 'text-green-600' : 'text-indigo-600'">
                                        {{ formatearNumero(getProgresoGrupo(item.productos[0].IdGrupoAnalisis).CantidadPedida) }}
                                        /
                                        {{ formatearNumero(getProgresoGrupo(item.productos[0].IdGrupoAnalisis).CantidadMinima) }}
                                    </span>
                                    <span v-if="!getProgresoGrupo(item.productos[0].IdGrupoAnalisis).Cumple"
                                          class="text-[9px] text-orange-600 font-medium bg-orange-100 px-1.5 py-0.5 rounded-full">
                                        <i class="fas fa-exclamation-circle mr-0.5"></i>
                                        faltan {{ formatearNumero(getProgresoGrupo(item.productos[0].IdGrupoAnalisis).Falta) }}
                                    </span>
                                    <span v-else class="text-[9px] text-green-600 font-medium bg-green-100 px-1.5 py-0.5 rounded-full">
                                        <i class="fas fa-check-circle mr-0.5"></i>
                                        Cumple
                                    </span>
                                </div>

                                <div class="overflow-x-auto">
                                    <table class="w-full text-left border-collapse text-xs">
                                        <thead>
                                            <tr class="border-b border-gray-200 bg-gray-50/50 text-[9px] font-semibold text-gray-400 uppercase tracking-wider">
                                                <th class="py-1.5 px-3">Producto</th>
                                                <th class="py-1.5 px-3 text-right w-14">Cant.</th>
                                                <th class="py-1.5 px-3 text-right w-20">Precio</th>
                                                <th class="py-1.5 px-3 text-right w-24 text-primary-600">Subtotal</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100">
                                            <tr
                                                v-for="producto in item.productos"
                                                :key="producto.IdProducto"
                                                class="hover:bg-gray-50/80 transition"
                                            >
                                                <td class="py-1.5 px-3 text-gray-700 truncate max-w-[260px]" :title="producto.Descripcion">
                                                    {{ producto.Descripcion }}
                                                </td>
                                                <td class="py-1.5 px-3 text-right font-medium text-gray-800 tabular-nums">
                                                    {{ formatearNumero(producto.Cantidad) }}
                                                </td>
                                                <td class="py-1.5 px-3 text-right text-gray-600 tabular-nums">
                                                    Bs. {{ formatearPrecio(producto.Precio || 0) }}
                                                </td>
                                                <td class="py-1.5 px-3 text-right font-bold text-primary-600 tabular-nums">
                                                    Bs. {{ formatearPrecio((Number(producto.Cantidad) || 0) * (Number(producto.Precio) || 0)) }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div v-if="detallesLocal.length > 0" class="mt-3 pt-3 border-t-2 border-primary-200 flex justify-end">
                            <div class="flex items-center gap-4 sm:gap-6 flex-wrap justify-end">
                                <div class="text-right">
                                    <p class="text-[9px] text-gray-400 font-medium uppercase">Unidades</p>
                                    <p class="text-sm font-bold text-gray-700">{{ formatearNumero(totalUnidades) }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-[9px] text-gray-400 font-medium uppercase">Contenedores</p>
                                    <p class="text-sm font-bold text-gray-700">{{ totalContenedores }}</p>
                                </div>
                                <div class="pl-3 sm:pl-4 border-l-2 border-primary-200 text-right">
                                    <p class="text-[9px] text-primary-600 font-semibold uppercase">TOTAL GENERAL</p>
                                    <p class="text-xl font-extrabold text-primary-700 tabular-nums">Bs. {{ formatearPrecio(totalGeneral) }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- FECHA + TIPO ENTREGA + OBSERVACIONES -->
                    <div class="p-3 space-y-3">
                        <div v-if="esCiudad" class="flex flex-col sm:flex-row items-start sm:items-center gap-2">
                            <div class="w-32 flex-shrink-0">
                                <label class="text-[10px] font-medium text-gray-500">Tipo de entrega</label>
                            </div>
                            <div class="flex-1 w-full flex flex-wrap gap-2">
                                <label
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border cursor-pointer text-xs transition"
                                    :class="tipoEntrega === 'envio'
                                        ? 'bg-primary-50 border-primary-400 text-primary-700 font-semibold'
                                        : 'bg-white border-gray-300 text-gray-600 hover:bg-gray-50'"
                                >
                                    <input type="radio" value="envio" v-model="tipoEntrega" class="accent-primary-600" />
                                    <i class="fas fa-truck text-[10px]"></i>
                                    Envío
                                </label>
                                <label
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border cursor-pointer text-xs transition"
                                    :class="tipoEntrega === 'recojo_fabrica'
                                        ? 'bg-primary-50 border-primary-400 text-primary-700 font-semibold'
                                        : 'bg-white border-gray-300 text-gray-600 hover:bg-gray-50'"
                                >
                                    <input type="radio" value="recojo_fabrica" v-model="tipoEntrega" class="accent-primary-600" />
                                    <i class="fas fa-warehouse text-[10px]"></i>
                                    Recojo en Fábrica
                                </label>
                            </div>
                        </div>

                        <div v-if="esCiudad && !esRecojoFabrica && sucursalesEntrega.length > 0" class="flex flex-col sm:flex-row items-start sm:items-center gap-2">
                            <div class="w-32 flex-shrink-0">
                                <label class="text-[10px] font-medium text-gray-500">
                                    Sucursal de Entrega <span class="text-red-500">*</span>
                                </label>
                            </div>
                            <div class="flex-1 w-full">
                                <select
                                    v-model="idSucursalEntregaSeleccionada"
                                    class="w-full border rounded-md px-2.5 py-1 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none bg-white font-medium"
                                    :class="!idSucursalEntregaSeleccionada ? 'border-red-400 bg-red-50 text-red-700' : 'border-gray-300 text-gray-700'"
                                >
                                    <option :value="null" disabled>Seleccione una sucursal...</option>
                                    <option
                                        v-for="suc in sucursalesEntrega"
                                        :key="suc.IdSucursalEntrega"
                                        :value="suc.IdSucursalEntrega"
                                    >
                                        {{ suc.Nombre }} — Bs. {{ formatearPrecio(suc.Precio) }}
                                    </option>
                                </select>
                                <p v-if="!idSucursalEntregaSeleccionada" class="text-[9px] text-red-500 mt-0.5 flex items-center gap-1">
                                    <i class="fas fa-exclamation-circle text-[8px]"></i>
                                    Debes seleccionar una sucursal para poder finalizar el pedido.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-col sm:flex-row items-start sm:items-center gap-2">
                            <div class="w-32 flex-shrink-0">
                                <label class="text-[10px] font-medium text-gray-500">
                                    Fecha Entrega <span class="text-red-500">*</span>
                                </label>
                            </div>
                            <div class="flex-1 w-full">
                                <input
                                    type="date"
                                    v-model="fechaEntrega"
                                    :min="fechaMinima"
                                    class="w-full border border-gray-300 rounded-md px-2.5 py-1 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none bg-white"
                                    :class="{
                                        'border-red-500': errorFechaEntrega || fechaEsInvalida,
                                        'border-amber-400': fechaEsManana && !fueraDeHoraLimite && !errorFechaEntrega
                                    }"
                                />
                                <p v-if="errorFechaEntrega" class="text-[9px] text-red-500 mt-0.5 flex items-center gap-1">
                                    <i class="fas fa-exclamation-circle text-[8px]"></i>
                                    {{ errorFechaEntrega }}
                                </p>
                                <p v-else-if="fechaEsManana && fueraDeHoraLimite" class="text-[9px] text-red-500 mt-0.5 flex items-center gap-1">
                                    <i class="fas fa-clock text-[8px]"></i>
                                    Ya pasó la hora límite ({{ horaFormateada }}) para entrega mañana.
                                </p>
                                <p v-else class="text-[9px] text-gray-500 mt-0.5">
                                    <i class="fas fa-info-circle text-[8px] mr-0.5"></i>
                                    Mínimo 1 día después de hoy.
                                    <span v-if="horaLimite" class="text-amber-600 font-medium">
                                        Para entrega <strong>mañana</strong>, el pedido debe realizarse antes de las
                                        <strong>{{ horaFormateada }}</strong>.
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div v-if="esCiudad && !esRecojoFabrica && envioInfo" class="mt-2 p-3 rounded-lg border"
                            :class="esGratisLocal ? 'bg-emerald-50 border-emerald-200' : 'bg-amber-50 border-amber-200'">
                            <div class="flex items-center gap-2">
                                <i class="fas"
                                    :class="esGratisLocal ? 'fa-check-circle text-emerald-600' : 'fa-truck text-amber-600'"></i>
                                <div class="flex-1">
                                    <p class="text-sm font-bold"
                                        :class="esGratisLocal ? 'text-emerald-800' : 'text-amber-800'">
                                        {{ envioInfo.dia_nombre }} — {{ esGratisLocal ? '🎉 Envío GRATIS' : 'Envío con costo' }}
                                    </p>
                                    <p v-if="!esGratisLocal" class="text-[11px] text-amber-700 mt-0.5">
                                        Subtotal: Bs. {{ formatearPrecio(totalGeneral) }} +
                                        Envío: Bs. {{ formatearPrecio(costoEnvioLocal) }}
                                    </p>
                                    <p v-else class="text-[11px] text-emerald-700 mt-0.5">
                                        No se cobrará envío para esta fecha y sucursal.
                                    </p>
                                </div>
                                <p v-if="!esGratisLocal && costoEnvioLocal > 0"
                                    class="text-lg font-bold text-amber-800">
                                    Bs. {{ formatearPrecio(costoEnvioLocal) }}
                                </p>
                            </div>
                        </div>

                        <div v-if="esCiudad && esRecojoFabrica" class="mt-2 p-3 rounded-lg border bg-blue-50 border-blue-200">
                            <div class="flex items-center gap-2">
                                <i class="fas fa-warehouse text-blue-600"></i>
                                <p class="text-[11px] text-blue-800">
                                    Elegiste <strong>Recojo en Fábrica</strong>. No se cobrará envío.
                                </p>
                            </div>
                        </div>

                        <div v-if="esCiudad && !esRecojoFabrica && !esGratisLocal && costoEnvioLocal > 0"
                             class="mt-2 p-2.5 bg-amber-100 border border-amber-300 rounded-lg flex items-center justify-between">
                            <span class="text-xs font-bold text-amber-900">
                                <i class="fas fa-calculator mr-1"></i>Total con envío:
                            </span>
                            <span class="text-base font-extrabold text-amber-900 tabular-nums">
                                Bs. {{ formatearPrecio(totalAPagar) }}
                            </span>
                        </div>

                        <div v-if="verificandoEnvio" class="mt-2 text-xs text-gray-500">
                            <i class="fas fa-spinner fa-spin mr-1"></i> Verificando envío...
                        </div>

                        <div class="flex flex-col sm:flex-row items-start gap-2">
                            <div class="w-32 flex-shrink-0 pt-1">
                                <label class="text-[10px] font-medium text-gray-500">Observaciones</label>
                            </div>
                            <div class="flex-1 w-full">
                                <textarea
                                    v-model="observaciones"
                                    rows="2"
                                    placeholder="Notas adicionales (opcional)..."
                                    class="w-full border border-gray-300 rounded-md px-2.5 py-1 text-sm focus:ring-primary-500 focus:border-primary-500 outline-none bg-white resize-none"
                                ></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- FOOTER -->
                    <div class="p-3 bg-gray-50 border-t border-gray-200 flex flex-col sm:flex-row justify-end gap-2">
                        <button
                            @click="irAtras"
                            class="px-3 py-1.5 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-md text-xs font-medium transition flex items-center justify-center gap-1.5"
                        >
                            <i class="fas fa-arrow-left text-[10px]"></i>
                            Seguir agregando
                        </button>
                        <button
                            @click="abrirModalConfirmacion"
                            :disabled="loading || !puedeFinalizar || validandoHoraLimite || pedidoYaFinalizado"
                            class="px-4 py-1.5 rounded-md text-xs font-medium transition flex items-center justify-center gap-1.5 disabled:opacity-50 shadow-sm"
                            :class="puedeFinalizar
                                ? (tieneBilleteraActiva ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-emerald-600 hover:bg-emerald-700 text-white')
                                : 'bg-gray-300 text-gray-500 cursor-not-allowed'"
                        >
                            <i v-if="loading || validandoHoraLimite" class="fas fa-spinner fa-spin text-[10px]"></i>
                            <i v-else-if="pedidoYaFinalizado" class="fas fa-check-circle text-[10px]"></i>
                            <i v-else-if="tieneProductosSinMinimo" class="fas fa-ban text-[10px]"></i>
                            <i v-else-if="tieneContenedoresIncompletos" class="fas fa-box-open text-[10px]"></i>
                            <i v-else-if="fechaEsInvalida" class="fas fa-exclamation-triangle text-[10px]"></i>
                            <i v-else-if="fechaEsManana && fueraDeHoraLimite" class="fas fa-clock text-[10px]"></i>
                            <i v-else-if="tieneBilleteraActiva && !saldoSuficiente" class="fas fa-wallet text-[10px]"></i>
                            <i v-else-if="esCiudad && tipoEntrega === 'envio' && !idSucursalEntregaSeleccionada" class="fas fa-map-marker-alt text-[10px]"></i>
                            <i v-else-if="tieneBilleteraActiva" class="fas fa-check-circle text-[10px]"></i>
                            <i v-else-if="!puedeFinalizar" class="fas fa-ban text-[10px]"></i>
                            <i v-else class="fas fa-qrcode text-[10px]"></i>
                            {{ textoBoton }}
                        </button>
                    </div>
                </div>

            </div>
        </div>

        <!-- MODAL DE CONFIRMACIÓN -->
        <ConfirmModal
            v-model:visible="modalConfirmacionVisible"
            title="Finalizar Pedido"
            :message="tieneBilleteraActiva
                ? (esReapertura
                    ? `Se cobrará la DIFERENCIA de Bs. ${formatearPrecio(montoACobrarBilletera)} de tu billetera.\n\nTotal del pedido: Bs. ${formatearPrecio(totalGeneral)}\nYa cobrado: Bs. ${formatearPrecio(totalCobradoOriginal)}\nDiferencia: Bs. ${formatearPrecio(montoACobrarBilletera)}\n\nSaldo actual: Bs. ${formatearPrecio(saldoBilleteraLocal)}\nSaldo después: Bs. ${formatearPrecio(saldoDespues)}\n\n¿Confirmas finalizar el pedido?`
                    : `Se descontarán Bs. ${formatearPrecio(totalAPagar)} de tu billetera.\n\nSaldo actual: Bs. ${formatearPrecio(saldoBilleteraLocal)}\nSaldo después: Bs. ${formatearPrecio(saldoDespues)}\n\n¿Confirmas finalizar el pedido?`)
                : `Se generará un código QR por Bs. ${formatearPrecio(totalAPagar)}.${esCiudad && !esRecojoFabrica && !esGratisLocal && costoEnvioLocal > 0 ? ` (incluye Bs. ${formatearPrecio(costoEnvioLocal)} de envío)` : ''}\n\nEl cliente deberá escanearlo y pagarlo para que el pedido se registre.`"
            :confirm-text="tieneBilleteraActiva ? (esReapertura ? 'Sí, cobrar diferencia' : 'Sí, finalizar') : 'Sí, generar QR'"
            cancel-text="Cancelar"
            type="success"
            @confirm="finalizarPedido"
        />

        <!-- MODAL DE EDICIÓN NORMAL -->
        <CreateModalProductos
            v-if="!esProductoUnicoEdicion"
            :visible="modalEdicionVisible"
            :contenedor="contenedorSeleccionado"
            :idIdentificador="idIdentificador"
            :modoEdicion="true"
            :datosEdicion="contenedorSeleccionado?._datosEdicion || null"
            :subclientes="subclientes"
            :nombreOperador="operadorNombre"
            :idSubClienteOperadorDefault="contenedorSeleccionado?._datosEdicion?.IdSubClienteOperador || null"
            @close="modalEdicionVisible = false"
            @actualizar="actualizarContenedor"
        />

        <!-- MODAL DE EDICIÓN PRODUCTO ÚNICO (REJILLAS) -->
        <CreateModalContenedorProductoUnico
            v-if="esProductoUnicoEdicion"
            :visible="modalEdicionProductoUnicoVisible"
            :contenedor="contenedorSeleccionado"
            :idIdentificador="idIdentificador"
            :modoEdicion="true"
            :datosEdicion="contenedorSeleccionado?._datosEdicion || null"
            :subclientes="subclientes"
            :nombreOperador="operadorNombre"
            :idSubClienteOperadorDefault="contenedorSeleccionado?._datosEdicion?.IdSubClienteOperador || null"
            :tipoPrecio="tipoPrecioLocal"
            @close="modalEdicionProductoUnicoVisible = false"
            @actualizar="actualizarContenedor"
        />

        <!-- MODAL DE PAGO QR -->
        <PagoQRModal
            v-if="mostrarModalQR && qrActual"
            :pedido-id="pedido.IdPedidoCliente"
            :qr="qrActual"
            @pago-exitoso="onPagoExitoso"
            @cancelar="onCancelarQR"
            @expirado="onQRExpirado"
        />
    </div>
</template>

<style scoped>
@media (min-width: 1024px) {
    input, select, button, textarea {
        font-size: 13px !important;
    }
}

.tabular-nums {
    font-variant-numeric: tabular-nums;
}
</style>