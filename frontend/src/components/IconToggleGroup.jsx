// Pill of round icon buttons, one selected at a time (aria-pressed).
// items: [{ key, label, Icon }]
export default function IconToggleGroup({ label, items, value, onChange }) {
  return (
    <div role="group" aria-label={label} className="seg">
      {items.map(({ key, label: itemLabel, Icon }) => (
        <button
          key={key}
          type="button"
          className="seg-btn"
          aria-pressed={value === key}
          aria-label={itemLabel}
          title={itemLabel}
          onClick={() => onChange(key)}
        >
          <Icon />
        </button>
      ))}
    </div>
  )
}
