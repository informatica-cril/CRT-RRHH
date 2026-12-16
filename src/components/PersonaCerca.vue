<template>
  <div class="pc" ref="arrel">
    <input
      class="form-input" type="text" :placeholder="placeholder" :value="obert ? text : nomActual"
      autocomplete="off" @focus="obre" @input="text = $event.target.value; obert = true; actiu = 0" @keydown.down.prevent="mou(1)"
      @keydown.up.prevent="mou(-1)" @keydown.enter.prevent="trien(llista[actiu])" @keydown.esc="tanca"
    />
    <button v-if="modelValue" type="button" class="pc-x" title="Treure el filtre" @click="trien(null)">×</button>
    <ul v-if="obert" class="pc-llista">
      <li :class="{ sel: !modelValue && !text }" @mousedown.prevent="trien(null)">{{ totes }}</li>
      <li v-for="(u, i) in llista" :key="u.id" :class="{ actiu: i === actiu, sel: u.id === modelValue }" @mousedown.prevent="trien(u)" @mouseenter="actiu = i">{{ u.name }}</li>
      <li v-if="!llista.length" class="buit">Ningú coincideix amb «{{ text }}»</li>
    </ul>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'

const props = defineProps({
  modelValue: { type: [Number, String], default: '' },
  users: { type: Array, default: () => [] },
  placeholder: { type: String, default: 'Cerca una persona…' },
  totes: { type: String, default: 'Totes les persones' },
})
const emit = defineEmits(['update:modelValue'])

const text = ref('')
const obert = ref(false)
const actiu = ref(0)
const arrel = ref(null)

// Sense accents ni majúscules: «maria fernanda» troba «María Fernanda».
const net = (t) => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const nomActual = computed(() => props.users.find(u => u.id === props.modelValue)?.name || '')
const llista = computed(() => {
  const paraules = net(text.value).split(/\s+/).filter(Boolean)
  return props.users.filter(u => paraules.every(p => net(u.name).includes(p))).slice(0, 60)
})

function obre() { text.value = ''; obert.value = true; actiu.value = 0 }
function tanca() { obert.value = false; text.value = '' }
function mou(d) { if (!obert.value) obre(); actiu.value = Math.max(0, Math.min(llista.value.length - 1, actiu.value + d)) }
function trien(u) { emit('update:modelValue', u ? u.id : ''); tanca() }
function fora(e) { if (arrel.value && !arrel.value.contains(e.target)) tanca() }

onMounted(() => document.addEventListener('mousedown', fora))
onBeforeUnmount(() => document.removeEventListener('mousedown', fora))
</script>

<style scoped>
.pc { position: relative; width: 220px; }
.pc .form-input { width: 100%; padding-right: 26px; }
.pc-x { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); border: 0; background: none; font-size: 18px; line-height: 1; color: var(--text-muted, #64748b); cursor: pointer; }
.pc-llista { position: absolute; z-index: 30; left: 0; right: 0; top: calc(100% + 4px); max-height: 260px; overflow: auto; margin: 0; padding: 4px; list-style: none; background: var(--bg-card, #fff); border: 1px solid var(--border, #cbd5e1); border-radius: 8px; box-shadow: 0 8px 24px rgba(0, 0, 0, .15); }
.pc-llista li { padding: 7px 10px; border-radius: 6px; cursor: pointer; font-size: .9rem; }
.pc-llista li.actiu { background: var(--bg-hover, #e2e8f0); }
.pc-llista li.sel { font-weight: 600; }
.pc-llista li.buit { color: var(--text-muted, #64748b); cursor: default; }
</style>
