import { ref, computed } from 'vue'
import axios from 'axios'

// ============================================================
// ESTADO GLOBAL COMPARTIDO (singleton)
// Se comparte entre todos los componentes que usen el composable
// ============================================================
const saldoPolling = ref(null)
const pollingActivo = ref(false)
const pollingFinEn = ref(null)

let intervalo = null

// ============================================================
// COMPOSABLE
// ============================================================
export function useBilletera() {

    /**
     * Saldo más reciente disponible
     * Prioriza el polling (más fresco) sobre Inertia
     */
    const saldoMasReciente = computed(() => {
        if (saldoPolling.value?.tiene_billetera !== undefined) {
            return saldoPolling.value
        }
        return null
    })

    /**
     * Activa polling temporal (por N minutos)
     * Útil cuando el operador espera una recarga
     */
    const activarPollingTemporal = (minutos = 5) => {
        const nuevoFinEn = Date.now() + minutos * 60 * 1000
        pollingFinEn.value = nuevoFinEn

        if (pollingActivo.value) {
            return
        }

        pollingActivo.value = true
        consultarSaldo()

        intervalo = setInterval(() => {
            if (Date.now() > pollingFinEn.value) {
                desactivarPolling()
                return
            }
            consultarSaldo()
        }, 10000)
    }

    const desactivarPolling = () => {
        if (intervalo) {
            clearInterval(intervalo)
            intervalo = null
        }
        pollingActivo.value = false
        pollingFinEn.value = null
    }

    const consultarSaldo = async () => {
        try {
            const res = await axios.get(
                '/operacion/pedidos/clientes-mayoristas/mi-billetera/api/mi-saldo',
                { timeout: 5000 }
            )
            saldoPolling.value = res.data
        } catch (e) {
            // Silencioso
        }
    }

    /**
     * 🔥 Notifica a todos los componentes que usan useBilletera
     * que el saldo cambió y deben volver a consultarlo.
     * Se dispara después de finalizar un pedido, acreditar una recarga, etc.
     */
    const notificarCambioSaldo = () => {
        consultarSaldo()
        if (typeof window !== 'undefined') {
            window.dispatchEvent(new CustomEvent('billetera:actualizar'))
        }
    }

    const limpiar = () => {
        desactivarPolling()
        saldoPolling.value = null
    }

    return {
        saldoPolling,
        pollingActivo,
        saldoMasReciente,
        activarPollingTemporal,
        desactivarPolling,
        consultarSaldo,
        notificarCambioSaldo,
        limpiar,
    }
}