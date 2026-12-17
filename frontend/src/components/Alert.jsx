import { AlertIcon } from './Icons.jsx'

// Red alert showing an API error message as-is. Renders nothing without a message.
export default function Alert({ children }) {
  if (!children) return null
  return (
    <div role="alert" className="alert">
      <AlertIcon />
      <span>{children}</span>
    </div>
  )
}
