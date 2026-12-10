<template>
  <div>
    <div class="page-header">
      <div>
        <h1 class="page-title">🔁 Canvis de zona o horari</h1>
        <p class="page-subtitle">El que proposen les persones de domiciliària. Si l'acceptes, es canvia sol; si el rebutges, tot continua igual.</p>
      </div>
      <div class="page-actions">
        <div class="cv-filtre">
          <button class="cv-f" :class="{ sel: filtre === 'pendent' }" @click="filtre = 'pendent'">Pendents<span v-if="nPendents" class="cv-n">{{ nPendents }}</span></button>
          <button class="cv-f" :class="{ sel: filtre === '' }" @click="filtre = ''">Totes</button>
        </div>
      </div>
    </div>

    <div v-if="carregant" class="card cv-buit">Carregant…</div>
    <div v-else-if="!visibles.length" class="card cv-buit">{{ filtre === 'pendent' ? '✓ Cap proposta pendent.' : 'No hi ha propostes.' }}</div>

    <div v-else class="cv-llista">
      <div v-for="s in visibles" :key="s.id" class="card cv-item" :class="s.estat">
        <div class="cv-cap">
          <b>{{ s.user?.name }}</b>
          <span class="cv-tipus">{{ s.tipus === 'zona' ? '📍 Zona' : '🗓️ Horari' }}</span>
          <span class="cv-estat" :class="s.estat">{{ nomEstat(s.estat) }}</span>
          <span class="text-small text-muted cv-data">{{ dataHora(s.created_at) }}</span>
        </div>

        <div class="cv-compara">
          <div><span class="cv-etq">Ara</span>{{ textAra(s) }}</div>
          <div class="cv-fletxa">→</div>
          <div><span class="cv-etq">Proposa</span><b>{{ textProposta(s) }}</b>
            <span v-if="s.tipus === 'zona' && s.data_efecte" class="text-small text-muted"> · des del {{ dataDia(s.data_efecte) }}</span>
          </div>
        </div>
        <div class="cv-motiu">«{{ s.motiu }}»</div>

        <div v-if="s.estat === 'pendent'" class="cv-accions">
          <button class="btn btn-primary btn-sm" :disabled="desant === s.id" @click="accepta(s)">✓ Acceptar{{ s.tipus === 'zona' ? '' : ' i aplicar l\'horari' }}</button>
          <button class="btn btn-outline btn-sm" :disabled="desant === s.id" @click="rebutja(s)">✕ Rebutjar</button>
        </div>
        <div v-else class="text-small text-muted">
          {{ s.estat === 'acceptada' ? 'Acceptada' : 'Rebutjada' }} per {{ s.resolutor?.name || '—' }} el {{ dataHora(s.resolta_at) }}<template v-if="s.resposta"> · «{{ s.resposta }}»</template>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '../services/apiClient'
import { demana, confirma } from '../utils/dialegs'
import { avisa } from '../utils/avisos'
import { VALLES_MUNICIPALITIES } from '../services/geolocation'
import { textCps } from '../utils/resumCps'

const sollicituds = ref([])
const carregant = ref(true)
const desant = ref(null)
const filtre = ref('pendent')

const visibles = computed(() => sollicituds.value.filter(s => !filtre.value || s.estat === filtre.value))
const nPendents = computed(() => sollicituds.value.filter(s => s.estat === 'pendent').length)
const nomEstat = (e) => ({ pendent: 'Pendent', acceptada: 'Acceptada', rebutjada: 'Rebutjada' }[e] || e)
const dataHora = (d) => (d ? new Date(d).toLocaleString('ca-ES', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '')
const dataDia = (d) => String(d).slice(0, 10).split('-').reverse().join('/')
const nomMuni = (c) => VALLES_MUNICIPALITIES[c]?.name || c
const zonaText = (z) => (!z ? '—' : z.postal_codes ? textCps(z.postal_codes) : (z.municipalities || []).map(nomMuni).join(', '))

// El que té ara (si encara és pendent, el de ara mateix; si no, el que tenia en enviar-ho).
const textAra = (s) => {
  const ara = s.ara || s.abans
  return s.tipus === 'zona' ? zonaText(ara?.zona) : (ara?.horari?.nom || '—')
}
const textProposta = (s) => (s.tipus === 'zona' ? zonaText(s.proposta) : (s.proposta_nom || '—'))

async function carrega() {
  try { sollicituds.value = await api.get('/v1/canvis') } catch (e) { avisa("No s'han pogut carregar les propostes.", 'error') }
  carregant.value = false
}
function substitueix(nova) {
  const k = sollicituds.value.findIndex(x => x.id === nova.id)
  if (k >= 0) sollicituds.value[k] = nova
}

async function accepta(s) {
  const que = s.tipus === 'zona' ? `la zona de ${s.user?.name}` : `l'horari de ${s.user?.name}`
  if (!await confirma(`Acceptar la proposta? Es canviarà ${que} ara mateix, sense cap altre pas.`)) return
  desant.value = s.id
  try { substitueix(await api.post(`/v1/canvis/${s.id}/accepta`, {})); avisa('✓ Canvi acceptat i aplicat.') }
  catch (e) { avisa(e?.message || "No s'ha pogut acceptar.", 'error') }
  desant.value = null
}

async function rebutja(s) {
  const motiu = await demana('Per què es rebutja? Ho veurà la persona.', { obligatori: true, minim: 5, frases: 'rebuig_canvi' })
  if (motiu === null) return
  desant.value = s.id
  try { substitueix(await api.post(`/v1/canvis/${s.id}/rebutja`, { motiu })); avisa('Proposta rebutjada: tot continua igual.') }
  catch (e) { avisa(e?.message || "No s'ha pogut rebutjar.", 'error') }
  desant.value = null
}

onMounted(carrega)
</script>

<style scoped>
.cv-filtre { display: inline-flex; background: var(--color-bg-card); border: 1px solid var(--color-border); border-radius: 999px; padding: 3px; }
.cv-f { border: 0; background: none; padding: 6px 14px; border-radius: 999px; cursor: pointer; font-size: .88rem; color: var(--color-text); }
.cv-f.sel { background: var(--color-primary); color: #fff; }
.cv-n { margin-left: 6px; background: #d97706; color: #fff; border-radius: 999px; padding: 0 7px; font-size: .75rem; font-weight: 700; }
.cv-buit { padding: 28px; text-align: center; color: var(--color-text-secondary); }
.cv-llista { display: flex; flex-direction: column; gap: 12px; }
.cv-item { padding: 16px 18px; border-left: 4px solid #d97706; }
.cv-item.acceptada { border-left-color: #16a34a; opacity: .85; }
.cv-item.rebutjada { border-left-color: #b91c1c; opacity: .85; }
.cv-cap { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 8px; }
.cv-tipus { font-size: .8rem; font-weight: 600; background: var(--color-bg-hover); border-radius: 999px; padding: 3px 10px; }
.cv-estat { font-size: .76rem; font-weight: 700; border-radius: 999px; padding: 3px 10px; background: #fdecc8; color: #92400e; }
.cv-estat.acceptada { background: #dcfce7; color: #166534; }
.cv-estat.rebutjada { background: #fee2e2; color: #991b1b; }
.cv-data { margin-left: auto; }
.cv-compara { display: flex; gap: 14px; align-items: center; flex-wrap: wrap; background: var(--color-bg); border-radius: 8px; padding: 10px 12px; }
.cv-compara > div { flex: 1; min-width: 200px; word-break: break-word; }
.cv-fletxa { flex: 0 0 auto !important; min-width: 0 !important; font-size: 1.3rem; color: var(--color-text-secondary); }
.cv-etq { display: block; font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--color-text-secondary); }
.cv-motiu { margin: 10px 0; color: var(--color-text-secondary); font-style: italic; }
.cv-accions { display: flex; gap: 8px; flex-wrap: wrap; }
</style>
