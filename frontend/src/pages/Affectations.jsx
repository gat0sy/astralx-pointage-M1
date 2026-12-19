import { useEffect, useRef, useState } from 'react'
import { gql, pasAJour } from '../api.js'
import { JOURS, aujourdhui, jourIso, nomComplet } from '../format.js'
import { useFocusApresAction } from '../useFocusApresAction.js'
import { useTolerance } from '../useTolerance.js'
import ActionsPill from '../components/ActionsPill.jsx'
import AffectationModal from '../components/AffectationModal.jsx'
import Alert from '../components/Alert.jsx'
import DayPicker from '../components/DayPicker.jsx'
import EmptyState from '../components/EmptyState.jsx'
import IconToggleGroup from '../components/IconToggleGroup.jsx'
import { CalendarIcon, CapIcon, CheckIcon, PersonIcon, PlusIcon, SearchIcon } from '../components/Icons.jsx'

const LISTE = `query ($jour: Date!) {
  affectations {
    id jour_semaine heure_debut heure_fin date_debut date_fin
    professeur { id nom prenom } cours { id code intitule } classe { id code libelle }
    dernier_pointage_accepte { date_cours }
  }
  professeurs { id nom prenom }
  cours { id code intitule }
  classes { id code libelle }
  pointages(date_cours: $jour) { affectation { id } statut motif_refus pointe_at }
}`
const VIDE = { affectations: [], professeurs: [], cours: [], classes: [], pointages: [] }

const FILTRES = [
  { key: 'prof', label: 'Filtrer par professeur', Icon: PersonIcon },
  { key: 'classe', label: 'Filtrer par classe', Icon: CapIcon },
  { key: 'jour', label: 'Filtrer par jour', Icon: CalendarIcon },
]

const parNom = (a, b) => a.nom.localeCompare(b.nom, 'fr') || a.prenom.localeCompare(b.prenom, 'fr')
const parCode = (a, b) => a.code.localeCompare(b.code, 'fr')
const parCreneau = (a, b) =>
  a.jour_semaine - b.jour_semaine ||
  a.heure_debut.localeCompare(b.heure_debut) ||
  parNom(a.professeur, b.professeur)

async function charger(jour) {
  const data = await gql(LISTE, { jour })
  return {
    affectations: [...data.affectations].sort(parCreneau),
    professeurs: [...data.professeurs].sort(parNom),
    cours: [...data.cours].sort(parCode),
    classes: [...data.classes].sort(parCode),
    pointages: data.pointages,
  }
}

// Pointage to show for an affectation: the accepted one if any (a later "Déjà pointé" refusal
// must not hide it), else the latest refusal.
function pointageDuJour(pointages, affectationId) {
  const siens = pointages.filter((p) => p.affectation.id === affectationId)
  return (
    siens.find((p) => p.statut === 'ACCEPTE') ??
    siens.sort((a, b) => b.pointe_at.localeCompare(a.pointe_at))[0]
  )
}

export default function Affectations() {
  const jour = aujourdhui()
  const tolerance = useTolerance()
  const [reload, setReload] = useState(0)
  // Last answer received. It stays on screen during the next requests and is replaced in one go.
  const [result, setResult] = useState({ loaded: false, failed: false, data: VIDE })
  const [error, setError] = useState('')
  // Only one filter active at a time: `mode` picks which value is used.
  const [mode, setMode] = useState('jour')
  const [filtreProf, setFiltreProf] = useState('')
  const [filtreClasse, setFiltreClasse] = useState('')
  const [filtreJour, setFiltreJour] = useState(() => jourIso(jour))
  // popup: null (closed) or { affectation: null | object }
  const [popup, setPopup] = useState(null)
  const [pointing, setPointing] = useState(null) // id of the affectation being clocked in

  const { failed } = result
  const loading = !result.loaded && !failed // only before the very first answer
  const onScreen = useRef(result)
  useEffect(() => {
    onScreen.current = result
  }, [result])
  const memoriserFocus = useFocusApresAction(result)
  const { affectations, professeurs, cours, classes, pointages } = result.data

  useEffect(() => {
    let ignore = false
    charger(jour)
      .then((data) => {
        if (!ignore) setResult({ loaded: true, failed: false, data })
      })
      .catch((e) => {
        if (ignore) return
        // A failed refresh keeps the rows; there is nothing to keep for a first load.
        const keep = onScreen.current.loaded
        if (!keep) setResult({ loaded: false, failed: true, data: VIDE })
        setError(keep ? pasAJour(e) : e.message)
      })
    return () => {
      ignore = true
    }
  }, [jour, reload])

  const pointer = async (a) => {
    if (pointing) return
    setPointing(a.id)
    setError('')
    try {
      const { pointer: p } = await gql(
        'mutation ($id: ID!) { pointer(affectation_id: $id) { statut motif_refus pointe_at } }',
        { id: a.id },
      )
      if (p.statut === 'REFUSE') setError(`Pointage refusé — ${p.motif_refus}`)
      // The whole list, not just the pointages: a first clock-in also locks the affectation.
      const data = await charger(jour).catch((e) => {
        throw new Error(pasAJour(e))
      })
      memoriserFocus(a.id)
      setResult({ loaded: true, failed: false, data })
    } catch (e) {
      setError(e.message)
    } finally {
      setPointing(null)
    }
  }

  const remove = async (a) => {
    const nom = `${a.cours.intitule}, ${nomComplet(a.professeur)}, ${JOURS[a.jour_semaine - 1].nom.toLowerCase()}`
    const suite = a.dernier_pointage_accepte ? ' Ses pointages acceptés restent facturés.' : ''
    if (!window.confirm(`Supprimer l'affectation « ${nom} » ?${suite}`)) return
    try {
      await gql('mutation ($id: ID!) { deleteAffectation(id: $id) { id } }', { id: a.id })
      setError('')
      memoriserFocus(a.id)
      setReload((n) => n + 1)
    } catch (e) {
      setError(e.message)
    }
  }

  const aiguille = filtreProf.trim().toLowerCase()
  const visibles = affectations.filter((a) => {
    if (mode === 'prof') return nomComplet(a.professeur).toLowerCase().includes(aiguille)
    if (mode === 'classe') return !filtreClasse || a.classe.id === filtreClasse
    return a.jour_semaine === filtreJour
  })

  const cellulePointage = (a) => {
    const coursAujourdhui = a.jour_semaine === jourIso(jour) && a.date_debut <= jour && jour <= a.date_fin
    if (!coursAujourdhui) return <span className="no-course">Pas de cours aujourd'hui</span>

    const p = pointageDuJour(pointages, a.id)
    if (p?.statut === 'ACCEPTE') {
      return (
        <span className="chip chip-ok">
          <CheckIcon />
          Accepté à {p.pointe_at.slice(11, 16)}
        </span>
      )
    }
    // After a refusal the button stays: someone who clocked in too early must be able to retry.
    return (
      <span className="pointage-cell">
        {p && (
          <span className="chip chip-refused" title={p.motif_refus}>
            Refusé
          </span>
        )}
        <button
          type="button"
          className="btn btn-primary"
          aria-busy={pointing === a.id}
          aria-label={`Pointer ${nomComplet(a.professeur)}, ${a.cours.intitule}`}
          onClick={() => pointer(a)}
        >
          Pointer
        </button>
      </span>
    )
  }

  let content
  if (loading) {
    content = <p className="table-status">Chargement…</p>
  } else if (affectations.length === 0) {
    content = failed ? null : (
      <EmptyState
        icon={<CalendarIcon size={26} />}
        title="Aucune affectation pour l'instant"
        text="Une affectation relie un professeur, un cours et une classe à un créneau de la semaine."
        actionLabel="Ajouter une affectation"
        onAction={() => setPopup({ affectation: null })}
      />
    )
  } else if (visibles.length === 0) {
    content = (
      <EmptyState
        icon={<SearchIcon size={26} />}
        title="Aucune affectation"
        text={
          mode === 'jour'
            ? `Aucun cours le ${JOURS[filtreJour - 1].nom.toLowerCase()}.`
            : 'Aucune affectation ne correspond à ce filtre.'
        }
      />
    )
  } else {
    content = (
      <table className="t t-affectations">
        <thead>
          <tr>
            <th scope="col" style={{ width: '17%' }}>Professeur</th>
            <th scope="col" style={{ width: '18%' }}>Cours</th>
            <th scope="col" style={{ width: '10%' }}>Classe</th>
            <th scope="col" style={{ width: '9%' }}>Jour</th>
            <th scope="col" style={{ width: '13%' }}>Horaire</th>
            <th scope="col" className="num" style={{ width: '21%' }}>Pointage</th>
            <th scope="col" className="num" style={{ width: '12%' }}>Actions</th>
          </tr>
        </thead>
        <tbody>
          {visibles.map((a) => (
            <tr key={a.id} data-ligne={a.id}>
              <th scope="row">{nomComplet(a.professeur)}</th>
              <td>
                <div>{a.cours.intitule}</div>
                <div className="sub">{a.cours.code}</div>
              </td>
              <td title={a.classe.libelle}>{a.classe.code}</td>
              <td>{JOURS[a.jour_semaine - 1].nom}</td>
              <td>
                {a.heure_debut.slice(0, 5)} – {a.heure_fin.slice(0, 5)}
              </td>
              <td className="num">{cellulePointage(a)}</td>
              <td className="num">
                <ActionsPill
                  name={`l'affectation ${a.cours.intitule}, ${nomComplet(a.professeur)}`}
                  onEdit={() => setPopup({ affectation: a })}
                  onDelete={() => remove(a)}
                />
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    )
  }

  return (
    <main className="page">
      <div>
        <h1 className="page-title">Affectations</h1>
        <p className="page-subtitle">
          Pointez de {tolerance} avant à {tolerance} après le début de votre cours.
        </p>
      </div>

      <div className="toolbar">
        <IconToggleGroup label="Filtrer par" items={FILTRES} value={mode} onChange={setMode} />
        {mode === 'prof' && (
          <label className="search">
            <SearchIcon />
            <input
              type="search"
              placeholder="Nom du professeur"
              aria-label="Rechercher un professeur"
              value={filtreProf}
              onChange={(e) => setFiltreProf(e.target.value)}
            />
          </label>
        )}
        {mode === 'classe' && (
          <select
            className="f toolbar-select"
            aria-label="Classe"
            value={filtreClasse}
            onChange={(e) => setFiltreClasse(e.target.value)}
          >
            <option value="">Toutes les classes</option>
            {classes.map((c) => (
              <option key={c.id} value={c.id}>
                {c.libelle} ({c.code})
              </option>
            ))}
          </select>
        )}
        {mode === 'jour' && <DayPicker value={filtreJour} onChange={setFiltreJour} />}
        <button
          type="button"
          className="btn btn-primary toolbar-end"
          disabled={loading || failed}
          onClick={() => setPopup({ affectation: null })}
        >
          <PlusIcon />
          Ajouter une affectation
        </button>
      </div>

      <Alert floating={!failed} onClose={() => setError('')}>
        {error}
      </Alert>

      {content && <div className="table-card">{content}</div>}
      <p className="note">L'heure du pointage est celle du serveur : elle n'est jamais envoyée par la page.</p>

      {popup && (
        <AffectationModal
          affectation={popup.affectation}
          jourParDefaut={filtreJour}
          professeurs={professeurs}
          cours={cours}
          classes={classes}
          onClose={() => setPopup(null)}
          onSaved={() => {
            setPopup(null)
            setError('')
            if (popup.affectation) memoriserFocus(popup.affectation.id)
            setReload((n) => n + 1)
          }}
        />
      )}
    </main>
  )
}
