<template>
  <div class="card" id="worker-map-card">
    <div class="card-header" style="margin-bottom:0;">
      <h3 class="card-title">🗺️ Mapa de treballadors per zona</h3>
      <div class="text-small text-muted">Zones assignades actuals · hores teòriques anuals per CP</div>
    </div>
    <div class="zm-layout">
      <div id="workers-leaflet-map" class="zm-mapa"></div>
      <div class="zm-panell">
        <input v-model="cercaZona" type="search" class="form-input zm-cerca" placeholder="🔍 Cerca una persona o un CP…" />
        <div class="zm-resum">{{ carregant ? 'Carregant zones…' : `${zonesVisibles.length} zones · ${personesAmbZona} persones` }}</div>
        <div v-if="!carregant && !zonesVisibles.length" class="zm-buit">{{ cercaZona ? `Cap zona coincideix amb «${cercaZona}»` : 'Encara no hi ha cap zona assignada.' }}</div>
        <div class="zm-llista">
          <div v-for="zone in zonesVisibles" :key="zone.cp" class="zm-zona" :class="{ oberta: zonaOberta(zone.cp) }">
            <button type="button" class="zm-fila" @click="clicaZona(zone.cp)">
              <span class="zm-punt" :style="{ background: zone.color }"></span>
              <span class="zm-nom"><strong>{{ zone.cp }}</strong><span v-if="zone.zone && zone.zone !== zone.cp" class="zm-sub">{{ zone.zone }}</span></span>
              <span class="zm-n" :title="zone.workers.length + ' persones'">👥 {{ zone.workers.length }}</span>
              <span class="zm-fletxa">{{ zonaOberta(zone.cp) ? '▾' : '▸' }}</span>
            </button>
            <div v-if="zonaOberta(zone.cp)" class="zm-persones">
              <span v-for="w in zone.workers" :key="w.id" class="zm-persona" :class="{ coincideix: coincidePersona(w) }">{{ nomBonic(w.name) }}</span>
              <div class="zm-hores">🕐 {{ zone.annualHours.toLocaleString('ca-ES') }} h/any teòriques</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
// Mapa de treballadors per zona (codi postal): es comparteix entre l'Inici de l'administrador i el tauler de RRHH.
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch } from 'vue'
import { TILE_URL, TILE_ATTRIBUTION, TILE_MAX_ZOOM } from '../config/geo'
import { db } from '../services/db'
import { BARCELONA_POSTAL_CODES, VALLES_MUNICIPALITIES } from '../services/geolocation'
import { getPolygon } from '../services/geoPolygonService'

const carregant = ref(true)

// ── CP Zone Summary for map pills and markers ──────────────────────────
const ZONE_COLORS = ['#3b82f6','#f97316','#10b981','#8b5cf6','#ef4444','#f59e0b','#06b6d4','#ec4899','#84cc16','#6366f1']
const cpZoneSummary = ref([])

async function fetchCpZoneSummary() {
  const bulk = await db.getUsersBulk().catch(() => ({ users: [], work_schedules: [], zone_assignments: [] }))
  const scheduleMap = Object.fromEntries(bulk.work_schedules.map(s => [s.id, s]))
  const workers = bulk.users.filter(u => u.role === 'worker' && u.active)
  const zoneMap = {}
  
  workers.forEach(w => {
    const activeZone = bulk.zone_assignments.find(z => z.users.some(u => u.id === w.id))
    const sched = scheduleMap[w.work_schedule_id] || null
    
    const codes = activeZone?.postal_codes || (w.postal_code_assigned && w.work_type !== 'DOMICILIARIA_VALLES' ? [w.postal_code_assigned] : [])
    const munis = activeZone?.municipalities || []
    
    // Combine to plot
    const zonesToPlot = [...codes]
    if (w.work_type === 'DOMICILIARIA_VALLES') {
      zonesToPlot.push(...munis)
    }

    const weeklyHours = sched ? parseFloat(sched.total_hours_weekly) : 40
    const annualHours = Math.round(weeklyHours * 46.5)
    
    zonesToPlot.forEach(cp => {
      if (!zoneMap[cp]) {
        const isMuni = !!VALLES_MUNICIPALITIES[cp]
        const zoneName = isMuni ? VALLES_MUNICIPALITIES[cp].name : (BARCELONA_POSTAL_CODES[cp]?.zone || cp)
        zoneMap[cp] = { 
          cp, 
          workers: [], 
          annualHours: 0, 
          zone: zoneName, 
          color: ZONE_COLORS[Object.keys(zoneMap).length % ZONE_COLORS.length] 
        }
      }
      if (!zoneMap[cp].workers.find(existing => existing.id === w.id)) {
        zoneMap[cp].workers.push(w)
      }
      zoneMap[cp].annualHours += annualHours
    })
  })
  cpZoneSummary.value = Object.values(zoneMap)
}

// ── Panell de zones del mapa ────────────────────────────────────────────────
const cercaZona = ref('')
const zonaSeleccionada = ref(null)
const normTxt = (t) => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
function coincidePersona(w) {
  const q = normTxt(cercaZona.value.trim())
  return q.length >= 2 && normTxt(w.name).includes(q)
}
const zonesVisibles = computed(() => {
  const q = normTxt(cercaZona.value.trim())
  const totes = [...cpZoneSummary.value].sort((a, b) => b.workers.length - a.workers.length || a.cp.localeCompare(b.cp))
  if (!q) return totes
  return totes.filter(z => normTxt(z.cp).includes(q) || normTxt(z.zone).includes(q) || z.workers.some(w => normTxt(w.name).includes(q)))
})
const personesAmbZona = computed(() => new Set(zonesVisibles.value.flatMap(z => z.workers.map(w => w.id))).size)
// Amb una cerca, les zones trobades surten obertes (és el que es vol veure: on va cadascú).
function zonaOberta(cp) { return zonaSeleccionada.value === cp || (cercaZona.value.trim().length >= 2 && zonesVisibles.value.length <= 6) }
function clicaZona(cp) {
  zonaSeleccionada.value = zonaSeleccionada.value === cp ? null : cp
  enfocaZona(zonaSeleccionada.value)
}
function nomBonic(nom) {
  return String(nom || '').toLowerCase().replace(/(^|[\s'-])(\p{L})/gu, (m, sep, l) => sep + l.toUpperCase())
}
// cp → { capa, color } per poder ressaltar i centrar la zona des del panell
let mapaLeaflet = null
const capesZona = {}
function enfocaZona(cp) {
  const map = mapaLeaflet
  Object.entries(capesZona).forEach(([k, c]) => c.capa?.setStyle?.({ weight: k === cp ? 4 : 2.5, fillOpacity: k === cp ? 0.35 : (cp ? 0.06 : 0.15) }))
  const c = cp && capesZona[cp]
  if (map && c?.capa?.getBounds) {
    map.fitBounds(c.capa.getBounds(), { padding: [30, 30], maxZoom: 15 })
  }
}
watch(cercaZona, () => {
  // Una sola zona trobada: es ressalta al mapa sense haver de clicar.
  const v = zonesVisibles.value
  enfocaZona(cercaZona.value.trim() && v.length === 1 ? v[0].cp : null)
})

// ── Leaflet Map initialization ─────────────────────────────────────────────
// Centroidal coordinates used only for placing the label marker
const CP_COORDS = {
  '08001': [41.3800, 2.1710], '08002': [41.3850, 2.1766], '08003': [41.3861, 2.1860],
  '08004': [41.3740, 2.1600], '08005': [41.3960, 2.2020], '08006': [41.4020, 2.1540],
  '08007': [41.3920, 2.1540], '08008': [41.3880, 2.1580], '08009': [41.3945, 2.1620],
  '08010': [41.3965, 2.1710], '08011': [41.3810, 2.1490], '08012': [41.4030, 2.1610],
  '08013': [41.3990, 2.1800], '08014': [41.3680, 2.1390], '08015': [41.3740, 2.1540],
  '08016': [41.4275, 2.1900], '08017': [41.4150, 2.1390], '08018': [41.3960, 2.1980],
  '08019': [41.4070, 2.2100], '08020': [41.4150, 2.2120], '08021': [41.3940, 2.1340],
  '08022': [41.4220, 2.1490], '08023': [41.4320, 2.1700], '08024': [41.4110, 2.1720],
  '08025': [41.4050, 2.1740], '08026': [41.4110, 2.1840], '08027': [41.4200, 2.1990],
  '08028': [41.3480, 2.1200], '08029': [41.3870, 2.1490], '08030': [41.4220, 2.2070],
  '08031': [41.4360, 2.1850], '08032': [41.4330, 2.1980], '08033': [41.4300, 2.2100],
  '08034': [41.3870, 2.1180], '08035': [41.4130, 2.1290], '08036': [41.3890, 2.1390],
  '08037': [41.3980, 2.1680], '08038': [41.3580, 2.1730], '08039': [41.3820, 2.1880],
  '08040': [41.3520, 2.1570], '08041': [41.4440, 2.2020], '08042': [41.4620, 2.2360]
}

function loadLeaflet() {
  return new Promise((resolve) => {
    if (window.L) return resolve()
    const link = document.createElement('link')
    link.rel = 'stylesheet'; link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css'
    document.head.appendChild(link)
    const script = document.createElement('script')
    script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js'
    script.onload = resolve; document.head.appendChild(script)
  })
}

// Shared: build a Leaflet map with CP zone polygons + markers
// zones = array of { cp, color, workers (may be empty for worker map), annualHours, zone }
async function buildLeafletZoneMap(containerId, zones, mapOptions = {}) {
  await loadLeaflet()
  await nextTick()
  const container = document.getElementById(containerId)
  if (!container) return null
  // Destroy existing map instance if any
  if (container._leaflet_id) {
    try {
      // Find and remove the existing Leaflet instance attached to this container
      if (mapaLeaflet) { mapaLeaflet.remove(); mapaLeaflet = null }
    } catch {}
    container._leaflet_id = null
    container.innerHTML = ''
  }
  const L = window.L
  const map = L.map(container, { zoomControl: true, ...mapOptions }).setView([41.3880, 2.1690], 13)
  mapaLeaflet = map
  // Els polígons es demanen un a un i poden trigar (Overpass va lent): si mentrestant s'ha sortit de la
  // pantalla o s'ha refet el mapa, es para aquí en comptes d'afegir capes a un mapa ja destruït.
  const viu = () => mapaLeaflet === map && container.isConnected
  L.tileLayer(TILE_URL, {
    attribution: TILE_ATTRIBUTION,
    maxZoom: TILE_MAX_ZOOM
  }).addTo(map)

  const bounds = []

  for (const zone of zones) {
    const workerNames = zone.workers?.map(w => `<strong>${w.name}</strong>`).join('<br>') || ''
    const workerCount = zone.workers?.length || 0
    const popupContent = `
      <div style="min-width:160px;">
        <div style="font-size:1rem;font-weight:700;color:${zone.color};margin-bottom:6px;">📍 ${zone.cp}</div>
        <div style="font-size:0.82rem;color:#555;margin-bottom:4px;">${zone.zone}</div>
        ${workerNames ? `<div style="font-size:0.85rem;margin-bottom:6px;">${workerNames}</div>` : ''}
        <div style="font-size:0.78rem;color:#888;border-top:1px solid #eee;padding-top:4px;margin-top:4px;">
          ${workerCount ? `👥 ${workerCount} treballador${workerCount > 1 ? 's' : ''}<br>` : ''}
          ${zone.annualHours ? `🕐 ${zone.annualHours}h/any (teòriques)` : '🗺️ Zona assignada'}
        </div>
      </div>`

    // Fetch FULL boundary polygon via geoPolygonService (Overpass + localStorage cache)
    const geometry = await getPolygon(zone.cp)
    if (!viu()) return null
    if (geometry) {
      const layer = L.geoJSON(geometry, {
        style: {
          color: zone.color, weight: 2.5, opacity: 0.95,
          fillColor: zone.color, fillOpacity: 0.15
        }
      }).addTo(map).bindPopup(popupContent, { maxWidth: 260 })
      layer.on('click', () => { zonaSeleccionada.value = zone.cp })
      capesZona[zone.cp] = { capa: layer }
      bounds.push(layer.getBounds())
    } else {
      // Fallback: draw a visible circle if polygon data unavailable
      console.warn(`[AdminMap] No polygon for ${zone.cp}, using circle fallback`)
      const muniCoords = VALLES_MUNICIPALITIES[zone.cp] ? [VALLES_MUNICIPALITIES[zone.cp].lat, VALLES_MUNICIPALITIES[zone.cp].lng] : null
      const coords = CP_COORDS[zone.cp] || muniCoords
      if (coords) {
        const radius = VALLES_MUNICIPALITIES[zone.cp]?.radius || 800
        const circle = L.circle(coords, {
          radius: radius, color: zone.color, weight: 2, opacity: 0.8,
          fillColor: zone.color, fillOpacity: 0.12, dashArray: '6,4'
        }).addTo(map).bindPopup(popupContent, { maxWidth: 260 })
        circle.on('click', () => { zonaSeleccionada.value = zone.cp })
        capesZona[zone.cp] = { capa: circle }
        bounds.push(circle.getBounds())
      }
    }

    // Label marker at centroid (visual only, NOT the zone boundary)
    const muniCoords = VALLES_MUNICIPALITIES[zone.cp] ? [VALLES_MUNICIPALITIES[zone.cp].lat, VALLES_MUNICIPALITIES[zone.cp].lng] : null
    const coords = CP_COORDS[zone.cp] || muniCoords || [41.3880, 2.1690]
    const initials = !zone.workers?.length
      ? zone.cp.slice(-2)
      : zone.workers.length > 1
        ? `+${zone.workers.length}`
        : zone.workers[0]?.name.split(' ').map(n => n[0]).join('').substring(0, 2)

    L.marker(coords, {
      icon: L.divIcon({
        html: `<div style="background:${zone.color};color:#fff;border-radius:50%;width:30px;height:30px;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:0.7rem;border:2px solid white;box-shadow:0 2px 8px rgba(0,0,0,0.35);">${initials}</div>`,
        iconSize: [30, 30], iconAnchor: [15, 15], className: ''
      })
    }).addTo(map).bindPopup(popupContent, { maxWidth: 260 })
  }

  // Fit map to all zone bounds
  if (bounds.length > 0) {
    const combined = bounds.reduce((acc, b) => acc.extend(b), bounds[0])
    map.fitBounds(combined, { padding: [20, 20] })
  }

  return map
}


onMounted(async () => {
  try { await fetchCpZoneSummary() } catch (e) { console.error(e) }
  carregant.value = false
  await nextTick()
  await buildLeafletZoneMap('workers-leaflet-map', cpZoneSummary.value)
})
onBeforeUnmount(() => {
  try { mapaLeaflet?.remove() } catch {}
  mapaLeaflet = null
})
</script>

<style scoped>
/* ── Mapa de treballadors per zona: mapa + panell de zones desplegables ── */
.zm-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 14px; margin-top: 14px; }
.zm-mapa { height: 460px; border-radius: 12px; overflow: hidden; border: 1px solid var(--color-border-light); }
.zm-panell { display: flex; flex-direction: column; height: 460px; min-width: 0; }
.zm-cerca { margin-bottom: 6px; }
.zm-resum { font-size: .74rem; color: var(--color-text-muted, #7a8aa0); margin: 0 2px 8px; }
.zm-buit { font-size: .82rem; color: var(--color-text-muted, #7a8aa0); padding: 12px 4px; }
.zm-llista { overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 6px; padding-right: 2px; }
.zm-zona { border: 1px solid var(--color-border-light, #e5eaf0); border-radius: 10px; background: var(--color-bg, #f8fafc); }
.zm-zona.oberta { background: var(--color-surface, #fff); box-shadow: 0 2px 10px rgba(10, 42, 74, .07); }
.zm-fila { width: 100%; display: flex; align-items: center; gap: 8px; padding: 8px 10px; background: none; border: none; cursor: pointer; text-align: left; color: var(--color-text); min-height: 40px; }
.zm-punt { width: 11px; height: 11px; border-radius: 50%; flex-shrink: 0; }
.zm-nom { flex: 1; min-width: 0; display: flex; flex-direction: column; line-height: 1.2; font-size: .85rem; }
.zm-sub { font-size: .72rem; color: var(--color-text-muted, #7a8aa0); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.zm-n { font-size: .76rem; font-weight: 700; color: var(--color-text-secondary, #475569); white-space: nowrap; }
.zm-fletxa { font-size: .8rem; color: var(--color-text-muted, #94a3b8); width: 10px; }
.zm-persones { display: flex; flex-wrap: wrap; gap: 5px; padding: 0 10px 10px 29px; }
.zm-persona { font-size: .74rem; background: var(--color-bg, #f1f5f9); border: 1px solid var(--color-border-light, #e5eaf0); border-radius: 999px; padding: 2px 9px; }
.zm-persona.coincideix { background: #FFF3C4; border-color: #D9A400; font-weight: 700; }
.zm-hores { width: 100%; font-size: .72rem; color: var(--color-text-muted, #7a8aa0); margin-top: 3px; }
@media (max-width: 900px) {
  .zm-layout { grid-template-columns: 1fr; }
  .zm-mapa { height: 340px; }
  .zm-panell { height: auto; max-height: 420px; }
}
</style>
