<template>
  <aside class="sidebar worker-sidebar">
    <div class="sidebar-logo" style="padding:16px 12px;">
      <img src="/assets/crt-logo-white.png" alt="CRT - Centre de Rehabilitació Terapèutica" style="width:150px;height:auto;border-radius:0;" />
    </div>

    <!-- Worker info -->
    <div style="padding:8px 16px 16px;border-bottom:1px solid rgba(255,255,255,0.1);margin-bottom:8px;">
      <div style="display:flex;align-items:center;gap:10px;">
        <div class="header-avatar" style="width:36px;height:36px;font-size:0.8rem;background:var(--color-accent);">{{ initials }}</div>
        <div>
          <div style="color:#fff;font-weight:600;font-size:0.85rem;">{{ authStore.userName }}</div>
          <div style="color:rgba(255,255,255,0.5);font-size:0.7rem;">{{ authStore.userEmail }}</div>
        </div>
      </div>
    </div>

    <!-- Agrupat pel que la persona vol fer: el dia a dia primer, els papers després. -->
    <div class="sidebar-section-title">Avui</div>
    <ul class="sidebar-nav">
      <li>
        <router-link to="/worker" :class="{ active: $route.name === 'worker-dashboard' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          <span>Fitxar entrada i sortida</span>
        </router-link>
      </li>
      <li>
        <router-link to="/worker/safata" :class="{ active: $route.name === 'worker-safata' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>
          <span>Safata d'avisos</span>
          <span v-if="safataPendingCount > 0" class="nav-badge">{{ safataPendingCount }}</span>
        </router-link>
      </li>
      <li>
        <router-link to="/worker/chat" :class="{ active: $route.name === 'worker-chat' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          <span>Missatges</span>
          <span v-if="unreadChatCount > 0" class="nav-badge">{{ unreadChatCount }}</span>
        </router-link>
      </li>
    </ul>

    <div class="sidebar-section-title">El meu temps</div>
    <ul class="sidebar-nav">
      <li>
        <router-link to="/worker/calendar" :class="{ active: $route.name === 'worker-calendar' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          <span>Calendari i horari</span>
        </router-link>
      </li>
      <li>
        <router-link to="/worker/history" :class="{ active: $route.name === 'worker-history' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/><path d="M4.93 4.93l4.24 4.24"/></svg>
          <span>Els meus fitxatges</span>
        </router-link>
      </li>
      <li>
        <router-link to="/worker/absences" :class="{ active: $route.name === 'worker-absences' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/></svg>
          <span>Vacances i permisos</span>
        </router-link>
      </li>
      <li>
        <router-link to="/worker/excedencies" :class="{ active: $route.name === 'worker-excedencies' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/><line x1="12" y1="14" x2="12" y2="18"/></svg>
          <span>{{ t('sabbatical') }}</span>
        </router-link>
      </li>
    </ul>

    <div class="sidebar-section-title">Els meus papers</div>
    <ul class="sidebar-nav">
      <li>
        <router-link to="/worker/payrolls" :class="{ active: $route.name === 'worker-payrolls' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
          <span>Les meves nòmines</span>
          <span v-if="newPayrollsCount > 0" class="nav-badge" style="background:var(--color-success);">{{ newPayrollsCount }}</span>
        </router-link>
      </li>
      <li>
        <router-link to="/worker/documents" :class="{ active: $route.name === 'worker-documents' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          <span>Documents per llegir i signar</span>
          <span v-if="pendingDocsCount > 0" class="nav-badge">{{ pendingDocsCount }}</span>
        </router-link>
      </li>
      <li v-if="potCanviar">
        <router-link to="/worker/canvis" :class="{ active: $route.name === 'worker-canvis' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
          <span>Canvi de zona o horari</span>
        </router-link>
      </li>
      <li>
        <router-link to="/worker/biblioteca" :class="{ active: $route.name === 'worker-biblioteca' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
          <span>Biblioteca de l'empresa</span>
        </router-link>
      </li>
    </ul>

    <div class="sidebar-section-title">Ajuda</div>
    <ul class="sidebar-nav">
      <li>
        <router-link to="/ajuda" :class="{ active: $route.name === 'ajuda' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          <span>Ajuda</span>
        </router-link>
      </li>
      <li>
        <router-link to="/worker/incidencia" :class="{ active: $route.name === 'worker-incidencia' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          <span>Tinc un problema</span>
          <span v-if="incidenciesNoves > 0" class="nav-badge" title="Respostes noves de RRHH">{{ incidenciesNoves }}</span>
        </router-link>
      </li>
      <li v-if="authStore.esInformatica">
        <router-link to="/incidencies" :class="{ active: $route.name === 'incidencies' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
          <span>Incidències d'Informàtica</span>
        </router-link>
      </li>
      <li>
        <router-link to="/worker/compliance" :class="{ active: $route.name === 'worker-compliance' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 15l2 2 4-4"/></svg>
          <span>Normes i informació</span>
        </router-link>
      </li>
    </ul>

    <div class="sidebar-section-title">Més</div>
    <ul class="sidebar-nav">
      <li>
        <router-link to="/worker/rendiment" :class="{ active: $route.name === 'worker-rendiment' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
          <span>El meu rendiment</span>
        </router-link>
      </li>
      <li v-if="esRepresentant">
        <router-link to="/worker/comite" :class="{ active: $route.name === 'worker-comite' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/><path d="M16 3.5l2 2"/></svg>
          <span>Hores de comitè</span>
        </router-link>
      </li>
      <li v-if="teApps">
        <router-link to="/portal" :class="{ active: $route.name === 'portal' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
          <span>Les meves apps</span>
        </router-link>
      </li>
    </ul>

    <div class="sidebar-section-title">El meu compte</div>
    <ul class="sidebar-nav">
      <li>
        <router-link to="/worker/settings" :class="{ active: $route.name === 'worker-settings' }">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
          <span>{{ t('configuration') }}</span>
        </router-link>
      </li>
      <li>
        <button @click="handleLogout()">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
          <span>{{ t('logout') }}</span>
        </button>
      </li>
    </ul>

    <div style="margin-top: auto; padding: 12px 16px; font-size: 0.65rem; color: rgba(255,255,255,0.3); line-height: 1.4;">
      {{ t('rdl_notice') }}
    </div>
  </aside>
</template>

<script setup>
import { computed, ref, onMounted, onUnmounted } from 'vue'
import { useAuthStore } from '../../stores/auth'
import { useRouter } from 'vue-router'
import { db } from '../../services/db'
import api from '../../services/apiClient'
import { i18n } from '../../i18n'

const authStore = useAuthStore()
// Només la domiciliària pot proposar canvis de zona o d'horari.
const potCanviar = computed(() => ['DOMICILIARIA', 'DOMICILIARIA_VALLES', 'DOMICILIARIA_AMBULATORIA'].includes(authStore.user?.work_type))
const router = useRouter()
const t = (key) => i18n.t(key)

async function handleLogout() {
  await authStore.logout()
  router.push('/login')
}

const initials = computed(() => authStore.userName.split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase())

const pendingDocsCount = ref(0)
const newPayrollsCount = ref(0)
const unreadChatCount = ref(0)
const safataPendingCount = ref(0)
const incidenciesNoves = ref(0)
const zeroIncidencies = () => { incidenciesNoves.value = 0 }
const esRepresentant = ref(false)
const teApps = ref(false)

async function fetchCounts() {
  if (!authStore.userId) return
  try {
    const [docs, sigs, payrolls, unreadCount, alerts] = await Promise.all([
      db.getDocumentsForUser(authStore.userId),
      db.getDocSignaturesByUser(authStore.userId),
      db.getWorkerPayrolls(authStore.userId),
      db.getTotalUnreadCount(authStore.userId),
      db.getPendingAlerts(authStore.userId).catch(() => [])
    ])
    pendingDocsCount.value = docs.filter(d => d.requires_signature && !sigs.find(s => s.document_id === d.id && s.signed_at)).length
    newPayrollsCount.value = payrolls.filter(p => !p.viewed_at).length
    unreadChatCount.value = unreadCount
    // Coincide con lo que agrupa La meva safata: audiencia previa + rebuig de tram.
    safataPendingCount.value = (alerts || []).filter(a => ['audiencia', 'segment_rejected'].includes(a.type)).length
    // Respostes de RRHH a les incidències que encara no ha obert.
    api.get('/v1/incidencies/meves/no-llegides').then(r => { incidenciesNoves.value = r?.n || 0 }).catch(() => {})
  } catch (e) {
    console.error('[WorkerSidebar] Error fetching counts:', e)
  }
}

onMounted(() => {
  fetchCounts()
  // Una sola consulta: el mandat no canvia d'un minut a l'altre.
  api.get('/v1/comite/me').then(r => { esRepresentant.value = !!r?.membre }).catch(() => {})
  // «Les meves apps» només té sentit si n'hi ha alguna concedida (a un compte d'administració, cap).
  api.get('/v1/portal/apps').then(r => { teApps.value = (r?.apps || []).length > 0 }).catch(() => {})
  // Refresh counts every 30 seconds
  const interval = setInterval(fetchCounts, 30000)
  window.addEventListener('incidencies-vistes', zeroIncidencies)
  onUnmounted(() => { clearInterval(interval); window.removeEventListener('incidencies-vistes', zeroIncidencies) })
})
</script>
