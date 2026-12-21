// Estat del permís de ubicació d'aquesta web: 'granted' | 'denied' | 'prompt' | '' (el navegador no ho informa).
// Només es consulta l'estat: no es demana la ubicació ni se'n guarda cap coordenada.
export async function permisUbicacio() {
  try {
    if (typeof navigator === 'undefined' || !navigator.permissions || !navigator.permissions.query) return ''
    const r = await navigator.permissions.query({ name: 'geolocation' })
    return ['granted', 'denied', 'prompt'].includes(r.state) ? r.state : ''
  } catch (e) {
    return ''
  }
}

// Si la pantalla és tàctil ('1') o no ('0'). Permet distingir una tauleta en «mode ordinador» d'un ordinador de debò.
export function pantallaTactil() {
  try {
    return typeof navigator !== 'undefined' && navigator.maxTouchPoints > 0 ? '1' : '0'
  } catch (e) {
    return ''
  }
}
