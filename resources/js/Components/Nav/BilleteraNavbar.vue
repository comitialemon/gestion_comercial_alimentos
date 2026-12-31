<script setup>
import { computed, watch, ref, onMounted, onUnmounted } from 'vue'
import { usePage, router } from '@inertiajs/vue3'
import { useBilletera } from '@/Composables/useBilletera'

const page = usePage()
const { saldoMasReciente, consultarSaldo } = useBilletera()

const billetera = computed(() => {
    if (saldoMasReciente.value) return saldoMasReciente.value
    return page.props.billetera || null
})

const tieneBilletera = computed(() => billetera.value?.tiene_billetera === true)
const estaActiva = computed(() => billetera.value?.activa === true)
const saldoBajo = computed(() => billetera.value?.saldo_bajo === true)
const saldoFormateado = computed(() => billetera.value?.saldo_formateado || '0,00')

const clasesBoton = computed(() => {
    if (!estaActiva.value) {
        return 'bg-gray-500/40 text-gray-200 cursor-not-allowed'
    }
    if (saldoBajo.value) {
        return 'bg-red-500/40 text-red-50 hover:bg-red-500/50'
    }
    return 'bg-white/15 text-white hover:bg-white/25'
})

const tooltip = computed(() => {
    if (!estaActiva.value) return 'Billetera inactiva — contacta al encargado'
    if (saldoBajo.value) return '⚠️ Saldo bajo. Recarga pronto.'
    return 'Ver mi billetera'
})

const animacion = ref(null)

watch(() => billetera.value?.saldo, (nuevo, viejo) => {
    if (viejo === undefined || nuevo === undefined) return
    if (nuevo === viejo) return

    if (nuevo > viejo) animacion.value = 'subio'
    else if (nuevo < viejo) animacion.value = 'bajo'

    setTimeout(() => {
        animacion.value = null
    }, 1500)
})

const irAMiBilletera = () => {
    if (!estaActiva.value) return
    router.visit('/operacion/pedidos/clientes-mayoristas/mi-billetera')
}

const refrescarSaldo = () => {
    if (tieneBilletera.value) {
        consultarSaldo()
    }
}

const handleVisibilityChange = () => {
    if (!document.hidden) {
        refrescarSaldo()
    }
}

const handleBilleteraActualizar = () => {
    refrescarSaldo()
}

onMounted(() => {
    refrescarSaldo()
    document.addEventListener('visibilitychange', handleVisibilityChange)
    window.addEventListener('billetera:actualizar', handleBilleteraActualizar)
})

onUnmounted(() => {
    document.removeEventListener('visibilitychange', handleVisibilityChange)
    window.removeEventListener('billetera:actualizar', handleBilleteraActualizar)
})
</script>

<template>
    <button
        v-if="tieneBilletera"
        @click="irAMiBilletera"
        :disabled="!estaActiva"
        :title="tooltip"
        class="flex items-center gap-2 px-3 py-1.5 rounded-full transition-all duration-300 flex-shrink-0"
        :class="[
            clasesBoton,
            animacion === 'subio' ? 'ring-2 ring-green-400 shadow-lg shadow-green-500/50' : '',
            animacion === 'bajo' ? 'ring-2 ring-red-400 shadow-lg shadow-red-500/50' : '',
        ]"
    >
        <i
            :class="estaActiva ? 'fas fa-wallet' : 'fas fa-lock'"
            class="text-sm sm:text-base"
        ></i>

        <div class="hidden sm:flex flex-col leading-tight text-left">
            <span class="text-[9px] uppercase tracking-wide opacity-80 font-medium">
                Saldo disponible
            </span>
            <span class="text-xs sm:text-sm font-bold whitespace-nowrap">
                Bs. {{ saldoFormateado }}
            </span>
        </div>

        <span class="sm:hidden text-xs font-bold whitespace-nowrap">
            Bs. {{ saldoFormateado }}
        </span>
    </button>
</template>

<style scoped>
button {
    transition: all 0.2s ease;
}

@keyframes pulse-green {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.05); }
}

button.ring-green-400 {
    animation: pulse-green 0.5s ease-in-out;
}
</style>