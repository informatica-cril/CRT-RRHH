// Catàleg de pantalles per al cercador de la capçalera. Les condicions de rol són les MATEIXES que les
// del menú lateral (Sidebar / WorkerSidebar): el cercador no ha d'oferir res que el rol no pugui obrir.
// `claus` porta sinònims (també en castellà) perquè «nóminas» o «fichajes» trobin la pantalla.

const GESTIO = [
  { nom: 'Inici', ruta: '/', icona: '🏠', claus: 'inici dashboard panel inicio' },
  { nom: "Safata d'avisos", ruta: '/safata', icona: '📥', claus: 'pendents bandeja pendientes', pot: a => a.isStaff },
  { nom: 'Fitxatges', ruta: '/work-logs', icona: '⏱', claus: 'fitxatges jornada fichajes registros horas' },
  { nom: "Control d'hores", ruta: '/hours-control', icona: '🕐', claus: 'complementaries extra horas control', pot: a => a.isStaff },
  { nom: 'Absències i permisos', ruta: '/absences', icona: '📋', claus: 'permisos vacances baixes ausencias vacaciones bajas' },
  { nom: 'Excedències', ruta: '/excedencies', icona: '📄', claus: 'excedencias' },
  { nom: 'Hores de més', ruta: '/auth-codes', icona: '⏱', claus: 'hores extra de mes codis codigos autorizacion autoritzacio peticions' },
  { nom: 'Informes', ruta: '/reports', icona: '📊', claus: 'reports informes estadistiques' },
  { nom: 'Treballadors', ruta: '/employees', icona: '👥', claus: 'personal plantilla trabajadores empleados fitxa', pot: a => a.canManageStaff },
  { nom: "Plantilles d'horari", ruta: '/plantilles-horari', icona: '🧹', claus: 'plantilles horaris duplicades netejar plantillas horarios', pot: a => a.canManageStaff },
  { nom: 'Quadrant', ruta: '/quadrant', icona: '🗓️', claus: 'quadrant horaris torns cuadrante horarios turnos calendari', pot: a => a.canManageStaff },
  { nom: 'Disponibilitat', ruta: '/disponibilitat', icona: '📅', claus: 'disponibilidad setmanal', pot: a => a.canManageStaff },
  { nom: 'Nòmines', ruta: '/payrolls-admin', icona: '💶', claus: 'nominas payroll sou sueldo', pot: a => a.isAdmin },
  { nom: 'Documents', ruta: '/documents', icona: '📁', claus: 'documents documentos signatura', pot: a => a.isAdmin },
  { nom: "Comitè d'empresa", ruta: '/comite', icona: '🤝', claus: 'comite representants credit horari sindical', pot: a => a.canManageStaff },
  { nom: 'Representació legal', ruta: '/rlt', icona: '🏛️', claus: 'rlt representacion informes', pot: a => a.canManageStaff },
  { nom: 'Expedient · Evidències', ruta: '/expedient', icona: '🗂️', claus: 'expediente evidencias', pot: a => a.canManageStaff },
  { nom: 'Expedient · Procediments', ruta: '/disciplinary', icona: '⚖️', claus: 'disciplinari sancions procedimientos', pot: a => a.canManageStaff },
  { nom: 'Conciliació', ruta: '/conciliacio', icona: '🔗', claus: 'domi identitats conciliacion', pot: a => a.canManageStaff },
  { nom: 'Rendiment', ruta: '/rendiment', icona: '📈', claus: 'rendimiento indicadors', pot: a => a.canManageStaff },
  { nom: 'Compliment', ruta: '/compliance', icona: '✅', claus: 'cumplimiento politiques acusaments', pot: a => a.canManageStaff },
  { nom: 'Comunicació certificada', ruta: '/comunicacio-certificada', icona: '✉️', claus: 'burofax comunicacion certificada', pot: a => a.canManageStaff },
  { nom: 'Propostes de millora', ruta: '/millores', icona: '💡', claus: 'mejoras suggeriments', pot: a => a.canManageStaff },
  { nom: "Importar l'Excel de RRHH", ruta: '/absences/importa', icona: '📥', claus: 'importar excel vacances permisos baixes absencies', pot: a => a.canManageStaff },
  { nom: 'Tipus de permisos', ruta: '/permisos-config', icona: '⚙️', claus: 'tipus absencia permisos configuracion', pot: a => a.canManageStaff },
  { nom: 'Pausa obligatòria', ruta: '/break-settings', icona: '☕', claus: 'pausa descans descanso', pot: a => a.isAdmin },
  { nom: 'Segon factor', ruta: '/seguretat/segon-factor', icona: '🔐', claus: '2fa seguretat seguridad doble factor', pot: a => a.isAdmin },
  { nom: 'Accessos a apps', ruta: '/portal/accessos', icona: '🧩', claus: 'portal domi accesos aplicaciones', pot: a => a.canManageStaff },
  { nom: 'Integritat', ruta: '/integrity', icona: '🔏', claus: 'segell integridad', pot: a => a.canManageStaff && a.user?.role !== 'hr' },
  { nom: 'Auditoria', ruta: '/audit', icona: '🧾', claus: 'auditoria registre accions logs', pot: a => a.isAdmin },
  { nom: 'Fitxatges sense ubicació', ruta: '/sense-ubicacio', icona: '📍', claus: 'gps ubicacio sin ubicacion geolocalitzacio', pot: a => a.isAdmin || a.isHr },
  { nom: 'Origen dels fitxatges', ruta: '/origen-fitxatges', icona: '🧭', claus: 'origen desde donde fichan dispositivo centro ip registro', pot: a => a.isAdmin || a.isHr },
  { nom: 'Canvis de zona o horari', ruta: '/canvis', icona: '🔁', claus: 'canviar zona horari cambio propuestas domiciliaria', pot: a => a.isAdmin || a.isHr },
  { nom: 'Publicar novetats', ruta: '/novetats', icona: '💥', claus: 'novedades avisos noticias bum anunci', pot: a => a.isAdmin || a.isHr },
  { nom: 'Control de fitxatges', ruta: '/control-fitxatges', icona: '📊', claus: 'control compliment percentatges retards incidencies porcentajes cumplimiento tard', pot: a => a.canManageStaff },
  { nom: 'Supervisió del xat', ruta: '/chat-admin', icona: '💬', claus: 'chat missatges supervision', pot: a => a.isAdmin },
  { nom: 'Biblioteca', ruta: '/biblioteca', icona: '📚', claus: 'protocols formacions documents', pot: a => a.isStaff },
  { nom: 'Previst i real', ruta: '/conteig-jornada', icona: '🧮', claus: 'conteig jornada previsto real', pot: a => a.canManageStaff },
  { nom: 'Ajuda', ruta: '/ajuda', icona: '❓', claus: 'ayuda guia novetats novedades' },
  { nom: 'Configuració', ruta: '/settings', icona: '⚙️', claus: 'ajustos configuracion contrasenya' },
  { nom: 'Privadesa', ruta: '/privacy', icona: '🔒', claus: 'privacidad rgpd dades' },
]

const TREBALLADOR = [
  { nom: 'Fitxar entrada i sortida', ruta: '/worker', icona: '⏱', claus: 'fitxar jornada fichar entrada sortida' },
  { nom: 'Calendari i horari', ruta: '/worker/calendar', icona: '📅', claus: 'calendario horario setmana festius' },
  { nom: 'Vacances i permisos', ruta: '/worker/absences', icona: '📋', claus: 'vacances permisos ausencias vacaciones' },
  { nom: 'Excedències', ruta: '/worker/excedencies', icona: '📄', claus: 'excedencias' },
  { nom: 'Els meus fitxatges', ruta: '/worker/history', icona: '🕐', claus: 'historial fichajes registros' },
  { nom: "Safata d'avisos", ruta: '/worker/safata', icona: '📥', claus: 'avisos pendents bandeja' },
  { nom: 'Documents per llegir i signar', ruta: '/worker/documents', icona: '📁', claus: 'documentos signar firmar' },
  { nom: 'Les meves nòmines', ruta: '/worker/payrolls', icona: '💶', claus: 'nominas sou sueldo' },
  { nom: 'Missatges', ruta: '/worker/chat', icona: '💬', claus: 'chat missatges mensajes' },
  { nom: 'El meu rendiment', ruta: '/worker/rendiment', icona: '📈', claus: 'rendimiento' },
  { nom: 'Canvi de zona o horari', ruta: '/worker/canvis', icona: '🔁', claus: 'canviar zona horari cambio propuesta codi postal', pot: a => String(a.user?.work_type || '').startsWith('DOMICILIARIA') },
  { nom: 'Tinc un problema', ruta: '/worker/incidencia', icona: '🛎️', claus: 'incidencia problema error ajuda queixa' },
  { nom: 'Normes i informació', ruta: '/worker/compliance', icona: '✅', claus: 'politicas informacion' },
  { nom: "Biblioteca de l'empresa", ruta: '/worker/biblioteca', icona: '📚', claus: 'protocols formacions biblioteca' },
  { nom: 'Ajuda', ruta: '/ajuda', icona: '❓', claus: 'ayuda guia novetats novedades' },
  { nom: 'Configuració', ruta: '/worker/settings', icona: '⚙️', claus: 'ajustos configuracion contrasenya' },
  { nom: 'Privadesa', ruta: '/privacy', icona: '🔒', claus: 'privacidad rgpd dades' },
]

export const normCerca = (t) => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

/** Totes les pantalles que el rol pot obrir. */
export const pantallesDe = (auth) => (auth.isWorker ? TREBALLADOR : GESTIO).filter(p => !p.pot || p.pot(auth))

/** Pantalles que el rol pot obrir i que coincideixen amb el text. */
export function cercaPantalles(text, auth) {
  const q = normCerca(text.trim())
  if (!q) return []
  return pantallesDe(auth).filter(p => normCerca(p.nom + ' ' + p.claus).includes(q)).slice(0, 6)
}
