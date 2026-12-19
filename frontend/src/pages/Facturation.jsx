import { useEffect, useRef, useState } from 'react'
import { gql } from '../api.js'
import { aujourdhui, dateAvecJour, dateCourte, moisEnLettres, nombre, nomComplet } from '../format.js'
import Alert from '../components/Alert.jsx'
import EmptyState from '../components/EmptyState.jsx'
import { PersonIcon, ReceiptIcon, TrashIcon } from '../components/Icons.jsx'

const FACTURE = 'id mois total_heures taux_horaire montant created_at lignes { id date_cours duree_heures montant }'
const MOIS_VALIDE = /^\d{4}-(0[1-9]|1[0-2])$/

// Deleted professeurs last: their past sessions can still be billed.
const parNom = (a, b) =>
  Number(a.deleted_at !== null) - Number(b.deleted_at !== null) ||
  a.nom.localeCompare(b.nom, 'fr') ||
  a.prenom.localeCompare(b.prenom, 'fr')

function Facture({ facture, professeur, busy, onDelete }) {
  const lignes = [...facture.lignes].sort((a, b) => a.date_cours.localeCompare(b.date_cours))
  return (
    <section className="card invoice">
      <div className="invoice-head">
        <div>
          <h2>
            {nomComplet(professeur)} — {moisEnLettres(facture.mois)}
          </h2>
          <p>
            Facture n° {facture.id} · générée le {dateCourte(facture.created_at.slice(0, 10))} à{' '}
            {facture.created_at.slice(11, 16)}
          </p>
        </div>
        <div className="invoice-actions">
          <span className="chip chip-frozen">Figée</span>
          <button type="button" className="btn btn-danger" disabled={busy} onClick={onDelete}>
            <TrashIcon size={16} />
            Supprimer la facture
          </button>
        </div>
      </div>

      <div className="figures">
        <div className="figure">
          <div className="figure-label">Total des heures</div>
          <div className="figure-value">{nombre(facture.total_heures)} h</div>
        </div>
        <div className="figure">
          <div className="figure-label">Taux horaire</div>
          <div className="figure-value">
            {nombre(facture.taux_horaire)} <span>FCFA</span>
          </div>
        </div>
        <div className="figure figure-due">
          <div className="figure-label">Montant à payer</div>
          <div className="figure-value">
            {nombre(facture.montant)} <span>FCFA</span>
          </div>
        </div>
      </div>

      <div className="invoice-lines">
        <table className="t t-facture">
          <thead>
            <tr>
              <th scope="col">Date du cours</th>
              <th scope="col" className="num">Durée</th>
              <th scope="col" className="num">Montant</th>
            </tr>
          </thead>
          <tbody>
            {lignes.length === 0 && (
              <tr>
                <td colSpan={3} className="muted">Aucun pointage accepté ce mois-ci.</td>
              </tr>
            )}
            {lignes.map((l) => (
              <tr key={l.id}>
                <td>{dateAvecJour(l.date_cours)}</td>
                <td className="num">{nombre(l.duree_heures)} h</td>
                <td className="num">{nombre(l.montant)} FCFA</td>
              </tr>
            ))}
          </tbody>
          <tfoot>
            <tr>
              <th scope="row">Total</th>
              <td className="num">{nombre(facture.total_heures)} h</td>
              <td className="num total">{nombre(facture.montant)} FCFA</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </section>
  )
}

export default function Facturation() {
  const [professeurs, setProfesseurs] = useState(null) // null: not loaded yet
  const [professeurId, setProfesseurId] = useState('')
  const [mois, setMois] = useState(() => aujourdhui().slice(0, 7))
  // Last answer received, for `key` (professeur + month); facture is null when there is none.
  // It stays on screen while another month or professeur loads, then is replaced in one go.
  const [result, setResult] = useState({ key: null, mois: null, professeurId: null, facture: null, failed: false })
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    let ignore = false
    gql('{ professeurs(trashed: WITH) { id nom prenom deleted_at } }')
      .then((data) => {
        if (ignore) return
        const tries = [...data.professeurs].sort(parNom)
        setProfesseurs(tries)
        setProfesseurId(tries[0]?.id ?? '')
      })
      .catch((e) => {
        if (!ignore) setError(e.message)
      })
    return () => {
      ignore = true
    }
  }, [])

  // null while the form is incomplete (month cleared, no professeur).
  const key = professeurId && MOIS_VALIDE.test(mois) ? `${professeurId}|${mois}` : null

  const changing = key !== null && result.key !== null && result.key !== key
  const genererRef = useRef(null)

  useEffect(() => {
    if (!key) return
    let ignore = false
    gql(`query ($id: ID!, $mois: String!) { factures(professeur_id: $id, mois: $mois) { ${FACTURE} } }`, {
      id: professeurId,
      mois,
    })
      .then((data) => {
        if (!ignore) setResult({ key, mois, professeurId, facture: data.factures[0] ?? null, failed: false })
      })
      .catch((e) => {
        if (ignore) return
        setResult({ key, mois, professeurId, facture: null, failed: true })
        setError(e.message)
      })
    return () => {
      ignore = true
    }
  }, [key, professeurId, mois])

  const change = (setter) => (e) => {
    setError('')
    setter(e.target.value)
  }

  const generer = async (e) => {
    e.preventDefault()
    if (busy || changing) return
    setBusy(true)
    setError('')
    try {
      const data = await gql(
        `mutation ($id: ID!, $mois: String!) { genererFacture(professeur_id: $id, mois: $mois) { ${FACTURE} } }`,
        { id: professeurId, mois },
      )
      setResult({ key, mois, professeurId, facture: data.genererFacture, failed: false })
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  const professeur = professeurs?.find((p) => p.id === result.professeurId)

  const supprimer = async () => {
    const question = `Supprimer la facture de ${nomComplet(professeur)} pour ${moisEnLettres(result.mois)} ?`
    if (!window.confirm(question)) return
    setBusy(true)
    setError('')
    try {
      await gql('mutation ($id: ID!) { deleteFacture(id: $id) { id } }', { id: result.facture.id })
      setResult((r) => ({ ...r, facture: null }))
      genererRef.current.focus({ preventScroll: true }) // the delete button is gone
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  let content
  if (professeurs === null) {
    content = error ? null : <p className="table-status">Chargement…</p>
  } else if (professeurs.length === 0) {
    content = (
      <div className="dashed-card">
        <EmptyState
          icon={<PersonIcon size={26} />}
          title="Aucun professeur pour l'instant"
          text="Créez d'abord un professeur dans Gestion."
        />
      </div>
    )
  } else if (key && result.key === null) {
    content = <p className="table-status">Chargement…</p>
  } else if (key && result.facture) {
    content = <Facture facture={result.facture} professeur={professeur} busy={busy} onDelete={supprimer} />
  } else if (key && result.failed) {
    content = null
  } else {
    content = (
      <div className="dashed-card">
        <EmptyState
          icon={<ReceiptIcon size={26} />}
          iconClass="accent-teal"
          title={key ? `Pas encore de facture pour ${moisEnLettres(result.mois)}` : 'Pas encore de facture'}
          text="Choisissez un professeur et un mois, puis cliquez sur « Générer la facture ». Seuls les pointages acceptés du mois sont comptés."
          note="Un mois sans pointage donne une facture à 0 FCFA."
        />
      </div>
    )
  }

  return (
    <main className="page">
      <div>
        <h1 className="page-title">Facturation mensuelle</h1>
        <p className="page-subtitle">
          Seuls les pointages acceptés du mois sont facturés. Une facture générée est figée.
        </p>
      </div>

      <form className="invoice-form" onSubmit={generer}>
        <label className="lb field-prof" inert={busy}>
          Professeur
          <select
            className="f"
            required
            disabled={!professeurs?.length}
            value={professeurId}
            onChange={change(setProfesseurId)}
          >
            {professeurs?.map((p) => (
              <option key={p.id} value={p.id}>
                {nomComplet(p)}
                {p.deleted_at && ' (supprimé)'}
              </option>
            ))}
          </select>
        </label>
        <label className="lb field-mois" inert={busy}>
          Mois
          <input
            className="f"
            type="month"
            required
            pattern="\d{4}-(0[1-9]|1[0-2])"
            placeholder="AAAA-MM"
            value={mois}
            onChange={change(setMois)}
          />
        </label>
        <button ref={genererRef} type="submit" className="btn btn-primary" disabled={!key} aria-busy={busy}>
          Générer la facture
        </button>
      </form>

      <Alert floating={professeurs !== null && !result.failed} onClose={() => setError('')}>
        {error}
      </Alert>

      <div inert={changing}>{content}</div>
    </main>
  )
}
