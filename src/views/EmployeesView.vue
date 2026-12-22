<template>
  <div>
    <div class="page-header">
      <div><h1 class="page-title">Treballadors</h1><p class="page-subtitle">La fitxa de cada persona: dades, horari, zona, jornada i accés a l'app.</p></div>
      <div class="page-actions">
        <!-- Eines poc freqüents, agrupades en un desplegable -->
        <div class="eines" ref="einesRef" @keydown.esc="einesObertes = false">
          <button class="btn btn-outline eines-boto" :aria-expanded="einesObertes" @click="einesObertes = !einesObertes">
            🛠️ Eines <span class="eines-fletxa" :class="{ oberta: einesObertes }">▾</span>
          </button>
          <div v-if="einesObertes" class="eines-menu" role="menu">
            <button class="eines-opcio" role="menuitem" @click="obreEina(exporta)">
              <span class="eines-icona">📤</span>
              <span><strong>Exportar a Excel</strong><small>{{ seleccionats.length ? `Les ${seleccionats.length} persones seleccionades` : `Les ${filteredWorkers.length} persones que es mostren` }}</small></span>
            </button>
            <button class="eines-opcio" role="menuitem" @click="obreEina(() => showCsvModal = true)">
              <span class="eines-icona">📥</span>
              <span><strong>Importar CSV</strong><small>Donar d'alta persones des d'un fitxer</small></span>
            </button>
            <button class="eines-opcio" role="menuitem" @click="obreEina(() => showRevisarNoms = true)">
              <span class="eines-icona">🔤</span>
              <span><strong>Revisar noms</strong><small>Noms desats amb els cognoms davant</small></span>
            </button>
            <button class="eines-opcio" role="menuitem" @click="obreEina(() => showCpEnBloc = true)">
              <span class="eines-icona">📮</span>
              <span><strong>CP en bloc</strong><small>Assignar codis postals enganxant una llista</small></span>
            </button>
          </div>
        </div>
        <RevisarNomsModal v-if="showRevisarNoms" :persones="workers" @close="showRevisarNoms = false" @fet="fetchData" />
        <CpEnBlocModal v-if="showCpEnBloc" :persones="workers" :cps-actuals="id => extraData[id]?.cpAssignment?.postal_codes || []" @close="showCpEnBloc = false" @fet="fetchData" />
        <!-- Crear a domi els comptes que falten, sense entrar al servidor. Només apareix si
             realment en falta algun: un botó sempre visible que gairebé mai cal fer res
             s'acaba prement per curiositat. -->
        <button v-if="pendentsDomi > 0" class="btn btn-accent" :disabled="provisionantTanda"
                @click="provisionaTanda">
          {{ provisionantTanda ? 'Creant comptes…' : `🔗 Crear ${pendentsDomi} compte(s) a domi` }}
        </button>
        <button class="btn btn-primary" @click="openEditModal(null)">+ Nou treballador</button>
      </div>
    </div>

    <div class="card" style="margin-bottom:12px;padding:12px;">
      <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
        <div style="flex:1 1 220px;position:relative;">
          <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);opacity:0.5;">🔍</span>
          <input class="form-input" v-model="searchQuery" :placeholder="'Cerca per nom, email o DNI...'" style="padding-left:36px;" />
        </div>
        <select class="form-select tr-filtre" v-model="filtreAmbit" title="Àmbit">
          <option value="">Tots els àmbits</option>
          <option value="AMBULATORIA">Ambulatòria</option>
          <option value="DOMICILIARIA">Domiciliària BCN</option>
          <option value="DOMICILIARIA_VALLES">Domiciliària Vallès</option>
          <option value="DOMICILIARIA_AMBULATORIA">Domiciliària i Ambulatòria</option>
          <option value="DOMI_TOTA">Domiciliària (totes)</option>
          <option value="SENSE">Sense àmbit</option>
        </select>
        <select class="form-select tr-filtre" v-model="filtreEntitat" title="Entitat">
          <option value="">Totes les entitats</option>
          <option value="CRIL">CRIL</option>
          <option value="CRT">CRT</option>
          <option value="CRIL_CRT">CRIL i CRT</option>
          <option value="HOSP">🏥 Hospital</option>
        </select>
        <select class="form-select tr-filtre" v-model="filtreEstat" title="Estat">
          <option value="">Actius i inactius</option>
          <option value="actiu">Només actius</option>
          <option value="inactiu">Només inactius</option>
          <option value="senseacces">Sense accés a l'app</option>
        </select>
        <div class="text-small text-muted" style="white-space:nowrap;">Mostrant {{ filteredWorkers.length }} de {{ workers.length }}</div>
      </div>
    </div>

    <!-- Accions per a la selecció -->
    <div v-if="seleccionats.length" class="tr-seleccio">
      <strong>{{ seleccionats.length }} seleccionada/es</strong>
      <button class="btn btn-sm btn-success" :disabled="aplicant" @click="aplicaSeleccio('estat', true)">✓ Activar</button>
      <button class="btn btn-sm btn-danger" :disabled="aplicant" @click="aplicaSeleccio('estat', false)">Desactivar</button>
      <span class="tr-sep"></span>
      <button class="btn btn-sm btn-outline" @click="exporta">📤 Exportar</button>
      <button class="btn btn-sm btn-outline" :disabled="aplicant" @click="aplicaSeleccio('acces', false)" title="Segueixen actives a la plantilla, però no poden entrar a l'app">🚫 Treure accés a l'app</button>
      <button class="btn btn-sm btn-outline" :disabled="aplicant" @click="aplicaSeleccio('acces', true)">🔓 Tornar accés</button>
      <button class="btn btn-sm btn-outline tr-buida" :disabled="aplicant" @click="seleccionats = []">Treure selecció</button>
    </div>

    <div class="card">
      <div class="table-container">
        <table>
          <thead>
            <tr>
              <th class="tr-check"><input type="checkbox" :checked="totsSeleccionats" :indeterminate.prop="algunSeleccionat && !totsSeleccionats" @change="seleccionaTots($event.target.checked)" title="Seleccionar tots els que es mostren" /></th>
              <th @click="toggleSort('name')" style="cursor:pointer;white-space:nowrap;">{{ t('name') }} {{ sortKey === 'name' ? (sortDir === 1 ? '↑' : '↓') : '' }}</th>
              <th @click="toggleSort('dni')" style="cursor:pointer;white-space:nowrap;">DNI {{ sortKey === 'dni' ? (sortDir === 1 ? '↑' : '↓') : '' }}</th>
              <th @click="toggleSort('email')" style="cursor:pointer;white-space:nowrap;">{{ t('email') }} {{ sortKey === 'email' ? (sortDir === 1 ? '↑' : '↓') : '' }}</th>
              <th @click="toggleSort('job_profile')" style="cursor:pointer;white-space:nowrap;">Perfil {{ sortKey === 'job_profile' ? (sortDir === 1 ? '↑' : '↓') : '' }}</th>
              <th>Zona</th>
              <th>Horari</th>
              <th @click="toggleSort('seniority_date')" style="cursor:pointer;white-space:nowrap;">Antiguitat {{ sortKey === 'seniority_date' ? (sortDir === 1 ? '↑' : '↓') : '' }}</th>
              <th @click="toggleSort('active')" style="cursor:pointer;white-space:nowrap;">{{ t('status') }} {{ sortKey === 'active' ? (sortDir === 1 ? '↑' : '↓') : '' }}</th>
              <th>{{ t('actions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="user in filteredWorkers" :key="user.id" :class="{ 'tr-fila-sel': seleccionats.includes(user.id) }">
              <td class="tr-check"><input type="checkbox" :value="user.id" v-model="seleccionats" /></td>
              <td><div style="display:flex;align-items:center;gap:8px;"><div class="header-avatar" style="width:28px;height:28px;font-size:0.7rem;">{{ initials(user.name) }}</div>{{ user.name }}<span class="ent-xip" :class="'ent-' + (user.entitat || 'CRT')" :title="'Entitat: ' + nomEntitat(user.entitat)">{{ nomEntitat(user.entitat) }}</span><span v-if="esHospital(user)" class="ent-xip ent-hosp" title="Treballa a l'Hospital de Barcelona">🏥 Hospital</span><span v-if="user.practiques" class="badge badge-info" style="font-size:.68rem;" title="Alumne/a en pràctiques">🎓 Pràctiques</span><span v-if="user.role === 'hr' || user.role === 'admin' || user.role === 'coordinator'" class="ent-xip ent-rol" :title="'Rol: ' + nomRol(user.role)">{{ nomRol(user.role) }}</span></div></td>
              <td style="font-family:monospace;font-size:0.8rem;">{{ user.dni || '—' }}</td>
              <td>{{ user.email }}</td>
              <td>
                <div style="font-size:0.8rem;font-weight:600;">{{ user.job_profile || 'Fisioterapeuta' }}</div>
                <div class="text-small text-muted" style="font-size:0.7rem;">
                  <span :class="workTypeBadgeClass(user.work_type)">{{ workTypeLabel(user.work_type) }}</span>
                </div>
              </td>
              <td>
                <!-- Tot el que té assignat (codis postals, municipis i centres): qualsevol persona en pot tenir de tots. -->
                <div v-if="extraData[user.id]?.cpAssignment">
                  <div style="display:flex;gap:3px;flex-wrap:wrap;">
                    <template v-if="resumCps(extraData[user.id].cpAssignment.postal_codes).totaBcn">
                      <span class="cp-xip-mini tota" :title="resumCps(extraData[user.id].cpAssignment.postal_codes).tots.join(', ')">🏙️ Tota Barcelona · {{ resumCps(extraData[user.id].cpAssignment.postal_codes).total }} CP</span>
                    </template>
                    <template v-else>
                      <span v-for="cp in resumCps(extraData[user.id].cpAssignment.postal_codes).visibles" :key="cp" class="cp-xip-mini">{{ cp }}</span>
                      <span v-if="resumCps(extraData[user.id].cpAssignment.postal_codes).resta" class="cp-xip-mini mes" :title="resumCps(extraData[user.id].cpAssignment.postal_codes).tots.join(', ')">+{{ resumCps(extraData[user.id].cpAssignment.postal_codes).resta }}</span>
                    </template>
                  </div>
                </div>
                <div v-if="extraData[user.id]?.muniAssignment" style="margin-top:3px;">
                  <div style="display:flex;gap:3px;flex-wrap:wrap;">
                    <span v-for="muni in extraData[user.id].muniAssignment.municipalities" :key="muni"
                      style="background:rgba(147,51,234,0.08);border:1px solid rgba(147,51,234,0.2);border-radius:4px;padding:2px 5px;font-size:0.72rem;color:rgba(147,51,234,1);">
                      {{ getMuniName(muni) }}
                    </span>
                  </div>
                </div>
                <div v-if="extraData[user.id]?.points?.length || extraData[user.id]?.centers?.length || (!extraData[user.id]?.cpAssignment && !extraData[user.id]?.muniAssignment)" style="margin-top:3px;">
                  <div style="font-size:0.78rem;">
                    <span v-if="extraData[user.id]?.centers?.length" style="color:var(--color-primary);font-weight:600;margin-right:6px;">
                      🏢 {{ extraData[user.id].centers.length }} centre{{ extraData[user.id].centers.length > 1 ? 's' : '' }}
                    </span>
                    <span v-if="extraData[user.id]?.points?.length">
                      📍 {{ extraData[user.id].points.length }} punt{{ extraData[user.id].points.length > 1 ? 's' : '' }}
                    </span>
                    <span v-if="!extraData[user.id]?.points?.length && !extraData[user.id]?.centers?.length" class="text-muted text-small">
                      —
                    </span>
                  </div>
                </div>
              </td>
              <td>{{ getScheduleName(user.work_schedule_id) }}</td>
              <td class="text-small text-muted">{{ user.seniority_date ? formatDate(user.seniority_date) : '—' }}</td>
              <td>
                <div style="display:flex;flex-direction:column;gap:3px;align-items:flex-start;">
                  <span class="badge" :class="user.active ? 'badge-success' : 'badge-danger'">{{ user.active ? 'Actiu' : 'Inactiu' }}</span>
                  <span v-if="user.acces_app === false || user.acces_app === 0" class="badge tr-sense-acces" title="Segueix a la plantilla, però no pot entrar a l'app">🚫 Sense accés</span>
                </div>
              </td>
              <td>
                <!-- Un sol botó: dins la fitxa, en pestanyes, hi ha tota la resta (horari, calendari, zones, contrasenya…). -->
                <div class="emp-accions">
                  <button class="btn btn-outline btn-sm" @click="openEditModal(user)" title="Obrir la fitxa: dades, jornada, horari, calendari i accés">✎ Fitxa</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Create/Edit Employee Modal -->
    <div v-if="showEditModal" class="modal-overlay" @click.self="showEditModal = false">
      <div class="modal" style="max-width:760px;">
        <div class="modal-header">
          <h3 class="modal-title">{{ editingUser ? t('edit') : t('create') }} {{ t('employee') }}</h3>
          <button class="icon-btn" @click="showEditModal = false" :disabled="isSaving">✕</button>
        </div>
        <!-- Fitxa en pestanyes: abans era una sola columna llarguíssima i no es trobava res. -->
        <div class="fitxa-tabs">
          <button v-for="p in pestanyesFitxa" :key="p.clau" type="button" class="fitxa-tab" :class="{ actiu: pestanyaFitxa === p.clau }" @click="pestanyaFitxa = p.clau">{{ p.nom }}</button>
        </div>

        <div v-show="pestanyaFitxa === 'dades'">
        <div class="form-group">
          <label class="form-label">{{ t('name') }}</label>
          <input :class="{ 'camp-error': errorsCamp.name }" class="form-input" v-model="form.name" :disabled="isSaving" />
          <div v-if="errorsCamp.name" class="text-small error-camp">{{ errorsCamp.name }}</div>
        </div>
          <div class="fitxa-graella">
          <div class="form-group">
            <label class="form-label">{{ t('email') }}</label>
            <input :class="{ 'camp-error': errorsCamp.email }" class="form-input" type="email" v-model="form.email" :disabled="isSaving" />
            <div v-if="errorsCamp.email" class="text-small error-camp">{{ errorsCamp.email }}</div>
          </div>
          <div class="form-group">
            <label class="form-label">DNI / NIE</label>
            <input :class="{ 'camp-error': errorsCamp.dni }" class="form-input" v-model="form.dni" placeholder="12345678A" style="font-family:monospace;" :disabled="isSaving" />
            <div v-if="errorsCamp.dni" class="text-small error-camp">{{ errorsCamp.dni }}</div>
          </div>
          <div class="form-group">
            <label class="form-label">Telèfon corporatiu (SIM de tauleta o fix del lloc de treball)</label>
            <input :class="{ 'camp-error': errorsCamp.device_phone }" class="form-input" v-model="form.device_phone" placeholder="+34600000000 o 934000000" style="font-family:monospace;" :disabled="isSaving" />
            <div v-if="errorsCamp.device_phone" class="text-small error-camp">{{ errorsCamp.device_phone }}</div>
          </div>
          <div class="form-group">
            <label class="form-label">Data d'alta (compta per a l'antiguitat)</label>
            <input class="form-input" type="date" v-model="form.seniority_date" :disabled="isSaving" />
          </div>
          <div class="form-group">
            <label class="form-label">Entitat</label>
            <select class="form-select" v-model="form.entitat" :disabled="isSaving">
              <option value="CRIL">CRIL</option>
              <option value="CRT">CRT</option>
              <option value="CRIL_CRT">CRIL i CRT (totes dues)</option>
            </select>
          </div>
          </div>

          <!-- Estat: desactivar no esborra res; la persona deixa d'entrar però conserva el seu historial. -->
          <div v-if="editingUser && potGestionar2fa" class="fitxa-bloc estat-bloc">
            <div>
              <div class="form-label" style="margin-bottom:2px;">Estat</div>
              <span class="estat-xip" :class="estatActiu ? 'actiu' : 'inactiu'">{{ estatActiu ? '✅ Actiu' : '⛔ Inactiu' }}</span>
              <div class="text-small text-muted" style="margin-top:4px;">
                {{ estatActiu ? 'Pot entrar a l\u2019aplicació i fitxar.' : 'No pot entrar a l\u2019aplicació. Conserva fitxatges, nòmines i historial.' }}
              </div>
            </div>
            <button type="button" class="btn btn-sm" :class="estatActiu ? 'btn-danger' : 'btn-success'" :disabled="canviantEstat" @click="canviaEstat">
              {{ canviantEstat ? 'Desant…' : (estatActiu ? 'Desactivar' : 'Reactivar') }}
            </button>
          </div>
          <!-- Eliminar: si la persona ja ha fitxat, la llei obliga a conservar el registre 4 anys (art. 34.9 ET) i només
               es dona de baixa (es desactiva). Només s'esborra de veres una fitxa que no ha fitxat mai (alta errònia). -->
          <div v-if="editingUser && potGestionar2fa && editingUser.id !== authStore.userId" class="fitxa-bloc estat-bloc">
            <div>
              <div class="form-label" style="margin-bottom:2px;">Eliminar la fitxa</div>
              <div class="text-small text-muted">Si ja té fitxatges, no s'esborra: es dona de baixa i el registre es conserva (obligació legal). Si no n'ha fet mai, s'elimina.</div>
            </div>
            <button type="button" class="btn btn-sm btn-outline" style="color:var(--color-danger);border-color:var(--color-danger);" :disabled="eliminant" @click="eliminaTreballador">
              {{ eliminant ? 'Eliminant…' : '🗑 Eliminar' }}
            </button>
          </div>
        </div>

        <div v-show="pestanyaFitxa === 'lloc'">
          <div class="fitxa-graella">
          <div class="form-group">
            <label class="form-label">Tipus de treball</label>
            <select class="form-select" v-model="form.work_type" :disabled="isSaving">
              <option value="DOMICILIARIA">DOMICILIÀRIA BCN</option>
              <option value="DOMICILIARIA_VALLES">DOMICILIÀRIA VALLÈS</option>
              <option value="AMBULATORIA">AMBULATÒRIA</option>
              <option value="DOMICILIARIA_AMBULATORIA">DOMICILIÀRIA I AMBULATÒRIA</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Lloc de treball</label>
            <select class="form-select" v-model="form.job_profile" :disabled="isSaving">
              <option value="Fisioterapeuta">Fisioterapeuta</option>
              <option value="Logopeda">Logopeda</option>
              <option value="Terapeuta Ocupacional">Terapeuta ocupacional</option>
              <option value="Coordinación Vallés">Coordinació Vallès</option>
              <option value="Coordinación BCN">Coordinació BCN</option>
              <!-- Valor antic, sense zona: només es mostra a qui encara el té -->
              <option v-if="form.job_profile === 'Coordinación'" value="Coordinación">Coordinació (sense zona)</option>
              <option value="Administracion">Administració</option>
              <option value="Recepción">Recepció</option>
              <option value="Informatica">Informàtica</option>
              <option value="Limpieza">Neteja</option>
              <option value="Responsable RRHH">Responsable RRHH</option>
              <option value="Gerencia">Gerència</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Horari</label>
            <select class="form-select" v-model="form.work_schedule_id" :disabled="isSaving">
              <option v-for="s in schedules" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
            <DataCanviHorari v-if="canviaHorariFitxa" v-model:canvi="canviHorari" :user-id="editingUser.id" />
          </div>
          <!-- Rol: només el veu i el canvia Superior. Per defecte, Treballador (el lloc no dona permisos). -->
          <div v-if="authStore.isAdmin && form.job_profile" class="form-group rol-fila">
            <label class="form-label">Rol a l'aplicació</label>
            <div class="rol-linia">
              <select class="form-select" v-model="form.role" :disabled="isSaving || editingUser?.id === authStore.userId">
                <option value="worker">Treballador</option>
                <option value="hr">RRHH</option>
                <option value="admin">Superior</option>
              </select>
              <span class="text-small text-muted">{{ DESC_ROL[form.role] || DESC_ROL.worker }}</span>
            </div>
          </div>
          </div>
          <div v-if="authStore.isAdmin" class="form-group">
            <label class="text-small" style="display:flex;align-items:center;gap:8px;">
              <input type="checkbox" v-model="form.es_informatica" :disabled="isSaving" />
              Equip d'informàtica: pot veure i respondre les incidències enviades a Informàtica
            </label>
          </div>
          <div v-if="['Fisioterapeuta', 'Logopeda', 'Terapeuta Ocupacional'].includes(form.job_profile)">
        <div class="form-group">
          <label class="form-label">Especialitats clíniques</label>
          <div style="display:flex;flex-wrap:wrap;gap:14px;padding:2px 0;">
            <label v-for="sp in specialtiesCatalog" :key="sp.code" style="display:flex;align-items:center;gap:5px;font-size:0.85rem;cursor:pointer;">
              <input type="checkbox" :value="sp.code" v-model="form.specialties" :disabled="isSaving" />
              {{ sp.name }}
            </label>
          </div>
          <div class="text-small text-muted" style="margin-top:2px;">Determina quins pacients se li poden assignar a domi. Un fisio pot tenir-ne diverses.</div>
        </div>

          </div>
        <div class="form-group" v-if="lotsCatalog.length">
          <label class="form-label">Lot territorial</label>
          <div style="display:flex;flex-wrap:wrap;gap:14px;padding:2px 0;">
            <label v-for="l in lotsCatalog" :key="l.code" style="display:flex;align-items:center;gap:5px;font-size:0.85rem;cursor:pointer;">
              <input type="checkbox" :value="l.code" v-model="form.lots" :disabled="isSaving" />
              {{ l.code }} · {{ l.name }}
            </label>
          </div>
          <div class="text-small text-muted" style="margin-top:2px;">Territori ample del contracte amb CatSalut. Es pot cobrir més d'un lot.</div>
        </div>

        <div class="form-group" v-if="departmentsCatalog.length">
          <label class="form-label">Departament</label>
          <div style="display:flex;flex-wrap:wrap;gap:14px;padding:2px 0;">
            <label v-for="d in departmentsCatalog" :key="d.code" style="display:flex;align-items:center;gap:5px;font-size:0.85rem;cursor:pointer;">
              <input type="checkbox" :value="d.code" v-model="form.departments" :disabled="isSaving" />
              {{ d.name }}
            </label>
          </div>
          <div class="text-small text-muted" style="margin-top:2px;">Servei i modalitat. Qui fa ambulatòria i domiciliària en marca les dues.</div>
        </div>

        <!-- Info box about work type -->
        <div v-if="form.work_type === 'DOMICILIARIA_AMBULATORIA'" style="background:rgba(16,185,129,0.07);border-radius:8px;padding:10px;margin-bottom:12px;font-size:0.82rem;">
          ℹ️ <strong>Domiciliària i Ambulatòria:</strong> fa visites a domicili i també treballa en centres. A la pestanya «Zona i centres» li podeu posar codis postals, municipis i centres: el fitxatge és vàlid a qualsevol d'ells.
        </div>
        <div v-if="form.work_type === 'AMBULATORIA'" style="background:rgba(59,130,246,0.06);border-radius:8px;padding:10px;margin-bottom:12px;font-size:0.82rem;">
          ℹ️ <strong>Ambulatori:</strong> Podeu configurar punts geolocalitzats específics per aquest treballador después de crear-lo (botó 📍 Punts).
        </div>
        <div v-if="form.work_type === 'DOMICILIARIA_VALLES'" style="background:rgba(147,51,234,0.06);border-radius:8px;padding:10px;margin-bottom:12px;font-size:0.82rem;">
          ℹ️ <strong>Domiciliari Vallès:</strong> El fitxatge amb GPS és vàlid en qualsevol punt dels termes municipals assignats. Configureu-los amb el botó 🏘️ Munis.
        </div>

        </div>

        <div v-show="pestanyaFitxa === 'jornada'">
          <!-- Saldo de l'any a la vista: avisos, diferència per mes i detall per trams -->
          <ResumJornada v-if="editingUser && (jornadaAny?.trams?.length || jornadaAny?.sense_contracte)" :jornada="jornadaAny" />
          <!-- % de jornada del CONTRACTE amb historial: mana la jornada màxima anual del conveni
               (1726 h × %). Cada ampliació o reducció es guarda amb la seva data d'efecte. -->
          <div class="fitxa-bloc">
            <div class="form-label" style="margin-bottom:6px;">Percentatge de jornada del contracte</div>
            <div v-if="!editingUser" class="text-small text-muted">Deseu primer la fitxa per posar-hi el % de jornada.</div>
            <template v-else>
              <div v-if="jornadaAny?.vigent" style="font-size:0.95rem;">
                Vigent: <strong>{{ fmtPct(jornadaAny.vigent.pct) }}%</strong> des del {{ fmtData(jornadaAny.vigent.valid_from) }}
              </div>
              <div v-else-if="jornadaAny" class="text-small text-muted">
                Sense % de contracte: es dedueix de l'horari ({{ pctHorari != null ? fmtPct(pctHorari) + '%' : 'sense horari' }}).
              </div>
              <div v-if="avisHorariPct" class="text-small" style="color:#92400e;margin-top:4px;">⚠️ {{ avisHorariPct }}</div>

              <div v-if="modulJornada" class="modul-jornada">
                <div class="modul-titol">{{ fmtPct(modulJornada.pct) }}% de jornada · {{ modulJornada.any }}<span v-if="nouPct" class="text-muted" style="font-weight:400;"> (previsualització del canvi)</span></div>
                <div class="modul-graella">
                  <div><span class="text-muted">Màxim anual</span><strong>{{ fmtMin(modulJornada.maxim_anual_min) }}</strong></div>
                  <div><span class="text-muted">Mòdul diari</span><strong>{{ fmtMin(modulJornada.modul_diari_min) }}</strong></div>
                  <div><span class="text-muted">Setmana de referència</span><strong>{{ fmtMin(modulJornada.setmana_referencia_min) }}</strong></div>
                  <div><span class="text-muted">Minuts per repartir a l'any</span><strong>{{ modulJornada.resta_min }} min</strong></div>
                </div>
                <div class="text-small text-muted" style="margin-top:6px;">
                  {{ modulJornada.jornada_anual_completa_h }} h (art. 31.2) × {{ fmtPct(modulJornada.pct) }}% ·
                  {{ modulJornada.dies_laborables }} dies laborables ({{ modulJornada.festius_entre_setmana }} festius entre setmana)
                  − {{ modulJornada.vacances_laborables }} de vacances = {{ modulJornada.moduls }} mòduls.
                  Els minuts per repartir no són excés: falten per col·locar algun dia.
                </div>
                <div v-if="modulJornada.avis" class="text-small" style="color:#92400e;margin-top:4px;">⚠️ {{ modulJornada.avis }}</div>
              </div>

              <!-- Canvi de % amb data d'efecte -->
              <div class="canvi-jornada">
                <div class="text-small" style="font-weight:600;">Canviar el % (ampliació o reducció)</div>
                <div style="display:flex;align-items:flex-end;gap:8px;flex-wrap:wrap;margin-top:4px;">
                  <label class="text-small">Hores/setmana<br>
                    <input class="form-input" type="number" min="0.5" max="37.5" step="0.01" :value="nouHores" @input="posaHores($event.target.value)" placeholder="p. ex. 20" style="width:100px;" :disabled="desantJornada" />
                  </label>
                  <span class="text-small text-muted" style="padding-bottom:9px;">o bé</span>
                  <label class="text-small">Nou %<br>
                    <input class="form-input" type="number" min="1" max="100" step="0.01" list="pcts-jornada" v-model="nouPct" placeholder="p. ex. 75" style="width:100px;" :disabled="desantJornada" />
                  </label>
                  <datalist id="pcts-jornada"><option v-for="p in PCTS_JORNADA" :key="p" :value="p" /></datalist>
                  <label class="text-small">Des del<br>
                    <input class="form-input" type="date" v-model="nouDesDe" style="width:150px;" :disabled="desantJornada" />
                  </label>
                  <label class="text-small" style="flex:1;min-width:160px;">Motiu (opcional)<br>
                    <input class="form-input" v-model="nouMotiu" maxlength="255" placeholder="p. ex. Ampliació de jornada" :disabled="desantJornada" />
                  </label>
                  <button type="button" class="btn btn-primary btn-sm" :disabled="desantJornada || !nouPct || !nouDesDe" @click="desaCanviJornada">
                    {{ desantJornada ? 'Desant…' : 'Desa el canvi' }}
                  </button>
                </div>
                <div class="text-small text-muted" style="margin-top:4px;">Es guarda a l'historial: l'any es calcula per períodes, cadascun amb el seu %.</div>
                <div v-if="modulError" class="text-small error-camp">{{ modulError }}</div>
              </div>

              <!-- Historial -->
              <div v-if="jornadaAny?.historial?.length" style="margin-top:10px;">
                <div class="text-small" style="font-weight:600;">Historial</div>
                <table class="taula-jornada">
                  <tr v-for="h in [...jornadaAny.historial].reverse()" :key="h.id">
                    <td><strong>{{ fmtPct(h.pct) }}%</strong> <span class="text-muted">({{ fmtHores(Math.round(h.pct * 37.5) / 100) }})</span></td>
                    <td>des del {{ fmtData(h.valid_from) }}<span v-if="h.futur" class="text-muted"> (pendent)</span></td>
                    <td class="text-muted">{{ h.motiu || '' }}</td>
                    <td class="text-muted">{{ h.autor || '' }}</td>
                    <td><button type="button" class="icon-btn" title="Treure aquest canvi (entrat per error)" @click="esborraCanviJornada(h)">✕</button></td>
                  </tr>
                </table>
              </div>

            </template>
          </div>

          <div class="form-group">
            <label class="form-label">% de retribució (només informatiu)</label>
            <div style="display:flex;align-items:center;gap:8px;">
              <input class="form-input" type="number" min="0" max="100" step="0.01" v-model="form.retribucio_pct" placeholder="p. ex. 81,25" style="width:110px;"
                     :class="{ 'camp-error': errorsCamp.retribucio_pct }" :disabled="isSaving" />
              <span style="font-weight:700;">%</span>
            </div>
            <small style="color:#6b7280;">No afecta la jornada ni cap càlcul d'hores. Es desa amb la fitxa.</small>
            <div v-if="errorsCamp.retribucio_pct" class="text-small error-camp">{{ errorsCamp.retribucio_pct }}</div>
          </div>
          <div class="form-group">
            <label class="form-label" style="display:flex;align-items:center;gap:8px;">
              <input type="checkbox" v-model="form.pacte_complementaries" :disabled="isSaving" />
              Pacte d'hores complementàries (art. 12.5 ET)
            </label>
            <small style="color:#6b7280;">Complementàries (art. 12.5 ET): exclusives del contracte parcial. La planificació va sempre 2% per sota del màxim pactat.</small>
          </div>
          <div class="form-group" v-if="editingUser && form.pacte_complementaries && !esJornadaCompleta">
            <label class="form-label">Percentatge de complementàries (conveni: fins al 50%)</label>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <input type="range" :min="minPactablePct" :max="maxPactablePct" step="1" v-model.number="ratioPct" :disabled="aplicantRatio" style="flex:1;min-width:160px;" />
              <input type="number" :min="minPactablePct" :max="maxPactablePct" step="1" v-model.number="ratioPct" :disabled="aplicantRatio" style="width:70px;" class="form-input" />
              <span style="font-weight:700;">%</span>
              <button type="button" class="btn btn-secondary btn-sm" :disabled="aplicantRatio || ratioPct===Math.round(ratioActual*100)"
                      @click="aplicaRatio">{{ aplicantRatio ? 'Desant…' : 'Aplicar (preavís 7 dies)' }}</button>
            </div>
            <small style="color:#6b7280;">
              Aquest professional fa el <strong>{{ jornadaPct }}%</strong> de la jornada completa.
              El diferencial fins al 100% (1726 h) marca el màxim PACTABLE: <strong>{{ maxPactablePct }}%</strong>
              (per sobre superaria les 1726 h i per això no es pot ni pactar).
              <br>Vigent ara: <strong>{{ Math.round(ratioActual*100) }}%</strong> · el planificador aplica el <strong>{{ Math.round(Math.max(0,(Math.min(ratioActual,ratioCapTope)-0.02))*100) }}%</strong> (2% menys).
              <span v-if="ratioPendent">· Pendent {{ Math.round(ratioPendent*100) }}% des del {{ ratioPendentDes }}.</span>
            </small>
            <div v-if="ratioErr" class="text-small" style="color:#be123c;margin-top:3px;">{{ ratioErr }}</div>
            <div v-if="ratioMsg" class="text-small" style="color:#065f46;margin-top:3px;">{{ ratioMsg }}</div>
          </div>
          <div class="form-group" v-else-if="editingUser && form.pacte_complementaries && esJornadaCompleta">
            <small style="color:#92400e;">Jornada completa (100%): no admet complementàries, només extraordinàries (80 h/any a 1,25×).</small>
          </div>
        <!-- PRÀCTIQUES: hores del conveni amb el centre formatiu. Les fetes surten dels fitxatges
             aprovats del període, així que es van restant soles quan RRHH valida. -->
        <div v-if="editingUser && potGestionar2fa" class="fitxa-bloc">
          <label class="form-label" style="display:flex;align-items:center;gap:8px;">
            <input type="checkbox" v-model="prac.practiques" :disabled="desantPrac" />
            🎓 Alumne/a en pràctiques
          </label>
          <template v-if="prac.practiques">
            <div class="form-group">
              <label class="form-label">Tipus de conveni</label>
              <select class="form-select" v-model="prac.practiques_tipus" :disabled="desantPrac">
                <option value="" disabled>Tria la modalitat…</option>
                <option v-for="(t, clau) in pracCataleg" :key="clau" :value="clau">{{ t.nom }}</option>
              </select>
            </div>
            <!-- Recordatoris de la modalitat triada (no són validacions: mana el conveni signat) -->
            <div v-for="(a, i) in (tipusPrac?.avisos || [])" :key="i" class="prac-avis">ℹ️ {{ a }}</div>
            <div class="fitxa-graella">
              <div v-if="tePrac('estudis')" class="form-group">
                <label class="form-label">{{ tipusPrac?.estudis || 'Estudis' }}</label>
                <input class="form-input" v-model="prac.detall.estudis" placeholder="p. ex. Tècnic superior en…" :disabled="desantPrac" />
              </div>
              <div v-if="tePrac('curs')" class="form-group">
                <label class="form-label">Curs</label>
                <input class="form-input" v-model="prac.detall.curs" placeholder="p. ex. 2n / 2026-27" :disabled="desantPrac" />
              </div>
              <div v-if="tePrac('ects')" class="form-group">
                <label class="form-label">Crèdits ECTS</label>
                <input class="form-input" type="number" min="0" step="0.5" v-model.number="prac.detall.ects" @input="horesDesDeEcts" :disabled="desantPrac" />
                <small class="text-muted">Les hores es calculen a {{ pracHoresEcts }} h per crèdit (es poden corregir).</small>
              </div>
              <div class="form-group">
                <label class="form-label">Hores del conveni</label>
                <input class="form-input" type="number" min="1" step="0.5" v-model.number="prac.practiques_hores" placeholder="p. ex. 300" :disabled="desantPrac" />
              </div>
              <div class="form-group">
                <label class="form-label">Inici</label>
                <input class="form-input" type="date" v-model="prac.practiques_inici" :disabled="desantPrac" />
              </div>
              <div class="form-group">
                <label class="form-label">Fi prevista <span class="text-muted">(opcional)</span></label>
                <input class="form-input" type="date" v-model="prac.practiques_fi" :disabled="desantPrac" />
              </div>
              <div class="form-group">
                <label class="form-label">Centre formatiu <span class="text-muted">(opcional)</span></label>
                <input class="form-input" v-model="prac.practiques_centre" placeholder="Institut, universitat…" :disabled="desantPrac" />
              </div>
              <div v-if="tePrac('tutor_centre_nom')" class="form-group">
                <label class="form-label">Tutor/a del centre</label>
                <input class="form-input" v-model="prac.detall.tutor_centre_nom" placeholder="Nom i cognoms" :disabled="desantPrac" />
              </div>
              <div v-if="tePrac('tutor_centre_email')" class="form-group">
                <label class="form-label">Correu del tutor/a del centre</label>
                <input class="form-input" type="email" v-model="prac.detall.tutor_centre_email" :disabled="desantPrac" />
              </div>
              <div v-if="tePrac('tutor_empresa')" class="form-group">
                <label class="form-label">Tutor/a a l'empresa</label>
                <input class="form-input" v-model="prac.detall.tutor_empresa" placeholder="Qui l'acompanya a CRT" :disabled="desantPrac" />
              </div>
              <div v-if="tePrac('num_conveni')" class="form-group">
                <label class="form-label">Núm. de conveni</label>
                <input class="form-input" v-model="prac.detall.num_conveni" :disabled="desantPrac" />
              </div>
              <div v-if="tePrac('alta_ss')" class="form-group">
                <label class="form-label">Alta a la Seguretat Social</label>
                <input class="form-input" type="date" v-model="prac.detall.alta_ss" :disabled="desantPrac" />
              </div>
              <div v-if="tePrac('remunerada')" class="form-group">
                <label class="form-label" style="display:flex;align-items:center;gap:8px;">
                  <input type="checkbox" v-model="prac.detall.remunerada" :disabled="desantPrac || tipusPrac?.beca_obligatoria" />
                  Remunerada (beca)
                </label>
                <input v-if="prac.detall.remunerada || tipusPrac?.beca_obligatoria" class="form-input" type="number" min="0" step="0.01"
                  v-model.number="prac.detall.beca_mensual" placeholder="Import mensual (€)" :disabled="desantPrac" />
              </div>
            </div>
            <div v-if="tePrac('observacions')" class="form-group">
              <label class="form-label">Observacions</label>
              <FrasesRapides clau="observacions_practiques" v-model="prac.detall.observacions" />
              <textarea class="form-textarea" rows="2" v-model="prac.detall.observacions" :disabled="desantPrac"></textarea>
            </div>
            <div v-if="tePrac('alta_ss') && !prac.detall.alta_ss" class="prac-avis prac-avis-alerta">⚠ {{ pracAvisSs }}</div>
            <div v-if="pracEstat?.practiques && pracEstat.hores_conveni" class="prac-progres">
              <div class="prac-barra"><div :style="{ width: pracEstat.percentatge + '%' }"></div></div>
              <div class="prac-xifres">
                <span><strong>{{ formatHM(pracEstat.fetes) }}</strong> fetes i validades</span>
                <span><strong>{{ formatHM(pracEstat.restants) }}</strong> en queden</span>
                <span v-if="pracEstat.pendents_validar" class="text-muted">· {{ formatHM(pracEstat.pendents_validar) }} pendents de validar</span>
              </div>
              <div v-if="pracEstat.excedides > 0" class="prac-avis prac-avis-alerta">⚠ S'han superat les hores del conveni en {{ formatHM(pracEstat.excedides) }}: el conveni no les cobreix.</div>
            </div>
          </template>
          <div style="display:flex;align-items:center;gap:10px;margin-top:8px;">
            <button type="button" class="btn btn-secondary btn-sm" :disabled="desantPrac" @click="desaPractiques">{{ desantPrac ? 'Desant…' : 'Desar pràctiques' }}</button>
            <span v-if="pracMsg" class="text-small" :style="{ color: pracOk ? '#065f46' : '#be123c' }">{{ pracMsg }}</span>
          </div>
        </div>
        </div>

        <!-- Horari, Calendari i Zona/Centres: es mostren aquí mateix . -->
        <div class="fitxa-incrustat" v-show="pestanyaIncrustada">
        <div v-if="pestanyaFitxa === 'zona'" class="zona-vistes" role="tablist">
          <span class="text-small text-muted">On pot fitxar:</span>
          <button v-for="o in [['centres', '🏢 Centres'], ['cp', '📮 Codis postals'], ['muni', '🏘️ Municipis']]" :key="o[0]" type="button"
            class="zona-vista" :class="{ actiu: zonaVista === o[0] }" @click="canviaZonaVista(o[0])">{{ o[1] }}
            <span v-if="resumZona(o[0])" class="zona-vista-n">{{ resumZona(o[0]) }}</span></button>
          <p class="text-small text-muted" style="flex-basis:100%;margin:2px 0 0;">Pot tenir-ne de tots tres: el fitxatge és vàlid a qualsevol lloc assignat.</p>
        </div>
        <div v-if="showScheduleModal" class="modal-overlay" @click.self="showScheduleModal = false">
          <div class="modal" style="max-width:650px;">
            <div class="modal-header">
              <h3 class="modal-title">Horari detallat — {{ scheduleUser?.name }}</h3>
              <button class="icon-btn" @click="showScheduleModal = false">✕</button>
            </div>

            <!-- Mode: seleccionar plantilla existent -->
            <div v-if="!isNewSchedule">
              <div class="form-group" style="display:flex;gap:8px;align-items:flex-end;">
                <div style="flex:1;">
                  <label class="form-label">Plantilla horària</label>
                  <select class="form-select" v-model="scheduleForm.id" @change="loadScheduleTemplate">
                    <option v-for="s in schedules" :key="s.id" :value="s.id">{{ s.name }} ({{ formatHM(s.total_hours_weekly) }}/set)</option>
                  </select>
                </div>
                <button class="btn btn-accent btn-sm" style="white-space:nowrap;margin-bottom:1px;" @click="startNewSchedule">+ Nova plantilla</button>
              </div>
              <!-- Una plantilla compartida no es reescriu des de la fitxa d'una persona: tocava l'horari de tothom -->
              <div v-if="altresAmbPlantilla > 0" class="text-small" style="margin-top:6px;padding:8px 10px;border-radius:8px;background:rgba(245,158,11,0.1);color:var(--color-text);">
                ⚠️ Aquesta plantilla la fan servir <strong>{{ altresAmbPlantilla }} persones més</strong>. Si canvies els dies,
                es crearà una plantilla nova només per a {{ scheduleUser?.name }} i la dels altres no es tocarà.
              </div>
            </div>

            <!-- Mode: crear nova plantilla -->
            <div v-else>
              <div class="form-group" style="display:flex;gap:8px;align-items:flex-end;">
                <div style="flex:1;">
                  <label class="form-label">Nom de la nova plantilla</label>
                  <!-- El nom surt sol de l'horari: així no hi ha dues maneres d'escriure el mateix. -->
                  <div class="form-input" style="background:var(--color-bg);" :style="{ color: nomNovaPlantilla ? 'var(--color-text)' : 'var(--color-text-muted)' }">
                    {{ nomNovaPlantilla || 'Es posarà sol quan omplis l\'horari' }}
                  </div>
                </div>
                <button class="btn btn-outline btn-sm" style="white-space:nowrap;margin-bottom:1px;" @click="isNewSchedule = false">← Plantilles</button>
              </div>
            </div>

            <!-- Horari rotatiu (opcional): l'horari canvia segons la setmana. Per defecte apagat: horari fix de sempre. -->
            <div style="margin-top:14px;padding:10px 12px;border:1px solid var(--color-border-light);border-radius:8px;">
              <label style="display:flex;gap:8px;align-items:center;cursor:pointer;">
                <input type="checkbox" :checked="rotatiu.actiu" style="width:15px;height:15px;" @change="activaRotatiu($event.target.checked, $event.target)" />
                <span><strong>Horari rotatiu</strong> <span class="text-small text-muted">— l'horari canvia segons la setmana (p. ex. la 1a setmana del mes al matí i la 2a a la tarda)</span></span>
              </label>
              <div v-if="rotatiu.actiu" style="margin-top:10px;">
                <div class="text-small" style="display:flex;flex-wrap:wrap;gap:14px;margin-bottom:8px;">
                  <label style="cursor:pointer;"><input type="radio" value="mes" v-model="rotatiu.mode" /> Per setmana del mes (1a, 2a…)</label>
                  <label style="cursor:pointer;"><input type="radio" value="alternes" v-model="rotatiu.mode" /> Setmanes alternes</label>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                  <button v-for="(w, i) in rotatiu.setmanes" :key="i" type="button" class="btn btn-sm"
                    :class="i === rotatiu.actual ? 'btn-primary' : 'btn-outline'" @click="canviaSetmana(i)">{{ etiquetaSetmana(i) }}</button>
                  <button v-if="rotatiu.setmanes.length < maxSetmanes" type="button" class="btn btn-outline btn-sm" title="Afegir una setmana més al cicle (còpia de l'actual)" @click="afegeixSetmana">+ setmana</button>
                  <button v-if="rotatiu.setmanes.length > 2" type="button" class="btn btn-outline btn-sm" style="color:var(--color-danger);" @click="treuSetmana">Treure la {{ etiquetaSetmana(rotatiu.actual).toLowerCase() }}</button>
                </div>
                <div v-if="rotatiu.mode === 'mes'" class="text-small text-muted" style="margin-top:8px;">
                  Cada setmana compta pel seu dilluns: la 1a és la que té el dilluns entre el dia 1 i el 7, la 2a entre el 8 i el 14… Si no defineixes les 5, es repeteix el cicle:
                  {{ repartimentMes }}.
                </div>
                <div v-else class="text-small" style="margin-top:8px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                  La <strong>setmana 1</strong> és la que comença el dilluns
                  <input class="form-input" type="date" v-model="rotatiu.inici" style="width:150px;" />
                  <span class="text-muted">i el cicle es repeteix cada {{ rotatiu.setmanes.length }} setmanes.</span>
                </div>
                <div class="text-small text-muted" style="margin-top:6px;">Estàs editant la <strong>{{ etiquetaSetmana(rotatiu.actual).toLowerCase() }}</strong>: els dies de sota són els d'aquesta setmana.</div>
              </div>
            </div>

            <!-- Aplicar un mateix horari a diversos dies d'un cop, en lloc d'anar un per un -->
            <div style="margin-top:14px;padding:10px 12px;background:var(--color-bg);border-radius:8px;">
              <div class="form-label" style="margin-bottom:6px;">Aplicar un horari a diversos dies</div>
              <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
                <input class="form-input" type="time" v-model="bulkStart" style="width:115px;" />
                <span>→</span>
                <input class="form-input" type="time" v-model="bulkEnd" style="width:115px;" />
                <button type="button" class="btn btn-outline btn-sm" :disabled="!bulkStart || !bulkEnd" @click="applyBulkSchedule([1,2,3,4,5])">Laborables (Dl-Dv)</button>
                <button type="button" class="btn btn-outline btn-sm" :disabled="!bulkStart || !bulkEnd" @click="applyBulkSchedule([1,2,3,4,5,6,0])">Tota la setmana</button>
                <button type="button" class="btn btn-outline btn-sm" :disabled="!bulkStart || !bulkEnd" @click="applyBulkSchedule([1,3,5])">Dl · Dc · Dv</button>
                <button type="button" class="btn btn-outline btn-sm" :disabled="!bulkStart || !bulkEnd" @click="applyBulkSchedule([2,4])">Dt · Dj</button>
              </div>
              <div class="text-small text-muted" style="margin-top:6px;">
                Posa l'hora d'entrada i sortida i tria a quins dies s'aplica. Després pots ajustar dies concrets a sota si cal.
              </div>
            </div>

            <!-- Editor de dies (comú als dos modes). Suporta jornades partides: diversos trams al mateix dia. -->
            <div v-for="(d, index) in scheduleForm.days" :key="index" style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--color-border-light);">
              <label style="width:100px;font-weight:500;">
                <input v-if="!isExtraTramo(index)" type="checkbox" v-model="d.active" style="width:14px;height:14px;margin-right:6px;" />
                <span v-else style="display:inline-block;width:20px;"></span>
                {{ isExtraTramo(index) ? '↳ tram' : (d.name || dayName(d.day)) }}
              </label>
              <input v-if="d.active" class="form-input" type="time" v-model="d.start" style="width:115px;" />
              <span v-if="d.active">→</span>
              <input v-if="d.active" class="form-input" type="time" v-model="d.end" style="width:115px;" />
              <span v-if="d.active" class="text-small text-muted">{{ formatHM(calcHours(d)) }}</span>
              <span v-else class="text-small text-muted">Descans</span>
              <button v-if="d.active" type="button" class="btn btn-outline btn-sm" title="Afegir una altra franja horària a aquest dia (jornada partida)" @click="addTramo(index)">+ franja</button>
              <button v-if="isExtraTramo(index)" type="button" class="btn btn-outline btn-sm" style="color:var(--color-danger);" title="Treure aquesta franja" @click="removeTramo(index)">✕</button>
            </div>

            <div style="margin-top:12px;display:flex;justify-content:space-between;align-items:center;">
              <span class="text-small"><strong>{{ rotatiu.actiu ? 'Mitjana setmanal:' : 'Total setmanal:' }}</strong> {{ formatHM(totalWeeklyHours) }}</span>
              <span class="text-small text-muted">Anual estimat: {{ (totalWeeklyHours / 37.5 * 1726).toFixed(0) }}h</span>
            </div>
            <DataCanviHorari v-if="scheduleUser?.work_schedule_id" v-model:canvi="canviHorari" :user-id="scheduleUser.id" />
            <div class="modal-footer">
              <button class="btn btn-outline" @click="showScheduleModal = false">{{ t('cancel') }}</button>
              <button class="btn btn-primary" @click="saveSchedule" :disabled="desantHorari">
                {{ desantHorari ? 'Desant…' : (isNewSchedule ? 'Crear i assignar' : t('save') + ' horari') }}
              </button>
            </div>
          </div>
        </div>
        <div v-if="showCalendarModal" class="modal-overlay" @click.self="showCalendarModal = false">
          <div class="modal" style="max-width:680px;">
            <div class="modal-header">
              <h3 class="modal-title">📆 Calendari laboral — {{ calendarUser?.name }}</h3>
              <button class="icon-btn" @click="showCalendarModal = false">✕</button>
            </div>
            <CalendarPdfViewer v-if="calendarUser" :worker="calendarUser" :schedule="calendarSchedule" />
            <div class="modal-footer">
              <button class="btn btn-outline" @click="showCalendarModal = false">{{ t('close') || 'Tancar' }}</button>
            </div>
          </div>
        </div>
        <div v-if="showCpModal" class="modal-overlay" @click.self="showCpModal = false">
          <div class="modal" style="max-width:640px;">
            <div class="modal-header">
              <h3 class="modal-title">📍 Codis Postals assignats — {{ cpUser?.name }}</h3>
              <button class="icon-btn" @click="showCpModal = false">✕</button>
            </div>
            <!-- Assignació actual. Abans es llegia d'una promesa sense esperar-la i aquesta caixa no sortia mai. -->
            <div v-if="activeCpAssignment" class="cp-actual">
              <div class="cp-actual-cap">
                <div class="text-small" style="color:var(--color-success);font-weight:700;">✓ Assignació actual</div>
                <button type="button" class="btn btn-outline btn-sm" :disabled="traientCp" @click="treuCpAssignment">
                  {{ traientCp ? 'Traient…' : '✕ Treure l’assignació' }}
                </button>
              </div>
              <div class="cp-xips">
                <span v-if="resumCps(activeCpAssignment.postal_codes).totaBcn" class="cp-xip fixa"><strong>🏙️ Tota Barcelona</strong> {{ activeCpAssignment.postal_codes.length }} CP</span>
                <template v-else>
                  <span v-for="cp in [...activeCpAssignment.postal_codes].sort()" :key="cp" class="cp-xip fixa"><strong>{{ cp }}</strong> {{ getCpZoneFn(cp) }}</span>
                </template>
              </div>
            </div>
            <div v-else class="text-small text-muted" style="margin-bottom:14px;">Aquesta persona encara no té cap codi postal assignat.</div>

            <h4 style="font-size:0.9rem;margin-bottom:8px;">{{ activeCpAssignment ? 'Canviar l’assignació' : 'Nova assignació' }}</h4>
            <!-- Triats: a dalt i amb ✕, perquè es vegi d'un cop d'ull què es desarà -->
            <div class="cp-triats">
              <span class="text-small" style="font-weight:700;">Triats ({{ newCpForm.postal_codes.length }}):</span>
              <span v-if="!newCpForm.postal_codes.length" class="text-small text-muted">cap — tria'n a la llista de sota</span>
              <span v-if="resumCps(newCpForm.postal_codes).totaBcn" class="cp-xip triat"><strong>🏙️ Tota Barcelona</strong> {{ newCpForm.postal_codes.length }} CP</span>
              <template v-else>
                <span v-for="cp in [...newCpForm.postal_codes].sort()" :key="cp" class="cp-xip triat">
                  <strong>{{ cp }}</strong> {{ getCpZoneFn(cp) }}
                  <button type="button" class="cp-treu" :title="'Treure ' + cp" @click="toggleCp(cp)">✕</button>
                </span>
              </template>
              <button v-if="newCpForm.postal_codes.length" type="button" class="btn btn-outline btn-sm" @click="newCpForm.postal_codes = []">Treure'ls tots</button>
            </div>
            <div class="cp-cerca-fila">
              <input v-model="cercaCp" type="search" class="form-input" placeholder="🔍 Cerca per codi o barri (p. ex. «sants», «gràcia», «08015»)" />
              <!-- Amb una cerca, selecciona només els que es veuen (p. ex. tot l'Eixample); sense, tots. -->
              <button type="button" class="btn btn-outline btn-sm cp-tots" :disabled="!cpsPerAfegir" @click="seleccionaTotsCp">
                {{ cercaCp.trim() ? `Seleccionar els ${cpsFiltrats.length} trobats` : 'Seleccionar tots' }}
              </button>
            </div>
            <div class="cp-graella">
              <button v-for="cp in cpsFiltrats" :key="cp.code" type="button" class="cp-opcio" :class="{ sel: newCpForm.postal_codes.includes(cp.code) }" @click="toggleCp(cp.code)">
                <span class="cp-codi">{{ newCpForm.postal_codes.includes(cp.code) ? '✓ ' : '' }}{{ cp.code }}</span>
                <span class="cp-barri">{{ cp.zone }}</span>
                <span class="cp-qui" :title="'Persones que ja tenen aquest codi assignat'">👥 {{ cobertura[cp.code] || 0 }}</span>
              </button>
              <div v-if="!cpsFiltrats.length" class="text-small text-muted" style="grid-column:1/-1;padding:8px;">Cap codi coincideix amb «{{ cercaCp }}»</div>
            </div>
            <div class="form-date-row" style="margin-bottom:12px;">
              <div class="form-group">
                <label class="form-label">Vàlid des de</label>
                <input class="form-input" type="date" v-model="newCpForm.valid_from" />
              </div>
              <div class="form-group">
                <label class="form-label">Vàlid fins a <span class="text-muted">(buit = indefinit)</span></label>
                <input class="form-input" type="date" v-model="newCpForm.valid_to" />
              </div>
            </div>
            <button class="btn btn-primary" @click="saveCpAssignment" :disabled="!newCpForm.postal_codes.length || !newCpForm.valid_from">
              Desar l'assignació ({{ newCpForm.postal_codes.length }} codi{{ newCpForm.postal_codes.length === 1 ? '' : 's' }})
            </button>
          </div>
        </div>
        <div v-if="showPointsModal" class="modal-overlay" @click.self="showPointsModal = false">
          <div class="modal" style="max-width:650px;">
            <div class="modal-header" style="background:linear-gradient(135deg,rgba(59,130,246,0.06),rgba(16,185,129,0.04));border-radius:12px 12px 0 0;">
              <div>
                <h3 class="modal-title">📍 On pot fitxar — {{ pointsUser?.name }}</h3>
                <div class="text-small text-muted">Treballador ambulatori · {{ pointsUser?.job_profile }}</div>
              </div>
              <button class="icon-btn" @click="showPointsModal = false">✕</button>
            </div>

            <!-- Current Centers -->
            <div v-if="userCenters.length" style="padding:16px 16px 0;">
              <h4 style="font-size:0.85rem;margin-bottom:8px;">🏢 Centres assignats ({{ userCenters.length }})</h4>
              <div v-for="center in userCenters" :key="center.id" style="display:flex;align-items:center;gap:12px;padding:10px;border:1px solid var(--color-border-light);border-radius:8px;margin-bottom:8px;background:rgba(59,130,246,0.04);">
                <div style="font-size:1.2rem;">🏢</div>
                <div style="flex:1;">
                  <div style="font-weight:600;font-size:0.85rem;">{{ center.name }}</div>
                  <div class="text-small text-muted">{{ center.work_locations?.length || 0 }} punts on pot fitxar dins del centre</div>
                </div>
                <button class="btn btn-danger btn-sm" @click="removeCenter(center.id)" title="Treure aquest centre">✕</button>
              </div>
            </div>

            <!-- Current Points -->
            <div v-if="userPoints.length" style="padding:16px 16px 0;">
              <h4 style="font-size:0.85rem;margin-bottom:8px;">📍 Altres punts on pot fitxar ({{ userPoints.length }})</h4>
              <div v-for="pt in userPoints" :key="pt.id" style="display:flex;align-items:center;gap:12px;padding:10px;border:1px solid var(--color-border-light);border-radius:8px;margin-bottom:8px;background:rgba(76,175,80,0.03);">
                <div style="font-size:1.2rem;">📍</div>
                <div style="flex:1;">
                  <div style="font-weight:600;font-size:0.85rem;">{{ pt.name }}</div>
                  <div class="text-small text-muted" style="font-family:monospace;">{{ Number(pt.lat).toFixed(6) }}, {{ Number(pt.lng).toFixed(6) }} · ⊘ {{ pt.radius }}m</div>
                </div>
                <button class="btn btn-danger btn-sm" @click="removePoint(pt.id)" title="Treure aquest punt">✕</button>
              </div>
            </div>
        
            <div v-if="!userPoints.length && !userCenters.length" style="padding:16px;text-align:center;" class="text-muted">
              Encara no hi ha cap lloc on pugui fitxar. Afegeix-hi un centre o un punt aquí sota.
            </div>

            <div style="padding:0 16px; margin-top:16px;">
              <div style="display:flex;flex-wrap:wrap;gap:12px;border-bottom:2px solid var(--color-border-light);margin-bottom:12px;">
                <button :style="{padding:'8px 12px', background:'none', border:'none', cursor:'pointer', fontWeight:'600', color: pointsTab === 'center' ? 'var(--color-primary)' : 'var(--color-muted)', borderBottom: pointsTab === 'center' ? '3px solid var(--color-primary)' : 'none', marginBottom:'-2px'}" @click="pointsTab = 'center'">🏢 Un centre de la llista</button>
                <button :style="{padding:'8px 12px', background:'none', border:'none', cursor:'pointer', fontWeight:'600', color: pointsTab === 'manual' ? 'var(--color-primary)' : 'var(--color-muted)', borderBottom: pointsTab === 'manual' ? '3px solid var(--color-primary)' : 'none', marginBottom:'-2px'}" @click="pointsTab = 'manual'">📍 Un altre punt</button>
              </div>
            </div>

            <!-- Add Center Tab -->
            <div v-if="pointsTab === 'center'" style="padding:0 16px 16px;">
              <div class="form-group">
                <label class="form-label">Tria un centre ambulatori</label>
                <select class="form-select" v-model="newCenterId">
                  <option value="">— Tria un centre —</option>
                  <option v-for="c in ambulatoryCentersList" :key="c.id" :value="c.id">{{ c.name }} ({{ c.work_locations?.length || 0 }} coords)</option>
                </select>
              </div>
              <button class="btn btn-primary" @click="addCenter" :disabled="!newCenterId">+ Assignar el centre</button>
            </div>

            <!-- Add Manual Point Tab -->
            <div v-if="pointsTab === 'manual'" style="padding:0 16px 16px;">
              <div class="form-group">
                <label class="form-label">Nom del punt manual</label>
                <input class="form-input" v-model="newPoint.name" placeholder="p.ex. Clínica Sant Pau" />
              </div>
              <div style="display:flex;flex-wrap:wrap;gap:12px;">
                <div class="form-group" style="flex:1 1 120px;">
                  <label class="form-label">Latitud</label>
                  <input class="form-input" type="number" step="0.000001" v-model.number="newPoint.lat" />
                </div>
                <div class="form-group" style="flex:1 1 120px;">
                  <label class="form-label">Longitud</label>
                  <input class="form-input" type="number" step="0.000001" v-model.number="newPoint.lng" />
                </div>
                <div class="form-group" style="flex:1 1 80px;">
                  <label class="form-label">Distància permesa (metres)</label>
                  <input class="form-input" type="number" v-model.number="newPoint.radius" min="50" max="1000" />
                </div>
              </div>
              <div class="text-small text-muted" style="margin-bottom:12px;">
                💡 Podeu obtenir coordenades des de Google Maps (clic dret → coordenades). Radi recomanat: 50-200m.
              </div>
              <button class="btn btn-primary" @click="addPoint" :disabled="!newPoint.name || !newPoint.lat || !newPoint.lng">+ Afegir el punt</button>
            </div>
          </div>
        </div>
        <div v-if="showMuniModal" class="modal-overlay" @click.self="showMuniModal = false">
          <div class="modal" style="max-width:650px;">
            <div class="modal-header" style="background:linear-gradient(135deg,rgba(147,51,234,0.06),rgba(59,130,246,0.04));border-radius:12px 12px 0 0;">
              <div>
                <h3 class="modal-title">🏘️ Termes Municipals — {{ muniUser?.name }}</h3>
                <div class="text-small text-muted">Domiciliari del Vallès · El fitxatge és vàlid en qualsevol punt del terme municipal</div>
              </div>
              <button class="icon-btn" @click="showMuniModal = false">✕</button>
            </div>

            <!-- Active assignment -->
            <div v-if="activeMuniAssignment" style="padding:16px 16px 0;">
              <div style="background:rgba(147,51,234,0.07);border-radius:8px;padding:12px;border-left:3px solid rgba(147,51,234,0.6);margin-bottom:12px;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                  <div class="text-small" style="color:rgba(147,51,234,1);font-weight:600;">Assignació activa</div>
                  <button type="button" class="btn btn-outline btn-sm" :disabled="traientMuni" @click="treuMuniAssignment">
                    {{ traientMuni ? 'Traient…' : '✕ Treure l’assignació' }}
                  </button>
                </div>
                <div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap;">
                  <span v-for="muni in activeMuniAssignment.municipalities" :key="muni"
                    style="background:rgba(147,51,234,0.1);border:1px solid rgba(147,51,234,0.2);border-radius:6px;padding:4px 8px;font-size:0.78rem;font-weight:500;">
                    {{ getMuniName(muni) }}
                  </span>
                </div>
                <div class="text-small text-muted" style="margin-top:6px;">Des de {{ activeMuniAssignment.valid_from }}{{ activeMuniAssignment.valid_to ? ' fins ' + activeMuniAssignment.valid_to : ' (indefinit)' }}</div>
              </div>
            </div>

            <!-- New assignment -->
            <div style="padding:16px;">
              <h4 style="font-size:0.85rem;margin-bottom:12px;">Nova assignació de termes municipals</h4>
              <div class="form-label mb-sm">Municipis del Vallès</div>
              <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:6px;max-height:250px;overflow-y:auto;border:1px solid var(--color-border-light);border-radius:8px;padding:10px;">
                <label v-for="muni in municipalityList" :key="muni.code" style="display:flex;align-items:center;gap:6px;font-size:0.82rem;cursor:pointer;padding:4px 0;">
                  <input type="checkbox" :value="muni.code" v-model="newMuniForm.municipalities" style="width:14px;height:14px;" />
                  <span>{{ muni.name }}</span>
                </label>
              </div>
              <div class="text-small text-muted mt-sm" v-if="newMuniForm.municipalities.length">
                Seleccionats: {{ newMuniForm.municipalities.map(c => getMuniName(c)).join(', ') }}
              </div>
              <div class="form-date-row" style="margin-top:12px;">
                <div class="form-group">
                  <label class="form-label">Vàlid des de</label>
                  <input class="form-input" type="date" v-model="newMuniForm.valid_from" />
                </div>
                <div class="form-group">
                  <label class="form-label">Vàlid fins a <span class="text-muted">(buit = indefinit)</span></label>
                  <input class="form-input" type="date" v-model="newMuniForm.valid_to" />
                </div>
              </div>
              <button class="btn btn-primary" @click="saveMuniAssignment" :disabled="!newMuniForm.municipalities.length || !newMuniForm.valid_from" style="margin-top:8px;">
                Desar assignació
              </button>
            </div>
          </div>
        </div>
        </div>

        <div v-show="pestanyaFitxa === 'acces'">
        <div class="form-group" v-if="editingUser && editingUser.active && !(editingUser.role === 'admin' && !authStore.isAdmin)">
          <label class="form-label">Contrasenya</label>
          <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <button type="button" class="btn btn-secondary btn-sm" @click="restableixContrasenya(editingUser)">🔑 Restablir contrasenya</button>
            <span class="text-small text-muted">Genera una contrasenya nova i l'envia per correu; en entrar, l'app li demana que se'n posi una de pròpia.</span>
          </div>
        </div>
        <!-- SEGON FACTOR. Direcció (01-08-2026): l'ha de poder activar l'admin O RRHH per a
             cada usuari. Dos mètodes, i la tria no és de gust: depèn del dispositiu amb què
             entra la persona. Vegeu el text d'ajuda de sota. -->
        <div class="form-group" v-if="editingUser && potGestionar2fa">
          <label class="form-label">Segon factor d'autenticació</label>
          <div style="display:flex;gap:14px;flex-wrap:wrap;align-items:center;">
            <label style="display:flex;align-items:center;gap:5px;font-size:0.85rem;cursor:pointer;">
              <input type="radio" value="dispositiu" v-model="form.second_factor" :disabled="desant2fa" />
              Tauleta corporativa
            </label>
            <label style="display:flex;align-items:center;gap:5px;font-size:0.85rem;cursor:pointer;">
              <input type="radio" value="totp" v-model="form.second_factor" :disabled="desant2fa" />
              App d'autenticació (codi de 6 xifres)
            </label>
            <button type="button" class="btn btn-secondary btn-sm" :disabled="desant2fa" @click="desa2fa">
              {{ desant2fa ? 'Desant…' : 'Aplicar' }}
            </button>
            <span v-if="form.second_factor === 'totp'"
                  :style="{ background: form.totp_confirmed ? '#ecfdf5' : '#fffbeb',
                            color: form.totp_confirmed ? '#065f46' : '#92400e',
                            border: '1px solid ' + (form.totp_confirmed ? '#a7f3d0' : '#fde68a'),
                            borderRadius: '6px', padding: '2px 8px', fontSize: '.78rem' }">
              {{ form.totp_confirmed ? '✓ Ja l\'ha configurat' : 'Pendent que la persona l\'enroli' }}
            </span>
          </div>
          <div v-if="msg2fa" class="text-small" :style="{ color: ok2fa ? '#94a3b8' : '#be123c' }"
               style="margin-top:4px;">{{ msg2fa }}</div>
          <div class="text-small text-muted" style="margin-top:2px;">
            <strong>Tauleta corporativa</strong>: el segon factor és el propi dispositiu de
            l'empresa; qui el porta no ha d'escriure res.
            <strong>App d'autenticació</strong>: per a qui treballa des d'un ordinador o des
            del seu mòbil. La persona l'enrola des del seu perfil i rep 10 codis de
            recuperació d'un sol ús per si perd el telèfon.
          </div>
        </div>

        <!-- FITXATGE AUTOMÀTIC (Direcció, 20-10-2026): per a gerència, que s'oblidava de fitxar.
             Només admin. L'app crea cada dia l'entrada i la sortida amb l'horari del dia. -->
        <div class="form-group" v-if="editingUser && authStore.isAdmin">
          <label class="form-label">Fitxatge automàtic</label>
          <label style="display:flex;align-items:center;gap:8px;font-size:0.85rem;cursor:pointer;">
            <input type="checkbox" :checked="fitxatgeAutomatic" :disabled="desantFitxatgeAuto" @change="canviaFitxatgeAutomatic($event)" style="width:16px;height:16px;" />
            {{ fitxatgeAutomatic ? '🤖 Activat: no ha de fitxar' : 'Desactivat: fitxa com sempre' }}
          </label>
          <div class="text-small text-muted" style="margin-top:2px;">
            Pensat per a gerència. Cada dia laborable, a les 23:30, l'app li crea l'entrada i la sortida de
            l'horari del dia (el del quadrant o el de la fitxa), ja aprovades. Els festius, els permisos de dia
            sencer i els dies que ja hagi fitxat la persona no es toquen.
          </div>
        </div>

        <!-- COMPTE A DOMI. L'alta individual l'aprovisiona sola, però la càrrega massiva no
             (vuitanta crides HTTP no caben en una petició web). Sense aquest bloc, després
             d'una càrrega la plantilla és a RRHH i no a domi, i no ho sap ningú. -->
        <div class="form-group" v-if="editingUser && esDomiciliari">
          <label class="form-label">Compte a Domiciliària</label>
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <span v-if="form.domi_provisioned_at"
                  style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;border-radius:6px;padding:2px 8px;font-size:.78rem;">
              ✓ Creat{{ form.domi_username ? ' · ' + form.domi_username : '' }}
            </span>
            <span v-else
                  style="background:#fffbeb;color:#92400e;border:1px solid #fde68a;border-radius:6px;padding:2px 8px;font-size:.78rem;">Encara NO té compte a domi</span>
            <button type="button" class="btn btn-secondary btn-sm"
                    :disabled="provisionant" @click="provisionaDomi">
              {{ provisionant ? 'Creant…' : (form.domi_provisioned_at ? 'Tornar a sincronitzar' : 'Crear compte a domi') }}
            </button>
          </div>
          <div v-if="provisioMsg" class="text-small" :style="{ color: provisioOk ? '#94a3b8' : '#be123c' }"
               style="margin-top:4px;">{{ provisioMsg }}</div>
          <div class="text-small text-muted" style="margin-top:2px;">
            Sense compte a domi, la persona no pot entrar-hi ni se li poden programar visites.
          </div>
        </div>

        </div>
        <!-- Error en desar: fora de les pestanyes perquè es vegi sempre, sigui on sigui el camp. -->
        <div v-if="errorDesar" class="error-desar" role="alert">
          <strong>{{ errorDesar }}</strong>
          <ul v-if="Object.keys(errorsCamp).length">
            <li v-for="(msg, camp) in errorsCamp" :key="camp">{{ nomCamp(camp) }}: {{ msg }}</li>
          </ul>
        </div>
        <div class="modal-footer" v-show="!pestanyaIncrustada">
          <button class="btn btn-outline" @click="showEditModal = false" :disabled="isSaving">{{ t('cancel') }}</button>
          <button class="btn btn-primary" @click="saveUser" :disabled="isSaving">
            {{ isSaving ? 'Guardant...' : t('save') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Schedule Editor Modal -->

    <!-- CSV Import Modal -->
    <!-- Calendari laboral (PDF incrustat, no descarregable) -->

    <div v-if="showCsvModal" class="modal-overlay" @click.self="showCsvModal = false">
      <div class="modal" style="max-width:700px;">
        <div class="modal-header">
          <h3 class="modal-title">📥 Importar treballadors des de CSV</h3>
          <button class="icon-btn" @click="showCsvModal = false">✕</button>
        </div>
        <div class="form-group">
          <label class="form-label">Format esperat</label>
          <code style="display:block;background:var(--color-bg);padding:12px;border-radius:8px;font-size:0.8rem;line-height:1.8;">
            nom;email;dni;codi_postal;horari_id;data_alta;tipus_treball<br>
            Maria López;maria.lopez@crtbcn.cat;12345678A;08001;1;2024-01-15;DOMICILIARIA
          </code>
        </div>
        <div class="form-group" style="position:relative;">
          <div style="border:2px dashed var(--color-border);border-radius:12px;padding:32px;text-align:center;cursor:pointer;" @click="$refs.csvFile.click()" @dragover.prevent @drop.prevent="handleDrop">
            <p style="font-size:1.5rem;margin-bottom:8px;">📄</p>
            <p>Arrossegueu el fitxer CSV aquí o feu clic per seleccionar</p>
          </div>
          <input ref="csvFile" type="file" accept=".csv" @change="handleFileSelect" style="display:none;" />
        </div>
        <div v-if="csvPreview.length" class="form-group">
          <label class="form-label">Vista prèvia ({{ csvPreview.length }} treballadors)</label>
          <div class="table-container" style="max-height:200px;overflow-y:auto;">
            <table>
              <thead><tr><th>Nom</th><th>Email</th><th>DNI</th><th>Contrasenya / Hash</th><th>Tipus</th></tr></thead>
              <tbody>
                <tr v-for="(row, i) in csvPreview" :key="i">
                  <td>{{ row.name }}</td><td>{{ row.email }}</td><td>{{ row.dni }}</td>
                  <td style="font-family:monospace;font-size:0.7rem;">{{ row.password ? '✓ [Present]' : '— [Auto]' }}</td>
                  <td>{{ row.work_type }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline" @click="showCsvModal = false; csvPreview = []; importResults = []">{{ t('cancel') }}</button>
          <button class="btn btn-accent" @click="importCsv" :disabled="!csvPreview.length">Importar {{ csvPreview.length }} treballadors</button>
        </div>
        <div v-if="importResults.length" style="margin-top:16px;border-top:2px solid var(--color-accent);padding-top:16px;">
          <h4 style="color:var(--color-success);margin-bottom:8px;">✓ {{ importResults.length }} treballadors importats!</h4>
          <div class="table-container" style="max-height:200px;overflow-y:auto;">
            <table>
              <thead><tr><th>Nom</th><th>Email (usuari)</th><th>Contrasenya</th></tr></thead>
              <tbody>
                <tr v-for="r in importResults" :key="r.email">
                  <td>{{ r.name }}</td><td><code>{{ r.email }}</code></td>
                  <td><code style="background:rgba(76,175,80,0.1);padding:2px 8px;border-radius:4px;font-weight:600;">{{ r.password }}</code></td>
                </tr>
              </tbody>
            </table>
          </div>
          <button class="btn btn-primary btn-sm mt-md" @click="showCsvModal = false; importResults = []">Tancar</button>
        </div>
      </div>
    </div>

    <!-- CP Assignment Modal (DOMICILIARIA) -->

    <!-- ═══ AMBULATORY POINTS MODAL ═══ -->

    <!-- ═══ MUNICIPAL ASSIGNMENT MODAL (DOMICILIARIA_VALLES) ═══ -->
  </div>
</template>

<script setup>
import FrasesRapides from '../components/FrasesRapides.vue'
import { confirma, demana } from '../utils/dialegs'
import { avisa } from '../utils/avisos'
import { nomHorari } from '../utils/nomHorari'
import { ref, computed, reactive, onMounted, onUnmounted, watch, nextTick } from 'vue'
import DataCanviHorari from '../components/DataCanviHorari.vue'
import { canviNou, campsCanvi } from '../utils/canviHorari'
import { useRoute } from 'vue-router'
import { useEstatUrl } from '../composables/useEstatUrl'
import { db } from '../services/db'
import api from '../services/apiClient'
import { auditLog } from '../services/audit'
import { useAuthStore } from '../stores/auth'
import { i18n } from '../i18n'
import { getPostalCodeList, BARCELONA_POSTAL_CODES, getMunicipalityList, VALLES_MUNICIPALITIES } from '../services/geolocation'
import { resumCps, textCps } from '../utils/resumCps'
import { csvTreballadors } from '../utils/exportaTreballadors'
import { reavaluaZonaPersona, textReavaluats } from '../utils/reavaluaZona'
import CalendarPdfViewer from '../components/CalendarPdfViewer.vue'
import RevisarNomsModal from '../components/RevisarNomsModal.vue'
import CpEnBlocModal from '../components/CpEnBlocModal.vue'
import ResumJornada from '../components/ResumJornada.vue'
import { formatHM } from '../utils/formatHours'

const authStore = useAuthStore()
const t = (key) => i18n.t(key)
const postalCodes = getPostalCodeList()
const municipalityList = getMunicipalityList()
const showEditModal = ref(false), showScheduleModal = ref(false), showCsvModal = ref(false), isSaving = ref(false)
const editingUser = ref(null), scheduleUser = ref(null)
const ratioPct = ref(30), ratioActual = ref(0.30), ratioPendent = ref(null), ratioPendentDes = ref(null)
const jornadaPct = ref(0), ratioCapTope = ref(0.50)
const aplicantRatio = ref(false), ratioMsg = ref(''), ratioErr = ref('')
const maxPactablePct = computed(() => Math.min(50, Math.floor(ratioCapTope.value * 100)))
const minPactablePct = computed(() => 0)
const esJornadaCompleta = computed(() => {
  const sch = schedules.value.find(s => s.id === form.work_schedule_id)
  return !!sch && Number(sch.total_hours_weekly) >= 37.5 - 0.01
})
// ── % de jornada del contracte (historial, trams i saldo mensual; ho calcula el servidor) ──
const PCTS_JORNADA = Array.from({ length: 21 }, (_, i) => 50 + i * 2.5)
const jornadaAny = ref(null), modulPrevi = ref(null), modulError = ref('')
const nouPct = ref(''), nouDesDe = ref(''), nouMotiu = ref(''), desantJornada = ref(false)
// Es pot escriure en hores setmanals: 20 h ÷ 37,5 h = 53,33%.
const nouHores = computed(() => (nouPct.value === '' || nouPct.value == null ? '' : Math.round(Number(nouPct.value) * 37.5) / 100))
function posaHores(h) {
  const n = Number(h)
  nouPct.value = h === '' || !(n > 0) ? '' : Math.round(n / 37.5 * 10000) / 100
}
const fmtHores = (h) => `${Number(h).toLocaleString('ca-ES', { maximumFractionDigits: 2 })} h`
// El recuadre ensenya el % que s'està escrivint; si no, el vigent.
const modulJornada = computed(() => (nouPct.value ? modulPrevi.value : null) || jornadaAny.value?.modul || null)
const fmtPct = (p) => Number(p).toLocaleString('ca-ES', { maximumFractionDigits: 2 })
const fmtMin = (m) => `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')} min`
const fmtData = (d) => (d ? d.split('-').reverse().join('/') : '')
const avuiMadrid = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Europe/Madrid' })
// El % que es dedueix de l'horari assignat (hores setmanals ÷ 37,5), com fins ara.
const pctHorari = computed(() => {
  const sch = schedules.value.find(s => s.id === form.work_schedule_id)
  return sch ? Math.round(Number(sch.total_hours_weekly) / 37.5 * 1000) / 10 : null
})
const avisHorariPct = computed(() => {
  const pct = jornadaAny.value?.vigent?.pct
  if (pct == null || pctHorari.value == null || Math.abs(pctHorari.value - pct) < 1) return ''
  return `L'horari assignat equival al ${fmtPct(pctHorari.value)}% i el contracte és del ${fmtPct(pct)}%. Reviseu l'horari.`
})
async function carregaJornadaAny(userId) {
  jornadaAny.value = null
  try { jornadaAny.value = await db.getJornadaUsuari(userId, new Date().getFullYear()) } catch (e) { /* sense dades, es queda buit */ }
}
async function desaCanviJornada() {
  modulError.value = ''
  desantJornada.value = true
  try {
    await db.addJornadaUsuari(editingUser.value.id, { pct: Number(nouPct.value), valid_from: nouDesDe.value, motiu: nouMotiu.value || null })
    auditLog(authStore.userId, 'JORNADA_CONTRACTE', 'user', editingUser.value.id, `Jornada ${nouPct.value}% des del ${nouDesDe.value}`)
    nouPct.value = ''; nouMotiu.value = ''; nouDesDe.value = avuiMadrid()
    await carregaJornadaAny(editingUser.value.id)
    avisa('Canvi de jornada desat.', 'ok')
  } catch (e) {
    modulError.value = `No s'ha desat el canvi de jornada: ${e?.message || 'error del servidor.'}`
    avisa(modulError.value, 'error')
  } finally {
    desantJornada.value = false
  }
}
async function esborraCanviJornada(h) {
  if (!(await confirma(`Treure el canvi al ${fmtPct(h.pct)}% des del ${fmtData(h.valid_from)}? Feu-ho només si es va entrar per error.`))) return
  try {
    await db.removeJornadaUsuari(editingUser.value.id, h.id)
    await carregaJornadaAny(editingUser.value.id)
  } catch (e) {
    avisa(`No s'ha pogut treure el canvi: ${e?.message || 'error del servidor.'}`, 'error')
  }
}
async function carregaJornadaTope(userId){
  try {
    const r = await api.get(`/v1/pacte-complementaries/info/${userId}`)
    jornadaPct.value = r.jornada_pct; ratioCapTope.value = r.ratio_cap_tope
    if (ratioPct.value > maxPactablePct.value) ratioPct.value = maxPactablePct.value
    if (ratioPct.value < minPactablePct.value) ratioPct.value = minPactablePct.value
  } catch(e){ /* si no hi ha info, es queda amb els valors per defecte */ }
}
async function aplicaRatio(){
  aplicantRatio.value = true; ratioMsg.value = ''; ratioErr.value = ''
  try {
    const r = await api.post('/v1/pacte-complementaries/ratio', { user_id: editingUser.value.id, ratio: ratioPct.value / 100 })
    ratioActual.value = r.ratio_actual; ratioPendent.value = r.ratio_pendent; ratioPendentDes.value = r.efecte
    if (r.jornada_pct != null) jornadaPct.value = r.jornada_pct
    ratioMsg.value = r.missatge
  } catch(e){ ratioErr.value = e?.response?.data?.message || 'No s\'ha pogut aplicar.' }
  finally { aplicantRatio.value = false }
}
const showCalendarModal = ref(false), calendarUser = ref(null)
const calendarSchedule = computed(() => schedules.value.find(s => s.id === calendarUser.value?.work_schedule_id) || null)
function openCalendarModal(user) { calendarUser.value = user; showCalendarModal.value = true }
const searchQuery = ref('')
useEstatUrl('cerca', searchQuery)
const sortKey = ref('name')
const sortDir = ref(1)

const workers = ref([])
const schedules = ref([])
const specialtiesCatalog = ref([])
/* Lots i departaments: el quadre de disponibilitat s'hi filtra, i sense assignació una
   persona no surt a cap filtre. Es carreguen de l'endpoint de filtres del quadre per no
   duplicar el catàleg en dos llocs. */
const pendentsDomi = ref(0)
const provisionantTanda = ref(false)

/** Quants domiciliaris no tenen encara compte a domi. Es recompta des de la plantilla. */
function recomptaPendentsDomi () {
  pendentsDomi.value = (workers.value || []).filter(u =>
    u.role === 'worker' && String(u.work_type || '').startsWith('DOMICILIARIA') &&
    u.active && !u.domi_provisioned_at
  ).length
}

/**
 * Crea a domi tots els comptes que falten. Va per tandes perquè cada alta és una crida HTTP
 * amb timeout: fer-les totes en una petició la faria caure pel mig. El bucle s'atura quan el
 * servidor diu que no continuï —o sigui, quan una tanda no ha aconseguit crear-ne CAP—,
 * perquè insistir només repetiria el mateix error.
 */
async function provisionaTanda () {
  provisionantTanda.value = true
  const errors = []
  let fets = 0
  try {
    for (let volta = 0; volta < 20; volta++) {
      const r = await api.post('/v1/users/provisiona-domi-pendents', {})
      fets += r.fets || 0
      if (r.errors?.length) errors.push(...r.errors)
      pendentsDomi.value = r.queden ?? 0
      if (!r.continua) break
    }
    await fetchData()
    recomptaPendentsDomi()
    alert(errors.length
      ? `S'han creat ${fets} compte(s). Han fallat:\n\n` + errors.slice(0, 10).join('\n')
      : `Fet: ${fets} compte(s) creats a domi.`)
  } catch (e) {
    alert('No s\'ha pogut completar: ' + (e?.data?.error || e?.message || 'error desconegut'))
  } finally {
    provisionantTanda.value = false
  }
}

const desant2fa = ref(false)
const msg2fa = ref('')
const ok2fa = ref(true)

/* Qui pot canviar el segon factor d'algú: administració i RRHH. Coordinació no —decidir com
   entra una persona a l'aplicació és administració de comptes, no direcció del dia a dia—,
   i el backend ho talla igualment. */
const potGestionar2fa = computed(() => ['admin', 'hr'].includes(authStore.user?.role))

async function desa2fa () {
  desant2fa.value = true
  msg2fa.value = ''
  try {
    const r = await api.put(`/v1/users/${editingUser.value.id}/2fa`, { method: form.second_factor })
    ok2fa.value = true
    msg2fa.value = r.message || 'Segon factor actualitzat.'
  } catch (e) {
    ok2fa.value = false
    msg2fa.value = e?.data?.message || e?.message || 'No s\'ha pogut canviar el segon factor.'
  } finally {
    desant2fa.value = false
  }
}

// Fitxatge automàtic (gerència): només admin; es desa en el moment, a part de la fitxa.
const fitxatgeAutomatic = ref(false)
const desantFitxatgeAuto = ref(false)
async function canviaFitxatgeAutomatic(ev) {
  const actiu = ev.target.checked
  const nom = editingUser.value?.name
  const missatge = actiu
    ? `Activar el fitxatge automàtic per a ${nom}? Ja no haurà de fitxar: l'app li crearà cada dia l'entrada i la sortida del seu horari.`
    : `Desactivar el fitxatge automàtic per a ${nom}? A partir de demà haurà de tornar a fitxar.`
  if (!await confirma(missatge)) { ev.target.checked = !actiu; return }
  desantFitxatgeAuto.value = true
  try {
    await api.put(`/v1/users/${editingUser.value.id}/fitxatge-automatic`, { actiu })
    fitxatgeAutomatic.value = actiu
    avisa(actiu ? '✅ Fitxatge automàtic activat.' : '✅ Fitxatge automàtic desactivat.')
  } catch (e) {
    ev.target.checked = !actiu
    avisa(e?.message || "No s'ha pogut canviar.", 'error')
  } finally {
    desantFitxatgeAuto.value = false
  }
}

const provisionant = ref(false)
const provisioMsg = ref('')
const provisioOk = ref(true)

/* Només el personal domiciliari té compte a domi: per a la resta, el bloc no es pinta. */
const esDomiciliari = computed(() =>
  form.role === 'worker' && String(form.work_type || '').startsWith('DOMICILIARIA'))

async function provisionaDomi () {
  provisionant.value = true
  provisioMsg.value = ''
  try {
    const r = await api.post(`/v1/users/${editingUser.value.id}/provisiona-domi`, {})
    form.domi_username = r.domi_username
    form.domi_provisioned_at = r.domi_provisioned_at
    provisioOk.value = true
    provisioMsg.value = 'Compte creat a domi: ' + (r.domi_username || '')
  } catch (e) {
    /* Que es vegi el motiu. Un botó que no fa res i no diu res és pitjor que no tenir-lo. */
    provisioOk.value = false
    provisioMsg.value = e?.data?.error || e?.message || 'No s\'ha pogut crear el compte a domi.'
  } finally {
    provisionant.value = false
  }
}

const lotsCatalog = ref([])
const departmentsCatalog = ref([])
const ambulatoryCentersList = ref([])
const extraData = ref({}) // Stores assignments and points per worker

// Filtres d'àmbit i d'estat (es desen a la URL, com la cerca).
const filtreAmbit = ref('')
const filtreEstat = ref('')
const filtreEntitat = ref('')
useEstatUrl('ambit', filtreAmbit)
useEstatUrl('entitat', filtreEntitat)
useEstatUrl('estat', filtreEstat)
const senseAcces = (u) => u.acces_app === false || u.acces_app === 0
const passaAmbit = (u) => {
  const a = filtreAmbit.value
  if (!a) return true
  if (a === 'SENSE') return !u.work_type
  if (a === 'DOMI_TOTA') return String(u.work_type || '').startsWith('DOMICILIARIA')
  return u.work_type === a
}
// Entitat de la fitxa (CRIL, CRT o totes dues) i Hospital (departament de modalitat HOSP).
const NOMS_ROL = { hr: 'RRHH', admin: 'Superior', coordinator: 'Coordinació' }
function nomRol(r) { return NOMS_ROL[r] || r }
const NOMS_ENTITAT = { CRIL: 'CRIL', CRT: 'CRT', CRIL_CRT: 'CRIL i CRT' }
const nomEntitat = (e) => NOMS_ENTITAT[e] || 'CRT'
const esHospital = (u) => (u.departments || []).some(d => d.modality === 'HOSP' || String(d.code || '').startsWith('HOSP'))
const passaEntitat = (u) => {
  const e = filtreEntitat.value
  if (!e) return true
  if (e === 'HOSP') return esHospital(u)
  return (u.entitat || 'CRT') === e
}
const passaEstat = (u) => {
  const e = filtreEstat.value
  if (e === 'actiu') return !!u.active
  if (e === 'inactiu') return !u.active
  if (e === 'senseacces') return senseAcces(u)
  return true
}

const filteredWorkers = computed(() => {
  let list = workers.value.filter(u => passaAmbit(u) && passaEstat(u) && passaEntitat(u))
  if (searchQuery.value) {
    const q = searchQuery.value.toLowerCase()
    list = list.filter(u => 
      u.name.toLowerCase().includes(q) || 
      u.email.toLowerCase().includes(q) || 
      (u.dni && u.dni.toLowerCase().includes(q))
    )
  }
  list.sort((a, b) => {
    let valA = a[sortKey.value] || ''
    let valB = b[sortKey.value] || ''
    if (typeof valA === 'string') valA = valA.toLowerCase()
    if (typeof valB === 'string') valB = valB.toLowerCase()
    if (valA < valB) return -1 * sortDir.value
    if (valA > valB) return 1 * sortDir.value
    return 0
  })
  return list
})

function toggleSort(key) {
  if (sortKey.value === key) sortDir.value *= -1
  else { sortKey.value = key; sortDir.value = 1 }
}

// ── Selecció i accions en bloc (estat i accés a l'app) ──
const seleccionats = ref([])
const aplicant = ref(false)
const idsVisibles = computed(() => filteredWorkers.value.map(u => u.id))
const totsSeleccionats = computed(() => idsVisibles.value.length > 0 && idsVisibles.value.every(id => seleccionats.value.includes(id)))
const algunSeleccionat = computed(() => idsVisibles.value.some(id => seleccionats.value.includes(id)))
function seleccionaTots(marcar) {
  const visibles = new Set(idsVisibles.value)
  seleccionats.value = marcar
    ? [...new Set([...seleccionats.value, ...visibles])]
    : seleccionats.value.filter(id => !visibles.has(id))
}
async function aplicaSeleccio(tipus, valor) {
  const n = seleccionats.value.length
  const textos = {
    'estat:true': `Activar ${n} persona/es?`,
    'estat:false': `Desactivar ${n} persona/es? Deixaran d'entrar a l'aplicació i sortiran de la plantilla activa (es conserva tot l'historial).`,
    'acces:false': `Treure l'accés a l'app a ${n} persona/es? Seguiran actives a la plantilla (horaris, informes, fitxatges de domi), però no podran iniciar sessió. Es tancaran les sessions obertes.`,
    'acces:true': `Tornar l'accés a l'app a ${n} persona/es?`,
  }
  if (!await confirma(textos[`${tipus}:${valor}`])) return
  aplicant.value = true
  try {
    const r = tipus === 'estat'
      ? await api.post('/v1/users/estat-seleccio', { ids: seleccionats.value, active: valor })
      : await api.post('/v1/users/acces-app', { ids: seleccionats.value, acces: valor })
    auditLog(authStore.userId, tipus === 'estat' ? 'BULK_USER_STATUS' : 'BULK_APP_ACCESS', 'user', null,
      `${tipus === 'estat' ? (valor ? 'Activades' : 'Desactivades') : (valor ? 'Accés tornat a' : 'Accés tret a')} ${r.canviats} persones`)
    const omesos = (r.omesos || []).length
    alert(`Fet: ${r.canviats} persona/es canviades.` + (omesos ? `\n${omesos} sense canviar: ${[...new Set(r.omesos.map(o => o.motiu))].join(' ')}` : ''))
    seleccionats.value = []
    await fetchData()
  } catch (e) {
    alert(e?.message || "No s'ha pogut aplicar el canvi.")
  } finally {
    aplicant.value = false
  }
}

// ── Exportació: les persones seleccionades o, si no n'hi ha cap, les que es mostren ──
function zonaText(u) {
  const d = extraData.value[u.id] || {}
  return [
    d.cpAssignment?.postal_codes?.length ? textCps(d.cpAssignment.postal_codes) : '',
    (d.muniAssignment?.municipalities || []).map(getMuniName).join(', '),
    [...(d.centers || []), ...(d.points || [])].map(x => x.name).join(', '),
  ].filter(Boolean).join(' · ')
}
// Quantes coses de cada mena té assignades la persona de la fitxa (per al número de cada botó).
function resumZona(v) {
  const d = extraData.value[editingUser.value?.id] || {}
  if (v === 'cp') return d.cpAssignment?.postal_codes?.length || 0
  if (v === 'muni') return d.muniAssignment?.municipalities?.length || 0
  return (d.centers?.length || 0) + (d.points?.length || 0)
}
function exporta() {
  const triats = new Set(seleccionats.value)
  const persones = triats.size
    ? workers.value.filter(u => triats.has(u.id)).sort((a, b) => a.name.localeCompare(b.name, 'ca'))
    : filteredWorkers.value
  if (!persones.length) { alert('No hi ha cap persona per exportar.'); return }
  const csv = csvTreballadors(persones.map(u => ({
    name: u.name,
    perfil: u.job_profile || 'Fisioterapeuta',
    ambit: workTypeLabel(u.work_type),
    zona: zonaText(u),
    email: u.email,
    horari: getScheduleName(u.work_schedule_id),
  })))
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
  const a = document.createElement('a')
  a.href = url
  a.download = `treballadors_${new Date().toLocaleDateString('sv-SE')}.csv`
  a.click()
  URL.revokeObjectURL(url)
  auditLog(authStore.userId, 'EXPORT_USERS', 'user', null, `Exportades ${persones.length} persones (nom, perfil, zona, correu i horari)`)
}

const showRevisarNoms = ref(false)
const showCpEnBloc = ref(false)
const einesObertes = ref(false)
function obreEina(obre) { einesObertes.value = false; obre() }
// Es tanca en clicar fora del desplegable.
const einesRef = ref(null)
function tancaEines(e) { if (einesObertes.value && !einesRef.value?.contains(e.target)) einesObertes.value = false }
onMounted(() => document.addEventListener('mousedown', tancaEines))
onUnmounted(() => document.removeEventListener('mousedown', tancaEines))

// Horari, calendari i zona/centres es veuen DINS la fitxa (pestanyes): són les finestres d'abans, posades
// dins la fitxa amb un estil sense fons ni capçalera, per reaprofitar tota la seva lògica.
const dinsFitxa = ref(false)
const pestanyaIncrustada = computed(() => ['horari', 'calendari', 'zona'].includes(pestanyaFitxa.value))
function tancaIncrustats() {
  showScheduleModal.value = false; showCalendarModal.value = false
  showCpModal.value = false; showPointsModal.value = false; showMuniModal.value = false
}
async function obrePestanyaIncrustada() {
  tancaIncrustats()
  const u = editingUser.value
  if (!showEditModal.value || !u || !pestanyaIncrustada.value) { dinsFitxa.value = false; return }
  dinsFitxa.value = true
  await nextTick()
  const p = pestanyaFitxa.value
  if (p === 'horari') { await openScheduleModal(u); return }
  if (p === 'calendari') { openCalendarModal(u); return }
  if (!zonaVista.value) zonaVista.value = zonaPerDefecte(u)
  if (zonaVista.value === 'cp') await openCpModal(u)
  else if (zonaVista.value === 'muni') await openMuniModal(u)
  else openPointsModal(u)
}
// Quina part de «Zona i centres» s'obre primer: la del tipus de treball. Després es pot canviar.
const zonaVista = ref('')
const zonaPerDefecte = (u) => (u.work_type === 'DOMICILIARIA_VALLES' ? 'muni' : String(u.work_type || '').startsWith('DOMICILIARIA') ? 'cp' : 'centres')
async function canviaZonaVista(v) {
  zonaVista.value = v
  await obrePestanyaIncrustada()
}
// Després de desar a una pestanya incrustada, no es tanca res: es torna a carregar amb les dades noves.
async function desatIncrustat(obre, tanca) {
  if (!dinsFitxa.value) { tanca(); return }
  const u = workers.value.find(w => w.id === editingUser.value?.id) || editingUser.value
  if (u) editingUser.value = u
  await obre(u)
}

// Per a qui no sap fer servir «contrasenya oblidada»: contrasenya nova aleatòria per correu;
// en entrar, l'app li demana que se'n posi una de pròpia.
async function restableixContrasenya(user) {
  if (!(await confirma(`Restablir la contrasenya de ${user.name}? Rebrà a ${user.email} una contrasenya nova i haurà de canviar-la en entrar. La contrasenya actual deixarà de funcionar.`))) return
  try {
    const r = await api.post(`/v1/users/${user.id}/restableix-contrasenya`, {})
    avisa(r?.message || 'Contrasenya restablerta i enviada per correu.')
  } catch (e) {
    alert(e?.response?.data?.message || e?.message || "No s'ha pogut restablir la contrasenya.")
  }
}

async function fetchData() {
  try {
    const bulk = await db.getUsersBulk()
    // Tothom menys els comptes de servei (pont amb domi): abans només treballadors i Gerència, i un
    // compte RRHH o Superior no sortia enlloc (l'import deia «ja existeix» i no es podia trobar).
    workers.value = bulk.users.filter(u => u.role !== 'service')
    schedules.value = bulk.work_schedules
    try { specialtiesCatalog.value = await db.getSpecialties() } catch (e) { specialtiesCatalog.value = [] }
  recomptaPendentsDomi()
  /* Si l'usuari no és admin ni RRHH, l'endpoint respon 403 i els catàlegs es queden buits:
     llavors els blocs de lot i departament no es pinten. És coherent amb el backend, que
     tampoc deixa que un coordinador els canviï. */
  try {
    const f = await api.get('/v1/disponibilitat/filtres')
    lotsCatalog.value = f.lots || []
    departmentsCatalog.value = f.departaments || []
  } catch (e) { lotsCatalog.value = []; departmentsCatalog.value = [] }
    ambulatoryCentersList.value = bulk.ambulatory_centers || []
    
    const data = {}
    workers.value.forEach(u => {
      // Find zones where this user is assigned
      const assignedZones = bulk.zone_assignments.filter(z => {
          const pivot = z.users.find(uz => uz.id === u.id)?.pivot
          return pivot && pivot.valid_to == null
        })
      // Filter by type if needed, but normally they only have one active zone
      const cpZone = assignedZones.find(z => z.type === 'CP' || (z.postal_codes && z.postal_codes.length > 0))
      const muniZone = assignedZones.find(z => z.type === 'MUNICIPALITY' || (z.municipalities && z.municipalities.length > 0))
      
      const locAssignments = bulk.location_assignments.filter(l => l.users.some(ul => ul.id === u.id))
      const centerAssignments = bulk.center_assignments ? bulk.center_assignments.filter(c => c.users.some(ul => ul.id === u.id)) : []

      data[u.id] = {
        cpAssignment: cpZone || null,
        muniAssignment: muniZone || null,
        points: locAssignments || [],
        centers: centerAssignments || []
      }
    })
    extraData.value = data
  } catch (e) {
    console.error(e)
  }
}

// ?obre=<id> (des del cercador de la capçalera): obre directament la fitxa d'aquella persona.
// ?obre=nou (des del tauler de RRHH): obre la fitxa buida per donar d'alta algú.
const route = useRoute()
async function obreDesDeRuta() {
  if (route.query.obre === 'nou') { openEditModal(null); return }
  const id = Number(route.query.obre)
  if (!id) return
  const u = workers.value.find(w => w.id === id) || await db.getUser(id).catch(() => null)
  if (u) openEditModal(u)
}
onMounted(async () => { await fetchData(); obreDesDeRuta() })
watch(() => route.query.obre, obreDesDeRuta)

const csvPreview = ref([])
const importResults = ref([])

const DESC_ROL = {
  worker: 'Fitxa i veu el seu portal (permisos, nòmines, documents).',
  hr: 'Gestiona la plantilla: fitxes, horaris, zones, fitxatges i permisos.',
  admin: "Control total de l'aplicació, també la configuració i qui és Superior.",
}
const form = reactive({ es_informatica: false, retribucio_pct: '', role: 'worker', entitat: 'CRT', name: '', email: '', dni: '', device_phone: '', pacte_complementaries: false, work_type: 'AMBULATORIA', job_profile: 'Fisioterapeuta', postal_code_assigned: '', work_schedule_id: 1, seniority_date: '', specialties: [], lots: [], departments: [], domi_username: '', domi_provisioned_at: null, second_factor: 'dispositiu', totp_confirmed: false })
// Previsualitza el mòdul del % que s'està escrivint.
let tempsModul = null
watch(nouPct, (pct) => {
  clearTimeout(tempsModul)
  modulError.value = ''
  const n = Number(pct)
  if (pct === '' || pct == null || !(n >= 1 && n <= 100)) { modulPrevi.value = null; return }
  tempsModul = setTimeout(async () => {
    try {
      const r = await db.getModulJornada(n, new Date().getFullYear())
      if (Number(nouPct.value) === n) modulPrevi.value = r
    } catch (e) {
      modulPrevi.value = null
      modulError.value = e?.message ? `No s'ha pogut calcular la jornada: ${e.message}` : "No s'ha pogut calcular la jornada."
    }
  }, 300)
})

const scheduleForm = reactive({ id: 1, days: [] })
// Horari rotatiu (opcional). `setmanes` guarda els dies de totes les setmanes del cicle; la que s'edita
// (`actual`) viu a scheduleForm.days i es torna a desar a `setmanes` en canviar de pestanya o en desar.
const MAX_SETMANES = 8
const rotatiu = reactive({ actiu: false, mode: 'mes', inici: '', setmanes: [], actual: 0 })
const maxSetmanes = computed(() => (rotatiu.mode === 'mes' ? 5 : MAX_SETMANES))
const ORD = ['1a', '2a', '3a', '4a', '5a', '6a', '7a', '8a']
const etiquetaSetmana = (i) => (rotatiu.mode === 'mes' ? `${ORD[i]} setmana` : `Setmana ${i + 1}`)
// Mode «mes»: a quina de les setmanes definides toca cada setmana del mes (les que passen del cicle el repeteixen).
const repartimentMes = computed(() => [0, 1, 2, 3, 4].map(k => `${ORD[k]} → ${etiquetaSetmana(k % Math.max(rotatiu.setmanes.length, 1))}`).join(' · '))
const clona = (x) => JSON.parse(JSON.stringify(x))
const dillunsAvui = () => { const d = new Date(); d.setDate(d.getDate() - ((d.getDay() + 6) % 7)); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}` }
function reiniciaRotatiu() { Object.assign(rotatiu, { actiu: false, mode: 'mes', inici: '', setmanes: [], actual: 0 }) }
function carregaRotatiu(sched) {
  const r = sched?.rotacio
  if (r?.setmanes?.length) {
    Object.assign(rotatiu, { actiu: true, mode: r.mode === 'alternes' || (!r.mode && r.inici) ? 'alternes' : 'mes', inici: r.inici || dillunsAvui(), actual: 0,
      setmanes: [senseTramsBuits(clona(sched.days)), ...r.setmanes.map(w => senseTramsBuits(clona(w)))] })
  } else reiniciaRotatiu()
}
function desaSetmanaActual() { if (rotatiu.actiu) rotatiu.setmanes[rotatiu.actual] = clona(scheduleForm.days) }
function canviaSetmana(i) { desaSetmanaActual(); rotatiu.actual = i; scheduleForm.days = clona(rotatiu.setmanes[i]) }
function activaRotatiu(on, casella) {
  if (on) {
    rotatiu.actiu = true; rotatiu.inici = rotatiu.inici || dillunsAvui(); rotatiu.actual = 0
    rotatiu.setmanes = [clona(scheduleForm.days), clona(scheduleForm.days)]   // la setmana 2 comença com a còpia de la 1
    canviaSetmana(1)
  } else {
    if (rotatiu.setmanes.length && !confirm("Es perdran les altres setmanes i quedarà només la setmana 1. Continuar?")) { if (casella) casella.checked = true; return }
    scheduleForm.days = clona(rotatiu.setmanes[0] || scheduleForm.days)
    reiniciaRotatiu()
  }
}
function afegeixSetmana() { desaSetmanaActual(); rotatiu.setmanes.push(clona(scheduleForm.days)); canviaSetmana(rotatiu.setmanes.length - 1) }
function treuSetmana() {
  const i = rotatiu.actual
  rotatiu.setmanes.splice(i, 1)
  rotatiu.actual = Math.min(i, rotatiu.setmanes.length - 1)
  scheduleForm.days = clona(rotatiu.setmanes[rotatiu.actual])
}
/** El que s'envia al servidor: la setmana 1 és `days` i les altres van a `rotacio` (null si és fix). */
function rotacioPerDesar() {
  if (!rotatiu.actiu) return null
  return { mode: rotatiu.mode, inici: rotatiu.mode === 'alternes' ? rotatiu.inici : null, setmanes: rotatiu.setmanes.slice(1).map(w => diesPerDesar(w)) }
}
const isNewSchedule = ref(false)
const newScheduleName = ref('')

const DEFAULT_DAYS = () => [
  { day: 1, name: 'Dilluns',   active: true,  start: '09:00', end: '17:00' },
  { day: 2, name: 'Dimarts',   active: true,  start: '09:00', end: '17:00' },
  { day: 3, name: 'Dimecres',  active: true,  start: '09:00', end: '17:00' },
  { day: 4, name: 'Dijous',    active: true,  start: '09:00', end: '17:00' },
  { day: 5, name: 'Divendres', active: true,  start: '09:00', end: '17:00' },
  { day: 6, name: 'Dissabte',  active: false, start: '',      end: ''      },
  { day: 0, name: 'Diumenge',  active: false, start: '',      end: ''      },
]

function workTypeLabel(type) {
  switch (type) {
    case 'DOMICILIARIA': return 'DOMICILIÀRIA BCN'
    case 'DOMICILIARIA_AMBULATORIA': return 'DOMI. I AMBU.'
    case 'DOMICILIARIA_VALLES': return 'DOM. VALLÈS'
    case 'AMBULATORIA': return 'AMBULATÒRIA'
    default: return type || 'AMBULATORIA'
  }
}

function workTypeBadgeClass(type) {
  // Returns inline style classes could be used but we do inline
  return ''
}

function getMuniName(code) {
  return VALLES_MUNICIPALITIES[code]?.name || code
}

// ── Pestanyes de la fitxa ──
const pestanyaFitxa = ref('dades')
const pestanyesFitxa = computed(() => [
  { clau: 'dades', nom: '👤 Dades' },
  { clau: 'lloc', nom: '💼 Lloc i servei' },
  { clau: 'jornada', nom: '⏱ Jornada' },
  ...(editingUser.value ? [
    { clau: 'horari', nom: '📅 Horari' },
    { clau: 'calendari', nom: '📆 Calendari' },
    // Per a tothom: centres, codis postals o municipis (el fitxatge val a qualsevol d'ells).
    { clau: 'zona', nom: '📍 Zona i centres' },
    { clau: 'acces', nom: '🔐 Accés' },
  ] : []),
])

// ── Pràctiques ──
const detallBuit = () => ({ estudis: '', curs: '', ects: null, tutor_centre_nom: '', tutor_centre_email: '', tutor_empresa: '',
  num_conveni: '', remunerada: false, beca_mensual: null, alta_ss: '', observacions: '' })
const prac = reactive({ practiques: false, practiques_tipus: '', practiques_hores: null, practiques_inici: '', practiques_fi: '', practiques_centre: '', detall: detallBuit() })
const pracEstat = ref(null)
// El catàleg de modalitats ve del servidor: les regles de cada tipus no s'escriuen dues vegades.
const pracCataleg = ref({})
const pracAvisSs = ref('')
const pracHoresEcts = ref(25)
const tipusPrac = computed(() => pracCataleg.value[prac.practiques_tipus] || null)
const tePrac = (camp) => !!tipusPrac.value?.camps?.includes(camp)
function horesDesDeEcts() {
  const e = Number(prac.detall.ects)
  if (e > 0) prac.practiques_hores = Math.round(e * pracHoresEcts.value * 2) / 2
}
const desantPrac = ref(false)
const pracMsg = ref('')
const pracOk = ref(true)
async function carregaPractiques(id) {
  pracMsg.value = ''
  pracEstat.value = null
  Object.assign(prac, { practiques: false, practiques_tipus: '', practiques_hores: null, practiques_inici: '', practiques_fi: '', practiques_centre: '', detall: detallBuit() })
  try {
    const e = await api.get(`/v1/practiques/${id}`)
    pracEstat.value = e
    pracCataleg.value = e.cataleg || {}
    pracAvisSs.value = e.avis_ss || ''
    pracHoresEcts.value = e.hores_ects || 25
    Object.assign(prac, { practiques: !!e.practiques, practiques_tipus: e.tipus || '', practiques_hores: e.hores_conveni,
      practiques_inici: e.inici || '', practiques_fi: e.fi || '', practiques_centre: e.centre || '',
      detall: { ...detallBuit(), ...(e.detall || {}) } })
  } catch { /* sense dades, el bloc surt buit */ }
}
async function desaPractiques() {
  desantPrac.value = true
  pracMsg.value = ''
  try {
    pracEstat.value = await api.put(`/v1/practiques/${editingUser.value.id}`, {
      ...prac, practiques_fi: prac.practiques_fi || null, practiques_centre: prac.practiques_centre || null,
      practiques_tipus: prac.practiques_tipus || null,
      // Els buits no viatgen: el servidor només desa les dades que té la modalitat.
      detall: Object.fromEntries(Object.entries(prac.detall).filter(([, v]) => v !== '' && v !== null && v !== undefined)),
    })
    pracOk.value = true
    pracMsg.value = prac.practiques ? 'Desat.' : 'Pràctiques desactivades.'
  } catch (e) {
    pracOk.value = false
    pracMsg.value = e?.message || "No s'ha pogut desar."
  } finally {
    desantPrac.value = false
  }
}

// ── Estat actiu / inactiu ──
const estatActiu = ref(true)
const canviantEstat = ref(false)
const eliminant = ref(false)
async function eliminaTreballador() {
  const u = editingUser.value
  if (!u) return
  if (!await confirma(`Eliminar ${u.name}?\n\nSi ja ha fitxat, no s'esborra: es dona de baixa i es conserva el registre de jornada (obligació legal de 4 anys). Si no ha fitxat mai, la fitxa s'elimina del tot.`)) return
  eliminant.value = true
  try {
    const r = await api.delete(`/v1/users/${u.id}`)
    alert(r?.message || 'Fet.')
    showEditModal.value = false
    editingUser.value = null
    await fetchData()
  } catch (e) {
    alert(e?.message || "No s'ha pogut eliminar.")
  } finally {
    eliminant.value = false
  }
}
async function canviaEstat() {
  const nou = !estatActiu.value
  const nom = editingUser.value?.name || ''
  if (!await confirma(nou ? `Reactivar ${nom}? Podrà tornar a entrar a l'aplicació.` : `Desactivar ${nom}? Deixarà d'entrar a l'aplicació, però es conserva tot el seu historial.`)) return
  canviantEstat.value = true
  try {
    const r = await api.put(`/v1/users/${editingUser.value.id}/estat`, { active: nou })
    estatActiu.value = !!r.active
    editingUser.value.active = !!r.active
    await fetchData()
  } catch (e) {
    alert(e?.message || "No s'ha pogut canviar l'estat.")
  } finally {
    canviantEstat.value = false
  }
}

// Errors de l'últim desar de la fitxa: el motiu general i, si és un 422, el de cada camp.
// Abans només anava a la consola i l'avís flotant passava desapercebut: no se sabia que no s'havia desat.
const errorDesar = ref('')
const errorsCamp = reactive({})
const NOMS_CAMP = {
  name: 'Nom', email: 'Correu electrònic', dni: 'DNI / NIE', device_phone: 'Telèfon corporatiu',
  seniority_date: "Data d'alta", entitat: 'Entitat', work_type: 'Àmbit', job_profile: 'Lloc de treball',
  work_schedule_id: 'Horari', role: 'Rol', postal_code_assigned: 'Codi postal', specialties: 'Especialitats',
  retribucio_pct: '% de retribució', relacio: 'Relació', disponibilitat_setmanal: 'Disponibilitat setmanal', pacte_complementaries: 'Pacte de complementàries',
}
const nomCamp = (camp) => NOMS_CAMP[camp] || NOMS_CAMP[camp.split('.')[0]] || camp
function netejaErrorsDesar() {
  errorDesar.value = ''
  for (const k of Object.keys(errorsCamp)) delete errorsCamp[k]
}
function mostraErrorDesar(e) {
  netejaErrorsDesar()
  if (e?.status === 422) {
    // apiClient deixa a `errors` els errors per camp ({ dni: ['...'] }) o, si no n'hi ha, la resposta sencera.
    const errs = e.errors && typeof e.errors === 'object' && !('message' in e.errors) ? e.errors : {}
    for (const [camp, msgs] of Object.entries(errs)) errorsCamp[camp] = Array.isArray(msgs) ? msgs[0] : String(msgs)
    errorDesar.value = Object.keys(errorsCamp).length
      ? "No s'han desat els canvis. Reviseu aquests camps:"
      : `No s'han desat els canvis: ${e.message || 'dades no vàlides.'}`
  } else if (e?.status === 403) {
    errorDesar.value = `No s'han desat els canvis: ${e.message && e.message !== 'Forbidden' ? e.message : 'no teniu permís per editar aquesta fitxa.'}`
  } else if (e?.status) {
    errorDesar.value = "No s'han desat els canvis: hi ha hagut un error al servidor. Torneu-ho a provar i, si continua passant, aviseu informàtica."
  } else {
    errorDesar.value = "No s'han desat els canvis: no s'ha pogut connectar amb el servidor. Comproveu la connexió i torneu-ho a provar."
  }
  // També com a avís (es queda fins que el tanquen), per si el recuadre de la fitxa no es veu.
  const detall = Object.entries(errorsCamp).map(([camp, msg]) => `• ${nomCamp(camp)}: ${msg}`).join('\n')
  avisa(detall ? `${errorDesar.value}\n${detall}` : errorDesar.value, 'error')
}

async function openEditModal(user) {
  netejaErrorsDesar()
  editingUser.value = user
  zonaVista.value = ''
  estatActiu.value = user ? user.active !== false && user.active !== 0 : true
  pestanyaFitxa.value = 'dades'
  if (user) carregaPractiques(user.id)
  nouPct.value = ''; nouMotiu.value = ''; nouDesDe.value = avuiMadrid(); modulError.value = ''
  jornadaAny.value = null
  if (user) carregaJornadaAny(user.id)
  if (user) {
    // L'API serialitza la data en UTC (2020-03-01 surt com 2020-02-29T23:00:00Z): tallar per la T
    // mostrava i desava el dia anterior. Es llegeix en hora de Madrid.
    const sDate = user.seniority_date ? new Date(user.seniority_date).toLocaleDateString('en-CA', { timeZone: 'Europe/Madrid' }) : ''
    Object.assign(form, { es_informatica: !!user.es_informatica, retribucio_pct: '', role: user.role || 'worker', entitat: user.entitat || 'CRT', name: user.name, email: user.email, dni: user.dni || '', device_phone: user.device_phone || '', pacte_complementaries: !!user.pacte_complementaries,  work_type: user.work_type || 'DOMICILIARIA', job_profile: user.job_profile || 'Fisioterapeuta', postal_code_assigned: user.postal_code_assigned, work_schedule_id: user.work_schedule_id, seniority_date: sDate, specialties: [], lots: [], departments: [], domi_username: '', domi_provisioned_at: null, second_factor: 'dispositiu', totp_confirmed: false })
    ratioActual.value = Number(user.complementary_ratio ?? 0.30)
    ratioPct.value = Math.round(ratioActual.value * 100)
    ratioPendent.value = user.complementary_ratio_pending != null ? Number(user.complementary_ratio_pending) : null
    ratioPendentDes.value = user.complementary_ratio_pending_from || null
    ratioMsg.value = ''
    carregaJornadaTope(user.id)
    showEditModal.value = true
    // Les especialitats vénen de la fitxa completa (show() les carrega).
    try {
        const full = await db.getUser(user.id)
        form.specialties = (full.specialties || []).map(s => s.code)
        form.second_factor = full.second_factor || 'dispositiu'
        form.totp_confirmed = !!full.totp_confirmed
        form.domi_username = full.domi_username || ''
        form.domi_provisioned_at = full.domi_provisioned_at || null
        // La llista no porta l'entitat: sense això, desar una fitxa CRT o CRIL_CRT la tornava a CRIL.
        if (full.entitat) form.entitat = full.entitat
        form.retribucio_pct = full.retribucio_pct != null ? Number(full.retribucio_pct) : ''
        form.lots = (full.lots || []).map(l => l.code)
        form.departments = (full.departments || []).map(d => d.code)
        fitxatgeAutomatic.value = !!full.fitxatge_automatic
      } catch (e) { /* es queda buit */ }
  } else {
    Object.assign(form, { es_informatica: false, retribucio_pct: '', role: 'worker', entitat: 'CRT', name: '', email: '', dni: '', device_phone: '', pacte_complementaries: false, work_type: 'AMBULATORIA', job_profile: 'Fisioterapeuta', postal_code_assigned: '', work_schedule_id: 1, seniority_date: new Date().toISOString().split('T')[0], specialties: [], lots: [], departments: [], domi_username: '', domi_provisioned_at: null, second_factor: 'dispositiu', totp_confirmed: false })
    showEditModal.value = true
  }
}

async function saveUser() {
  if (!form.name || !form.email) return alert('El nom i email són obligatoris.')
  netejaErrorsDesar()
  isSaving.value = true
  try {
    if (editingUser.value) {
      await db.updateUser({ ...editingUser.value, ...form, ...(canviaHorariFitxa.value ? campsCanvi(canviHorari.value) : {}) })
      auditLog(authStore.userId, 'UPDATE_USER', 'user', editingUser.value.id, `Actualitzat: ${form.name}`)
    } else {
      const pw = db.generateRandomPasswordSync()
      // El lloc no decideix el rol: Gerència fitxa com la resta. El rol el tria administració.
      const finalRole = authStore.isAdmin ? (form.role || 'worker') : 'worker'
      const creat = await db.addUser({ ...form, password: pw, role: finalRole, active: true, privacy_consent: false })
      auditLog(authStore.userId, 'CREATE_USER', 'user', null, `Creat: ${form.name} (DNI: ${form.dni})`)
      const correu = creat?.correu_enviat === false ? "\n\n⚠ No s'ha pogut enviar el correu: doneu-li vosaltres aquestes dades." : `\n\nS'ha enviat un correu a ${form.email} amb aquestes dades.`
      alert(`Treballador creat.\nUsuari: ${form.email}\nContrasenya: ${pw}${correu}`)
    }
    await fetchData()
    showEditModal.value = false; editingUser.value = null
  } catch (e) {
    console.error(e)
    mostraErrorDesar(e)
  } finally {
    isSaving.value = false
  }
}

// Des de quin dia val l'horari que es desa (a la finestra d'horari o a la fitxa).
const canviHorari = ref(canviNou())
const canviaHorariFitxa = computed(() => !!editingUser.value?.work_schedule_id && form.work_schedule_id !== editingUser.value.work_schedule_id)
watch(() => [showEditModal.value, editingUser.value?.id], () => { canviHorari.value = canviNou() })

async function openScheduleModal(user) {
  canviHorari.value = canviNou()
  scheduleUser.value = user
  isNewSchedule.value = false
  newScheduleName.value = ''
  // Sense horari assignat no es demana /work-schedules/null (404 i el modal no s'obria).
  const sched = (user.work_schedule_id ? await db.getWorkSchedule(user.work_schedule_id).catch(() => null) : null) || schedules.value[0]
  scheduleForm.id = sched.id
  scheduleForm.days = senseTramsBuits(JSON.parse(JSON.stringify(sched.days)))
  carregaRotatiu(sched)
  showScheduleModal.value = true
}

function startNewSchedule() {
  isNewSchedule.value = true
  newScheduleName.value = ''
  reiniciaRotatiu()
  scheduleForm.days = DEFAULT_DAYS()
}

async function loadScheduleTemplate() {
  const sched = await db.getWorkSchedule(scheduleForm.id)
  if (sched) { scheduleForm.days = senseTramsBuits(JSON.parse(JSON.stringify(sched.days))); carregaRotatiu(sched) }
}

function calcHours(d) {
  if (!d.start || !d.end) return 0
  const [sh, sm] = d.start.split(':').map(Number); const [eh, em] = d.end.split(':').map(Number)
  return (eh * 60 + em - sh * 60 - sm) / 60
}

// Els trams extra van amb el dia: si el dia és de descans, tampoc compten.
function diaActiu(day) {
  const primer = scheduleForm.days.find(x => x.day === day)
  return !!primer?.active
}
// El que es desa: trams extra buits fora i, si el dia és de descans, els seus trams també.
// Nom automàtic de la plantilla a partir de l'horari que s'està editant (src/utils/nomHorari.js).
// Amb horari rotatiu el nom surt de la setmana 1 i s'hi afegeix el cicle.
const diesSetmana1 = () => (rotatiu.actiu && rotatiu.actual !== 0 ? rotatiu.setmanes[0] : scheduleForm.days)
const nomNovaPlantilla = computed(() => {
  const dies = diesPerDesar(diesSetmana1())
  const nom = nomHorari(dies.filter(d => dies.find(x => x.day === d.day)?.active))
  return nom && rotatiu.actiu ? `${nom} · rotatiu ${rotatiu.mode === 'mes' ? 'per setmana del mes' : rotatiu.setmanes.length + ' setmanes'}` : nom
})
function diesPerDesar(dies = scheduleForm.days) {
  const actiuDia = (day) => !!dies.find(x => x.day === day)?.active
  const extra = (i) => dies.slice(0, i).some(x => x.day === dies[i].day)
  return dies
    .filter((d, i) => !(extra(i) && !d.start && !d.end))
    .map((d, i, arr) => (arr.slice(0, i).some(x => x.day === d.day) ? { ...d, active: actiuDia(d.day) && !!d.start && !!d.end } : d))
}
// En carregar una plantilla, els trams extra buits que s'hagin desat no es poden omplir (surten com a descans): fora.
function senseTramsBuits(days) {
  return days.filter((d, i) => !(days.slice(0, i).some(x => x.day === d.day) && !d.start && !d.end))
}

// ── Jornades partides: diversos trams (entrades) amb el mateix `day` ──
const DAY_NAMES = { 0: 'Diumenge', 1: 'Dilluns', 2: 'Dimarts', 3: 'Dimecres', 4: 'Dijous', 5: 'Divendres', 6: 'Dissabte' }
function dayName(d) { return DAY_NAMES[d] ?? '' }
// Una entrada és un tram "extra" si abans ja n'hi ha una del mateix dia
function isExtraTramo(index) {
  const d = scheduleForm.days[index]
  return scheduleForm.days.slice(0, index).some(x => x.day === d.day)
}
function addTramo(index) {
  const d = scheduleForm.days[index]
  scheduleForm.days.splice(index + 1, 0, { day: d.day, name: d.name || dayName(d.day), active: true, start: '', end: '' })
}
function removeTramo(index) { scheduleForm.days.splice(index, 1) }

// Aplicar un horari a diversos dies d'un cop (en lloc d'anar dia per dia).
// Nomes toca el PRIMER tram de cada dia seleccionat: si algu ja tenia jornada
// partida amb trams extra, aquests no es toquen.
const bulkStart = ref('')
const bulkEnd = ref('')
function applyBulkSchedule(dayNumbers) {
  if (!bulkStart.value || !bulkEnd.value) return
  for (const d of scheduleForm.days) {
    if (dayNumbers.includes(d.day) && !isExtraTramo(scheduleForm.days.indexOf(d))) {
      d.active = true
      d.start = bulkStart.value
      d.end = bulkEnd.value
    }
  }
}

const horesDe = (dies) => dies.filter(d => d.active && dies.find(x => x.day === d.day)?.active).reduce((s, d) => s + calcHours(d), 0)
// Amb horari rotatiu, la mitjana de les setmanes del cicle.
const totalWeeklyHours = computed(() => {
  if (!rotatiu.actiu) return horesDe(scheduleForm.days).toFixed(2)
  const totes = rotatiu.setmanes.map((w, i) => (i === rotatiu.actual ? scheduleForm.days : w))
  return (totes.reduce((s, w) => s + horesDe(w), 0) / totes.length).toFixed(2)
})

// Altres persones actives amb la plantilla triada (sense comptar la de la fitxa).
const altresAmbPlantilla = computed(() => workers.value.filter(w => w.active && w.id !== scheduleUser.value?.id
  && w.work_schedule_id === scheduleForm.id).length)

const desantHorari = ref(false)
async function saveSchedule() {
  if (desantHorari.value) return
  if (rotatiu.actiu && rotatiu.mode === 'alternes' && !rotatiu.inici) { alert("Indica quin dilluns comença la setmana 1 de l'horari rotatiu."); return }
  desantHorari.value = true
  try {
    if (rotatiu.actiu) canviaSetmana(0)   // la setmana 1 és la plantilla («days»); les altres van a «rotacio»
    const rotacio = rotacioPerDesar()
    let scheduleId = scheduleForm.id
    let recalculats = 0
    if (isNewSchedule.value) {
      if (!nomNovaPlantilla.value) { alert("Omple l'horari d'algun dia abans de crear la plantilla."); return }
      const created = await db.addWorkSchedule({
        name: nomNovaPlantilla.value,
        total_hours_weekly: parseFloat(totalWeeklyHours.value),
        days: diesPerDesar(),
        rotacio
      })
      scheduleId = created.id
      if (created.reutilitzada) avisa(`Ja hi havia una plantilla amb aquest horari («${created.name}»): s'ha fet servir aquesta en lloc de crear-ne una de nova.`)
      else auditLog(authStore.userId, 'CREATE_SCHEDULE', 'work_schedule', created.id, `Nova plantilla "${created.name}" creada per ${scheduleUser.value.name}`)
    } else {
      const originalSched = await db.getWorkSchedule(scheduleForm.id)
      const canviat = JSON.stringify(originalSched?.days || []) !== JSON.stringify(diesPerDesar())
        || JSON.stringify(originalSched?.rotacio || null) !== JSON.stringify(rotacio)
      if (canviat && altresAmbPlantilla.value > 0) {
        // Plantilla compartida: abans es reescrivia i canviava l'horari de tothom qui la tenia.
        const created = await db.addWorkSchedule({
          name: nomNovaPlantilla.value,
          total_hours_weekly: parseFloat(totalWeeklyHours.value),
          days: diesPerDesar(),
          rotacio
        })
        scheduleId = created.id
        if (created.reutilitzada) avisa(`Ja hi havia una plantilla amb aquest horari («${created.name}»): s'ha fet servir aquesta.`)
        else auditLog(authStore.userId, 'CREATE_SCHEDULE', 'work_schedule', created.id, `Plantilla pròpia "${created.name}" (la compartida no es toca)`)
      } else if (canviat) {
        const sched = { ...originalSched, days: diesPerDesar(), rotacio, total_hours_weekly: parseFloat(totalWeeklyHours.value) }
        const rSched = await db.updateWorkSchedule({ ...sched, ...campsCanvi(canviHorari.value) })
        recalculats += rSched?.trams_recalculats || 0
        auditLog(authStore.userId, 'UPDATE_SCHEDULE', 'work_schedule', scheduleForm.id, `Horari actualitzat per ${scheduleUser.value.name}`)
      }
    }
    // Només l'horari: amb l'usuari sencer de la llista es reenviava la data d'alta en UTC i perdia un dia.
    const rUser = await db.updateUser({ id: scheduleUser.value.id, work_schedule_id: scheduleId, ...campsCanvi(canviHorari.value) })
    recalculats += rUser?.trams_recalculats || 0
    await fetchData()
    form.work_schedule_id = scheduleId   // la fitxa oberta no ha de tornar a desar l'horari antic
    isNewSchedule.value = false
    await desatIncrustat(openScheduleModal, () => { showScheduleModal.value = false })
    // El servidor torna a calcular els trams dels fitxatges pendents amb l'horari nou.
    if (recalculats > 0) alert(`Horari desat. S'han tornat a calcular les parts de ${recalculats} fitxatge${recalculats === 1 ? '' : 's'} pendent${recalculats === 1 ? '' : 's'} amb l'horari nou (les hores d'entrada i sortida no canvien).`)
  } catch (e) {
    // Abans només console.error: el modal es quedava obert i no se sabia que no s'havia desat.
    console.error(e)
    alert(e?.status === 422 || e?.status === 403
      ? `No s'ha desat l'horari: ${e.message}`
      : "No s'ha desat l'horari: hi ha hagut un error al servidor. Torneu-ho a provar i, si continua passant, aviseu informàtica.")
  } finally {
    desantHorari.value = false
  }
}

function handleFileSelect(e) { parseCsv(e.target.files[0]) }
function handleDrop(e) { parseCsv(e.dataTransfer.files[0]) }

function parseCsv(file) {
  if (!file) return
  const reader = new FileReader()
  reader.onload = (e) => {
    const lines = e.target.result.split('\n').map(l => l.trim()).filter(l => l)
    if (lines.length === 0) return
    const sep = lines[0]?.includes(';') ? ';' : ','
    const header = lines[0].toLowerCase()
    const startIdx = (header.includes('nom') || header.includes('name') || header.includes('id')) ? 1 : 0
    
    csvPreview.value = lines.slice(startIdx).map(line => {
      const cols = line.split(sep).map(c => c.trim().replace(/^"|"$/g, ''))
      if (cols.length < 2) return null
      
      // Detection logic:
      const email = cols.find(c => c.includes('@'))
      const password = cols.find(c => c.startsWith('$2y$'))
      const dni = cols.find(c => /^[0-9XYZ][0-9]{7}[A-Z]$/i.test(c))
      
      // Fallback for name: first column with spaces that isn't a hash or email
      const name = cols.find(c => c.includes(' ') && !c.includes('@') && !c.startsWith('$2y$')) || cols[1]

      return {
        name: name || 'Sense Nom',
        email: email || (cols[2] || cols[0]) + '@crtbcn.cat', // Fallback generating email from numeric col
        dni: dni || cols[3] || '',
        password: password || null,
        postal_code_assigned: cols.find(c => /^[0-9]{5}$/.test(c)) || '08001',
        work_schedule_id: parseInt(cols.find(c => /^[0-9]{1,2}$/.test(c) && c.length < 3)) || 1,
        seniority_date: cols.find(c => /^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(c)) || new Date().toISOString().split('T')[0],
        work_type: cols.find(c => ['DOMICILIARIA', 'AMBULATORIA', 'DOMICILIARIA_VALLES', 'DOMICILIARIA_AMBULATORIA'].includes(c.toUpperCase())) || 'AMBULATORIA'
      }
    }).filter(r => r && r.name && r.name !== 'Sense Nom')
  }
  reader.readAsText(file)
}

async function importCsv() {
  const results = []
  const newUsers = csvPreview.value.map(u => {
    // Priority: use password from CSV if it exists, otherwise generate one
    const pw = u.password || db.generateRandomPasswordSync()
    results.push({ name: u.name, email: u.email, password: pw.startsWith('$2y$') ? '[OCULT / JA ENCRIPTAT]' : pw })
    return { ...u, password: pw, role: 'worker', active: true, privacy_consent: false, must_change_password: !u.password }
  })
  try {
    await db.addUsers(newUsers)
  } catch (e) {
    // El servidor diu quina fila falla (correu repetit, sense nom...): no s'ha creat ningú.
    alert(e?.message || "No s'ha pogut importar el fitxer.")
    return
  }
  auditLog(authStore.userId, 'IMPORT_CSV', 'user', null, `Importats ${newUsers.length} treballadors`)
  await fetchData()
  importResults.value = results
  csvPreview.value = []
}

function initials(n) { return n.split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase() }
function getScheduleName(id) { return schedules.value.find(s => s.id === id)?.name || '—' }
function formatDate(d) { return new Date(d).toLocaleDateString('ca-ES', { day: '2-digit', month: 'short', year: 'numeric' }) }

// ── CP Assignment management ──
const showCpModal = ref(false)
const cpUser = ref(null)
// L'assignació activa ja ve carregada a extraData (bulk-index): abans es cridava l'API sense esperar
// la resposta i el modal rebia una promesa, de manera que «Assignació activa» no sortia mai.
const activeCpAssignment = computed(() => (cpUser.value ? extraData.value[cpUser.value.id]?.cpAssignment : null) || null)
const cercaCp = ref('')
const normCp = (t) => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const cpsFiltrats = computed(() => {
  const q = normCp(cercaCp.value.trim())
  return q ? postalCodes.filter(cp => cp.code.includes(q) || normCp(cp.zone).includes(q)) : postalCodes
})
// Quantes persones (sense comptar la que s'està editant) tenen cada CP assignat ara mateix.
const cobertura = computed(() => {
  const n = {}
  Object.entries(extraData.value || {}).forEach(([uid, d]) => {
    if (Number(uid) === cpUser.value?.id) return
    ;(d?.cpAssignment?.postal_codes || []).forEach(cp => { n[cp] = (n[cp] || 0) + 1 })
  })
  return n
})
const cpsPerAfegir = computed(() => cpsFiltrats.value.filter(cp => !newCpForm.postal_codes.includes(cp.code)).length)
function seleccionaTotsCp() {
  cpsFiltrats.value.forEach(cp => { if (!newCpForm.postal_codes.includes(cp.code)) newCpForm.postal_codes.push(cp.code) })
}
function toggleCp(cp) {
  const i = newCpForm.postal_codes.indexOf(cp)
  if (i >= 0) newCpForm.postal_codes.splice(i, 1)
  else newCpForm.postal_codes.push(cp)
}
const newCpForm = reactive({ postal_codes: [], valid_from: new Date().toISOString().split('T')[0], valid_to: '' })

async function openCpModal(user) {
  cpUser.value = user
  cercaCp.value = ''
  Object.assign(newCpForm, { postal_codes: [], valid_from: new Date().toISOString().split('T')[0], valid_to: '' })
  const active = extraData.value[user.id]?.cpAssignment
  if (active) newCpForm.postal_codes = [...active.postal_codes]
  showCpModal.value = true
}

async function saveCpAssignment() {
  if (!newCpForm.postal_codes.length || !newCpForm.valid_from) return
  try {
    // 1. Get all zones
    const zones = await db.getZones()
    // 2. Find a zone that matches exactly these postal codes, or create one
    const sortedNew = [...newCpForm.postal_codes].sort().join(',')
    let zone = zones.find(z => {
      const sortedZ = [...(z.postal_codes || [])].sort().join(',')
      return sortedZ === sortedNew && z.type === 'CP'
    })

    if (!zone) {
      zone = await db.addZone({
        name: `Zona CP ${newCpForm.postal_codes[0]}${newCpForm.postal_codes.length > 1 ? '...' : ''}`,
        type: 'CP',
        province: 'Barcelona',
        postal_codes: [...newCpForm.postal_codes],
        municipalities: [],
        active: true
      })
    }

    // 3. Assign worker to zone
    await db.assignZone(zone.id, cpUser.value.id, newCpForm.valid_from, newCpForm.valid_to || null)
    
    // Update legacy field for compatibility
    const user = await db.getUser(cpUser.value.id)
    // if (user) await db.updateUser({ ...user, postal_code_assigned: newCpForm.postal_codes[0] })
    if (user) await db.updateUser({ id: user.id, postal_code_assigned: newCpForm.postal_codes[0], specialties: (user.specialties || []).map(s => s.code), departments: (user.departments || []).map(d => d.code), lots: (user.lots || []).map(l => l.code) })
    
    auditLog(authStore.userId, 'ASSIGN_ZONE', 'user', cpUser.value.id, `Zona CP: ${newCpForm.postal_codes.join(',')}`)
    await fetchData()
    await desatIncrustat(openCpModal, () => { showCpModal.value = false })
    // Els fitxatges pendents fora de zona es tornen a comprovar amb els codis postals nous.
    const nZona = await reavaluaZonaPersona(cpUser.value.id).catch(e => { console.error(e); return 0 })
    if (nZona) await fetchData()
    alert('✅ Assignació de zona (CP) desada correctament!' + textReavaluats(nZona))
  } catch (e) {
    console.error(e)
    alert('Error en desar l\'assignació de zona.')
  }
}

function getCpZoneFn(code) { return BARCELONA_POSTAL_CODES[code]?.zone || code }

// «Treure l'assignació»: perquè no es pot desar amb 0 codis (l'assignació sempre ha de tenir-ne algun).
const traientCp = ref(false)
async function treuCpAssignment() {
  if (!activeCpAssignment.value || !(await confirma(`Treure l'assignació de codis postals de ${cpUser.value?.name}? No fitxarà vàlidament a cap CP fins que no se'n torni a assignar.`))) return
  traientCp.value = true
  try {
    await db.removeZoneWorker(activeCpAssignment.value.id, cpUser.value.id)
    auditLog(authStore.userId, 'REMOVE_ZONE', 'user', cpUser.value.id, 'Treta l’assignació de codis postals')
    await fetchData()
    newCpForm.postal_codes = []
    avisa('✅ Assignació de codis postals treta.', 'success')
  } catch (e) {
    console.error(e)
    avisa("No s'ha pogut treure l'assignació.", 'error')
  }
  traientCp.value = false
}

// ── Ambulatory Points management ──
const showPointsModal = ref(false)
const pointsTab = ref('center')
const pointsUser = ref(null)
const userPoints = computed(() => pointsUser.value ? (extraData.value[pointsUser.value.id]?.points || []) : [])
const userCenters = computed(() => pointsUser.value ? (extraData.value[pointsUser.value.id]?.centers || []) : [])
const newPoint = reactive({ name: '', lat: 41.3770, lng: 2.1600, radius: 100 })
const newCenterId = ref('')

function openPointsModal(user) {
  pointsUser.value = user
  pointsTab.value = 'center'
  newCenterId.value = ''
  Object.assign(newPoint, { name: '', lat: 41.3770, lng: 2.1600, radius: 100 })
  showPointsModal.value = true
}

// En assignar un centre o un punt, el servidor torna a comprovar els fitxatges pendents que
// havien quedat fora de zona: si ara hi cauen dins, deixen de ser-ho.
function avisaReavaluats(r) {
  const n = r?.fitxatges_reavaluats || 0
  if (n > 0) alert(`${n} fitxatge${n === 1 ? '' : 's'} pendent${n === 1 ? '' : 's'} que sortia${n === 1 ? '' : 'n'} fora de zona ara queda${n === 1 ? '' : 'en'} dins amb el centre o punt nou.`)
}

async function addCenter() {
  if (!newCenterId.value) return
  try {
    const r = await db.assignAmbulatoryCenter(newCenterId.value, pointsUser.value.id, new Date().toISOString().split('T')[0], null)
    auditLog(authStore.userId, 'ASSIGN_CENTER', 'user', pointsUser.value.id, `Centro assignat: ${newCenterId.value}`)
    newCenterId.value = ''
    await fetchData()
    avisaReavaluats(r)
  } catch (e) { console.error(e) }
}

async function removeCenter(id) {
  if (await confirma('Retirar aquest centre per al treballador?')) {
    try {
      await db.removeAmbulatoryCenterWorker(id, pointsUser.value.id)
      auditLog(authStore.userId, 'REMOVE_CENTER', 'user', pointsUser.value?.id, `Centre retirat: ${id}`)
      await fetchData()
    } catch (e) { console.error(e) }
  }
}

async function addPoint() {
  if (!newPoint.name || !newPoint.lat || !newPoint.lng) return
  try {
    const locations = await db.getWorkLocations()
    let loc = locations.find(l => l.name === newPoint.name)
    if (!loc) {
      loc = await db.addWorkLocation({
        name: newPoint.name,
        address: 'Ambulatòria Manual',
        lat: newPoint.lat,
        lng: newPoint.lng,
        radius: newPoint.radius,
        active: true
      })
    }
    const r = await db.assignWorkLocation(loc.id, pointsUser.value.id, new Date().toISOString().split('T')[0], null)

    auditLog(authStore.userId, 'ADD_WORK_LOCATION', 'user', pointsUser.value.id, `Punt manual afegit: ${newPoint.name}`)
    Object.assign(newPoint, { name: '', lat: 41.3770, lng: 2.1600, radius: 100 })
    await fetchData()
    avisaReavaluats(r)
  } catch (e) { console.error(e) }
}

async function removePoint(id) {
  if (await confirma('Desactivar aquest punt manual per al treballador?')) {
    try {
      await db.removeWorkLocationWorker(id, pointsUser.value.id)
      auditLog(authStore.userId, 'REMOVE_WORK_LOCATION', 'user', pointsUser.value?.id, `Punt manual retirat: ${id}`)
      await fetchData()
    } catch (e) { console.error(e) }
  }
}

// ── Municipal Assignment management (VALLES) ──
const showMuniModal = ref(false)
const muniUser = ref(null)
// Llegit de les dades ja carregades en bloc (igual que activeCpAssignment): abans cridava
// db.getActiveMunicipalAssignment() dins d'un computed, que retornava la promesa sense resoldre
// i el bloc «Assignació activa» no arribava a sortir mai amb dades.
const activeMuniAssignment = computed(() => (muniUser.value ? extraData.value[muniUser.value.id]?.muniAssignment : null) || null)
const newMuniForm = reactive({ municipalities: [], valid_from: new Date().toISOString().split('T')[0], valid_to: '' })

async function openMuniModal(user) {
  muniUser.value = user
  Object.assign(newMuniForm, { municipalities: [], valid_from: new Date().toISOString().split('T')[0], valid_to: '' })
  const active = extraData.value[user.id]?.muniAssignment
  if (active) newMuniForm.municipalities = [...active.municipalities]
  showMuniModal.value = true
}

async function saveMuniAssignment() {
  if (!newMuniForm.municipalities.length || !newMuniForm.valid_from) return
  try {
    const zones = await db.getZones()
    const sortedNew = [...newMuniForm.municipalities].sort().join(',')
    let zone = zones.find(z => {
      const sortedZ = [...(z.municipalities || [])].sort().join(',')
      return sortedZ === sortedNew && z.type === 'MUNICIPALITY'
    })

    if (!zone) {
      zone = await db.addZone({
        name: `Zona Muni ${newMuniForm.municipalities[0]}${newMuniForm.municipalities.length > 1 ? '...' : ''}`,
        type: 'MUNICIPALITY',
        province: 'Barcelona',
        postal_codes: [],
        municipalities: [...newMuniForm.municipalities],
        active: true
      })
    }

    await db.assignZone(zone.id, muniUser.value.id, newMuniForm.valid_from, newMuniForm.valid_to || null)
    
    auditLog(authStore.userId, 'ASSIGN_ZONE_MUNI', 'user', muniUser.value.id, `Municipis: ${newMuniForm.municipalities.join(',')}`)
    await fetchData()
    await desatIncrustat(openMuniModal, () => { showMuniModal.value = false })
    // Els fitxatges pendents fora de zona es tornen a comprovar amb els municipis nous.
    const nZona = await reavaluaZonaPersona(muniUser.value.id).catch(e => { console.error(e); return 0 })
    if (nZona) await fetchData()
    alert('✅ Assignació de zona (Municipis) desada correctament!' + textReavaluats(nZona))
  } catch (e) {
    console.error(e)
    alert('Error en desar l\'assignació municipal.')
  }
}

// «Treure l'assignació»: perquè no es pot desar amb 0 municipis seleccionats.
const traientMuni = ref(false)
async function treuMuniAssignment() {
  if (!activeMuniAssignment.value || !(await confirma(`Treure l'assignació de municipis de ${muniUser.value?.name}? No fitxarà vàlidament a cap municipi fins que no se'n torni a assignar.`))) return
  traientMuni.value = true
  try {
    await db.removeZoneWorker(activeMuniAssignment.value.id, muniUser.value.id)
    auditLog(authStore.userId, 'REMOVE_ZONE', 'user', muniUser.value.id, 'Treta l’assignació de municipis')
    await fetchData()
    newMuniForm.municipalities = []
    avisa('✅ Assignació de municipis treta.', 'success')
  } catch (e) {
    console.error(e)
    avisa("No s'ha pogut treure l'assignació.", 'error')
  }
  traientMuni.value = false
}
// Al final de l'script: ha d'anar DESPRÉS de declarar pestanyaFitxa i showEditModal (si no, la pantalla queda en blanc).
watch([pestanyaFitxa, showEditModal], obrePestanyaIncrustada)
</script>

<style scoped>
.emp-accions { display: flex; flex-direction: column; gap: 4px; width: max-content; min-width: 120px; }
.emp-accions .btn { justify-content: flex-start; width: 100%; white-space: nowrap; }
.error-desar { margin: 12px 0 0; padding: 10px 12px; border: 1px solid #fecdd3; border-radius: 8px; background: #fff1f2; color: #be123c; font-size: 0.85rem; }
.error-desar ul { margin: 6px 0 0; padding-left: 18px; }
.error-camp { color: #be123c; margin-top: 4px; }
.modul-jornada { margin: 4px 0 14px; padding: 10px 12px; border: 1px solid var(--color-border-light, #e5e7eb); border-radius: 8px; background: var(--color-bg, #f8fafc); }
.modul-titol { font-weight: 700; margin-bottom: 8px; }
.modul-graella { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 8px; }
.modul-graella > div { display: flex; flex-direction: column; font-size: 0.85rem; }
.modul-graella strong { font-size: 1rem; }
.canvi-jornada { margin-top: 8px; padding: 8px 10px; border: 1px dashed var(--color-border-light, #e5e7eb); border-radius: 8px; }
.taula-jornada { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
.taula-jornada th, .taula-jornada td { padding: 3px 6px; border-bottom: 1px solid var(--color-border-light, #e5e7eb); text-align: left; white-space: nowrap; }
.camp-error { border-color: #be123c !important; }
.eines { position: relative; }
.eines-fletxa { display: inline-block; margin-left: 4px; transition: transform 0.15s; }
.eines-fletxa.oberta { transform: rotate(180deg); }
.eines-menu {
  position: absolute; top: calc(100% + 6px); right: 0; z-index: 50; min-width: 280px;
  background: var(--color-bg-card, #fff); border: 1px solid var(--color-border, #e2e8f0);
  border-radius: 12px; box-shadow: 0 12px 32px rgba(15, 23, 42, 0.16); padding: 6px;
}
.eines-opcio {
  display: flex; align-items: center; gap: 12px; width: 100%; padding: 10px 12px;
  background: none; border: 0; border-radius: 8px; cursor: pointer; text-align: left; color: var(--color-text);
}
.eines-opcio:hover, .eines-opcio:focus-visible { background: var(--color-bg-hover, #edf2f7); outline: none; }
/* Finestres teletransportades dins la fitxa: sense fons fosc, ni capçalera pròpia, ni «Cancel·lar». */
.fitxa-incrustat .modal-overlay { position: static; display: block; background: none; padding: 0; inset: auto; backdrop-filter: none; }
.fitxa-incrustat .modal { max-width: none !important; width: 100%; box-shadow: none; border: 0; padding: 0; max-height: none; overflow: visible; }
.fitxa-incrustat .modal-header { display: none; }
.fitxa-incrustat .modal-footer .btn-outline { display: none; }
.eines-opcio strong { display: block; font-size: 0.9rem; }
.eines-opcio small { display: block; font-size: 0.78rem; color: var(--color-text-secondary); margin-top: 1px; }
.eines-icona { font-size: 1.2rem; width: 28px; text-align: center; }
@media (max-width: 600px) { .eines-menu { right: auto; left: 0; } }
.tr-filtre { width: auto; min-width: 170px; }
.rol-fila { grid-column: 1 / -1; }
.rol-linia { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.rol-linia .form-select { width: 220px; flex: none; }
.ent-xip { font-size: .66rem; font-weight: 700; padding: 1px 7px; border-radius: 99px; letter-spacing: .02em; white-space: nowrap; }
.ent-CRIL { background: #e3ecf7; color: #1a3c5e; }
.ent-CRT { background: #ddf2ee; color: #00665a; }
.ent-rol { background: #fff4e0; color: #8a5300; }
.ent-CRIL_CRT { background: #efe6f7; color: #5b2b86; }
.ent-hosp { background: #fdecea; color: #a12a22; }
.tr-check { width: 34px; text-align: center; }
.tr-check input { width: 16px; height: 16px; cursor: pointer; }
.tr-fila-sel { background: rgba(0, 128, 108, 0.06); }
.tr-seleccio { position: sticky; top: 8px; z-index: 5; display: flex; flex-wrap: wrap; align-items: center; gap: 8px;
  margin-bottom: 12px; padding: 10px 14px; border-radius: 12px; background: var(--color-primary, #00806C); color: #fff; box-shadow: 0 6px 18px rgba(0,128,108,.22); }
.tr-seleccio strong { margin-right: 6px; }
.tr-seleccio .btn-outline { background: #fff; }
.tr-sep { width: 1px; height: 22px; background: rgba(255,255,255,.3); margin: 0 4px; }
.tr-buida { margin-left: auto; }
.tr-sense-acces { background: #fdecea; color: #a12a22; font-size: .7rem; }
/* ── Estat a la fitxa ── */
.estat-bloc { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.estat-xip { display: inline-block; font-size: .82rem; font-weight: 700; padding: 3px 12px; border-radius: 999px; }
.estat-xip.actiu { background: #E8F8F2; color: #0A7C5E; }
.estat-xip.inactiu { background: #FDECEA; color: #A12A22; }
/* ── Fitxa del treballador ── */
.fitxa-tabs { display: flex; gap: 4px; border-bottom: 2px solid var(--color-border-light, #e5eaf0); margin-bottom: 16px; overflow-x: auto; }
.fitxa-tab { background: none; border: none; padding: 9px 14px; font: inherit; font-size: .86rem; font-weight: 700; color: var(--color-text-muted, #7a8aa0); cursor: pointer; border-bottom: 3px solid transparent; margin-bottom: -2px; white-space: nowrap; }
.fitxa-tab.actiu { color: var(--color-primary, #094E8C); border-bottom-color: var(--color-primary, #094E8C); }
.fitxa-graella { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0 16px; }
.fitxa-bloc { border: 1px solid var(--color-border-light, #e5eaf0); border-radius: 10px; padding: 12px 14px; margin: 8px 0 14px; background: var(--color-bg, #f8fafc); }
.prac-progres { margin-top: 4px; }
.prac-avis { font-size: .8rem; background: rgba(9, 78, 140, .06); border-left: 3px solid var(--color-primary, #094E8C); border-radius: 6px; padding: 7px 10px; margin: 0 0 10px; color: var(--color-text-secondary, #475569); }
.prac-avis-alerta { background: #FFF8E1; border-left-color: #D9A400; color: #7a5a00; margin-top: 8px; }
.prac-barra { height: 10px; border-radius: 999px; background: #e2e8f0; overflow: hidden; }
.prac-barra > div { height: 100%; background: linear-gradient(90deg, #0DAF83, #0A7C5E); border-radius: 999px; transition: width .3s; }
.prac-xifres { display: flex; gap: 14px; flex-wrap: wrap; margin-top: 6px; font-size: .82rem; }
/* ── Codis postals compactes a la taula ── */
.cp-xip-mini { background: var(--color-bg); border: 1px solid var(--color-border-light); border-radius: 4px; padding: 2px 6px; font-size: .72rem; font-variant-numeric: tabular-nums; }
.cp-xip-mini.mes { background: rgba(9, 78, 140, .08); border-color: rgba(9, 78, 140, .25); color: var(--color-primary, #094E8C); font-weight: 700; cursor: help; }
.cp-xip-mini.tota { background: rgba(13, 175, 131, .1); border-color: rgba(13, 175, 131, .35); color: #0A7C5E; font-weight: 700; cursor: help; }
/* ── Modal d'assignació de codis postals ── */
.cp-actual { background: rgba(76, 175, 80, .07); border-radius: 10px; padding: 12px; border-left: 3px solid var(--color-success); margin-bottom: 16px; }
.cp-actual-cap { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; }
.cp-xips { margin-top: 6px; display: flex; gap: 6px; flex-wrap: wrap; }
.cp-xip { display: inline-flex; align-items: center; gap: 5px; font-size: .78rem; padding: 3px 10px; border-radius: 999px; background: #fff; border: 1px solid var(--color-border-light, #e5eaf0); }
.cp-xip.triat { background: rgba(9, 78, 140, .08); border-color: var(--color-primary, #094E8C); color: var(--color-primary, #094E8C); }
.cp-treu { background: none; border: none; cursor: pointer; color: inherit; font-size: .8rem; padding: 0 0 0 2px; opacity: .7; }
.cp-treu:hover { opacity: 1; }
.cp-triats { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 10px; min-height: 30px; }
.cp-cerca-fila { display: flex; gap: 8px; align-items: center; margin-bottom: 8px; }
.cp-cerca-fila .form-input { flex: 1; min-width: 0; }
.cp-tots { white-space: nowrap; min-height: 42px; }
.cp-graella { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 6px; max-height: 260px; overflow-y: auto; border: 1px solid var(--color-border-light, #e5eaf0); border-radius: 10px; padding: 8px; margin-bottom: 14px; }
.cp-opcio { display: flex; flex-direction: column; align-items: flex-start; gap: 1px; text-align: left; padding: 7px 9px; border-radius: 8px; border: 1px solid var(--color-border-light, #e5eaf0); background: var(--color-surface, #fff); cursor: pointer; min-height: 44px; }
.cp-opcio:hover { border-color: var(--color-primary, #094E8C); }
.cp-opcio.sel { background: rgba(9, 78, 140, .08); border-color: var(--color-primary, #094E8C); }
.cp-codi { font-weight: 800; font-size: .84rem; color: var(--color-text); }
.cp-opcio.sel .cp-codi { color: var(--color-primary, #094E8C); }
.cp-barri { font-size: .72rem; color: var(--color-text-muted, #7a8aa0); line-height: 1.2; }
.cp-qui { font-size: .68rem; color: var(--color-text-muted, #94a3b8); margin-top: 2px; }
.zona-vistes { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; margin: 4px 0 12px; }
.zona-vista { border: 1px solid var(--color-border); background: var(--color-bg-card); border-radius: 999px; padding: 6px 14px; font-size: .85rem; cursor: pointer; }
.zona-vista.actiu { background: var(--color-primary); color: #fff; border-color: var(--color-primary); }
.zona-vista-n { margin-left: 4px; background: rgba(0,0,0,.12); border-radius: 99px; padding: 0 6px; font-size: .72rem; font-weight: 700; }
</style>
