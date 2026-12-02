# VAMS as a product: plan and decisions (parked)

**Status 2026-12-02: parked until after this sprint.** Hiren's answers are
below; the proposal under them is the input for when it is picked up again.
Nothing in the app was changed for this.

## Hiren's decisions (2026-12-02)

| Question | Answer |
|---|---|
| Who first? | All of them. Creatives are often entrepreneurs who sometimes want control themselves; B2B (developers, studios) is always welcome. |
| Money | Today it is invite-only (Benjamin, Shawn). Likely model: Hiren's own clients use it free, VAMS customers who come for VAMS itself pay. |
| Timing | Not this sprint. The Coolify cutover comes first. |
| Name and domain | Keep "VAMS": marketing site on `use-vams.me`, app on `app.use-vams.me`. |

With "all of them" as the audience, the editor has to work for a
non-developer too, not only the API.

## How accounts really work (Hiren, 2026-12-02)

There are no Free/Pro *features* in practice. What a user gets is the set of
entry types Hiren made for them (`users.entry_type_permissions`). An account
is **active or inactive** (`is_approved`) and **legacy or subscription**
(`plan`).

What the code has today, for comparison: `config/plans.php` defines `free`,
`legacy` and `pro`, but they only cap counts (albums, mosaics, entries,
upload size); no plan unlocks or hides a feature. Production: 2 users on
`legacy`, 5 on `free`, all approved. Entry types are global: `projects` is
shared by Hiren and Itamar, for example.

## Tier idea (Hiren's "maybe", not decided)

| Tier | What you get | How |
|---|---|---|
| Free | Albums (and mosaics) only, no custom entries | sign up, approved |
| Subscription | Custom entry types, made by Hiren on request | Hiren builds the type and grants it, as today |
| Higher tier | Make your own entry types, on demand | self-serve entry-type builder |
| Legacy | Hiren's own clients (Shawn, Benjamin, Itamar): what they have now, free | `plan = legacy` |

Before the higher tier: **solidify the entries model first.** Self-serve
types cannot be global like today; they need an owner (per account), so one
customer's change never alters another customer's form. In code terms this
would make `plans.php` describe features (`custom_entries`,
`self_serve_types`) next to the count limits.

---

## The proposal (from the "VAMS website and product plan" session)

## What VAMS already is, seen as a product
- Clients set the shape: entry types are forms (text, image, repeatable rows, nested objects, entry relations, image collections); content comes out as clean JSON from `GET /api/entries/by-type/{slug}` with one key.
- It already replaced Strapi for Itamar's site and Image Colors; Shawn, benjamingijzel.nl and hiren.ninja (with the ADE Planner, ~1,350 events) read from it.
- AI bulk entry: every entry type has a ready prompt for ChatGPT/Claude; paste the JSON, preview, import.
- Photos built in: albums, mosaics, WebP copies, video thumbnails.
- Groundwork for selling: a sign-up page, an "approved" gate, `config/plans.php` with Free (10 albums, 100 entries) and Pro (unlimited). "Upgrade" is an email link.

## Who it's for (pick)
Freelance developers and small studios building websites for artists, photographers, musicians, small venues: a backend they don't host, their client can fill in safely, without Contentful prices.

## Positioning lines
1. "The content backend for the sites you build for creatives. Shape it, hand it over, fetch it as JSON."
2. "Strapi without the server. Contentful without the bill."
3. "Describe your content once. Your client fills it in. Your site reads one clean API."

## The website
| Page | What's on it |
|---|---|
| Home | Headline, 3-step strip (shape → fill in → fetch), a real API response next to the form that made it, real use (Shawn, Itamar, ADE Planner, if they agree) |
| Features | Field types, AI bulk import, albums, keys per site, EU-hosted |
| Pricing / Early access | "Free while in beta" + waitlist form; tiers later |
| Docs | Quickstart (key, first type, first fetch in Nuxt/Next), API reference, field types, AI import guide |
| Contact / legal | Contact form, terms, privacy, cookie note |

Where: `use-vams.me` = marketing site, `app.use-vams.me` = app, docs at `/docs`. Static Nuxt on Netlify (free, stays up when Coolify is down). Site content can come from VAMS at build time (a live demo).

## Before outsiders get in (app code, each needs Hiren's green light)
1. Tenant separation: one key can delete any entry its owner has (audit #1); add read-only keys, hash keys (f1), stop Telescope logging keys (audit #4).
2. Self-serve entry types (today admin-only), or set them up by hand for the first customers.
3. A developer with several clients: one login, a project per client, invite the client as editor. Biggest change.
4. Real email: Coolify has `MAIL_MAILER=log`.
5. Backups and storage: no host backups; all uploads in one shared bucket `bengijzel`; deleted images stay public (audit #3).
6. Paperwork: terms, privacy, DPA, KvK/BTW on invoices.
7. Billing later: Mollie (iDEAL); plans config maps onto prices.

Suggested order: finish the Coolify cutover → site + waitlist (pages only) → fix 1, 4, 5 and invite 3 to 5 developers free → 2, 3 and billing only when asked for.

## Open questions for Hiren
1. First customer: freelance developers (pick), creatives directly, or his own clients as a paid service?
2. Money: free invite-only beta first, paid later (pick), or paid from day one?
3. Timing: site and waitlist right after the cutover, product fixes in January?
4. Name and domain: keep "VAMS" on `use-vams.me`, or rename / buy a .dev or .com? Does VAMS stand for something worth putting on the site?
