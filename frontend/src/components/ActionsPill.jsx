import { PencilIcon, TrashIcon } from './Icons.jsx'

// Pencil + red trash in a pill. `name` makes the labels explicit for screen readers.
export default function ActionsPill({ name, onEdit, onDelete }) {
  return (
    <span className="actions-pill">
      <button type="button" className="ib" aria-label={`Modifier ${name}`} title="Modifier" onClick={onEdit}>
        <PencilIcon />
      </button>
      <button
        type="button"
        className="ib ib-danger"
        aria-label={`Supprimer ${name}`}
        title="Supprimer"
        onClick={onDelete}
      >
        <TrashIcon size={18} />
      </button>
    </span>
  )
}
