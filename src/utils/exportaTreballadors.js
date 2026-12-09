// CSV de treballadors per obrir amb Excel (separador «;» i BOM, perquè respecti els accents).

// Noms compostos habituals: amb tres paraules, «Maria José Pérez» té un sol cognom.
const COMPOSTOS = new Set(['maria jose', 'maria angeles', 'maria carmen', 'maria teresa', 'maria dolores',
  'maria dolors', 'maria isabel', 'maria del', 'ana maria', 'anna maria', 'jose maria', 'josep maria',
  'jose antonio', 'jose luis', 'juan carlos', 'juan antonio', 'juan jose', 'francisco javier', 'miguel angel',
  'joan carles'])
const PARTICULES = new Set(['de', 'del', 'la', 'las', 'los', 'da', 'dos'])
const norm = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

/**
 * La fitxa desa el nom sencer: es parteix suposant l'ordre «Nom Cognom1 Cognom2».
 * @returns {{ nom: string, cognoms: string }}
 */
export function separaNom(complet) {
  const p = String(complet ?? '').trim().split(/\s+/).filter(Boolean)
  if (p.length < 2) return { nom: p[0] || '', cognoms: '' }
  let tall = p.length === 2 ? 1 : p.length - 2
  if (p.length === 3 && COMPOSTOS.has(norm(`${p[0]} ${p[1]}`))) tall = 2
  // «de la Fuente»: les partícules van amb el cognom que les segueix.
  while (tall > 1 && PARTICULES.has(norm(p[tall - 1]))) tall--
  return { nom: p.slice(0, tall).join(' '), cognoms: p.slice(tall).join(' ') }
}

function cel·la(valor) {
  let s = String(valor ?? '')
  if (/^[=+\-@\t\r]/.test(s)) s = `'${s}` // que Excel no ho llegeixi com una fórmula
  return `"${s.replace(/"/g, '""')}"`
}

/** @param {{ name, perfil, ambit, zona, email, horari }[]} files */
export function csvTreballadors(files) {
  const capçalera = ['Nom', 'Cognoms', 'Perfil', 'Àmbit', 'Zona', 'Correu', 'Horari']
  const linies = files.map(f => {
    const { nom, cognoms } = separaNom(f.name)
    return [nom, cognoms, f.perfil, f.ambit, f.zona, f.email, f.horari]
  })
  return '﻿' + [capçalera, ...linies].map(l => l.map(cel·la).join(';')).join('\r\n')
}
