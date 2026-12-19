import { useState } from 'react'
import { Link } from 'react-router-dom'
import { gql } from '../api.js'
import { dateChiffres, nomComplet } from '../format.js'
import Alert from './Alert.jsx'
import DayPicker from './DayPicker.jsx'
import { CalendarIcon, LockIcon } from './Icons.jsx'
import Modal from './Modal.jsx'

// Select, or a message when there is nothing to choose from yet.
function Choix({ label, empty, options, value, onChange, disabled }) {
  if (options.length === 0) {
    return (
      <div className="lb">
        {label}
        <p className="field-missing">
          Créez d'abord {empty} dans <Link to="/gestion">Gestion</Link>
        </p>
      </div>
    )
  }
  return (
    <label className="lb">
      {label}
      <select className="f" required disabled={disabled} value={value} onChange={onChange}>
        <option value="">Choisir…</option>
        {options.map((o) => (
          <option key={o.id} value={o.id}>
            {o.texte}
          </option>
        ))}
      </select>
    </label>
  )
}

// Add popup (affectation = null) or edit popup. onSaved is called after a successful save.
export default function AffectationModal({ affectation, jourParDefaut, professeurs, cours, classes, onClose, onSaved }) {
  const a = affectation
  // Once clocked in, an affectation is locked except its end date (same rule as the API).
  const dernierPointage = a?.dernier_pointage_accepte?.date_cours
  const locked = Boolean(dernierPointage)
  const [values, setValues] = useState({
    professeur_id: a?.professeur.id ?? '',
    cours_id: a?.cours.id ?? '',
    classe_id: a?.classe.id ?? '',
    jour_semaine: a?.jour_semaine ?? jourParDefaut,
    // The API returns HH:MM:SS but only accepts HH:MM.
    heure_debut: a?.heure_debut.slice(0, 5) ?? '',
    heure_fin: a?.heure_fin.slice(0, 5) ?? '',
    date_debut: a?.date_debut ?? '',
    date_fin: a?.date_fin ?? '',
  })
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)

  const set = (name) => (e) => setValues((v) => ({ ...v, [name]: e.target.value }))
  const incomplet = !professeurs.length || !cours.length || !classes.length
  const timeClass = error.includes('créneau') ? 'f f-error' : 'f'

  const save = async () => {
    setSaving(true)
    try {
      if (a) {
        await gql(
          'mutation ($id: ID!, $input: UpdateAffectationInput!) { updateAffectation(id: $id, input: $input) { id } }',
          { id: a.id, input: locked ? { date_fin: values.date_fin } : values },
        )
      } else {
        await gql('mutation ($input: CreateAffectationInput!) { createAffectation(input: $input) { id } }', {
          input: values,
        })
      }
      onSaved()
    } catch (e) {
      setError(e.message)
      setSaving(false)
    }
  }

  return (
    <Modal
      wide
      title={a ? "Modifier l'affectation" : 'Nouvelle affectation'}
      icon={<CalendarIcon />}
      onClose={onClose}
      onSubmit={save}
      actions={
        <>
          <button type="button" className="btn btn-secondary" onClick={onClose}>
            Annuler
          </button>
          <button type="submit" className="btn btn-primary" disabled={incomplet || saving}>
            Enregistrer
          </button>
        </>
      }
    >
      {locked && (
        <p className="locked-note">
          <LockIcon />
          <span>
            Cette affectation a déjà des pointages acceptés : seule la date de fin peut être modifiée, au plus tôt le{' '}
            {dateChiffres(dernierPointage)}. Pour changer le reste, terminez-la et créez-en une nouvelle à partir du
            lendemain.
          </span>
        </p>
      )}
      <Alert>{error}</Alert>
      <div className="fields">
        <Choix
          label="Professeur"
          disabled={locked}
          empty="un professeur"
          options={professeurs.map((p) => ({ id: p.id, texte: nomComplet(p) }))}
          value={values.professeur_id}
          onChange={set('professeur_id')}
        />
        <div className="fields-row">
          <Choix
            label="Cours"
            disabled={locked}
            empty="un cours"
            options={cours.map((c) => ({ id: c.id, texte: `${c.intitule} (${c.code})` }))}
            value={values.cours_id}
            onChange={set('cours_id')}
          />
          <Choix
            label="Classe"
            disabled={locked}
            empty="une classe"
            options={classes.map((c) => ({ id: c.id, texte: `${c.libelle} (${c.code})` }))}
            value={values.classe_id}
            onChange={set('classe_id')}
          />
        </div>
        <div className="lb">
          Jour
          <DayPicker disabled={locked} value={values.jour_semaine} onChange={(j) => setValues((v) => ({ ...v, jour_semaine: j }))} />
        </div>
        <div className="fields-row">
          <label className="lb">
            Heure de début
            <input className={timeClass} type="time" required disabled={locked} value={values.heure_debut} onChange={set('heure_debut')} />
          </label>
          <label className="lb">
            Heure de fin
            <input className={timeClass} type="time" required disabled={locked} value={values.heure_fin} onChange={set('heure_fin')} />
          </label>
        </div>
        <div className="fields-row">
          <label className="lb">
            Du
            <input className="f" type="date" required disabled={locked} value={values.date_debut} onChange={set('date_debut')} />
          </label>
          <label className="lb">
            Au
            <input className="f" type="date" required min={dernierPointage} value={values.date_fin} onChange={set('date_fin')} />
          </label>
        </div>
      </div>
    </Modal>
  )
}
