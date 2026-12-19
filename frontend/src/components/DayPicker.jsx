import { JOURS } from '../format.js'

// 7 round buttons L, Ma, Me, J, V, S, D. value: ISO weekday, 1 (Monday) to 7 (Sunday).
export default function DayPicker({ value, onChange, disabled }) {
  return (
    <div role="group" aria-label="Jour" className="days">
      {JOURS.map(({ nom, court }, i) => (
        <button
          key={nom}
          type="button"
          className="day-btn"
          disabled={disabled}
          aria-pressed={value === i + 1}
          aria-label={nom}
          title={nom}
          onClick={() => onChange(i + 1)}
        >
          {court}
        </button>
      ))}
    </div>
  )
}
