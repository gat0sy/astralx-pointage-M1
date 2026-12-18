import { AlertIcon, CloseIcon } from './Icons.jsx'

// Red alert showing an API error message as-is. Renders nothing without a message.
// onClose (optional) adds a ✕ button.
export default function Alert({ children, onClose }) {
  if (!children) return null
  return (
    <div role="alert" className={onClose ? 'alert alert-closable' : 'alert'}>
      <AlertIcon />
      <span>{children}</span>
      {onClose && (
        <button type="button" className="ib" aria-label="Fermer" onClick={onClose}>
          <CloseIcon />
        </button>
      )}
    </div>
  )
}
