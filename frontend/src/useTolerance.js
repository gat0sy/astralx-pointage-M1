import { useEffect, useState } from 'react'
import { gql } from './api.js'

const PAR_DEFAUT = 30

// Clock-in tolerance from the Paramétrage, as text ("30 minutes").
// Falls back to 30 while it loads or if it can't be loaded: this is only an explanatory
// sentence, the server applies the real value.
export function useTolerance() {
  const [minutes, setMinutes] = useState(PAR_DEFAUT)

  useEffect(() => {
    let ignore = false
    gql('{ parametre(cle: "tolerance_minutes") { valeur } }')
      .then((data) => {
        if (!ignore && data.parametre) setMinutes(Number(data.parametre.valeur))
      })
      .catch(() => {})
    return () => {
      ignore = true
    }
  }, [])

  return `${minutes} minute${minutes > 1 ? 's' : ''}`
}
