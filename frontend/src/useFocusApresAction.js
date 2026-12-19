import { useEffect, useRef } from 'react'

// After an action, the button that had the focus may be gone (row deleted, "Pointer" replaced by
// a chip). When `donnees` changes, this puts the focus back on the same row, or on the one that
// took its place, without scrolling. Rows are <tr data-ligne={id}>.
// Returns a function to call with the row's id once the action has succeeded.
export function useFocusApresAction(donnees) {
  const cible = useRef(null)

  useEffect(() => {
    const c = cible.current
    if (!c) return
    cible.current = null
    if (document.activeElement !== document.body) return
    const lignes = [...document.querySelectorAll('tr[data-ligne]')]
    const ligne = lignes.find((l) => l.dataset.ligne === c.id) ?? lignes[Math.min(c.index, lignes.length - 1)]
    // Last cell = the actions, so that the focus never lands on a "Pointer" button.
    ligne?.querySelector('td:last-child button')?.focus({ preventScroll: true })
  }, [donnees])

  return (id) => {
    const index = [...document.querySelectorAll('tr[data-ligne]')].findIndex((l) => l.dataset.ligne === id)
    cible.current = { id, index: Math.max(index, 0) }
  }
}
