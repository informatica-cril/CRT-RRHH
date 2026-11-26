<template>
  <div>
    <div class="page-header">
      <div>
        <h1 class="page-title">Hores previstes, reals i que compten</h1>
        <p class="page-subtitle">El que tocava fer, el que s'ha fitxat i el que compta perquè està aprovat. Només el veuen RRHH i Administració.</p>
      </div>
      <div class="page-actions">
        <button class="btn btn-outline" :disabled="exportant || !files.length" @click="exporta">{{ exportant ? 'Exportant…' : 'Exportar Excel' }}</button>
      </div>
    </div>

    <div class="cj-filtres">
      <label>Des de <input v-model="filtre.des" type="date" class="form-input" /></label>
      <label>Fins a <input v-model="filtre.fins" type="date" class="form-input" /></label>
      <label>Agrupar per
        <select v-model="filtre.per" class="form-input"><option value="dia">Dia</option><option value="setmana">Setmana</option><option value="mes">Mes</option></select>
      </label>
      <SelectorPersona v-model="filtre.persona" :persones="persones" :buida="{ valor: 'all', text: 'Tots els treballadors' }" style="width:260px;" />
    </div>

    <div v-if="error" class="cj-error" role="alert">{{ error }}</div>

    <div class="cj-resum">
      <div v-for="c in RESUM" :key="c.camp" class="card cj-kpi">
        <div class="text-small text-muted">{{ c.nom }}</div>
        <div class="cj-valor">{{ c.camp === 'diferencia' ? signe(total.diferencia) : hm(total[c.camp]) }}</div>
        <div class="text-small text-muted">{{ c.ajuda }}</div>
      </div>
    </div>

    <div class="card cj-taula">
      <div v-if="carregant" class="text-muted cj-buit">Carregant…</div>
      <div v-else-if="!files.length" class="text-muted cj-buit">No hi ha dades en aquest període.</div>
      <table v-else>
        <thead>
          <tr><th>Persona</th><th>Període</th><th>Previst</th><th>Real</th><th>Compten</th><th>Real − previst</th><th>Pendent</th><th>Denegat</th><th>Rebutjat</th><th>Observacions</th></tr>
        </thead>
        <tbody>
          <template v-for="f in files" :key="f.user_id + f.periode">
            <tr>
              <td><strong>{{ f.persona }}</strong></td>
              <td>{{ periodeText(f.periode) }}</td>
              <td>{{ hm(f.previst) }}</td>
              <td>{{ hm(f.real) }}</td>
              <td><strong>{{ hm(f.computable) }}</strong></td>
              <td>{{ signe(f.diferencia) }}</td>
              <td>{{ f.pendent ? hm(f.pendent) : '—' }}</td>
              <td>{{ f.denegat ? hm(f.denegat) : '—' }}</td>
              <td>{{ f.rebutjat ? hm(f.rebutjat) : '—' }}</td>
              <td class="cj-notes">
                {{ f.notes.join(', ') }}
                <button v-if="f.justificacions.length" type="button" class="btn btn-outline btn-sm" @click="obre(f)">
                  💬 {{ f.justificacions.length }} {{ f.justificacions.length === 1 ? 'justificació' : 'justificacions' }}
                </button>
              </td>
            </tr>
            <tr v-if="oberta === f.user_id + f.periode" class="cj-detall">
              <td colspan="10">
                <div v-for="j in f.justificacions" :key="j.id" class="cj-just">
                  <router-link :to="`/work-logs/${j.work_log_id}/detail`">{{ periodeText(j.dia) }}</router-link> · <strong>{{ hm(j.minuts) }}</strong> fora d'horari ·
                  <template v-if="!j.automatica">{{ MOTIUS[j.motiu] || j.motiu }}: «{{ j.explicacio }}»
                    <span v-if="j.horari_no_coincideix" class="cj-avis">Diu que havia d'acabar a les {{ j.hora_fi_declarada }} (l'aplicació: {{ j.hora_fi_prevista }})</span>
                    <span v-if="j.hora_fi_real" class="cj-avis">Diu que va deixar de treballar a les {{ j.hora_fi_real }}</span>
                  </template>
                  <span v-else class="text-muted">Excés de jornada (missatge automàtic, sense explicació)</span>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
    <p class="text-small text-muted">
      No modifica el registre de jornada. El previst descompta festius i permisos aprovats. La plantilla setmanal no guarda canvis antics:
      un dia passat sense quadrant es calcula amb l'horari actual.
    </p>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { api, apiFetchRaw } from '../services/apiClient'
import { db } from '../services/db'
import SelectorPersona from '../components/SelectorPersona.vue'
import { MOTIUS_TEMPS_EXTRA as MOTIUS } from '../utils/etiquetes'
import { formatHM } from '../utils/formatHours'

const RESUM = [
  { camp: 'previst', nom: 'Previst', ajuda: 'Segons l\'horari' },
  { camp: 'real', nom: 'Real', ajuda: 'Entre entrada i sortida' },
  { camp: 'computable', nom: 'Compten', ajuda: 'El que està aprovat' },
  { camp: 'diferencia', nom: 'Real − previst', ajuda: 'De més (+) o de menys (−)' },
  { camp: 'pendent', nom: 'Pendent', ajuda: 'Per revisar' },
  { camp: 'denegat', nom: 'Denegat', ajuda: 'No compta' },
]
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const avui = new Date()
const filtre = reactive({ des: iso(new Date(avui.getFullYear(), avui.getMonth(), 1)), fins: iso(avui), per: 'mes', persona: 'all' })
const files = ref([])
const persones = ref([])
const carregant = ref(false)
const exportant = ref(false)
const error = ref('')
const oberta = ref(null)

const hm = (m) => formatHM(Math.abs(m) / 60)
const signe = (m) => m === 0 ? '0min' : (m > 0 ? '+' : '−') + hm(m)
const periodeText = (p) => String(p).split('-').reverse().join('/') + (filtre.per === 'setmana' && String(p).length === 10 ? ' (setmana)' : '')
const total = computed(() => {
  const t = Object.fromEntries(RESUM.map(c => [c.camp, 0]))
  files.value.forEach(f => RESUM.forEach(c => { t[c.camp] += f[c.camp] }))
  return t
})
const obre = (f) => { oberta.value = oberta.value === f.user_id + f.periode ? null : f.user_id + f.periode }

function consulta() {
  const p = new URLSearchParams({ des: filtre.des, fins: filtre.fins, per: filtre.per })
  if (filtre.persona !== 'all') p.set('user_id', filtre.persona)
  return p.toString()
}
let darrera = 0
async function carrega() {
  if (!filtre.des || !filtre.fins) return
  const n = ++darrera
  carregant.value = true
  error.value = ''
  oberta.value = null
  try {
    const r = await api.get(`/v1/conteig-jornada?${consulta()}`)
    if (n === darrera) files.value = r.files || []
  } catch (e) {
    if (n === darrera) { files.value = []; error.value = e?.message || "No s'ha pogut carregar." }
  } finally {
    if (n === darrera) carregant.value = false
  }
}
async function exporta() {
  exportant.value = true
  error.value = ''
  try {
    const r = await apiFetchRaw(`/v1/conteig-jornada/export?${consulta()}`)
    if (!r.ok) throw new Error("No s'ha pogut exportar.")
    const url = URL.createObjectURL(await r.blob())
    const a = document.createElement('a')
    a.href = url
    a.download = `conteig_${filtre.des}_${filtre.fins}.xlsx`
    a.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    error.value = e.message
  } finally {
    exportant.value = false
  }
}

watch(filtre, carrega)
onMounted(async () => {
  carrega()
  try { persones.value = (await db.getUsers()).filter(u => u.role === 'worker' && u.active) } catch (e) { persones.value = [] }
})
</script>

<style scoped>
.cj-filtres { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; margin-bottom: 16px; }
.cj-filtres label { display: flex; flex-direction: column; font-size: .8rem; font-weight: 600; gap: 4px; }
.cj-resum { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 16px; }
.cj-kpi { padding: 14px; }
.cj-valor { font-size: 1.45rem; font-weight: 700; font-variant-numeric: tabular-nums; }
.cj-taula { overflow-x: auto; padding: 0; margin-bottom: 10px; }
.cj-taula table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
.cj-taula th, .cj-taula td { text-align: left; padding: 10px 12px; border-bottom: 1px solid var(--color-border-light); white-space: nowrap; }
.cj-taula td.cj-notes { white-space: normal; min-width: 180px; }
.cj-detall td { background: var(--color-bg); white-space: normal; }
.cj-just { padding: 4px 0; font-size: .88rem; }
.cj-avis { display: inline-block; margin-left: 6px; color: #92400E; background: rgba(245,158,11,.14); border-radius: 6px; padding: 0 6px; }
.cj-buit { padding: 24px; text-align: center; }
.cj-error { color: var(--color-danger); font-weight: 600; margin-bottom: 10px; }
</style>
