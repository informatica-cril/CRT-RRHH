<template>
  <div>
    <div class="page-header">
      <div>
        <h1 class="page-title">Fitxatges</h1>
        <p class="page-subtitle">Les entrades i sortides de tothom. Els fitxatges correctes s'aproven sols; aquí revises la resta.</p>
      </div>
      <div class="page-actions">
        <select class="form-select" v-model="selectedMonth">
          <option v-for="m in months" :key="m.value" :value="m.value">{{ m.label }}{{ pendentsPerMes[m.value] ? ` · ${pendentsPerMes[m.value]} pendent${pendentsPerMes[m.value] > 1 ? 's' : ''}` : '' }}</option>
        </select>
        <SelectorPersona v-if="authStore.isStaff" v-model="selectedUser" :persones="workers" :buida="{ valor: 'all', text: `${t('total')} ${t('employees')}` }" style="width:240px;" />
        <button v-if="authStore.isStaff" type="button" class="btn btn-outline wl-excel" :disabled="exportant" @click="exportaExcel"
          title="Descarrega en Excel el que es veu: el mes, la persona i el filtre triats">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M8 13l3 4M11 13l-3 4"/><line x1="14" y1="15" x2="17" y2="15"/></svg>
          {{ exportant ? 'Generant…' : 'Exportar Excel' }}
        </button>
        <button v-if="authStore.isStaff" type="button" class="btn btn-outline" :disabled="selectedUser === 'all' || fullant" @click="fullMensual('pdf')"
          :title="selectedUser === 'all' ? 'Tria una persona per generar-ne el full mensual' : 'Full mensual per imprimir o desar com a PDF, amb signatura de la persona i de l\'empresa'">
          📄 Full mensual PDF
        </button>
        <button v-if="authStore.isStaff" type="button" class="btn btn-outline" :disabled="selectedUser === 'all' || fullant" @click="fullMensual('word')"
          :title="selectedUser === 'all' ? 'Tria una persona per generar-ne el full mensual' : 'Full mensual en Word, amb signatura de la persona i de l\'empresa'">
          📝 Full mensual Word
        </button>
      </div>
    </div>

    <!-- Vistes de revisió: un filtre alhora, amb el recompte del mes i la persona triats.
         Fora de zona es revisa amb la DISTÀNCIA a la zona, mai amb la posició (les coordenades
         no viatgen al llistat). -->
    <!-- Quatre pestanyes per estat (només «Per revisar» porta número: és el que ha de baixar) i un sol desplegable
         amb els motius, que només mostra els que tenen alguna cosa. -->
    <div v-if="authStore.isStaff" class="wl-filtres">
      <button v-for="f in filtresPrincipals" :key="f.clau" type="button" class="wl-filtre"
        :class="{ actiu: vista === f.clau }" @click="vista = f.clau">
        <span>{{ f.icona }}</span> {{ f.nom }}
        <span v-if="f.clau === 'perrevisar' || f.clau === 'tard'" class="wl-n" :class="{ zero: !recomptes[f.clau] }">{{ recomptes[f.clau] || 0 }}</span>
      </button>
      <select class="form-select wl-motiu-sel" :class="{ actiu: vistaEsMotiu }" :value="vistaEsMotiu ? vista : ''"
        aria-label="Filtrar per motiu" @change="vista = $event.target.value || 'perrevisar'">
        <option value="">Filtrar per motiu…</option>
        <option v-for="f in motiusVisibles" :key="f.clau" :value="f.clau">{{ f.icona }} {{ f.nom }}<template v-if="f.clau !== 'encurs'"> ({{ recomptes[f.clau] || 0 }})</template></option>
      </select>
    </div>

    <!-- Ajustos de revisió: un sol botó. Al panell hi ha tres seccions amb títol: aprovació, saldo de minuts i
         persones fora d'horari. Els formularis i la llista s'obren dins de cada secció només quan es demanen. -->
    <div v-if="authStore.isStaff && (confAuto || confSaldo?.disponible || (authStore.canManageStaff && avisosMarge.length))" class="wl-eines">
      <button type="button" class="btn btn-outline btn-sm" :class="{ 'wl-ajustos-oberts': obreAjustos }" @click="obreAjustos = !obreAjustos">
        ⚙️ Ajustos de revisió {{ obreAjustos ? '▴' : '▾' }}
        <span v-if="authStore.canManageStaff && avisosMarge.length" class="wl-bolet" :title="`${avisosMarge.length} persones fora d'horari`">{{ avisosMarge.length }}</span>
      </button>
      <button v-if="confAuto?.enabled && modeAprovar === 'auto' && correctes.length" type="button" class="btn btn-success btn-sm" :disabled="aprovantCorrectes" @click="aprovaCorrectes"
        title="Aprova els pendents d'aquest mes que tenen l'horari, la zona i les hores bé. La resta es queden per revisar.">
        {{ aprovantCorrectes ? 'Revisant…' : `✅ Aprovar els correctes (${correctes.length})` }}
      </button>
    </div>

    <div v-if="obreAjustos" class="wl-panell">
      <div v-if="confAuto" class="wl-ajust-fila">
        <strong class="wl-ajust-titol">Aprovació</strong>
        <span>
          <template v-if="!confAuto.enabled">Apagada: tots els fitxatges s'han d'aprovar a mà.</template>
          <template v-else-if="modeAprovar === 'auto'">Automàtica (± {{ confAuto.marge_minuts }} min): s'aproven sols els que quadren amb l'horari, són dins de zona i no tenen hores extra ni incidències.</template>
          <template v-else>Manual: marques tu els fitxatges i s'aproven tal com estan.</template>
          <span v-if="confAuto.enabled" class="wl-mode" role="group" aria-label="Com vols aprovar" style="margin-left:8px;">
            <button type="button" :class="{ actiu: modeAprovar === 'auto' }" @click="modeAprovar = 'auto'">🤖 Automàtica</button>
            <button type="button" :class="{ actiu: modeAprovar === 'manual' }" @click="modeAprovar = 'manual'">✋ Manual</button>
          </span>
        </span>
        <button v-if="potConfigurarAuto && !editantAuto" type="button" class="btn btn-outline btn-sm" @click="configuraAuto">Canviar</button>
      </div>
      <div v-if="editantAuto" class="wl-auto-form wl-form-dins">
        <label><input type="checkbox" v-model="editantAuto.enabled" /> Aprovar sols els fitxatges correctes</label>
        <label>Marge sobre l'horari:
          <input class="form-input" type="number" min="0" max="60" v-model="editantAuto.marge_minuts" style="width:70px;" :disabled="!editantAuto.enabled" /> min
        </label>
        <button type="button" class="btn btn-primary btn-sm" @click="desaAuto">Desa</button>
        <button type="button" class="btn btn-outline btn-sm" @click="editantAuto = null">Cancel·la</button>
      </div>

      <div v-if="confSaldo?.disponible" class="wl-ajust-fila">
        <strong class="wl-ajust-titol">Saldo de minuts</strong>
        <span>
          <template v-if="confSaldo.enabled">Activat. Els minuts fitxats fins a {{ confSaldo.finestra_minuts }} min abans de l'entrada o després de la sortida van a un saldo per persona
            (màxim ±{{ confSaldo.tope_minuts }} min), des del {{ dataCurta(confSaldo.actiu_des) }}. El fitxatge real no es toca.</template>
          <template v-else>Desactivat: els minuts sueltos continuen com fins ara.</template>
        </span>
        <span class="wl-ajust-botons">
          <button v-if="authStore.canManageStaff && confSaldo.enabled" type="button" class="btn btn-outline btn-sm" @click="obreSaldos">Veure els saldos</button>
          <button v-if="potConfigurarAuto && !editantSaldo" type="button" class="btn btn-outline btn-sm" @click="configuraSaldo">Canviar</button>
        </span>
      </div>
      <div v-if="editantSaldo" class="wl-auto-form wl-form-dins">
        <label><input type="checkbox" v-model="editantSaldo.enabled" /> Activar el saldo de minuts</label>
        <label>Finestra:
          <input class="form-input" type="number" min="1" max="15" v-model="editantSaldo.finestra_minuts" style="width:70px;" /> min
        </label>
        <label>Tope del saldo: ±
          <input class="form-input" type="number" min="1" max="60" v-model="editantSaldo.tope_minuts" style="width:70px;" /> min
        </label>
        <label>Compta des del:
          <input class="form-input" type="date" v-model="editantSaldo.actiu_des" />
        </label>
        <button type="button" class="btn btn-primary btn-sm" @click="desaSaldo">Desa</button>
        <button type="button" class="btn btn-outline btn-sm" @click="editantSaldo = null">Cancel·la</button>
      </div>

      <div v-if="authStore.canManageStaff && avisosMarge.length" class="wl-ajust-fila">
        <strong class="wl-ajust-titol">Fora d'horari</strong>
        <span>{{ avisosMarge.length }} {{ avisosMarge.length === 1 ? 'persona porta' : 'persones porten' }} 3 fitxatges o més seguits fora de l'horari (de més o de menys). Només informa: no bloqueja cap aprovació.</span>
        <button type="button" class="btn btn-outline btn-sm" @click="obreMarge = !obreMarge">{{ obreMarge ? 'Amaga la llista' : 'Veure la llista' }}</button>
      </div>
      <div v-if="obreMarge && authStore.canManageStaff && avisosMarge.length" class="wl-marge-taula">
        <div class="wl-marge-llegenda">
          <span><i class="pt menys"></i> De menys: entra tard o surt abans (falta temps)</span>
          <span><i class="pt mes"></i> De més: entra abans o surt més tard (sobra temps)</span>
          <span class="text-muted">Ordenat per dies seguits.</span>
        </div>
        <table>
          <thead><tr><th>Persona</th><th>Dies seguits</th><th>De menys</th><th>De més</th><th></th></tr></thead>
          <tbody>
            <tr v-for="a in avisosMargeOrdenats" :key="a.user_id">
              <td class="wl-marge-nom">{{ a.nom }}</td>
              <td><strong>{{ a.dies }}</strong> <span class="text-small text-muted">des del {{ dataCurta(a.inici) }}</span></td>
              <td>
                <template v-if="menysDe(a)"><span class="wl-xip menys">{{ menysDe(a) }}</span>
                  <span class="text-small text-muted">{{ detall([[a.entrades_tard, 'entra tard'], [a.sortides_abans, 'surt abans']]) }}</span></template>
                <span v-else class="text-muted">—</span>
              </td>
              <td>
                <template v-if="mesDe(a)"><span class="wl-xip mes">{{ mesDe(a) }}</span>
                  <span class="text-small text-muted">{{ detall([[a.entrades_aviat, 'entra abans'], [a.sortides_tard, 'surt tard']]) }}</span></template>
                <span v-else class="text-muted">—</span>
              </td>
              <td class="wl-marge-acc">
                <button type="button" class="btn btn-outline btn-sm" @click="selectedUser = a.user_id; vista = 'marge'">Veure</button>
                <button type="button" class="btn btn-outline btn-sm" @click="descartaAvisMarge(a)">Descartar</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pendents d'altres mesos: el comptador del menú els suma tots i aquí només es veu el mes triat -->
    <div v-if="authStore.isStaff && altresMesosPendents.length" class="wl-altres-mesos">
      <span>⏳ Hi ha fitxatges pendents en altres mesos:</span>
      <button v-for="m in altresMesosPendents" :key="m.mes" type="button" class="wl-mes-xip" @click="anarAPendents(m.mes)">
        {{ m.label }} <strong>{{ m.n }}</strong>
      </button>
    </div>

    <!-- Accions conjuntes: apareixen quan hi ha fitxatges seleccionats -->
    <div v-if="ambCaselles && seleccionats.length" class="wl-seleccio">
      <strong>{{ seleccionats.length }}</strong> fitxatge{{ seleccionats.length === 1 ? '' : 's' }} seleccionat{{ seleccionats.length === 1 ? '' : 's' }}
      <template v-if="selPendents.length">
        <button type="button" class="btn btn-success btn-sm" :disabled="aprovant" @click="aprovaSeleccionats(selAmbExtra ? 'accepta' : null)"
          title="S'aproven tal com estan, encara que tinguin coses per revisar">
          {{ aprovant ? 'Aprovant…' : `✅ ${selAmbExtra ? 'Aprovar tot' : 'Aprovar'} (${selPendents.length})` }}
        </button>
        <button v-if="selAmbExtra" type="button" class="btn btn-outline btn-sm" :disabled="aprovant" @click="aprovaSeleccionats('denega')"
          title="S'aprova la jornada però el temps de més no compta">Aprovar sense el temps de més</button>
        <button type="button" class="btn btn-danger btn-sm" :disabled="aprovant" @click="rebutjaSeleccionats">❌ Rebutjar ({{ selPendents.length }})</button>
      </template>
      <button v-if="selResolts.length && authStore.canManageStaff" type="button" class="btn btn-outline btn-sm" :disabled="aprovant" @click="reobreSeleccionats"
        title="Tornen a «Pendent» per revisar-los una altra vegada">↺ Tornar a revisar ({{ selResolts.length }})</button>
      <button type="button" class="btn btn-outline btn-sm" @click="seleccionats = []">Treure la selecció</button>
    </div>

    <div class="card">
      <div class="table-container">
        <table class="wl-taula">
          <thead>
            <tr>
              <th v-if="ambCaselles" class="wl-check">
                <input type="checkbox" :checked="totsSeleccionats" :indeterminate.prop="seleccionats.length > 0 && !totsSeleccionats"
                  :disabled="!pendentsVisibles.length" title="Seleccionar tots els fitxatges visibles" @change="seleccionaTots($event.target.checked)" />
              </th>
              <th v-for="c in columnes" :key="c.clau" v-show="c.clau !== 'treballador' || authStore.isStaff"
                class="th-ord" :class="{ actiu: ordre.col === c.clau }" :aria-sort="ordre.col === c.clau ? (ordre.dir === 'asc' ? 'ascending' : 'descending') : 'none'"
                @click="ordena(c.clau)" :title="'Ordenar per ' + c.text.toLowerCase()">
                {{ c.text }}
                <span class="ord-fletxa">{{ ordre.col === c.clau ? (ordre.dir === 'asc' ? '▲' : '▼') : '↕' }}</span>
              </th>
              <th>{{ t('actions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="log in filteredLogs" :key="log.id" :class="{ 'wl-fila-sel': seleccionats.includes(log.id), 'wl-fila-zona': teForaZona(log) }">
              <td v-if="ambCaselles" class="wl-check">
                <input v-if="seleccionable(log)" type="checkbox" :value="log.id" v-model="seleccionats" title="Seleccionar" />
              </td>
              <td v-if="authStore.isStaff" class="wl-c-nom"><span class="wl-nom">{{ getUserName(log.user_id) }}</span>
                <div v-if="idsMarge.has(log.id)" class="wl-marca-ratxa" title="Aquest fitxatge forma part d'una ratxa de fitxatges seguits fora d'horari">⏰ ratxa fora d'horari · {{ rangRatxa(log.id) }}</div>
              </td>
              <td class="wl-c-dia">{{ formatDate(log.date) }}</td>
              <td class="wl-c-hora">{{ formatTime(log.start_time) }}</td>
              <td class="wl-c-hora">{{ log.end_time ? formatTime(log.end_time) : '—' }}</td>
              <td>
                <strong v-if="log.end_time" :title="'Hores brutes: ' + formatHM(log.total_hours_worked)">
                  {{ formatHM(log.effective_hours ?? log.total_hours_worked) }}
                </strong>
                <span v-else>—</span>
                <div v-if="log.end_time && log.status !== 'rejected' && Number(log.minuts_dins_horari_pendents || 0) > 0 && Number(log.effective_hours || 0) === 0" class="wl-nota"
                  title="Les hores dins d'horari que encara no compten perquè el fitxatge té una part per revisar">
                  ⏳ {{ formatHM(Number(log.minuts_dins_horari_pendents) / 60) }} dins d'horari pendents de revisar
                </div>
                <div v-if="Number(log.extra_hours_authorized || 0) > 0" class="wl-nota">inclou +{{ formatHM(log.extra_hours_authorized) }} d'extra aprovades</div>
                <!-- Què passa amb el temps de més: el que encara no compta, el denegat (amb el motiu) i la justificació. -->
                <div v-if="!authStore.isStaff && log.end_time && log.status !== 'rejected' && Number(log.extra_hours_unauthorized || 0) > 0" class="wl-nota">
                  ⏳ {{ formatHM(log.extra_hours_unauthorized) }} de més pendents: encara no compten
                </div>
                <div v-if="Number(log.minuts_denegats || 0) > 0" class="wl-nota wl-denegat">
                  ✖ {{ formatHM(Number(log.minuts_denegats) / 60) }} denegats: no compten.<template v-if="log.motiu_denegacio"> Motiu: «{{ log.motiu_denegacio }}»</template>
                </div>
                <div v-if="log.justificacio_extra" class="wl-nota wl-justificacio">
                  <template v-if="!log.justificacio_extra.automatica">💬 {{ MOTIUS_TEMPS_EXTRA[log.justificacio_extra.motiu] }}: «{{ log.justificacio_extra.explicacio }}»
                    <span v-if="log.justificacio_extra.horari_no_coincideix" class="wl-no-quadra">Diu que havia d'acabar a les {{ log.justificacio_extra.hora_fi_declarada }} (l'aplicació: {{ log.justificacio_extra.hora_fi_prevista }})</span>
                    <span v-if="log.justificacio_extra.hora_fi_real" class="wl-no-quadra">Diu que va deixar de treballar a les {{ log.justificacio_extra.hora_fi_real }}</span>
                  </template>
                  <template v-else>💬 Excés de jornada: {{ formatHM(log.justificacio_extra.minuts / 60) }} (missatge automàtic, sense explicació)</template>
                </div>
                <div v-if="log.saldo_minuts" class="wl-nota" title="Moviment del saldo de minuts d'aquest dia">
                  ⏱ saldo {{ fmtMin(log.saldo_minuts.delta_aplicat) }} → {{ fmtMin(log.saldo_minuts.saldo_despres) }}
                  <span v-if="log.saldo_minuts.excedent"> ({{ Math.abs(log.saldo_minuts.excedent) }} min fora del tope)</span>
                </div>
                <div v-if="log.status !== 'rejected' && sortidaAltreDia(log)" class="sortida-altre-dia" :title="'La jornada es va iniciar el ' + String(log.date).slice(0, 10).split('-').reverse().join('/') + ' i la sortida no es va fitxar fins al ' + sortidaAltreDia(log).data">
                    ⚠ Sortida fitxada el {{ sortidaAltreDia(log).data }}<span v-if="sortidaAltreDia(log).dies > 1"> (+{{ sortidaAltreDia(log).dies }} dies)</span>
                  </div>
              </td>
              <td>
                <!-- La fila diu què cal mirar; en clicar s'obre la finestra amb l'explicació i el compte de minuts. -->
                <button v-if="nombreAvisos(log)" type="button" class="wl-avisos" :class="{ resolt: log.status !== 'pending' }"
                  title="Veure l'explicació i els minuts" @click="obreRevisio(log)">
                  <span v-for="x in etiquetesFila(log)" :key="x.text" class="wl-av" :class="x.to">{{ x.text }}</span>
                </button>
                <span v-else-if="log.status === 'pending' && !log.end_time" class="wl-av" :class="jornadaOberta(log).to">{{ jornadaOberta(log).text }}</span>
                <template v-else>
                  <span v-if="!extraPerDecidir(log) && log.status === 'pending' && log.end_time && 'motiu_no_auto' in log && !log.motiu_no_auto" class="wl-ok" title="Compleix les condicions: s'aprova amb «Aprovar els correctes»">✓ Tot quadra</span>
                  <span v-else class="text-muted">—</span>
                  <button v-if="authStore.isStaff && log.end_time" type="button" class="wl-desglos-boto" @click="obreRevisio(log)">🔎 Minuts</button>
                </template>
              </td>
              <td>
                <div style="display:flex;gap:6px;flex-direction:column;align-items:flex-start;">
                  <span class="badge" :class="statusBadge(log.status)" style="display:flex; align-items:center; gap:4px;">
                    <span v-if="log.status === 'pending'">⏳</span>
                    <span v-else-if="log.status === 'approved'">✅</span>
                    <span v-else-if="log.status === 'rejected'">❌</span>
                    {{ t(log.status) }}
                  </span>
                  <span v-if="log.fitxatge_automatic" class="wl-auto"
                        title="Fitxatge automàtic (gerència): l'ha creat l'app amb l'horari del dia">🤖 Fitxatge automàtic</span>
                  <span v-else-if="log.status === 'approved' && log.auto_approved_at" class="wl-auto"
                        title="L'app l'ha aprovat sola: horari, zona i hores correctes">🤖 Automàtic</span>
                  <span v-if="log.hour_status === 'in_progress'"
                        class="badge"
                        style="font-size:0.75rem; display:flex; align-items:center; gap:4px;"
                        :class="log.hour_status === 'out_of_area' ? 'badge-danger' : 'badge-warning'">
                    <span v-if="log.hour_status === 'out_of_area'">📍</span>
                    <span v-else-if="log.hour_status === 'in_progress'">🕒</span>
                    {{ t(log.hour_status) }}
                  </span>
                  <span v-if="distanciaTxt(log)" class="fz-dist" :title="'Distància a la zona assignada (entrada / sortida). No es mostra cap posició.'">
                    {{ distanciaTxt(log) }}
                  </span>
                </div>
              </td>
              <td>
                <!-- Dues files: amunt consultar (Detall, Ratxa) i a sota decidir (Aprovar / Rebutjar), tots del mateix ample. -->
                <div class="wl-accions">
                  <!-- Una sola decisió per fitxatge: amb temps de més, es tria aquí mateix si compta o no. -->
                  <template v-if="authStore.isStaff && log.status === 'pending' && extraPerDecidir(log)">
                    <div class="wl-accions-fila">
                      <button class="btn btn-success btn-sm" :disabled="acceptant === log.id" @click="aprovaAmbExtra(log, 'accepta')">✔ Aprovar tot</button>
                    </div>
                    <div class="wl-accions-fila">
                      <button class="btn btn-outline btn-sm" :disabled="acceptant === log.id" @click="aprovaAmbExtra(log, 'denega')">Aprovar sense {{ formatHM(log.extra_hours_unauthorized) }} de més</button>
                    </div>
                    <div class="wl-accions-fila">
                      <button class="btn btn-danger btn-sm" :disabled="acceptant === log.id" @click="openReject(log.id)">{{ t('reject') }}</button>
                    </div>
                  </template>
                  <div v-else-if="authStore.isStaff && log.status === 'pending'" class="wl-accions-fila">
                    <button class="btn btn-success btn-sm" @click="approve(log.id)">{{ t('approve') }}</button>
                    <button class="btn btn-danger btn-sm" @click="openReject(log.id)">{{ t('reject') }}</button>
                  </div>
                  <!-- Aprovats abans (o per coordinació) que encara tenen el temps de més per decidir. -->
                  <template v-if="log.status === 'approved' && extraPerDecidir(log)">
                    <div class="wl-accions-fila">
                      <button class="btn btn-success btn-sm" :disabled="acceptant === log.id" @click="acceptaHoresDeMes(log)">✔ Comptar {{ formatHM(log.extra_hours_unauthorized) }} de més</button>
                    </div>
                    <div class="wl-accions-fila">
                      <button class="btn btn-outline btn-sm" :disabled="acceptant === log.id" @click="denegaHoresDeMes(log)">✖ No comptar-los</button>
                    </div>
                  </template>
                  <!-- RRHH i admin poden tornar a revisar el que ja s'ha resolt (p. ex. coordinació). -->
                  <div v-if="authStore.canManageStaff && log.status !== 'pending'" class="wl-accions-fila">
                    <button class="btn btn-outline btn-sm" @click="reobrir(log)" title="Torna el fitxatge a «Pendent» per revisar-lo una altra vegada">↺ Tornar a revisar</button>
                  </div>
                  <div v-if="!authStore.isStaff && log.status === 'rejected'" class="wl-accions-fila">
                    <button class="btn btn-outline btn-sm" @click="openModify(log)">{{ t('modify_record') }}</button>
                  </div>
                  <div class="wl-enllacos">
                    <button type="button" class="wl-enllac" @click="viewDetail(log.id)" title="Veure com es divideix el fitxatge i el seu historial">Detall</button>
                    <button v-if="authStore.canManageStaff && idsMarge.has(log.id)" type="button" class="wl-enllac" @click="obreRatxa(log)" title="Veure els dies de la ratxa de fitxatges fora d'horari">Ratxa</button>
                  </div>
                </div>
              </td>
            </tr>
            <tr v-if="filteredLogs.length === 0">
              <td :colspan="(authStore.isStaff ? 8 : 7) + (ambCaselles ? 1 : 0)" class="text-center text-muted" style="padding: 32px;">
                No hi ha registres per aquest període
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="rdl-notice">{{ t('rdl_retention') }}</div>

    <!-- Reject Modal -->
    <!-- Dies d'una ratxa de fitxatges seguits fora d'horari -->
    <div v-if="ratxaOberta" class="modal-overlay" @click.self="ratxaOberta = null">
      <div class="modal" style="max-width:720px;">
        <div class="modal-header">
          <h3 class="modal-title">📅 Ratxa fora d'horari · {{ ratxaOberta.persona }}</h3>
          <button class="icon-btn" @click="ratxaOberta = null">✕</button>
        </div>
        <p class="text-small text-muted">{{ ratxaOberta.dies.length }} fitxatges seguits fora d'horari. Els ja aprovats no sumen a l'avís, però surten aquí.</p>
        <div class="table-container">
          <table>
            <thead><tr><th>Dia</th><th>Entrada</th><th>Sortida</th><th>Diferència amb l'horari</th><th>Estat</th></tr></thead>
            <tbody>
              <tr v-for="d in ratxaOberta.dies" :key="d.id">
                <td>{{ dataCurta(d.dia) }}</td>
                <td>{{ d.entrada }}</td>
                <td>{{ d.sortida }}</td>
                <td class="text-small">{{ diferenciaRatxa(d) }}</td>
                <td><span class="badge" :class="statusBadge(d.estat)">{{ etiqueta('fitxatge', d.estat) }}</span></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- El que cal revisar d'un fitxatge i d'on surten els minuts -->
    <div v-if="revisio" class="modal-overlay" @click.self="revisio = null">
      <div class="modal" style="max-width:560px;">
        <div class="modal-header">
          <h3 class="modal-title">🔎 {{ getUserName(revisio.user_id) }} · {{ dataCurta(String(revisio.date).slice(0, 10)) }}</h3>
          <button type="button" class="icon-btn" aria-label="Tancar" @click="revisio = null">✕</button>
        </div>
        <template v-if="nombreAvisos(revisio)">
          <ul class="wl-revisio-avisos">
            <li v-for="a in avisos(revisio)" :key="a.text">
              <span :class="'wl-avis-' + a.to">{{ a.text }}</span>
              <small v-if="a.ajuda">{{ a.ajuda }}</small>
            </li>
            <li v-if="motiuExtra(revisio)">
              <span class="wl-avis-groc">{{ etiqueta('noAuto', revisio.motiu_no_auto) }}</span>
              <small>Per això no s'ha aprovat sol.</small>
            </li>
          </ul>
        </template>
        <p v-if="carregantDesglos" class="text-small text-muted">Carregant el compte de minuts…</p>
        <template v-if="desglos">
        <h4 class="wl-revisio-titol">D'on surten els minuts</h4>
        <p v-if="desglos.sense_horari" class="text-small text-muted">Aquell dia no té horari: es compara amb una jornada de 8 h.</p>
        <div class="table-container">
          <table class="wl-desglos">
            <thead><tr><th></th><th>Horari</th><th>Fitxat</th><th>Diferència</th></tr></thead>
            <tbody>
              <tr v-for="f in filesDesglos" :key="f.nom">
                <th>{{ f.nom }}</th><td>{{ f.horari }}</td><td>{{ f.fitxat }}</td><td>{{ f.diferencia }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="wl-desglos-resum">{{ resumDesglos }}</p>
        <ul class="wl-desglos-llista">
          <li v-if="desglos.horari.length > 1">Torn partit: {{ desglos.horari.join(' i ') }}.</li>
          <li v-if="desglos.fora_zona_descomptats_min">Fora de zona, no compten: <strong>{{ fmtDurada(desglos.fora_zona_descomptats_min) }}</strong></li>
          <li v-if="desglos.bossa_min && !desglos.bossa">La bossa de minuts n'ha recollit: <strong>{{ fmtMin(desglos.bossa_min) }}</strong></li>
          <li v-if="desglos.autoritzats_min">Temps de més ja acceptat: <strong>{{ fmtDurada(desglos.autoritzats_min) }}</strong></li>
          <li v-if="desglos.denegats_min">Temps denegat: <strong>{{ fmtDurada(desglos.denegats_min) }}</strong></li>
          <li>Temps de més per decidir: <strong>{{ desglos.per_decidir_min ? fmtDurada(desglos.per_decidir_min) : 'cap' }}</strong></li>
        </ul>
        <div v-if="desglos.bossa" class="wl-bossa">
          <div class="wl-bossa-cap">
            <strong>⏱ Bossa de minuts</strong>
            <span>Ara: <strong>{{ fmtMin(desglos.bossa.saldo_ara) }}</strong> <span class="text-muted">(límit ±{{ desglos.bossa.tope }} min)</span></span>
          </div>
          <div class="text-small">Aquest dia: {{ desglos.bossa.aquest_dia ? fmtMin(desglos.bossa.aquest_dia) : 'no ha mogut res' }}</div>
          <table v-if="desglos.bossa.moviments.length" class="wl-desglos">
            <thead><tr><th>Últims moviments</th><th>Minuts</th><th>Saldo</th></tr></thead>
            <tbody>
              <tr v-for="(m, i) in desglos.bossa.moviments" :key="i">
                <td>{{ dataCurta(m.dia) }}<span v-if="m.ajust" class="text-muted"> · ajust de RRHH</span></td>
                <td>{{ fmtMin(m.minuts) }}</td>
                <td>{{ fmtMin(m.saldo) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        </template>
      </div>
    </div>

    <div v-if="showRejectModal" class="modal-overlay" @click.self="showRejectModal = false">
      <div class="modal">
        <div class="modal-header">
          <h3 class="modal-title">{{ t('reject') }}</h3>
          <button class="icon-btn" @click="showRejectModal = false">✕</button>
        </div>
        <div class="form-group">
          <label class="form-label">{{ t('rejection_reason') }}</label>
          <FrasesRapides clau="rebuig_fitxatge" v-model="rejectReason" />
          <textarea class="form-textarea" v-model="rejectReason" required></textarea>
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline" @click="showRejectModal = false">{{ t('cancel') }}</button>
          <button class="btn btn-danger" @click="confirmReject">{{ t('reject') }}</button>
        </div>
      </div>
    </div>

    <!-- Saldos de minuts: llista per persona i la decisió de RRHH/admin (compensar, ajustar o tancar a zero). -->
    <div v-if="saldos" class="modal-overlay" @click.self="tancaSaldos">
      <div class="modal" style="max-width:680px;">
        <div class="modal-header">
          <h3 class="modal-title">⏱ {{ detallSaldo ? detallSaldo.nom : 'Saldos de minuts' }}</h3>
          <button class="icon-btn" @click="tancaSaldos">✕</button>
        </div>

        <template v-if="!detallSaldo">
          <p class="text-small text-muted">El saldo no caduca sol: a final de mes RRHH o admin decideix què se'n fa (compensar-lo en temps, ajustar-lo o tancar-lo a zero).</p>
          <label class="text-small" style="display:flex;align-items:center;gap:6px;margin:8px 0;">Mostra només els que passen de
            <input class="form-input" type="number" min="0" max="60" v-model.number="minSaldo" style="width:70px;" @change="obreSaldos" /> min (en positiu o negatiu)
          </label>
          <div v-if="!saldos.persones.length" class="text-muted" style="padding:16px 0;">Ningú té saldo amb aquest filtre.</div>
          <div v-else class="table-container">
            <table>
              <thead><tr><th>Persona</th><th>Saldo</th><th>Últim dia</th><th></th></tr></thead>
              <tbody>
                <tr v-for="p in saldos.persones" :key="p.user_id">
                  <td>{{ p.nom }}</td>
                  <td><strong :style="{ color: p.saldo < 0 ? 'var(--color-danger)' : 'var(--color-success)' }">{{ fmtMin(p.saldo) }}</strong>
                    <span v-if="Math.abs(p.saldo) >= saldos.tope" class="text-small text-muted"> (al tope)</span></td>
                  <td class="text-small">{{ dataCurta(p.ultim_dia) }}</td>
                  <td><button class="btn btn-outline btn-sm" @click="veuSaldo(p)">Veure i decidir</button></td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>

        <template v-else>
          <button type="button" class="btn btn-outline btn-sm" @click="detallSaldo = null">← Tornar a la llista</button>
          <p style="margin:10px 0 4px;">Saldo actual:
            <strong :style="{ color: detallSaldo.saldo < 0 ? 'var(--color-danger)' : 'var(--color-success)' }">{{ fmtMin(detallSaldo.saldo) }}</strong>
            <span class="text-small text-muted"> (tope ±{{ detallSaldo.tope }} min)</span></p>
          <div class="table-container" style="max-height:240px;overflow:auto;">
            <table>
              <thead><tr><th>Dia</th><th>Entrada</th><th>Sortida</th><th>Entra al saldo</th><th>Saldo</th></tr></thead>
              <tbody>
                <tr v-for="a in detallSaldo.apunts" :key="a.date + '-' + a.saldo_despres + '-' + (a.work_log_id || 'a')">
                  <td class="text-small">{{ dataCurta(a.date) }}</td>
                  <template v-if="a.tipus === 'ajust'"><td colspan="2" class="text-small">{{ a.nota }}</td></template>
                  <template v-else><td class="text-small">{{ fmtMin(a.entrada_delta) }}</td><td class="text-small">{{ fmtMin(a.sortida_delta) }}</td></template>
                  <td class="text-small">{{ fmtMin(a.delta_aplicat) }}<span v-if="a.excedent" class="text-muted"> ({{ Math.abs(a.excedent) }} fora del tope)</span></td>
                  <td><strong>{{ fmtMin(a.saldo_despres) }}</strong></td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-if="authStore.canManageStaff" class="wl-auto-form" style="margin-top:12px;">
            <label style="flex-basis:100%;">Decisió:
              <select class="form-select" v-model="formAjust.decisio">
                <option value="compensat">Compensat en temps (el saldo queda a zero)</option>
                <option value="zero">Tancar a zero sense compensar</option>
                <option value="ajustat">Ajustar un nombre de minuts</option>
              </select>
            </label>
            <label v-if="formAjust.decisio === 'ajustat'">Minuts (+ o −):
              <input class="form-input" type="number" min="-60" max="60" v-model.number="formAjust.minuts" style="width:80px;" />
            </label>
            <label style="flex-basis:100%;">Motiu (obligatori, queda escrit):
              <input class="form-input" type="text" maxlength="400" v-model="formAjust.nota" style="width:100%;" placeholder="Ex.: compensats el divendres 30/10 sortint 12 min abans" />
            </label>
            <button type="button" class="btn btn-primary btn-sm" :disabled="enviantAjust || formAjust.nota.trim().length < 5 || (formAjust.decisio !== 'ajustat' && detallSaldo.saldo === 0)" @click="enviaAjust">
              {{ enviantAjust ? 'Desant…' : 'Desar la decisió' }}
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
import FrasesRapides from '../components/FrasesRapides.vue'
import SelectorPersona from '../components/SelectorPersona.vue'
import { MOTIUS_TEMPS_EXTRA } from '../utils/etiquetes'
import { confirma, demana } from '../utils/dialegs'
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { zonaDesconeguda, esForaZona } from '../utils/compliment'
import { useAuthStore } from '../stores/auth'
import { useWorkLogStore } from '../stores/workLog'
import { db } from '../services/db'
import api, { apiFetchRaw } from '../services/apiClient'
import { i18n } from '../i18n'
import { formatHM } from '../utils/formatHours'
import { diaLocal } from '../utils/diaLocal'
import { etiqueta } from '../utils/etiquetes'
import { avisa } from '../utils/avisos'
import { sortidaAltreDia } from '../utils/sortidaAltreDia'
import { useEstatUrl, idOText } from '../composables/useEstatUrl'

const authStore = useAuthStore()
const workLogStore = useWorkLogStore()
const router = useRouter()
const t = (key) => i18n.t(key)

function viewDetail(logId) {
  router.push({ name: 'work-log-detail', params: { id: logId } })
}

const now = new Date()
const selectedMonth = ref(`${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`)
const selectedUser = ref('all')
useEstatUrl('mes', selectedMonth)
useEstatUrl('persona', selectedUser, idOText)
const showRejectModal = ref(false)
const rejectReason = ref('')
const rejectLogId = ref(null)

const workers = ref([])
const users = ref([])

async function fetchData() {
  try {
    const allUsers = await db.getUsers()
    users.value = allUsers
    workers.value = allUsers.filter(u => u.role === 'worker')
    workLogStore.mes = selectedMonth.value
    await workLogStore.loadLogs()
  } catch (e) {
    console.error(e)
  }
}

onMounted(fetchData)

// Pendents per mes (tots els mesos): per saber on són sense haver d'anar obrint mes a mes.
const pendentsPerMes = ref({})
async function carregaPendents() {
  if (!authStore.isStaff) return
  try {
    const r = await api.get('/v1/work-logs/pendents-per-mes')
    pendentsPerMes.value = Object.fromEntries((Array.isArray(r) ? r : []).map(x => [x.mes, Number(x.n) || 0]))
  } catch (e) { pendentsPerMes.value = {} }
}
onMounted(carregaPendents)
// Després d'aprovar o rebutjar, la llista es torna a carregar: els recomptes també.
watch(() => workLogStore.logs, carregaPendents)
const nomMes = (mes) => {
  const [a, m] = String(mes).split('-').map(Number)
  return new Date(a, m - 1, 1).toLocaleDateString(i18n.locale === 'ca' ? 'ca-ES' : 'es-ES', { month: 'long', year: 'numeric' })
}
const altresMesosPendents = computed(() => Object.entries(pendentsPerMes.value)
  .filter(([mes, n]) => n > 0 && mes !== selectedMonth.value)
  .sort((a, b) => b[0].localeCompare(a[0]))
  .map(([mes, n]) => { const l = nomMes(mes); return { mes, n, label: l.charAt(0).toUpperCase() + l.slice(1) } }))
function anarAPendents(mes) {
  selectedMonth.value = mes
  vista.value = 'perrevisar'
}
// Cada mes es demana sencer a l'API (abans es filtrava sobre els 500 últims i els mesos vells sortien buits).
watch(selectedMonth, (m) => { workLogStore.mes = m; workLogStore.loadLogs() })
onUnmounted(() => { workLogStore.mes = null })

const months = computed(() => {
  const result = []
  for (let i = 0; i < 12; i++) {
    const d = new Date(now.getFullYear(), now.getMonth() - i, 1)
    result.push({
      value: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`,
      label: d.toLocaleDateString(i18n.locale === 'ca' ? 'ca-ES' : 'es-ES', { month: 'long', year: 'numeric' })
    })
  }
  // Mesos més antics amb pendents (o el que ve a la URL): també s'han de poder triar.
  for (const mes of [...Object.keys(pendentsPerMes.value), selectedMonth.value]) {
    if (/^\d{4}-\d{2}$/.test(mes) && !result.some(r => r.value === mes)) result.push({ value: mes, label: nomMes(mes) })
  }
  return result.sort((a, b) => b.value.localeCompare(a.value))
})


// Fora de zona = alguna verificació d'ubicació fallida o hores descomptades per zona.
// Es treballa amb el booleà i la DISTÀNCIA que ja viatgen al llistat; les coordenades
// no hi són mai (minimització, EIPD §6.3) — igual que a la revisió de marques de domi.
const diaDe = l => String(l.date).slice(0, 10)
// Dia d'avui al rellotge del navegador (AAAA-MM-DD), com el text de work_logs.date.
function avui() {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function distanciaTxt(l) {
  if (!esForaZona(l)) return ''
  const d = Math.max(Number(l.start_location_distance || 0), Number(l.end_location_distance || 0))
  if (!d) return ''
  return d >= 1000 ? (d / 1000).toFixed(1).replace('.', ',') + ' km de la zona' : Math.round(d) + ' m de la zona'
}

// Té trossos fora de zona encara per resoldre? (un fitxatge rebutjat o ja resolt no es marca)
function teForaZona(l) {
  if (l.status === 'rejected') return false
  if (zonaDesconeguda(l)) return false
  if (Number(l.trams_fora_zona_pendents || 0) > 0) return true
  return l.status === 'pending' && !!l.end_time && esForaZona(l)
}

// Hores fetes fora de l'horari amb el tram encara pendent (no sumen a l'efectiu).
function horesForaHorari(l) {
  return Number(l.minuts_fora_horari_pendents || 0) / 60
}

// El motiu de «per què no s'ha aprovat sol» que ja diu la llista d'avisos de la mateixa fila: no es torna a escriure.
function motiuRepetit(l) {
  const m = l.motiu_no_auto
  if (m === "temps fora d'horari") return horesForaHorari(l) > 0
  if (m === 'hores extra') return Number(l.extra_hours_unauthorized || 0) > 0
  if (m === 'hores extra o fora de zona') return Number(l.extra_hours_unauthorized || 0) > 0 || Number(l.hours_out_of_area || 0) > 0
  return false
}

// El que gestió ha de mirar d'un fitxatge, en llenguatge clar.
function avisos(l) {
  const a = []
  // Un fitxatge rebutjat ja està resolt: no queda res per revisar (ni hores de més, ni fora d'horari, ni fora de zona).
  if (l.status === 'rejected') return a
  if (authStore.isStaff && Number(l.retard_min || 0) > 0) {
    a.push({ text: `Entra ${formatHM(l.retard_min / 60)} tard`, to: 'vermell', ajuda: 'Més de 15 minuts de retard respecte del seu horari' })
  }
  if (Number(l.extra_hours_unauthorized || 0) > 0) {
    a.push({ text: `${formatHM(l.extra_hours_unauthorized)} de més`, to: 'groc', ajuda: "Hores per sobre de la jornada que encara no s'han autoritzat" })
  }
  if (horesForaHorari(l) > 0) {
    a.push({ text: `${formatHM(horesForaHorari(l))} fora d'horari`, to: 'groc', ajuda: "Temps fet fora de l'horari del servei: compta quan s'aprova el fitxatge" })
  }
  if (l.ubicacio_causa === 'denegat' && l.status === 'pending' && l.end_time) {
    a.push({ text: "🚫 Permís d'ubicació denegat", to: 'vermell', ajuda: "La persona té denegat el permís de ubicació al dispositiu. Truca-li i anota-ho al detall (Seguiment)." })
  } else if (l.ubicacio_causa === 'senyal' && l.status === 'pending' && l.end_time) {
    a.push({ text: '📡 Ubicació apagada o sense senyal', to: 'groc', ajuda: "Permís concedit, però el dispositiu no ha donat posició (ubicació apagada, sense senyal o error)." })
  } else if (zonaDesconeguda(l) && l.status === 'pending' && l.end_time) {
    a.push({ text: '📍 Sense ubicació', to: 'neutre', ajuda: "S'ha fitxat sense GPS: no es pot saber si era a la zona. Revisa el motiu que ha escrit." })
  }
  // Fitxar fora de la zona: es diu clarament a la fila (i la fila es pinta rogenca) mentre no es revisi.
  if (!(Number(l.hours_out_of_area || 0) > 0) && teForaZona(l)) {
    const m = Number(l.minuts_fora_zona_pendents || 0)
    a.push({ text: m > 0 ? `Ha fitxat fora de la seva zona (${formatHM(m / 60)})` : 'Ha fitxat fora de la seva zona', to: 'vermell',
      ajuda: "Part del fitxatge és fora de la zona assignada: compta quan s'aprova el fitxatge" })
  }
  if (Number(l.hours_out_of_area || 0) > 0) {
    a.push({ text: `${formatHM(l.hours_out_of_area)} fora de zona (no compten)`, to: 'vermell', ajuda: "Temps fitxat lluny de la zona assignada; es descompta" })
  }
  return a
}

// Acceptar les hores de més d'un fitxatge: s'aplica qualsevol autorització d'aquell dia que ja hi hagués
// i el que falti s'autoritza ara (mateixes regles i topalls que una petició).
const acceptant = ref(null)
async function acceptaHoresDeMes(log) {
  const nom = getUserName(log.user_id)
  const motiu = await demana(`Acceptar ${formatHM(log.extra_hours_unauthorized)} de més de ${nom} el ${formatDate(log.date)}?
Motiu (opcional): p. ex. ha cobert el torn d'una companya.`, { obligatori: false })
  if (motiu === null) return
  acceptant.value = log.id
  try {
    const r = await api.post(`/v1/work-logs/${log.id}/accepta-hores-de-mes`, { motiu: motiu.trim() || null })
    avisa(`✅ ${formatHM(r.aplicades || 0)} de més acceptades${r.pendents > 0 ? ` (en queden ${formatHM(r.pendents)} sense autoritzar)` : ''}.`)
    await workLogStore.loadLogs()
  } catch (e) {
    avisa(e?.message || "No s'han pogut acceptar.", 'error')
  } finally {
    acceptant.value = null
  }
}

// Aprovar el fitxatge i resoldre'n el temps de més d'un sol cop.
async function aprovaAmbExtra(log, extra) {
  let motiu = null
  if (extra === 'denega') {
    motiu = await demanaMotiuSenseExtra(`Aprovar el fitxatge de ${getUserName(log.user_id)} del ${formatDate(log.date)} sense ${formatHM(log.extra_hours_unauthorized)} de més?`)
    if (motiu === null) return
  }
  acceptant.value = log.id
  try {
    const r = await api.post('/v1/work-logs/aprova-seleccionats', { ids: [log.id], extra, motiu: motiu?.trim() || null })
    if (r?.no_aprovats?.length) avisa(`No s'ha aprovat: ${textNoAprovats(r)}`, 'error')
    await workLogStore.loadLogs()
  } catch (e) {
    avisa(e?.message || "No s'ha pogut aprovar.", 'error')
  } finally {
    acceptant.value = null
  }
}

// Denegar les hores de més: deixen de ser pendents (queda constància a l'historial del fitxatge).
async function denegaHoresDeMes(log) {
  const nom = getUserName(log.user_id)
  const motiu = await demana(`Denegar ${formatHM(log.extra_hours_unauthorized)} de més de ${nom} el ${formatDate(log.date)}?
Aquest temps no comptarà. Escriu el motiu (obligatori, mínim 10 caràcters): la persona el podrà llegir.`, { obligatori: true, minim: 10 })
  if (motiu === null) return
  acceptant.value = log.id
  try {
    await api.post(`/v1/work-logs/${log.id}/denega-hores-de-mes`, { motiu: motiu.trim() })
    avisa('✖ Hores de més denegades.')
    await workLogStore.loadLogs()
  } catch (e) {
    avisa(e?.message || "No s'han pogut denegar.", 'error')
  } finally {
    acceptant.value = null
  }
}

// Més de 14 h: gairebé sempre una sortida que no es va fitxar a temps (molts venen de l'app antiga).
function esLlarg(l) {
  return l.start_time && l.end_time && (new Date(l.end_time) - new Date(l.start_time)) > 14 * 3600 * 1000
}

// ── Avís: persones que porten 3 fitxatges seguits fora d'horari, de més o de menys (només RRHH i admin) ──
const avisosMarge = ref([])
// Llista del panell: els més llargs primer. «De menys» = falta temps (entra tard, surt abans); «de més» = en sobra.
const avisosMargeOrdenats = computed(() => [...avisosMarge.value].sort((x, y) => y.dies - x.dies))
const menysDe = (a) => (a.entrades_tard || 0) + (a.sortides_abans || 0)
const mesDe = (a) => (a.entrades_aviat || 0) + (a.sortides_tard || 0)
const detall = (parts) => parts.filter(([n]) => n > 0).map(([n, t]) => `${n} ${t}`).join(' · ')
async function carregaAvisosMarge() {
  if (!authStore.canManageStaff) return
  try { avisosMarge.value = await api.get('/v1/avisos-marge') } catch { avisosMarge.value = [] }
  try { const r = await api.get('/v1/avisos-marge/marques'); marquesRatxa.value = { ids: r?.ids || [], rangs: r?.rangs || {} } } catch { marquesRatxa.value = { ids: [], rangs: {} } }
}
onMounted(carregaAvisosMarge)
// Tots els fitxatges que formen part d'una ratxa (també els ja aprovats i encara que la persona ja no tingui avís):
// són els de la vista «fora d'horari seguit» i els que porten la marca a la llista.
const marquesRatxa = ref({ ids: [], rangs: {} })
const idsMarge = computed(() => new Set(marquesRatxa.value.ids))
// D'on surten els minuts: l'horari del dia contra el que s'ha fitxat (el calcula el servidor).
const desglos = ref(null)
const revisio = ref(null)
const carregantDesglos = ref(false)
// El motiu de no haver-se aprovat sol, quan no és ja un dels avisos de la llista.
const motiuExtra = (log) => log.status === 'pending' && !!log.end_time && !!log.motiu_no_auto && !extraPerDecidir(log) && !motiuRepetit(log)
const nombreAvisos = (log) => avisos(log).length + (motiuExtra(log) ? 1 : 0)
const etiquetesFila = (log) => {
  const e = avisos(log).map(({ text, to }) => ({ text, to }))
  // Si la fila ja diu que és fora de zona, el motiu «… fora de zona» no es repeteix.
  if (motiuExtra(log) && !(/fora de zona/.test(log.motiu_no_auto) && e.some((x) => /fora de (la seva )?zona/.test(x.text)))) e.push({ text: log.motiu_no_auto.charAt(0).toUpperCase() + log.motiu_no_auto.slice(1), to: 'neutre' })
  if (!log.end_time && log.status === 'pending') e.unshift(jornadaOberta(log))
  return e
}
// Sense hora de sortida: la jornada d'avui encara és oberta; la d'un dia passat se n'ha quedat sense.
const jornadaOberta = (log) => String(log.date).slice(0, 10) < diaLocal(new Date().toISOString())
  ? { text: 'Sense sortida', to: 'vermell' }
  : { text: 'En curs', to: 'neutre' }
async function obreRevisio(log) {
  revisio.value = log
  desglos.value = null
  if (!authStore.isStaff || !log.end_time) return
  carregantDesglos.value = true
  try {
    const d = await api.get(`/v1/work-logs/${log.id}/desglos`)
    if (revisio.value === log) desglos.value = d
  } catch (e) {
    if (revisio.value === log) alert(e?.message || "No s'ha pogut carregar el desglossament.")
  } finally {
    if (revisio.value === log) carregantDesglos.value = false
  }
}
const fmtDurada = (min) => formatHM(Math.abs(min) / 60)
const filesDesglos = computed(() => {
  const d = desglos.value
  if (!d) return []
  const quan = (min, mes, menys) => (min === null ? '—' : min === 0 ? 'a l\'hora' : `${fmtDurada(min)} ${min > 0 ? mes : menys}`)
  const dif = d.diferencia_min
  return [
    { nom: 'Entrada', horari: d.entrada.horari || '—', fitxat: d.entrada.fitxat, diferencia: quan(d.entrada.minuts, 'abans', 'tard') },
    { nom: 'Sortida', horari: d.sortida.horari || '—', fitxat: d.sortida.fitxat, diferencia: quan(d.sortida.minuts, 'després', 'abans') },
    { nom: 'Total', horari: fmtDurada(d.jornada_min), fitxat: fmtDurada(d.fitxat_min), diferencia: dif === 0 ? 'just' : `${fmtDurada(dif)} de ${dif > 0 ? 'més' : 'menys'}` },
  ]
})
const resumDesglos = computed(() => {
  const d = desglos.value
  if (!d) return ''
  const e = d.entrada.minuts, s = d.sortida.minuts, dif = d.diferencia_min
  const parts = []
  if (e) parts.push(`entra ${fmtDurada(e)} ${e > 0 ? 'abans' : 'tard'}`)
  if (s) parts.push(`surt ${fmtDurada(s)} ${s > 0 ? 'després' : 'abans'}`)
  const total = dif === 0 ? 'fa just la seva jornada' : `fa ${fmtDurada(dif)} de ${dif > 0 ? 'més' : 'menys'}`
  const text = parts.length ? `${parts.join(' i ')}: en total, ${total}.` : `En total, ${total}.`
  return text.charAt(0).toUpperCase() + text.slice(1)
})

const ratxaOberta = ref(null)
async function obreRatxa(log) {
  try {
    ratxaOberta.value = await api.get(`/v1/avisos-marge/ratxa/${log.id}`)
  } catch (e) {
    alert(e?.message || "No s'ha pogut carregar la ratxa.")
  }
}
// «Entra 21 min tard · Surt 7 min abans»: el que va passar aquell dia respecte de l'horari.
function diferenciaRatxa(d) {
  const p = []
  if (d.tard > 0) p.push(`Entra ${d.tard} min tard`)
  if (d.aviat > 0) p.push(`Entra ${d.aviat} min abans`)
  if (d.abans > 0) p.push(`Surt ${d.abans} min abans`)
  if (d.despres > 0) p.push(`Surt ${d.despres} min més tard`)
  return p.join(' · ') || '—'
}
const rangRatxa = (id) => { const r = marquesRatxa.value.rangs?.[id]; return r ? `${dataCurta(r[0])}–${dataCurta(r[1])}` : '' }
async function descartaAvisMarge(a) {
  if (!await confirma(`Descartar l'avís de ${a.nom}? Només tornarà a sortir si comença una ratxa nova.`)) return
  try {
    await api.post(`/v1/avisos-marge/${a.user_id}/descarta`, { inici: a.inici })
    await carregaAvisosMarge()
  } catch (e) {
    alert(e?.message || "No s'ha pogut descartar.")
  }
}
const dataCurta = d => String(d).slice(0, 10).split('-').reverse().slice(0, 2).join('/')

// Gestió entra directament al que cal revisar: pendents ja tancats (els «En curs» encara no es poden aprovar).
const vista = ref(authStore.isStaff ? 'perrevisar' : 'tots')
useEstatUrl('vista', vista)
const filtres = [
  { clau: 'tots', nom: 'Tots', icona: '📋', to: 'neutre', fn: () => true },
  { clau: 'encurs', nom: 'Treballant ara', icona: '🟢', to: 'neutre', fn: l => !l.end_time && diaDe(l) === avui() },  // Qui és treballant ara (va entrar avui) i qui es va deixar la sortida un altre dia, per separat.
  { clau: 'perrevisar', nom: 'Per revisar', icona: '👀', to: 'groc', fn: l => l.status === 'pending' && !!l.end_time },
  { clau: 'marge', nom: "Fora d'horari seguit", icona: '⏰', to: 'taronja', fn: l => idsMarge.value.has(l.id) },
  { clau: 'permisdenegat', nom: "Permís d'ubicació denegat", icona: '🚫', to: 'vermell', fn: l => l.ubicacio_causa === 'denegat' },
  { clau: 'senseubicacio', nom: 'Sense ubicació (sense GPS)', icona: '📍', to: 'neutre', fn: l => l.status !== 'rejected' && zonaDesconeguda(l) && !!l.end_time },
  { clau: 'forazona', nom: 'Fora de zona', icona: '📍', to: 'vermell', fn: l => l.status !== 'rejected' && esForaZona(l) },
  { clau: 'forahorari', nom: "Fora d'horari per revisar", icona: '🕘', to: 'taronja', fn: l => l.status !== 'rejected' && horesForaHorari(l) > 0 },
  { clau: 'extra', nom: 'Hores extra sense aprovar', icona: '⏱', to: 'taronja', fn: l => Number(l.extra_hours_unauthorized || 0) > 0 && l.status !== 'rejected' },
  { clau: 'sensesortida', nom: "Sense sortida d'altres dies", icona: '🕒', to: 'taronja', fn: l => l.status !== 'rejected' && !l.end_time && diaDe(l) < avui() && !l.declaracio_sortida },
  { clau: 'sortidadeclarada', nom: 'Sortida declarada per aplicar', icona: '📝', to: 'taronja', fn: l => l.status !== 'rejected' && !l.end_time && diaDe(l) < avui() && !!l.declaracio_sortida },
  { clau: 'tard', nom: 'Tard +15 min', icona: '⏰', to: 'vermell', fn: l => l.status !== 'rejected' && Number(l.retard_min || 0) > 0 },
  { clau: 'llargs', nom: 'Més de 14 h', icona: '⚠️', to: 'vermell', fn: l => l.status !== 'rejected' && esLlarg(l) },
  { clau: 'aprovats', nom: 'Aprovats', icona: '✅', to: 'verd', fn: l => l.status === 'approved' },
  { clau: 'rebutjats', nom: 'Rebutjats', icona: '❌', to: 'neutre', fn: l => l.status === 'rejected' },
]

// Mes i persona: la base sobre la qual compten i filtren les vistes.
const logsDelMes = computed(() => {
  let logs = workLogStore.logs.filter(l => l.date && l.date.substring(0, 7) === selectedMonth.value)
  if (authStore.isStaff && selectedUser.value !== 'all') {
    logs = logs.filter(l => l.user_id == selectedUser.value)
  }
  if (authStore.isWorker) {
    logs = logs.filter(l => l.user_id === authStore.userId)
  }
  return logs
})

// ── Aprovació conjunta ──
// Mode triat pel gestor (es recorda en aquest navegador): «auto» = «Aprovar els correctes»;
// «manual» = caselles i «Aprovar seleccionats». Sense configuració d'aprovació, sempre manual.
const CLAU_MODE = 'wl-mode-aprovar'
const modeAprovar = ref((() => { try { return localStorage.getItem(CLAU_MODE) === 'manual' ? 'manual' : 'auto' } catch { return 'auto' } })())
watch(modeAprovar, m => {
  seleccionats.value = []
  try { localStorage.setItem(CLAU_MODE, m) } catch { /* sense emmagatzematge: només aquesta visita */ }
})
// Les caselles hi són sempre: amb la selecció es pot aprovar, rebutjar o tornar a revisar.
const ambCaselles = computed(() => authStore.isStaff)
const seleccionats = ref([])
const aprovant = ref(false)
// Pendents: aprovar o rebutjar. Resolts: tornar a revisar (només RRHH i admin, com el botó de cada fila).
const seleccionable = (l) => l.status === 'pending' || authStore.canManageStaff
const pendentsVisibles = computed(() => filteredLogs.value.filter(seleccionable).map(l => l.id))
const estatDe = (id) => workLogStore.logs.find(l => l.id === id)?.status
const selPendents = computed(() => seleccionats.value.filter(id => estatDe(id) === 'pending'))
const selResolts = computed(() => seleccionats.value.filter(id => estatDe(id) && estatDe(id) !== 'pending'))
const totsSeleccionats = computed(() => pendentsVisibles.value.length > 0 && pendentsVisibles.value.every(id => seleccionats.value.includes(id)))
function seleccionaTots(marcat) {
  seleccionats.value = marcat ? [...pendentsVisibles.value] : []
}
// Canviar de mes, persona o vista buida la selecció: no s'han d'aprovar fitxatges que ja no es veuen.
watch([selectedMonth, selectedUser, vista], () => { seleccionats.value = [] })
// Hores de més pendents que RRHH i admin resolen amb la mateixa decisió que el fitxatge.
const extraPerDecidir = (l) => authStore.canManageStaff && !!l.end_time && l.status !== 'rejected' && Number(l.extra_hours_unauthorized || 0) > 0
const selAmbExtra = computed(() => selPendents.value.filter(id => { const l = workLogStore.logs.find(x => x.id === id); return l && extraPerDecidir(l) }).length)
const MOTIU_SENSE_EXTRA = 'No calia fer aquest temps de més.'
const demanaMotiuSenseExtra = (que) => demana(`${que}
El temps de més no comptarà. Motiu (obligatori, mínim 10 caràcters): la persona el podrà llegir.`, { obligatori: true, minim: 10, valor: MOTIU_SENSE_EXTRA })
const textNoAprovats = (r) => [...new Set((r?.no_aprovats || []).map(x => x.motiu))].join(' ')

async function aprovaSeleccionats(extra = null) {
  const n = selPendents.value.length
  const quants = `${n} fitxatge${n === 1 ? '' : 's'}`
  let motiu = null
  if (extra === 'denega') {
    motiu = await demanaMotiuSenseExtra(`Aprovar ${quants} sense el temps de més?`)
    if (motiu === null) return
  } else {
    const avis = extra ? `\n${selAmbExtra.value} tenen temps de més, que també quedarà acceptat.` : ''
    if (!await confirma(`Aprovar ${quants}?${avis}`)) return
  }
  aprovant.value = true
  try {
    const r = await api.post('/v1/work-logs/aprova-seleccionats', { ids: selPendents.value, ...(extra ? { extra, motiu: motiu?.trim() || null } : {}) })
    seleccionats.value = []
    await workLogStore.loadLogs()
    if (r?.no_aprovats?.length) alert(`${r.aprovats} aprovats. ${r.no_aprovats.length} continuen pendents: ${textNoAprovats(r)}`)
    else if (r?.omesos) alert(`${r.aprovats} aprovats. ${r.omesos} ja no eren pendents i no s'han tocat.`)
  } catch (e) {
    alert(e?.message || "No s'han pogut aprovar.")
  } finally {
    aprovant.value = false
  }
}

async function rebutjaSeleccionats() {
  const n = selPendents.value.length
  const motiu = await demana(`Per què es rebutgen ${n} fitxatge${n === 1 ? '' : 's'}? (mínim 5 caràcters)
El motiu el veurà cada persona.`, { frases: 'rebuig_fitxatge' })
  if (motiu === null) return
  if (motiu.trim().length < 5) return alert("Cal un motiu d'almenys 5 caràcters.")
  aprovant.value = true
  try {
    const r = await api.post('/v1/work-logs/rebutja-seleccionats', { ids: selPendents.value, motiu: motiu.trim() })
    seleccionats.value = []
    await workLogStore.loadLogs()
    if (r?.omesos) alert(`${r.rebutjats} rebutjats. ${r.omesos} ja no eren pendents i no s'han tocat.`)
  } catch (e) {
    alert(e?.message || "No s'han pogut rebutjar.")
  } finally {
    aprovant.value = false
  }
}
async function reobreSeleccionats() {
  const n = selResolts.value.length
  const motiu = await demana(`Per què cal revisar de nou ${n} fitxatge${n === 1 ? '' : 's'}? (mínim 10 caràcters)
Quedarà registrat a la traçabilitat.`, { frases: 'revisar_de_nou' })
  if (motiu === null) return
  if (motiu.trim().length < 10) return alert("Cal un motiu d'almenys 10 caràcters.")
  aprovant.value = true
  try {
    await api.post('/v1/work-logs/reobre-seleccionats', { ids: selResolts.value, motiu: motiu.trim() })
    seleccionats.value = []
    await workLogStore.loadLogs()
  } catch (e) {
    alert(e?.message || "No s'han pogut tornar a revisar.")
  } finally {
    aprovant.value = false
  }
}

// ── «Aprovar tots els correctes» (la regla és la de l'aprovació automàtica, al servidor) ──
const pendentsTancats = computed(() => logsDelMes.value.filter(l => l.status === 'pending' && l.end_time).map(l => l.id))
// Els que de veres s'aprovarien: pendents tancats que el servidor diu que ho tenen tot bé (motiu_no_auto null, els
// que a la llista porten «✓ Tot quadra»). Si el servidor no envia aquest camp, es compta com abans.
const correctes = computed(() => {
  const tancats = logsDelMes.value.filter(l => l.status === 'pending' && l.end_time)
  if (!tancats.some(l => 'motiu_no_auto' in l)) return tancats.map(l => l.id)
  return tancats.filter(l => 'motiu_no_auto' in l && !l.motiu_no_auto).map(l => l.id)
})
const aprovantCorrectes = ref(false)
const confAuto = ref(null)
const potConfigurarAuto = computed(() => authStore.canManageStaff)
// Enllaç de la notificació «persones al límit del saldo»: obre directament els saldos del tope.
onMounted(async () => {
  if (!authStore.canManageStaff || router.currentRoute.value.query.saldos !== 'tope') return
  try {
    const conf = await api.get('/v1/saldo-minuts/config')
    minSaldo.value = Number(conf?.tope_minuts) || 15
    await obreSaldos()
  } catch (e) { /* si no hi ha saldo, no s'obre res */ }
})
onMounted(async () => {
  if (!authStore.isStaff) return
  try { confAuto.value = await api.get('/v1/aprovacio-automatica') } catch (e) { /* sense la ruta (servidor antic): no es mostra */ }
})
const editantAuto = ref(null)
function configuraAuto() {
  editantAuto.value = { enabled: confAuto.value.enabled, marge_minuts: confAuto.value.marge_minuts }
}
async function desaAuto() {
  try {
    confAuto.value = await api.put('/v1/aprovacio-automatica', { enabled: !!editantAuto.value.enabled, marge_minuts: Number(editantAuto.value.marge_minuts) || 0 })
    editantAuto.value = null
  } catch (e) {
    alert(e?.message || "No s'ha pogut desar.")
  }
}
// ── Saldo de minuts (RRHH i admin): configuració, saldos per persona i decisió ──
const confSaldo = ref(null)
const editantSaldo = ref(null)
const fmtMin = n => `${n > 0 ? '+' : ''}${n} min`
onMounted(async () => {
  if (!authStore.isStaff) return
  try { confSaldo.value = await api.get('/v1/saldo-minuts/config') } catch (e) { /* servidor sense saldo: no es mostra */ }
})
function configuraSaldo() {
  const c = confSaldo.value
  editantSaldo.value = { enabled: c.enabled, finestra_minuts: c.finestra_minuts, tope_minuts: c.tope_minuts, actiu_des: c.actiu_des ? String(c.actiu_des).slice(0, 10) : '' }
}
async function desaSaldo() {
  const e = editantSaldo.value
  try {
    confSaldo.value = await api.put('/v1/saldo-minuts/config', {
      enabled: !!e.enabled, finestra_minuts: Number(e.finestra_minuts), tope_minuts: Number(e.tope_minuts), actiu_des: e.actiu_des || null,
    })
    editantSaldo.value = null
  } catch (err) {
    alert(err?.message || "No s'ha pogut desar.")
  }
}
const obreMarge = ref(false)
const obreAjustos = ref(false)
const saldos = ref(null)
const minSaldo = ref(0)
const detallSaldo = ref(null)
const enviantAjust = ref(false)
const formAjust = ref({ decisio: 'compensat', minuts: 0, nota: '' })
async function obreSaldos() {
  try {
    saldos.value = await api.get(`/v1/saldo-minuts/persones?min=${Number(minSaldo.value) || 0}`)
  } catch (e) {
    alert(e?.message || "No s'han pogut carregar els saldos.")
  }
}
function tancaSaldos() { saldos.value = null; detallSaldo.value = null }
async function veuSaldo(p) {
  try {
    detallSaldo.value = await api.get(`/v1/saldo-minuts/persones/${p.user_id}`)
    formAjust.value = { decisio: 'compensat', minuts: 0, nota: '' }
  } catch (e) {
    alert(e?.message || "No s'ha pogut carregar la persona.")
  }
}
async function enviaAjust() {
  const d = detallSaldo.value
  const f = formAjust.value
  const text = f.decisio === 'ajustat' ? `ajustar ${fmtMin(Number(f.minuts) || 0)}` : (f.decisio === 'compensat' ? 'compensar-lo en temps (queda a zero)' : 'tancar-lo a zero sense compensar')
  if (!await confirma(`Vols ${text} el saldo de ${d.nom} (ara ${fmtMin(d.saldo)})? Queda escrit amb el teu nom i el motiu.`)) return
  enviantAjust.value = true
  try {
    await api.post(`/v1/saldo-minuts/persones/${d.user_id}/ajust`, {
      decisio: f.decisio, minuts: f.decisio === 'ajustat' ? Number(f.minuts) : null, nota: f.nota.trim(),
    })
    await veuSaldo({ user_id: d.user_id })
    await obreSaldos()
  } catch (e) {
    alert(e?.message || "No s'ha pogut desar la decisió.")
  } finally {
    enviantAjust.value = false
  }
}
async function aprovaCorrectes() {
  const n = correctes.value.length
  if (!await confirma(`Aprovar ${n} fitxatge${n === 1 ? '' : 's'} correcte${n === 1 ? '' : 's'} (horari, zona i hores bé)?`)) return
  aprovantCorrectes.value = true
  try {
    const r = await api.post('/v1/work-logs/aprova-correctes', { ids: correctes.value })
    await workLogStore.loadLogs()
    const motius = Object.entries(r?.motius || {}).map(([m, k]) => `· ${m}: ${k}`).join('\n')
    alert(`${r.aprovats} aprovats.` + (r.pendents ? `\n${r.pendents} es queden per revisar:\n${motius}` : ''))
  } catch (e) {
    alert(e?.message || "No s'han pogut aprovar.")
  } finally {
    aprovantCorrectes.value = false
  }
}

const exportant = ref(false)
async function exportaExcel() {
  exportant.value = true
  try {
    const q = new URLSearchParams({ mes: selectedMonth.value, vista: vista.value })
    if (selectedUser.value !== 'all') q.set('user_id', selectedUser.value)
    const resp = await apiFetchRaw(`/v1/work-logs/export?${q}`)
    if (!resp.ok) throw new Error()
    const a = document.createElement('a')
    a.href = URL.createObjectURL(await resp.blob())
    a.download = `registre_jornada_${selectedMonth.value}${vista.value !== 'tots' ? '_' + vista.value : ''}.xlsx`
    a.click()
    URL.revokeObjectURL(a.href)
  } catch (e) {
    alert("No s'ha pogut generar l'Excel.")
  } finally {
    exportant.value = false
  }
}

const fullant = ref(false)
// Full mensual d'una persona: PDF (s'obre per imprimir o desar) o Word, amb dues signatures.
async function fullMensual(format) {
  if (selectedUser.value === 'all') return
  fullant.value = true
  try {
    const q = new URLSearchParams({ mes: selectedMonth.value, user_id: selectedUser.value, format })
    const resp = await apiFetchRaw(`/v1/work-logs/full-mensual?${q}`)
    if (!resp.ok) throw new Error()
    const blob = await resp.blob()
    const url = URL.createObjectURL(blob)
    if (format === 'word') {
      const a = document.createElement('a')
      a.href = url
      a.download = `full_mensual_${selectedMonth.value}.doc`
      a.click()
      setTimeout(() => URL.revokeObjectURL(url), 5000)
    } else {
      window.open(url, '_blank')
    }
  } catch (e) {
    alert("No s'ha pogut generar el full mensual.")
  } finally {
    fullant.value = false
  }
}

// Pestanyes principals i motius (desplegable). Un motiu només surt si té files, o si és el que està triat.
const CLAUS_PRINCIPALS = ['perrevisar', 'aprovats', 'rebutjats', 'tots', 'tard']
const filtresPrincipals = computed(() => CLAUS_PRINCIPALS.map(c => filtres.find(f => f.clau === c)))
const vistaEsMotiu = computed(() => !CLAUS_PRINCIPALS.includes(vista.value))
const motiusVisibles = computed(() => filtres
  .filter(f => !CLAUS_PRINCIPALS.includes(f.clau) && (f.clau !== 'marge' || authStore.canManageStaff))
  .filter(f => (recomptes.value[f.clau] || 0) > 0 || f.clau === vista.value))
// Els motius (fora de zona, fora d'horari, hores extra, sense sortida, més de 14 h) només compten el que encara
// està PENDENT: un fitxatge aprovat o rebutjat ja està resolt i no torna a sumar al número. La fila continua
// sortint a la llista quan es tria el motiu (queda al seu lloc), però el comptador baixa.
// «Sense sortida» i «sortida declarada» no depenen de l'estat: un fitxatge aprovat sense sortida continua sense hores.
const MOTIUS_PENDENTS = ['forazona', 'forahorari', 'extra', 'llargs']
const recomptes = computed(() => Object.fromEntries(filtres.map(f => [f.clau,
  logsDelMes.value.filter(l => f.fn(l) && (!MOTIUS_PENDENTS.includes(f.clau) || l.status === 'pending')).length])))

// Ordenació per columna: un clic ordena, el segon inverteix. Per defecte, data més recent primer.
const columnes = [
  { clau: 'treballador', text: 'Persona' },
  { clau: 'data', text: 'Dia' },
  { clau: 'inici', text: 'Entrada' },
  { clau: 'fi', text: 'Sortida' },
  { clau: 'hores', text: 'Hores que compten' },
  { clau: 'extres', text: 'Què cal revisar' },
  { clau: 'estat', text: 'Estat' },
]
const ordre = ref({ col: 'data', dir: 'desc' })
function ordena(col) {
  ordre.value = ordre.value.col === col
    ? { col, dir: ordre.value.dir === 'asc' ? 'desc' : 'asc' }
    // Text i hores comencen per A→Z / menys→més; dates, per la més recent.
    : { col, dir: ['data'].includes(col) ? 'desc' : 'asc' }
}
// start_time/end_time arriben en hora de Madrid sense zona: l'hora es llegeix del text, no via Date.
const horaDe = (ts) => (ts ? String(ts).slice(11, 16) : null)
const ORDRE_ESTAT = { pending: 0, approved: 1, rejected: 2 }
const valorOrdre = {
  treballador: l => getUserName(l.user_id),
  data: l => String(l.date).slice(0, 10) + ' ' + (horaDe(l.start_time) || ''),
  inici: l => horaDe(l.start_time),
  fi: l => horaDe(l.end_time),
  hores: l => (l.end_time ? Number(l.effective_hours ?? l.total_hours_worked ?? 0) : null),
  // Ordena pel que la columna mostra (avisos): hores sense aprovar + fora d'horari + fora de zona. Les files sense
  // cap avís (la majoria, i les extres ja aprovades) són «buides» i queden sempre al final, ordenis com ordenis.
  extres: l => (avisos(l).length
    ? Number(l.extra_hours_unauthorized || 0) + horesForaHorari(l) + Number(l.hours_out_of_area || 0)
    : null),
  estat: l => ORDRE_ESTAT[l.status] ?? 9,
}

const filteredLogs = computed(() => {
  const f = filtres.find(x => x.clau === vista.value) || filtres[0]
  const { col, dir } = ordre.value
  const val = valorOrdre[col]
  const sign = dir === 'asc' ? 1 : -1
  return logsDelMes.value.filter(f.fn).sort((a, b) => {
    const va = val(a), vb = val(b)
    // Els buits (sense sortida, sense hores) sempre al final, ordenis com ordenis.
    if (va === null && vb !== null) return 1
    if (vb === null && va !== null) return -1
    const c = typeof va === 'string' ? va.localeCompare(vb, 'ca') : (va ?? 0) - (vb ?? 0)
    // Desempat: data més recent primer.
    return c !== 0 ? c * sign : String(b.date).localeCompare(String(a.date))
  })
})

// onMounted moved up

function approve(id) { workLogStore.approveLog(id) }

function openReject(id) {
  rejectLogId.value = id
  rejectReason.value = ''
  showRejectModal.value = true
}

function confirmReject() {
  if (rejectLogId.value && rejectReason.value) {
    workLogStore.rejectLog(rejectLogId.value, rejectReason.value)
    showRejectModal.value = false
  }
}

// «Revisar de nou»: el fitxatge torna a pendent; la decisió anterior i el motiu queden a la traçabilitat.
async function reobrir(log) {
  const motiu = await demana('Per què cal revisar de nou aquest fitxatge? (mínim 10 caràcters)\nQuedarà registrat a la traçabilitat.', { frases: 'revisar_de_nou' })
  if (motiu === null) return
  if (motiu.trim().length < 10) return alert("Cal un motiu d'almenys 10 caràcters.")
  try {
    await api.post(`/v1/work-logs/${log.id}/reobrir`, { motiu: motiu.trim() })
    await fetchData()
  } catch (e) {
    alert(e?.message || "No s'ha pogut reobrir el fitxatge.")
  }
}

function openModify(_log) { /* To be implemented: edit form */ }

function getUserName(id) { 
  return users.value.find(u => u.id === id)?.name || '—' 
}
function formatDate(d) { return new Date(d).toLocaleDateString(i18n.locale === 'ca' ? 'ca-ES' : 'es-ES', { weekday: 'short', day: 'numeric', month: 'short' }) }
function formatTime(d) { return new Date(d).toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' }) }
function statusBadge(s) { return { 'badge-pending': s === 'pending', 'badge-success': s === 'approved', 'badge-danger': s === 'rejected' } }
</script>

<style scoped>
.wl-eines { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 10px; }
.wl-ajustos-oberts { background: #eef3f8; }
.wl-bolet { display: inline-block; min-width: 18px; padding: 0 6px; margin-left: 4px; border-radius: 999px; background: #F5A524; color: #fff; font-size: .72rem; font-weight: 700; text-align: center; }
.wl-panell { margin-bottom: 12px; padding: 4px 14px 10px; border-radius: 12px; background: #f7f9fb; border: 1px solid #e1e6ec; }
.wl-ajust-fila { display: grid; grid-template-columns: 130px 1fr auto; gap: 12px; align-items: center; padding: 10px 0; border-top: 1px solid #e1e6ec; font-size: .86rem; }
.wl-ajust-fila:first-child { border-top: 0; }
.wl-ajust-titol { font-size: .74rem; text-transform: uppercase; letter-spacing: .04em; color: #5b6573; }
.wl-ajust-botons { display: flex; gap: 6px; flex-wrap: wrap; }
.wl-form-dins { padding: 4px 0 10px; border-top: 0; }
.wl-marge-llista { margin: 0 0 6px; padding-left: 18px; }
.wl-marge-llista li { margin: 4px 0; font-size: .85rem; }
@media (max-width: 700px) { .wl-ajust-fila { grid-template-columns: 1fr; gap: 6px; } }

/* Jornada tancada un altre dia (sortida oblidada): s'ha de veure d'un cop d'ull. */
.wl-marge { margin-bottom: 12px; padding: 10px 14px; border-radius: 12px; background: #FFF7E6; border: 1px solid #F5C77E; color: #7A4B00; font-size: .86rem; }
.wl-marge summary { cursor: pointer; }
.wl-marge[open] .wl-marge-obre { display: none; }
.wl-marge-obre { font-size: .8rem; text-decoration: underline; }
.wl-marge-taula { margin: 8px 0 4px; max-height: 420px; overflow: auto; border: 1px solid var(--color-border, #e2e8f0); border-radius: 12px; background: var(--color-surface, #fff); }
.wl-marge-taula table { width: 100%; border-collapse: collapse; font-size: .85rem; }
.wl-marge-taula th { position: sticky; top: 0; background: #f4f7fb; text-align: left; font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: #64748B; padding: 8px 12px; }
.wl-marge-taula td { padding: 8px 12px; border-top: 1px solid var(--color-border-light, #eef2f7); vertical-align: middle; }
.wl-marge-nom { font-weight: 600; }
.wl-marca-ratxa { font-size: .7rem; font-weight: 700; color: #b45309; margin-top: 2px; }
.wl-marge-acc { text-align: right; white-space: nowrap; }
.wl-marge-acc .btn + .btn { margin-left: 6px; }
.wl-marge-llegenda { display: flex; flex-wrap: wrap; gap: 6px 18px; padding: 8px 12px; font-size: .78rem; color: #475569; border-bottom: 1px solid var(--color-border-light, #eef2f7); }
.pt { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; }
.pt.menys, .wl-xip.menys { background: #fde8e6; } .pt.menys { background: #d9534f; }
.pt.mes, .wl-xip.mes { background: #e3eefb; } .pt.mes { background: #3d6fb6; }
.wl-xip { display: inline-block; min-width: 26px; text-align: center; padding: 2px 9px; border-radius: 999px; font-weight: 800; font-size: .8rem; margin-right: 8px; }
.wl-xip.menys { color: #b3352f; }
.wl-xip.mes { color: #2a5a9a; }
.wl-marge ul { margin: 6px 0 0; padding-left: 18px; display: flex; flex-direction: column; gap: 6px; }
.wl-marge li { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.sortida-altre-dia { margin-top: 3px; font-size: .74rem; font-weight: 700; color: var(--color-danger, #B3352F); white-space: nowrap; }
.wl-altres-mesos { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 12px; padding: 10px 14px; border-radius: 12px; background: #fff7e0; border: 1px solid #f0d58a; color: #6b5100; font-size: .86rem; }
.wl-mes-xip { border: 1px solid #e0c060; background: #fff; color: #6b5100; border-radius: 99px; padding: 3px 12px; cursor: pointer; font-size: .82rem; }
.wl-mes-xip:hover { background: #ffefb8; }
.wl-mes-xip strong { margin-left: 4px; background: #D9A400; color: #fff; border-radius: 99px; padding: 0 7px; font-size: .74rem; }
.wl-seleccio { position: sticky; top: 8px; z-index: 5; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 10px 14px; margin-bottom: 12px; border-radius: 12px; background: #E8F8F2; border: 1px solid #0DAF83; color: #0A5C46; font-size: .88rem; box-shadow: 0 4px 14px rgba(10, 92, 70, .12); }
.wl-auto-barra.apagada { background: #f4f5f7; border-color: #d5d9e0; color: #3b4252; }
.wl-auto-form { flex-basis: 100%; display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding-top: 8px; border-top: 1px solid rgba(0,0,0,.08); }
.wl-auto-form label { display: flex; align-items: center; gap: 6px; }
.wl-mode { display: inline-flex; border: 1px solid #9fdcc8; border-radius: 99px; overflow: hidden; background: #fff; }
.wl-mode button { border: 0; background: transparent; padding: 4px 12px; font-size: .8rem; font-weight: 600; color: #0A5C46; cursor: pointer; }
.wl-mode button.actiu { background: #0A5C46; color: #fff; }
.wl-auto-accions { display: flex; gap: 8px; flex-wrap: wrap; margin-left: auto; }
.wl-auto-barra { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 12px; padding: 10px 14px; border-radius: 12px; background: #E8F8F2; border: 1px solid #9fdcc8; color: #0A5C46; font-size: .86rem; }
.wl-nota { font-size: .72rem; color: var(--color-text-muted, #6b7280); margin-top: 2px; }
.wl-avis-groc { color: #b45309; }
.wl-avis-vermell { color: #b91c1c; }
.wl-avis-neutre { color: #475569; }
.wl-ok { font-size: .78rem; color: #15803d; }
.wl-revisar-boto { background: #FDF1CE; color: #7A4B00; border: 1px solid #F5C77E; border-radius: 999px; padding: 5px 12px; min-height: 32px; font-size: .76rem; font-weight: 700; white-space: nowrap; cursor: pointer; }
.wl-revisar-boto.resolt { background: #eef2f7; color: #4b5563; border-color: #d5dde8; }
.wl-revisio-avisos { list-style: none; margin: 0 0 14px; padding: 0; }
.wl-revisio-avisos li { display: flex; flex-direction: column; align-items: flex-start; gap: 3px; padding: 7px 0; }
.wl-revisio-avisos li > span { padding: 3px 10px; border-radius: 8px; font-weight: 600; font-size: .85rem; }
.wl-revisio-avisos small { color: var(--color-text-muted, #6b7280); }
.wl-revisio-avisos li > span.wl-avis-groc { background: #FEF3C7; color: #92400E; }
.wl-revisio-avisos li > span.wl-avis-vermell { background: #FDECEA; color: #A12A22; }
.wl-revisio-avisos li > span.wl-avis-neutre { background: #EEF2F6; color: #475569; }
.wl-revisio-titol { margin: 4px 0 8px; font-size: .9rem; }
.wl-desglos-boto { display: block; background: none; border: 0; padding: 0; margin: 5px 0; font-size: .74rem; color: var(--color-primary); text-decoration: underline; cursor: pointer; text-align: left; }
.wl-desglos th, .wl-desglos td { white-space: nowrap; }
.wl-desglos-resum { margin: 14px 0 8px; font-weight: 600; }
.wl-desglos-llista { margin: 0; padding-left: 18px; font-size: .85rem; line-height: 1.7; }
.wl-bossa { margin-top: 14px; border-top: 1px solid var(--color-border-light); padding-top: 12px; }
.wl-bossa-cap { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px; margin-bottom: 4px; }
.wl-bossa table { width: 100%; margin-top: 8px; }
.wl-auto { font-size: .7rem; padding: 2px 8px; border-radius: 99px; background: #eef2ff; color: #3730a3; }
.wl-check { width: 34px; text-align: center; }
.wl-check input { width: 17px; height: 17px; cursor: pointer; }
.wl-fila-sel td { background: rgba(13, 175, 131, .07); }
.wl-fila-zona td { background: rgba(220, 38, 38, .07); }
.wl-accions { display: flex; flex-direction: column; gap: 4px; min-width: 156px; }
.wl-accions-fila { display: flex; gap: 4px; }
.wl-accions-fila .btn { flex: 1 1 0; justify-content: center; text-align: center; white-space: nowrap; padding-left: 8px; padding-right: 8px; }
.wl-fila-zona td:first-child { box-shadow: inset 3px 0 0 rgba(220, 38, 38, .55); }
.th-ord { cursor: pointer; user-select: none; white-space: nowrap; }
.th-ord:hover { color: var(--color-primary, #094E8C); }
.th-ord.actiu { color: var(--color-primary, #094E8C); }
.ord-fletxa { font-size: .7rem; margin-left: 3px; opacity: .45; }
.th-ord.actiu .ord-fletxa { opacity: 1; }
.wl-excel { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; white-space: nowrap; }
.wl-filtres { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
.wl-filtre {
  display: inline-flex; align-items: center; gap: 7px;
  border: 1px solid var(--color-border, #e2e8f0); border-radius: 999px;
  padding: 8px 14px; min-height: 40px; /* objectiu tàctil */
  font-size: .82rem; font-weight: 700; cursor: pointer; user-select: none;
  background: var(--color-surface, #fff); color: var(--color-text-secondary, #64748B);
  transition: background .15s, border-color .15s;
}
.wl-filtre.buit { opacity: .55; }
.wl-motiu-sel { width: auto; min-width: 190px; min-height: 40px; border-radius: 999px; font-size: .82rem; font-weight: 700; padding: 6px 14px; color: var(--color-text-secondary, #64748B); }
.wl-motiu-sel.actiu { border-color: var(--color-primary, #094E8C); background: rgba(9, 78, 140, .08); color: var(--color-primary, #094E8C); }
.wl-n.zero { background: #e2e8f0; color: #94a3b8; }
.wl-n {
  border-radius: 999px; padding: 1px 9px; font-size: .74rem; font-weight: 800;
  background: #e2e8f0; color: #475569; font-variant-numeric: tabular-nums;
}
.wl-filtre.groc .wl-n { background: #D9A400; color: #fff; }
.wl-filtre.vermell .wl-n { background: #B3352F; color: #fff; }
.wl-filtre.taronja .wl-n { background: #f97316; color: #fff; }
.wl-filtre.verd .wl-n { background: #0DAF83; color: #fff; }
.wl-filtre.buit .wl-n { background: #e2e8f0; color: #94a3b8; }
.wl-filtre.actiu { border-color: var(--color-primary, #094E8C); background: rgba(9, 78, 140, .08); color: var(--color-primary, #094E8C); }
.wl-filtre.actiu.groc { border-color: #D9A400; background: #FFF8E1; color: #8a6a00; }
.wl-filtre.actiu.vermell { border-color: #B3352F; background: #FDF1F0; color: #B3352F; }
.wl-filtre.actiu.taronja { border-color: #f97316; background: #FFF4EC; color: #c2560c; }
.wl-filtre.actiu.verd { border-color: #0DAF83; background: #E8F8F2; color: #0A7C5E; }
.fz-dist {
  font-size: .74rem; font-weight: 700; color: #B3352F; white-space: nowrap;
}
.wl-denegat { color: var(--color-danger); font-weight: 600; white-space: normal; max-width: 320px; }
.wl-justificacio { white-space: normal; max-width: 320px; }
.wl-no-quadra { display: block; color: #92400E; font-weight: 600; }

/* ── Aspecte renovat: columnes més amples, avisos en etiquetes i accions compactes ── */
.page-header { gap: 14px 24px; align-items: flex-start; }
.page-header > div:first-child { flex: 1 1 260px; min-width: 0; }
.page-header .page-title { font-family: var(--font-heading); }
.page-actions { flex-wrap: wrap; justify-content: flex-end; gap: 8px; max-width: 820px; }
.page-actions .form-select { width: auto; min-width: 200px; flex: 0 0 auto; }
.wl-c-nom { min-width: 190px; }
.wl-nom { font-weight: 600; color: var(--color-text, #1A202C); }
.wl-c-dia { white-space: nowrap; font-variant-numeric: tabular-nums; color: var(--color-text-secondary, #718096); }
.wl-c-hora { white-space: nowrap; font-variant-numeric: tabular-nums; font-weight: 600; }
.card .table-container th { font-family: var(--font-heading); font-size: .7rem; letter-spacing: .09em; text-transform: uppercase; }
.table-container tbody tr { transition: background var(--transition-fast, 150ms ease); }
.table-container tbody tr:hover td { background: var(--color-bg-hover, #EDF2F7); }
.wl-fila-zona:hover td { background: rgba(220, 38, 38, .11) !important; }
.wl-accions { min-width: 170px; }
.wl-accions .btn-sm { padding: 5px 10px; font-size: .78rem; border-radius: 8px; }
.wl-accions .btn-success { background: #E7F6EA; color: #1E6B34; border: 1px solid #BFE3C6; }
.wl-accions .btn-success:hover:not(:disabled) { background: #4CAF50; color: #fff; border-color: #4CAF50; }
.wl-accions .btn-danger { background: #FDECEA; color: #A12A22; border: 1px solid #F3C9C5; }
.wl-accions .btn-danger:hover:not(:disabled) { background: #EF4444; color: #fff; border-color: #EF4444; }
@media (prefers-reduced-motion: reduce) { .table-container tbody tr { transition: none; } }

/* Llegibilitat: títol a dalt i controls a sota; columnes juntes perquè les accions hi càpiguen. */
.page-header { flex-direction: column; align-items: stretch; }
.page-header > div:first-child { flex: 0 0 auto; }
.page-actions { justify-content: flex-start; max-width: none; }
.card .table-container th, .card .table-container td { padding-left: 10px; padding-right: 10px; }
.card .table-container th { letter-spacing: .04em; }
.wl-c-nom { min-width: 130px; }
.wl-c-dia { color: var(--color-text, #1A202C); }
.wl-accions { min-width: 168px; }
.wl-enllacos { display: flex; justify-content: center; gap: 14px; }
.wl-enllac { background: none; border: 0; padding: 4px 6px; min-height: 28px; cursor: pointer; font-size: .76rem; color: var(--color-text-secondary, #4A5568); text-decoration: underline; }
.wl-avisos { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; background: none; border: 0; padding: 0; cursor: pointer; text-align: left; }
.wl-av { display: inline-block; max-width: 250px; border-radius: 8px; padding: 3px 9px; font-size: .76rem; font-weight: 600; line-height: 1.35; border: 1px solid transparent; }
.wl-av.vermell { background: #FDECEA; color: #8F231C; border-color: #F3C9C5; }
.wl-av.groc { background: #FDF1CE; color: #6E4300; border-color: #F5D491; }
.wl-av.neutre { background: #EEF2F7; color: #374151; border-color: #D5DDE8; }
.wl-avisos.resolt .wl-av { background: #EEF2F7; color: #4B5563; border-color: #D5DDE8; }

/* La capçalera passa a columna: sense això els 260px de base serien ALÇADA i deixaven un buit. */
@media (max-width: 768px) { .page-header > div:first-child { flex: 0 0 auto; } }

/* Mòbil: cada fitxatge és una fitxa, amb les dades i els botons a la vista sense lliscar de costat.
   La capçalera queda com una fila de botons per ordenar i seleccionar-ho tot. */
@media (max-width: 600px) {
  .wl-taula, .wl-taula thead, .wl-taula tbody { display: block; }
  table.wl-taula { min-width: 0; }
  .wl-taula thead tr { display: flex; flex-wrap: wrap; align-items: center; }
  .wl-taula thead th { display: block; padding: 8px 6px; border: 0; }
  .wl-taula tbody tr { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; padding: 12px; border-top: 1px solid var(--color-border-light, #eef2f7); }
  .wl-taula tbody td { display: block; flex-basis: 100%; min-width: 0; padding: 0; border: 0; text-align: left; }
  .wl-taula tbody td.wl-check { flex: 0 0 auto; }
  .wl-taula tbody td.wl-c-nom { flex: 1 1 calc(100% - 50px); }
  .wl-taula tbody td.wl-c-dia, .wl-taula tbody td.wl-c-hora { flex: 0 0 auto; }
  .wl-taula .wl-accions { min-width: 0; }
}
</style>
