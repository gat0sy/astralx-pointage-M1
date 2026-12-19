import { useEffect, useRef, useState } from 'react'
import { gql, pasAJour } from '../api.js'
import { nombre, nomComplet } from '../format.js'
import { useFocusApresAction } from '../useFocusApresAction.js'
import ActionsPill from '../components/ActionsPill.jsx'
import Alert from '../components/Alert.jsx'
import EmptyState from '../components/EmptyState.jsx'
import IconToggleGroup from '../components/IconToggleGroup.jsx'
import Modal from '../components/Modal.jsx'
import ParametresModal from '../components/ParametresModal.jsx'
import {
  BookIcon,
  CapIcon,
  EyeIcon,
  PersonIcon,
  PlusIcon,
  SearchIcon,
  SlidersIcon,
  TrashIcon,
} from '../components/Icons.jsx'

// Optional text → null when blank; number → null when blank (taux_horaire: default rate).
const text = (v) => (v.trim() === '' ? null : v.trim())
const number = (v) => (String(v).trim() === '' ? null : Number(v))

// One config per entity: the page component below is generic.
const ENTITIES = {
  prof: {
    label: 'Professeurs',
    Icon: PersonIcon,
    query: 'professeurs',
    fields: 'id nom prenom email telephone specialite taux_horaire deleted_at',
    create: 'createProfesseur',
    update: 'updateProfesseur',
    remove: 'deleteProfesseur',
    restore: 'restoreProfesseur',
    // Deleting a professeur also deletes the active affectations. The number is read just before
    // asking: the list on screen may be out of date.
    avantSuppression: async (r) => {
      const { professeur } = await gql('query ($id: ID!) { professeur(id: $id) { nb_affectations } }', { id: r.id })
      const n = professeur?.nb_affectations ?? 0
      if (n === 0) return ''
      return n === 1 ? 'Son affectation sera aussi supprimée. ' : `Ses ${n} affectations seront aussi supprimées. `
    },
    champsRestauration: 'id affectations_non_restaurees',
    apresRestauration: (r, { affectations_non_restaurees: perdues }) =>
      perdues.length > 0 && (
        <>
          {nomComplet(r)} est restauré, mais{' '}
          {perdues.length === 1 ? "1 affectation n'a pas pu l'être" : `${perdues.length} affectations n'ont pas pu l'être`} :
          <ul>
            {perdues.map((p) => (
              <li key={p}>{p}</li>
            ))}
          </ul>
        </>
      ),
    inputType: 'ProfesseurInput',
    addLabel: 'Ajouter un professeur',
    newTitle: 'Nouveau professeur',
    editTitle: 'Modifier le professeur',
    emptyTitle: "Aucun professeur pour l'instant",
    emptyText:
      'Ajoutez votre premier professeur : il pourra ensuite recevoir des affectations et pointer ses cours.',
    name: (r) => `${r.prenom} ${r.nom}`,
    sort: (a, b) => a.nom.localeCompare(b.nom, 'fr') || a.prenom.localeCompare(b.prenom, 'fr'),
    columns: [
      { title: 'Nom', width: '26%', cell: (r) => `${r.prenom} ${r.nom}`, head: true },
      { title: 'Email', width: '30%', cell: (r) => r.email },
      { title: 'Spécialité', width: '20%', cell: (r) => r.specialite ?? '' },
      {
        title: 'Taux (FCFA/h)',
        width: '12%',
        num: true,
        cell: (r) => (r.taux_horaire == null ? <span className="muted">Par défaut</span> : nombre(r.taux_horaire)),
      },
    ],
    // `row` groups fields side by side; `parse` turns the input string into the API value.
    form: [
      {
        row: [
          { name: 'prenom', label: 'Prénom', required: true, maxLength: 100, parse: text },
          { name: 'nom', label: 'Nom', required: true, maxLength: 100, parse: text },
        ],
      },
      { name: 'email', label: 'Email', type: 'email', required: true, parse: text },
      { name: 'telephone', label: 'Téléphone', placeholder: 'Facultatif', parse: text },
      { name: 'specialite', label: 'Spécialité', parse: text },
      {
        name: 'taux_horaire',
        label: 'Taux horaire (FCFA)',
        type: 'number',
        min: 0,
        step: 'any',
        hint: 'Vide : taux par défaut du paramétrage',
        parse: number,
      },
    ],
  },
  cours: {
    label: 'Cours',
    Icon: BookIcon,
    query: 'cours',
    fields: 'id code intitule deleted_at',
    create: 'createCours',
    update: 'updateCours',
    remove: 'deleteCours',
    restore: 'restoreCours',
    inputType: 'CoursInput',
    addLabel: 'Ajouter un cours',
    newTitle: 'Nouveau cours',
    editTitle: 'Modifier le cours',
    emptyTitle: "Aucun cours pour l'instant",
    emptyText: 'Ajoutez votre premier cours : il pourra ensuite être affecté à un professeur et à une classe.',
    name: (r) => r.code,
    sort: (a, b) => a.code.localeCompare(b.code, 'fr'),
    columns: [
      { title: 'Code', width: '22%', cell: (r) => r.code, head: true },
      { title: 'Intitulé', width: '62%', cell: (r) => r.intitule },
    ],
    form: [
      { name: 'code', label: 'Code', required: true, maxLength: 20, parse: text },
      { name: 'intitule', label: 'Intitulé', required: true, maxLength: 150, parse: text },
    ],
  },
  classe: {
    label: 'Classes',
    Icon: CapIcon,
    query: 'classes',
    fields: 'id code libelle niveau deleted_at',
    create: 'createClasse',
    update: 'updateClasse',
    remove: 'deleteClasse',
    restore: 'restoreClasse',
    inputType: 'ClasseInput',
    addLabel: 'Ajouter une classe',
    newTitle: 'Nouvelle classe',
    editTitle: 'Modifier la classe',
    emptyTitle: "Aucune classe pour l'instant",
    emptyText: 'Ajoutez votre première classe : elle pourra ensuite recevoir des affectations.',
    name: (r) => r.code,
    sort: (a, b) => a.code.localeCompare(b.code, 'fr'),
    columns: [
      { title: 'Code', width: '22%', cell: (r) => r.code, head: true },
      { title: 'Libellé', width: '44%', cell: (r) => r.libelle },
      { title: 'Niveau', width: '18%', cell: (r) => r.niveau ?? '' },
    ],
    form: [
      { name: 'code', label: 'Code', required: true, maxLength: 20, parse: text },
      { name: 'libelle', label: 'Libellé', required: true, maxLength: 150, parse: text },
      { name: 'niveau', label: 'Niveau', placeholder: 'Facultatif', maxLength: 20, parse: text },
    ],
  },
}

const MODES = Object.entries(ENTITIES).map(([key, e]) => ({ key, label: e.label, Icon: e.Icon }))

const flatFields = (cfg) => cfg.form.flatMap((f) => f.row ?? [f])

export default function Gestion() {
  const [entity, setEntity] = useState('prof')
  const [showDeleted, setShowDeleted] = useState(false)
  const [search, setSearch] = useState('')
  const [reload, setReload] = useState(0)
  // Last list received. It stays on screen during the next requests and is replaced in one go.
  const [result, setResult] = useState({ entity: null, rows: [], failed: false })
  const [error, setError] = useState('')
  // form: null (closed) or { id: null | string, values: { field: string } }
  const [form, setForm] = useState(null)
  const [formError, setFormError] = useState('')
  const [saving, setSaving] = useState(false)
  const [settingsOpen, setSettingsOpen] = useState(false)

  const cfg = ENTITIES[entity]

  const { rows, failed } = result
  const loading = result.entity === null // only before the very first answer
  // The table follows the rows on screen: right after switching, they are still the previous
  // entity's. It is inert until the new ones arrive, so that no action can hit the wrong entity.
  const shown = ENTITIES[result.entity] ?? cfg
  const switching = !loading && shown !== cfg
  const onScreen = useRef(result)
  useEffect(() => {
    onScreen.current = result
  }, [result])
  const memoriserFocus = useFocusApresAction(result)

  useEffect(() => {
    let ignore = false
    const args = showDeleted ? '(trashed: WITH)' : ''
    gql(`{ ${cfg.query}${args} { ${cfg.fields} } }`)
      .then((data) => {
        if (ignore) return
        setResult({ entity, rows: [...data[cfg.query]].sort(cfg.sort), failed: false })
      })
      .catch((e) => {
        if (ignore) return
        // A failed refresh keeps the rows; there is nothing to keep for a first load.
        const keep = onScreen.current.entity === entity && !onScreen.current.failed
        if (!keep) setResult({ entity, rows: [], failed: true })
        setError(keep ? pasAJour(e) : e.message)
      })
    return () => {
      ignore = true
    }
  }, [cfg, entity, showDeleted, reload])

  const pickEntity = (key) => {
    setEntity(key)
    setSearch('')
    setError('')
  }

  const openAdd = () => {
    const values = Object.fromEntries(flatFields(cfg).map((f) => [f.name, '']))
    setFormError('')
    setForm({ id: null, values })
  }

  const openEdit = (row) => {
    const values = Object.fromEntries(flatFields(cfg).map((f) => [f.name, row[f.name] == null ? '' : String(row[f.name])]))
    setFormError('')
    setForm({ id: row.id, values })
  }

  const setValue = (name, value) => setForm((f) => ({ ...f, values: { ...f.values, [name]: value } }))

  const save = async () => {
    const input = Object.fromEntries(flatFields(cfg).map((f) => [f.name, f.parse(form.values[f.name])]))
    setSaving(true)
    try {
      if (form.id == null) {
        await gql(
          `mutation ($input: Create${cfg.inputType}!) { ${cfg.create}(input: $input) { id } }`,
          { input },
        )
      } else {
        await gql(
          `mutation ($id: ID!, $input: Update${cfg.inputType}!) { ${cfg.update}(id: $id, input: $input) { id } }`,
          { id: form.id, input },
        )
      }
      setForm(null)
      setError('')
      if (form.id != null) memoriserFocus(form.id)
      setReload((n) => n + 1)
    } catch (e) {
      setFormError(e.message)
    } finally {
      setSaving(false)
    }
  }

  const remove = async (row) => {
    try {
      const suite = (await cfg.avantSuppression?.(row)) ?? ''
      if (!window.confirm(`Supprimer ${cfg.name(row)} ? ${suite}L'élément restera restaurable.`)) return
      await gql(`mutation ($id: ID!) { ${cfg.remove}(id: $id) { id } }`, { id: row.id })
      setError('')
      memoriserFocus(row.id)
      setReload((n) => n + 1)
    } catch (e) {
      setError(e.message)
    }
  }

  const restore = async (row) => {
    try {
      const data = await gql(`mutation ($id: ID!) { ${cfg.restore}(id: $id) { ${cfg.champsRestauration ?? 'id'} } }`, {
        id: row.id,
      })
      setError(cfg.apresRestauration?.(row, data[cfg.restore]) || '')
      memoriserFocus(row.id)
      setReload((n) => n + 1)
    } catch (e) {
      setError(e.message)
    }
  }

  const needle = search.trim().toLowerCase()
  const visible = needle
    ? rows.filter((r) => flatFields(shown).some((f) => String(r[f.name] ?? '').toLowerCase().includes(needle)))
    : rows

  let content
  if (loading) {
    content = <p className="table-status">Chargement…</p>
  } else if (rows.length === 0) {
    content = failed ? null : (
      <EmptyState
        icon={<shown.Icon size={26} />}
        title={shown.emptyTitle}
        text={shown.emptyText}
        actionLabel={shown.addLabel}
        onAction={openAdd}
      />
    )
  } else if (visible.length === 0) {
    content = (
      <EmptyState
        icon={<SearchIcon size={26} />}
        title="Aucun résultat"
        text={`Rien ne correspond à « ${search.trim()} ».`}
      />
    )
  } else {
    content = (
      <table key={result.entity} className="t">
        <thead>
          <tr>
            {shown.columns.map((c) => (
              <th key={c.title} scope="col" style={{ width: c.width }} className={c.num ? 'num' : undefined}>
                {c.title}
              </th>
            ))}
            <th scope="col" className="num" style={{ width: result.entity === 'prof' ? '12%' : '16%' }}>
              Actions
            </th>
          </tr>
        </thead>
        <tbody>
          {visible.map((r) => {
            const deleted = r.deleted_at != null
            return (
              <tr key={r.id} data-ligne={r.id} className={deleted ? 'row-deleted' : undefined}>
                {shown.columns.map((c) =>
                  c.head ? (
                    <th key={c.title} scope="row">
                      <div>{c.cell(r)}</div>
                      {deleted && <div className="chip-deleted">Supprimé</div>}
                    </th>
                  ) : (
                    <td key={c.title} className={c.num ? 'num' : undefined}>
                      {c.cell(r)}
                    </td>
                  ),
                )}
                <td className="num">
                  {deleted ? (
                    <button type="button" className="btn btn-restore" onClick={() => restore(r)}>
                      Restaurer
                    </button>
                  ) : (
                    <ActionsPill name={shown.name(r)} onEdit={() => openEdit(r)} onDelete={() => remove(r)} />
                  )}
                </td>
              </tr>
            )
          })}
        </tbody>
      </table>
    )
  }

  const renderField = (f) => (
    <label key={f.name} className="lb">
      {f.label}
      <input
        className="f"
        type={f.type ?? 'text'}
        name={f.name}
        value={form.values[f.name]}
        onChange={(e) => setValue(f.name, e.target.value)}
        required={f.required}
        maxLength={f.maxLength}
        min={f.min}
        step={f.step}
        placeholder={f.placeholder}
      />
      {f.hint && <span className="hint">{f.hint}</span>}
    </label>
  )

  return (
    <main className="page">
      <div>
        <h1 className="page-title">Gestion des données</h1>
        <p className="page-subtitle">Une suppression est logique : l'élément reste restaurable.</p>
      </div>

      <Alert floating={!failed} onClose={() => setError('')}>
        {error}
      </Alert>

      <div className="toolbar">
        <IconToggleGroup label="Données" items={MODES} value={entity} onChange={pickEntity} />
        <label className="search">
          <SearchIcon />
          <input
            type="search"
            placeholder="Rechercher"
            aria-label="Rechercher"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </label>
        <button
          type="button"
          className="deleted-toggle"
          aria-pressed={showDeleted}
          aria-label="Afficher les supprimés"
          title="Afficher les supprimés"
          onClick={() => {
            setError('')
            setShowDeleted((v) => !v)
          }}
        >
          <TrashIcon />
          <span className="deleted-toggle-eye">
            <EyeIcon />
          </span>
        </button>
        <button type="button" className="btn btn-primary" onClick={openAdd}>
          <PlusIcon />
          {cfg.addLabel}
        </button>
        <button
          type="button"
          className="ib ib-outline"
          aria-label="Paramétrage"
          title="Paramétrage"
          onClick={() => setSettingsOpen(true)}
        >
          <SlidersIcon />
        </button>
      </div>

      {content && (
        <div className="table-card" inert={switching}>
          {content}
        </div>
      )}

      {form && (
        <Modal
          title={form.id == null ? cfg.newTitle : cfg.editTitle}
          icon={<cfg.Icon />}
          onClose={() => setForm(null)}
          onSubmit={save}
          actions={
            <>
              <button type="button" className="btn btn-secondary" onClick={() => setForm(null)}>
                Annuler
              </button>
              <button type="submit" className="btn btn-primary" disabled={saving}>
                Enregistrer
              </button>
            </>
          }
        >
          <Alert>{formError}</Alert>
          <div className="fields">
            {cfg.form.map((f, i) =>
              f.row ? (
                <div key={i} className="fields-row">
                  {f.row.map(renderField)}
                </div>
              ) : (
                renderField(f)
              ),
            )}
          </div>
        </Modal>
      )}

      {settingsOpen && <ParametresModal onClose={() => setSettingsOpen(false)} />}
    </main>
  )
}
