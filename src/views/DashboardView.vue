<template>
  <TaulerRrhh v-if="authStore.isHr && activeTab !== 'menu'" />
  <div v-else>
    <div class="page-header" v-if="activeTab !== 'menu'">
      <div>
        <h1 class="page-title">Inici</h1>
        <p class="page-subtitle">El resum del dia: què cal revisar avui i com va la plantilla.</p>
      </div>
      <div class="page-actions" v-if="authStore.isAdmin">
        <button class="btn btn-secondary" @click="$router.push('/tauler')" title="El que veu RRHH quan entra">Veure el tauler de RRHH</button>
        <button class="btn btn-primary" @click="$router.push('/reports')">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
          {{ t('reports') }}
        </button>
      </div>
    </div>
    <div class="page-header" v-else>
      <div>
        <h1 class="page-title">Totes les opcions</h1>
        <p class="page-subtitle">Totes les pantalles de gestió, agrupades com al menú.</p>
      </div>
    </div>

    <!-- Mapa de treballadors per zona: a dalt de tot, igual que al tauler de RRHH -->
    <MapaZones v-if="authStore.isAdmin && activeTab !== 'menu'" class="dash-mapa" />

    <!-- Stats Cards -->
    <div class="stats-grid" id="stats-grid" v-if="activeTab !== 'menu'">
      <div class="stat-card primary" v-if="authStore.isAdmin">
        <div class="stat-label">{{ t('total_employees') }}</div>
        <div class="stat-value">{{ totalEmployees }}</div>
        <div class="stat-trend">↗ {{ t('active_workdays') }}</div>
      </div>
      <div class="stat-card" :class="{ primary: !authStore.isAdmin }">
        <div class="stat-label">{{ t('hours_today') }}</div>
        <div class="stat-value">{{ hoursToday }}</div>
        <div class="stat-trend" v-if="workLogStore.isWorking">⏱ {{ t('workday_active') }}</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">{{ t('hours_week') }}</div>
        <div class="stat-value">{{ hoursWeek }}</div>
      </div>
      <div class="stat-card">
        <div class="stat-label">{{ t('hours_month') }}</div>
        <div class="stat-value">{{ hoursMonth }}</div>
        <div class="text-small text-muted" style="margin-top:4px;">{{ totalExtraHours }} d'hores extres</div>
      </div>
      <div class="stat-card stat-clicable" v-if="authStore.isAdmin" role="link" tabindex="0" @click="$router.push('/safata')" @keydown.enter="$router.push('/safata')" title="Obrir la safata d'avisos">
        <div class="stat-label">{{ t('pending_requests') }}</div>
        <div class="stat-value">{{ pendingRequests }}</div>
        <div class="text-small" style="margin-top:4px;color:var(--color-accent);">Obrir la safata →</div>
      </div>
    </div>


    <div class="dashboard-grid" :class="{ 'dash-sol': authStore.isAdmin }" v-if="activeTab !== 'menu'">
      <!-- Esquerra: el que passa avui -->
      <div>
        <!-- Admin: Recent Activity -->
        <div v-if="authStore.isAdmin" class="card" id="admin-activity">
          <div class="card-header">
            <h3 class="card-title">Fitxatges d'avui</h3>
            <div class="text-small text-muted">{{ recentLogs.length }} {{ recentLogs.length === 1 ? 'fitxatge' : 'fitxatges' }} · {{ avuEnCurs }} en curs</div>
          </div>
          
          <div v-if="recentLogs.length === 0" class="empty-state">
            <p>Encara no hi ha cap fitxatge avui.</p>
          </div>
          
          <template v-else>
            <!-- Desktop Table View -->
            <div class="table-responsive hide-on-mobile act-scroll">
              <table>
                <thead>
                  <tr>
                    <th>{{ t('employee') }}</th>
                    <th>{{ t('date') }}</th>
                    <th>{{ t('start_time') }}</th>
                    <th>{{ t('end_time') }}</th>
                    <th>{{ t('worked_hours') }}</th>
                    <th>{{ t('status') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="log in recentLogs" :key="log.id" class="act-fila" @click="$router.push(`/work-logs/${log.id}/detail`)" title="Obrir el detall del fitxatge">
                    <td><strong class="act-nom">{{ nomBonic(getUserName(log.user_id)) }}</strong></td>
                    <td>{{ formatDate(log.date) }}</td>
                    <td>{{ formatTime(log.start_time) }}</td>
                    <td>{{ log.end_time ? formatTime(log.end_time) : '—' }}</td>
                    <td>
                      <span v-if="!log.end_time" class="act-encurs">● En curs</span>
                      <span v-else>{{ formatHM(log.effective_hours ?? log.total_hours_worked) }}</span>
                    </td>
                    <td>
                      <span v-if="!log.end_time" class="text-muted text-small">—</span>
                      <span v-else class="badge" :class="statusBadge(log.status)">{{ t(log.status) || log.status }}</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Mobile Card List View -->
            <div class="mobile-activity-list show-on-mobile act-scroll">
              <div v-for="log in recentLogs" :key="log.id" class="mobile-log-card" @click="$router.push(`/work-logs/${log.id}/detail`)">
                <div class="mobile-log-header">
                  <div class="mobile-log-name">{{ nomBonic(getUserName(log.user_id)) }}</div>
                  <span v-if="!log.end_time" class="act-encurs">● En curs</span>
                  <span v-else class="badge" :class="statusBadge(log.status)">{{ t(log.status) || log.status }}</span>
                </div>
                <div class="mobile-log-date">{{ formatDate(log.date) }}</div>
                <div class="mobile-log-body mt-sm">
                  <div class="mobile-log-item">
                    <span class="mobile-log-label">Inici/Fi</span>
                    <span>{{ formatTime(log.start_time) }} – {{ log.end_time ? formatTime(log.end_time) : 'en curs' }}</span>
                  </div>
                  <div class="mobile-log-item">
                    <span class="mobile-log-label">Hores</span>
                    <span style="font-weight:700;">{{ log.end_time ? formatHM(log.effective_hours ?? log.total_hours_worked) : '—' }}</span>
                  </div>
                </div>
              </div>
            </div>
          </template>
        </div>

        <!-- Weekly Chart (Desktop/Tablet) -->
        <div class="card hide-on-mobile" :class="{ 'mt-lg': authStore.isAdmin }" id="weekly-chart">
          <div class="card-header">
            <h3 class="card-title">{{ t('weekly_summary') }}</h3>
          </div>
          <div class="chart-bars">
            <div class="chart-bar-group" v-for="(day, index) in weekDays" :key="index">
              <div class="chart-bar" :class="{ highlight: index === todayIndex }"
                :style="{ height: day.height + 'px' }"></div>
              <span class="chart-bar-label">{{ day.label }}</span>
            </div>
          </div>
        </div>

        <!-- Weekly Summary List (Mobile) -->
        <div class="card show-on-mobile" :class="{ 'mt-lg': authStore.isAdmin }" id="weekly-summary-mobile">
          <div class="card-header">
            <h3 class="card-title">{{ t('weekly_summary') }}</h3>
          </div>
          <div class="mobile-summary-list">
            <div v-for="(day, index) in weekDays" :key="index" class="mobile-summary-item" 
              :style="index === todayIndex ? 'border-left: 3px solid var(--color-accent)' : ''">
              <span class="mobile-summary-day">{{ day.fullLabel || day.label }}</span>
              <span class="mobile-summary-value">{{ formatHM(day.hours) }}</span>
            </div>
          </div>
        </div>

        <!-- Worker: Quick link to full dashboard -->
        <div v-if="authStore.isWorker" class="card mt-lg">
          <div style="display:flex;align-items:center;justify-content:space-between;">
            <div>
              <h3 class="card-title">Fitxatge i Calendari</h3>
              <p class="text-small text-muted">Sol·licitud de permisos, calendari laboral i fitxatge</p>
            </div>
            <button class="btn btn-accent" @click="$router.push('/worker')">Obrir →</button>
          </div>
        </div>
      </div>

      <!-- Dreta: compte de temps (només per a qui fitxa) -->
      <div v-if="!authStore.isAdmin">
        <!-- Time Tracker Widget -->
        <div v-if="!authStore.isAdmin" class="time-tracker" id="time-tracker">
          <div class="tracker-label">{{ t('time_tracker') }}</div>
          <div class="tracker-time">{{ workLogStore.formattedElapsed }}</div>
          <div v-if="workLogStore.isWorking && workLogStore.horaEntrada" class="tracker-entrada">Entrada a les <strong>{{ workLogStore.horaEntrada }}</strong></div>
          <div class="tracker-buttons" v-if="workLogStore.isWorking">
            <button class="tracker-btn stop" @click="endWorkday" :title="t('end_workday')">⏹</button>
          </div>
          <div v-else style="font-size: 0.85rem; opacity: 0.7; margin-top: 8px;">
            {{ t('workday_not_started') }}
          </div>
        </div>

      </div>
    </div>

    <!-- ═══ Admin: anàlisi al detall (plegat per defecte; recorda què has obert) ═══ -->
    <div v-if="authStore.isAdmin && activeTab !== 'menu'" class="dash-detalls">
      <h2 class="dash-seccio">Més anàlisi</h2>
    <div class="card mt-lg dash-detall" id="worker-analysis-card">
      <div class="card-header dash-toggle" role="button" tabindex="0" :aria-expanded="!!obert.analisi" @click="alterna('analisi')" @keydown.enter.prevent="alterna('analisi')" @keydown.space.prevent="alterna('analisi')">
        <div>
          <h3 class="card-title">📈 Anàlisi per treballador</h3>
          <div class="text-small text-muted">Hores treballades contra les autoritzades d'una persona i un mes</div>
        </div>
        <span class="dash-fletxa" :class="{ obert: obert.analisi }" aria-hidden="true">›</span>
      </div>
      <div v-if="obert.analisi" class="dash-cos">
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:6px;">
          <SelectorPersona v-model="selectedWorkerId" :persones="analysisWorkers" style="width:240px;" />
          <select class="form-select" v-model="analysisMonth">
            <option v-for="m in analysisMonths" :key="m.value" :value="m.value">{{ m.label }}</option>
          </select>
        </div>
      <div v-if="!selectedWorkerId" class="empty-state">Seleccioneu un treballador</div>
      <template v-else>
        <!-- KPIs -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(115px,1fr));gap:10px;margin:8px 0 16px;">
          <div class="stat-card" style="padding:10px;">
            <div class="stat-label">Treballat</div>
            <div style="font-size:1.3rem;font-weight:700;color:var(--color-primary);">{{ formatHM(monthlyAnalysis.worked) }}</div>
          </div>
          <div class="stat-card" style="padding:10px;">
            <div class="stat-label">Bàsic contractat</div>
            <div style="font-size:1.3rem;font-weight:700;">{{ formatHM(monthlyAnalysis.basic) }}</div>
          </div>
          <div class="stat-card" style="padding:10px;">
            <div class="stat-label">Complement. autoritzades</div>
            <div style="font-size:1.3rem;font-weight:700;color:var(--color-warning);">{{ formatHM(monthlyAnalysis.complementary) }}</div>
          </div>
          <div class="stat-card" style="padding:10px;">
            <div class="stat-label">Màxim autoritzat</div>
            <div style="font-size:1.3rem;font-weight:700;">{{ formatHM(monthlyAnalysis.max) }}</div>
          </div>
          <div class="stat-card" style="padding:10px;" v-if="monthlyAnalysis.overflow > 0.01">
            <div class="stat-label" style="color:var(--color-danger);">Excés no autoritzat</div>
            <div style="font-size:1.3rem;font-weight:700;color:var(--color-danger);">+{{ formatHM(monthlyAnalysis.overflow) }}</div>
          </div>
        </div>

        <div class="worker-analysis-grid">
          <div>
            <div class="text-small text-muted" style="margin-bottom:6px;font-weight:600;">Progressió mensual · treballat vs màxim autoritzat</div>
            <div style="height:190px;position:relative;">
              <Bar :data="monthlyChartData" :options="monthlyChartOptions" />
            </div>
          </div>
          <div>
            <div class="text-small text-muted" style="margin-bottom:6px;font-weight:600;">Desviació diària · treballat vs previst (horari)</div>
            <div style="height:190px;position:relative;">
              <Bar :data="dailyChartData" :options="dailyChartOptions" />
            </div>
          </div>
        </div>
      </template>
      </div>
    </div>
    <div class="card mt-lg dash-detall" id="admin-analytics-chart">
      <div class="card-header dash-toggle" role="button" tabindex="0" :aria-expanded="!!obert.analitica" @click="alterna('analitica')" @keydown.enter.prevent="alterna('analitica')" @keydown.space.prevent="alterna('analitica')">
        <div>
          <h3 class="card-title">📊 Analítica mensual</h3>
          <div class="text-small text-muted">Evolució d'hores extres i absències (6 mesos)</div>
        </div>
        <span class="dash-fletxa" :class="{ obert: obert.analitica }" aria-hidden="true">›</span>
      </div>
      <div v-if="obert.analitica" class="dash-cos">
        <div style="height: 250px; position: relative; width: 100%; min-width: 0;">
          <Bar v-if="analyticsChartData" :data="analyticsChartData" :options="chartOptions" />
          <div v-else class="empty-state">Carregant dades...</div>
        </div>
      </div>
    </div>
    <div class="card mt-lg dash-detall" id="ubicacio-resum-card">
      <div class="card-header dash-toggle" role="button" tabindex="0" :aria-expanded="!!obert.ubicacio" @click="alterna('ubicacio')" @keydown.enter.prevent="alterna('ubicacio')" @keydown.space.prevent="alterna('ubicacio')">
        <div>
          <h3 class="card-title">📍 Ubicació als fitxatges (domiciliària)</h3>
          <div class="text-small text-muted">Últims 3 mesos: quants fitxatges porten alguna ubicació</div>
        </div>
        <span class="dash-fletxa" :class="{ obert: obert.ubicacio }" aria-hidden="true">›</span>
      </div>
      <div v-if="obert.ubicacio" class="dash-cos">
      <div v-if="ubicacioResum" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px;margin-top:8px;">
        <div style="text-align:center;padding:12px 0;">
          <div style="font-size:1.8rem;font-weight:700;color:var(--color-success);">{{ ubicacioResum.entrada_pct }}%</div>
          <div class="text-small text-muted">Entrades amb ubicació</div>
          <div class="text-small text-muted">({{ ubicacioResum.entrada_amb_ubicacio }} de {{ ubicacioResum.total }})</div>
        </div>
        <div style="text-align:center;padding:12px 0;">
          <div style="font-size:1.8rem;font-weight:700;color:var(--color-warning);">{{ ubicacioResum.sortida_pct }}%</div>
          <div class="text-small text-muted">Sortides amb ubicació</div>
          <div class="text-small text-muted">({{ ubicacioResum.sortida_amb_ubicacio }} de {{ ubicacioResum.total }})</div>
        </div>
      </div>
      <div v-else class="empty-state">Carregant dades...</div>
      </div>
    </div>
    <div v-if="pilotRadi" class="card mt-lg dash-detall" id="pilot-radi-card">
      <div class="card-header dash-toggle" role="button" tabindex="0" :aria-expanded="!!obert.radi" @click="alterna('radi')" @keydown.enter.prevent="alterna('radi')" @keydown.space.prevent="alterna('radi')">
        <div>
          <h3 class="card-title">📐 Radi de verificació — informe del pilot</h3>
          <div class="text-small text-muted">Evidència per fixar el radi mínim (EIPD §6.1.bis)</div>
        </div>
        <span class="dash-fletxa" :class="{ obert: obert.radi }" aria-hidden="true">›</span>
      </div>
      <div v-if="obert.radi" class="dash-cos">
      <div v-if="pilotRadi.n_hitos === 0 && pilotRadi.n_visites === 0" class="text-small text-muted" style="padding:14px 0;">
        El pilot encara no ha generat dades. Quan hi hagi hitos reals, aquí apareixerà el radi aconsellat.
      </div>
      <template v-else>
        <div style="display:flex;gap:14px;flex-wrap:wrap;margin:14px 0;">
          <div style="flex:1;min-width:180px;background:linear-gradient(135deg,#00806C,#3B82F6);color:#fff;border-radius:12px;padding:16px;text-align:center;">
            <div style="font-size:0.75rem;opacity:.85;">RADI ACONSELLAT A FIXAR</div>
            <div style="font-size:2rem;font-weight:800;">{{ pilotRadi.radi_recomanat_m ?? '—' }} m</div>
            <div style="font-size:0.72rem;opacity:.8;">base {{ pilotRadi.radi_base_m }} m + p95 de la precisió GPS real</div>
          </div>
          <div v-if="pilotRadi.precisio" style="flex:1;min-width:180px;background:var(--color-bg);border:1px solid var(--color-border-light);border-radius:12px;padding:16px;">
            <div style="font-size:0.75rem;color:var(--color-text-secondary);">Precisió GPS (n={{ pilotRadi.n_hitos }})</div>
            <div style="font-size:0.9rem;margin-top:6px;">p50 <b>{{ pilotRadi.precisio.p50 }} m</b> · p90 <b>{{ pilotRadi.precisio.p90 }} m</b> · p95 <b>{{ pilotRadi.precisio.p95 }} m</b> · màx <b>{{ pilotRadi.precisio.max }} m</b></div>
          </div>
          <div v-if="pilotRadi.fora_radi" style="flex:1;min-width:180px;background:var(--color-bg);border:1px solid var(--color-border-light);border-radius:12px;padding:16px;">
            <div style="font-size:0.75rem;color:var(--color-text-secondary);">Visites (n={{ pilotRadi.n_visites }})</div>
            <div style="font-size:0.9rem;margin-top:6px;">fora de radi: <b>{{ pilotRadi.fora_radi.n }}</b> ({{ pilotRadi.fora_radi.pct }}%)</div>
            <div v-if="pilotRadi.fora_radi.zona_grisa > 0" style="font-size:0.8rem;color:var(--color-warning);margin-top:4px;">⚠ {{ pilotRadi.fora_radi.zona_grisa }} en zona grisa (possibles falsos negatius)</div>
          </div>
        </div>
        <div class="text-small text-muted">Després del període de prova, el DPD fixa el radi definitiu amb aquesta evidència (mínim necessari, sense falsos negatius sistemàtics).</div>
      </template>
      </div>
    </div>
    </div>

    <!-- ═══ Menú de gestió (mòbil): les mateixes seccions i permisos que el menú lateral ═══ -->
    <div v-if="activeTab === 'menu'" style="padding-bottom:100px;">
      <section v-for="sec in seccionsMenu" :key="sec.titol" class="gm-seccio">
        <h2 class="gm-titol">{{ sec.titol }}</h2>
        <div class="gm-graella">
          <button v-for="e in sec.entrades" :key="e.nom" type="button" class="gm-entrada" :class="{ perill: e.perill }"
            @click="e.to ? $router.push(e.to) : e.accio()">
            <span class="gm-icona">{{ e.icona }}</span>
            <span class="gm-text"><strong>{{ e.nom }}</strong><small>{{ e.ajuda }}</small></span>
          </button>
        </div>
      </section>
    </div>

    <div class="rdl-notice">{{ t('rdl_notice') }} · {{ t('rdl_retention') }}</div>

    <!-- Reject Modal -->
    <div v-if="showRejectModal" class="modal-overlay" @click.self="showRejectModal = false">
      <div class="modal">
        <div class="modal-header">
          <h3 class="modal-title">{{ t('reject') }}</h3>
          <button class="icon-btn" @click="showRejectModal = false">✕</button>
        </div>
        <div class="form-group">
          <label class="form-label">{{ t('rejection_reason') }}</label>
          <FrasesRapides clau="rebuig_fitxatge" v-model="rejectReason" />
          <textarea class="form-textarea" v-model="rejectReason"></textarea>
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline" @click="showRejectModal = false">{{ t('cancel') }}</button>
          <button class="btn btn-danger" @click="confirmReject">{{ t('reject') }}</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import FrasesRapides from '../components/FrasesRapides.vue'
import SelectorPersona from '../components/SelectorPersona.vue'
import { ref, computed, onMounted, nextTick, watch } from 'vue'
import { carregaHoraris, horariDelDia } from '../utils/horariVigent'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useWorkLogStore } from '../stores/workLog'
import { TILE_URL, TILE_ATTRIBUTION, TILE_MAX_ZOOM } from '../config/geo'
// import { db, BARCELONA_HOLIDAYS_2026 } from '../services/db'
import { db } from '../services/db'
import api from '../services/apiClient'
import { confirma } from '../utils/dialegs'
import { getCurrentPosition, BARCELONA_POSTAL_CODES, VALLES_MUNICIPALITIES } from '../services/geolocation'
import { getPolygon, getGeoJsonBounds } from '../services/geoPolygonService'
import { i18n } from '../i18n'
import { formatHM } from '../utils/formatHours'
import { Bar } from 'vue-chartjs'
import { Chart as ChartJS, Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale } from 'chart.js'
import { diaLocal } from '../utils/diaLocal'
// RRHH entra al tauler senzill (només el que ha de fer, amb ajuda a cada targeta) en lloc d'aquest resum.
import TaulerRrhh from '../components/TaulerRrhh.vue'
import MapaZones from '../components/MapaZones.vue'

ChartJS.register(Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale)

const authStore = useAuthStore()
const workLogStore = useWorkLogStore()
const router = useRouter()
const route = useRoute()
const t = (key) => i18n.t(key)

const props = defineProps({ initialTab: { type: String, default: '' } })
const activeTab = computed(() => props.initialTab || (route.name === 'admin-menu' ? 'menu' : 'tauler'))

const showRejectModal = ref(false)
const rejectReason = ref('')
const rejectLogId = ref(null)

const totalEmployees = ref(0)
const users = ref([])

// Blocs d'anàlisi al detall: plegats per defecte; es recorda què ha obert cada persona.
const CLAU_DETALLS = 'crt:inici-obert'
const obert = ref((() => { try { return JSON.parse(localStorage.getItem(CLAU_DETALLS)) || {} } catch { return {} } })())
function alterna(clau) {
  obert.value = { ...obert.value, [clau]: !obert.value[clau] }
  try { localStorage.setItem(CLAU_DETALLS, JSON.stringify(obert.value)) } catch { /* sense emmagatzematge */ }
}

// «Nom Cognom» amb majúscula inicial (els noms vénen en majúscules de la importació).
function nomBonic(nom) {
  return String(nom || '').toLowerCase().replace(/(^|[\s'-])(\p{L})/gu, (m, sep, l) => sep + l.toUpperCase())
}

const ubicacioResum = ref(null)
async function fetchUbicacioResum() {
  try {
    const { api } = await import('../services/apiClient')
    ubicacioResum.value = await api.get('/v1/work-logs/sense-ubicacio-resum')
  } catch (e) { /* no admin/hr o API antiga */ }
}

const pilotRadi = ref(null)
async function fetchPilotRadi() {
  if (!authStore.isAdmin) return
  try { pilotRadi.value = await db.getPilotRadi() } catch (e) { /* no admin o API antiga */ }
}

async function fetchStats() {
  try {
    const [allUsers] = await Promise.all([
      db.getUsers(),
      workLogStore.loadLogs()
    ])
    users.value = allUsers
    totalEmployees.value = allUsers.filter(u => u.role === 'worker' && u.active).length
  } catch (e) {
    console.error(e)
  }
}

function formatH(hoursDecimal) {
  return formatHM(hoursDecimal)
}

const hoursToday = computed(() => {
  const today = new Date().toISOString().split('T')[0]
  const uid = authStore.isAdmin ? null : authStore.userId
  return formatH(workLogStore.logs
    .filter(l => l.date && l.date.substring(0, 10) === today && (!uid || l.user_id === uid))
    .reduce((s, l) => {
      let h = Number((l.effective_hours ?? l.total_hours_worked) || 0)
      if (!l.end_time && l.start_time) {
        const start = new Date(l.start_time)
        h += Math.max(0, (new Date() - start) / 3600000)
      }
      return s + h
    }, 0))
})

const hoursWeek = computed(() => {
  const now = new Date(); const weekStart = new Date(now); weekStart.setDate(now.getDate() - now.getDay() + 1); weekStart.setHours(0,0,0,0)
  const uid = authStore.isAdmin ? null : authStore.userId
  const ws = weekStart.toISOString().split('T')[0]
  return formatH(workLogStore.logs
    .filter(l => l.date && l.date.substring(0, 10) >= ws && (!uid || l.user_id === uid))
    .reduce((s, l) => s + Number((l.effective_hours ?? l.total_hours_worked) || 0), 0))
})

const hoursMonth = computed(() => {
  const month = new Date().toISOString().slice(0, 7)
  const uid = authStore.isAdmin ? null : authStore.userId
  return formatH(workLogStore.logs
    .filter(l => l.date && l.date.substring(0, 7) === month && (!uid || l.user_id === uid))
    .reduce((s, l) => s + Number((l.effective_hours ?? l.total_hours_worked) || 0), 0))
})

const pendingRequests = ref(0)

async function fetchPendingCount() {
  const absences = await db.getAbsences()
  const pendingAbs = absences.filter(a => a.approved === null).length
  pendingRequests.value = workLogStore.logs.filter(l => l.status === 'pending').length + pendingAbs
}

const pendingLogs = computed(() => workLogStore.logs.filter(l => l.status === 'pending').sort((a, b) => new Date(b.date) - new Date(a.date)))
// Còpia abans d'ordenar (sort() sobre el store reordenava la llista de totes les pantalles) i per data i hora.
// Fitxatges d'AVUI de tothom (abans només es veien els 8 últims del mes i sempre faltava gent):
// primer els que encara treballen i, després, els acabats, de més nou a més antic.
const avuISO = computed(() => diaLocal(new Date()))
const recentLogs = computed(() => workLogStore.logs
  .filter(l => diaLocal(l.date) === avuISO.value)
  .sort((a, b) => (!a.end_time === !b.end_time ? 0 : !a.end_time ? -1 : 1) || String(b.start_time).localeCompare(String(a.start_time))))
const avuEnCurs = computed(() => recentLogs.value.filter(l => !l.end_time).length)

const totalExtraHours = computed(() => {
  const month = new Date().toISOString().slice(0, 7)
  const uid = authStore.isAdmin ? null : authStore.userId
  return formatH(workLogStore.logs
    .filter(l => l.date && l.date.substring(0, 7) === month && (!uid || l.user_id === uid))
    .reduce((s, l) => s + Number(l.extra_hours_unauthorized || 0) + Number(l.extra_hours_authorized || 0), 0))
})

const todayIndex = computed(() => { const d = new Date().getDay(); return d === 0 ? 6 : d - 1 })

const weekDays = computed(() => {
  const dayNames = ['Dl', 'Dt', 'Dc', 'Dj', 'Dv', 'Ds', 'Dg']
  const now = new Date(); const weekStart = new Date(now); weekStart.setDate(now.getDate() - now.getDay() + 1); weekStart.setHours(0,0,0,0)
  const uid = authStore.isAdmin ? null : authStore.userId
  const ws = weekStart.toISOString().split('T')[0]
  const weekLogs = workLogStore.logs.filter(l => l.date && l.date.substring(0, 10) >= ws && (!uid || l.user_id === uid))
  const dayHours = dayNames.map((label, i) => {
    const dayLogs = weekLogs.filter(l => { const d = new Date(l.date.substring(0, 10)).getDay(); return (d === 0 ? 6 : d - 1) === i })
    return { label, hours: dayLogs.reduce((s, l) => s + Number((l.effective_hours ?? l.total_hours_worked) || 0), 0) }
  })
  const maxHours = Math.max(...dayHours.map(d => d.hours), 1)
  return dayHours.map(d => ({ ...d, height: Math.max(6, (d.hours / maxHours) * 170) }))
})

// ── Admin Analytics Chart Data ──────────────────────────────────────────
const analyticsChartData = ref(null)

async function fetchAnalyticsData() {
  const labels = []
  const dataExt = []
  const dataAbs = []
  
  const allAbsences = await db.getAbsences()
  
  for (let i = 5; i >= 0; i--) {
     const d = new Date()
     d.setMonth(d.getMonth() - i)
     const mStr = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
     const labelStr = d.toLocaleDateString('ca-ES', { month: 'short', year: '2-digit' })
     labels.push(labelStr)
     
     // Extra hours
     const totalExt = workLogStore.logs.filter(l => l.date && l.date.substring(0, 7) === mStr).reduce((s, l) => s + Number(l.extra_hours_authorized || 0) + Number(l.extra_hours_unauthorized || 0), 0)
     dataExt.push(Number(totalExt).toFixed(1))
     
     // Absences
     const totalAbs = allAbsences.filter(a => a.start_date && diaLocal(a.start_date).substring(0, 7) === mStr).length
     dataAbs.push(totalAbs)
  }
  
  analyticsChartData.value = {
    labels,
    datasets: [
      {
        label: 'Desviació Horària (+h)',
        backgroundColor: '#f59e0b',
        borderRadius: 4,
        data: dataExt
      },
      {
        label: 'Ausències i Permisos (dies)',
        backgroundColor: '#ef4444',
        borderRadius: 4,
        data: dataAbs
      }
    ]
  }
}

const chartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { 
    legend: { 
      position: 'bottom', 
      labels: { 
        usePointStyle: true, 
        boxWidth: 8, 
        padding: 10,
        font: { size: 10, family: 'Outfit, sans-serif' } 
      } 
    } 
  },
  scales: {
    y: { 
      beginAtZero: true, 
      grid: { color: 'rgba(0,0,0,0.05)' },
      ticks: { font: { size: 9 } }
    },
    x: { 
      grid: { display: false },
      ticks: { font: { size: 9 }, maxRotation: 45, minRotation: 45 }
    }
  }
}

// ── Anàlisi per treballador (progressió mensual + desviació diària) ──────
const workSchedules = ref([])
const horarisAnteriors = ref([])
const authCodes = ref([])
const holidaySet = ref(new Set()) // dates 'YYYY-MM-DD' del calendari laboral (festius)
const selectedWorkerId = ref(null)
const analysisMonth = ref(new Date().toISOString().slice(0, 7))

const analysisWorkers = computed(() =>
  users.value.filter(u => u.role === 'worker' && u.active).sort((a, b) => a.name.localeCompare(b.name))
)

const analysisMonths = computed(() => {
  const arr = []
  const now = new Date()
  for (let i = 0; i < 6; i++) {
    const d = new Date(now.getFullYear(), now.getMonth() - i, 1)
    arr.push({
      value: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`,
      label: d.toLocaleDateString('ca-ES', { month: 'long', year: 'numeric' })
    })
  }
  return arr
})

// Horas programadas de un día concreto según el horario (days[].day usa 0=Dg..6=Ds, igual que getDay())
// Un día es laborable si tiene start/end y no está explícitamente desactivado (algunos horarios no traen 'active').
function scheduleDayHours(schedule, jsDay) {
  const cfg = schedule?.days?.find(d => (d.day === jsDay || d.day_num === jsDay))
  if (!cfg || cfg.active === false || !cfg.start || !cfg.end) return 0
  const [sh, sm] = String(cfg.start).split(':').map(Number)
  const [eh, em] = String(cfg.end).split(':').map(Number)
  return Math.max(0, (eh * 60 + em - sh * 60 - sm) / 60)
}

function monthDays(ym) {
  const [y, m] = ym.split('-').map(Number)
  return { y, m, days: new Date(y, m, 0).getDate() }
}

const selectedSchedule = computed(() => {
  const w = users.value.find(u => u.id === selectedWorkerId.value)
  if (!w) return null
  return workSchedules.value.find(s => s.id === w.work_schedule_id) || null
})

const monthlyAnalysis = computed(() => {
  const empty = { worked: 0, basic: 0, complementary: 0, max: 0, overflow: 0 }
  if (!selectedWorkerId.value) return empty
  const ym = analysisMonth.value
  const { y, m, days } = monthDays(ym)
  const sched = selectedSchedule.value

  // Dies EFECTIVAMENT treballats pel treballador (amb fichatge) dins el mes
  const workedDates = new Set(
    workLogStore.logs
      .filter(l => l.user_id === selectedWorkerId.value && l.date && l.date.substring(0, 7) === ym)
      .map(l => l.date.substring(0, 10))
  )

  // Bàsic previst per conveni: hores del conveni segons horari, NOMÉS pels dies
  // efectivament treballats i que són laborables segons el calendari laboral (exclou festius)
  let basic = 0
  if (sched) {
    workedDates.forEach(dateStr => {
      if (holidaySet.value.has(dateStr)) return // festiu del calendari laboral → no compta com a bàsic
      basic += scheduleDayHours(horariDelDia(sched, horarisAnteriors.value, selectedWorkerId.value, dateStr), new Date(dateStr + 'T00:00:00').getDay())
    })
  }

  // Complementàries autoritzades: codis assignats a aquest treballador, no revocats, vàlids dins el mes
  const monthStart = new Date(y, m - 1, 1)
  const monthEnd = new Date(y, m - 1, days, 23, 59, 59)
  const complementary = authCodes.value
    .filter(c => !c.revoked && Number(c.user_id) === Number(selectedWorkerId.value))
    .filter(c => {
      const vf = c.valid_from ? new Date(c.valid_from) : null
      const vt = c.valid_to ? new Date(c.valid_to) : null
      return vf && vt && vf <= monthEnd && vt >= monthStart
    })
    .reduce((s, c) => s + Number(c.authorized_hours || 0), 0)

  // Treballat efectiu del mes
  const worked = workLogStore.logs
    .filter(l => l.user_id === selectedWorkerId.value && l.date && l.date.substring(0, 7) === ym)
    .reduce((s, l) => s + Number((l.effective_hours ?? l.total_hours_worked) || 0), 0)

  const max = basic + complementary
  return { worked, basic, complementary, max, overflow: Math.max(0, worked - max) }
})

const monthlyChartData = computed(() => {
  const a = monthlyAnalysis.value
  const workedWithinMax = Math.min(a.worked, a.max)
  return {
    labels: ['Màxim autoritzat', 'Treballat'],
    datasets: [
      { label: 'Bàsic contractat', backgroundColor: '#3b82f6', data: [Number(a.basic.toFixed(2)), 0], stack: 's', borderRadius: 4 },
      { label: 'Complementàries autoritzades', backgroundColor: '#f59e0b', data: [Number(a.complementary.toFixed(2)), 0], stack: 's', borderRadius: 4 },
      { label: 'Treballat', backgroundColor: '#10b981', data: [0, Number(workedWithinMax.toFixed(2))], stack: 's', borderRadius: 4 },
      { label: 'Excés no autoritzat', backgroundColor: '#ef4444', data: [0, Number(a.overflow.toFixed(2))], stack: 's', borderRadius: 4 }
    ]
  }
})

const monthlyChartOptions = {
  indexAxis: 'y',
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 8, font: { size: 9 } } },
    tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${formatHM(ctx.raw)}` } }
  },
  scales: {
    x: { stacked: true, beginAtZero: true, grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { font: { size: 9 } } },
    y: { stacked: true, grid: { display: false }, ticks: { font: { size: 10 } } }
  }
}

const dailyAnalysis = computed(() => {
  if (!selectedWorkerId.value) return []
  const ym = analysisMonth.value
  const { y, m, days } = monthDays(ym)
  const sched = selectedSchedule.value
  const logs = workLogStore.logs.filter(l => l.user_id === selectedWorkerId.value && l.date && l.date.substring(0, 7) === ym)
  const arr = []
  for (let d = 1; d <= days; d++) {
    const dateStr = `${ym}-${String(d).padStart(2, '0')}`
    const isHoliday = holidaySet.value.has(dateStr)
    // Previst segons calendari laboral: 0 en festius
    const scheduled = (sched && !isHoliday) ? scheduleDayHours(horariDelDia(sched, horarisAnteriors.value, selectedWorkerId.value, dateStr), new Date(y, m - 1, d).getDay()) : 0
    const worked = logs
      .filter(l => l.date.substring(0, 10) === dateStr)
      .reduce((s, l) => s + Number((l.effective_hours ?? l.total_hours_worked) || 0), 0)
    arr.push({ d, scheduled, worked, isHoliday })
  }
  return arr
})

const dailyChartData = computed(() => {
  const a = dailyAnalysis.value
  return {
    labels: a.map(x => x.d),
    datasets: [
      { label: 'Previst (horari)', backgroundColor: 'rgba(148,163,184,0.45)', data: a.map(x => Number(x.scheduled.toFixed(2))), borderRadius: 2 },
      {
        label: 'Treballat',
        backgroundColor: a.map(x => x.worked < 0.01 ? 'rgba(148,163,184,0.2)' : (x.worked > x.scheduled + 0.01 ? '#ef4444' : '#10b981')),
        data: a.map(x => Number(x.worked.toFixed(2))),
        borderRadius: 2
      }
    ]
  }
})

const dailyChartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 8, font: { size: 9 } } },
    tooltip: { callbacks: { title: (items) => `Dia ${items[0].label}`, label: (ctx) => `${ctx.dataset.label}: ${formatHM(ctx.raw)}` } }
  },
  scales: {
    y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { font: { size: 9 } } },
    x: { grid: { display: false }, ticks: { font: { size: 8 }, autoSkip: true, maxTicksLimit: 16 } }
  }
}

async function fetchWorkerAnalysisData() {
  try {
    const bulk = await db.getUsersBulk().catch(() => ({ work_schedules: [] }))
    workSchedules.value = bulk.work_schedules || []
    carregaHoraris().then(h => { horarisAnteriors.value = h })
    authCodes.value = await db.getAuthCodes().catch(() => [])
    const holidays = await db.getHolidays().catch(() => [])
    holidaySet.value = new Set((holidays || []).map(h => String(h.date).substring(0, 10)))
    if (!selectedWorkerId.value && analysisWorkers.value.length) {
      selectedWorkerId.value = analysisWorkers.value[0].id
    }
  } catch (e) {
    console.error('[WorkerAnalysis]', e)
  }
}

onMounted(async () => {
  await fetchStats()
  await fetchPendingCount()
  if (authStore.isAdmin) {
    await fetchWorkerAnalysisData()
    await fetchAnalyticsData()
    fetchPilotRadi()
    fetchUbicacioResum()
  }
})

// Entrades del menú que depenen de la persona, no del rol (com al menú lateral).
const esRepresentant = ref(false)
const teApps = ref(false)
onMounted(() => {
  if (activeTab.value !== 'menu') return
  api.get('/v1/comite/me').then(r => { esRepresentant.value = !!r?.membre }).catch(() => {})
  api.get('/v1/portal/apps').then(r => { teApps.value = (r?.apps || []).length > 0 }).catch(() => {})
})

// Menú de gestió del mòbil. Les condicions de rol són les del menú lateral (Sidebar.vue):
// en mòbil i tauleta no hi ha menú lateral, així que aquí hi ha de ser TOT.
const seccionsMenu = computed(() => {
  const a = authStore
  const e = (nom, ajuda, to, icona, pot = true) => (pot ? [{ nom, ajuda, to, icona }] : [])
  const seccions = [
    { titol: 'Avui', entrades: [
      ...e("Safata d'avisos", 'El que espera una decisió teva', '/safata', '📥', a.isStaff),
      ...e('Canvis de zona o horari', 'Propostes de la domiciliària per acceptar o rebutjar', '/canvis', '🔁', a.isAdmin || a.isHr),
      ...e('Incidències', 'Els problemes que explica la plantilla', '/incidencies', '🛎️', a.isAdmin || a.isHr),
      ...e('Publicar novetats', "L'avís «BUM!» per a la plantilla", '/novetats', '💥', a.isAdmin || a.isHr),
      ...e('Control de fitxatges', 'Percentatges i persones amb incidències', '/control-fitxatges', '📊', a.isAdmin || a.isHr),
      ...e('Missatges', 'El xat: escriure a una persona o a un grup', '/worker/chat', '💬', a.isAdmin),
    ] },
    { titol: 'Temps de treball', entrades: [
      ...e('Fitxatges', 'Entrades i sortides; revisa les que no quadren', '/work-logs', '⏱'),
      ...e('Sense ubicació', 'Qui fitxa sense GPS i quantes vegades', '/sense-ubicacio', '📍', a.isAdmin || a.isHr),
      ...e('Origen dels fitxatges', 'Des d\'on i amb quin dispositiu fitxa cada persona', '/origen-fitxatges', '🧭', a.isAdmin || a.isHr),
      ...e("Control d'hores", 'Hores complementàries i extres de cada persona', '/hours-control', '🕐', a.isStaff),
      ...e('Absències i permisos', 'Vacances, permisos i baixes per aprovar', '/absences', '📅'),
      ...e('Excedències', 'Temporades sense treballar', '/excedencies', '⏳'),
      ...e('Hores de més', 'Autoritzar les hores de més i les peticions', '/auth-codes', '⏱'),
      ...e('Disponibilitat', 'Qui pot treballar cada dia', '/disponibilitat', '📆', a.canManageStaff),
      ...e('Previst i real', 'Hores previstes, fetes i computables', '/conteig-jornada', '🧮', a.canManageStaff),
      ...e('Quadrant', "L'horari de cada persona dia a dia", '/quadrant', '🗓️', a.canManageStaff),
    ] },
    { titol: 'Persones', entrades: [
      ...e('Treballadors', 'La fitxa de cada persona', '/employees', '👥', a.canManageStaff),
      ...e('Nòmines', 'Puja i reparteix les nòmines', '/payrolls-admin', '💶', a.isAdmin),
      ...e('Documents', 'Envia documents i mira qui els ha signat', '/documents', '📄', a.isAdmin),
      ...e('Biblioteca', 'Protocols i guies per a tothom', '/biblioteca', '📚', a.isStaff),
    ] },
    { titol: 'Representació dels treballadors', entrades: [
      ...e("Comitè d'empresa", 'Representants i crèdit horari', '/comite', '🤝', a.canManageStaff),
      ...e('Les meves hores de comitè', 'Les hores que fas com a representant', '/worker/comite', '🕐', esRepresentant.value),
      ...e('Representació legal', 'Informes per a la representació', '/rlt', '🏛️', a.canManageStaff),
    ] },
    { titol: 'Expedients i compliment', entrades: [
      ...e('Evidències', "Proves d'un expedient", '/expedient', '🗂️', a.canManageStaff),
      ...e('Procediments', 'Expedients disciplinaris', '/disciplinary', '⚖️', a.canManageStaff),
      ...e('Conciliació', 'Identitats i dades de domiciliària', '/conciliacio', '🔗', a.canManageStaff),
      ...e('Rendiment', 'Indicadors de la feina', '/rendiment', '📈', a.canManageStaff),
      ...e('Compliment', 'Polítiques i acusaments de lectura', '/compliance', '✅', a.canManageStaff),
      ...e('Comunicació certificada', 'Enviaments amb prova de recepció', '/comunicacio-certificada', '✉️', a.canManageStaff),
    ] },
    { titol: 'Informes i control', entrades: [
      ...e('Informes', 'Llistats per persona i període', '/reports', '📊'),
      ...e('Auditoria', 'Qui ha fet què i quan', '/audit', '🧾', a.isAdmin),
      ...e('Integritat', 'Segells diaris del registre', '/integrity', '🔏', a.canManageStaff && !a.isHr),
      ...e('Supervisió del xat', "Avisos del xat de l'empresa", '/chat-admin', '💬', a.isAdmin),
      ...e('Propostes de millora', 'Idees per millorar', '/millores', '💡', a.canManageStaff),
    ] },
    { titol: 'Configuració', entrades: [
      ...e('Tipus de permisos', 'Quins permisos hi ha i quants dies donen', '/permisos-config', '⚙️', a.canManageStaff),
      ...e("Plantilles d'horari", 'Ordenar i netejar les plantilles', '/plantilles-horari', '🧹', a.canManageStaff),
      ...e('Pausa obligatòria', "Quan i quanta estona s'ha de parar", '/break-settings', '☕', a.canManageStaff),
      ...e('Segon factor', 'Qui ha de confirmar amb un codi', '/seguretat/segon-factor', '🔐', a.isAdmin),
      ...e('Accessos a apps', 'Qui pot entrar a cada aplicació', '/portal/accessos', '🧩', a.canManageStaff),
      ...e('Correu electrònic', "Des de quin correu envia avisos l'app", '/mail-settings', '✉️', a.isAdmin),
    ] },
    { titol: 'El meu compte', entrades: [
      ...e('Les meves apps', "Les altres aplicacions de l'empresa", '/portal', '📱', teApps.value),
      ...e('Configuració', 'La teva contrasenya i preferències', '/settings', '👤'),
      ...e('Privadesa', 'Com es tracten les dades', '/privacy', '🔒'),
      ...e('Ajuda', 'Per a què serveix cada apartat', '/ajuda', '❓'),
      { nom: 'Tancar sessió', ajuda: "Surt de l'app en aquest aparell", icona: '🚪', accio: handleLogout, perill: true },
    ] },
  ]
  return seccions.filter(sec => sec.entrades.length)
})

async function handleLogout() {
  await authStore.logout()
  router.push('/login')
}

async function approveLog(id) {
  const log = workLogStore.logs.find(l => l.id === id)
  // Amb temps de més, la tria (comptar-lo o no) es fa a la pantalla de fitxatges.
  if (authStore.canManageStaff && Number(log?.extra_hours_unauthorized || 0) > 0) {
    if (!await confirma('Aquest fitxatge té temps de més. Aprovar-ho tot, inclòs el temps de més?\nPer aprovar-lo sense, feu-ho des de «Fitxatges».', { boto: 'Aprovar tot' })) return
    try { await api.post('/v1/work-logs/aprova-seleccionats', { ids: [id], extra: 'accepta' }); await workLogStore.loadLogs() } catch (e) { alert(e?.message || "No s'ha pogut aprovar.") }
  } else {
    await workLogStore.approveLog(id)
  }
  await fetchStats(); await fetchPendingCount(); await fetchAnalyticsData()
}
function rejectLogModal(id) { rejectLogId.value = id; rejectReason.value = ''; showRejectModal.value = true }
async function confirmReject() { if (rejectLogId.value && rejectReason.value) { await workLogStore.rejectLog(rejectLogId.value, rejectReason.value); showRejectModal.value = false; await fetchStats(); await fetchPendingCount(); await fetchAnalyticsData() } }

function getUserName(id) { 
  return users.value.find(u => u.id === id)?.name || 'Desconegut' 
}
function formatDate(d) { return new Date(d).toLocaleDateString('ca-ES', { day: '2-digit', month: 'short' }) }
function formatTime(d) { return new Date(d).toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' }) }
function statusBadge(s) { return { pending: 'badge-pending', approved: 'badge-success', rejected: 'badge-danger' }[s] || 'badge-primary' }
</script>

<style scoped>
.gm-seccio { margin-top: 14px; }
.gm-titol { margin: 0 0 8px; font-size: .78rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--color-text-secondary); }
.gm-graella { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px; }
.gm-entrada { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 12px; border: 1px solid var(--color-border); background: var(--color-bg-card); color: var(--color-text); text-align: left; cursor: pointer; font: inherit; }
.gm-entrada.perill { color: var(--color-danger); }
.gm-icona { flex: none; font-size: 1.6rem; width: 40px; text-align: center; }
.gm-text { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.gm-text small { font-size: .8rem; color: var(--color-text-secondary); }
/* ── Activitat recent ── */
.act-fila { cursor: pointer; }
.act-fila:hover td { background: rgba(9, 78, 140, .04); }
.act-nom { font-weight: 600; }
.act-encurs { display: inline-flex; align-items: center; gap: 4px; font-size: .78rem; font-weight: 700; color: #0A7C5E; background: #E8F8F2; border-radius: 999px; padding: 2px 10px; white-space: nowrap; }
.mobile-log-card { cursor: pointer; }
.worker-analysis-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
}
@media (max-width: 900px) {
  .worker-analysis-grid { grid-template-columns: 1fr; }
}

/* ── Inici: anàlisi al detall plegable ── */
.dash-mapa { margin-bottom: 20px; }
.dashboard-grid.dash-sol { grid-template-columns: minmax(0, 1fr); }
.act-scroll { max-height: 440px; overflow-y: auto; }
.act-scroll thead th { position: sticky; top: 0; background: var(--color-bg-card, #fff); z-index: 1; }
.dash-seccio { font-size: 0.78rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--color-text-secondary); margin: 32px 0 -4px; }
.dash-toggle { cursor: pointer; user-select: none; align-items: center; margin-bottom: 0; }
.dash-toggle:hover .card-title { color: var(--color-accent); }
.dash-toggle:focus-visible { outline: 2px solid var(--color-accent); outline-offset: 4px; border-radius: 8px; }
.dash-fletxa { font-size: 1.4rem; line-height: 1; color: var(--color-text-secondary); transition: transform .2s; flex: none; }
.dash-fletxa.obert { transform: rotate(90deg); }
.dash-cos { margin-top: 14px; }
.stat-clicable { cursor: pointer; transition: transform .15s, box-shadow .15s; }
.stat-clicable:hover { transform: translateY(-2px); }
.dash-veure-tot { display: block; text-align: center; padding: 12px 0 2px; font-size: 0.85rem; font-weight: 600; color: var(--color-accent); text-decoration: none; }
.dash-veure-tot:hover { text-decoration: underline; }
</style>
