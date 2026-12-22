// Novetats publicades des de l'app (pantalla «Novetats»), amb el mateix format que data/novetats.js.
import api from './apiClient'

export const punts = (text) => String(text || '').split('\n').map(t => t.trim()).filter(Boolean)
// El dia es llegeix del text de la data, sense convertir-la.
export const diaDe = (iso) => String(iso || '').slice(0, 10).split('-').reverse().join('/')

export async function novetatsServidor() {
  try {
    const llista = await api.get('/v1/novetats')
    return (llista || []).map(n => ({
      id: `app-${n.id}`,
      num: n.id,
      creada: n.created_at,
      data: diaDe(n.created_at),
      punts: punts(n.text).map(text => ({ text })),
    }))
  } catch (e) {
    return [] // sense connexió o API antiga: es mostren només les del codi
  }
}
