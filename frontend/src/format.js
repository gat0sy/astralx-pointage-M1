// Display helpers shared by the pages.

export const JOURS = [
  { nom: 'Lundi', court: 'L' },
  { nom: 'Mardi', court: 'Ma' },
  { nom: 'Mercredi', court: 'Me' },
  { nom: 'Jeudi', court: 'J' },
  { nom: 'Vendredi', court: 'V' },
  { nom: 'Samedi', court: 'S' },
  { nom: 'Dimanche', court: 'D' },
]

export const nomComplet = (p) => `${p.prenom} ${p.nom}`

export const nombre = (n) => n.toLocaleString('fr-FR', { maximumFractionDigits: 2 })

// "2026-12-18" → Date at midnight UTC (always format it back with timeZone: 'UTC').
const utc = (iso) => new Date(`${iso}T00:00:00Z`)

// Today in Dakar, whatever the browser's time zone, so that it matches the server's day.
export const aujourdhui = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Dakar' })

// ISO weekday: 1 (Monday) to 7 (Sunday), as in jour_semaine.
export const jourIso = (iso) => utc(iso).getUTCDay() || 7

// "2026-12" → "décembre 2026"
export const moisEnLettres = (mois) =>
  utc(`${mois}-01`).toLocaleDateString('fr-FR', { month: 'long', year: 'numeric', timeZone: 'UTC' })

// "2026-12-18" → "18/12/2026"
export const dateChiffres = (iso) => iso.split('-').reverse().join('/')

// "2026-12-18" → "18 déc. 2026"
export const dateCourte = (iso) =>
  utc(iso).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })

// "2026-12-18" → "Ven. 18 déc. 2026"
export const dateAvecJour = (iso) => {
  const jour = utc(iso).toLocaleDateString('fr-FR', { weekday: 'short', timeZone: 'UTC' })
  return `${jour[0].toUpperCase()}${jour.slice(1)} ${dateCourte(iso)}`
}
