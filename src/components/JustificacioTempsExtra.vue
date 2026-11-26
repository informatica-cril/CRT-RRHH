<template>
  <!-- La sortida ja està desada quan surt això: el temps que es triga a escriure no compta. -->
  <div v-if="actual" class="modal-overlay jte-fons">
    <form class="modal jte" role="dialog" aria-modal="true" aria-labelledby="jte-titol" @submit.prevent="envia">
      <div class="modal-header">
        <button type="button" class="icon-btn jte-x" aria-label="Tancar" :disabled="enviant" @click="tanca">✕</button>
        <div>
          <h3 id="jte-titol" class="modal-title">Has fet {{ minutsText(actual.minuts) }} fora del teu horari</h3>
          <div class="text-small text-muted">{{ dataText(actual.work_log) }}<span v-if="pendents.length > 1"> · en tens {{ pendents.length }} per justificar</span></div>
        </div>
      </div>
      <div class="jte-cos">
        <div class="jte-resum">
          <div>Entrada: <strong>{{ hora(actual.work_log.start_time) }}</strong> · Sortida registrada: <strong>{{ hora(actual.work_log.end_time) }}</strong></div>
          <div v-if="actual.sense_horari">Aquest dia no tens cap horari a l'aplicació.</div>
          <div v-else>El teu horari: <strong>{{ actual.horari_previst }}</strong></div>
        </div>

        <label v-if="!actual.sense_horari" class="form-label" for="jte-fi">A quina hora havia d'acabar la teva jornada?</label>
        <input v-if="!actual.sense_horari" id="jte-fi" v-model="form.hora_fi_declarada" type="time" class="form-input" required />
        <div v-if="!actual.sense_horari && form.hora_fi_declarada && form.hora_fi_declarada !== actual.hora_fi_prevista" class="text-small jte-avis">
          No coincideix amb l'horari de l'aplicació ({{ actual.hora_fi_prevista }}). RRHH ho revisarà.
        </div>

        <label class="form-label" for="jte-motiu">Motiu</label>
        <select id="jte-motiu" v-model="form.motiu" class="form-input" required>
          <option value="" disabled>— Tria un motiu —</option>
          <option v-for="(nom, codi) in MOTIUS" :key="codi" :value="codi">{{ nom }}</option>
        </select>

        <template v-if="form.motiu === 'oblit'">
          <label class="form-label" for="jte-real">A quina hora vas deixar de treballar?</label>
          <input id="jte-real" v-model="form.hora_fi_real" type="time" class="form-input" required />
        </template>

        <label class="form-label" for="jte-text">Explica-ho</label>
        <textarea id="jte-text" v-model="form.explicacio" class="form-input" rows="3" maxlength="1000" required
          placeholder="Què ha passat perquè fessis aquest temps?"></textarea>
        <div class="text-small text-muted">Mínim 15 lletres. No hi escriguis noms ni dades de pacients.</div>

        <div class="text-small text-muted">Si tanques sense explicar-ho, quedarà anotat «Excés de jornada».</div>
        <div class="jte-nota">Aquest temps queda <strong>pendent de revisió</strong>. Enviar la justificació no vol dir que ja compti, i no canvia les hores que has fitxat.</div>
        <div v-if="error" class="jte-error" role="alert">{{ error }}</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" :disabled="enviant" @click="tanca">Tancar sense explicar</button>
        <button type="submit" class="btn btn-primary" :disabled="!completa || enviant">{{ enviant ? 'Enviant…' : 'Enviar justificació' }}</button>
      </div>
    </form>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../services/apiClient'
import { MOTIUS_TEMPS_EXTRA as MOTIUS } from '../utils/etiquetes'
import { formatHM } from '../utils/formatHours'

const route = useRoute()
const pendents = ref([])
const ajornades = ref([])
const enviant = ref(false)
const error = ref('')
const form = reactive({ hora_fi_declarada: '', motiu: '', explicacio: '', hora_fi_real: '' })

// Només a la pantalla de fitxar: la resta de l'aplicació (documents, notificacions…) no es bloqueja.
const aFitxar = computed(() => ['worker-dashboard', 'dashboard'].includes(route.name))
const actual = computed(() => aFitxar.value ? pendents.value.find(p => !ajornades.value.includes(p.id)) || null : null)
const completa = computed(() => !!actual.value && !!form.motiu && form.explicacio.trim().length >= 15
  && (actual.value.sense_horari || !!form.hora_fi_declarada) && (form.motiu !== 'oblit' || !!form.hora_fi_real))

watch(() => actual.value?.id, () => {
  Object.assign(form, { hora_fi_declarada: actual.value?.hora_fi_prevista || '', motiu: '', explicacio: '', hora_fi_real: '' })
  error.value = ''
})

// Les hores arriben en hora de Madrid sense zona: es llegeixen del text.
const hora = (t) => String(t || '').slice(11, 16)
const dataText = (l) => String(l?.date || '').slice(0, 10).split('-').reverse().join('/')
const minutsText = (m) => formatHM(m / 60)

let rellotge = null
async function carrega() {
  if (!aFitxar.value) return
  try {
    const r = await api.get('/v1/temps-extra/pendents')
    pendents.value = Array.isArray(r) ? r : []
  } catch (e) { /* sense connexió: es tornarà a demanar */ }
}
// En fitxar la sortida l'apiClient avisa que hi ha hagut un canvi.
function enCanvi() {
  clearTimeout(rellotge)
  rellotge = setTimeout(carrega, 600)
}

async function envia() {
  if (!completa.value || enviant.value) return
  enviant.value = true
  error.value = ''
  const id = actual.value.id
  try {
    await api.post(`/v1/temps-extra/${id}`, {
      hora_fi_declarada: form.hora_fi_declarada || null, motiu: form.motiu,
      explicacio: form.explicacio.trim(), hora_fi_real: form.motiu === 'oblit' ? form.hora_fi_real : null,
    })
    pendents.value = pendents.value.filter(p => p.id !== id)
  } catch (e) {
    if (e?.status === 409) pendents.value = pendents.value.filter(p => p.id !== id)
    else error.value = e?.message || "No s'ha pogut enviar. Comprova la connexió i torna-ho a provar."
  } finally {
    enviant.value = false
  }
}
// Queda el missatge automàtic i no torna a sortir. Sense connexió, s'amaga i ja el té desat el servidor.
async function tanca() {
  const id = actual.value.id
  ajornades.value = [...ajornades.value, id]
  try {
    await api.post(`/v1/temps-extra/${id}/tanca`)
    pendents.value = pendents.value.filter(p => p.id !== id)
  } catch (e) { /* tornarà a sortir quan torni a la pantalla */ }
}

watch(() => route.name, () => { ajornades.value = []; carrega() })
onMounted(() => { carrega(); window.addEventListener('cril:canvi-dades', enCanvi) })
onUnmounted(() => { clearTimeout(rellotge); window.removeEventListener('cril:canvi-dades', enCanvi) })
</script>

<style scoped>
.jte-fons { z-index: 9500; }
.jte .modal-header { flex-direction: row-reverse; justify-content: space-between; gap: 12px; }
.jte { max-width: 480px; width: 100%; max-height: 92vh; display: flex; flex-direction: column; }
.jte-cos { padding: 4px 0 8px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; }
.jte-cos .form-label { margin: 8px 0 0; }
.jte-resum { background: var(--color-bg); border-radius: 10px; padding: 10px 12px; font-size: .9rem; }
.jte-avis { color: #92400E; background: rgba(245,158,11,.14); border-radius: 8px; padding: 6px 10px; }
.jte-nota { font-size: .85rem; border-left: 3px solid var(--color-warning); padding: 6px 10px; margin-top: 8px; }
.jte-error { color: var(--color-danger); font-weight: 600; font-size: .85rem; }
</style>
