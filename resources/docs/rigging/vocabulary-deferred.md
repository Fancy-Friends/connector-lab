# Shapes the vocabulary cannot describe — deliberately, for now

Five entries. Four are shapes the definition format has no word for: in each
case the decision was to model what the provider actually offers rather than
invent a keyword on one data point, and in each case a keyword may well be right
once a **second** provider needs the same thing.

The fifth (§5) is the other direction and is worth reading separately — a word
the vocabulary DOES have, which the three runtimes each implement differently.
Same bar, same reason: settling it means narrowing what it can express, on one
provider's evidence.

This file exists because the alternative is re-deriving the reasoning every time
one of them turns up, and re-deriving it under pressure is how the reassuring
answer wins.

The bar is unchanged: **two providers before a shape goes into the vocabulary.**
`pkce` and `refreshTokenRotates` cleared it (Buffer and X for the first;
Buffer against LinkedIn, Google and HubSpot for the second). Nothing below has.

---

## 1. A response HEADER carrying the only copy of the created id

**Found on:** LinkedIn Ads, creating a campaign. The new id comes back in
`x-restli-id` and **nowhere in the body**.

`outputShape` reads the body. A definition can neither declare the id nor expose
it downstream, so an action that creates something would emit a node whose
output cannot name the thing it created.

**What was done instead:** `linkedin-ads` ships `campaign_get`, a read. It is
honest and immediately useful with two ids in hand, and it does not fake a body
field that is not there.

**What a fix would look like:** `outputShape` entries gaining a source — `body`
(the default, and what every existing entry means) or `header`, with the header
name. Small, and it does not touch the connector runtime, which already has the
response headers.

**Second provider to watch for:** anything REST-ish that answers `201 Created`
with a `Location` header and an empty body. Common enough that this is the
likeliest of the three to clear the bar.

---

## 2. One action whose output feeds a second REQUIRED call

**Found on:** Instagram Business publishing. `POST /<IG_ID>/media` creates a
container and returns its id; `POST /<IG_ID>/media_publish` takes that id as
`creation_id`. Neither call alone publishes anything.

**What was done instead:** two actions, wired by the user. Reasons, in order of
weight:

1. It is what the API **is** — two calls, two ids, two failure modes.
2. Fusing them **breaks carousels**, which create several child containers and
   publish one parent referencing them. That case is documented immediately
   after the one that suggests fusing.
3. The obvious other candidates — Facebook video `init`/`upload`/`finish`,
   YouTube resumable upload, Drive resumable upload — are **chunked uploads**,
   with ranges and per-chunk retries. Designing `request.then` around Instagram
   would fit one of four and mislead about the rest.

**The cost, which is written into the definition rather than left implicit:** a
container created and never published produces no post, **reports success**, and
expires in 24 hours. The silence is the danger.

**What a fix would look like:** `request.then`, a follow-up request with the
first response in scope. It lands in the **connector runtime**, not only the
emitters — a call today executes exactly one request — which is most of why it
is not worth doing on one provider's evidence.

**Second provider to watch for:** one needing a genuine two-call sequence that
is NOT a chunked upload. If the next two are both uploads, the right feature is
resumable upload support, not general chaining.

---

## 3. A machine-readable spec that exists but needs a credential

**Found on:** Buffer. It has schema-aware GraphQL introspection, an Explorer and
a CLI — but every `api.buffer.com` request requires a token, so there is no URL
`npm run drift` could fetch.

`spec: null` records it, and that is the correct value: it means "checked, none
published", as distinct from `unresearched`. But it flattens a distinction that
may matter later — *no spec* and *a spec behind a credential* are different
situations, and only the second could ever be automated.

**What was done instead:** `spec: null`, with the reasoning in the commit rather
than in a fourth value nothing reads.

**What a fix would look like:** nothing, until drift is capable of authenticated
fetches. A value describing a capability the tool does not have is a declaration
that silently does nothing — the defect `KNOWN_KEYS` exists to prevent.

---

## 4. A per-request TARGET account, chosen by the caller

**Found on:** Stripe Connect. `Stripe-Account` carries a connected account id,
and its successor `Stripe-Context` does the same for related accounts.

This one is here because it looks exactly like `authorize.also` and is not, and
the mistake is one somebody makes deliberately while trying to be helpful. It
was proposed as the third confirming provider for that feature and refuted on
the evidence: Stripe's own API reference sets it **per request**, not per
connection.

`authorize.also` describes a credential STORED on a connection. Freezing a
connected account id there would mean one connection can act for exactly one
connected account — which defeats the point of a platform integration, where the
whole job is choosing the target per call.

**What was done instead:** nothing. No provider in the estate needs it yet.

**What a fix would look like:** a way for a config field to reach a HEADER —
`send.in: "header"` — which the vocabulary deliberately does not have; `send.in`
is `path | query | body`. Note that Amazon Advertising's
`Amazon-Advertising-API-Scope` and Xero's `xero-tenant-id` are the SAME header
mechanically and a different thing semantically: they are stored per connection,
so they are credentials. The distinction is not where the value goes, it is who
chooses it.

**Second provider to watch for:** any platform/marketplace API where one
authorization acts on behalf of many merchants and the target is named per call.
Shopify and Amazon Selling Partner are the obvious candidates.

---

## 5. RFC 6570 reserved expansion — `{+var}` — means three things in three runtimes

**Found on:** Google Analytics. `POST /v1beta/{+property}:runReport`, where
`property` is `properties/1234` and the slash must survive. Google's discovery
document pins it, `pattern: ^properties/[^/]+$`.

Unlike the four above, this one is not a shape the vocabulary cannot describe.
`{+var}` is IN the vocabulary and is emitted by all three runtimes today. The
problem is that they emit three different meanings of it:

| runtime | what is emitted | what survives unencoded |
|---|---|---|
| php | `str_replace('%2F', '/', rawurlencode($v))` | `/` |
| python | `quote(v, safe="/")` | `/` |
| TypeScript | `encodeURI(v)` | `/ ? # & : ; , = + $ @ ! * ' ( )` |

php and python agree exactly. TypeScript does not, and the difference is not
cosmetic: `?` and `#` **end the path**. A config value carrying either reaches a
different URL in the TypeScript package and the same URL in the other two —
which is the exact failure the ORDINARY placeholder was fixed to prevent, and
the reason `RULES.md` says each runtime needed the right function rather than
the obvious one.

Measured, with `property` set to `a b/c%d?e&f#g:h!i-é`:

```
php     /v1beta/a%20b/c%25d%3Fe%26f%23g%3Ah%21i-%C3%A9:runReport
python  /v1beta/a%20b/c%25d%3Fe%26f%23g%3Ah%21i-%C3%A9:runReport
js      /v1beta/a%20b/c%25d?e&f#g:h!i-%C3%A9:runReport
```

**Why it is latent rather than live:** google-analytics is the only provider
using `{+var}`, and Google constrains `property` to `^properties/[^/]+$`.
Nothing in weaver enforces that pattern, and the next provider to use reserved
expansion inherits the divergence without deciding to.

**What was done instead:** nothing to the emitters.
`tests/path-encoding.test.mjs` drives all three runtimes against hostile values,
asserts php and python agree byte for byte, asserts no ordinary placeholder in
any runtime can introduce a `?` or a `#`, and PINS this divergence as a named
known defect — so it fails the day it is fixed, pointing here, rather than
sitting behind a silent exemption. A second test refuses a second provider
adopting `{+var}` until this is settled.

**Why it is a decision rather than a bug fix:** both readings are defensible and
only one provider is evidence.

- RFC 6570 says reserved expansion exists precisely so a value may carry URI
  structure. `encodeURI` is the closest of the three to that.
- The kit's own rule is that a config value must not change WHICH URL is called.
  `quote(v, safe="/")` is the closest of the three to that.

The conservative reading is almost certainly right HERE — the only thing any
real `{+var}` value has needed is a surviving slash, and a caller-supplied
fragment is not a feature — but it narrows what `{+var}` can express, and
narrowing it on one data point is the move this file exists to slow down.

**What a fix would look like:** make TypeScript match the other two —
`encodeURIComponent(String(v)).replaceAll("%2F", "/")`. One line in
`scripts/lib/emit/js.mjs`, and the tight regex in `tests/request-slots.test.mjs`
that currently asserts `encodeURI(` moves with it. It changes emitted output, so
it needs `npm run protocol:apply` across `google-analytics` before
`npm run provider:check` is green again — which is why it is not folded into an
unrelated commit.

**Second provider to watch for:** any Google API using `{+parent}` or `{+name}`
— Drive, Docs and Slides all have endpoints shaped that way — or any provider
whose path segment is a resource NAME rather than an id. The moment a second one
arrives, settle it; the guard test will say so.
