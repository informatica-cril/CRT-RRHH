import { api } from '../services/apiClient'

// Horaris anteriors (GET /v1/horari-historic). Sense resposta (servidor antic o sense connexió) torna buit
// i tot es calcula amb la plantilla actual, com abans.
export async function carregaHoraris(userId) {
  try {
    const r = await api.get('/v1/horari-historic' + (userId ? `?user_id=${userId}` : ''))
    return Array.isArray(r) ? r : []
  } catch { return [] }
}

// L'horari que valia el dia «AAAA-MM-DD»: la primera versió de la persona que acaba aquell dia o més tard;
// si no n'hi ha cap, l'actual. `versions` ve ordenat per data.
export function horariDelDia(actual, versions, userId, dia) {
  const antic = (versions || []).find(v => Number(v.user_id) === Number(userId) && v.fins >= dia)
  return antic ? { ...(actual || {}), name: antic.nom, days: antic.days, rotacio: antic.rotacio } : actual
}
