// Què es considera «no complir» en un fitxatge. Les regles de zona són les mateixes a Fitxatges.
import { diaLocal } from './diaLocal.js'

// Fitxat sense GPS: no hi ha cap marca que digui «fora» i l'entrada no té veredicte. No es pot saber si era a
// la zona: no és «fora de zona» (EIPD: mai en contra per falta de dada). Es revisa igual, però com a «sense ubicació».
export function zonaDesconeguda(l) {
  const algunFora = [l.location_match, l.start_location_match, l.end_location_match, l.break_start_location_match, l.break_end_location_match]
    .some(v => v === false || v === 0)
  return !algunFora && (l.start_location_match === null || l.start_location_match === undefined)
}

export function esForaZona(l) {
  if (zonaDesconeguda(l)) return false
  return l.hour_status === 'out_of_area'
    || l.location_match === false
    || l.start_location_match === false
    || l.end_location_match === false
    || Number(l.hours_out_of_area || 0) > 0
}

const dia = l => diaLocal(l.date)

export const TIPUS = [
  { clau: 'tard', nom: 'Entra més de 15 min tard', curt: 'Tard', fn: l => Number(l.retard_min || 0) > 0 },
  { clau: 'sortida', nom: 'Sense fitxar la sortida', curt: 'Sense sortida', fn: (l, avui) => !l.end_time && dia(l) < avui },
  { clau: 'zona', nom: 'Fora de zona', curt: 'Fora de zona', fn: l => esForaZona(l) },
  { clau: 'ubicacio', nom: 'Sense ubicació', curt: 'Sense ubicació', fn: l => !!l.end_time && zonaDesconeguda(l) },
  { clau: 'pausa', nom: 'Pausa obligatòria sense fer', curt: 'Sense pausa', fn: l => !!l.end_time && !!l.break_required && l.break_status !== 'completed' },
  { clau: 'extra', nom: 'Temps de més sense aprovar', curt: 'De més', fn: l => l.status === 'pending' && Number(l.extra_hours_unauthorized || 0) > 0 },
]

// Per què no hi ha ubicació, segons la traça del fitxatge (ubicacio_causa). Els antics poden no tenir-la.
export const CAUSES = { denegat: 'permís denegat', senyal: 'sense senyal o GPS apagat', '': 'causa no registrada' }

export const percentatge = (part, total) => (total ? Math.round((part / total) * 100) : null)

// Compten els fitxatges no rebutjats; la jornada d'avui encara oberta no, perquè no s'ha acabat.
export function resumCompliment(logs, avui) {
  const persones = new Map()
  for (const l of logs) {
    if (l.status === 'rejected' || (!l.end_time && dia(l) >= avui)) continue
    let p = persones.get(l.user_id)
    if (!p) {
      p = { id: l.user_id, nom: l.user?.name || `#${l.user_id}`, total: 0, malament: 0, tipus: {}, causes: {}, casos: [] }
      persones.set(l.user_id, p)
    }
    p.total++
    const falla = TIPUS.filter(t => t.fn(l, avui)).map(t => t.clau)
    if (!falla.length) continue
    p.malament++
    for (const c of falla) p.tipus[c] = (p.tipus[c] || 0) + 1
    const causa = l.ubicacio_causa || ''
    if (falla.includes('ubicacio')) p.causes[causa] = (p.causes[causa] || 0) + 1
    p.casos.push({ id: l.id, dia: dia(l), falla, causa })
  }
  return [...persones.values()]
}
