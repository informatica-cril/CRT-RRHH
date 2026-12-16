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
