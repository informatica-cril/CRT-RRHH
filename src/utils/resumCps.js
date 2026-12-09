// Resum d'una llista de codis postals per ensenyar-la compacta: amb tots els CP de Barcelona eren
// 42 xips desordenats que ocupaven mitja pantalla.

// Els 42 codis de la ciutat. El 08071 (codi especial) no cal per considerar que té tota Barcelona.
const TOTS_BCN = Array.from({ length: 42 }, (_, i) => `080${String(i + 1).padStart(2, '0')}`)

/** Text per a l'exportació. El «CP» davant evita que l'Excel converteixi «08004» en el número 8004. */
export function textCps(codis) {
  const r = resumCps(codis)
  if (r.totaBcn) return r.fora.length ? `Tota Barcelona + CP ${r.fora.join(', ')}` : 'Tota Barcelona'
  return r.tots.length ? `CP ${r.tots.join(', ')}` : ''
}

/**
 * @returns {{ totaBcn: boolean, fora: string[], visibles: string[], resta: number, tots: string[], total: number }}
 *  totaBcn: té tots els CP de Barcelona (s'ensenya «Tota Barcelona» en lloc de la llista)
 *  visibles/resta: els primers `max` ordenats i quants en queden
 */
export function resumCps(codis, max = 4) {
  const tots = [...new Set(codis || [])].sort()
  const totaBcn = TOTS_BCN.every(cp => tots.includes(cp))
  // Codis de fora de la ciutat que s'han de continuar veient al costat de «Tota Barcelona».
  const fora = totaBcn ? tots.filter(cp => !TOTS_BCN.includes(cp) && cp !== '08071') : []
  return { totaBcn, fora, visibles: tots.slice(0, max), resta: Math.max(0, tots.length - max), tots, total: tots.length }
}
