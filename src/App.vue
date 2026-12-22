<template>
  <div id="crt-app" :class="{ 'dark-mode': isDark, 'is-mobile': isMobile }">
    <!-- Avisos dins de l'app (substitueixen la finestra «… diu» del navegador) -->
    <AvisosApp />
    <!-- Notificacions de l'app (alertes, respostes d'incidències…): targetes que es queden fins que es resol la causa -->
    <NotificacionsApp v-if="isAuthenticated && !isLoginRoute" />
    <DialegApp />
    <NovetatsApp v-if="isAuthenticated && !isLoginRoute && !showPrivacyBanner && !needsGeoConsent && !needsOnboarding && !urgentDoc" />
    <!-- Global Navigation Blocker / Loader -->
    <!-- Barra fina a dalt mentre es canvia de pantalla; la targeta només si triga -->
    <div v-if="isNavigating" class="nav-progress"><span></span></div>
    <div v-if="showNavCard" class="nav-loader-overlay">
      <div class="nav-loader-content">
        <div class="premium-spinner"></div>
        <div class="nav-loader-text">Carregant la pàgina…</div>
      </div>
    </div>

    <!-- Privacy Consent Banner -->
    <PrivacyBanner v-if="showPrivacyBanner" @accept="acceptPrivacy" @reject="rejectPrivacy" />
    
    <!-- Login / Public View -->
    <template v-if="!isAuthenticated || isLoginRoute">
      <router-view v-slot="{ Component, route }">
        <transition name="fade" mode="out-in">
          <component :is="Component" :key="route.path" />
        </transition>
      </router-view>
    </template>
    
    <!-- Main App Layout (Authenticated & Not Login) -->
    <div v-else class="app-layout">
      <!-- Sidebars — hidden on mobile via CSS -->
      <WorkerSidebar v-if="isWorker" />
      <Sidebar v-else />

      <div class="app-main">
        <AppHeader />
        <main class="app-content">
          <router-view v-slot="{ Component, route }">
            <transition name="fade" mode="out-in">
              <component :is="Component" :key="route.path" />
            </transition>
          </router-view>
        </main>
      </div>

      <!-- Bottom navigation for mobile -->
      <BottomNav />
    </div>

    <!-- ═══ GEOLOCATION CONSENT (highest priority — blocks everything for workers) ═══ -->
    <GeolocationConsent v-if="needsGeoConsent && isAuthenticated && potFitxar && !canviObligatori" @accepted="geoConsentDone" />

    <!-- ═══ AVÍS D'UBICACIÓ DENEGADA ═══
         La ubicació és obligatòria per REGISTRAR LA JORNADA (art. 34.9 ET), no per
         entrar a l'aplicació. Abans això era una pantalla que tapava tota l'app i
         deixava el treballador sense nòmina, sense sol·licituds i —el més greu— sense
         poder llegir ni contestar una notificació disciplinària (art. 55.1 ET).
         Ara bloqueja el fitxatge, que és el que depèn de la ubicació, i no la resta. -->
    <div v-if="!needsGeoConsent && nativeGeoDenied && isAuthenticated && potFitxar && !geoAvisTancat && !canviObligatori && route.name !== 'worker-dashboard'"
         class="avis-ubicacio"
         style="position:fixed;left:0;right:0;z-index:9000;background:var(--color-card-bg,#fff);
                border-top:3px solid var(--color-danger,#b42318);box-shadow:0 -8px 30px rgba(0,0,0,.15);padding:14px 18px;">
      <div style="max-width:900px;margin:0 auto;display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap;">
        <div style="font-size:1.6rem;line-height:1;">📍</div>
        <div style="flex:1;min-width:240px;">
          <div style="font-weight:700;margin-bottom:4px;">La ubicació està desactivada</div>
          <div class="text-small text-muted" style="line-height:1.55;">
            Encén el GPS (ubicació) i prem «Refrescar la pàgina». Si no pots, en fitxar se't demanarà
            el motiu per escrit i RRHH ho revisarà. La resta de l'aplicació —nòmines,
            sol·licituds, documents i notificacions— la pots fer servir amb normalitat.
          </div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <button class="btn btn-primary" @click="refrescaPagina">🔄 Refrescar la pàgina</button>
          <button class="btn btn-outline" @click="checkNativeGeo">Ja l'he activat — Reintentar</button>
          <button class="btn btn-outline" @click="geoAvisTancat = true">Ara no</button>
        </div>
      </div>
    </div>

    <!-- Justificació del temps fora d'horari: en fitxar la sortida o en tornar a la pantalla de fitxar -->
    <JustificacioTempsExtra v-if="isAuthenticated && !isLoginRoute && !canviObligatori && !needsGeoConsent && !needsOnboarding && !urgentDoc" />

    <!-- ═══ ONBOARDING WIZARD (blocks everything, after geo consent) ═══ -->
    <OnboardingWizard v-if="!needsGeoConsent && needsOnboarding && isAuthenticated && isWorker && !canviObligatori" @completed="onboardingDone" />

    <!-- ═══ URGENT DOCUMENT MODAL (blocks all access) ═══ -->
    <div v-if="!needsGeoConsent && !needsOnboarding && urgentDoc && isAuthenticated && isWorker && !canviObligatori" class="modal-overlay" style="z-index:99999;">
      <div class="modal" style="max-width:750px;max-height:90vh;display:flex;flex-direction:column;">
        <div class="modal-header" style="background:rgba(239,68,68,0.08);border-radius:12px 12px 0 0;">
          <div>
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">
              <span class="badge badge-danger" style="font-size:0.75rem;">🔴 DOCUMENT URGENT</span>
            </div>
            <h3 class="modal-title">{{ urgentDoc.title }}</h3>
            <div class="text-small text-muted">{{ urgentDoc.description }}</div>
          </div>
        </div>

        <div style="padding:12px 16px;background:rgba(239,68,68,0.04);font-size:0.82rem;color:var(--color-danger);font-weight:500;text-align:center;">
          ⚠️ No podeu accedir a l'aplicació fins que llegiu i signeu aquest document obligatori.
          <span class="text-muted" style="display:block;font-size:0.75rem;font-weight:400;margin-top:4px;">
            Restem {{ urgentDocsCount }} document{{ urgentDocsCount > 1 ? 's' : '' }} urgent{{ urgentDocsCount > 1 ? 's' : '' }} per signar
          </span>
        </div>

        <!-- Document content: PDF or text -->
        <iframe v-if="urgentDoc.pdf_data" :src="urgentDoc.pdf_data" style="flex:1;border:none;border-radius:8px;margin:0 12px;min-height:350px;"></iframe>
        <div v-else style="flex:1;overflow-y:auto;padding:20px;background:var(--color-bg);margin:0 12px;border-radius:8px;font-size:0.88rem;line-height:1.7;white-space:pre-wrap;font-family:'Segoe UI',system-ui,sans-serif;border:1px solid var(--color-border-light);">{{ urgentDoc.content }}</div>

        <!-- Signature section -->
        <div style="padding:16px;">
          <div style="background:rgba(59,130,246,0.06);padding:12px;border-radius:10px;margin-bottom:14px;">
            <div style="font-weight:600;font-size:0.85rem;margin-bottom:6px;">✍️ Firma Electrònica Avançada (eIDAS Art. 26)</div>
            <div class="text-small text-muted" style="line-height:1.5;">
              Hash SHA-256 · Sello RFC 3161 · Conforme Reg. (UE) 910/2014 i ENS RD 311/2022
            </div>
          </div>
          <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;margin-bottom:14px;">
            <input type="checkbox" v-model="urgentAccepted" style="width:18px;height:18px;margin-top:2px;flex-shrink:0;" />
            <span style="font-size:0.85rem;line-height:1.5;">
              <strong>Declaro</strong> que he llegit íntegrament el contingut d'aquest document i n'accepto els termes.
            </span>
          </label>
          <button class="btn btn-primary" style="width:100%;padding:12px;" @click="signUrgentDoc" :disabled="!urgentAccepted || urgentSigning">
            {{ urgentSigning ? '⏳ Signant...' : '✍️ Firmar i continuar' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import AvisosApp from './components/AvisosApp.vue'
import NotificacionsApp from './components/NotificacionsApp.vue'
import DialegApp from './components/DialegApp.vue'
import NovetatsApp from './components/NovetatsApp.vue'
import JustificacioTempsExtra from './components/JustificacioTempsExtra.vue'
import { computed, ref, onMounted, onUnmounted, watch } from 'vue'
import { useAuthStore } from './stores/auth'
import { useSettingsStore } from './stores/settings'
import { useRouter, useRoute } from 'vue-router'
import { db } from './services/db'
import { createSignaturePackage } from './services/signatureService'
import { auditLog } from './services/audit'
import Sidebar from './components/layout/Sidebar.vue'
import WorkerSidebar from './components/layout/WorkerSidebar.vue'
import AppHeader from './components/layout/AppHeader.vue'
import BottomNav from './components/layout/BottomNav.vue'
import OnboardingWizard from './components/OnboardingWizard.vue'
import GeolocationConsent from './components/GeolocationConsent.vue'
import PrivacyBanner from './components/PrivacyBanner.vue'

const authStore = useAuthStore()
const settingsStore = useSettingsStore()
const router = useRouter()
const route = useRoute()

const isNavigating = ref(false)
const showNavCard = ref(false)
let navCardTimer = null

// Canvi de pantalla: barra fina de seguida; la targeta central només si triga més de 400 ms
// (abans el text sortia sempre, sense fons ni roda, i quedava surant damunt la pàgina).
router.beforeEach((to, from, next) => {
  if (to.path !== from.path) {
    isNavigating.value = true
    clearTimeout(navCardTimer)
    navCardTimer = setTimeout(() => { showNavCard.value = true }, 400)
  }
  next()
})

function acabaNavegacio() {
  clearTimeout(navCardTimer)
  isNavigating.value = false
  showNavCard.value = false
}
router.afterEach(acabaNavegacio)
router.onError(acabaNavegacio)

const isAuthenticated = computed(() => authStore.isAuthenticated)
const isWorker = computed(() => authStore.isWorker)
const isDark = computed(() => settingsStore.darkMode)
const showPrivacyBanner = ref(false)
// La pantalla de canvi obligatori de contrasenya va sola, com el login: sense barra lateral ni
// capçalera, que pregunten al servidor cada pocs segons i amb el compte bloquejat (423) feien
// una allau d'errors (i el tallafocs del servidor pot acabar bloquejant la IP).
const isLoginRoute = computed(() => route.name === 'login' || route.name === 'force-password-change')
const canviObligatori = computed(() => !!authStore.user?.must_change_password)

// L'API respon 423 quan cal canviar la contrasenya (p. ex. després d'un restabliment amb la
// sessió ja oberta): es marca i es porta a la pantalla de canvi.
function onCanviObligatori() {
  if (authStore.user) authStore.user.must_change_password = true
  if (route.name !== 'force-password-change') router.push({ name: 'force-password-change' })
}
window.addEventListener('crt:canvi-contrasenya', onCanviObligatori)

// ── Geolocation consent check (highest priority for workers) ────
const needsGeoConsent = ref(false)

// Qui fitxa: treballadors i el lloc de Gerència (té rol d'administració, però fitxa com la resta
// des del 13-10-2026). Han d'acceptar l'avís de geolocalització i tenir la ubicació permesa.
const potFitxar = computed(() => authStore.isWorker || authStore.user?.job_profile === 'Gerencia')

function checkGeoConsent() {
  if (authStore.isAuthenticated && potFitxar.value && authStore.user) {
    const dbConsent = !!authStore.user.geo_consent_accepted_at
    const localConsent = !!localStorage.getItem(`crt_geo_consent_${authStore.userId}`)
    needsGeoConsent.value = !dbConsent && !localConsent
  } else {
    needsGeoConsent.value = false
  }
}

function geoConsentDone() {
  needsGeoConsent.value = false
  checkNativeGeo()
}

// ── Native Geo Permission Blocker ────
const nativeGeoDenied = ref(false)
// L'avís es pot apartar per treballar; torna a sortir a cada sessió mentre no hi hagi ubicació.
const geoAvisTancat = ref(false)

const refrescaPagina = () => window.location.reload()
async function checkNativeGeo() {
  if (!authStore.isAuthenticated || !potFitxar.value) return

  // 'granted' | 'denied' | 'prompt' | null (API no disponible o ha fallat la consulta)
  let estatPermisos = null
  if (navigator.permissions) {
    try {
      const status = await navigator.permissions.query({ name: 'geolocation' })
      estatPermisos = status.state
      nativeGeoDenied.value = status.state === 'denied'
      status.onchange = () => {
        nativeGeoDenied.value = status.state === 'denied'
      }
    } catch (e) {
      console.warn("Permissions API error", e)
    }
  }

  // Comprovació real amb GPS quan la Permissions API no dona una resposta definitiva (no
  // existeix, ha fallat la consulta, o encara no s'ha decidit): sense això, en navegadors on
  // la Permissions API no funciona bé, un "desactivada" es queda penjat per sempre, perquè
  // abans només es tornava a provar si `nativeGeoDenied` ja era false.
  if (estatPermisos !== 'denied' && estatPermisos !== 'granted') {
    navigator.geolocation.getCurrentPosition(
      () => { nativeGeoDenied.value = false },
      (err) => {
        if (err.code === 1) nativeGeoDenied.value = true
      },
      { timeout: 10000, enableHighAccuracy: false }
    )
  }
}

// ── Onboarding check ────────────────────────────────────────────
const needsOnboarding = ref(false)

async function checkOnboarding() {
  if (authStore.isAuthenticated && authStore.isWorker) {
    try {
      const user = authStore.user || await db.getUser(authStore.userId)
      // Mana el perfil d'alta que li ha assignat gestió, no la seva categoria: el filtre
      // per «Fisioterapeuta» feia que assignar una alta a una terapeuta ocupacional o a
      // coordinació no servís de res, sense dir-ho enlloc.
      needsOnboarding.value = !!(user && user.onboarding_completed === false && user.onboarding_profile_id)
    } catch (e) {
      console.error('[Onboarding] Error:', e)
      needsOnboarding.value = false
    }
  } else {
    needsOnboarding.value = false
  }
}

async function onboardingDone() {
  needsOnboarding.value = false
  // Refresh user in store
  authStore.user = await db.getUser(authStore.userId)
  // Check urgent docs after onboarding
  await checkUrgentDocs()
}

// ── Urgent document blocking ────────────────────────────────────
const urgentDocs = ref([])
const urgentDoc = computed(() => urgentDocs.value[0] || null)
const urgentDocsCount = computed(() => urgentDocs.value.length)
const urgentAccepted = ref(false)
const urgentSigning = ref(false)

async function checkUrgentDocs() {
  if (authStore.isAuthenticated && authStore.isWorker) {
    try {
      const user = authStore.user || await db.getUser(authStore.userId)
      if (user?.job_profile === 'Gerencia') {
        urgentDocs.value = []
        return
      }
      urgentDocs.value = await db.getUnsignedUrgentDocs(authStore.userId)
      console.log('[UrgentDocs] Unsigned count:', urgentDocs.value.length)
      urgentAccepted.value = false
    } catch (e) {
      console.error('[UrgentDocs] Error:', e)
      urgentDocs.value = []
    }
  } else {
    urgentDocs.value = []
  }
}

async function signUrgentDoc() {
  if (!urgentDoc.value || !urgentAccepted.value) return
  urgentSigning.value = true

  try {
    // Record view if needed
    let sig = await db.getDocSignature(urgentDoc.value.id, authStore.userId)
    if (!sig) {
      sig = await db.addDocSignature({
        document_id: urgentDoc.value.id, user_id: authStore.userId,
        viewed_at: new Date().toISOString(), signed_at: null,
        document_hash: null, signature_hash: null,
        timestamp_source: null, timestamp_token: null,
        ip_address: '127.0.0.1', user_agent: navigator.userAgent
      })
    }

    // Create signature package
    const sigPackage = await createSignaturePackage({
      documentId: urgentDoc.value.id,
      documentContent: urgentDoc.value.content,
      userId: authStore.userId,
      userName: authStore.userName,
      userEmail: authStore.userEmail,
      userDni: authStore.user?.dni
    })

    console.log('[UrgentSign] Updating signature:', sig.id, sigPackage.signed_at)
    const updateResult = await db.updateDocSignature({
      ...sig,
      signed_at: sigPackage.signed_at,
      document_hash: sigPackage.document_hash,
      signature_hash: sigPackage.signature_hash,
      timestamp_source: sigPackage.timestamp.source,
      timestamp_token: sigPackage.timestamp.token || sigPackage.timestamp.bindingHash,
      signing_payload: sigPackage.signing_payload,
      legal_basis: sigPackage.legal_basis,
      ip_address: sigPackage.signer.ip_address,
      user_agent: sigPackage.signer.user_agent
    })
    console.log('[UrgentSign] Update response:', updateResult)

    console.log('[UrgentSign] Signature successful')
    auditLog(authStore.userId, 'SIGN_URGENT_DOCUMENT', 'document', urgentDoc.value.id,
      `Firma urgent: ${urgentDoc.value.title} | Hash: ${sigPackage.signature_hash.substring(0, 16)}...`)

    // Refresh urgent docs list — IMPORTANT: await to ensure modal closes only when data is updated
    await checkUrgentDocs()
  } catch (err) {
    console.error('[UrgentSign] Error:', err)
    alert('Error en la firma. Torneu-ho a provar.')
  } finally {
    urgentSigning.value = false
  }
}

// Watch auth state changes to check for urgent docs and redirect from login
watch(() => settingsStore.darkMode, (val) => {
  if (val) {
    document.body.classList.add('dark-mode')
  } else {
    document.body.classList.remove('dark-mode')
  }
}, { immediate: true })

watch(() => authStore.isAuthenticated, async (val) => {
  if (val) {
    // Amb el canvi de contrasenya pendent, l'API ho bloqueja tot (423): s'espera que la canviï.
    if (canviObligatori.value) return
    checkGeoConsent()
    if (!needsGeoConsent.value) checkNativeGeo()
    await checkOnboarding()
    await checkUrgentDocs()
  } else if (authStore.isInitialized && route.meta?.requiresAuth) {
    // Sessió perduda DESPRÉS d'haver-la comprovat (tancar sessió, token caducat). En recarregar
    // (F5), abans de comprovar-la isAuthenticated encara és false: si s'enviava a /login aquí,
    // en confirmar la sessió el router la treia del login cap a l'inici i es perdia la pàgina.
    router.push({ name: 'login', query: { redirect: route.fullPath } })
  }
}, { immediate: true })

// Un cop canviada la contrasenya, es fan les comprovacions que s'havien deixat per després.
watch(canviObligatori, async (val, abans) => {
  if (abans && !val && authStore.isAuthenticated) {
    checkGeoConsent()
    if (!needsGeoConsent.value) checkNativeGeo()
    await checkOnboarding()
    await checkUrgentDocs()
  }
})

// We no longer need the route name watcher for login redirects as the router's beforeEach and meta.guest already handle it properly.

// Mobile detection (reactive)
const isMobile = ref(window.innerWidth <= 1024)
function onResize() {
  isMobile.value = window.innerWidth <= 1024
}

// Es torna a comprovar la ubicació en tornar a la pestanya/app: si s'ha activat el permís
// des dels ajustos del mòbil mentre l'app estava oberta, no cal esperar a refrescar la pàgina.
function onVisibilityChange() {
  if (document.visibilityState === 'visible' && authStore.isAuthenticated && potFitxar.value && !needsGeoConsent.value) {
    checkNativeGeo()
  }
}

onMounted(async () => {
  await authStore.checkAuth()
  const consent = localStorage.getItem('crt_privacy_consent')
  if (!consent) {
    showPrivacyBanner.value = true
  }
  window.addEventListener('resize', onResize)
  document.addEventListener('visibilitychange', onVisibilityChange)
  // Check geo consent, onboarding and urgent docs on load (no amb el canvi de contrasenya pendent)
  if (canviObligatori.value) return
  checkGeoConsent()
  if (!needsGeoConsent.value) checkNativeGeo()
  await checkOnboarding()
  await checkUrgentDocs()
})

onUnmounted(() => {
  window.removeEventListener('resize', onResize)
  document.removeEventListener('visibilitychange', onVisibilityChange)
})

function acceptPrivacy() {
  localStorage.setItem('crt_privacy_consent', JSON.stringify({
    accepted: true,
    date: new Date().toISOString(),
    types: ['data_processing', 'geolocation']
  }))
  showPrivacyBanner.value = false
}

function rejectPrivacy() {
  localStorage.setItem('crt_privacy_consent', JSON.stringify({
    accepted: false,
    date: new Date().toISOString(),
    types: []
  }))
  showPrivacyBanner.value = false
}
</script>

<style>
/* Global transition */
.fade-enter-active, .fade-leave-active {
  transition: opacity 0.2s ease;
}
.fade-enter-from, .fade-leave-to {
  opacity: 0;
}

/* ============================================
   MOBILE RESPONSIVE — Global overrides
   ============================================ */
.avis-ubicacio { bottom: 0; }

@media (max-width: 1024px) {
  /* Hide desktop sidebars on mobile */
  .sidebar,
  aside.sidebar,
  .worker-sidebar,
  aside.worker-sidebar {
    display: none !important;
  }

  /* L'avís d'ubicació va per sobre de la barra inferior, no al damunt: s'hi ha de poder navegar. */
  .avis-ubicacio {
    bottom: calc(57px + env(safe-area-inset-bottom, 0px)) !important;
  }

  /* Full width main on mobile (no sidebar) */
  .app-layout {
    display: flex;
    flex-direction: column;
  }

  .app-main {
    width: 100% !important;
    margin-left: 0 !important;
  }

  /* Add padding at bottom for the bottom nav bar */
  .app-content {
    padding-bottom: calc(64px + env(safe-area-inset-bottom, 0px)) !important;
  }

  /* Prevent horizontal overflow on mobile */
  #crt-app,
  body,
  html {
    overflow-x: hidden;
  }

  /* Safe area for top notch */
  .app-header,
  header.app-header {
    padding-top: env(safe-area-inset-top, 0);
  }
}

/* ============================================
   PREMIUM NAVIGATION LOADER
   ============================================ */
.nav-progress {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  height: 3px;
  z-index: 1000000;
  overflow: hidden;
  background: transparent;
  pointer-events: none;
}
.nav-progress span {
  position: absolute;
  top: 0;
  left: 0;
  height: 100%;
  width: 40%;
  background: var(--color-accent, var(--color-primary));
  border-radius: 0 3px 3px 0;
  animation: navProgress 1s ease-in-out infinite;
}
@keyframes navProgress {
  from { left: -40%; }
  to { left: 100%; }
}

.nav-loader-overlay {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.25);
  backdrop-filter: blur(3px);
  -webkit-backdrop-filter: blur(3px);
  z-index: 999999;
  display: flex;
  align-items: center;
  justify-content: center;
  pointer-events: all; /* Blocks all interaction */
  animation: navFade 0.2s ease;
}

.nav-loader-content {
  text-align: center;
  background: var(--color-bg-card, #fff);
  border: 1px solid var(--color-border, #e2e8f0);
  border-radius: 16px;
  padding: 28px 40px;
  box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25);
  min-width: 220px;
}

.nav-loader-text {
  margin-top: 16px;
  font-weight: 600;
  color: var(--color-text, #1a202c);
  font-size: 1rem;
}

.premium-spinner {
  width: 44px;
  height: 44px;
  border: 4px solid var(--color-border, #e2e8f0);
  border-top-color: var(--color-accent, var(--color-primary));
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
  margin: 0 auto;
}

@keyframes navFade {
  from { opacity: 0; }
  to { opacity: 1; }
}

@keyframes spin {
  to { transform: rotate(360deg); }
}

@keyframes fadeInDown {
  from { opacity: 0; transform: translateY(-10px); }
  to { opacity: 1; transform: translateY(0); }
}
</style>
