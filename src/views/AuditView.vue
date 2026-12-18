<template>
  <div>
    <div class="page-header">
      <div><h1 class="page-title">Auditoria</h1><p class="page-subtitle">Qui ha fet què a l'app, quan i des de quin dispositiu. Serveix per comprovar qualsevol canvi.</p></div>
      <div class="page-actions" style="gap:8px;flex-wrap:wrap;">
        <button class="btn btn-outline" :disabled="exportant" @click="exportaCsv">{{ exportant ? 'Exportant…' : 'Exporta CSV' }}</button>
      </div>
    </div>

    <!-- Resum del període i dels filtres actuals -->
    <div class="stats-grid mb-lg">
      <div class="stat-card primary"><div class="stat-label">Registres</div><div class="stat-value">{{ resum.total ?? '—' }}</div></div>
      <div class="stat-card"><div class="stat-label">Persones diferents</div><div class="stat-value">{{ resum.persones ?? '—' }}</div></div>
      <div class="stat-card" :style="resum.accessos_fallits ? 'border-left:3px solid var(--color-warning, #d97706);' : ''">
        <div class="stat-label">Accessos fallits</div><div class="stat-value">{{ resum.accessos_fallits ?? '—' }}</div>
      </div>
      <div class="stat-card" :style="resum.sense_ubicacio ? 'border-left:3px solid var(--color-warning, #d97706);' : ''">
        <div class="stat-label">Fitxatges sense ubicació</div><div class="stat-value">{{ resum.sense_ubicacio ?? '—' }}<span v-if="resum.amb_ubicacio" class="text-small text-muted"> / {{ (resum.sense_ubicacio || 0) + resum.amb_ubicacio }}</span></div>
      </div>
    </div>

    <!-- Activitat per dia + accions més freqüents -->
    <div v-if="resum.per_dia && resum.per_dia.length" class="card mb-lg" style="padding:16px;display:grid;grid-template-columns:2fr 1fr;gap:24px;">
      <div>
        <div class="text-small text-muted" style="margin-bottom:6px;">Activitat per dia</div>
        <div style="display:flex;align-items:flex-end;gap:2px;height:70px;">
          <div v-for="d in resum.per_dia" :key="d.dia" :title="`${d.dia}: ${d.n} registres`"
               :style="{ flex: 1, minWidth: '2px', height: Math.max(4, (d.n / maxDia) * 100) + '%', background: 'var(--color-primary, #2563eb)', borderRadius: '2px 2px 0 0', opacity: .85 }"></div>
        </div>
        <div class="text-small text-muted" style="display:flex;justify-content:space-between;margin-top:4px;"><span>{{ resum.per_dia[0].dia }}</span><span>{{ resum.per_dia[resum.per_dia.length - 1].dia }}</span></div>
      </div>
      <div>
        <div class="text-small text-muted" style="margin-bottom:6px;">Accions més freqüents</div>
        <div v-for="a in resum.per_accio" :key="a.action" class="text-small" style="display:flex;justify-content:space-between;gap:8px;cursor:pointer;" @click="accio = a.action">
          <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">{{ etiqueta('auditoria', a.action) }}</span><b>{{ a.n }}</b>
        </div>
      </div>
    </div>

    <!-- Filtres -->
    <div class="card mb-lg" style="padding:12px 16px;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
      <label class="text-small text-muted">Des de<br><input class="form-input" type="date" v-model="desde" style="width:145px;" /></label>
      <label class="text-small text-muted">Fins a<br><input class="form-input" type="date" v-model="fins" style="width:145px;" /></label>
      <label class="text-small text-muted">Persona<br>
        <PersonaCerca v-model="userId" :users="users" />
      </label>
      <label class="text-small text-muted">Acció<br>
        <select class="form-input" v-model="accio" style="width:230px;"><option value="">Totes</option><option v-for="a in resum.accions || []" :key="a" :value="a">{{ etiqueta('auditoria', a) }}</option></select>
      </label>
      <label class="text-small text-muted">Departament<br>
        <select class="form-input" v-model="departament" style="width:220px;"><option value="">Tots</option><option v-for="d in resum.departaments || []" :key="d.id" :value="d.id">{{ d.name }}</option></select>
      </label>
      <label class="text-small text-muted">Centre<br>
        <select class="form-input" v-model="centre" style="width:160px;"><option value="">Tots</option><option v-for="c in resum.centres || []" :key="c" :value="c">{{ c }}</option></select>
      </label>
      <label class="text-small text-muted">Ubicació<br>
        <select class="form-input" v-model="ubicacio" style="width:150px;"><option value="">Totes</option><option value="amb">Amb ubicació</option><option value="sense">Sense ubicació</option></select>
      </label>
      <label class="text-small" style="display:flex;gap:6px;align-items:center;padding-bottom:8px;"><input type="checkbox" v-model="nomesAvisos" /> Només avisos</label>
      <input class="form-input" style="width:220px;" v-model="cerca" placeholder="Cerca persona, IP, dispositiu o detall…" />
      <button v-if="hiHaFiltres" class="btn btn-outline btn-sm" @click="netejaFiltres">Neteja filtres</button>
    </div>

    <div class="card">
      <div class="table-container">
        <table>
          <thead>
            <tr>
              <th>{{ t('date') }}</th>
              <th>{{ t('employee') }}</th>
              <th>{{ t('action') }}</th>
              <th>{{ t('details') }}</th>
              <th>Ubicació</th>
              <th>Dispositiu</th>
              <th>{{ t('ip_address') }}</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="log in logs" :key="log.id">
              <tr style="cursor:pointer;" @click="obert = obert === log.id ? null : log.id">
                <td>{{ formatDateTime(log.created_at) }}</td>
                <td>{{ getUserName(log.user_id) }}</td>
                <td><span class="badge" :class="classeAccio(log)" :title="log.action">{{ textAccio(log) }}</span></td>
                <td style="max-width:300px;overflow:hidden;text-overflow:ellipsis;">{{ log.description || '—' }}</td>
                <td style="white-space:nowrap;">
                  <span v-if="log.ubicacio === true" style="color:var(--success, #16a34a);">📍 Amb ubicació</span>
                  <span v-else-if="log.ubicacio === false" style="color:var(--danger, #dc2626);font-weight:600;">⚠ Sense ubicació</span>
                  <span v-else class="text-muted">—</span>
                  <div v-if="potVeureUbicacio(log)"><router-link :to="`/work-logs/${log.entity_id}/detail`" class="text-small" title="Obre el fitxatge: la consulta de les coordenades queda registrada">Veure ubicació →</router-link></div>
                  <div v-if="log.permis_ubicacio" class="text-small" :style="log.permis_ubicacio === 'denied' ? 'color:var(--danger, #dc2626);' : 'color:var(--text-muted, #64748b);'">Permís {{ { granted: 'concedit', denied: 'denegat', prompt: 'pendent' }[log.permis_ubicacio] }}</div>
                </td>
                <td :title="log.user_agent || ''" style="min-width:170px;">
                  <template v-if="log.dispositiu && (log.dispositiu.marca || log.dispositiu.model || log.dispositiu.so)">
                    <div>{{ [log.dispositiu.marca, log.dispositiu.model].filter(Boolean).join(' ') || log.dispositiu.so }}<span v-if="log.dispositiu.tipus" class="text-muted text-small"> · {{ log.dispositiu.tipus }}</span></div>
                    <div class="text-small text-muted">{{ log.dispositiu.navegador || '—' }}<span v-if="log.dispositiu.so && (log.dispositiu.marca || log.dispositiu.model)"> · {{ log.dispositiu.so }}</span></div>
                  </template>
                  <span v-else class="text-muted">—</span>
                </td>
                <td>
                  <code style="font-size:0.8rem;">{{ log.ip_address }}</code>
                  <div v-if="log.centre" class="text-small" :class="log.centre === 'Fora dels centres' ? 'text-muted' : ''" :style="log.centre === 'Fora dels centres' ? '' : 'color:var(--color-primary, #2563eb);'">{{ log.centre }}</div>
                </td>
              </tr>
              <tr v-if="obert === log.id">
                <td colspan="7" style="background:var(--bg-secondary, #f8fafc);">
                  <div class="text-small" style="display:grid;grid-template-columns:150px 1fr;gap:4px 12px;padding:6px 0;">
                    <span class="text-muted">Registre</span><span>#{{ log.id }} · {{ new Date(log.created_at).toLocaleString('ca-ES') }}</span>
                    <span class="text-muted">Acció</span><span>{{ etiqueta('auditoria', log.action) }} <code>({{ log.action }})</code></span>
                    <span class="text-muted">Objecte</span><span>{{ log.entity_type || '—' }}<template v-if="log.entity_id"> #{{ log.entity_id }}</template></span>
                    <span class="text-muted">Detall</span><span>{{ log.description || '—' }}</span>
                    <span class="text-muted">Dispositiu</span><span>{{ log.dispositiu?.resum || '—' }}</span>
                    <span class="text-muted">Lloc</span><span>{{ log.centre || '—' }}<template v-if="log.ip_address"> · {{ log.ip_address }}</template></span>
                    <span class="text-muted">User agent complet</span><span style="word-break:break-all;"><code>{{ log.user_agent || '—' }}</code></span>
                  </div>
                </td>
              </tr>
            </template>
            <tr v-if="!carregant && logs.length === 0">
              <td colspan="7" class="text-center text-muted" style="padding:32px;">No hi ha registres d'auditoria amb aquests filtres</td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="total" class="text-small text-muted" style="display:flex;justify-content:space-between;align-items:center;margin-top:12px;">
        <span>{{ total }} registres en total · pàgina {{ pagina }} de {{ ultimaPagina }}</span>
        <div style="display:flex;gap:8px;">
          <button class="btn btn-outline btn-sm" :disabled="pagina <= 1 || carregant" @click="pagina--">‹ Anterior</button>
          <button class="btn btn-outline btn-sm" :disabled="pagina >= ultimaPagina || carregant" @click="pagina++">Següent ›</button>
        </div>
      </div>
    </div>
    <p class="rdl-notice">Registre d'auditoria conforme a l'ENS i RGPD Art. 30 · Només visible per a administració · Les exportacions queden registrades</p>
  </div>
</template>

<script setup>
import PersonaCerca from '../components/PersonaCerca.vue'
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { db } from '../services/db'
import { i18n } from '../i18n'
import { etiqueta } from '../utils/etiquetes'

const t = (key) => i18n.t(key)
const route = useRoute()
const cerca = ref('')
const desde = ref('')
const fins = ref('')
const userId = ref('')
const departament = ref('')
const accio = ref(typeof route.query.accio === 'string' ? route.query.accio : '')
const centre = ref('')
const ubicacio = ref('')
const nomesAvisos = ref(false)
const pagina = ref(1)
const ultimaPagina = ref(1)
const total = ref(0)
const carregant = ref(false)
const exportant = ref(false)
const obert = ref(null)
const logs = ref([])
const users = ref([])
const resum = ref({})

const AVISOS = ['LOGIN_FAILED', 'LOGIN_SENSE_ACCES', '2FA_FAIL', 'GPS_DENEGAT_DISP_CORP', 'DOMI_TOKEN_AVIS']
const esAvis = (a) => AVISOS.includes(a)
// Només els fitxatges amb ubicació i enllaçats a un fitxatge concret (els anteriors a l'enllaç no el tenen).
const potVeureUbicacio = (log) => (log.action === 'FITXATGE_ENTRADA' || log.action === 'FITXATGE_SORTIDA') && log.ubicacio === true && !!log.entity_id

const textAccio = (log) => etiqueta('auditoria', log.action)
const classeAccio = (log) => (esAvis(log.action) ? 'badge-danger' : 'badge-primary')

const hiHaFiltres = computed(() => !!(desde.value || fins.value || userId.value || departament.value || accio.value || centre.value || ubicacio.value || nomesAvisos.value || cerca.value))
const maxDia = computed(() => Math.max(1, ...(resum.value.per_dia || []).map(d => d.n)))

function filtres() {
  const p = {}
  if (desde.value) p.desde = desde.value
  if (fins.value) p.fins = fins.value
  if (userId.value) p.user_id = userId.value
  if (departament.value) p.departament_id = departament.value
  if (accio.value) p.action = accio.value
  if (centre.value) p.centre = centre.value
  if (ubicacio.value) p.ubicacio = ubicacio.value
  if (nomesAvisos.value) p.nomes_avisos = 1
  if (cerca.value.trim()) p.q = cerca.value.trim()
  return p
}

async function fetchData() {
  carregant.value = true
  try {
    const [resposta, r] = await Promise.all([
      db.getAuditLogs({ page: pagina.value, per_page: 100, ...filtres() }),
      db.getAuditResum(filtres()),
    ])
    logs.value = resposta.data
    ultimaPagina.value = resposta.last_page
    total.value = resposta.total
    resum.value = r
    if (!users.value.length) users.value = await db.getUsers()
  } catch (e) {
    console.error(e)
  } finally {
    carregant.value = false
  }
}

async function exportaCsv() {
  exportant.value = true
  try { await db.downloadAuditCsv(filtres()) } catch (e) { console.error(e) } finally { exportant.value = false }
}

function netejaFiltres() {
  desde.value = fins.value = userId.value = departament.value = accio.value = centre.value = ubicacio.value = cerca.value = ''
  nomesAvisos.value = false
}

onMounted(fetchData)
let temporitzador = null
watch([desde, fins, userId, departament, accio, centre, ubicacio, nomesAvisos, cerca], () => {
  clearTimeout(temporitzador)
  temporitzador = setTimeout(() => { pagina.value = 1; obert.value = null; fetchData() }, 300)
})
watch(pagina, fetchData)

function getUserName(id) {
  return users.value.find(u => u.id === id)?.name || 'Sistema'
}
function formatDateTime(d) { return new Date(d).toLocaleString('ca-ES', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) }
</script>
