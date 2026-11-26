// El dia d'avui a Madrid, «AAAA-MM-DD».
export const avuiMadrid = () => new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Madrid' })

export const canviNou = () => ({ des: avuiMadrid(), correccio: false })

// Camps que s'afegeixen a la petició en desar un canvi d'horari.
export const campsCanvi = (c) => (c.correccio ? { horari_correccio: true } : { horari_des: c.des || avuiMadrid() })
