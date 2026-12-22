<template>
  <!-- Avís «BUM!»: surt un sol cop a cada persona quan Informàtica publica novetats (data/novetats.js) -->
  <div v-if="pendents.length" class="nv-fons">
    <div class="nv" role="dialog" aria-modal="true" aria-labelledby="nv-titol">
      <div class="nv-cap">
        <span class="nv-bum" aria-hidden="true">💥</span>
        <h2 id="nv-titol">BUM! Novetats</h2>
      </div>
      <div class="nv-cos">
        <ul v-for="n in pendents" :key="n.id">
          <li v-for="p in n.punts" :key="p.text">{{ p.text }}</li>
        </ul>
      </div>
      <div class="nv-botons">
        <button type="button" class="btn btn-outline" @click="veureGuia">Veure la guia d'ajuda</button>
        <button type="button" class="btn btn-primary" @click="entesos">Entesos</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { novetatsPer } from '../data/novetats'
import { novetatsServidor } from '../services/novetats'

const authStore = useAuthStore()
const router = useRouter()
const pendents = ref([])
// Les del codi es recorden per data i les publicades des de l'app, pel número.
const clau = () => `cril:novetats:${authStore.userId}`
const clauApp = () => `cril:novetats-app:${authStore.userId}`
const vista = (k) => { try { return localStorage.getItem(k) || '' } catch (e) { return '' /* sense emmagatzematge: es torna a avisar */ } }
// A qui entra per primer cop no se li acumulen avisos vells.
const DIES_VIGENT = 30

async function mira() {
  pendents.value = []
  const usuari = authStore.userId
  if (!usuari) return
  const app = await novetatsServidor()
  if (usuari !== authStore.userId) return
  const vist = vista(clau())
  const vistApp = Number(vista(clauApp())) || 0
  const limit = new Date(Date.now() - DIES_VIGENT * 86400000).toISOString().slice(0, 10)
  pendents.value = [
    ...app.filter(n => n.num > vistApp && String(n.creada).slice(0, 10) >= limit),
    // Els `id` del codi comencen per la data: tot el que sigui posterior a l'últim vist és nou.
    ...novetatsPer(authStore).filter(n => n.id > vist),
  ]
}

function entesos() {
  const app = pendents.value.filter(n => n.num)
  const codi = pendents.value.filter(n => !n.num)
  try {
    if (app.length) localStorage.setItem(clauApp(), String(Math.max(...app.map(n => n.num))))
    if (codi.length) localStorage.setItem(clau(), codi[0].id)
  } catch (e) { /* res */ }
  pendents.value = []
}

function veureGuia() {
  entesos()
  router.push('/ajuda')
}

watch(() => authStore.userId, mira, { immediate: true })
</script>

<style scoped>
.nv-fons { position: fixed; inset: 0; z-index: 9100; background: rgba(15, 35, 60, .55); display: flex; align-items: center; justify-content: center; padding: 16px; }
.nv { width: min(460px, 100%); max-height: 100%; display: flex; flex-direction: column; background: var(--color-surface, #fff); color: var(--color-text, #1a202c); border-radius: 18px; overflow: hidden; box-shadow: 0 20px 60px rgba(0, 0, 0, .35); animation: nv-bum .45s cubic-bezier(.2, 1.6, .4, 1); }
.nv-cap { display: flex; align-items: center; gap: 12px; padding: 18px 20px; background: #084d8e; }
.nv-cap h2 { margin: 0; color: #fff; font-size: 1.5rem; }
.nv-bum { font-size: 2.4rem; }
.nv-cos { padding: 14px 20px; overflow: auto; }
.nv-cos ul { margin: 0; padding-left: 20px; line-height: 1.6; }
.nv-botons { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; padding: 0 20px 18px; }
.nv-botons .btn { min-height: 44px; }
@keyframes nv-bum { from { transform: scale(.4); opacity: 0; } to { transform: scale(1); opacity: 1; } }
@media (prefers-reduced-motion: reduce) { .nv { animation: none; } }
</style>
