import { useEffect, useState } from 'react'
import { gql } from '../api.js'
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

const fcfa = (n) => Math.round(n).toLocaleString('fr-FR')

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
        cell: (r) => (r.taux_horaire == null ? <span className="muted">Par défaut</span> : fcfa(r.taux_horaire)),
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
  // Result of the last list request; `key` says which request it answers.
  const [result, setResult] = useState({ key: null, rows: [] })
  const [error, setError] = useState('')
  // form: null (closed) or { id: null | string, values: { field: string } }
  const [form, setForm] = useState(null)
  const [formError, setFormError] = useState('')
  const [saving, setSaving] = useState(false)
  const [settingsOpen, setSettingsOpen] = useState(false)

  const cfg = ENTITIES[entity]

  const key = `${entity}|${showDeleted}|${reload}`
  const loading = result.key !== key
  const rows = result.rows

  useEffect(() => {
    let ignore = false
    const args = showDeleted ? '(trashed: WITH)' : ''
    gql(`{ ${cfg.query}${args} { ${cfg.fields} } }`)
      .then((data) => {
        if (ignore) return
        setResult({ key, rows: [...data[cfg.query]].sort(cfg.sort) })
        setError('')
      })
      .catch((e) => {
        if (ignore) return
        setResult({ key, rows: [] })
        setError(e.message)
      })
    return () => {
      ignore = true
    }
  }, [cfg, showDeleted, key])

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
      setReload((n) => n + 1)
    } catch (e) {
      setFormError(e.message)
    } finally {
      setSaving(false)
    }
  }

  const remove = async (row) => {
    if (!window.confirm(`Supprimer ${cfg.name(row)} ? L'élément restera restaurable.`)) return
    try {
      await gql(`mutation ($id: ID!) { ${cfg.remove}(id: $id) { id } }`, { id: row.id })
      setError('')
      setReload((n) => n + 1)
    } catch (e) {
      setError(e.message)
    }
  }

  const restore = async (row) => {
    try {
      await gql(`mutation ($id: ID!) { ${cfg.restore}(id: $id) { id } }`, { id: row.id })
      setError('')
      setReload((n) => n + 1)
    } catch (e) {
      setError(e.message)
    }
  }

  const needle = search.trim().toLowerCase()
  const visible = needle
    ? rows.filter((r) => flatFields(cfg).some((f) => String(r[f.name] ?? '').toLowerCase().includes(needle)))
    : rows

  let content
  if (loading) {
    content = <p className="table-status">Chargement…</p>
  } else if (rows.length === 0) {
    content = error ? null : (
      <EmptyState
        icon={<cfg.Icon size={26} />}
        title={cfg.emptyTitle}
        text={cfg.emptyText}
        actionLabel={cfg.addLabel}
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
      <table className="t">
        <thead>
          <tr>
            {cfg.columns.map((c) => (
              <th key={c.title} scope="col" style={{ width: c.width }} className={c.num ? 'num' : undefined}>
                {c.title}
              </th>
            ))}
            <th scope="col" className="num" style={{ width: entity === 'prof' ? '12%' : '16%' }}>
              Actions
            </th>
          </tr>
        </thead>
        <tbody>
          {visible.map((r) => {
            const deleted = r.deleted_at != null
            return (
              <tr key={r.id} className={deleted ? 'row-deleted' : undefined}>
                {cfg.columns.map((c) =>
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
                    <ActionsPill name={cfg.name(r)} onEdit={() => openEdit(r)} onDelete={() => remove(r)} />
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

      <Alert>{error}</Alert>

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
          onClick={() => setShowDeleted((v) => !v)}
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

      {content && <div className="table-card">{content}</div>}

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
