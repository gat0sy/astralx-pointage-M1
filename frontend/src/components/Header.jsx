import { Link, NavLink } from 'react-router-dom'
import { ClockIcon } from './Icons.jsx'

const TABS = [
  { to: '/affectations', label: 'Affectations' },
  { to: '/facturation', label: 'Facturation' },
  { to: '/gestion', label: 'Gestion' },
]

// No server clock here: the API does not expose the time (see spec).
export default function Header() {
  return (
    <header className="header">
      <div className="header-inner">
        <Link to="/" className="logo">
          <span className="logo-mark">
            <ClockIcon stroke="#FFFFFF" />
          </span>
          <span className="logo-name">Pointage</span>
        </Link>
        <nav className="nav" aria-label="Navigation principale">
          {TABS.map((t) => (
            <NavLink key={t.to} to={t.to} className="nav-link">
              {t.label}
            </NavLink>
          ))}
        </nav>
      </div>
    </header>
  )
}
