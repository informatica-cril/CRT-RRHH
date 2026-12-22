// RRHH publica les seves des de l'app (pantalla «Publicar novetats»). Aquí només hi van les que
// acompanyen un canvi de codi d'Informàtica. En publicar un canvi:
//   1. Afegeix una entrada A DALT de la llista amb un `id` nou (data + lletra si n'hi ha més d'una).
//   2. `per`: 'tothom', 'gestio' (Administració, RRHH, coordinació) o 'treballador'.
// Cada persona veu l'avís un sol cop; l'historial queda a la pantalla «Ajuda».
export const NOVETATS = [
  {
    id: '2026-12-22',
    data: '22/12/2026',
    punts: [
      { per: 'tothom', text: "Guia d'ajuda nova: explica per a què serveix cada apartat.", ruta: '/ajuda' },
      { per: 'tothom', text: 'Al mòbil i a la tauleta, el menú «Més» ja té totes les pantalles.' },
      { per: 'gestio', text: 'Al mòbil, cada fitxatge i cada incidència es veu com una fitxa, sense lliscar de costat.' },
    ],
  },
]

/** Novetats que corresponen a aquest usuari, de la més nova a la més antiga. */
export function novetatsPer(auth) {
  const meu = auth.isWorker ? 'treballador' : 'gestio'
  return NOVETATS
    .map(n => ({ ...n, punts: n.punts.filter(p => p.per === 'tothom' || p.per === meu) }))
    .filter(n => n.punts.length)
}
