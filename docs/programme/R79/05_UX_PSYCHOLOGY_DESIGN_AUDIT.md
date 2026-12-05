# R-79 / 05: UX, psychology, design, accessibility, international readiness, SEO and conversion audit

Auditor role: behavioural UX designer, UI auditor, accessibility specialist, SEO and conversion analyst.
Date: 2026-12-05. Branch `audit-r79-full`. Production https://infodot.co.za. Read-only: no sign-in, no form submitted, no account created.

## 0. How this was done, and what it is not

| Method | Used for | Limit |
| --- | --- | --- |
| HTTP fetch (curl) of `/`, `/register`, `/login`, `/about`, `/business-tools`, `/faqs`, `/features`, `/businesses`, one business page, `/robots.txt`, `/sitemap.xml`, `/pricing`, `/solutions`, `/library`, `/questions`; response headers and compression | Metadata, canonicals, structured data, status codes, caching, rendered homepage text | One sample per URL. No lab timing, no Lighthouse. |
| Built-in browser, public homepage at 375x812 | Mobile first viewport, horizontal overflow (none: scrollWidth 375 = clientWidth 375), one DOMContentLoaded sample (2.6 s on this machine) | Homepage only, one width. Tablet, laptop and desktop widths were not rendered. |
| Code, CSS and Blade reading | Tokens, contrast (computed), forms, journey logic, copy, motion, tests | **Signed-in screens were NOT rendered.** Everything said about them comes from Blade and CSS. |
| WCAG contrast computed | From the tokens in `resources/css/infodot.css` (lines 21 to 110) | Solid token pairs only. Text on photographs is not computed. |

No axe, Playwright or Lighthouse run was made in this audit. Existing tests were read, not executed.

Prior audit scores (R-72 6.9, R-73 7.3) were not trusted. Section 8 says whether each prior finding is still open.

---

## 1. Summary

InfoDot has a coherent, distinctive visual system (The Yard) with unusually mature accessibility groundwork: contrast-checked tokens, 44 px touch targets, a global reduced-motion rule, equal-weight cookie choices, a skip link, a pause control on the rotating hero, and a Playwright/axe suite in `tests/Browser/specs` that scans public and signed-in screens in both colour schemes. Honest-copy discipline is strong (no counters, no invented testimonials, "It does not submit returns" notes on platform cards).

The weaknesses sit at the front door and in discoverability, not in the product chrome:

1. **The opening promise says "free" without saying what is free, and the FAQ says tools are not all included** (INF-UX-001). This breaks a stated brand rule and is the highest-risk trust issue.
2. **The best content is behind a login wall and blocked from search** (INF-UX-002, INF-SEO-002). Researched solutions say "12 steps, sign in to read".
3. **Social sharing is bare** (no `og:image`, `twitter:card=summary`) on every page, including business profiles (INF-SEO-001).
4. **The journey engine measures facts honestly, but its completion rules punish solo and early owners** (INF-UX-006, INF-UX-007) and it dead-ends at "every step we can measure today is done".
5. **International readiness is South Africa only by design.** Acceptable for launch; the debt is hard-coded strings and currency (Section 7).

No P0. No dark pattern found. Counts: **P0 0, P1 4, P2 13, P3 16, total 33.**

### Scores (0 to 10, evidence-limited; reasoning in section 9)

| Area | Score |
| --- | ---: |
| User experience | 6.8 |
| Psychological design and onboarding | 7.0 |
| Visual design | 8.0 |
| Accessibility | 7.0 |
| International readiness | 4.5 |
| SEO and conversion | 5.5 |

---

## 2. Findings table

| ID | Category | Sev | Component | One line |
| --- | --- | :-: | --- | --- |
| INF-UX-001 | Value proposition / honesty | P1 | `partials/home-hero-copy.blade.php`, `components/public-layout.blade.php:11` | "Free" on answers, tools and directory; tools are not all free |
| INF-UX-002 | Conversion | P1 | `welcome.blade.php` library section, `/solutions` 302, `robots.txt` | "12 steps, sign in to read" wall before value |
| INF-UX-003 | First impression | P2 | `home-hero-copy.blade.php:2` | H1 differs from owner wording; audience not stated above the fold |
| INF-UX-004 | Mobile first viewport | P2 | `partials/cookie-banner.blade.php` | Banner takes about 28 percent of a 375x812 first screen; primary CTA at the fold |
| INF-UX-005 | Onboarding | P2 | `auth/register.blade.php:5`, `config/journey_mail.php` | "Nothing to set up first", then a hard email gate |
| INF-UX-006 | Journey logic | P2 | `app/Services/Journey/Journey.php:41-50,134-141` | Completion rules reward team size, logo and inbound enquiries |
| INF-UX-007 | Journey UX / terminology | P2 | `components/journey/panel.blade.php`, `config/journey.php` | Two permanently untracked stages, jargon labels, dead end |
| INF-UX-008 | Conversion | P2 | `/pricing` 404, `faqs.blade.php:8` | No page says what costs money |
| INF-UX-009 | Forms | P3 | `auth/register.blade.php` | Confirm-password, autofocus |
| INF-UX-010 | Mobile polish | P3 | hero search placeholder | Placeholder example truncated at 375 px |
| INF-UX-011 | Notifications | P3 | `JourneyMailer`, `config/journey_mail.php` | Layering of mail, panel and pop-ups; live state unknown |
| INF-UX-012 | Motion / performance | P2 | `infodot.css:7862-7875` | Hero text starts hidden until JS runs |
| INF-A11Y-001 | WCAG 1.4.11 | P2 | `infodot.css:593` | Field border 2.87:1 light, 2.30:1 dark |
| INF-A11Y-002 | WCAG 2.4.7 / 1.4.11 | P3 | `infodot.css:637-640` and other ring uses | Gold focus ring 1.65:1 (mitigated on inputs) |
| INF-A11Y-003 | WCAG 3.3.1 / 3.3.3 | P3 | `vendor/jetstream/components/validation-errors.blade.php` | Summary has no field links or focus move |
| INF-A11Y-004 | WCAG 3.2.5 advisory | P3 | `auth/register.blade.php:44` | `target=_blank` links with no warning |
| INF-A11Y-005 | WCAG 1.4.3 | P2 | hero scenes a/b/c | Text over rotating photographs: NOT VERIFIED |
| INF-A11Y-006 | Test coverage | P3 | `tests/Browser/specs/h-accessibility.spec.ts` | No reflow, text-spacing, forced-colors check seen |
| INF-A11Y-007 | WCAG 3.3.2 | P3 | `auth/register.blade.php` | Required fields not marked |
| INF-SEO-001 | Social sharing | P1 | `components/public-layout.blade.php:15-20` | No `og:image`, card `summary` |
| INF-SEO-002 | Indexability | P1 | `robots.txt`, sitemap | Solutions, library, questions disallowed and gated |
| INF-SEO-003 | Business profiles | P2 | `/business/{uuid}` | No JSON-LD, uuid URL, generic title |
| INF-SEO-004 | Canonicals | P3 | `/register`, `/login` | No canonical; `?from=` and `?f=` variants |
| INF-SEO-005 | Structured data | P3 | `welcome.blade.php:21-28` | Organization lacks contact, sameAs; no SearchAction |
| INF-SEO-006 | URLs | P3 | `/complains` | Misspelt URL in sitemap |
| INF-SEO-007 | Metadata | P3 | `public-layout.blade.php:11` | Home title omits geography; long description |
| INF-SEO-008 | Speed signals | P2 | headers of `/` | `no-cache, private` and a session cookie on public pages |
| INF-SEO-009 | Trust signals | P2 | public footer / about | Few verifiable facts shown |
| INF-I18N-001 | Localisation architecture | P2 | `resources/lang/en.json`, Blade | Copy hard-coded in views and config |
| INF-I18N-002 | Currency | P3 | `Gig.php:168`, `Seminar.php:88-90`, `Support/Money.php:19` | Three hand-written ZAR formatters |
| INF-I18N-003 | Time zones | P3 | `config/app.php:137-140` | UTC plus one display zone; no per-user zone found |
| INF-I18N-004 | Phone formats | P3 | forms, `composer.json` | `type=tel` only; no normalisation |
| INF-I18N-005 | Privacy / payments regionalism | P3 | legal pages, Paystack | POPIA and ZAR only |

---

## 3. Detailed findings

Each finding follows: Component | Current condition | Evidence | Root cause | Business impact | Recommended correction | Implementation approach | Dependencies | Acceptance criteria | Verification method | Complexity.

### INF-UX-001 | Value proposition and honesty | P1
- **Component:** `resources/views/partials/home-hero-copy.blade.php` (hero line "InfoDot: free business answers, connected tools and a directory of businesses, in one account."; CTA "Join InfoDot for free"); `resources/views/components/public-layout.blade.php:11` (home title "InfoDot: free business answers and connected tools"); `welcome.blade.php` ("the account is free").
- **Condition:** "free" modifies answers, tools and directory in the title, meta, hero and CTA. The FAQ (`faqs.blade.php:8`) says creating an account is free but "not every tool comes with every account". Licensing (R-53) is one free user plus paid licences.
- **Evidence:** live `<title>`, og:title and hero text; FAQ source line 8.
- **Root cause:** owner wording R-75 for plain clarity; "free" was applied to the whole noun phrase.
- **Impact:** breach of the brand rule "never claim free without saying what is free". Paid-tier surprise after sign-up damages trust; search snippets repeat the claim.
- **Correction:** state what is free, once, precisely. Example title: "InfoDot: business answers, connected tools and a directory, with a free account". Hero: "Create a free account to read the answers, ask questions and set up your business page. Some tools and extra users are paid." CTA: "Create your free account".
- **Approach:** edit the three strings; draw the free and paid facts from one config so the page cannot drift from licensing; update `HomeGateTest` and `HomepageAddOnMessagesTest` strings.
- **Dependencies:** owner confirms exactly what is free today.
- **Acceptance:** no page uses "free" without its noun; home links to a page listing free and paid items.
- **Verification:** grep of rendered HTML for `free`; copy review against licensing config.
- **Complexity:** Low.

### INF-UX-002 | Conversion, value before sign-up | P1
- **Component:** homepage library block (cards "12 steps · sign in to read"); `GET /solutions`, `/library`, `/questions` (HTTP 302); `robots.txt`.
- **Condition:** the researched library, the strongest proof, shows titles and step counts only. Reading needs an account (email verified). The hero search leads to public results that lead to the same wall.
- **Evidence:** rendered text "Reading it asks you to sign in; the account is free"; curl 302 on the three routes.
- **Root cause:** deliberate gating to drive registration and protect research.
- **Impact:** visitors cannot judge quality before giving an email and verifying it; search engines see nothing.
- **Correction:** let guests read the first steps and the sources of every library solution (and one complete sample); keep saving, asking, commenting and tools behind sign-in.
- **Approach:** a guest "preview" Blade variant; `Solutions::VISIBILITY_PUBLIC` already exists on the library rows, so the wall is a view/controller rule, not data.
- **Dependencies:** owner decision on how much to open; INF-SEO-002.
- **Acceptance:** a guest reads the first three steps with sources; a "continue reading" click is logged.
- **Verification:** Playwright guest journey; funnel before and after (no analytics evidence seen, NOT VERIFIED).
- **Complexity:** Medium.

### INF-UX-003 | First impression | P2
- **Component:** `home-hero-copy.blade.php:2`.
- **Condition:** live H1 is "A better, more connected way to build your business." The brief's wording ("A better & connected way to build business." with the sub "We connect you to the knowledge, tools and business opportunities to start, manage and grow.") does not appear in the hero or title; the sub is "Give the business you've been dreaming about a place to grow, and get more of it right the first time."
- **Assessment:** what it is: partly (third, least prominent line). Who for: implied. Problem: implied by "dreaming". How it works: Start/Manage/Connect/Grow, far below. Why join: weak. Next action: clear (search plus two buttons).
- **Impact:** a visitor scrolls through about 13 H2 sections to learn what InfoDot does concretely.
- **Correction:** keep the approved H1 if the owner confirms it is current; promote the "what it is" line to the sub-headline and name the audience ("For people starting, running or growing a South African business").
- **Verification:** five-second test with five target users (no research evidence in repo). **Dependencies:** owner sign-off; no em or en dashes. **Complexity:** Low.

### INF-UX-004 | Mobile first viewport | P2
- **Component:** `partials/cookie-banner.blade.php`.
- **Condition:** at 375x812 the banner spans about y 52 to 280; H1 starts y 319; "Join InfoDot for free" sits at about y 797, at the fold. Strength: equal-weight Decline and Accept, in flow, not an overlay.
- **Impact:** the primary CTA is below the first screen on every first visit on a phone.
- **Correction:** compact the banner on small screens (shorter text, buttons side by side, about 96 px) or place it at the bottom.
- **Acceptance/verification:** CTA visible without scroll at 375x667 and 360x640 (screenshot). **Complexity:** Low.

### INF-UX-005 | Onboarding psychology | P2
- **Component:** `auth/register.blade.php:5`; verify steps in `config/journey_mail.php` ("Until you do, you cannot use the rest of InfoDot").
- **Condition:** register promises "Nothing to set up first. Once you're in, ask a question, read a solution or open a tool."; the product then blocks everything until email is verified, then the journey asks for company profile details.
- **Root cause:** email verification is required because ecosystem platforms trust the address (PRODUCT.md). The reason is valid; the promise is not.
- **Impact:** expectation gap at the most fragile moment; drop-off between submit and the mail click is unmeasured (NOT VERIFIED).
- **Correction:** say it: "We email you a link to confirm your address, then you can ask, read and open tools." Allow read-only browsing while unverified. Verify page: the address shown, resend, "wrong address" fix, spam-folder hint.
- **Dependencies:** security review of what unverified users may see. **Complexity:** Low (copy), Medium (read-only access).

### INF-UX-006 | Journey completion rules | P2
- **Component:** `app/Services/Journey/Journey.php:41-50` (facts), `:134-141` (`essentialsComplete`).
- **Condition:** `profile` is done only with description, a non-"general" industry, a contact route and a logo, while copy says "A name and a sentence is enough to start". `operations` needs a colleague or invitation, while register copy says the company "can be just you". `customers` is done only when an enquiry arrives, which the user cannot cause.
- **Impact:** a solo owner without a logo sees "Now: Finish your business profile" indefinitely; the bar stalls; the nudge becomes nagging. Strength: `SKIPPABLE` with "Not now" and "Bring back".
- **Correction:** separate "started" from "complete"; apply `operations` only to businesses that declared more than one person; tie `customers` to an action the user controls (business page published and shareable), keeping the first enquiry as a later milestone.
- **Verification:** unit tests over `Journey::for` for solo, no-logo and team cases (extend `tests/Feature/Journey`). **Complexity:** Medium.

### INF-UX-007 | Journey UX and terminology | P2
- **Component:** `components/journey/panel.blade.php`, `config/journey.php`.
- **Condition:** nine stages, of which `revenue` and `growth` stay "Not tracked yet". Labels "Discovery", "Operations", "Journey" are internal terms. One card holds a next step, three links, a progress bar and a nine-item list. At completion the card says "Every step we can measure today is done... will show here once connected platforms report real figures" with no next action.
- **Strengths:** state is never inferred from page views; each state has a text label (not colour alone); `aria-current="step"`; progress bar has value text.
- **Correction:** show the next step with the full list collapsed; hide untracked stages or label "Coming later"; rename Discovery to "About your business" and Operations to "Bring your team in"; at 100 percent offer a recurring action (a solution for the stage, a seminar, a directory search).
- **Not rendered:** panel read from Blade (`home.blade.php:30`), NOT VERIFIED visually. **Complexity:** Low to Medium.

### INF-UX-008 | Cost transparency | P2
- **Component:** `/pricing` returns 404; cost answered only in `faqs.blade.php:8`.
- **Impact:** visitors comparing tools look for pricing first; also a missed high-intent landing. Related to INF-UX-001.
- **Correction:** a plain "What it costs" page: free items, paid items in ZAR with VAT stated, no income promises; link from nav, footer and sitemap.
- **Dependencies:** owner pricing facts from the licensing config. **Complexity:** Low.

### INF-UX-009 | Registration form | P3
First name, last name, email, password, confirm password, terms; `autofocus` on first name. The password component already has a show toggle and a strength meter, so confirm-password adds effort without much safety. Remove it, and remove `autofocus` on touch devices (the keyboard hides the explanatory copy). Low.

### INF-UX-010 | Search placeholder | P3
At 375 px the placeholder "How do I register a business" is cut before the "?". Shorten the examples or allow wrapping. Low.

### INF-UX-011 | Notification layering | P3
- **Evidence:** `config/journey_mail.php`: `enabled` defaults false (`JOURNEY_MAIL_ENABLED`); `min_gap_hours` 72; `max_age_days` 30; sequences verify (24h, 72h), profile (24h, 120h), platforms, team, education, inactive; unsubscribe link on non-transactional mail (`JourneyMailer.php:248`). R-73 adds a pop-up on every save, plus the journey panel.
- **Assessment:** restrained design. Unknown: live setting and volumes. NOT VERIFIED: production `JOURNEY_MAIL_ENABLED`, send reports.
- **Correction:** keep the 72 h gap; limit pop-ups to confirming the user's own action with auto-dismiss; include a notifications settings link in every non-transactional mail. Low.

### INF-UX-012 | Content hidden until JavaScript runs | P2
- **Component:** `infodot.css:7862-7875` (`.has-motion [data-hero]` starts hidden; `motion-failsafe` after 1200 ms); inline script in `public-layout`.
- **Condition:** unless reduced motion is requested, H1, sub, search and CTAs start invisible until `landing.js` animates them. The H1 is the LCP candidate. In the mobile capture the CTA was still faded.
- **Impact:** slower perceived load and LCP on slow phones (DOMContentLoaded 2.6 s in one sample). Text is in the HTML, so no SEO loss; reduced-motion users are protected.
- **Correction:** never hide the H1 and primary CTA; use CSS-only entrance animation (`@starting-style` or keyframes) or shorten the failsafe to about 600 ms.
- **Verification:** Lighthouse or WebPageTest filmstrip (not run). **Complexity:** Low to Medium.

### INF-A11Y-001 | Non-text contrast of form controls | P2
- **Component:** `resources/css/infodot.css:593` (`.ix-input { border: 1px solid var(--ix-rule-strong) }`); `--ix-rule-strong` `#8c959a` light, `#4c5960` dark.
- **Computed:** `#8c959a` on panel `#f7f8f8` is **2.87:1** (lower on the page ground); dark `#4c5960` on `#191f22` is **2.30:1**. SC 1.4.11 needs 3:1 where the border identifies the field.
- **Mitigation:** hover darkens to `--ix-text-3`; focus uses ink border; invalid uses red plus text.
- **Correction:** darken the control border token to at least 3:1 on every surface it meets (recompute before adopting) or fill fields with a background 3:1 from the panel.
- **Verification:** extend the `contrast` helper in `tests/Browser/support/a11y.ts`, plus a token unit test. **Complexity:** Low.

### INF-A11Y-002 | Gold focus ring | P3
`.ix-input:focus-visible` uses `outline: 2px solid var(--ix-ring)` (`#f0bc2e`, 1.65:1 on the panel). On inputs the ink border on `:focus` (14.24:1) carries the indicator. Other uses of the ring (`infodot.css:824, 950, 1159, 1293`) where the ring is the only cue fail on light surfaces. Check each; use a two-tone ring (ink inner, gold outer). Forced-colors not tested (NOT VERIFIED). Low.

### INF-A11Y-003 | Error handling | P3
`vendor/jetstream/components/validation-errors.blade.php`: `role="alert"`, friendly heading, no links to fields, no focus move. Per-field `aria-invalid` styles exist; the clean register page has none (expected); behaviour after a failed submit NOT VERIFIED (no form submitted). Link summary items to ids; set `aria-describedby` per error. Low.

### INF-A11Y-004 | New-tab links | P3
Register terms and privacy links use `target="_blank"` with `rel="noopener"` and no "(opens in a new tab)". Add text. Low.

### INF-A11Y-005 | Text over photographs | P2 (NOT VERIFIED)
The hero has three rotating scenes. Contrast of text over photos cannot be computed from tokens. Evidence needed: axe or sampled contrast for H1, sub and CTA over each scene at 375, 768, 1440 px, light and dark. Pause control exists (`data-hd-pause`, `aria-pressed`, meets 2.2.2); hero images are `alt=""`.

### INF-A11Y-006 | Test coverage gaps | P3
`h-accessibility.spec.ts` and `i-keyboard.spec.ts` scan public, auth and signed-in stops in both schemes and test Escape and focus return. Not seen: 320 px reflow (1.4.10), text spacing (1.4.12), forced colours, journey panel, `wcag22aa` tag use. Evidence needed: latest CI report (`tests/Browser/playwright-report` exists; not opened).

### INF-A11Y-007 | Required fields and instructions | P3
Rendered register labels: First name, Last name, Email, Password, Confirm password; all inputs `required`, no marker. R-73 round 3 marked company, team and profile forms only. Add "All fields are required" or the same "(required)" marker, and `aria-describedby` from the password field to the strength text. Low.

### INF-SEO-001 | Social sharing | P1
- **Component:** `components/public-layout.blade.php:15-20`: `og:site_name`, `og:type`, `og:title`, `og:description`, `og:url`, `twitter:card=summary`. No `og:image`, `twitter:image`, `og:locale`.
- **Evidence:** live home and a business page head; no `og:image` string in the page.
- **Impact:** links shared on WhatsApp, LinkedIn and Facebook show a plain card. Business profiles are made to be shared.
- **Correction:** default 1200x630 brand image (yellow-and-white logo on The Yard ground), per-business image from the public logo or cover, `twitter:card=summary_large_image`, `og:locale=en_ZA`.
- **Dependencies:** image assets or a render route. **Verification:** Facebook Sharing Debugger, LinkedIn Post Inspector, WhatsApp preview. **Complexity:** Low to Medium.

### INF-SEO-002 | Indexable content | P1
- **Component:** `robots.txt` (Disallow `/questions`, `/solutions`, `/library`, `/seminars`, `/people`, `/platforms`, `/user/`, `/login`, `/register`, ...); sitemap holds 12 static URLs plus 7 business pages (live).
- **Condition:** all product knowledge is gated and disallowed. Indexable: marketing pages, FAQs, directory, 7 business profiles. The 32 library solutions (R-77) yield no search entry points.
- **Correction:** with INF-UX-002, publish an indexable public edition of library solutions (`/library/{slug}`) with Article or HowTo structured data, canonical, breadcrumbs, last-reviewed date; add to sitemap with `lastmod`. For `/login` and `/register` choose `noindex` or Disallow, not both (Disallow stops crawlers reading noindex).
- **Verification:** Search Console coverage after publication. **Complexity:** Medium.

### INF-SEO-003 | Business profile SEO | P2
Sample `/business/230c3ed1-...`: title "Consamathe Trading Enterprise · InfoDot", description "Catering and Transportation", self canonical, no JSON-LD, no breadcrumbs, uuid path. Add `LocalBusiness` or `Organization` JSON-LD from owner-supplied public facts only (respect verified/unverified badge), slug URLs with 301 from uuid, title "Name, category in Town | InfoDot", breadcrumbs. **Dependencies:** POPIA review of public fields. Only 7 profiles are in the sitemap: directory growth is the larger lever. **Complexity:** Medium.

### INF-SEO-004 | Canonicals on entry pages | P3
`/register` and `/login` have no canonical; CTAs append `?from=hero` and `?f=<platform>`. Add canonical to the bare URL (home already strips queries, `public-layout.blade.php:13`). Low.

### INF-SEO-005 | Home structured data | P3
JSON-LD is `Organization` (name, url, logo) and `WebSite` only. The code comment promises an address that is not emitted. Add `contactPoint`, approved `sameAs`, and `SearchAction` to `solution_search_results?search={search_term_string}`. FAQ page contains structured data (not validated, NOT VERIFIED). Low.

### INF-SEO-006 | URL spelling | P3
`/complains` (sitemap, footer) should be `/complaints`; add a 301. Low.

### INF-SEO-007 | Title and description | P3
Home title is 51 characters, carries "free" (see UX-001), no geography; description about 200 characters will truncate. Suggest a title naming South African businesses and a 150 character description; no dashes. Low.

### INF-SEO-008 | Speed and caching signals | P2
- **Evidence (single samples):** Brotli on (HTML 17.9 KB, app CSS 63 KB, JS 66 KB, dot-ui CSS 9.8 KB); static assets `public, max-age=604800` (hashed names could use one year `immutable`); `/` and `/register` send `cache-control: no-cache, private` plus `XSRF-TOKEN` and `infodot_session` cookies to a signed-out visitor; HTTP/3 advertised; 30 images, 24 lazy; hero image `fetchpriority="high"`; curl totals: home 2.2 s, register 1.1 s, about 1.0 s, robots.txt 0.66 s.
- **Impact:** public pages cannot be page-cached by LiteSpeed or a CDN; the 0.66 s floor on a text file suggests slow base TTFB on the shared host (R-72 said no response time had ever been measured).
- **Correction:** do not start a session on public GETs (start on forms and the consent POST); send `public, max-age=300, stale-while-revalidate` on marketing pages; `immutable, max-age=31536000` on hashed assets.
- **Verification:** Lighthouse and WebPageTest from three locations, CrUX. **Complexity:** Medium.

### INF-SEO-009 | Trust signals | P2
Policy (PRODUCT.md) forbids invented counts, testimonials and compliance claims: correct. But verifiable facts were not found on the home page: operating company and registration number, address, POPIA information officer, support response time (footer, about and contact only partly sampled, NOT VERIFIED). `/security` and `/status` exist and could be linked from the home. Add a "Who runs InfoDot" block and real library facts (32 researched solutions, sources named, date checked). **Dependencies:** owner legal entity facts. **Complexity:** Low.

### INF-I18N-001 | Localisation architecture | P2
`locale=en`, `fallback_locale=en`; `resources/lang/en.json` has 258 keys; `welcome.blade.php` has 0 `__()` calls, `register.blade.php` 5; journey and onboarding copy lives in PHP config and services. `<html lang>` is dynamic (good).
- **Needed now:** rule that new copy uses keys; locale middleware; `og:locale en_ZA`.
- **Can wait:** actual translations (isiZulu, isiXhosa, Afrikaans, Sesotho) pending an owner decision and a copy owner; hreflang until a second language exists.
- **Complexity:** Low to start the discipline, High to retrofit later.

### INF-I18N-002 | Currency | P3
Hand-written ZAR formatting in `Gig.php:168`, `Seminar.php:88-90` (non-ZAR becomes "XXX 1 234.00") and `Support/Money.php:19`, all with point decimals and space thousands. Centralise in one `Money` class and agree the convention with the owner (many South African style guides use a comma decimal). Needed before a second currency. Low.

### INF-I18N-003 | Time zones | P3
`timezone = UTC`; `display_timezone` `Africa/Johannesburg` (status page); bookings carry a validated per-business zone (good). No per-user zone found in code search. NOT VERIFIED for emails and seminar start times. Store a user zone at sign-up now (cheap); the rest can wait.

### INF-I18N-004 | Phone formats | P3
Phone inputs are `type="tel"` with autocomplete (R-73 U3). No `libphonenumber` in `composer.json`, so 0821234567, +27 82 123 4567 and 082 123 4567 are three values. Normalise to E.164 (default region ZA) before WhatsApp, SMS or deduplication.

### INF-I18N-005 | Privacy and payment regionalism | P3
Legal copy is POPIA-aligned; cookie posture is minimal (one optional cookie). Payments are Paystack in ZAR. Before non-ZA sign-ups: regional lawful basis wording, data-transfer note (hosting region NOT VERIFIED), regional tax display. Otherwise can wait.

---

## 4. Verified strengths

- **Cookie banner:** in flow, Decline and Accept equal weight, one optional cookie, no overlay (`partials/cookie-banner.blade.php`, screenshot).
- **Reduced motion:** global rule, `has-motion` added only when allowed, motion tokens pinned by `MotionTokensTest`; hero rotation has a Pause control with `aria-pressed`.
- **Contrast tokens (computed):** body 14.24:1; secondary 7.41:1; tertiary 5.18 to 6.08:1 on every surface; dark tertiary 5.13 to 5.64:1; ink on mustard 5.75:1; light on container colours 5.63 to 8.14:1; danger 5.09 to 6.55:1; top-bar secondary 8.05:1; gold stencil on graphite 7.71:1.
- **Touch targets:** 44 px on coarse pointers, 36 px with a mouse (above the 24 px minimum of SC 2.5.8).
- **Semantics:** dynamic `lang`; one H1 on `/`, `/register`, `/login`, `/about`; all 30 homepage images have `alt` (decorative `alt=""`); skip link; labelled navs; `for` labels; autocomplete tokens on register and login.
- **No horizontal overflow** at 375 px on the home page.
- **Respectful behavioural design:** "Not now" and "Bring back"; stages never ticked by page view; no streaks, timers, pre-ticked consent or counters; journey mail off by default with a 72 h gap, unsubscribe and suppression; honest limits in copy. **No dark pattern found.** The verify mail's "last reminder" is truthful, not manufactured urgency.
- **Honest content:** no invented testimonials or customer numbers; no income promises seen in the pages sampled. No em or en dashes noticed in the sampled hero copy.
- **Technical SEO basics:** canonical with query stripped, sitemap generated from routes and excluding demo businesses, robots with AI-trainer blocks and `Sitemap:`, manifest, touch icon, preloads, WebP with JPEG fallback, Brotli, HSTS, nonce CSP.
- **Test assets:** Playwright suites A to N (accessibility scan in both schemes, keyboard, mobile, failure paths) and many Feature tests (journey, onboarding, brand logo, head icons, motion).

## 5. Could not verify (evidence needed)

| Item | Evidence needed |
| --- | --- |
| All signed-in screens (journey panel, onboarding, business form, dashboard, notifications, empty states) | Rendered captures at 1440, 1024, 768, 375, 320 px with an approved test session |
| Tablet, laptop, desktop widths of public pages | Browser captures at 768, 1024, 1440 |
| Text contrast over hero photographs | Axe or sampled contrast per scene, light and dark |
| Core Web Vitals and TTFB distribution | Lighthouse or WebPageTest (three locations, throttled mobile), CrUX or RUM |
| Current axe and Playwright results | Latest CI artifacts; a local run |
| Failed-submit behaviour (`aria-invalid`, focus) | Playwright run on a local instance |
| Screen reader behaviour (NVDA, VoiceOver, TalkBack) | Manual script |
| Forced colours | Manual test |
| Live `JOURNEY_MAIL_ENABLED`, send volumes, complaint rates | Production config, `JourneyMailReport` |
| Funnel: home to register to verified to company created | Analytics or event queries |
| Structured data validity | Rich Results Test on `/`, `/faqs`, a business page |
| Indexed pages and queries | Search Console |
| Footer legal entity, address, registration number | Full read of footer, about, contact |
| Hosting region and data transfer for privacy wording | Host contract |

## 6. Journey map: visitor to growth

| # | Stage | What happens | Psychology | Friction | Findings |
| --- | --- | --- | --- | --- | --- |
| 1 | Discover | Search, social, TikTok, referral | Curious, low trust | Only marketing pages indexed; shared cards have no image | SEO-001, SEO-002 |
| 2 | First impression | H1, dream line, "what it is" line, search, two CTAs | Hope, then "what exactly is this?" | "Free" ambiguity; audience implied; banner pushes CTA to the fold; hero hidden until JS | UX-001, 003, 004, 012 |
| 3 | Evaluate | Story, stages, platform cards, library teasers | Wants proof, cost, how it works | Wall on library; no pricing page; long page; few trust facts | UX-002, 008, SEO-009 |
| 4 | Register | Five inputs plus terms, cookie note | Commitment, effort | Promise versus gate; confirm-password; autofocus; required unmarked | UX-005, 009, A11Y-007 |
| 5 | Verify email | Wait, click | Anxiety, drop-off risk | Everything locked; mail delivery from host was "unproven" in R-73 | UX-005 |
| 6 | First value | Ask, read, search | Relief if an answer is found | Answers gated; solo owners are sent to company setup first | UX-002, 006 |
| 7 | Set up the business | Profile, discovery questions | Effort, identity | "Enough to start" versus "complete"; jargon | UX-006, 007 |
| 8 | Choose tools | Recommendations, switch on platforms | Choice load | Cost unclear | UX-001, 008 |
| 9 | Operate | Invite team, use platforms, notifications | Momentum | Solo owners never finish "Operations"; mail, panel, pop-up layering | UX-006, 011 |
| 10 | Be found | Business page, enquiries | Pride, wants customers | Customer stage depends on others; profile pages weak for SEO and sharing | UX-006, SEO-003, SEO-001 |
| 11 | Growth | Revenue and growth stages | Aspiration | Permanently "Not tracked yet"; dead end at 100 percent | UX-007 |

Likely abandonment points (hypotheses, NOT VERIFIED without funnel data): 2 to 4 (cost and proof), 5 (verification), 7 (logo and contact requirements), 9 to 11 (dead end).

## 7. International readiness: needed versus can wait

| Concern | Needed before wider South African launch | Needed before other countries | Can wait |
| --- | --- | --- | --- |
| Language | Strings through keys for new copy; `og:locale en_ZA` | Locale switch, translation workflow | Translations into other official languages, hreflang |
| Currency | One `Money` class, VAT display rules | Multi-currency, rounding, regional payment providers | Conversion |
| Time zones | Store a user zone | Per-user and per-event zones in mail and seminars | DST edge cases |
| Phone | E.164 normalisation, region ZA | Region picker | Carrier validation |
| Address | Province and postal fields exist | Country formats | Geocoding |
| Privacy | POPIA wording (present) | Regional lawful basis, cookie variants, transfer note | Regional officers |
| Payments | Paystack ZAR (present) | Regional methods, local tax invoices | Wallets |

## 8. Prior findings status

| Prior ID | Prior claim | Status now | Basis |
| --- | --- | --- | --- |
| R72 B-01 | Public and sign-up axe scan stale after heading change | **Unverified** | R-73 says CI passes; not run here |
| R72 B-02 | Dot Apps menu not closable with Escape | **Reported closed (R73 round 3)**, not re-tested | `i-keyboard.spec.ts` has an Escape test; not run |
| R72 E-13 | Mail link contrast 2.28:1 | **Unverified** | `vendor/mail/html/themes/default.css` not re-read |
| R72 "no response time measured" | | **Still open** | only curl samples here (INF-SEO-008) |
| R73 U3 | Phone and address hints | **Fixed in part** | `type=tel`, autocomplete present; no normalisation (INF-I18N-004) |
| R73 U6 | Required fields unmarked | **Partly fixed** | other forms marked; **register still unmarked** (INF-A11Y-007) |
| R73 U7 | Missing empty states | **Not re-checked** | signed-in not rendered |
| R73 U8 | Bare aborts | **Reported fixed**, not re-checked | |
| R73 A3 | Dropdown Escape, image sizes | Reported fixed; sampled homepage images all carry `width` and `height` | |
| R73 P2 | Heavy photos | Reported recompressed, WebP for hero; others unmeasured | |
| R73 V1 | Seven user types never run live | **Still open for UX** | signed-in not rendered here either |
| New | "Free" claim, gated library, no og:image, journey rules, field border contrast | **New** | this audit |

## 9. Scores, reasoning, and what a 9 or 10 needs

### User experience: 6.8
- **Reasoning:** clear primary actions, no mobile overflow, strong persona information scent, honest limits. Lost on: "free" ambiguity, gated library, missing cost page, banner pushing the CTA below the first mobile screen, JS-hidden hero.
- **Evidence:** live HTML, 375 px capture, FAQ and journey code. **Missing:** signed-in rendering, funnel data, user tests.
- **For 9 to 10:** close UX-001, 002, 003, 004, 008, 012; instrumented funnel with targets; moderated tests with five owners per persona; signed-in screens rendered and reviewed at five widths; task success above 90 percent on the top five tasks.

### Psychological design and onboarding: 7.0
- **Reasoning:** ethical and calm (skip, bring back, no streaks or fake urgency, opt-out, mail off by default), plain "why" copy, fact-based milestones. Lost on: promise versus gate, completion rules that never finish for solo owners, dead end and jargon in the panel, stages that cannot turn on.
- **Evidence:** `Journey.php`, `config/journey*.php`, panel Blade, register copy. **Missing:** drop-off data, live mail settings.
- **For 9 to 10:** fix UX-005, 006, 007; instrumented first value within two minutes of verification; a finishable path for solo owners; next step adapted to the declared challenge; a test that forbids countdowns and pre-ticked consents.

### Visual design: 8.0
- **Reasoning:** distinctive, disciplined system, documented anti-slop rules, dark mode of equal quality, consistent tokens, restrained motion. Lost on: small-screen first-view crowding, a very long home page, unverified hero legibility, signed-in screens unrendered here.
- **Evidence:** DESIGN.md, tokens, one mobile capture. **Missing:** renders at four more widths and signed-in screens.
- **For 9 to 10:** full render review with the Impeccable check at all widths; hero legibility proof; "how it works" within the first two screens; social card artwork.

### Accessibility: 7.0
- **Reasoning:** substantial, test-backed groundwork; text tokens all pass; one computed non-text gap (field borders); unverified items (photo text, forced colours, failed-submit semantics).
- **Evidence:** computed ratios, markup, specs h and i. **Missing:** actual axe and Playwright results this week, screen reader test, reflow and spacing tests.
- **For 9 to 10:** fix A11Y-001, 002, 003, 005, 007; add 1.4.10, 1.4.12 and forced-colours tests; NVDA and VoiceOver scripts on home, register, login, journey; an accessibility statement with a contact route; latest CI artifacts kept.

### International readiness: 4.5
- **Reasoning:** deliberately single-market with good local touches (ZAR, SAST display zone, POPIA, province fields, per-business booking zone). Lost on: hard-coded English, three currency formatters, no phone normalisation, no user zone, no locale routing.
- **Evidence:** `config/app.php`, `en.json` 258 keys, grep results. **Missing:** owner decision on target markets and languages.
- **For 9 to 10:** for South Africa, externalised strings plus one more language live and reviewed, E.164 phones, one `Money`, user zones in mail. For expansion, multi-currency, regional legal text, hreflang, translated SEO pages.

### SEO and conversion: 5.5
- **Reasoning:** sound technical hygiene, but core content cannot be indexed, social cards are bare, business profiles lack structured data, public pages are uncacheable, trust facts are thin and there is no pricing page.
- **Evidence:** live fetches in section 0. **Missing:** Search Console, analytics, Core Web Vitals.
- **For 9 to 10:** SEO-001, 002, 003, 008, 009 and UX-002, 008 done; at least 100 indexed useful pages; valid rich results; field LCP under 2.5 s on mobile; a weekly reviewed funnel; share-card QA.

## 10. Suggested order of work

1. Copy and trust (about 1 day, owner sign-off): INF-UX-001, 003, 008, SEO-007, 009.
2. Social and canonicals (1 day): SEO-001, 004, 006.
3. Mobile first view (0.5 day): UX-004, 010, 012.
4. Contrast tokens and form details (1 day): A11Y-001, 002, 003, 004, 007; UX-009.
5. Journey rules and panel (about 3 days): UX-006, 007, 005.
6. Open the library to guests and search (1 to 2 weeks, owner decision): UX-002, SEO-002, 003.
7. Cache posture (2 days): SEO-008.
8. i18n discipline (ongoing): I18N-001 to 005.
