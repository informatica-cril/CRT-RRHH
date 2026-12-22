<template>
  <div>
    <div class="page-header">
      <div>
        <h1 class="page-title">💥 Novetats</h1>
        <p class="page-subtitle">Publica un avís: a cada persona li surt una vegada, en entrar a l'aplicació.</p>
      </div>
    </div>

    <form class="card nva-form" @submit.prevent="publica">
      <label class="form-label" for="nva-text">Què vols anunciar? (una línia per cada punt)</label>
      <textarea id="nva-text" v-model="text" class="form-input" rows="5" maxlength="2000" placeholder="Per exemple: Ja podeu demanar les vacances de l'any que ve."></textarea>

      <label class="form-label" for="nva-per">Qui ho ha de veure?</label>
      <select id="nva-per" v-model="per" class="form-input">
        <option v-for="(nom, codi) in PER" :key="codi" :value="codi">{{ nom }}</option>
      </select>

      <button type="submit" class="btn btn-primary" :disabled="enviant || !text.trim()">
        {{ enviant ? 'Publicant…' : 'Publicar' }}
      </button>
    </form>

    <div v-if="carregant" class="card">Carregant…</div>
    <div v-else-if="!llista.length" class="card text-muted">Encara no s'ha publicat cap novetat des de l'app.</div>
    <div v-for="n in llista" v-else :key="n.id" class="card nva-item" :class="{ retirada: n.retirada_at }">
      <div class="nva-cap">
        <strong>{{ diaDe(n.created_at) }}</strong>
        <span class="badge">{{ PER[n.per] }}</span>
        <span class="text-muted text-small">{{ n.autor?.name }}</span>
        <span v-if="n.retirada_at" class="text-muted text-small">· Retirada</span>
        <button v-else type="button" class="btn btn-outline btn-sm nva-retira" @click="retira(n)">Retirar</button>
      </div>
      <ul><li v-for="(p, i) in punts(n.text)" :key="i">{{ p }}</li></ul>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import api from '../services/apiClient'
import { avisa } from '../utils/avisos'
import { confirma } from '../utils/dialegs'
import { diaDe, punts } from '../services/novetats'

// Els mateixos codis que el model Novetat del servidor, que decideix qui hi entra.
const PER = {
  tothom: 'Tothom',
  treballador: 'Tots els treballadors',
  domi: 'Domiciliària (tota)',
  domi_bcn: 'Domiciliària BCN',
  domi_valles: 'Domiciliària Vallès',
  ambu: 'Ambulatòria',
  gestio: 'Només gestió',
}

const text = ref('')
const per = ref('tothom')
const llista = ref([])
const carregant = ref(true)
const enviant = ref(false)

async function carrega() {
  try {
    llista.value = await api.get('/v1/novetats/gestio') || []
  } catch (e) {
    avisa(e?.message || "No s'han pogut carregar les novetats.", 'error')
  } finally {
    carregant.value = false
  }
}

async function publica() {
  if (!await confirma(`Es publicarà l'avís per a: ${PER[per.value]}. Vols continuar?`, { boto: 'Publicar' })) return
  enviant.value = true
  try {
    await api.post('/v1/novetats', { text: text.value.trim(), per: per.value })
    text.value = ''
    avisa('Novetat publicada.', 'success')
    await carrega()
  } catch (e) {
    avisa(e?.message || "No s'ha pogut publicar.", 'error')
  } finally {
    enviant.value = false
  }
}

async function retira(n) {
  if (!await confirma("Es retirarà l'avís: ja no sortirà a ningú. Vols continuar?", { boto: 'Retirar', perill: true })) return
  try {
    await api.post(`/v1/novetats/${n.id}/retira`)
    await carrega()
  } catch (e) {
    avisa(e?.message || "No s'ha pogut retirar.", 'error')
  }
}

onMounted(carrega)
</script>

<style scoped>
.nva-form { display: flex; flex-direction: column; gap: 8px; margin-bottom: 16px; }
.nva-form .btn { align-self: flex-start; min-height: 44px; }
.nva-item { margin-bottom: 10px; }
.nva-item.retirada { opacity: .6; }
.nva-cap { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
.nva-retira { margin-left: auto; }
.nva-item ul { margin: 8px 0 0; padding-left: 20px; line-height: 1.6; }
</style>
