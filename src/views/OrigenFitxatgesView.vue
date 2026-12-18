<template>
  <div>
    <div class="page-header">
      <div>
        <h1 class="page-title">🧭 Origen dels fitxatges</h1>
        <p class="page-subtitle">Des d'on i amb quin dispositiu fitxa cada persona: centre, aparell, navegador i si porta ubicació. Només hi ha dades des que es va començar a anotar.</p>
      </div>
      <div class="page-actions" style="gap:8px;flex-wrap:wrap;">
        <button class="btn btn-outline" :disabled="exportant" @click="exportaCsv">{{ exportant ? 'Exportant…' : 'Exporta CSV' }}</button>
      </div>
    </div>

    <!-- Xifres del període -->
    <div class="stats-grid mb-lg">
      <div class="stat-card primary"><div class="stat-label">Fitxatges</div><div class="stat-value">{{ resum.total ?? '—' }}</div></div>
      <div class="stat-card"><div class="stat-label">Persones</div><div class="stat-value">{{ resum.persones_n ?? '—' }}</div></div>
      <div class="stat-card" :style="resum.sense_ubicacio ? 'border-left:3px solid var(--color-warning, #d97706);' : ''">
        <div class="stat-label">Sense ubicació</div><div class="stat-value">{{ resum.sense_ubicacio ?? '—' }}</div>
      </div>
      <div class="stat-card" :style="resum.permis_denegat ? 'border-left:3px solid var(--color-danger);' : ''">
        <div class="stat-label">Permís d'ubicació denegat</div><div class="stat-value" :style="resum.permis_denegat ? 'color:var(--color-danger);' : ''">{{ resum.permis_denegat ?? '—' }}</div>
      </div>
      <div class="stat-card"><div class="stat-label">Fora dels centres</div><div class="stat-value">{{ resum.fora_centres ?? '—' }}</div></div>
    </div>

    <!-- Filtres -->
    <div class="card mb-lg" style="padding:12px 16px;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
      <label class="text-small text-muted">Des de<br><input class="form-input" type="date" v-model="desde" style="width:145px;" /></label>
      <label class="text-small text-muted">Fins a<br><input class="form-input" type="date" v-model="fins" style="width:145px;" /></label>
      <label class="text-small text-muted">Persona<br>
        <PersonaCerca v-model="userId" :users="users" />
      </label>
      <label class="text-small text-muted">Moment<br>
        <select class="form-input" v-model="moment" style="width:120px;"><option value="">Tots</option><option value="ENTRADA">Entrada</option><option value="SORTIDA">Sortida</option></select>
      </label>
      <label class="text-small text-muted">Departament<br>
        <select class="form-input" v-model="departament" style="width:220px;"><option value="">Tots</option><option v-for="d in resum.departaments || []" :key="d.id" :value="d.id">{{ d.name }}</option></select>
      </label>
      <label class="text-small text-muted">Centre<br>
        <select class="form-input" v-model="centre" style="width:160px;"><option value="">Tots</option><option v-for="c in resum.centres || []" :key="c" :value="c">{{ c }}</option></select>
      </label>
      <label class="text-small text-muted">Ubicació<br>
        <select class="form-input" v-model="ubicacio" style="width:140px;"><option value="">Totes</option><option value="amb">Amb ubicació</option><option value="sense">Sense ubicació</option></select>
      </label>
      <label class="text-small text-muted">Permís d'ubicació<br>
        <select class="form-input" v-model="permis" style="width:150px;"><option value="">Tots</option><option value="granted">Concedit</option><option value="denied">Denegat</option><option value="prompt">Pendent</option></select>
      </label>
      <input class="form-input" style="width:200px;" v-model="cerca" placeholder="Cerca persona, IP o dispositiu…" />
      <button v-if="hiHaFiltres" class="btn btn-outline btn-sm" @click="netejaFiltres">Neteja filtres</button>
    </div>

    <!-- Vista: registre o resum per persona -->
    <div style="display:flex;gap:8px;margin-bottom:12px;">
      <button class="btn btn-sm" :class="vista === 'registre' ? 'btn-primary' : 'btn-outline'" @click="vista = 'registre'">Registre</button>
      <button class="btn btn-sm" :class="vista === 'persones' ? 'btn-primary' : 'btn-outline'" @click="vista = 'persones'">Per persona</button>
      <button class="btn btn-sm" :class="vista === 'dispositius' ? 'btn-primary' : 'btn-outline'" @click="vista = 'dispositius'">Dispositius</button>
    </div>

    <!-- Per persona -->
    <div v-if="vista === 'persones'" class="card">
      <div class="table-container">
        <table>
          <thead><tr>
            <th>Persona</th><th class="num" style="text-align:right;">Fitxatges</th><th class="num" style="text-align:right;">Sense ubicació</th><th>Últim fitxatge</th>
          </tr></thead>
          <tbody>
            <tr v-for="p in resum.persones || []" :key="p.user_id" style="cursor:pointer;" @click="filtraPersona(p.user_id)" title="Veure els seus fitxatges">
              <td><b>{{ p.name }}</b><small v-if="MODALITATS[p.work_type]" class="text-muted"> · {{ MODALITATS[p.work_type] }}</small></td>
              <td style="text-align:right;">{{ p.total }}</td>
              <td style="text-align:right;" :style="p.sense_ubicacio ? 'color:var(--danger, #dc2626);font-weight:600;' : ''">{{ p.sense_ubicacio || '—' }}</td>
              <td class="text-small">{{ formatData(p.ultim) }}<div class="text-muted">{{ [p.ultim_centre, p.ultim_dispositiu].filter(Boolean).join(' · ') }}</div></td>
            </tr>
            <tr v-if="!carregant && !(resum.persones || []).length"><td colspan="6" class="text-center text-muted" style="padding:32px;">Cap fitxatge anotat en aquest període</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Dispositius (tauletes, mòbils, ordinadors) -->
    <div v-else-if="vista === 'dispositius'" class="card">
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
        <button v-for="t in TIPUS" :key="t.v" class="btn btn-sm" :class="tipusSel === t.v ? 'btn-primary' : 'btn-outline'" @click="tipusSel = t.v">{{ t.n }} ({{ comptaTipus(t.v) }})</button>
      </div>
      <div class="table-container">
        <table>
          <thead><tr><th>Dispositiu</th><th>Tipus</th><th class="num" style="text-align:right;">Fitxatges</th><th>Qui l'ha fet servir</th><th>Últim ús</th></tr></thead>
          <tbody>
            <tr v-for="d in dispositiusVisibles" :key="d.tipus + d.dispositiu">
              <td><b>{{ d.dispositiu }}</b></td>
              <td>{{ d.tipus || '—' }}</td>
              <td style="text-align:right;">{{ d.registres }}</td>
              <td class="text-small"><span v-for="(p, i) in d.persones" :key="p.user_id"><a href="#" @click.prevent="filtraPersona(p.user_id)">{{ p.name }}</a> ({{ p.n }})<span v-if="i < d.persones.length - 1">, </span></span></td>
              <td class="text-small">{{ formatData(d.ultim) }}</td>
            </tr>
            <tr v-if="!carregant && !dispositiusVisibles.length"><td colspan="5" class="text-center text-muted" style="padding:32px;">Cap dispositiu en aquest període</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Registre -->
    <div v-else class="card">
      <div class="table-container">
        <table>
          <thead><tr>
            <th>Data</th><th>Persona</th><th>Moment</th><th>Centre</th><th>Dispositiu</th><th>Ubicació</th><th>Adreça IP</th>
          </tr></thead>
          <tbody>
            <tr v-for="l in logs" :key="l.id">
              <td style="white-space:nowrap;">{{ formatData(l.created_at) }}</td>
              <td><b>{{ l.user?.name || '—' }}</b><small v-if="MODALITATS[l.user?.work_type]" class="text-muted"> · {{ MODALITATS[l.user?.work_type] }}</small></td>
              <td><span class="badge" :class="l.action === 'FITXATGE_SORTIDA' ? 'badge-secondary' : 'badge-primary'">{{ l.action === 'FITXATGE_SORTIDA' ? 'Sortida' : 'Entrada' }}</span></td>
              <td :style="l.centre === 'Fora dels centres' ? '' : 'color:var(--color-primary, #2563eb);'">{{ l.centre || '—' }}</td>
              <td :title="l.user_agent || ''" style="min-width:170px;">
                <template v-if="l.dispositiu && (l.dispositiu.marca || l.dispositiu.model || l.dispositiu.so)">
                  <div>{{ [l.dispositiu.marca, l.dispositiu.model].filter(Boolean).join(' ') || l.dispositiu.so }}<span v-if="l.dispositiu.tipus" class="text-muted text-small"> · {{ l.dispositiu.tipus }}</span></div>
                  <div class="text-small text-muted">{{ l.dispositiu.navegador || '—' }}</div>
                </template>
                <span v-else class="text-muted">—</span>
              </td>
              <td style="white-space:nowrap;">
                <span v-if="l.ubicacio === true" style="color:var(--success, #16a34a);">📍 Amb ubicació</span>
                <span v-else-if="l.ubicacio === false" style="color:var(--danger, #dc2626);font-weight:600;" :title="l.description">⚠ Sense ubicació</span>
                <span v-else class="text-muted">—</span>
                <div v-if="l.permis_ubicacio" class="text-small" :style="l.permis_ubicacio === 'denied' ? 'color:var(--danger, #dc2626);' : 'color:var(--text-muted, #64748b);'">Permís {{ PERMISOS[l.permis_ubicacio] }}</div>
              </td>
              <td><code style="font-size:0.8rem;">{{ l.ip_address }}</code></td>
            </tr>
            <tr v-if="!carregant && logs.length === 0"><td colspan="7" class="text-center text-muted" style="padding:32px;">Cap fitxatge anotat amb aquests filtres</td></tr>
          </tbody>
        </table>
      </div>
      <div v-if="total" class="text-small text-muted" style="display:flex;justify-content:space-between;align-items:center;margin-top:12px;">
        <span>{{ total }} fitxatges · pàgina {{ pagina }} de {{ ultimaPagina }}</span>
        <div style="display:flex;gap:8px;">
          <button class="btn btn-outline btn-sm" :disabled="pagina <= 1 || carregant" @click="pagina--">‹ Anterior</button>
          <button class="btn btn-outline btn-sm" :disabled="pagina >= ultimaPagina || carregant" @click="pagina++">Següent ›</button>
        </div>
      </div>
    </div>
    <p class="rdl-notice">Dades d'origen del fitxatge (IP, centre i dispositiu) · Només per a administració i RRHH · Les exportacions queden registrades a l'auditoria</p>
  </div>
</template>

<script setup>
import PersonaCerca from './../components/PersonaCerca.vue'
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { db } from '../services/db'

const route = useRoute()
const MODALITATS = { DOMICILIARIA: 'Domiciliària', AMBULATORIA: 'Ambulatòria' }

// Per defecte, l'última setmana: és la pregunta habitual («com han fitxat aquests dies?»).
const iso = (d) => d.toISOString().slice(0, 10)
const fa7 = new Date(); fa7.setDate(fa7.getDate() - 6)
const desde = ref(iso(fa7))
const fins = ref(iso(new Date()))
const userId = ref('')
const departament = ref('')
const moment = ref('')
const centre = ref('')
const ubicacio = ref('')
const permis = ref('')
const PERMISOS = { granted: 'concedit', denied: 'denegat', prompt: 'pendent' }
const cerca = ref('')
const vista = ref('registre')
const pagina = ref(1)
const ultimaPagina = ref(1)
const total = ref(0)
const carregant = ref(false)
const exportant = ref(false)
const logs = ref([])
const users = ref([])
const resum = ref({})
const dispositius = ref([])
const tipusSel = ref('')
const TIPUS = [{ v: '', n: 'Tots' }, { v: 'mòbil', n: 'Mòbils' }, { v: 'ordinador', n: 'Ordinadors' }, { v: 'tauleta', n: 'Tauletes' }]
const comptaTipus = (t) => dispositius.value.filter(d => !t || d.tipus === t).length
const dispositiusVisibles = computed(() => dispositius.value.filter(d => !tipusSel.value || d.tipus === tipusSel.value))

const hiHaFiltres = computed(() => !!(userId.value || departament.value || moment.value || centre.value || ubicacio.value || permis.value || cerca.value))

function filtres() {
  const p = {}
  if (desde.value) p.desde = desde.value
  if (fins.value) p.fins = fins.value
  if (userId.value) p.user_id = userId.value
  if (departament.value) p.departament_id = departament.value
  if (moment.value) p.moment = moment.value
  if (centre.value) p.centre = centre.value
  if (ubicacio.value) p.ubicacio = ubicacio.value
  if (permis.value) p.permis = permis.value
  if (cerca.value.trim()) p.q = cerca.value.trim()
  return p
}

async function fetchData() {
  carregant.value = true
  try {
    const [r, s, dv] = await Promise.all([
      db.getOrigenFitxatges({ page: pagina.value, per_page: 100, ...filtres() }),
      db.getOrigenFitxatgesResum(filtres()),
      db.getOrigenDispositius(filtres()),
    ])
    dispositius.value = dv.dispositius
    logs.value = r.data
    ultimaPagina.value = r.last_page
    total.value = r.total
    resum.value = s
    if (!users.value.length) users.value = (await db.getUsers()).filter(u => u.role === 'worker' || u.role === 'coordinator')
  } catch (e) {
    console.error(e)
  } finally {
    carregant.value = false
  }
}

async function exportaCsv() {
  exportant.value = true
  try { await db.downloadOrigenFitxatgesCsv(filtres()) } catch (e) { console.error(e) } finally { exportant.value = false }
}

function netejaFiltres() { userId.value = departament.value = moment.value = centre.value = ubicacio.value = permis.value = cerca.value = '' }
function filtraPersona(id) { userId.value = id; vista.value = 'registre' }

onMounted(() => { if (route.query.permis) permis.value = String(route.query.permis); fetchData() })
let temporitzador = null
watch([desde, fins, userId, departament, moment, centre, ubicacio, permis, cerca], () => {
  clearTimeout(temporitzador)
  temporitzador = setTimeout(() => { pagina.value = 1; fetchData() }, 300)
})
watch(pagina, fetchData)

function formatData(d) { return d ? new Date(d).toLocaleString('ca-ES', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—' }
</script>
