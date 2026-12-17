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
  if (json.errors) throw new Error(json.errors[0].message)
  return json.data
}

export const API_INJOIGNABLE = "Impossible de joindre l'API. Vérifiez que php artisan serve tourne."
