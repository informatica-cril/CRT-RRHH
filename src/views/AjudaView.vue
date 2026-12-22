<template>
  <div class="aj">
    <div class="page-header">
      <div>
        <h1 class="page-title">❓ Ajuda</h1>
        <p class="page-subtitle">Per a què serveix cada apartat de l'aplicació i les últimes novetats.</p>
      </div>
    </div>

    <input v-model="text" type="search" class="form-input aj-cerca" placeholder="Cerca un apartat…" aria-label="Cerca un apartat" />

    <div class="card aj-llista">
      <p v-if="!apartats.length" class="text-muted">Cap apartat coincideix amb «{{ text }}».</p>
      <details v-for="p in apartats" :key="p.ruta" class="aj-item">
        <summary><span aria-hidden="true">{{ p.icona }}</span> {{ p.nom }}</summary>
        <p>{{ GUIA[p.ruta] }}</p>
        <router-link :to="p.ruta" class="btn btn-outline btn-sm">Obrir</router-link>
      </details>
    </div>

    <div v-if="novetats.length" class="card aj-novetats">
      <h2 class="card-title">💥 Novetats</h2>
      <div v-for="n in novetats" :key="n.id">
        <strong>{{ n.data }}</strong>
        <ul><li v-for="p in n.punts" :key="p.text">{{ p.text }}</li></ul>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useAuthStore } from '../stores/auth'
import { pantallesDe, normCerca } from '../utils/cercaPantalles'
import { GUIA } from '../data/guia'
import { novetatsPer } from '../data/novetats'
import { novetatsServidor } from '../services/novetats'

const authStore = useAuthStore()
const text = ref('')
const delServidor = ref([])
onMounted(async () => { delServidor.value = await novetatsServidor() })
const novetats = computed(() => [...delServidor.value, ...novetatsPer(authStore)])
const apartats = computed(() => {
  const q = normCerca(text.value.trim())
  return pantallesDe(authStore)
    .filter(p => GUIA[p.ruta])
    .filter(p => !q || normCerca(`${p.nom} ${p.claus} ${GUIA[p.ruta]}`).includes(q))
})
</script>

<style scoped>
.aj-cerca { max-width: 480px; margin-bottom: 14px; }
.aj-llista { margin-bottom: 16px; }
.aj-item { border-bottom: 1px solid var(--color-border-light, #eef2f7); }
.aj-item:last-child { border-bottom: 0; }
.aj-item summary { cursor: pointer; padding: 12px 4px; font-weight: 600; min-height: 44px; }
.aj-item p { margin: 0 0 10px; line-height: 1.55; color: var(--color-text-secondary, #4b5563); }
.aj-item .btn { margin-bottom: 12px; }
.aj-novetats ul { margin: 6px 0 14px; padding-left: 20px; line-height: 1.6; }
</style>
