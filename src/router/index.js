import { createRouter, createWebHashHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const routes = [
  {
    path: '/login',
    name: 'login',
    component: () => import('../views/LoginView.vue'),
    meta: { guest: true }
  },
  {
    // Destí obligat quan l'API respon 423 (must_change_password=true).
    path: '/canvi-contrasenya-obligatori',
    name: 'force-password-change',
    component: () => import('../views/ForcePasswordChangeView.vue'),
    meta: { requiresAuth: true }
  },
  // ── Admin routes ──
  {
    path: '/',
    name: 'dashboard',
    component: () => import('../views/DashboardView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    // Tauler senzill de RRHH (és el seu Inici); aquí perquè administració també el pugui veure.
    path: '/tauler',
    name: 'tauler',
    component: () => import('../components/TaulerRrhh.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    // Safata de pendents — visible per a staff (admin/hr/coordinator)
    path: '/safata',
    name: 'safata',
    component: () => import('../views/SafataView.vue'),
    meta: { requiresAuth: true }
  },
  {
    // Control d'hores complementàries i extraordinàries — staff
    path: '/hours-control',
    name: 'hours-control',
    component: () => import('../views/HoursControlView.vue'),
    meta: { requiresAuth: true }
  },
  {
    path: '/work-logs',
    name: 'work-logs',
    component: () => import('../views/WorkLogsView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/absences',
    name: 'absences',
    component: () => import('../views/AbsencesView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    /* Política de segon factor (Direcció, 01-08-2026). Només admin: no és administrar un
       compte, és decidir com entra tothom. Qui talla de veritat és l'API. */
    path: '/seguretat/segon-factor',
    name: 'segon-factor',
    component: () => import('../views/SegonFactorPoliticaView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    /* Quadre de disponibilitat setmanal (Direcció, 31-07-2026). requiresAdmin cobreix el
       personal de gestió; qui talla de veritat és l'API amb role:admin,hr. */
    path: '/disponibilitat',
    name: 'disponibilitat',
    component: () => import('../views/DisponibilitatView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    /* Quadrant (RRHH, 19-10-2026): l'horari de cada persona dia a dia. Només RRHH i admin
       (coordinació no); qui talla de veritat és l'API amb role:admin,hr. */
    path: '/quadrant',
    name: 'quadrant',
    component: () => import('../views/QuadrantView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true },
    beforeEnter: () => (useAuthStore().canManageStaff ? true : { name: 'dashboard' })
  },
  {
    /* Previst, real i computable. Només RRHH i admin, com l'API. */
    path: '/conteig-jornada',
    name: 'conteig-jornada',
    component: () => import('../views/ConteigJornadaView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true },
    beforeEnter: () => (useAuthStore().canManageStaff ? true : { name: 'dashboard' })
  },
  {
    /* Neteja de plantilles d'horari (RRHH, 19-10-2026). Només RRHH i admin, com l'API. */
    path: '/plantilles-horari',
    name: 'plantilles-horari',
    component: () => import('../views/PlantillesHorariView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true },
    beforeEnter: () => (useAuthStore().canManageStaff ? true : { name: 'dashboard' })
  },
  {
    path: '/employees',
    name: 'employees',
    component: () => import('../views/EmployeesView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/expedient',
    name: 'expedient',
    component: () => import('../views/ExpedientView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/millores',
    name: 'millores',
    component: () => import('../views/MilloresView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/rlt',
    name: 'rlt',
    component: () => import('../views/RltView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    // Comitè: representants, crèdit horari i validació de les hores. L'API talla amb role:admin,hr.
    path: '/comite',
    name: 'comite',
    component: () => import('../views/ComiteAdminView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    // Hores de representació pròpies. Sense requiresWorker: un representant pot tenir qualsevol rol;
    // si no té mandat, la pantalla ho diu i l'API no deixa registrar res.
    path: '/worker/comite',
    name: 'worker-comite',
    component: () => import('../views/ComiteHoresView.vue'),
    meta: { requiresAuth: true }
  },
  {
    path: '/comunicacio-certificada',
    name: 'certified-mail',
    component: () => import('../views/CertifiedMailView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/rendiment',
    name: 'rendiment',
    component: () => import('../views/RendimentView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/disciplinary',
    name: 'disciplinary',
    component: () => import('../views/DisciplinaryView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/conciliacio',
    name: 'conciliacio',
    component: () => import('../views/ConciliacioView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/compliance',
    name: 'compliance',
    component: () => import('../views/ComplianceView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/integrity',
    name: 'integrity',
    component: () => import('../views/IntegrityView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true, blockHr: true }
  },
  {
    // Bolcat de l'Excel de RRHH (vacances, permisos, baixes, hores sindicals). Admin i RRHH.
    path: '/absences/importa',
    name: 'absences-importa',
    component: () => import('../views/ImportaAbsenciesView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/permisos-config',
    name: 'permisos-config',
    component: () => import('../views/PermisosConfigView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/auth-codes',
    name: 'auth-codes',
    component: () => import('../views/AuthCodesView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/reports',
    name: 'reports',
    component: () => import('../views/ReportsView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/excedencies',
    name: 'excedencies',
    component: () => import('../views/ExcedenciesView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/payrolls-admin',
    name: 'payrolls-admin',
    component: () => import('../views/PayrollsAdminView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true, blockHr: true }
  },
  {
    path: '/audit',
    name: 'audit',
    component: () => import('../views/AuditView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true, blockHr: true }
  },
  {
    path: '/documents',
    name: 'documents',
    component: () => import('../views/DocumentsAdminView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/settings',
    name: 'settings',
    component: () => import('../views/SettingsView.vue'),
    meta: { requiresAuth: true }
  },
  {
    // Portal d'accés únic: el llançador el veu TOTHOM autenticat (worker i gestió).
    path: '/portal',
    name: 'portal',
    component: () => import('../views/PortalView.vue'),
    meta: { requiresAuth: true }
  },
  {
    // Qui pot entrar a què: només admin/hr (el backend també ho imposa).
    path: '/portal/accessos',
    name: 'portal-accessos',
    component: () => import('../views/PortalAccessosView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    // Guia dels apartats i historial de novetats: per a tothom.
    path: '/ajuda',
    name: 'ajuda',
    component: () => import('../views/AjudaView.vue'),
    meta: { requiresAuth: true }
  },
  {
    path: '/privacy',
    name: 'privacy',
    component: () => import('../views/PrivacyView.vue'),
    meta: { requiresAuth: true }
  },
  // ── Worker routes ──
  {
    path: '/worker',
    name: 'worker-dashboard',
    component: () => import('../views/WorkerDashboard.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  {
    path: '/worker/calendar',
    name: 'worker-calendar',
    component: () => import('../views/WorkerDashboard.vue'),
    meta: { requiresAuth: true, requiresWorker: true },
    props: { initialTab: 'calendar' }
  },
  {
    path: '/worker/absences',
    name: 'worker-absences',
    component: () => import('../views/WorkerDashboard.vue'),
    meta: { requiresAuth: true, requiresWorker: true },
    props: { initialTab: 'absences' }
  },
  {
    path: '/worker/excedencies',
    name: 'worker-excedencies',
    component: () => import('../views/WorkerDashboard.vue'),
    meta: { requiresAuth: true, requiresWorker: true },
    props: { initialTab: 'excedencies' }
  },
  {
    path: '/worker/history',
    name: 'worker-history',
    component: () => import('../views/WorkerDashboard.vue'),
    meta: { requiresAuth: true, requiresWorker: true },
    props: { initialTab: 'history' }
  },
  {
    path: '/worker/safata',
    name: 'worker-safata',
    component: () => import('../views/WorkerInboxView.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  {
    path: '/worker/settings',
    name: 'worker-settings',
    component: () => import('../views/WorkerDashboard.vue'),
    meta: { requiresAuth: true, requiresWorker: true },
    props: { initialTab: 'settings' }
  },
  {
    path: '/worker/menu',
    name: 'worker-menu',
    component: () => import('../views/WorkerDashboard.vue'),
    meta: { requiresAuth: true, requiresWorker: true },
    props: { initialTab: 'menu' }
  },
  {
    path: '/admin/menu',
    name: 'admin-menu',
    component: () => import('../views/DashboardView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true },
    props: { initialTab: 'menu' }
  },
  {
    path: '/worker/documents',
    name: 'worker-documents',
    component: () => import('../views/DocumentsWorkerView.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  {
    path: '/worker/payrolls',
    name: 'worker-payrolls',
    component: () => import('../views/PayrollsWorkerView.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  {
    path: '/worker/chat',
    name: 'worker-chat',
    component: () => import('../views/ChatView.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  {
    // Biblioteca de documents (formacions, protocols...): tothom la consulta; RRHH i Superior la gestionen
    path: '/worker/biblioteca',
    name: 'worker-biblioteca',
    component: () => import('../views/BibliotecaView.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  {
    path: '/biblioteca',
    name: 'biblioteca',
    component: () => import('../views/BibliotecaView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    // Incidències: el treballador n'envia (RRHH i Superior les reben a /incidencies)
    path: '/worker/incidencia',
    name: 'worker-incidencia',
    component: () => import('../views/IncidenciaView.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  {
    // Canvi de zona o d'horari: la persona de domiciliària el proposa; RRHH i Superior l'accepten o el rebutgen a /canvis
    path: '/worker/canvis',
    name: 'worker-canvis',
    component: () => import('../views/CanviZonaHorariView.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  {
    // Fitxatges sense ubicació per persona (RRHH i Superior)
    path: '/sense-ubicacio',
    name: 'sense-ubicacio',
    component: () => import('../views/SenseUbicacioView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    // Des d'on i amb quin dispositiu fitxa cada persona (admin i RRHH)
    path: '/origen-fitxatges',
    name: 'origen-fitxatges',
    component: () => import('../views/OrigenFitxatgesView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/canvis',
    name: 'canvis',
    component: () => import('../views/CanvisView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  {
    path: '/incidencies',
    name: 'incidencies',
    component: () => import('../views/IncidenciesView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true, permetInformatica: true }
  },
  {
    path: '/novetats',
    name: 'novetats',
    component: () => import('../views/NovetatsAdminView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true, nomesGestio: true }
  },
  {
    path: '/control-fitxatges',
    name: 'control-fitxatges',
    component: () => import('../views/ControlFitxatgesView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true, nomesGestio: true }
  },
  {
    path: '/worker/compliance',
    name: 'worker-compliance',
    component: () => import('../views/WorkerComplianceView.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  {
    // El rendiment propi: qui és mesurat ha de poder veure la seva mesura i rebatre-la.
    path: '/worker/rendiment',
    name: 'worker-rendiment',
    component: () => import('../views/ElMeuRendimentView.vue'),
    meta: { requiresAuth: true, requiresWorker: true }
  },
  // ── Admin Chat Supervision ──
  {
    path: '/chat-admin',
    name: 'chat-admin',
    component: () => import('../views/ChatAdminView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true, blockHr: true }
  },
  // ── Work Log Detail (vista de tramos segmentados) ──
  {
    path: '/work-logs/:id/detail',
    name: 'work-log-detail',
    component: () => import('../views/WorkLogDetailView.vue'),
    meta: { requiresAuth: true }
  },
  // ── Break Settings (configuración de pausa) ──
  {
    path: '/break-settings',
    name: 'break-settings',
    component: () => import('../views/BreakSettingsView.vue'),
    // RRHH també gestiona la pausa obligatòria (general i per persona).
    meta: { requiresAuth: true, requiresAdmin: true }
  },
  // ── Mail Settings (configuració de correu) ──
  {
    path: '/mail-settings',
    name: 'mail-settings',
    component: () => import('../views/MailSettingsView.vue'),
    meta: { requiresAuth: true, requiresAdmin: true, blockHr: true }
  }
]

const router = createRouter({
  history: createWebHashHistory(),
  routes
})

router.beforeEach(async (to, from, next) => {
  const authStore = useAuthStore()

  // Wait for initial auth check if not already done
  if (!authStore.isInitialized) {
    await authStore.init()
  }

  // Sessió caducada: l'apiClient ja ha esborrat el token, però l'estat seguia «connectat» i
  // el login rebotava cap a l'inici (perdent la pàgina i el motiu). Es dona per tancada.
  if (authStore.isAuthenticated && !localStorage.getItem('crt_api_token')) {
    authStore.user = null
    authStore.token = null
    authStore.isAuthenticated = false
  }

  // If requires auth and not authenticated, redirect to login
  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    // Es recorda on anava per tornar-hi després d'entrar.
    next({ name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} })
    return
  }
  
  // Contrasenya temporal pendent de canviar: bloqueja tota la resta de rutes
  // autenticades (l'API també ho talla amb 423, aixo evita l'ensurt de pantalles buides).
  if (authStore.isAuthenticated && authStore.user?.must_change_password && to.name !== 'force-password-change') {
    next({ name: 'force-password-change' })
    return
  }
  if (to.name === 'force-password-change' && !authStore.user?.must_change_password) {
    next(authStore.isWorker ? { name: 'worker-dashboard' } : { name: 'dashboard' })
    return
  }

  // If admin-only route and user is worker, redirect to worker dashboard
  // Coordinators can access admin routes too
  if (to.meta.requiresAdmin && authStore.user?.role === 'worker' && !(to.meta.permetInformatica && authStore.user?.es_informatica)) {
    next({ name: 'worker-dashboard' })
    return
  }

  // Responsable RRHH (hr): casi-admin però SENSE nòmines ni configuració de sistema/seguretat.
  if (to.meta.blockHr && authStore.user?.role === 'hr') {
    next({ name: 'dashboard' })
    return
  }

  // If worker-only route and user is admin, allow (admin can preview worker view)
  // But redirect workers trying to access admin routes
  if (to.meta.requiresWorker && authStore.user?.role !== 'worker' && authStore.user?.role !== 'admin') {
    next({ name: 'dashboard' })
    return
  }
  
  // If logged in and trying to access login page, redirect based on role
  if (to.meta.guest && authStore.isAuthenticated) {
    if (authStore.isWorker) {
      next({ name: 'worker-dashboard' })
    } else {
      next({ name: 'dashboard' })
    }
    return
  }
  
  next()
})

export default router
