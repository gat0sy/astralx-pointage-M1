// Minimal GraphQL client: POST /graphql (proxied to Laravel by Vite).
// Throws the first API error message as-is: business messages are already in French.
export async function gql(query, variables = {}) {
  let res
  try {
    res = await fetch('/graphql', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ query, variables }),
    })
  } catch {
    throw new Error(API_INJOIGNABLE)
  }
  let json
  try {
    json = await res.json()
  } catch {
    // Proxy error page (502/504) or non-JSON answer: Laravel is not running.
    throw new Error(API_INJOIGNABLE)
  }
  if (json.errors) {
    const err = json.errors[0]
    // Lighthouse validation errors carry a generic message ("Validation failed for the
    // field [...]"); the useful one is the first rule message in extensions.validation.
    const rules = err.extensions?.validation
    const first = rules && Object.values(rules)[0]
    throw new Error(first?.[0] ?? err.message)
  }
  return json.data
}

// Refresh failed while older rows are still on screen: say so, the action itself may have worked.
export const pasAJour = (e) => `La liste affichée n'est plus à jour : rechargez la page. ${e.message}`

export const API_INJOIGNABLE = "Impossible de joindre l'API. Vérifiez que php artisan serve tourne."
