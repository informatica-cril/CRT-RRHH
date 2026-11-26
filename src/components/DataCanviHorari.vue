<template>
  <!-- Des de quin dia val l'horari nou. Els dies d'abans es continuen veient i calculant amb l'anterior. -->
  <div class="dch">
    <label class="dch-fila">
      <strong>L'horari nou val des del</strong>
      <input class="form-input dch-data" type="date" :max="avui" :value="canvi.des" :disabled="canvi.correccio" @input="posa({ des: $event.target.value })" />
    </label>
    <p v-if="!canvi.correccio" class="text-small text-muted">
      Els dies d'abans conserven l'horari que hi havia. La data pot ser avui o anterior; per a canvis més endavant, feu servir el Quadrant.
    </p>
    <label class="dch-casella">
      <input type="checkbox" :checked="canvi.correccio" @change="posa({ correccio: $event.target.checked })" />
      <span>És la correcció d'un error: no cal conservar l'horari que hi havia fins ara.</span>
    </label>
    <p v-if="canvi.correccio" class="text-small dch-avis">
      ⚠ El que hi posava fins ara se substituirà també en els dies passats que el feien servir.
    </p>
    <div v-if="anteriors.length" class="dch-anteriors">
      <div class="text-small"><strong>Horaris anteriors guardats</strong></div>
      <div v-for="(v, i) in anteriors" :key="i" class="text-small text-muted">Fins al {{ diaText(v.fins) }}: {{ v.nom || 'sense nom' }}</div>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import { carregaHoraris } from '../utils/horariVigent'
import { avuiMadrid } from '../utils/canviHorari'

const props = defineProps({ canvi: { type: Object, required: true }, userId: { type: [Number, String], default: null } })
const emit = defineEmits(['update:canvi'])
const avui = avuiMadrid()
const posa = (c) => emit('update:canvi', { ...props.canvi, ...c })
const diaText = (d) => String(d).split('-').reverse().join('/')
const anteriors = ref([])
watch(() => props.userId, async (id) => { anteriors.value = id ? await carregaHoraris(id) : [] }, { immediate: true })
</script>

<style scoped>
.dch { margin-top: 14px; padding: 12px 14px; border: 1px solid var(--color-border); border-left: 4px solid var(--color-primary); border-radius: 8px; }
.dch p { margin: 6px 0 0; }
.dch-fila { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.dch-data { width: 170px; }
.dch-casella { display: flex; gap: 8px; align-items: flex-start; margin-top: 8px; font-size: .86rem; cursor: pointer; }
.dch-casella input { width: 15px; height: 15px; margin-top: 2px; flex: none; }
.dch-avis { color: var(--color-danger); font-weight: 600; }
.dch-anteriors { margin-top: 10px; padding-top: 8px; border-top: 1px solid var(--color-border-light); }
</style>
