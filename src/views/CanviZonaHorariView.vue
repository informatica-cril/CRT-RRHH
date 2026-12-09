<template>
  <div class="cz">
    <div class="page-header">
      <div>
        <h1 class="page-title">🔁 Canvi de zona o horari</h1>
        <p class="page-subtitle">Proposa el canvi des d'aquí. RRHH l'accepta o el rebutja; si l'accepta, es canvia sol.</p>
      </div>
    </div>

    <div v-if="carregant" class="card cz-buit">Carregant…</div>
    <div v-else-if="!dades.pot_proposar" class="card cz-buit">Aquesta opció és per a les persones de domiciliària.</div>

    <template v-else>
      <!-- Com ho tens ara -->
      <div class="card cz-ara">
        <div><span class="cz-etq">Ara tens la zona</span><b>{{ textZonaActual }}</b></div>
        <div><span class="cz-etq">Ara tens l'horari</span><b>{{ dades.ara?.horari?.nom || '—' }}</b></div>
      </div>

      <div v-if="enviada" class="card cz-ok">
        <div class="cz-ok-ico">✅</div>
        <h3>Proposta enviada</h3>
        <p class="text-muted">RRHH la revisarà. T'avisarem aquí quan hi hagi resposta.</p>
        <button class="btn btn-outline" @click="enviada = false">Fer-ne una altra</button>
      </div>

      <form v-else class="card cz-form" @submit.prevent="envia">
        <div class="cz-tabs" role="tablist">
          <button type="button" class="cz-tab" :class="{ sel: tipus === 'zona' }" @click="tipus = 'zona'">📍 Canvi de zona</button>
          <button type="button" class="cz-tab" :class="{ sel: tipus === 'horari' }" @click="tipus = 'horari'">🗓️ Canvi d'horari</button>
        </div>

        <!-- ZONA -->
        <template v-if="tipus === 'zona'">
          <p v-if="pendentDe('zona')" class="cz-avis">Ja tens una proposta de zona esperant resposta. Cancel·la-la a sota si en vols enviar una altra.</p>
          <template v-else>
            <template v-if="dades.tipus_zona === 'CP'">
              <label class="form-label">Quins codis postals vols?</label>
              <input v-model="cerca" class="form-input" placeholder="Cerca per codi o per barri (ex. 08010, Eixample)…" />
              <div class="cz-xips">
                <button v-for="c in codisFiltrats" :key="c.code" type="button" class="cz-xip" :class="{ sel: cps.includes(c.code) }"
                  :aria-pressed="cps.includes(c.code)" @click="alterna(cps, c.code)">
                  {{ c.code }} <small>{{ c.zone }}</small>
                </button>
              </div>
              <p class="text-small text-muted">Triats: <b>{{ cps.length }}</b><template v-if="cps.length"> · {{ [...cps].sort().join(', ') }}</template></p>
            </template>
            <template v-else>
              <label class="form-label">Quins municipis vols?</label>
              <div class="cz-xips">
                <button v-for="m in municipis" :key="m.code" type="button" class="cz-xip" :class="{ sel: munis.includes(m.code) }"
                  :aria-pressed="munis.includes(m.code)" @click="alterna(munis, m.code)">{{ m.name }}</button>
              </div>
            </template>
            <div class="cz-fila">
              <label class="form-label" for="cz-des">Des de quan?</label>
              <input id="cz-des" v-model="des" type="date" class="form-input cz-data" :min="avui" />
            </div>
          </template>
        </template>

        <!-- HORARI -->
        <template v-else>
          <p v-if="pendentDe('horari')" class="cz-avis">Ja tens una proposta d'horari esperant resposta. Cancel·la-la a sota si en vols enviar una altra.</p>
          <template v-else>
            <label class="form-label">Quin horari vols? Marca els dies que treballaràs i posa l'hora d'entrada i de sortida.</label>
            <div class="cz-dies">
              <div v-for="d in dies" :key="d.day" class="cz-dia" :class="{ off: !d.on }">
                <label class="cz-dia-nom"><input type="checkbox" v-model="d.on" /> {{ d.nom }}</label>
                <template v-if="d.on">
                  <input v-model="d.start" type="time" class="form-input cz-hora" :aria-label="'Entrada ' + d.nom" />
                  <span>a</span>
                  <input v-model="d.end" type="time" class="form-input cz-hora" :aria-label="'Sortida ' + d.nom" />
                </template>
                <span v-else class="text-small text-muted">No treballo</span>
              </div>
            </div>
            <p class="text-small text-muted">Total: <b>{{ totalHores }}</b>. L'horari es canvia quan RRHH accepti la proposta.</p>
          </template>
        </template>

        <template v-if="!pendentDe(tipus)">
          <label class="form-label" for="cz-motiu">Per què ho demanes?</label>
          <textarea id="cz-motiu" v-model="motiu" class="form-input" rows="3" placeholder="Explica-ho en poques paraules (mínim 10 lletres)…"></textarea>
          <p v-if="error" class="cz-error" role="alert">{{ error }}</p>
          <button class="btn btn-primary" :disabled="enviant || !pots">{{ enviant ? 'Enviant…' : 'Enviar la proposta' }}</button>
        </template>
      </form>

      <!-- Les meves propostes -->
      <div v-if="dades.sollicituds?.length" class="card cz-llista">
        <h3>Les meves propostes</h3>
        <div v-for="s in dades.sollicituds" :key="s.id" class="cz-item" :class="s.estat">
          <div class="cz-item-cap">
            <b>{{ s.tipus === 'zona' ? '📍 Zona' : '🗓️ Horari' }}</b>
            <span class="cz-estat" :class="s.estat === 'cancel·lada' ? 'cancel-lada' : s.estat">{{ nomEstat(s.estat) }}</span>
            <span class="text-small text-muted cz-data-env">{{ dataHora(s.created_at) }}</span>
          </div>
          <div class="text-small">{{ resumProposta(s) }}</div>
          <div class="text-small text-muted">«{{ s.motiu }}»</div>
          <div v-if="s.estat === 'acceptada'" class="text-small cz-bona">✓ Acceptada{{ s.resposta ? ': ' + s.resposta : '' }}. Ja està aplicada.</div>
          <div v-if="s.estat === 'rebutjada'" class="text-small cz-dolenta">✕ Rebutjada: {{ s.resposta }}. Tot continua igual.</div>
          <button v-if="s.estat === 'pendent'" class="btn btn-outline btn-sm" :disabled="enviant" @click="cancela(s)">Cancel·lar la proposta</button>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '../services/apiClient'
import { avisa } from '../utils/avisos'
import { confirma } from '../utils/dialegs'
import { getPostalCodeList, getMunicipalityList, VALLES_MUNICIPALITIES } from '../services/geolocation'
import { textCps } from '../utils/resumCps'

const carregant = ref(true)
const dades = ref({ pot_proposar: false, sollicituds: [] })
const tipus = ref('zona')
const cps = ref([])
const munis = ref([])
const cerca = ref('')
// Horari escrit a mà: un tram per dia (de dilluns a diumenge).
const dies = ref([[1, 'Dilluns'], [2, 'Dimarts'], [3, 'Dimecres'], [4, 'Dijous'], [5, 'Divendres'], [6, 'Dissabte'], [0, 'Diumenge']]
  .map(([day, nom]) => ({ day, nom, on: false, start: '08:00', end: '14:00' })))
const diesTriats = computed(() => dies.value.filter(d => d.on))
const minuts = (h) => Number(h.slice(0, 2)) * 60 + Number(h.slice(3, 5))
const totalHores = computed(() => {
  const m = diesTriats.value.reduce((t, d) => t + Math.max(0, minuts(d.end || '00:00') - minuts(d.start || '00:00')), 0)
  return `${Math.floor(m / 60)}h${m % 60 ? ' ' + (m % 60) + 'min' : ''} a la setmana`
})
const des = ref('')
const motiu = ref('')
const enviant = ref(false)
const enviada = ref(false)
const error = ref('')
const avui = new Date().toLocaleDateString('sv-SE')

const municipis = getMunicipalityList()
const nomMuni = (c) => VALLES_MUNICIPALITIES[c]?.name || c
const norm = (t) => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const codisFiltrats = computed(() => {
  const q = norm(cerca.value)
  return getPostalCodeList().filter(c => !q || c.code.includes(q) || norm(c.zone).includes(q))
})
const textZonaActual = computed(() => {
  const z = dades.value.ara?.zona
  if (!z) return '—'
  return z.postal_codes ? textCps(z.postal_codes) : (z.municipalities || []).map(nomMuni).join(', ')
})
const pendentDe = (t) => (dades.value.sollicituds || []).some(s => s.tipus === t && s.estat === 'pendent')
const pots = computed(() => {
  if (motiu.value.trim().length < 10) return false
  if (tipus.value === 'horari') return diesTriats.value.length > 0 && diesTriats.value.every(d => d.start && d.end && d.end > d.start)
  return dades.value.tipus_zona === 'CP' ? cps.value.length > 0 : munis.value.length > 0
})
const nomEstat = (e) => ({ pendent: 'Esperant resposta', acceptada: 'Acceptada', rebutjada: 'Rebutjada', 'cancel·lada': 'Cancel·lada' }[e] || e)
const dataHora = (d) => (d ? new Date(d).toLocaleDateString('ca-ES', { day: '2-digit', month: '2-digit', year: 'numeric' }) : '')
function alterna(llista, valor) {
  const k = llista.indexOf(valor)
  k >= 0 ? llista.splice(k, 1) : llista.push(valor)
}
function resumProposta(s) {
  if (s.tipus === 'horari') return `Horari: ${s.proposta_nom || '—'}`
  const p = s.proposta || {}
  return p.postal_codes ? `Zona: ${textCps(p.postal_codes)}` : `Zona: ${(p.municipalities || []).map(nomMuni).join(', ')}`
}

async function carrega() {
  try {
    dades.value = await api.get('/v1/canvis/meves')
    if (dades.value.pot_proposar) {
      // L'horari actual surt ja escrit: només cal tocar el que canvia.
      for (const d of dades.value.ara?.horari?.days || []) {
        const f = dies.value.find(x => x.day === d.day)
        if (f) Object.assign(f, { on: true, start: d.start, end: d.end })
      }
      // Es comença des de la zona actual: només cal tocar el que canvia.
      cps.value = [...(dades.value.ara?.zona?.postal_codes || [])]
      munis.value = [...(dades.value.ara?.zona?.municipalities || [])]
      api.post('/v1/canvis/meves/vistes').catch(() => {})
    }
  } catch (e) { avisa("No s'ha pogut carregar.", 'error') }
  carregant.value = false
}

async function envia() {
  error.value = ''
  enviant.value = true
  try {
    const cos = { tipus: tipus.value, motiu: motiu.value.trim() }
    if (tipus.value === 'horari') cos.days = diesTriats.value.map(d => ({ day: d.day, start: d.start, end: d.end }))
    else {
      if (dades.value.tipus_zona === 'CP') cos.postal_codes = cps.value
      else cos.municipalities = munis.value
      if (des.value) cos.data_efecte = des.value
    }
    await api.post('/v1/canvis', cos)
    motiu.value = ''; des.value = ''
    enviada.value = true
    await carrega()
  } catch (e) { error.value = e?.message || "No s'ha pogut enviar la proposta." }
  enviant.value = false
}

async function cancela(s) {
  if (!await confirma('Vols cancel·lar aquesta proposta?')) return
  enviant.value = true
  try { await api.post(`/v1/canvis/${s.id}/cancela`); await carrega() }
  catch (e) { avisa(e?.message || "No s'ha pogut cancel·lar.", 'error') }
  enviant.value = false
}

onMounted(carrega)
</script>

<style scoped>
.cz { max-width: 780px; margin: 0 auto; padding: 0 16px; }
.cz-dies { display: flex; flex-direction: column; gap: 6px; }
.cz-dia { display: flex; align-items: center; gap: 10px; padding: 6px 10px; border: 1px solid var(--color-border); border-radius: 10px; flex-wrap: wrap; }
.cz-dia.off { background: var(--color-bg); }
.cz-dia-nom { width: 120px; font-weight: 600; display: flex; gap: 8px; align-items: center; }
.cz-hora { width: auto; }
.cz-buit { padding: 28px; text-align: center; color: var(--color-text-secondary); }
.cz-ara { display: flex; gap: 28px; flex-wrap: wrap; padding: 16px 20px; margin-bottom: 14px; }
.cz-etq { display: block; font-size: .78rem; color: var(--color-text-secondary); text-transform: uppercase; letter-spacing: .04em; }
.cz-form { padding: 18px 20px; display: flex; flex-direction: column; gap: 10px; }
.cz-tabs { display: flex; gap: 8px; }
.cz-tab { flex: 1; padding: 12px; border-radius: 10px; border: 1px solid var(--color-border); background: var(--color-bg-card); font-size: 1rem; cursor: pointer; }
.cz-tab.sel { background: var(--color-primary); color: #fff; border-color: var(--color-primary); }
.cz-xips { display: flex; flex-wrap: wrap; gap: 6px; max-height: 260px; overflow: auto; padding: 4px 0; }
.cz-xip { border: 1px solid var(--color-border); background: var(--color-bg-card); border-radius: 999px; padding: 6px 12px; font-size: .9rem; cursor: pointer; }
.cz-xip small { color: var(--color-text-secondary); margin-left: 4px; }
.cz-xip.sel { background: var(--color-primary); color: #fff; border-color: var(--color-primary); }
.cz-xip.sel small { color: #dbeafe; }
.cz-fila { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.cz-data { width: auto; }
.cz-avis { background: #fff7ed; color: #9a3412; border-radius: 8px; padding: 10px 12px; }
.cz-error { color: #b91c1c; }
.cz-ok { padding: 28px; text-align: center; }
.cz-ok-ico { font-size: 2.2rem; }
.cz-llista { padding: 16px 20px; margin-top: 14px; }
.cz-item { border-top: 1px solid var(--color-border-light, #eef2f7); padding: 12px 0; display: flex; flex-direction: column; gap: 4px; align-items: flex-start; }
.cz-item-cap { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
.cz-estat { font-size: .76rem; font-weight: 700; border-radius: 999px; padding: 3px 10px; background: #fdecc8; color: #92400e; }
.cz-estat.acceptada { background: #dcfce7; color: #166534; }
.cz-estat.rebutjada { background: #fee2e2; color: #991b1b; }
.cz-estat.cancel-lada { background: #f1f5f9; color: #475569; }
.cz-bona { color: #15803d; }
.cz-dolenta { color: #b91c1c; }
</style>
