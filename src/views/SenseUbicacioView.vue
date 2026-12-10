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

    <div v-if="carregant" class="card su-buit">Carregant…</div>
    <div v-else-if="!persones.length" class="card su-buit">✓ Ningú ha fitxat sense ubicació en aquestes dates.</div>

    <div v-else class="card su-taula-card">
      <table class="table su-taula">
        <thead>
          <tr>
            <th>Persona</th>
            <th class="num">Sense ubicació</th>
            <th class="num">Fitxatges</th>
            <th>%</th>
            <th class="num" title="Sense motiu escrit: abans l'app ho anotava sola quan el GPS no responia">Sense motiu</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <template v-for="p in persones" :key="p.user_id">
            <tr :class="nivell(p.pct)">
              <td><b>{{ p.name }}</b><small v-if="MODALITATS[p.work_type]" class="text-muted"> · {{ MODALITATS[p.work_type] }}</small></td>
              <td class="num"><b>{{ p.fitxatges_sense }}</b></td>
              <td class="num">{{ p.fitxatges_total }}</td>
              <td>
                <div class="su-barra"><i :style="{ width: Math.min(100, p.pct) + '%' }"></i></div>
                <span class="su-pct">{{ p.pct }}%</span>
              </td>
              <td class="num">{{ p.automatiques }}</td>
              <td><button class="btn btn-outline btn-sm" @click="obre(p)">{{ obert === p.user_id ? 'Amagar' : 'Veure dies' }}</button></td>
            </tr>
            <tr v-if="obert === p.user_id" class="su-detall">
              <td colspan="6">
                <div v-if="!detall.length" class="text-muted">Carregant…</div>
                <div v-for="d in detall" :key="d.work_log_id + d.text" class="su-dia">
                  <router-link :to="`/work-logs/${d.work_log_id}/detail`">{{ d.date.split('-').reverse().join('/') }}</router-link>
                  <span class="su-etq" :class="d.automatica ? 'auto' : 'escrit'">{{ d.automatica ? 'Sense motiu' : 'Amb motiu' }}</span>
                  <span class="text-small">{{ d.text.replace(/^Registre manual sense GPS /, '') }}</span>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
      <p class="text-small text-muted su-peu">🔴 Més del 30% · 🟠 Entre el 15% i el 30%. Prem «Veure dies» per veure cada fitxatge i el motiu.</p>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/apiClient'
import { avisa } from '../utils/avisos'

const MODALITATS = { DOMICILIARIA: 'Domiciliària BCN', DOMICILIARIA_VALLES: 'Domiciliària Vallès', AMBULATORIA: 'Ambulatòria', DOMICILIARIA_AMBULATORIA: 'Domiciliària i Ambulatòria' }
const avui = new Date().toLocaleDateString('sv-SE')
const fa3 = new Date(); fa3.setMonth(fa3.getMonth() - 3); fa3.setDate(fa3.getDate() + 1)
const des = ref(fa3.toLocaleDateString('sv-SE'))
const fins = ref(avui)
const persones = ref([])
const carregant = ref(true)
const obert = ref(null)
const detall = ref([])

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
  try { detall.value = await api.get(`/v1/work-logs/sense-ubicacio/${p.user_id}?${qs()}`) }
  catch (e) { avisa("No s'ha pogut carregar el detall.", 'error') }
}

onMounted(carrega)
</script>

<style scoped>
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
.su-dia { display: flex; gap: 10px; align-items: baseline; padding: 4px 0; flex-wrap: wrap; }
.su-etq { font-size: .72rem; font-weight: 700; border-radius: 99px; padding: 2px 8px; }
.su-etq.auto { background: #fee2e2; color: #991b1b; }
.su-etq.escrit { background: #e0f2fe; color: #075985; }
.su-peu { padding: 10px 16px; margin: 0; }
</style>
