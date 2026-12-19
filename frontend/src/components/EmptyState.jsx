import { PlusIcon } from './Icons.jsx'

// Icon + title + text + optional note and button (empty tables, no invoice…).
export default function EmptyState({ icon, iconClass = 'accent-blue', title, text, note, actionLabel, onAction }) {
  return (
    <div className="empty">
      {icon && <span className={`empty-icon ${iconClass}`}>{icon}</span>}
      <h2>{title}</h2>
      {text && <p>{text}</p>}
      {note && <p className="note">{note}</p>}
      {actionLabel && (
        <button type="button" className="btn btn-primary" onClick={onAction}>
          <PlusIcon />
          {actionLabel}
        </button>
      )}
    </div>
  )
}
