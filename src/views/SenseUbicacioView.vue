<template>
  <div>
    <div class="page-header">
      <div>
        <h1 class="page-title">📍 Fitxatges sense ubicació</h1>
        <p class="page-subtitle">Quantes vegades ha fitxat cada persona sense GPS. A tothom li falla alguna vegada; el que cal mirar és qui ho fa molt més que la resta.</p>
      </div>
      <div class="page-actions su-rang">
        <label>Des de <input v-model="des" type="date" class="form-input" @change="carrega" /></label>
        <label>Fins a <input v-model="fins" type="date" class="form-input" @change="carrega" /></label>
      </div>
    </div>

    <!-- Una sola fila: l'estat en pestanyes (és el que es mira cada dia) i la resta en dos desplegables compactes. -->
    <div v-if="!carregant && persones.length" class="su-fila">
      <div class="su-tabs">
        <button v-for="f in FILTRES_ESTAT" :key="f[0]" type="button" :class="{ actiu: filtreEstat === f[0] }" @click="filtreEstat = f[0]">
          {{ f[1] }}<em v-if="f[0] !== 'tots'">{{ totalEstat(f[0]) }}</em>
        </button>
      </div>
      <select class="su-sel" :class="{ actiu: ambit }" v-model="ambit" aria-label="Àmbit">
        <option v-for="a in AMBITS" :key="a[0]" :value="a[0]">{{ a[1] }}</option>
      </select>
      <select class="su-sel" :class="{ actiu: filtre !== 'tots' }" v-model="filtre" aria-label="Motiu escrit">
        <option value="tots">Motiu: tots</option>
        <option value="sense">Sense motiu ({{ totalMotiu('sense') }})</option>
        <option value="amb">Amb motiu ({{ totalMotiu('amb') }})</option>
      </select>
      <select class="su-sel" :class="{ actiu: filtreCausa !== 'tots' }" :value="filtreCausa" aria-label="Causa" @change="posaCausa($event.target.value)">
        <option value="tots">Causa: qualsevol</option>
        <option value="denegat">🚫 Permís denegat ({{ totalCausa('denegat') }})</option>
        <option value="senyal">📡 Apagada / sense senyal ({{ totalCausa('senyal') }})</option>
      </select>
      <button v-if="hiHaFiltres" type="button" class="su-neteja" @click="netejaFiltres">✕ Netejar</button>
    </div>

    <div v-if="carregant" class="card su-buit">Carregant…</div>
    <div v-else-if="!persones.length" class="card su-buit">✓ Ningú ha fitxat sense ubicació en aquestes dates.</div>
    <div v-else-if="!personesVisibles.length" class="card su-buit">✓ Res pendent de revisar amb aquest filtre.</div>

    <div v-else class="card su-taula-card">
      <table class="table su-taula">
        <thead>
          <tr>
            <th>Persona</th>
            <th class="num" title="Fitxatges sense ubicació que encara no s'han revisat">⏳ Pendents</th>
            <th class="num">Sense ubicació</th>
            <th class="num">Fitxatges</th>
            <th>%</th>
            <th class="num" title="Fitxatges en què ha escrit el motiu de no tenir GPS">Amb motiu</th>
            <th class="num" title="Fitxatges sense motiu escrit: abans l'app ho anotava sola quan el GPS no responia">Sense motiu</th>
            <th title="Per què no hi havia ubicació: permís denegat al dispositiu, o permís concedit però la ubicació apagada / sense senyal">Causa</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <template v-for="p in personesVisibles" :key="p.user_id">
            <tr :class="[nivell(p.pct), { 'su-revisat': !p.pendents }]">
              <td><b>{{ p.name }}</b><small v-if="MODALITATS[p.work_type]" class="text-muted"> · {{ MODALITATS[p.work_type] }}</small></td>
              <td class="num"><span v-if="p.pendents" class="su-n pendent">{{ p.pendents }}</span><span v-else class="su-tot-ok">✓ Res a revisar</span></td>
              <td class="num"><b>{{ p.fitxatges_sense }}</b></td>
              <td class="num">{{ p.fitxatges_total }}</td>
              <td>
                <div class="su-barra"><i :style="{ width: Math.min(100, p.pct) + '%' }"></i></div>
                <span class="su-pct">{{ p.pct }}%</span>
              </td>
              <td class="num"><span class="su-n escrit" v-if="ambMotiu(p)">{{ ambMotiu(p) }}</span><span v-else class="text-muted">0</span></td>
              <td class="num"><span class="su-n auto" v-if="senseMotiu(p)">{{ senseMotiu(p) }}</span><span v-else class="text-muted">0</span></td>
              <td class="su-causes">
                <span v-if="p.causa_denegat" class="su-etq denegat su-clic" title="Permís de ubicació denegat al dispositiu. Clic per veure quins dies" @click="filtraCausa('denegat', p)">🚫 Denegat · {{ p.causa_denegat }}</span>
                <small v-for="d in (p.dispositius_denegat || [])" :key="d.nom + d.empresa" class="su-disp">{{ d.nom }}{{ d.empresa === true ? ' · d\'empresa' : d.empresa === false ? ' · personal' : '' }} ({{ d.vegades }})</small>
                <span v-if="p.causa_senyal" class="su-etq senyal su-clic" title="Permís concedit, però la ubicació estava apagada o sense senyal. Clic per veure quins dies" @click="filtraCausa('senyal', p)">📡 Apagada/sense senyal · {{ p.causa_senyal }}</span>
                <span v-if="p.causa_desconeguda" class="text-muted text-small" title="Fitxatges anteriors a l'enregistrament de la causa">Sense dada · {{ p.causa_desconeguda }}</span>
              </td>
              <td><button class="btn btn-outline btn-sm" @click="obre(p)">{{ obert === p.user_id ? 'Amagar' : 'Veure dies' }}</button></td>
            </tr>
            <tr v-if="obert === p.user_id" class="su-detall">
              <td colspan="9">
                <div v-if="carregantDetall" class="text-muted">Carregant…</div>
                <div v-else-if="!diesVisibles.length" class="text-muted">Cap dia amb aquest filtre.</div>
                <div v-if="!carregantDetall && dies.length > diesVisibles.length" class="su-amagats">
                  {{ dies.length - diesVisibles.length }} dia(es) d'aquesta persona amagats pel filtre.
                  <button class="btn btn-outline btn-sm" @click="filtreEstat = 'tots'; filtre = 'tots'">Mostrar-los tots</button>
                </div>
                <div v-for="d in diesVisibles" :key="d.work_log_id" class="su-dia" :class="[d.senseMotiu ? 'falta' : 'ok', d.causa ? 'causa-' + d.causa : '', { 'su-ja-revisat': d.status !== 'pending' && !d.causa }]">
                  <div class="su-dia-cap">
                    <b>{{ d.date.split('-').reverse().join('/') }}</b>
                    <span class="text-muted">{{ d.inici || '—' }} → {{ d.final || '—' }}</span>
                    <span class="su-estat" :class="d.status">{{ ESTATS[d.status] || d.status }}</span>
                    <span v-if="d.causa" class="su-etq" :class="d.causa">{{ CAUSES[d.causa] }}</span>
                    <router-link class="su-obre" :to="`/work-logs/${d.work_log_id}/detail`">Obrir el fitxatge →</router-link>
                  </div>
                  <div v-for="m in d.marques" :key="m.text" class="su-marca">
                    <span class="su-quina">{{ NOMS_MARCA[m.marca] || m.marca || 'Marca' }}</span>
                    <span class="su-etq" :class="m.automatica ? 'auto' : 'escrit'">{{ m.automatica ? '✕ Sense motiu' : '✓ Amb motiu' }}</span>
                    <span v-if="m.causa" class="su-etq" :class="m.causa">{{ CAUSES[m.causa] }}</span>
                    <span v-if="m.permis" class="text-small text-muted">Permís: {{ PERMISOS[m.permis] || m.permis }}</span>
                    <span v-if="!m.causa && !m.permis" class="text-small text-muted" title="Fitxatge anterior al 16/12: encara no es guardava la causa">Causa: sense dada (anterior al 16/12)</span>
                    <span class="text-small" :class="{ 'text-muted': m.automatica }">{{ m.automatica ? 'No va escriure res: l\'app ho va anotar sola' : m.motiu }}</span>
                  </div>
                  <SenseUbicacioNotes :work-log-id="d.work_log_id" :notes="d.notes || []" @update="n => actualitzaNotes(d.work_log_id, n)" />
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
      <p class="text-small text-muted su-peu">🔴 Més del 30% · 🟠 Entre el 15% i el 30%. Un cop un fitxatge s'aprova o es rebutja, ja no cal tornar-hi: per això per defecte només es veuen els «Pendents de revisar». Prem «Veure dies» per veure cada fitxatge i el motiu.</p>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '../services/apiClient'
import { avisa } from '../utils/avisos'
import { AMBITS, esDeLAmbit } from '../utils/modalitats'
import SenseUbicacioNotes from '../components/SenseUbicacioNotes.vue'

const MODALITATS = { DOMICILIARIA: 'Domiciliària BCN', DOMICILIARIA_VALLES: 'Domiciliària Vallès', AMBULATORIA: 'Ambulatòria', DOMICILIARIA_AMBULATORIA: 'Domiciliària i Ambulatòria' }
const avui = new Date().toLocaleDateString('sv-SE')
const fa3 = new Date(); fa3.setMonth(fa3.getMonth() - 3); fa3.setDate(fa3.getDate() + 1)
const des = ref(fa3.toLocaleDateString('sv-SE'))
const fins = ref(avui)
const persones = ref([])
const carregant = ref(true)
const obert = ref(null)
const detall = ref([])
const carregantDetall = ref(false)
const FILTRES_CAUSA = [['tots', 'Qualsevol'], ['denegat', '🚫 Permís denegat'], ['senyal', '📡 Apagada / sense senyal']]
const filtreCausa = ref('tots')
// Triar una causa ensenya tots els estats: els denegats solen estar ja aprovats o rebutjats i quedarien amagats.
function posaCausa(c) { filtreCausa.value = c; if (c !== 'tots') filtreEstat.value = 'tots' }
const comptaCausa = (p, c) => (c === 'denegat' ? p.causa_denegat : p.causa_senyal) || 0
function filtraCausa(c, p) { posaCausa(c); if (obert.value !== p.user_id) obre(p) }
const FILTRES = [['tots', 'Tots'], ['sense', 'Sense motiu'], ['amb', 'Amb motiu']]
const filtre = ref('tots')
// El que cal mirar de debò és qui té fitxatges PENDENTS de revisar; un cop aprovat o rebutjat, ja no compta per res.
const FILTRES_ESTAT = [['tots', 'Tots'], ['pendent', '⏳ Pendents'], ['aprovat', '✓ Aprovats'], ['rebutjat', '✕ Rebutjats']]
const filtreEstat = ref('pendent')
const ESTATS = { pending: 'Pendent', approved: 'Aprovat', rejected: 'Rebutjat', active: 'En curs' }
const CAUSES = { denegat: '🚫 Permís denegat', senyal: '📡 Ubicació apagada o sense senyal' }
const PERMISOS = { granted: 'concedit', denied: 'denegat', prompt: 'pendent' }
function actualitzaNotes(id, notes) { detall.value.forEach(m => { if (m.work_log_id === id) m.notes = notes }) }
const NOMS_MARCA = { inici: 'Entrada', final: 'Sortida' }

// Fitxatges amb i sense motiu (si el servidor encara no envia el recompte nou, s'aproxima per marques).
const senseMotiu = (p) => p.fitxatges_sense_motiu ?? Math.min(p.automatiques, p.fitxatges_sense)
const ambMotiu = (p) => p.fitxatges_sense - senseMotiu(p)
const comptaEstat = (p, e) => (e === 'pendent' ? p.pendents : e === 'aprovat' ? p.aprovats : p.rebutjats)
// Recomptes (en fitxatges, de tota la llista) per orientar-se sense haver de provar cada filtre.
const suma = (f) => persones.value.reduce((n, p) => n + (Number(f(p)) || 0), 0)
const totalEstat = (e) => suma(p => comptaEstat(p, e))
const totalMotiu = (m) => suma(p => (m === 'sense' ? senseMotiu(p) : ambMotiu(p)))
const totalCausa = (c) => suma(p => comptaCausa(p, c))
const ambit = ref('')
const hiHaFiltres = computed(() => !!ambit.value || filtreEstat.value !== 'pendent' || filtre.value !== 'tots' || filtreCausa.value !== 'tots')
function netejaFiltres() { ambit.value = ''; filtreEstat.value = 'pendent'; filtre.value = 'tots'; filtreCausa.value = 'tots' }
const personesVisibles = computed(() => persones.value.filter(p =>
  esDeLAmbit(p.work_type, ambit.value) &&
  (filtre.value === 'tots' || (filtre.value === 'sense' ? senseMotiu(p) > 0 : ambMotiu(p) > 0)) &&
  (filtreCausa.value === 'tots' || comptaCausa(p, filtreCausa.value) > 0) &&
  (filtreEstat.value === 'tots' || (comptaEstat(p, filtreEstat.value) || 0) > 0)))

// Les marques agrupades per fitxatge: un dia = una fila, amb l'entrada i la sortida a sota.
const dies = computed(() => {
  const per = new Map()
  for (const m of detall.value) {
    if (!per.has(m.work_log_id)) per.set(m.work_log_id, { ...m, marques: [] })
    per.get(m.work_log_id).marques.push(m)
  }
  const ordre = { inici: 0, final: 2 }
  return [...per.values()].map(d => ({
    ...d,
    marques: d.marques.sort((a, b) => (ordre[a.marca] ?? 1) - (ordre[b.marca] ?? 1)),
    senseMotiu: d.marques.some(m => m.automatica),
    causa: d.marques.some(m => m.causa === 'denegat') ? 'denegat' : (d.marques.some(m => m.causa === 'senyal') ? 'senyal' : null),
  })).sort((a, b) => b.date.localeCompare(a.date) || b.work_log_id - a.work_log_id)
})
const ESTAT_CLAU = { pending: 'pendent', approved: 'aprovat', rejected: 'rebutjat' }
const diesVisibles = computed(() => dies.value.filter(d =>
  (filtre.value === 'tots' || (filtre.value === 'sense' ? d.senseMotiu : !d.senseMotiu)) &&
  (filtreCausa.value === 'tots' || d.causa === filtreCausa.value) &&
  // Els dies amb permís denegat surten sempre (encara que ja estiguin aprovats o rebutjats): és el que RRHH ha de veure.
  (filtreEstat.value === 'tots' || ESTAT_CLAU[d.status] === filtreEstat.value || d.causa === 'denegat')))

const nivell = (pct) => (pct > 30 ? 'alt' : pct >= 15 ? 'mig' : '')
const qs = () => `des=${des.value}&fins=${fins.value}`

async function carrega() {
  carregant.value = true
  obert.value = null
  try { persones.value = (await api.get(`/v1/work-logs/sense-ubicacio?${qs()}`)).persones || [] }
  catch (e) { avisa(e?.message || "No s'ha pogut carregar.", 'error') }
  carregant.value = false
}
async function obre(p) {
  if (obert.value === p.user_id) { obert.value = null; return }
  obert.value = p.user_id
  detall.value = []
  carregantDetall.value = true
  try { detall.value = await api.get(`/v1/work-logs/sense-ubicacio/${p.user_id}?${qs()}`) }
  catch (e) { avisa("No s'ha pogut carregar el detall.", 'error') }
  carregantDetall.value = false
}

onMounted(carrega)
</script>

<style scoped>
.su-disp { display: block; color: var(--text-secondary); }
.su-rang { display: flex; gap: 10px; flex-wrap: wrap; }
.su-rang label { display: flex; align-items: center; gap: 6px; font-size: .85rem; color: var(--color-text-secondary); }
.su-rang .form-input { width: auto; }
.su-buit { padding: 28px; text-align: center; color: var(--color-text-secondary); }
.su-taula-card { padding: 0; overflow-x: auto; }
.su-taula { width: 100%; }
.su-taula .num { text-align: right; }
.su-taula tr.alt { background: #fef2f2; }
.su-taula tr.mig { background: #fff7ed; }
.su-barra { display: inline-block; width: 90px; height: 8px; background: var(--color-bg); border-radius: 99px; overflow: hidden; vertical-align: middle; margin-right: 6px; }
.su-barra i { display: block; height: 100%; background: #dc2626; }
tr.mig .su-barra i { background: #ea580c; }
tr:not(.alt):not(.mig) .su-barra i { background: #94a3b8; }
.su-pct { font-weight: 700; }
.su-detall td { background: var(--color-bg); }
.su-fila { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 12px; margin-bottom: 16px; }
.su-tabs { display: inline-flex; gap: 6px; flex-wrap: wrap; }
.su-tabs button { display: inline-flex; align-items: center; gap: 7px; border: 1px solid var(--color-border, #E2E8F0); background: var(--color-bg-card, #fff); color: var(--color-text-secondary, #718096); font: inherit; font-size: .86rem; font-weight: 600; padding: 7px 14px; border-radius: 999px; cursor: pointer; transition: all var(--transition-fast, 150ms ease); }
.su-tabs button:hover { border-color: var(--color-primary-subtle, #7BA3C9); color: var(--color-text, #1A202C); }
.su-tabs button.actiu { background: var(--color-primary, #1A3A5C); border-color: var(--color-primary, #1A3A5C); color: #fff; }
.su-tabs em { font-style: normal; font-size: .72rem; font-weight: 700; padding: 1px 7px; border-radius: 999px; background: rgba(113,128,150,.16); }
.su-tabs button.actiu em { background: rgba(255,255,255,.22); }
.su-sel { font: inherit; font-size: .86rem; font-weight: 600; padding: 7px 12px; border-radius: 999px; border: 1px solid var(--color-border, #E2E8F0); background: var(--color-bg-card, #fff); color: var(--color-text-secondary, #718096); cursor: pointer; }
.su-sel.actiu { border-color: var(--color-primary, #1A3A5C); color: var(--color-primary, #1A3A5C); background: var(--color-primary-bg, #E8F0F8); }
.su-neteja { margin-left: 4px; border: 0; background: transparent; color: var(--color-primary, #1A3A5C); font: inherit; font-size: .84rem; font-weight: 600; cursor: pointer; padding: 6px 4px; text-decoration: underline; text-underline-offset: 3px; }
@media (max-width: 720px) { .su-seg { flex-wrap: wrap; } .su-neteja { margin-left: 0; } }
.su-filtres { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 8px; }
.su-filtres-sec { margin-bottom: 12px; }
.su-filtre { border: 1px solid var(--color-border); background: var(--color-bg-card); border-radius: 999px; padding: 6px 14px; font-size: .85rem; cursor: pointer; }
.su-filtre.actiu { background: var(--color-primary); color: #fff; border-color: var(--color-primary); }
.su-n { font-weight: 700; border-radius: 99px; padding: 1px 8px; }
.su-n.auto { background: #fee2e2; color: #991b1b; }
.su-n.escrit { background: #e0f2fe; color: #075985; }
.su-n.pendent { background: #fef9c3; color: #854d0e; }
.su-tot-ok { color: var(--color-success, #16a34a); font-size: .8rem; font-weight: 600; white-space: nowrap; }
.su-taula tr.su-revisat { opacity: .55; }
.su-taula tr.su-revisat:hover { opacity: 1; }
.su-dia.su-ja-revisat { opacity: .6; }
.su-dia { background: var(--color-bg-card); border: 1px solid var(--color-border-light, #e5e7eb); border-left: 4px solid #94a3b8; border-radius: 8px; padding: 8px 12px; margin: 6px 0; }
.su-dia.falta { border-left-color: #dc2626; }
.su-dia.ok { border-left-color: #0284c7; }
.su-dia-cap { display: flex; gap: 10px; align-items: baseline; flex-wrap: wrap; margin-bottom: 4px; }
.su-obre { margin-left: auto; font-size: .8rem; }
.su-estat { font-size: .72rem; font-weight: 700; border-radius: 99px; padding: 1px 8px; background: #f1f5f9; color: #475569; }
.su-estat.approved { background: #dcfce7; color: #166534; }
.su-estat.pending { background: #fef9c3; color: #854d0e; }
.su-estat.rejected { background: #fee2e2; color: #991b1b; }
.su-marca { display: flex; gap: 10px; align-items: baseline; padding: 2px 0 2px 8px; flex-wrap: wrap; }
.su-quina { font-size: .78rem; font-weight: 700; min-width: 58px; color: var(--color-text-secondary); }
.su-etq { font-size: .72rem; font-weight: 700; border-radius: 99px; padding: 2px 8px; }
.su-etq.auto { background: #fee2e2; color: #991b1b; }
.su-etq.escrit { background: #e0f2fe; color: #075985; }
.su-etq.denegat { background: #fee2e2; color: #991b1b; }
.su-etq.senyal { background: #fef3c7; color: #92400e; }
.su-clic { cursor: pointer; }
.su-dia.causa-denegat { border-left-color: #991b1b; background: #fff5f5; }
.su-dia.causa-senyal { border-left-color: #d97706; background: #fffbeb; }
.su-causes { display: flex; flex-direction: column; gap: 3px; align-items: flex-start; }
.su-amagats { margin: 6px 0; font-size: .85rem; color: var(--color-text-secondary); display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.su-peu { padding: 10px 16px; margin: 0; }
</style>
