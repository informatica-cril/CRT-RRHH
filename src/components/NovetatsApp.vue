<template>
  <!-- Avís «BUM!»: surt un sol cop a cada persona quan Informàtica publica novetats (data/novetats.js) -->
  <div v-if="pendents.length" class="nv-fons">
    <div class="nv" role="dialog" aria-modal="true" aria-labelledby="nv-titol">
      <div class="nv-cap">
        <span class="nv-bum" aria-hidden="true">💥</span>
        <div>
          <h2 id="nv-titol">BUM! Novetats</h2>
          <p>{{ total === 1 ? 'Hi ha una cosa nova' : `Hi ha ${total} coses noves` }}</p>
        </div>
      </div>
      <!-- Cada punt en la seva targeta, agrupats per data de publicació (les més noves a dalt). -->
      <div class="nv-cos">
        <section v-for="g in grups" :key="g.data">
          <h3 v-if="g.data">{{ g.data }}</h3>
          <ul>
            <li v-for="p in g.punts" :key="p.text"><span class="nv-marca" aria-hidden="true">✓</span><span>{{ p.text }}</span></li>
          </ul>
        </section>
      </div>
      <div class="nv-botons">
        <button type="button" class="btn btn-primary nv-entesos" @click="entesos">Entesos</button>
        <button type="button" class="nv-guia" @click="veureGuia">Veure la guia d'ajuda</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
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

// La data de cada avís: la de publicació (app) o la del principi de l'id (codi).
const dia = (n) => String(n.num ? n.creada : n.id).slice(0, 10)
const textDia = (d) => /^\d{4}-\d{2}-\d{2}$/.test(d) ? new Date(d + 'T12:00:00').toLocaleDateString('ca-ES', { day: 'numeric', month: 'long' }) : ''
const grups = computed(() => {
  const perDia = new Map()
  for (const n of pendents.value) perDia.set(dia(n), [...(perDia.get(dia(n)) || []), ...n.punts])
  return [...perDia].sort(([a], [b]) => b.localeCompare(a)).map(([d, punts]) => ({ data: textDia(d), punts }))
})
const total = computed(() => grups.value.reduce((t, g) => t + g.punts.length, 0))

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
.nv-cap { display: flex; align-items: center; gap: 14px; padding: 20px 22px; background: linear-gradient(135deg, #084d8e, #2c3e78); color: #fff; }
.nv-cap h2 { margin: 0; color: #fff; font-size: 1.45rem; line-height: 1.2; }
.nv-cap p { margin: 2px 0 0; font-size: .9rem; opacity: .85; }
.nv-bum { font-size: 2.2rem; width: 56px; height: 56px; flex: 0 0 auto; display: flex; align-items: center; justify-content: center; background: rgba(255, 255, 255, .16); border-radius: 50%; }
.nv-cos { padding: 14px 18px 6px; overflow: auto; }
.nv-cos h3 { margin: 4px 0 8px; font-size: .72rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--color-text-secondary, #5b6677); }
.nv-cos ul { list-style: none; margin: 0 0 12px; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.nv-cos li { display: flex; gap: 12px; align-items: flex-start; padding: 11px 14px; border-radius: 12px; background: var(--color-bg, #f4f6fa); line-height: 1.45; }
.nv-marca { flex: 0 0 auto; width: 22px; height: 22px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: .75rem; font-weight: 700; background: #E0F3E4; color: #1E6B34; }
.nv-botons { display: flex; flex-direction: column; align-items: stretch; gap: 4px; padding: 6px 18px 14px; }
.nv-entesos { min-height: 50px; justify-content: center; font-size: 1.05rem; }
.nv-guia { min-height: 40px; background: none; border: 0; cursor: pointer; font-size: .9rem; text-decoration: underline; color: var(--color-text-secondary, #4a5568); }
@keyframes nv-bum { from { transform: scale(.4); opacity: 0; } to { transform: scale(1); opacity: 1; } }
@media (prefers-reduced-motion: reduce) { .nv { animation: none; } }
</style>
