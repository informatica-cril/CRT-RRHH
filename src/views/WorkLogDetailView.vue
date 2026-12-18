<template>
  <div class="work-log-detail">
    <div class="header">
      <button @click="$router.back()" class="back-btn">← Tornar</button>
      <h2>Detall del fitxatge</h2>
    </div>

    <div v-if="loading" class="loading">Carregant...</div>
    <div v-else-if="!workLog" class="error">No s'ha trobat aquest fitxatge</div>
    <div v-else class="content detall-grid">
      <!-- Capçalera tipus expedient: persona, jornada en línia de temps i xifres clau -->
      <header class="hero">
        <div class="hero-cap">
          <div>
            <p class="hero-sup">Fitxatge · {{ formatDate(workLog.date) }}</p>
            <h2 class="hero-nom">{{ workLog.user?.name }}</h2>
          </div>
          <span class="hero-estat" :class="'status-' + workLog.status">{{ etiqueta('fitxatge', workLog.status) }}</span>
        </div>

        <ol class="hero-linia">
          <li class="hl-punt hl-in"><span class="hl-hora">{{ workLog.start_time ? horaDe(workLog.start_time).slice(0, 5) : '—' }}</span><span class="hl-et">Entrada</span></li>
          <li v-if="workLog.break_required" class="hl-punt" :class="pausaNoFeta ? 'hl-mal' : 'hl-pausa'">
            <span class="hl-hora">{{ workLog.break_start_time ? horaDe(workLog.break_start_time).slice(0, 5) : '—' }}<template v-if="workLog.break_end_time"> – {{ horaDe(workLog.break_end_time).slice(0, 5) }}</template></span>
            <span class="hl-et">{{ pausaNoFeta ? 'Pausa no feta' : 'Pausa' }}</span>
          </li>
          <li class="hl-punt hl-out"><span class="hl-hora">{{ workLog.end_time ? horaDe(workLog.end_time).slice(0, 5) : 'en curs' }}</span><span class="hl-et">Sortida</span></li>
        </ol>

        <div class="hero-xifres">
          <div class="hx"><span class="hx-n">{{ effectiveHoursLabel }}</span><span class="hx-et">Compta</span></div>
          <div class="hx"><span class="hx-n">{{ formatHM(workLog.total_hours_worked) }}</span><span class="hx-et">Entrada → sortida</span></div>
          <div class="hx" v-if="Number(workLog.complementary_minutes) > 0"><span class="hx-n">{{ formatHM(Number(workLog.complementary_minutes) / 60) }}</span><span class="hx-et">Per sobre de 8 h</span></div>
          <div class="hx" v-if="workLog.saldo_minuts"><span class="hx-n">{{ fmtMin(workLog.saldo_minuts.saldo_despres) }}</span><span class="hx-et">Saldo de minuts</span></div>
        </div>

        <div class="hero-avisos">
          <span v-if="pendingCount > 0" class="rb-xip rb-avis">⏳ {{ pendingCount }} {{ pendingCount === 1 ? 'part' : 'parts' }} per revisar</span>
          <span v-if="minutsDenegats > 0" class="rb-xip rb-no">✖ {{ formatHM(minutsDenegats / 60) }} denegats</span>
          <template v-if="senseUbic && senseUbic.sense_ubicacio">
            <span class="rb-xip rb-avis">📍 Sense ubicació</span>
            <span v-for="m in senseUbic.marques.filter(x => x.causa)" :key="m.marca" class="rb-xip" :class="m.causa === 'denegat' ? 'rb-no' : 'rb-avis'">
              {{ m.marca === 'final' ? 'Sortida' : 'Entrada' }}: {{ m.causa === 'denegat' ? '🚫 permís denegat' : '📡 apagada/sense senyal' }}
            </span>
          </template>
        </div>
      </header>

      <div class="col-principal">
      <!-- Info general del fichaje -->
      <div class="card info-card acc-info">
        <h3 class="card-titol">Resum</h3>
        <div class="info-grid">
          <div><strong>Persona:</strong> {{ workLog.user?.name }}</div>
          <div><strong>Dia:</strong> {{ formatDate(workLog.date) }}</div>
          <div><strong>Entrada:</strong> {{ formatDateTime(workLog.start_time) }}</div>
          <div><strong>Sortida:</strong> {{ workLog.end_time ? formatDateTime(workLog.end_time) : 'Encara treballant' }}</div>
          <div><strong>Temps total entre entrada i sortida:</strong> {{ formatHM(workLog.total_hours_worked) }}</div>
          <div><strong>Per sobre de 8 h:</strong> {{ formatHM((Number(workLog.complementary_minutes) || 0) / 60) }}</div>
          <div><strong>Estat:</strong> {{ etiqueta('fitxatge', workLog.status) }}</div>
          <div v-if="workLog.saldo_minuts"><strong>Saldo de minuts d'aquest dia:</strong>
            entrada {{ fmtMin(workLog.saldo_minuts.entrada_delta) }} · sortida {{ fmtMin(workLog.saldo_minuts.sortida_delta) }}
            · saldo {{ fmtMin(workLog.saldo_minuts.saldo_despres) }}<span v-if="workLog.saldo_minuts.excedent"> ({{ Math.abs(workLog.saldo_minuts.excedent) }} min fora del tope)</span>
          </div>
          
        </div>
        <div class="effective-banner">
          <span class="effective-label">Temps que compta (només les parts aprovades):</span>
          <span class="effective-value">{{ effectiveHoursLabel }}</span>
          <span v-if="workLog.segmented && pendingCount > 0" class="effective-note">
            · {{ pendingCount }} {{ pendingCount === 1 ? 'part està' : 'parts estan' }} per revisar i encara no {{ pendingCount === 1 ? 'compta' : 'compten' }}
          </span>
        </div>

        <div v-if="minutsDenegats > 0" class="jt-caixa jt-denegat">
          <strong>✖ {{ formatHM(minutsDenegats / 60) }} denegats: no compten.</strong>
          <span v-if="workLog.motiu_denegacio"> Motiu: «{{ workLog.motiu_denegacio }}»</span>
        </div>
        <div v-if="workLog.justificacio_extra" class="jt-caixa">
          <strong>💬 Justificació de {{ formatHM(workLog.justificacio_extra.minuts / 60) }} fora d'horari</strong>
          <template v-if="!workLog.justificacio_extra.automatica">
            <div>{{ MOTIUS_TEMPS_EXTRA[workLog.justificacio_extra.motiu] }}: «{{ workLog.justificacio_extra.explicacio }}»</div>
            <div v-if="workLog.justificacio_extra.horari_no_coincideix">⚠ Diu que havia d'acabar a les {{ workLog.justificacio_extra.hora_fi_declarada }}; l'horari de l'aplicació acabava a les {{ workLog.justificacio_extra.hora_fi_prevista }}.</div>
            <div v-if="workLog.justificacio_extra.hora_fi_real">⚠ Diu que va deixar de treballar a les {{ workLog.justificacio_extra.hora_fi_real }}. L'hora fitxada no s'ha canviat.</div>
          </template>
          <div v-else class="text-muted">Excés de jornada (missatge automàtic: la persona no ho ha explicat).</div>
        </div>

        <!-- Hores de més sense autoritzar (p. ex. ha cobert un torn): RRHH i admin les accepten aquí. -->
        <div v-if="workLog.end_time && (Number(workLog.extra_hours_unauthorized || 0) > 0 || Number(workLog.extra_hours_authorized || 0) > 0)" class="hores-mes">
          <div>
            <strong>Hores de més:</strong>
            <span v-if="Number(workLog.extra_hours_authorized || 0) > 0" class="hm-ok">{{ formatHM(workLog.extra_hours_authorized) }} acceptades</span>
            <span v-if="Number(workLog.extra_hours_unauthorized || 0) > 0" class="hm-pend">{{ formatHM(workLog.extra_hours_unauthorized) }} sense autoritzar</span>
          </div>
          <button v-if="potReobrir && Number(workLog.extra_hours_unauthorized || 0) > 0" class="btn btn-success btn-sm" :disabled="acceptant" @click="acceptaHoresDeMes">
            ✔ Acceptar {{ formatHM(workLog.extra_hours_unauthorized) }} de més
          </button>
        </div>

        <!-- «Corregir hora»: RRHH i admin (p. ex. una sortida oblidada fitxada l'endemà) -->
        <div v-if="potReobrir" class="correccio">
          <button v-if="!correccio.obert" class="btn btn-outline btn-sm" @click="obreCorreccio">🕒 Corregir hora</button>
          <div v-else class="correccio-form">
            <div class="correccio-camps">
              <label>Entrada <input type="datetime-local" v-model="correccio.inici" class="form-input" /></label>
              <label>Sortida <input type="datetime-local" v-model="correccio.fi" class="form-input" /></label>
            </div>
            <FrasesRapides clau="correccio_hora" v-model="correccio.motiu" />
            <textarea v-model="correccio.motiu" rows="2" class="form-input"
              placeholder="Motiu de la correcció (mínim 10 caràcters). Quedarà registrat a la traçabilitat."></textarea>
            <div v-if="correccio.error" class="correccio-error">{{ correccio.error }}</div>
            <div class="text-small text-muted">Es tornen a calcular les hores i el fitxatge torna a «Pendent» perquè es revisi.</div>
            <div class="correccio-botons">
              <button class="btn btn-primary btn-sm" :disabled="correccio.desant || correccio.motiu.trim().length < 10" @click="desaCorreccio">
                {{ correccio.desant ? 'Desant…' : 'Desar correcció' }}
              </button>
              <button class="btn btn-outline btn-sm" :disabled="correccio.desant" @click="correccio.obert = false">Cancel·lar</button>
            </div>
          </div>
        </div>

        <!-- «Corregir zona»: era en un centre que no tenia assignat, o el GPS va fallar -->
        <div v-if="potReobrir && marquesFora.length" class="correccio">
          <button v-if="!zona.obert" class="btn btn-outline btn-sm" @click="obreZona">📍 Corregir zona</button>
          <div v-else class="correccio-form">
            <div class="text-small"><strong>Quines marques es van fer dins de zona?</strong></div>
            <div class="correccio-camps">
              <label v-for="m in marquesFora" :key="m.clau" class="zona-marca">
                <input type="checkbox" :value="m.clau" v-model="zona.marques" /> {{ m.nom }}
              </label>
            </div>
            <label class="text-small">On era
              <select v-model="zona.centre" class="form-select">
                <option value="">— Sense indicar centre —</option>
                <option v-for="c in zona.centres" :key="c.id" :value="c.id">{{ c.name }}</option>
              </select>
            </label>
            <FrasesRapides clau="correccio_zona" v-model="zona.motiu" />
            <textarea v-model="zona.motiu" rows="2" class="form-input"
              placeholder="Motiu (mínim 10 caràcters). P. ex.: era a Viladomat, centre que encara no tenia assignat."></textarea>
            <div v-if="zona.error" class="correccio-error">{{ zona.error }}</div>
            <div class="text-small text-muted">Les marques triades passen a «dins de zona» i es tornen a calcular les hores que compten.</div>
            <div class="correccio-botons">
              <button class="btn btn-primary btn-sm" :disabled="zona.desant || !zona.marques.length || zona.motiu.trim().length < 10" @click="desaZona">
                {{ zona.desant ? 'Desant…' : 'Desar correcció' }}
              </button>
              <button class="btn btn-outline btn-sm" :disabled="zona.desant" @click="zona.obert = false">Cancel·lar</button>
            </div>
          </div>
        </div>
      </div>

      <!-- Pausa obligatoria -->
      <div v-if="workLog.break_required" class="card break-card" :class="pausaNoFeta ? 'acc-no' : 'acc-ok'">
        <div class="break-cap">
          <h3 class="card-titol">☕ Pausa obligatòria</h3>
          <span class="break-estat" :class="'pausa-' + (pausaNoFeta ? 'skipped' : (workLog.break_status || 'pending'))">{{ pausaNoFeta ? '⛔ No feta' : iconaPausa + ' ' + etiqueta('pausa', workLog.break_status || 'pending') }}</span>
        </div>
        <div class="break-linia">
          <div class="break-dada"><span class="break-et">Inici</span><strong>{{ workLog.break_start_time ? horaDe(workLog.break_start_time) : '—' }}</strong></div>
          <div class="break-fletxa">→</div>
          <div class="break-dada"><span class="break-et">Fi</span><strong>{{ workLog.break_end_time ? horaDe(workLog.break_end_time) : (workLog.break_status === 'active' ? 'en curs' : '—') }}</strong></div>
          <div class="break-dada break-durada"><span class="break-et">Durada</span><strong>{{ duradaPausa ?? '—' }}</strong></div>
        </div>
        <div v-if="pausaNoFeta" class="break-avis">
          La jornada es va tancar sense fer la pausa obligatòria: ni la persona la va iniciar ni la va obrir el servidor.
        </div>
        <div v-if="pausaIncoherent" class="break-avis">
          ⚠ L'hora de fi és anterior a la d'inici: aquest registre de pausa no és coherent i cal corregir-lo.
        </div>
      </div>

      <!-- Tramos segmentados -->
      <div class="card segments-card" :class="pendingCount > 0 ? 'acc-avis' : 'acc-ok'">
        <h3>Parts del fitxatge ({{ segments.length }})</h3>
        <p class="text-small text-muted" style="margin:-4px 0 10px;">
          L'app divideix la jornada en parts segons si eren dins o fora de l'horari i de la zona de la persona.
          Les parts correctes s'aproven soles; les altres les revisa RRHH.
        </p>
        <div v-if="segments.length === 0" class="empty">Aquest fitxatge encara no està dividit en parts (es fa en fitxar la sortida).</div>
        <div v-else class="segments-list">
          <div v-for="seg in segments" :key="seg.id" class="segment-item" :class="segmentClass(seg)">
            <div class="segment-header">
              <div class="seg-titol">
                <span class="segment-number">Part {{ seg.segment_number }}</span>
                <span class="seg-rang">{{ rangTram(seg) }}</span>
              </div>
              <span class="seg-durada">{{ formatHM((Number(seg.duration_minutes) || 0) / 60) }}</span>
              <span class="segment-status" :class="'status-' + (seg.no_computa ? 'rejected' : seg.status)">{{ seg.no_computa ? 'No compta' : etiqueta('tram', seg.status) }}</span>
            </div>
            <div class="seg-xips">
              <span v-if="!seg.in_zone && zonaSegDesconeguda(seg)" class="seg-xip xip-neutre" title="S'ha fitxat sense GPS: no es pot saber si era a la zona">📍 Sense ubicació</span>
              <span v-else class="seg-xip" :class="seg.in_zone ? 'xip-ok' : 'xip-ko'">{{ seg.in_zone ? '✓ Dins de la zona' : '✕ Fora de la zona' }}</span>
              <span class="seg-xip" :class="seg.in_schedule ? 'xip-ok' : 'xip-ko'">{{ seg.in_schedule ? "✓ Dins de l'horari" : "✕ Fora de l'horari" }}</span>
              <!-- Transparència simètrica (C5 EIPD): el treballador veu la distància
                   mesurada i el radi aplicat en cada marcatge -->
              <span v-if="seg.home_verification" class="seg-xip" :class="seg.home_verification === 'verificat' ? 'xip-ok' : (seg.home_verification === 'fora_radi' ? 'xip-ko' : 'xip-neutre')">
                Domicili: {{ etiqueta('verificacio', seg.home_verification) }}<template v-if="seg.home_distance_m != null"> · {{ seg.home_distance_m }} m (radi {{ seg.home_radius_m ?? '—' }} m)</template>
              </span>
            </div>
            <!-- Zona i CP en lloc de les coordenades (calculat al navegador, sense cap servei extern);
                 les coordenades queden al títol per a qui ja les podia veure. -->
            <div v-if="coordsVisibles" class="seg-pos">
              <div class="seg-pos-item">
                <span class="seg-pos-et">Inici</span>
                <span v-if="posicio(seg, 'inici')" :title="posicio(seg, 'inici').join(', ')">📍 {{ zonaDePosicio(...posicio(seg, 'inici'))?.text || '—' }}</span>
                <span v-else class="text-muted" title="Aquí comença una part nova">Sense GPS</span>
              </div>
              <div class="seg-pos-item">
                <span class="seg-pos-et">Fi</span>
                <span v-if="posicio(seg, 'fi')" :title="posicio(seg, 'fi').join(', ')">📍 {{ zonaDePosicio(...posicio(seg, 'fi'))?.text || '—' }}</span>
                <span v-else class="text-muted" title="Aquí comença una part nova">Sense GPS</span>
              </div>
            </div>
            <div v-if="seg.no_computa" class="text-small text-muted" style="margin-top:6px;">
              RRHH ha denegat aquest temps de més: no compta.<template v-if="canManage"> Si és un error, es pot aprovar aquí.</template>
            </div>
            <div v-if="seg.rejection_reason" class="rejection">
              <strong>Per què es va rebutjar:</strong> {{ seg.rejection_reason }}
            </div>
            <!-- Audiència prèvia (EIPD C6) -->
            <div v-if="seg.audiencia_requested_at" class="audiencia-box">
              <div class="text-small">
                🗣️ <strong>La persona pot donar la seva explicació</strong> des del {{ formatDateTime(seg.audiencia_requested_at) }}
                · té temps fins al <strong>{{ formatDate(seg.audiencia_deadline) }}</strong>
              </div>
              <div v-if="seg.allegation" class="text-small" style="margin-top:6px;">
                <strong>Explicació de la persona</strong> ({{ formatDateTime(seg.allegation_at) }}):
                <em>«{{ seg.allegation }}»</em>
              </div>
              <div v-else class="text-small text-muted" style="margin-top:4px;">Encara no ha donat cap explicació.</div>
            </div>
            <!-- Al·legació del TITULAR (treballador) sobre tram pendent -->
            <div v-if="esTitular && seg.status === 'pending' && !seg.no_computa" class="allegation-form">
              <FrasesRapides clau="allegacio_tram" v-model="allegationText[seg.id]" />
              <textarea v-model="allegationText[seg.id]" rows="4" class="form-input allegation-text"
                placeholder="La teva explicació (p. ex. error del GPS a l'interior, canvi de domicili del pacient...)"></textarea>
              <button class="btn-approve" @click="sendAllegation(seg)"
                :disabled="(allegationText[seg.id] || '').trim().length < 20">Enviar la meva explicació (mínim 20 lletres)</button>
            </div>
            <!-- «Revisar de nou»: RRHH i admin tornen a pendent un tram ja resolt -->
            <div v-if="potReobrir && seg.status !== 'pending'" class="segment-actions">
              <button @click="reobrirTram(seg)" class="btn btn-outline btn-sm" title="Torna aquesta part a «Pendent» per revisar-la una altra vegada">↺ Tornar a revisar</button>
            </div>
            <!-- Acciones para coordinator/admin -->
            <div v-if="canManage && seg.status === 'pending'" class="segment-actions">
              <button @click="approveSegment(seg)" class="btn-approve">✓ Aprovar aquesta part</button>
              <span v-if="!seg.no_computa" class="seg-o">o bé, rebutjar-la:</span>
            </div>
            <div v-if="canManage && seg.status === 'pending' && !seg.no_computa" class="reject-form">
              <select v-model="rejectFault[seg.id]" class="form-input">
                <option value="">— Quin tipus de falta és? (segons el conveni) —</option>
                <optgroup v-for="g in faultsByGrau" :key="g.grau" :label="g.label">
                  <option v-for="ft in g.items" :key="ft.clau" :value="ft.clau">{{ ft.base_conveni }} · {{ ft.descripcio }}</option>
                </optgroup>
              </select>
              <FrasesRapides clau="rebuig_tram" v-model="rejectReason[seg.id]" />
              <textarea v-model="rejectReason[seg.id]" rows="2" class="form-input" placeholder="Per què la rebutges? (mínim 5 lletres)"></textarea>
              <div v-if="(rejectReason[seg.id] || '').trim().length > 0 && (rejectReason[seg.id] || '').trim().length < 5"
                class="reject-hint">Falten {{ 5 - (rejectReason[seg.id] || '').trim().length }} lletres més.</div>
              <button @click="rejectSegment(seg)" class="btn-reject"
                :disabled="!rejectFault[seg.id] || (rejectReason[seg.id] || '').trim().length < 5">✕ Rebutjar</button>
            </div>
          </div>
        </div>
      </div>

      </div>
      <div class="col-lateral">
      <!-- Seguiment del fitxatge (només Admin/RRHH): origen, causa sense ubicació i notes -->
      <div v-if="potSeguirUbicacio && senseUbic" class="card lat-card">
        <h3 class="card-titol">📍 Seguiment</h3>
        <div v-if="senseUbic.sense_ubicacio" class="orig-causa">
          <div v-for="m in senseUbic.marques" :key="m.marca" class="text-small">
            <b>{{ m.marca === 'final' ? 'Sortida' : 'Entrada' }}</b>:
            {{ m.causa === 'denegat' ? '🚫 Permís denegat' : m.causa === 'senyal' ? '📡 Ubicació apagada o sense senyal' : 'Causa sense dada (anterior al 16/12)' }}
            <span v-if="m.automatica" class="text-muted"> · sense motiu escrit</span>
          </div>
        </div>
        <ol v-if="liniaSeguiment.length" class="tl">
          <li v-for="(e, i) in liniaSeguiment" :key="i" class="tl-item" :class="'tl-' + e.tipus">
            <span class="tl-punt">{{ e.icona }}</span>
            <div class="tl-cos">
              <div class="tl-cap"><b>{{ e.titol }}</b><span class="tl-data">{{ e.quan }}</span></div>
              <div v-if="e.detalls && e.detalls.length" class="orig-detalls"><span v-for="(d, j) in e.detalls" :key="j" :class="d.mal ? 'orig-mal' : ''">{{ d.text }}</span></div>
              <p v-if="e.text" class="tl-text">{{ e.text }}</p>
            </div>
          </li>
        </ol>
        <div v-else class="text-small text-muted">Encara no hi ha dades d'origen ni notes (els fitxatges anteriors al 16/12 no en tenen).</div>
        <SenseUbicacioNotes :work-log-id="workLog.id" :notes="senseUbic.notes" :mostra-llista="false" @update="n => senseUbic.notes = n" />
      </div>

      <!-- Trazabilidad -->
      <div class="card modifications-card">
        <h3 class="card-titol">Historial de canvis ({{ modifications.length }})</h3>
        <div v-if="modifications.length === 0" class="empty">No hi ha modificacions registrades</div>
        <ol v-else class="hist">
          <li v-for="mod in modifications" :key="mod.id" class="hist-item" :class="'hist-' + tipusMod(mod.action)">
            <span class="hist-punt" aria-hidden="true">{{ iconaMod(mod.action) }}</span>
            <div class="hist-cos">
              <div class="hist-cap">
                <strong class="hist-titol">{{ etiqueta('modificacio', mod.action) }}</strong>
                <span class="hist-qui">
                  {{ mod.user?.name || 'Sistema' }}
                  <em v-if="rolMod(mod)" class="hist-rol" :class="{ 'hist-rol-persona': mod.user_id === workLog.user_id }">{{ rolMod(mod) }}</em>
                </span>
                <time class="hist-data">{{ formatDateTime(mod.created_at) }}</time>
              </div>
              <p v-if="mod.comment" class="hist-nota">{{ mod.comment }}</p>
            </div>
          </li>
        </ol>
      </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { MOTIUS_TEMPS_EXTRA } from '../utils/etiquetes'
import FrasesRapides from '../components/FrasesRapides.vue'
import SenseUbicacioNotes from '../components/SenseUbicacioNotes.vue'
import { confirma, demana } from '../utils/dialegs'
import { ref, reactive, onMounted, computed } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import db from '../services/db'
import api from '../services/apiClient'
import { formatHM } from '../utils/formatHours'
import { etiqueta } from '../utils/etiquetes'
import { zonaDePosicio } from '../utils/zonaDePosicio'

const route = useRoute()
const authStore = useAuthStore()
const workLog = ref(null)
const segments = ref([])
const modifications = ref([])
const senseUbic = ref(null)
const potSeguirUbicacio = computed(() => ['admin', 'hr'].includes(authStore.user?.role))
const loading = ref(true)
const faultTypes = ref([])
const rejectFault = ref({})
const rejectReason = ref({})

// Historial de canvis: les accions importants (incidències, decisions) ressalten; el flux normal queda en gris.
const TIPUS_MOD = { registre_manual: 'avis', allegacio: 'info', modified: 'canvi', approved: 'ok', rejected: 'no' }
const ICONA_MOD = { registre_manual: '📍', allegacio: '💬', modified: '✏️', approved: '✓', rejected: '✕', created: '▶', segmented: '✂', break_started: '⏸', break_completed: '▶', break_skipped: '⏭' }
const tipusMod = a => TIPUS_MOD[a] || 'normal'
const iconaMod = a => ICONA_MOD[a] || '•'
const ROLS_MOD = { worker: 'Empleat', hr: 'RRHH', admin: 'Administració', coordinator: 'Coordinació' }
const rolMod = m => ROLS_MOD[m.user?.role] || ''

const canManage = computed(() => ['admin', 'hr', 'coordinator'].includes(authStore.user?.role))
// Surt dels trams: si RRHH torna a aprovar el que havia denegat, l'avís desapareix sol.
const minutsDenegats = computed(() => (workLog.value?.segments || [])
  .filter(s => s.no_computa).reduce((t, s) => t + (Number(s.duration_minutes) || 0), 0))

// Catàleg de faltes del conveni (art. 64) agrupat per gravetat, per qualificar el rebuig.
const GRAU_ORDRE = { lleu: 1, menys_greu: 2, greu: 3, molt_greu: 4 }
const GRAU_LABEL = { lleu: 'Lleus', menys_greu: 'Menys greus', greu: 'Greus', molt_greu: 'Molt greus' }
const faultsByGrau = computed(() => {
  const g = {}
  for (const ft of faultTypes.value) (g[ft.grau_base] = g[ft.grau_base] || []).push(ft)
  return Object.keys(g).sort((a, b) => (GRAU_ORDRE[a] || 9) - (GRAU_ORDRE[b] || 9))
    .map(k => ({ grau: k, label: GRAU_LABEL[k] || k, items: g[k] }))
})

// Tiempo efectivo: si está segmentado, solo suma tramos aprobados (reactivo en vivo).
// Si no, usa el valor calculado en backend (effective_hours) o las horas trabajadas.
const effectiveHours = computed(() => {
  if (!workLog.value) return '0.00'
  if (workLog.value.segmented) {
    const mins = segments.value
      .filter(s => s.status === 'approved')
      .reduce((sum, s) => sum + (Number(s.duration_minutes) || 0), 0)
    return (mins / 60).toFixed(2)
  }
  const val = workLog.value.effective_hours ?? workLog.value.hours_worked ?? workLog.value.total_hours_worked ?? 0
  return Number(val).toFixed(2)
})

const effectiveHoursLabel = computed(() => formatHM(effectiveHours.value))

// ── Pausa ── (break_start/end en hora de Madrid sense zona: l'hora es llegeix del text)
const horaDe = (ts) => String(ts).slice(11, 19)
const TIPUS_NOTA = { trucada: '📞 Trucada', missatge: '💬 Missatge', presencial: '🧍 Presencial', altre: 'Nota' }
const CAUSA_NOTA = { apagada: 'ubicació apagada', error: 'error / sense senyal', denegat: 'permís denegat', altre: 'altra causa' }
const PERMIS_TXT = { granted: 'concedit', denied: 'denegat', prompt: 'pendent' }
// Marques (origen) i notes de RRHH en una sola línia de temps, per ordre.
const liniaSeguiment = computed(() => {
  const dia = String(workLog.value?.date || '').slice(0, 10)
  const llista = []
  for (const o of senseUbic.value?.origen || []) {
    const d = []
    if (o.centre) d.push({ text: '🏢 ' + o.centre })
    if (o.dispositiu) d.push({ text: '📱 ' + o.dispositiu })
    if (o.empresa !== null && o.empresa !== undefined) d.push({ text: o.empresa ? "D'empresa" : 'Dispositiu personal' })
    d.push({ text: o.ubicacio === false ? 'Sense ubicació' : o.ubicacio ? 'Amb ubicació' : 'Ubicació sense dada', mal: o.ubicacio === false })
    if (o.permis) d.push({ text: 'Permís ' + (PERMIS_TXT[o.permis] || o.permis), mal: o.permis === 'denied' })
    if (o.per_gestio) d.push({ text: 'Fet per gestió' })
    llista.push({ ordre: dia + ' ' + (o.hora || '00:00'), tipus: 'marca', icona: o.marca === 'final' ? '⏹' : '▶', titol: (o.marca === 'final' ? 'Sortida' : 'Entrada') + ' · ' + (o.hora || ''), quan: '', detalls: d })
  }
  for (const n of senseUbic.value?.notes || []) {
    llista.push({ ordre: n.data, tipus: 'nota', icona: (TIPUS_NOTA[n.tipus] || '💬').split(' ')[0], titol: n.autor + ' · ' + (TIPUS_NOTA[n.tipus] || 'Nota'),
      quan: n.data.slice(8, 10) + '/' + n.data.slice(5, 7) + ' ' + n.data.slice(11), text: n.nota,
      detalls: n.causa ? [{ text: 'Causa: ' + CAUSA_NOTA[n.causa] }] : [] })
  }
  return llista.sort((a, b) => a.ordre.localeCompare(b.ordre))
})
const minutsPausa = computed(() => {
  const a = workLog.value?.break_start_time, b = workLog.value?.break_end_time
  if (!a || !b) return null
  return Math.round((new Date(String(b).replace(' ', 'T')) - new Date(String(a).replace(' ', 'T'))) / 60000)
})
const pausaIncoherent = computed(() => minutsPausa.value !== null && minutsPausa.value < 0)
const duradaPausa = computed(() => {
  const m = minutsPausa.value
  if (m === null || m < 0) return null
  return m >= 60 ? `${Math.floor(m / 60)} h ${m % 60} min` : `${m} min`
})
// Jornada tancada amb la pausa encara «pendent»: ja no es pot fer, no és «pendent de fer».
const pausaNoFeta = computed(() => !!workLog.value?.end_time && !workLog.value?.break_start_time
  && (!workLog.value?.break_status || workLog.value.break_status === 'pending'))
const iconaPausa = computed(() => ({ completed: '✅', active: '⏳', skipped: '⛔' }[workLog.value?.break_status] || '🕒'))

// Les coordenades només arriben si qui mira les pot veure (EIPD §6.3); si no hi són, no es diu res.
const coordsVisibles = computed(() => !!workLog.value && 'start_location_lat' in workLog.value)
// Posició d'inici o fi d'un tram. Si el tram no en té però comença amb l'entrada (o acaba amb la
// sortida), és la del fitxatge: abans els trams dins d'horari es creaven sense cap posició.
const mateixMoment = (a, b) => !!a && !!b && String(a).slice(0, 19) === String(b).slice(0, 19)
// El tram hereta el veredicte de la darrera marca que l'obre (entrada o pausa amb veredicte), com al servidor.
// Si aquesta marca no en té (sense GPS), no és «fora de zona»: no es pot saber.
function zonaSegDesconeguda(seg) {
  const w = workLog.value || {}
  const t = (x) => (x ? new Date(String(x).replace(' ', 'T')).getTime() : NaN)
  const marques = [[t(w.start_time), w.start_location_match]]
  if (w.break_start_location_match != null) marques.push([t(w.break_start_time), w.break_start_location_match])
  if (w.break_end_location_match != null) marques.push([t(w.break_end_time), w.break_end_location_match])
  const ini = t(seg.start_time)
  let v = marques[0][1]
  for (const [mt, mv] of marques.sort((a, b) => a[0] - b[0])) if (!(mt > ini)) v = mv
  return v === null || v === undefined
}

function posicio(seg, quina) {
  const w = workLog.value || {}
  if (quina === 'inici') {
    if (seg.start_lat) return [seg.start_lat, seg.start_lng]
    if (mateixMoment(seg.start_time, w.start_time) && w.start_location_lat) return [w.start_location_lat, w.start_location_lng]
  } else {
    if (seg.end_lat) return [seg.end_lat, seg.end_lng]
    if (mateixMoment(seg.end_time, w.end_time) && w.end_location_lat) return [w.end_location_lat, w.end_location_lng]
  }
  return null
}

const pendingCount = computed(() =>
  segments.value.filter(s => s.status === 'pending' && !s.no_computa).length
)

// Minuts amb signe (+2 min, -3 min) per al moviment del saldo de minuts d'aquest dia.
const fmtMin = n => `${n > 0 ? '+' : ''}${n} min`

async function loadData() {
  const id = route.params.id
  try {
    const detail = await db.getWorkLogDetail(id)
    workLog.value = detail
    segments.value = detail.segments || []
    modifications.value = detail.modifications || []
    if (potSeguirUbicacio.value && workLog.value?.id) {
      try { senseUbic.value = await api.get(`/v1/work-logs/sense-ubicacio-fitxatge/${workLog.value.id}`) } catch (e) { senseUbic.value = null }
    }
    if (canManage.value) {
      try { faultTypes.value = (await db.disciplinaryFaultTypes()) || [] } catch (e) { /* catàleg opcional */ }
    }
  } catch (e) {
    console.error('Error loading work log detail:', e)
  } finally {
    loading.value = false
  }
}

onMounted(loadData)

function formatDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('ca-ES')
}

function formatDateTime(d) {
  if (!d) return '—'
  return new Date(d).toLocaleString('ca-ES', { dateStyle: 'short', timeStyle: 'medium' })
}

// Les hores del tram vénen en hora de Madrid sense zona: es llegeixen del text, sense convertir-les.
const dataCurta = ts => `${String(ts).slice(8, 10)}/${String(ts).slice(5, 7)}/${String(ts).slice(2, 4)}`
const horaCurta = ts => String(ts).slice(11, 16)
function rangTram(seg) {
  const a = seg.start_time ? String(seg.start_time) : ''
  const b = seg.end_time ? String(seg.end_time) : ''
  if (!a) return ''
  if (!b) return `${dataCurta(a)} · ${horaCurta(a)} → en curs`
  return a.slice(0, 10) === b.slice(0, 10)
    ? `${dataCurta(a)} · ${horaCurta(a)} → ${horaCurta(b)}`
    : `${dataCurta(a)} ${horaCurta(a)} → ${dataCurta(b)} ${horaCurta(b)}`
}

function segmentClass(seg) {
  if (seg.status === 'approved') return 'segment-approved'
  if (seg.status === 'rejected') return 'segment-rejected'
  if (!seg.in_zone || !seg.in_schedule) return 'segment-warning'
  return ''
}

async function approveSegment(seg) {
  try {
    await db.approveWorkLogSegment(route.params.id, seg.id)
    seg.status = 'approved'
  } catch (e) { console.error(e) }
}

async function rejectSegment(seg) {
  const faultClau = rejectFault.value[seg.id]
  const reason = (rejectReason.value[seg.id] || '').trim()
  if (!faultClau) { alert('Cal qualificar el fet segons el conveni (art. 64) abans de rebutjar.'); return }
  if (reason.length < 5) { alert('Cal indicar el motiu del rebuig.'); return }
  try {
    await db.rejectWorkLogSegment(route.params.id, seg.id, reason, faultClau)
    await loadData()   // refresca estat + temps efectiu; l'evidència queda a la safata de RRHH
  } catch (e) {
    // Audiència prèvia (EIPD C6): el servidor pot denegar el rebuig i obrir audiència —
    // el missatge (422) s'ha de veure, no silenciar-se
    const msg = e?.message || e?.response?.data?.message || 'Error'
    alert(msg)
    await loadData()
  }
}

// ── Audiència prèvia: al·legació del titular ──
const esTitular = computed(() => authStore.user?.id === workLog.value?.user_id)
const potReobrir = computed(() => ['admin', 'hr'].includes(authStore.user?.role))
// Acceptar les hores de més (mateix camí que el botó de la llista de fitxatges).
const acceptant = ref(false)
async function acceptaHoresDeMes() {
  const motiu = await demana(`Acceptar ${formatHM(workLog.value.extra_hours_unauthorized)} de més?
Motiu (opcional): p. ex. ha cobert el torn d'una companya.`, { obligatori: false })
  if (motiu === null) return
  acceptant.value = true
  try {
    const r = await api.post(`/v1/work-logs/${workLog.value.id}/accepta-hores-de-mes`, { motiu: motiu.trim() || null })
    alert(`${formatHM(r.aplicades || 0)} de més acceptades.` + (r.pendents > 0 ? ` En queden ${formatHM(r.pendents)} sense autoritzar.` : ''))
    await loadData()
  } catch (e) {
    alert(e?.message || "No s'han pogut acceptar.")
  } finally {
    acceptant.value = false
  }
}
async function reobrirTram(seg) {
  const motiu = await demana(`Per què cal tornar a revisar la part ${seg.segment_number}? (mínim 10 caràcters)\nQuedarà registrat a la traçabilitat.`, { frases: 'revisar_de_nou' })
  if (motiu === null) return
  if (motiu.trim().length < 10) return alert("Cal un motiu d'almenys 10 caràcters.")
  try {
    await api.post(`/v1/work-logs/${workLog.value.id}/segments/${seg.id}/reobrir`, { motiu: motiu.trim() })
    await loadData()
  } catch (e) {
    alert(e?.message || "No s'ha pogut reobrir el tram.")
  }
}

// «Corregir hora». Les hores arriben en hora de Madrid sense zona ('2026-10-05T08:00:00.000'):
// el camp datetime-local en vol els 16 primers caràcters i el servidor les vol amb espai.
const correccio = reactive({ obert: false, inici: '', fi: '', motiu: '', desant: false, error: '' })
function obreCorreccio() {
  Object.assign(correccio, {
    obert: true, motiu: '', error: '',
    inici: String(workLog.value?.start_time || '').slice(0, 16),
    fi: String(workLog.value?.end_time || '').slice(0, 16),
  })
}
async function desaCorreccio() {
  correccio.error = ''
  if (!correccio.fi) { correccio.error = "Cal l'hora de sortida."; return }
  correccio.desant = true
  try {
    await api.post(`/v1/work-logs/${workLog.value.id}/corregir-hora`, {
      start_time: correccio.inici.replace('T', ' '),
      end_time: correccio.fi.replace('T', ' '),
      motiu: correccio.motiu.trim(),
    })
    correccio.obert = false
    await loadData()
  } catch (e) {
    correccio.error = e?.message || "No s'ha pogut desar la correcció."
  } finally {
    correccio.desant = false
  }
}

// «Corregir zona». Les marques de pausa arriben com 0/1 o null (sense cast).
const esFora = (v) => v === false || v === 0 || v === '0'
const marquesFora = computed(() => {
  const w = workLog.value
  if (!w || !w.end_time) return []
  return [
    { clau: 'entrada', nom: 'Entrada', fora: esFora(w.start_location_match) },
    { clau: 'pausa', nom: 'Pausa', fora: esFora(w.break_start_location_match) || esFora(w.break_end_location_match) },
    { clau: 'sortida', nom: 'Sortida', fora: esFora(w.end_location_match) },
  ].filter(m => m.fora)
})
const zona = reactive({ obert: false, marques: [], centre: '', centres: [], motiu: '', desant: false, error: '' })
async function obreZona() {
  Object.assign(zona, { obert: true, marques: marquesFora.value.map(m => m.clau), centre: '', motiu: '', error: '' })
  if (!zona.centres.length) {
    try { zona.centres = (await db.getAmbulatoryCenters()) || [] } catch (e) { zona.centres = [] }
  }
}
async function desaZona() {
  zona.error = ''
  zona.desant = true
  try {
    await api.post(`/v1/work-logs/${workLog.value.id}/corregir-zona`, {
      marques: zona.marques, centre_id: zona.centre || null, motiu: zona.motiu.trim(),
    })
    zona.obert = false
    await loadData()
  } catch (e) {
    zona.error = e?.message || "No s'ha pogut desar la correcció."
  } finally {
    zona.desant = false
  }
}

const allegationText = ref({})

async function sendAllegation(seg) {
  const text = (allegationText.value[seg.id] || '').trim()
  if (!text) return
  try {
    await db.sendSegmentAllegation(route.params.id, seg.id, text)
    allegationText.value[seg.id] = ''
    await loadData()
  } catch (e) {
    alert(e?.response?.data?.message || 'No s\'ha pogut enviar l\'al·legació')
  }
}
</script>

<style scoped>
.hores-mes { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-top: 12px; padding: 10px 14px; border-radius: 10px; background: #FFF7E6; border: 1px solid #F5C77E; }
.hm-ok { margin-left: 8px; color: #166534; font-weight: 600; }
.hm-pend { margin-left: 8px; color: #b45309; font-weight: 600; }
.work-log-detail { padding: 20px; max-width: 1320px; margin: 0 auto; }
.detall-grid { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 0 20px; align-items: start; }
.resum-barra { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 12px 16px; margin-bottom: 16px; background: #fff; border-radius: 10px; box-shadow: 0 1px 4px rgba(0,0,0,0.1); }
.rb-persona { font-size: 1.05rem; margin-right: 8px; }
.rb-xip { font-size: .8rem; font-weight: 600; padding: 3px 11px; border-radius: 999px; background: #eef2f6; color: #475569; }
.rb-ok { background: #e7f6ea; color: #1e6b34; }
.rb-avis { background: #fef3c7; color: #92400e; }
.rb-no { background: #fdecea; color: #a12a22; }
.col-lateral { position: sticky; top: 12px; max-height: calc(100vh - 24px); overflow-y: auto; }
.lat-card h3 { margin-top: 0; }
.lat-subtitol { margin: 14px 0 0; font-size: .85rem; text-transform: uppercase; letter-spacing: .04em; color: #7a8aa0; }
.orig-fila { padding: 6px 0; border-bottom: 1px solid #eef2f6; font-size: .9rem; }
.orig-detalls { display: flex; flex-wrap: wrap; gap: 4px 10px; margin-top: 3px; font-size: .8rem; color: #475569; }
.orig-mal { color: #a12a22; font-weight: 700; }
.orig-causa { margin-top: 8px; padding: 8px 10px; background: #fffbeb; border-left: 3px solid #f59e0b; border-radius: 6px; }
@media (max-width: 1000px) { .detall-grid { grid-template-columns: minmax(0, 1fr); } .col-lateral { position: static; max-height: none; } }
.header { display: flex; align-items: center; gap: 16px; margin-bottom: 20px; }
.back-btn { padding: 8px 16px; border: none; background: #e0e0e0; border-radius: 6px; cursor: pointer; }
.card { background: #fff; border-radius: 10px; padding: 20px; margin-bottom: 16px; box-shadow: 0 1px 4px rgba(0,0,0,0.1); }
.info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.effective-banner { margin-top: 14px; padding: 12px 16px; background: #eef7ee; border: 1px solid #4caf50; border-radius: 8px; display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; }
.effective-label { font-weight: 600; color: #2e5d2e; }
.effective-value { font-size: 1.4em; font-weight: 700; color: #2e7d32; }
.effective-note { font-size: 0.85em; color: #8a6d00; }
.segment-item { border: 1px solid #e0e0e0; border-radius: 8px; padding: 12px; margin-bottom: 8px; }
.segment-approved { border-color: #4caf50; }
.segment-rejected { border-color: #f44336; }
.segment-warning { border-color: #ff9800; }
.break-cap { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
.break-cap h3 { margin: 0; }
.break-estat { font-size: .82rem; font-weight: 700; padding: 4px 12px; border-radius: 999px; background: #eef2f6; color: #475569; }
.break-estat.pausa-completed { background: #d4edda; color: #1e6b34; }
.break-estat.pausa-active { background: #fff3cd; color: #8a6d00; }
.break-estat.pausa-skipped, .break-estat.pausa-pending { background: #fdecea; color: #a12a22; }
.break-linia { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
.break-dada { display: flex; flex-direction: column; gap: 2px; min-width: 70px; }
.break-dada strong { font-size: 1.15rem; font-variant-numeric: tabular-nums; }
.break-et { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: #7a8aa0; }
.break-fletxa { color: #94a3b8; font-size: 1.1rem; }
.break-durada { margin-left: auto; padding-left: 14px; border-left: 1px solid #e5eaf0; }
.break-avis { margin-top: 12px; padding: 10px 12px; border-radius: 8px; background: #fdecea; border-left: 4px solid #B3352F; color: #8f1f19; font-size: .85rem; font-weight: 600; }
.tag-ok { color: #4caf50; font-weight: bold; }
.tag-ko { color: #f44336; font-weight: bold; }
/* Parts del fitxatge: capçalera amb hores i durada, xips d'estat i accions ordenades */
.segment-header { display: flex; align-items: center; gap: 10px 14px; flex-wrap: wrap; margin-bottom: 10px; }
.seg-titol { display: flex; flex-direction: column; gap: 2px; margin-right: auto; min-width: 0; }
.segment-number { font-weight: 700; font-size: .95rem; }
.seg-rang { font-size: .85rem; color: #475569; font-variant-numeric: tabular-nums; }
.seg-durada { font-weight: 700; font-size: 1.05rem; font-variant-numeric: tabular-nums; }
.seg-xips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
.seg-xip { font-size: .78rem; font-weight: 600; padding: 3px 10px; border-radius: 999px; }
.xip-ok { background: #e7f6ea; color: #1e6b34; }
.xip-ko { background: #fdecea; color: #a12a22; }
.xip-neutre { background: #eef2f6; color: #475569; }
.seg-pos { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 4px 16px; font-size: .84rem; color: #334155; }
.seg-pos-item { display: flex; gap: 8px; align-items: baseline; }
.seg-pos-et { font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #94a3b8; min-width: 32px; }
.segment-actions { align-items: center; padding-top: 10px; margin-top: 10px; border-top: 1px solid #eef2f6; }
.seg-o { font-size: .82rem; color: #94a3b8; }
.reject-form { display: flex; flex-direction: column; gap: 8px; margin-top: 8px; padding: 12px; border-radius: 8px; background: #fef8f7; border: 1px solid #f3d3cf; }
.reject-form .btn-reject { align-self: flex-end; }
.segment-status { padding: 2px 8px; border-radius: 4px; font-size: 0.85em; }
.status-pending { background: #fff3cd; }
.status-approved { background: #d4edda; }
.status-rejected { background: #f8d7da; }
.audiencia-box { background: #fff8e6; border-left: 3px solid #f0a500; border-radius: 6px; padding: 10px 12px; margin-top: 8px; }
.allegation-form { display: flex; flex-direction: column; gap: 8px; margin-top: 10px; }  /* frases, text a tota l'amplada i botó a sota */
.allegation-form textarea { width: 100%; min-height: 110px; resize: vertical; font-size: 0.95rem; line-height: 1.4; padding: 10px 12px; }
.allegation-form .btn-approve { align-self: flex-end; padding: 8px 16px; }
.segment-actions { display: flex; gap: 8px; margin-top: 8px; }
.btn-approve { background: #4caf50; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; }
.btn-reject { background: #f44336; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; }
.correccio { margin-top: 12px; }
.correccio-camps .zona-marca { display: flex; flex-direction: row; align-items: center; gap: 6px; font-size: 0.9rem; }
.correccio-camps .zona-marca input { width: auto; margin: 0; }
.correccio-form { display: flex; flex-direction: column; gap: 8px; padding: 12px; border: 1px solid #e0e0e0; border-radius: 8px; }
.correccio-camps { display: flex; gap: 12px; flex-wrap: wrap; }
.correccio-camps label { display: flex; flex-direction: column; gap: 4px; font-size: 0.85rem; font-weight: 600; }
.correccio-botons { display: flex; gap: 8px; }
.correccio-error { color: #c62828; font-size: 0.85rem; }
.reject-hint { color: #ff9800; font-size: 0.82em; margin-top: -4px; }
/* Historial de canvis: línia de temps */
.hist { list-style: none; margin: 8px 0 0; padding: 0 0 0 4px; position: relative; }
.hist::before { content: ''; position: absolute; left: 17px; top: 14px; bottom: 14px; width: 2px; background: #e5eaf1; }
.hist-item { position: relative; display: flex; gap: 14px; padding: 8px 0; }
.hist-punt { flex: 0 0 28px; height: 28px; border-radius: 50%; display: grid; place-items: center; font-size: .8rem; font-weight: 700; background: #f1f5f9; color: #64748b; border: 2px solid #fff; z-index: 1; }
.hist-cos { flex: 1; min-width: 0; }
.hist-cap { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; }
.hist-titol { font-size: .95rem; color: #1e293b; }
.hist-qui { font-size: .85rem; color: #475569; }
.hist-rol { font-style: normal; font-size: .68rem; font-weight: 700; padding: 1px 7px; border-radius: 999px; background: #e0ecf8; color: #094E8C; margin-left: 4px; }
.hist-rol-persona { background: #fef3c7; color: #92400e; }
.hist-data { margin-left: auto; font-size: .78rem; color: #94a3b8; white-space: nowrap; }
.hist-nota { margin: 4px 0 0; padding: 8px 10px; border-radius: 8px; background: #f8fafc; color: #334155; font-size: .86rem; line-height: 1.4; }
.hist-normal .hist-titol { font-weight: 500; color: #64748b; font-size: .88rem; }
.hist-normal .hist-nota { background: transparent; padding: 0; color: #94a3b8; font-size: .8rem; }
.hist-avis .hist-punt { background: #fef3c7; color: #b45309; }
.hist-avis .hist-nota { background: #fffbeb; border-left: 3px solid #f59e0b; }
.hist-info .hist-punt { background: #dbeafe; color: #1d4ed8; }
.hist-canvi .hist-punt { background: #ede9fe; color: #6d28d9; }
.hist-ok .hist-punt { background: #dcfce7; color: #15803d; }
.hist-no .hist-punt { background: #fee2e2; color: #b91c1c; }
@media (max-width: 640px) { .hist-data { margin-left: 0; width: 100%; } }
.empty { color: #999; padding: 12px; }
.loading, .error { text-align: center; padding: 40px; color: #999; }
.jt-caixa { margin-top: 10px; padding: 10px 12px; border-radius: 8px; background: var(--color-bg); border-left: 3px solid var(--color-primary); font-size: .92rem; }
.jt-denegat { border-left-color: var(--color-danger); }

/* ── Aspecte: capçalera d'expedient, targetes amb filet d'estat i línia de temps ── */
.work-log-detail { font-family: var(--font-primary); }
.hero { grid-column: 1 / -1; position: relative; overflow: hidden; margin-bottom: 20px; padding: 24px 28px 20px; border-radius: var(--radius-lg, 16px); color: #fff;
  background: radial-gradient(120% 140% at 100% 0%, #2B5278 0%, transparent 55%), linear-gradient(135deg, #0F2540 0%, #1A3A5C 100%); box-shadow: var(--shadow-lg, 0 8px 24px rgba(0,0,0,.12)); }
.hero::after { content: ''; position: absolute; inset: 0; pointer-events: none; opacity: .06;
  background-image: repeating-linear-gradient(135deg, #fff 0 1px, transparent 1px 14px); }
.hero > * { position: relative; z-index: 1; }
.hero-cap { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.hero-sup { margin: 0 0 4px; font-size: .75rem; letter-spacing: .12em; text-transform: uppercase; color: #9CB8D6; }
.hero-nom { margin: 0; color: #fff; font-family: var(--font-heading); font-size: 1.9rem; font-weight: 600; letter-spacing: -.01em; }
.hero-estat { padding: 5px 14px; border-radius: 999px; font-size: .82rem; font-weight: 700; background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.25); }
.hero-estat.status-pending { background: #FDE68A; color: #7A4B00; border-color: transparent; }
.hero-estat.status-approved { background: #BBF7D0; color: #14532D; border-color: transparent; }
.hero-estat.status-rejected { background: #FECACA; color: #7F1D1D; border-color: transparent; }
.hero-linia { list-style: none; display: flex; align-items: flex-start; margin: 22px 0 6px; padding: 0; }
.hl-punt { position: relative; flex: 1; display: flex; flex-direction: column; gap: 2px; padding-top: 18px; }
.hl-punt::before { content: ''; position: absolute; top: 5px; left: 0; width: 11px; height: 11px; border-radius: 50%; background: #7BA3C9; box-shadow: 0 0 0 4px rgba(123,163,201,.25); }
.hl-punt::after { content: ''; position: absolute; top: 10px; left: 16px; right: 6px; height: 1px; background: linear-gradient(90deg, rgba(255,255,255,.45), rgba(255,255,255,.12)); }
.hl-punt:last-child { flex: 0 0 auto; }
.hl-punt:last-child::after { display: none; }
.hl-in::before { background: #4ADE80; box-shadow: 0 0 0 4px rgba(74,222,128,.25); }
.hl-out::before { background: #FBBF24; box-shadow: 0 0 0 4px rgba(251,191,36,.25); }
.hl-mal::before { background: #F87171; box-shadow: 0 0 0 4px rgba(248,113,113,.3); }
.hl-hora { color: #fff; font-family: var(--font-heading); font-size: 1.25rem; font-weight: 600; font-variant-numeric: tabular-nums; }
.hl-et { font-size: .72rem; letter-spacing: .08em; text-transform: uppercase; color: #9CB8D6; }
.hero-xifres { display: flex; flex-wrap: wrap; gap: 10px 34px; margin-top: 18px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,.14); }
.hx { display: flex; flex-direction: column; }
.hx-n { color: #fff; font-family: var(--font-heading); font-size: 1.7rem; font-weight: 600; line-height: 1.1; font-variant-numeric: tabular-nums; }
.hx-et { font-size: .72rem; letter-spacing: .08em; text-transform: uppercase; color: #9CB8D6; }
.hero-avisos { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
.hero-avisos:empty { display: none; }
.hero .rb-xip { border: 1px solid transparent; }
.card { border-radius: var(--radius-md, 10px); border: 1px solid var(--color-border-light, #EDF2F7); box-shadow: var(--shadow-card, 0 2px 8px rgba(26,58,92,.06)); border-left: 4px solid var(--color-border, #E2E8F0); }
.card.acc-info { border-left-color: var(--color-primary, #1A3A5C); }
.card.acc-ok { border-left-color: var(--color-success, #4CAF50); }
.card.acc-avis { border-left-color: var(--color-warning, #F59E0B); }
.card.acc-no { border-left-color: var(--color-danger, #EF4444); }
.lat-card { border-left-color: #7BA3C9; }
.card-titol { margin: 0 0 14px; font-family: var(--font-heading); font-size: .8rem; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; color: var(--color-text-secondary, #718096); }
.tl { list-style: none; margin: 4px 0 8px; padding: 0; position: relative; }
.tl::before { content: ''; position: absolute; left: 13px; top: 10px; bottom: 10px; width: 2px; background: var(--color-border, #E2E8F0); }
.tl-item { position: relative; display: flex; gap: 12px; padding: 7px 0; }
.tl-punt { flex: 0 0 28px; height: 28px; border-radius: 50%; display: grid; place-items: center; font-size: .78rem; background: var(--color-bg, #F5F7FA); border: 2px solid var(--color-bg-card, #fff); box-shadow: 0 0 0 1px var(--color-border, #E2E8F0); z-index: 1; }
.tl-marca .tl-punt { background: var(--color-primary-bg, #E8F0F8); }
.tl-nota .tl-punt { background: #FEF3C7; }
.tl-cos { flex: 1; min-width: 0; }
.tl-cap { display: flex; justify-content: space-between; gap: 8px; align-items: baseline; font-size: .9rem; }
.tl-data { font-size: .75rem; color: var(--color-text-light, #A0AEC0); white-space: nowrap; }
.tl-text { margin: 4px 0 0; padding: 8px 10px; border-radius: 8px; background: var(--color-bg, #F5F7FA); font-size: .86rem; line-height: 1.4; }
.detall-grid > .card, .col-principal > .card, .col-lateral > .card { animation: apareix .45s cubic-bezier(.2,.7,.2,1) both; }
.col-principal > .card:nth-child(1) { animation-delay: .05s; } .col-principal > .card:nth-child(2) { animation-delay: .12s; }
.col-principal > .card:nth-child(3) { animation-delay: .19s; } .col-lateral > .card:nth-child(1) { animation-delay: .1s; } .col-lateral > .card:nth-child(2) { animation-delay: .17s; }
.hero { animation: apareix .4s ease both; }
@keyframes apareix { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
.segment-item { transition: box-shadow var(--transition-fast, 150ms ease), transform var(--transition-fast, 150ms ease); }
.segment-item:hover { box-shadow: var(--shadow-md, 0 4px 12px rgba(0,0,0,.08)); transform: translateY(-1px); }
@media (prefers-reduced-motion: reduce) { .hero, .card { animation: none !important; } .segment-item:hover { transform: none; } }
@media (max-width: 640px) { .hero { padding: 18px; } .hero-nom { font-size: 1.5rem; } .hero-xifres { gap: 10px 22px; } }
</style>
