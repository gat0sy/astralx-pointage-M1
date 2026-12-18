import { useEffect, useState } from 'react'
import { gql } from '../api.js'
import Alert from './Alert.jsx'
import { SlidersIcon } from './Icons.jsx'
import Modal from './Modal.jsx'

const KEYS = ['tolerance_minutes', 'taux_horaire_defaut']

// Paramétrage popup: loads the parameters, sends updateParametre only for changed values.
export default function ParametresModal({ onClose }) {
  const [params, setParams] = useState(null) // { cle: { id, valeur } }
  const [values, setValues] = useState({})
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    let ignore = false
    gql('{ parametres { id cle valeur } }')
      .then((data) => {
        if (ignore) return
        const byKey = Object.fromEntries(data.parametres.map((p) => [p.cle, p]))
        setParams(byKey)
        setValues(Object.fromEntries(KEYS.map((k) => [k, byKey[k]?.valeur ?? ''])))
      })
      .catch((e) => {
        if (!ignore) setError(e.message)
      })
    return () => {
      ignore = true
    }
  }, [])

  const save = async () => {
    const changed = KEYS.filter((k) => params[k] && values[k].trim() !== params[k].valeur)
    setSaving(true)
    try {
      for (const k of changed) {
        await gql('mutation ($id: ID!, $valeur: String!) { updateParametre(id: $id, valeur: $valeur) { id } }', {
          id: params[k].id,
          valeur: values[k].trim(),
        })
      }
      onClose()
    } catch (e) {
      setError(e.message)
      setSaving(false)
    }
  }

  const set = (k) => (e) => setValues((v) => ({ ...v, [k]: e.target.value }))
  const tol = values.tolerance_minutes || '…'

  return (
    <Modal
      title="Paramétrage"
      icon={<SlidersIcon />}
      onClose={onClose}
      onSubmit={save}
      actions={
        <>
          <button type="button" className="btn btn-secondary" onClick={onClose}>
            Annuler
          </button>
          <button type="submit" className="btn btn-primary" disabled={!params || saving}>
            Enregistrer
          </button>
        </>
      }
    >
      <Alert>{error}</Alert>
      {!params && !error && <p className="hint">Chargement…</p>}
      {params && (
        <div className="fields">
          <label className="lb">
            Tolérance de pointage (minutes)
            <input
              className="f"
              type="number"
              min="0"
              step="1"
              required
              value={values.tolerance_minutes}
              onChange={set('tolerance_minutes')}
            />
            <span className="hint">
              Un professeur peut pointer de {tol} min avant à {tol} min après le début de son cours.
            </span>
          </label>
          <label className="lb">
            Taux horaire par défaut (FCFA)
            <input
              className="f"
              type="number"
              min="0"
              step="1"
              required
              value={values.taux_horaire_defaut}
              onChange={set('taux_horaire_defaut')}
            />
            <span className="hint">Utilisé pour les professeurs sans taux horaire.</span>
          </label>
        </div>
      )}
    </Modal>
  )
}
