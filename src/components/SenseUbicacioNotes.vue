<template>
  <div class="su-notes">
    <div v-for="n in (mostraLlista ? notes : [])" :key="n.id" class="su-nota">
      <span class="su-nota-cap"><b>{{ n.autor }}</b> · {{ TIPUS[n.tipus] || n.tipus }} · {{ n.data.slice(8, 10) }}/{{ n.data.slice(5, 7) }}/{{ n.data.slice(0, 4) }} {{ n.data.slice(11) }}</span>
      <span v-if="n.causa" class="su-etq causa">{{ CAUSES_NOTA[n.causa] }}</span>
      <span class="text-small">{{ n.nota }}</span>
    </div>
    <div v-if="obert" class="su-nota-form">
      <select v-model="form.tipus" class="form-input"><option v-for="(t, k) in TIPUS" :key="k" :value="k">{{ t }}</option></select>
      <select v-model="form.causa" class="form-input"><option value="">Causa (opcional)</option><option v-for="(t, k) in CAUSES_NOTA" :key="k" :value="k">{{ t }}</option></select>
      <textarea v-model="form.text" class="form-input" rows="2" maxlength="1000" placeholder="Què s'ha parlat o comprovat i amb qui (mín. 3 caràcters)"></textarea>
      <button class="btn btn-primary btn-sm" :disabled="form.text.trim().length < 3 || desant" @click="desa">Desar</button>
      <button class="btn btn-outline btn-sm" @click="obert = false">Cancel·lar</button>
    </div>
    <button v-else class="btn btn-outline btn-sm" @click="obre">💬 Afegir nota de seguiment</button>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import api from '../services/apiClient'
import { avisa } from '../utils/avisos'

const props = defineProps({ workLogId: { type: Number, required: true }, notes: { type: Array, default: () => [] }, mostraLlista: { type: Boolean, default: true } })
const emit = defineEmits(['update'])
const TIPUS = { trucada: '📞 Trucada', missatge: '💬 Missatge', presencial: '🧍 Presencial', altre: 'Altre' }
const CAUSES_NOTA = { apagada: 'Ubicació apagada', error: 'Error / sense senyal', denegat: 'Permís denegat', altre: 'Altra causa' }
const obert = ref(false)
const desant = ref(false)
const form = ref({ tipus: 'trucada', causa: '', text: '' })
function obre() { form.value = { tipus: 'trucada', causa: '', text: '' }; obert.value = true }
async function desa() {
  desant.value = true
  try {
    const notes = await api.post('/v1/work-logs/sense-ubicacio-notes', { work_log_id: props.workLogId, tipus: form.value.tipus, causa: form.value.causa || null, nota: form.value.text.trim() })
    emit('update', notes)
    obert.value = false
  } catch (e) { avisa(e?.message || "No s'ha pogut desar la nota.", 'error') }
  desant.value = false
}
</script>

<style scoped>
.su-notes { margin-top: 6px; padding-top: 6px; display: flex; flex-direction: column; gap: 4px; align-items: flex-start; }
.su-nota { display: flex; gap: 8px; flex-wrap: wrap; align-items: baseline; }
.su-nota-cap { font-size: .78rem; color: var(--color-text-secondary); }
.su-etq { font-size: .72rem; font-weight: 700; border-radius: 99px; padding: 2px 8px; }
.su-etq.causa { background: #ede9fe; color: #5b21b6; }
.su-nota-form { display: flex; gap: 6px; flex-wrap: wrap; align-items: flex-start; width: 100%; }
.su-nota-form textarea { flex: 1 1 280px; }
.su-nota-form select { width: auto; }
</style>
