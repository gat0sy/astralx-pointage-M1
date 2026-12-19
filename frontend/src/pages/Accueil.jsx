import { Link } from 'react-router-dom'
import { ClockIcon, GridIcon, PersonIcon, ReceiptIcon } from '../components/Icons.jsx'
import { useTolerance } from '../useTolerance.js'

const MODULES = [
  {
    to: '/affectations',
    name: 'Affectations',
    text: 'Les créneaux de chaque professeur et le pointage du jour.',
    accent: 'accent-blue',
    Icon: ClockIcon,
  },
  {
    to: '/facturation',
    name: 'Facturation',
    text: "La facture mensuelle d'un professeur, figée une fois générée.",
    accent: 'accent-teal',
    Icon: ReceiptIcon,
  },
  {
    to: '/gestion',
    name: 'Gestion',
    text: 'Professeurs, cours et classes : ajout, modification, suppression et restauration.',
    accent: 'accent-amber',
    Icon: GridIcon,
  },
]

// Listed equally, no roles.
const CONTRIBUTORS = [
  { login: 'gat0sy', accent: 'accent-blue' },
  { login: 'amedsow', accent: 'accent-teal' },
  { login: 'Youngshiesty', accent: 'accent-amber' },
]

export default function Accueil() {
  const tolerance = useTolerance()
  return (
    <main className="page page-home">
      <section className="intro">
        <span className="intro-tag">Devoir de groupe · M1 ISI</span>
        <h1>Système de gestion des pointages</h1>
        <p className="intro-text">
          Les professeurs pointent au début de chaque cours, de {tolerance} avant à {tolerance} après
          l'heure prévue. L'heure retenue est celle du serveur. À la fin du mois, l'application
          calcule la facture de chaque professeur à partir de ses pointages acceptés.
        </p>
        <p className="intro-stack">Laravel 12 · GraphQL (Lighthouse) · PostgreSQL · React</p>
      </section>

      <div className="module-grid">
        {MODULES.map(({ to, name, text, accent, Icon }) => (
          <Link key={to} to={to} className="module-card">
            <span className={`module-icon ${accent}`}>
              <Icon />
            </span>
            <span className="module-name">{name}</span>
            <span className="module-text">{text}</span>
          </Link>
        ))}
      </div>

      <section className="card contributors">
        <h2>Contributeurs</h2>
        <div className="chip-list">
          {CONTRIBUTORS.map(({ login, accent }) => (
            <a key={login} href={`https://github.com/${login}`} className="person-chip">
              <span className={`person-avatar ${accent}`}>
                <PersonIcon size={16} />
              </span>
              {login}
            </a>
          ))}
        </div>
      </section>
    </main>
  )
}
