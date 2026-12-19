import { AlertIcon, CloseIcon } from './Icons.jsx'

// Red alert showing an API error message as-is. Renders nothing without a message.
// onClose (optional) adds a ✕ button.
// floating: pinned to the bottom of the window, so it is visible wherever the page is scrolled
// and never shifts the content.
export default function Alert({ children, onClose, floating }) {
  if (!children) return null
  const classes = ['alert', onClose && 'alert-closable', floating && 'alert-floating'].filter(Boolean)
  return (
    <div role="alert" className={classes.join(' ')}>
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
