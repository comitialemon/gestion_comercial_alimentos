// resources/js/directives/noCerrarFuera.js
export default {
    mounted(el) {
        el._backdropHandler = (e) => {
            // Solo bloquea si el clic fue directamente en el backdrop (el propio elemento)
            if (e.target === el) {
                e.stopPropagation()
                e.preventDefault()
            }
        }
        // Usamos capture=true para interceptar antes que cualquier @click.self
        el.addEventListener('click', el._backdropHandler, true)
    },
    unmounted(el) {
        if (el._backdropHandler) {
            el.removeEventListener('click', el._backdropHandler, true)
        }
    }
}