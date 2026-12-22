<template>
  <div class="cf">
    <div class="page-header">
      <div>
        <h1 class="page-title">Control de fitxatges</h1>
        <p class="page-subtitle">Qui té fitxatges amb incidències i de quin tipus, mes a mes.</p>
      </div>
      <div class="page-actions cf-filtres">
        <input type="month" class="form-input" v-model="mes" :max="mesActual" aria-label="Mes" />
        <select v-if="perfils.length" class="form-select" v-model="perfil" aria-label="Departament">
          <option value="">Tots els departaments</option>
          <option v-for="p in perfils" :key="p" :value="p">{{ nomPerfil(p) }}</option>
        </select>
        <input type="search" class="form-input" v-model="cerca" placeholder="Cerca una persona" aria-label="Cerca una persona" />
      </div>
    </div>

    <p v-if="carregant" class="cf-estat" role="status">Carregant els fitxatges…</p>
    <div v-else-if="error" class="cf-estat" role="alert">
      <p>{{ error }}</p>
      <button type="button" class="btn btn-outline btn-sm" @click="carrega">Torna-ho a provar</button>
    </div>
    <p v-else-if="!total" class="cf-estat">No hi ha cap fitxatge per mostrar amb aquest filtre.</p>

    <template v-else>
      <section class="card cf-resum">
        <div class="cf-xifra">
          <strong>{{ percentatge(total - malament, total) }}%</strong>
          <span>dels fitxatges sense cap incidència</span>
          <small>{{ total - malament }} de {{ total }} · {{ ambIncidencies }} {{ ambIncidencies === 1 ? 'persona' : 'persones' }} amb alguna incidència</small>
        </div>
        <ul class="cf-tipus">
          <li v-for="t in perTipus" :key="t.clau">
            <button type="button" :class="{ actiu: tipus === t.clau }" :aria-pressed="tipus === t.clau" :disabled="!t.n"
              @click="tipus = tipus === t.clau ? '' : t.clau">
              <span class="cf-tipus-nom">{{ t.nom }}</span>
              <span class="cf-barra" aria-hidden="true"><i :style="{ width: (t.n / total) * 100 + '%' }"></i></span>
              <span class="cf-tipus-n">{{ t.n }} <small>({{ pct(t.n, total) }})</small></span>
            </button>
          </li>
        </ul>
        <p class="cf-nota">Un fitxatge pot tenir més d'una incidència. Els rebutjats i les jornades d'avui encara obertes no compten. Les sortides abans d'hora no es compten.</p>
      </section>

      <p v-if="!files.length" class="cf-estat">Ningú té incidències amb aquest filtre.</p>
      <div v-else class="card cf-llista">
        <div class="cf-fila cf-cap" aria-hidden="true">
          <span>Persona</span><span>Amb incidències</span><span>Què passa</span>
        </div>
        <div v-for="p in files" :key="p.id" class="cf-persona">
          <button type="button" class="cf-fila" :aria-expanded="obert === p.id" @click="obert = obert === p.id ? null : p.id">
            <span class="cf-nom">{{ p.nom }}</span>
            <span class="cf-pct" :class="nivell(p)">
              <strong>{{ percentatge(p.malament, p.total) }}%</strong>
              <small>{{ p.malament }} de {{ p.total }}</small>
            </span>
            <span class="cf-que">{{ descriu(p) }}</span>
          </button>
          <ul v-if="obert === p.id" class="cf-casos">
            <li v-for="c in p.casos" :key="c.id">
              <router-link :to="`/work-logs/${c.id}/detail`">{{ dataCurta(c.dia) }}</router-link>
              <span>{{ c.falla.map(f => curt(f, c.causa)).join(' · ') }}</span>
            </li>
          </ul>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { db } from '../services/db'
import { TIPUS, CAUSES, resumCompliment, percentatge } from '../utils/compliment'
import { diaLocal } from '../utils/diaLocal'

const avui = diaLocal(new Date().toISOString())
const mesActual = avui.slice(0, 7)
const mes = ref(mesActual)
const perfil = ref('')
const cerca = ref('')
const tipus = ref('')
const obert = ref(null)
const logs = ref([])
const perfilDe = ref({})
const carregant = ref(true)
const error = ref('')

async function carrega() {
  const demanat = mes.value
  carregant.value = true
  error.value = ''
  try {
    const r = await db.getWorkLogs(demanat)
    if (demanat !== mes.value) return
    logs.value = r
  } catch {
    if (demanat !== mes.value) return
    error.value = "No s'han pogut carregar els fitxatges."
  }
  carregant.value = false
}
watch(mes, (m) => { if (m) { obert.value = null; carrega() } })
onMounted(async () => {
  carrega()
  // El departament és només per filtrar: sense la llista de persones, la pantalla funciona igual.
  try {
    const persones = await db.getUsers()
    perfilDe.value = Object.fromEntries(persones.filter(u => u.job_profile).map(u => [u.id, u.job_profile]))
  } catch { /* sense filtre de departament */ }
})

const perfils = computed(() => [...new Set(Object.values(perfilDe.value))].sort())
const nomPerfil = p => p.replace(/_/g, ' ').toLowerCase().replace(/^./, c => c.toUpperCase())

const net = s => String(s).normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
const persones = computed(() => resumCompliment(logs.value, avui)
  .filter(p => !perfil.value || perfilDe.value[p.id] === perfil.value)
  .filter(p => net(p.nom).includes(net(cerca.value.trim()))))

const total = computed(() => persones.value.reduce((s, p) => s + p.total, 0))
const malament = computed(() => persones.value.reduce((s, p) => s + p.malament, 0))
const ambIncidencies = computed(() => persones.value.filter(p => p.malament).length)
const perTipus = computed(() => TIPUS
  .map(t => ({ ...t, n: persones.value.reduce((s, p) => s + (p.tipus[t.clau] || 0), 0) }))
  .sort((a, b) => b.n - a.n))

// Amb un tipus triat s'ordena pels casos d'aquell tipus; si no, pel percentatge amb incidències.
const files = computed(() => persones.value
  .filter(p => (tipus.value ? p.tipus[tipus.value] : p.malament))
  .sort((a, b) => (tipus.value ? b.tipus[tipus.value] - a.tipus[tipus.value] : b.malament / b.total - a.malament / a.total)
    || b.malament - a.malament || a.nom.localeCompare(b.nom, 'ca')))

const pct = (n, t) => (n && percentatge(n, t) === 0 ? '<1%' : `${percentatge(n, t)}%`)
const nivell = p => (p.malament / p.total >= 0.5 ? 'alt' : p.malament / p.total >= 0.2 ? 'mitja' : '')
const curt = (c, causa) => TIPUS.find(t => t.clau === c).curt + (c === 'ubicacio' ? `: ${CAUSES[causa]}` : '')
const causes = p => Object.entries(p.causes).map(([c, n]) => `${n} ${CAUSES[c]}`).join(', ')
const descriu = p => TIPUS.filter(t => p.tipus[t.clau])
  .map(t => `${t.curt} ${p.tipus[t.clau]}` + (t.clau === 'ubicacio' ? ` (${causes(p)})` : '')).join(' · ')
const dataCurta = d => d.split('-').reverse().join('/')
</script>

<style scoped>
.cf-filtres { display: flex; flex-wrap: wrap; gap: 8px; }
.cf-filtres > * { width: auto; min-width: 160px; }
.cf-estat { padding: 32px 0; color: var(--text-secondary); }
.cf-resum { display: grid; grid-template-columns: minmax(200px, 1fr) minmax(0, 2fr); gap: 24px; margin-bottom: 16px; }
.cf-xifra { display: flex; flex-direction: column; gap: 4px; }
.cf-xifra strong { font-size: 3.5rem; line-height: 1; font-variant-numeric: tabular-nums; }
.cf-xifra small, .cf-nota, .cf-pct small, .cf-tipus-n small { color: var(--text-secondary); }
.cf-tipus, .cf-casos { list-style: none; margin: 0; padding: 0; }
.cf-tipus button { display: grid; grid-template-columns: minmax(0, 14rem) minmax(40px, 1fr) 7rem; gap: 12px; align-items: center; width: 100%; min-height: 40px; padding: 4px 8px; border: 0; border-radius: 6px; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.cf-tipus button:hover:not(:disabled), .cf-tipus button.actiu { background: rgba(127, 127, 127, 0.14); }
.cf-tipus button:disabled { opacity: 0.55; cursor: default; }
.cf-barra { height: 8px; border-radius: 4px; background: rgba(127, 127, 127, 0.2); overflow: hidden; }
.cf-barra i { display: block; height: 100%; background: var(--color-primary, #084d8e); }
.cf-tipus-n { text-align: right; font-variant-numeric: tabular-nums; }
.cf-nota { grid-column: 1 / -1; margin: 0; font-size: 0.85rem; }
.cf-fila { display: grid; grid-template-columns: minmax(0, 1.4fr) 9rem minmax(0, 2fr); gap: 12px; align-items: center; width: 100%; padding: 10px 8px; border: 0; background: none; color: inherit; font: inherit; text-align: left; }
button.cf-fila { min-height: 48px; cursor: pointer; }
button.cf-fila:hover { background: rgba(127, 127, 127, 0.1); }
.cf-cap { font-size: 0.85rem; color: var(--text-secondary); }
.cf-persona { border-top: 1px solid rgba(127, 127, 127, 0.25); }
.cf-nom { font-weight: 600; overflow-wrap: anywhere; }
.cf-pct { display: flex; gap: 8px; align-items: baseline; font-variant-numeric: tabular-nums; }
.cf-pct.alt strong { color: var(--color-danger, #dc2626); }
.cf-pct.mitja strong { color: var(--color-warning, #b45309); }
.cf-casos { padding: 0 8px 12px 24px; }
.cf-casos li { display: flex; flex-wrap: wrap; gap: 12px; padding: 4px 0; }
@media (max-width: 700px) {
  .cf-filtres, .cf-filtres > * { width: 100%; }
  .cf-resum { grid-template-columns: minmax(0, 1fr); }
  .cf-tipus button { grid-template-columns: minmax(0, 1fr) auto; }
  .cf-barra { grid-column: 1 / -1; grid-row: 2; }
  .cf-cap { display: none; }
  .cf-fila { grid-template-columns: minmax(0, 1fr) auto; }
  .cf-que { grid-column: 1 / -1; }
}
</style>
