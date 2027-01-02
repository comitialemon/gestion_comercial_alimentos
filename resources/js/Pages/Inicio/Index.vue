<script setup>
import { ref, computed } from 'vue'

const whatsapp = '59170000000' // tu número real
const wiki = 'https://commons.wikimedia.org/wiki/Special:FilePath/'
// Con tus fotos en public/img/, cambia por '/img/carne.jpg' y '/img/pollo.jpg'
const foto1 = wiki + encodeURIComponent('Salteñas de Bolivia.jpg') + '?width=900'
const foto2 = wiki + encodeURIComponent('Salteñas (Plaza Mayor)-2011-01.JPG') + '?width=900'

const salteñas = [
  { nombre: 'Salteña de carne', texto: 'Jugosa, con papa y el picante justo.', foto: foto1 },
  { nombre: 'Salteña de pollo', texto: 'Suave, sabrosa y bien rellena.', foto: foto2 },
]
const galletas = ['Galletas de mantequilla', 'Galletas de chocolate', 'Galletas de avena']

const pedido = ref({})
const agregar = (n) => { pedido.value[n] = (pedido.value[n] || 0) + 1 }
const items = computed(() => Object.entries(pedido.value).map(([n, c]) => `${c} × ${n}`))
const total = computed(() => Object.values(pedido.value).reduce((a, c) => a + c, 0))
const enlace = computed(() => items.value.length
  ? `https://wa.me/${whatsapp}?text=${encodeURIComponent('Hola Hamacas, quiero pedir:\n' + items.value.join('\n'))}`
  : `https://wa.me/${whatsapp}`)

const conMouse = window.matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)').matches
const pila = ref(null)
function inclinar(e, objetivo, grados) {
  if (!conMouse) return
  const r = e.currentTarget.getBoundingClientRect()
  const x = (e.clientX - r.left) / r.width - 0.5
  const y = (e.clientY - r.top) / r.height - 0.5
  objetivo.style.transform = `perspective(1000px) rotateY(${x * grados}deg) rotateX(${-y * grados}deg)`
}
const soltar = (objetivo) => { objetivo.style.transform = '' }
</script>

<template>
<div class="pagina">
<header class="caja">
    <nav><span class="logo">Hamacas</span><a href="#pedido">Hacer pedido</a></nav>
    <div class="hero">
        <div>
            <h1>Salteñas que se comen con cuidado</h1>
            <p>Jugosas, doraditas y recién horneadas. Y para la tarde, nuestras galletas.</p>
            <a class="boton" href="#salteñas">Ver los sabores</a>
        </div>
        <div class="escena" @pointermove="inclinar($event, pila, 22)" @pointerleave="soltar(pila)">
            <div ref="pila" class="pila">
                <img :src="foto1" alt="Salteñas bolivianas">
                <img :src="foto2" alt="Salteña recién servida">
            </div>
        </div>
    </div>
</header>

<section class="claro" id="salteñas">
    <div class="caja">
        <h2>Nuestras salteñas</h2>
        <div class="rejilla">
                            <article v-for="s in salteñas" :key="s.nombre" class="carta" @pointermove="inclinar($event, $event.currentTarget, 8)" @pointerleave="soltar($event.currentTarget)">
                    <img :src="s.foto" :alt="s.nombre" loading="lazy">
                    <div><h3>{{ s.nombre }}</h3><p>{{ s.texto }}</p>
                    <button type="button" @click="agregar(s.nombre)">Agregar al pedido</button></div>
                </article>
                    </div>
    </div>
</section>

<main class="caja">
    <section id="galletas">
        <h2>Galletas de la casa</h2>
                    <div v-for="g in galletas" :key="g" class="fila"><h3>{{ g }}</h3><button type="button" @click="agregar(g)">Agregar al pedido</button></div>
            </section>
    <section id="pedido" style="padding-bottom:5rem">
        <h2>Tu pedido</h2>
        <ul id="lista" aria-live="polite"><li v-if="!items.length">Agrega un producto para empezar.</li><li v-for="i in items" :key="i">{{ i }}</li></ul>
        <a class="boton" id="enviar" :href="enlace" target="_blank" rel="noopener">Enviar por WhatsApp</a>
    </section>
</main>
<a class="boton" id="flotante" href="#pedido">Pedido: {{ total }}</a>
<footer class="caja">
    <p>Hamacas. Dirección: (tu dirección). Horario: (tu horario).</p>
    <p>Fotos de muestra:
        <a href="https://commons.wikimedia.org/wiki/File:Salte%C3%B1as_de_Bolivia.jpg">EEJCC, CC BY-SA 4.0</a>;
        <a href="https://commons.wikimedia.org/wiki/File:Salte%C3%B1as_(Plaza_Mayor)-2011-01.JPG">Tamorlan, CC BY 3.0</a> (recortadas).</p>
</footer>
</div>
</template>

<style>
@import url('https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@800&family=Figtree:wght@400;600&display=swap');
html { scroll-behavior: smooth; }
body { margin: 0; }
</style>

<style scoped>
.pagina{--vino:#6e0228;--oro:#f9d553;--blanco:#fffaf0;--salida:cubic-bezier(.23,1,.32,1)}
*{box-sizing:border-box;margin:0;padding:0}
.pagina{min-height:100vh;font-family:Figtree,sans-serif;background:var(--vino);color:var(--blanco);line-height:1.5}
h1,h2,h3,.logo{font-family:'Bricolage Grotesque',sans-serif;line-height:1.05;text-wrap:balance}
.caja{width:min(1120px,90%);margin:auto}
a{color:inherit;text-decoration:none;font-weight:600}
nav{display:flex;justify-content:space-between;align-items:center;padding:1.3rem 0}
.logo{font-size:1.9rem;color:var(--oro)}
.hero{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:3rem;align-items:center;min-height:82vh}
h1{font-size:clamp(3rem,7vw,5.8rem);color:var(--oro);margin-bottom:1.2rem}
.hero p{font-size:1.2rem;max-width:40ch;margin-bottom:2rem}
.boton,button{font:600 1rem Figtree,sans-serif;border:2px solid var(--oro);border-radius:50px;padding:.8rem 1.6rem;background:var(--oro);color:var(--vino);cursor:pointer;display:inline-block;transition:transform .16s var(--salida)}
.boton:active,button:active{transform:scale(.97)}
:focus-visible{outline:3px solid var(--blanco);outline-offset:3px}
.escena{perspective:1100px;height:480px}
.pila{position:relative;height:100%;transform-style:preserve-3d;transition:transform .25s var(--salida)}
.pila img{position:absolute;object-fit:cover;border-radius:28px;box-shadow:0 40px 60px #0008}
.pila img:first-child{width:80%;height:78%;left:0;top:0}
.pila img:last-child{width:55%;height:52%;right:0;bottom:0;border:8px solid var(--oro);transform:translateZ(90px)}
.claro{background:var(--oro);color:var(--vino);padding:5rem 0}
h2{font-size:clamp(2.2rem,5vw,3.5rem);margin-bottom:2rem}
.rejilla{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:2rem}
.carta{background:var(--vino);color:var(--blanco);border-radius:24px;overflow:hidden;transition:transform .2s var(--salida)}
.carta img{width:100%;height:300px;object-fit:cover}
.carta div{padding:1.5rem}
.carta h3{font-size:1.7rem;color:var(--oro)}
.carta p{margin:.4rem 0 1.2rem}
#galletas{padding:5rem 0}
#galletas h2{color:var(--oro)}
.fila{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem;padding:1.3rem 0;border-bottom:1px solid #f9d55355}
.fila h3{font-size:1.5rem}
#lista{list-style:none;margin-bottom:1.5rem;font-size:1.2rem}
footer{padding:2rem 0;font-size:.85rem;border-top:1px solid #f9d55355}
footer a{text-decoration:underline}
#flotante{position:fixed;right:1rem;bottom:1rem;box-shadow:0 8px 24px #0009}
@media (prefers-reduced-motion:reduce){*{transition:none!important;scroll-behavior:auto!important}}
</style>