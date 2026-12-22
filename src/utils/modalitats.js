// Àmbits de treball per separar les llistes. Qui fa les dues coses surt a totes dues.
export const AMBITS = [['', 'Ambulatòria i Domiciliària'], ['amb', 'Ambulatòria'], ['domi', 'Domiciliària']]
const TIPUS = {
  amb: ['AMBULATORIA', 'DOMICILIARIA_AMBULATORIA'],
  domi: ['DOMICILIARIA', 'DOMICILIARIA_VALLES', 'DOMICILIARIA_AMBULATORIA'],
}
export const esDeLAmbit = (workType, ambit) => !ambit || TIPUS[ambit].includes(workType)
