## Context
Approved Signal Retail: black industrial hero, acid-green CTA, clean off-white catalog, dark kit feature. Product-first, no rejected tagline.
## Goals / Non-Goals
Deliver server-rendered navigation and a usable cart. Not production commerce: no real payment, account or persistent customer/order storage.
## Decisions
Use lightweight PHP for first acceptance increment; Hestia serves public/ only. Query-based routing avoids web server rewrites. Session cookie and CSRF protect cart mutations. Integer cents and bounded quantities. Illustrative SVG instead of committing raw renderings; replace with approved product photos. Checkout/account/support preview states disclose unavailable functionality.
## Risks / Trade-offs
Custom PHP is a preview choice, not a final replacement for Laravel/Bagisto. Real catalog, database, tax, shipping, payment provider, policy and accessibility verification remain gates. Public repo runner isolation must be confirmed by owner.
