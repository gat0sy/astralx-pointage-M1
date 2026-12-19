import { useEffect, useId, useRef } from 'react'
import { CloseIcon } from './Icons.jsx'

// Backdrop + popup rendered as a <form role="dialog">.
// Closes on Escape and on the ✕ button (not on backdrop click, to avoid losing a form).
// Focus moves to the first field when it opens and back to the opener when it closes.
export default function Modal({ title, icon, wide, onClose, onSubmit, actions, children }) {
  const titleId = useId()
  const ref = useRef(null)
  const onCloseRef = useRef(onClose)
  useEffect(() => {
    onCloseRef.current = onClose
  })

  useEffect(() => {
    const opener = document.activeElement
    const first = ref.current.querySelector(':is(input, select, textarea):enabled')
    ;(first ?? ref.current).focus()
    const onKey = (e) => {
      if (e.key === 'Escape') onCloseRef.current()
    }
    document.addEventListener('keydown', onKey)
    const overflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      document.removeEventListener('keydown', onKey)
      document.body.style.overflow = overflow
      if (opener instanceof HTMLElement) opener.focus({ preventScroll: true })
    }
  }, [])

  const submit = (e) => {
    e.preventDefault()
    onSubmit?.()
  }

  return (
    <div className="backdrop">
      <form
        ref={ref}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className={wide ? 'dialog dialog-wide' : 'dialog'}
        tabIndex={-1}
        onSubmit={submit}
      >
        <div className="dialog-head">
          <div className="dialog-title">
            {icon && <span className="dialog-icon">{icon}</span>}
            <h2 id={titleId}>{title}</h2>
          </div>
          <button type="button" className="ib" aria-label="Fermer" onClick={onClose}>
            <CloseIcon />
          </button>
        </div>
        {children}
        {actions && <div className="dialog-actions">{actions}</div>}
      </form>
    </div>
  )
}
