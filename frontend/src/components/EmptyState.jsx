import { PlusIcon } from './Icons.jsx'

// Icon + title + text + optional button (empty tables, no invoice…).
export default function EmptyState({ icon, title, text, actionLabel, onAction }) {
  return (
    <div className="empty">
      {icon && <span className="empty-icon">{icon}</span>}
      <h2>{title}</h2>
      {text && <p>{text}</p>}
      {actionLabel && (
        <button type="button" className="btn btn-primary" onClick={onAction}>
          <PlusIcon />
          {actionLabel}
        </button>
      )}
    </div>
  )
}
