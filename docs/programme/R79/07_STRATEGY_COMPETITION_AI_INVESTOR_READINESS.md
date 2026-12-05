# R-79 / 07: Strategy, competition, AI and investor readiness

Audit date 2026-12-05. Branch `audit-r79-full`. Read-only: code and docs read, live public pages fetched with GET only, web research dated 2026-12-05. Nothing was changed except this file.
Labels: **V** verified (path or URL given), **NV** NOT VERIFIED (needs production, the owner, or a source I could not reach).
Customer-facing recommendation copy in this file never names the discontinued platforms.

## 1. Summary

InfoDot is an honest, unusually well-governed knowledge-and-identity hub with a coherent journey story on the homepage, a real SSO spine across about 22 live platforms, and a disciplined "describe only what exists" culture. It is not yet a business that would withstand diligence as a company. Three gaps dominate:

1. **No evidence of demand.** `PRODUCT.md` itself says "No customer counts, testimonials or compliance claims exist". The directory lists "a handful" of businesses (`docs/programme/R65_BRAND_STRATEGY.md`), the researched library is a few dozen items, and community Q&A volume is NV. Strategy rests on a network effect that has not started.
2. **The commercial model is designed but not switched on or explained.** One free seat then R98 per user per month flat (`config/licensing.php`), plus a 10% gig fee, partner commission and featured placement. `/pricing` returns 404 live. Price env values are unset in code; the free-seat default in code is 3, not the target 1; Finance cannot add or reduce seats mid-term (`docs/programme/R59_PHASE0_VERDICT.md`). Whether any of this is live in production is NV.
3. **Diligence documentation is thin and in places contradictory.** No SLA, DPA, sub-processor list, trust centre, uptime history, or customer reference. The restore drill was an open blocker at last record. The public repository's README, `README_FEATURES.md` and `CLAUDE.md` still describe PostgreSQL, likes, `infodot.app` and 27 platforms, contradicting the live product, and the repository is MIT-licensed.

Competitively, the real alternatives are not other Q&A sites; they are Zoho One, Odoo, Microsoft 365, Google Workspace, Xero/QuickBooks/Sage and free government support (SEDA). All now embed AI. InfoDot has none (V: only a term-overlap similarity check, `app/Services/Knowledge/SimilarContent.php`). That is defensible today (accuracy and POPIA caution) but becomes a positioning gap within 12 months. The right AI move is small, grounded and human-supervised, not an assistant bolted on.

Scores: **Business strategy and product positioning 5.5 / 10. AI and automation readiness 2.5 / 10.** Investor and enterprise readiness reads about 5 / 10 (see section 7); the prior internal figure of 8.1 (R-72) measures code and operations, not company evidence.

Finding counts: P0 0, P1 8, P2 12, P3 3 (23 total).

## 2. Value proposition audit: does it deliver "Start. Manage. Grow."?

Evidence read: `PRODUCT.md`, `README.md`, `README_FEATURES.md`, `resources/views/{welcome,about,features,business-tools}.blade.php`, `app/Support/BusinessTools.php`, live `/`, `/about`, `/features`, `/earn`, `/status`, `/security`.

| Claim / expectation | What exists (V) | Gap |
|---|---|---|
| **Start** | Researched, sourced solutions on registration, tax, hiring, pricing; idea finder and packs (R-76, shipped off by default, live state NV); homepage entry points for six audiences | Library is small; no guided start (no onboarding that results in a registered business, a plan or a first customer). Content is South African only |
| **Manage** | One account opens Finance, HR, Projects, Tasks, Files, Docs, Sheet, Forms etc.; status page lists 22 platforms "Working" | `/about`: "Which ones you can open depends on your business and how access is arranged ... use the contact form". A self-serve owner cannot tell what they get. Platform depth varies (enterprise-audit scores in the owner's memory range about 5 to 8 per platform, NV for current) |
| **Grow** | Business pages, directory, inbox, bookings, seminars, gig board and partner programme (off by default) | Directory has a handful of businesses; marketplace liquidity is zero until seeded. Growth tooling (CRM, marketing) is thin; Engage and Pulse exist but are not tied to a growth narrative |
| Tagline itself | The string "Start. Manage. Grow." does not appear in `resources/views`, `PRODUCT.md` or the live homepage. Homepage hero: "A better, more connected way to build your business."; journey tabs are "Start, Manage, Connect, Grow" plus Earn (`welcome.blade.php:5`, live `/`) | Three formulations in circulation (identity hub in `PRODUCT.md` and README, "free business answers" in the title, journey in the body) |

Strengths worth keeping (V): facts-only culture ("We describe what is there now, not what is planned", `/about`); the "a person is in charge of anything automated" rule in `/about`; ownership references (NWFN-Q-000014) as a distinct signature; visibility enforced server-side; the journey data is generated from the catalogue so copy cannot drift from the registry (`BusinessTools.php`).

## 3. Findings

### Business strategy (INF-STR)

**Finding ID:** INF-STR-001 | Positioning | P1 | Homepage, `PRODUCT.md`, README, `<title>` | Three competing identities: "identity hub of the Dot ecosystem" (`PRODUCT.md`, README), "free business answers, connected tools and a directory" (live `<title>`), and a four-stage journey (homepage body). The expected tagline "Start. Manage. Grow." is not used; the journey adds "Connect" and a sixth "Earn" stage. | Live `/`, `resources/views/welcome.blade.php:5`, `PRODUCT.md` Product Purpose | A buyer, investor or partner cannot repeat in one sentence what InfoDot is for; SEO and referral copy diverge. | Choose one category sentence and one three-or-four-word promise; apply it to title, hero, `PRODUCT.md`, README, social bios and the Organization schema. Keep "Connect" only if it is a distinct customer outcome. | Owner decision; R-65 brand strategy | One approved line appears identically in the above; a search of views and docs finds no competing description. | S

**Finding ID:** INF-STR-002 | Commercial model | P1 | Licensing, Finance, public pricing | Model: first seat free, R98 per user per month flat, no VAT (`config/licensing.php`, R-59 1E); gig fee 10% and partner commission 20% for 12 months (`R76_REPORT.md`); featured placement (`app/Services/Directory/FeaturedPlacement.php`). `/pricing` is 404 live. Code default `included_seats` is 3 and the price is empty until env is set. Finance cannot add or reduce seats mid-term, has no customer-facing refund, ZAR only, and entitlement counts disagree (default 1 vs InfoDot assumes 3) unless aligned (`R59_PHASE0_VERDICT.md`). Whether licences are on in production: NV. | `config/licensing.php`, `R59_PHASE0_VERDICT.md`, `curl https://infodot.co.za/pricing` = 404 | A buyer cannot see what InfoDot costs; a model with four revenue lines and no demonstrated paying customer reads as speculative. The seat-based charge also sits oddly with a pitch that the product is free. | Publish one pricing page that states what is free forever, what a seat buys, and what is not charged; reconcile seat counting between Finance and InfoDot; state a single primary revenue line and treat the rest as options. | INF-INV-001 (evidence), Finance seat changes | `/pricing` live; a test purchase of 2 seats reconciles in both systems; seat add and reduce work. | M

**Finding ID:** INF-STR-003 | Differentiation | P1 | Core proposition | The only structural advantage is one account across about 22 sibling platforms plus a verified local knowledge base. Each platform is individually matched by a mature incumbent (section 4). Evidence of a business choosing InfoDot over a stack of Xero plus Microsoft 365 plus WhatsApp: none (`PRODUCT.md` Evidence on Hand). | `PRODUCT.md`, section 4 | Without proof the "why choose us" is an assertion. | Define and publish the defensible wedge: South African compliance-aware knowledge (POPIA, SARS, CIPC, UIF) joined to tools that act on it; get 5 to 10 named reference businesses. | Customers; INF-INV-001 | Three case studies with permission; a "why InfoDot, not X" page that cites sources. | M

**Finding ID:** INF-STR-004 | Cold start | P1 | Directory, library, community | Directory has "a handful" of businesses, one a demonstration (`R65_BRAND_STRATEGY.md` section 1; current count NV). Library: dozens of sourced solutions (V on homepage: INFB-S-000080 is the latest id). Q&A volume NV. The homepage shows "Library ... sign in to read" so public SEO value is gated. | Live `/`, `R65_BRAND_STRATEGY.md`, `R59_ONE_MILLION_BUSINESSES_BRIEF.md` (plan, not built) | Network-effect products fail on emptiness; an investor will ask for weekly active members and listings. | Pick one city or one trade and reach density there before broad acquisition; make a free summary of each library item public for search; track weekly active askers, answerers and listings. | INF-INV-001 | Defined cohort metrics reported weekly; a density target met in the chosen segment. | L

**Finding ID:** INF-STR-005 | Self-serve access | P2 | Tools access | `/about` and `/features` say which tools open "depends on your business, who you are and how access is arranged ... use the contact form". This is the "Manage" promise and it is gated by a human. | `about.blade.php`, `features.blade.php` | Friction at the exact moment of conversion; contradicts "free to join". | Show, per platform, what a free account opens and what needs a seat, before sign-up. | INF-STR-002 | Pre-signup page lists entitlements per platform. | M

**Finding ID:** INF-STR-006 | International readiness | P2 | Locale, currency, legal | Single locale `en` (`config/app.php`); resources/lang holds `en` only; no hreflang on `/` (V curl); photographs "every one taken in South Africa"; privacy framed as POPIA; Finance and licences ZAR only, Paystack. Booking supports ZAR, USD, EUR, GBP (`config/booking.php`). Content (VAT201, spaza shops, CIPC) is South African. | configs above, `about.blade.php` credits | InfoDot is credible as a South African product; as an "international" platform it is not ready (currency, tax, data transfer, GDPR). | State South Africa as the launch market on the site; defer international until a second jurisdiction is chosen deliberately; for it, plan multi-currency, GDPR/operator terms, localised library. | Owner decision | Market scope stated publicly; if expanding, a country checklist exists. | L

**Finding ID:** INF-STR-007 | Focus | P2 | Portfolio | 22 live platforms plus 14 more audited or in progress, run by what the memory and docs show as a very small team; some (Mines, Charts, Ehail) are unrelated to the small-business journey. Platform quality varies; several carry "owner items" (mail config, provider keys, legal wording). | `config/ecosystem.php`, `docs/programme/R60_M0_AUDIT.md`, `/status` | Breadth dilutes support, security and sales; each platform is a liability in diligence. | Tier the portfolio: 5 core (Finance, HR, Projects, Tasks, Files/Docs), the rest "available"; sunset or park low-use ones. | Usage data (NV) | Tiering published internally; usage per platform measured. | M

**Finding ID:** INF-STR-008 | Earn programme risk | P2 | `/earn`, gigs, partners | Live `/earn` is public ("Earn without a business idea ... what you earn depends on the work you do"). Gig escrow, partner commissions and minimum-age-by-declaration are built (shipped off by default; live state NV). | `R76_REPORT.md`, live `/earn` | Income-related messaging, escrow of third-party money, and a commission scheme bring consumer-protection, FSCA/payment and tax questions that a knowledge platform has not faced. | Obtain legal review before enabling escrow; keep earnings language factual; do not publish income examples without evidence. | Legal counsel | Written opinion on escrow and partner scheme; copy review against claims. | M

**Finding ID:** INF-STR-009 | Dependency | P2 | Revenue path | All paid flows (seats, seminars, gigs) depend on Dot.Finance and Paystack; Finance has unverified payload shapes ("as recalled", `R59_PHASE0_VERDICT.md`) and a Paystack live verification runbook (`docs/programme/runbooks/paystack-live-verification.md`) whose completion is NV. | above | One untested integration carries the whole revenue claim. | Complete live verification with recorded evidence. | Owner | Evidence file with a real test charge and refund. | S

**Finding ID:** INF-STR-010 | Messaging claims | P3 | Library | The homepage shows "Researched, with named sources" and a verified library; moderator verification is performed by people. This is good; the risk is currency of sourced figures (tax and registration change yearly). | `features.blade.php` | Stale advice damages the "researched" claim. | Show a "last checked" date and an owner per item; schedule reviews. | Content ops | Every library item shows a check date. | S

### Competition and opportunity

Covered in section 4. Strategic opportunity: (1) SA-specific, compliance-aware business guidance is under-served by global suites; (2) bundle knowledge with tools so an answer can open the right form, sheet or report; (3) SEDA-style government support is non-financial and delivered by branch (V, gov.za), so a self-serve digital layer has room. Threat: Intuit, Xero, Microsoft and Google are embedding agents into tools small businesses already pay for.

### AI (INF-AI)

**Finding ID:** INF-AI-001 | AI posture | P2 | Product | No generative or learned AI in the product. Search is Scout/TNTSearch; similarity is term overlap, deliberately labelled guidance (`SimilarContent.php`, `config/scout.php`). `/about` commits that a person decides anything automated suggests. | `app/Services/Knowledge/SimilarContent.php`, `about.blade.php` | Competitors market AI (section 4). Absence is safe but will read as behind within a year. | Adopt a published AI principles page now; ship one or two grounded features (section 5). | INF-AI-002 | AI principles page live; first feature behind a flag with evaluation. | S

**Finding ID:** INF-AI-002 | AI governance | P2 | Policy | No AI use policy, no statement on whether member content is sent to a model provider or used for training, no vendor entry for an AI provider (`VENDOR_REGISTER.md` has none). POPIA readiness is a draft, not reviewed by a lawyer (`POPIA_READINESS.md`). | those files | Sending member questions (which can contain customer data) to a third-party model without a documented basis is a POPIA operator and cross-border issue (section 72). | Write the AI policy, add the provider to the vendor register, choose zero-retention terms, decide on regional hosting, and complete lawyer review before launch. | Legal | Policy and register entries merged; DPIA-style note per feature. | M

**Finding ID:** INF-AI-003 | Infrastructure | P2 | Hosting | Shared cPanel host, 1 GB RAM, 100 processes, no queue worker beyond cron (`EXECUTION_LOG.md`, `README.md`). Inference must be an external API with timeouts, budgets and a kill switch; synchronous calls would hurt page performance. | `docs/programme/EXECUTION_LOG.md`, `README.md` Queue row | AI latency or provider failure could degrade core pages. | Every AI call asynchronous or behind a feature flag with a hard timeout and a monthly spend cap. | Queue worker (see INF-INV-004) | Provider outage test leaves core pages unaffected. | M

**Finding ID:** INF-AI-004 | Dot.Brain linkage | P3 | Strategy | Dot.Brain is an engineering and operations brain (many `brain.*.md` documents, ADRs, guardian system); I did not read it in depth and found no end-user runtime API from InfoDot to Brain. Its use for the product (UX signals, brand-feeling engine) is at contract level (`docs/programme/requirements/dot-brain-ux-interaction-intelligence.md`; friction counts behind `UX_SIGNALS`). | `../Dot.Brain`, R-12 docs | Brain can support operators and product analytics sooner than members. | Use Brain for aggregate insight and drafting for moderators first. | INF-AI-002 | Brain-assisted moderator queue in pilot. | M

### Investor and enterprise readiness (INF-INV)

**Finding ID:** INF-INV-001 | Traction evidence | P1 | Company | No customer counts, active members, revenue, retention, referenced customers or testimonials exist (`PRODUCT.md`). Acquisition tagging is built (`config/acquisition.php`), but no reported funnel. | `PRODUCT.md`, `R65_BRAND_STRATEGY.md` | Investors and enterprise buyers decide on proof of use. | Build a one-page metrics sheet from production (members, companies, weekly actives, listings, seats paid, revenue) and update monthly; collect reference customers. | Production access | Metrics sheet exists with a date and a source query. | S

**Finding ID:** INF-INV-002 | Resilience | P1 | Backups and recovery | `docs/programme/enterprise/SCORECARD.md` recorded the MySQL restore as never run (C-10) and the only open release blocker; a drill runbook exists (`runbooks/mysql-restore-drill.md`); a completed drill with measured RTO/RPO is NV. | `SCORECARD.md`, `RECOVERY_DRILL.md` | An enterprise security questionnaire asks for tested recovery. | Run the drill, record times, repeat quarterly. | Owner on host | Dated drill evidence with RTO and RPO. | S

**Finding ID:** INF-INV-003 | Contractual and trust documents | P1 | Legal | Present: terms (200), privacy at `/policy` (200), cookies (200), vulnerability disclosure `/security` and `.well-known/security.txt`, POPIA draft, host agreement drafts, vendor register draft. Missing (none found in repo or live): SLA, data processing agreement for enterprise customers, public sub-processor list, trust centre, information security policy summary, penetration test report, BCP/DR summary, accessibility statement, AI policy. Drafts are marked "not reviewed by a lawyer". | `docs/programme/legal/`, `POPIA_READINESS.md`, live route probes | Enterprise procurement stalls without these. | Produce them in the order in section 7. | Legal review | Documents published or available under NDA. | M

**Finding ID:** INF-INV-004 | Operational concentration | P1 | Hosting and people | One shared cPanel host holds every app and its database (1 GB RAM, 100 processes), a single operator, one crontab (shared-crontab-race memory), no queue, and a cron pause was needed on 2026-11-27 when host CPU hit 100%. Domain renewal was a near miss (expiry 2026-11-27, `owner-actions-2026-11.md`; renewal to 2027-11-27 per memory, NV on registry). | `EXECUTION_LOG.md`, `owner-actions-2026-11.md` | A technology partner will ask about capacity and key-person risk. | Documented scaling plan (VPS or managed platform), second person with access, break-glass procedure. | Budget | Diligence-ready architecture and continuity page. | L

**Finding ID:** INF-INV-005 | Licence and IP | P1 | Repository | `LICENSE` is MIT ("Copyright (c) 2022 SK Digital"), the README says MIT and "SK Digital / BluPin Incorporated", and the repository is public (`R49_INVESTOR_READINESS_REPORT.md` says it is). Any person may copy and commercialise the code. | `LICENSE`, `README.md` | Investors treat open-source licensing of core product code as a defensibility and IP-ownership question; the owning legal entity is ambiguous across docs. | Decide intentionally: proprietary licence or documented open-core; confirm assignment of IP to the operating entity; record in a diligence file. | Legal | Licence file and IP ownership statement agree. | S

**Finding ID:** INF-INV-006 | Documentation integrity | P2 | README, CLAUDE.md | README says PostgreSQL 16, domain `infodot.app`, 27 registry entries, "polymorphic likes" and real-time notifications; `PRODUCT.md` and live evidence say MySQL on cPanel, no likes, 22 listed platforms. `README_FEATURES.md` self-declares as stale. | `README.md`, `README_FEATURES.md`, `CLAUDE.md`, `PRODUCT.md` | First thing a technical diligence reader sees contradicts reality. | Rewrite README and CLAUDE.md headers to the verified state; archive the stale feature document. | None | No contradiction between README, PRODUCT and `/status`. | S

**Finding ID:** INF-INV-007 | Uptime and status | P2 | `/status` | The status page says it shows what InfoDot has "set" and "does not test them from outside" (V). A `uptime.yml` workflow exists, but no published history or alerting recipient confirmed (R-72 N-4: stale-backup alert needs the alert mailbox; NV now). | live `/status`, `.github/workflows/uptime.yml` | A self-declared "Working" is not evidence. | Probe each platform and publish 90-day uptime. | Alert mailbox | Public history with measured availability. | M

**Finding ID:** INF-INV-008 | Independent assurance | P2 | Audit | Scores (6.9 to 8.1 R-72; 8.3 R-49) are internal programmes, partly verified by in-house reviewers; no third-party penetration test or certification (SOC 2 or ISO 27001 not claimed anywhere, correctly). | `R72_FINAL_REPORT.md`, `R49_INVESTOR_READINESS_REPORT.md` | Enterprise buyers weigh third-party attestation. | Commission an external penetration test; start a SOC 2 Type 1 gap assessment only when a customer requires it. | Budget | External report with remediation log. | M

**Finding ID:** INF-INV-009 | Privacy compliance | P2 | POPIA | Draft readiness only; 239 personal-data-looking columns across 22 repos, only 6 encrypted at rest; export route in 5 of 22, erase route in 11 of 22; Information Officer registration and operator agreements are owner items (`POPIA_READINESS.md`, `VENDOR_REGISTER.md`). | those files | Regulatory exposure and enterprise questionnaires. | Appoint and register the Information Officer, finish operator agreements, add export and erase everywhere. | Legal, owner | Register entry and agreements on file. | L

**Finding ID:** INF-INV-010 | Admin transparency | P3 | Accessibility and claims | PRODUCT.md commits to 4.5:1 contrast and keyboard use; an accessibility scan exists (`docs/programme/r49/ACCESSIBILITY_SCAN.md`) but no public accessibility statement. | above | Public-sector and enterprise buyers ask. | Publish a statement with known limits. | None | Page live. | S

## 4. Competitor comparison (capabilities, not feature counts)

Accessed 2026-12-05. Prices as shown on the vendor page for the location the fetch served; they vary by region. "NV" means I did not verify.

| Alternative | Category | What it does well (capability) | Where InfoDot compares | Source |
|---|---|---|---|---|
| Zoho One | Business suite | Free tier with 16 apps up to 3 users; Standard 50+ apps; US$37 per employee (all-employee, first year) or US$90 flexible users, annual. AI (Zia) not shown on pricing page | Zoho covers CRM, finance, HR in one vendor; InfoDot's only edge is local knowledge and verified local content. No evidence InfoDot's tools match Zoho depth | https://www.zoho.com/one/pricing/ |
| Odoo | ERP apps | One app free; Standard CAD 35.20 to 44.00 per user per month for all apps; "Agentic AI" only on the Custom plan | Odoo is broader and metered per user, like InfoDot's seat model, but at higher maturity. NV: current USD or ZAR price | https://www.odoo.com/pricing |
| Microsoft 365 Business with Copilot | Productivity plus AI | Business Standard with Copilot shown at US$23.50 per user per month annual in one search summary; Copilot Business US$21 standalone, US$18 promotion to 2026-12-31 | Microsoft owns the documents and identity most SMEs already use; InfoDot needs interoperability, not displacement. Figures are from a search summary, NV on the official page | https://www.microsoft.com/en-us/microsoft-365/blog/2025/12/02/microsoft-365-copilot-business-the-future-of-work-for-small-businesses/ ; https://www.microsoft.com/en-za/microsoft-365/business/with-copilot-plans-and-pricing |
| Google Workspace | Productivity plus AI | Starter EUR 6.80, Standard 13.60, Plus 21.10 per user per month, Gemini in apps from Standard; introductory discounts for new customers | Same as above; Workspace bundles AI into price | https://workspace.google.com/pricing |
| Notion | Docs, knowledge, agents | Free $0, Plus $10, Business $20 per seat; AI credits per seat; Enterprise agents and enterprise search | Closest to InfoDot's "knowledge a business keeps"; Notion offers editing flexibility and AI, InfoDot offers verified, referenced, role-checked knowledge and SSO to tools | https://www.notion.com/pricing |
| Xero (South Africa) | Accounting | Starter R485, Standard R857, Premium R1,195 per month incl. VAT (intro 90% off for 3 months); Smart Document Capture in all plans; JAX AI finance partner listed | Finance rivals this only if Dot.Finance matches tax, bank feeds and ecosystem; no evidence of parity, NV | https://www.xero.com/za/pricing-plans/ |
| QuickBooks (Intuit) | Accounting and AI agents | Embedded AI agents across payments, accounting, finance, customer support; connector in Claude and plugin in ChatGPT (company claims) | Sets the AI bar for SME finance | https://quickbooks.intuit.com/r/product-update/intuit-intelligence-ai-business-tax-2026/ ; https://www.intuit.com/blog/news-social/quickbooks-expands-into-claude-and-chatgpt-with-new-sales-invoicing-payroll-and-lending-features/ |
| SEDA (South Africa) | Government support | Non-financial support: advice and information, training, registration, incubation; delivered through branches in all nine provinces | Free, trusted and offline; InfoDot can be the always-on self-serve layer, and should cite or complement it, not claim to replace it | https://www.gov.za/about-government/small-business-development ; https://westerncape.gov.za/your_gov/34/public_entities/848/53072 |
| Sage Business Cloud, Brabys, SBP, Stack Exchange | Local accounting, directory, research, community | NV: pages returned 403, connection refused, or were blocked for my fetch | Not assessed. Do not compare until read | (not read) |

What the table does not prove: InfoDot superiority anywhere. The defensible claims are narrower: local verified content, ownership references, and one sign-in across tools the owner also builds.

SWOT.
- Strengths: factual culture; SSO and registry spine; server-side visibility rules; verified library process; strong internal test and audit habit (1,760+ PHP tests per `R49`, NV now); low price point.
- Weaknesses: no traction evidence; small directory and library; single-host infrastructure; thin diligence documents; no AI.
- Opportunities: South African compliance guidance; "answer opens the right tool"; SEDA-complement positioning; grounded AI with citations; partner programme.
- Threats: suites bundling AI at US$20 to 25 per seat; Intuit and Xero agents; free government support; trust damage from a single data incident or stale advice.

## 5. AI and automation opportunity assessment

Rule applied: AI only where it beats rules or search on the user's task and where a person can check it. "Necessary" means a non-AI approach would not do.

| # | Opportunity | User value | Data needed | Privacy | Accuracy and explainability | Cost | Failure modes | Human oversight | Genuinely needs AI? |
|---|---|---|---|---|---|---|---|---|---|
| 1 | Ask the library (retrieval-grounded answers, citations, refuses outside sources) | Direct answer to "how do I register a VAT number" with named sources | Public and verified library only at first | Query text may hold personal data; zero-retention provider, no training, log minimal | Every sentence cites a library item and its check date; show "not found" | Per-answer cost, cap per user | Hallucination, stale tax figures, legal-advice impression | Moderator spot-check weekly; "report wrong answer" | Partly. Better search and a cited summary may be enough first; use AI only for synthesis |
| 2 | Intelligent search (semantic retrieval, synonyms) | Finds results that word overlap misses | Library, Q&A, topic names | Embeddings of public content only | Show matched terms | Low if self-hosted; shared host constraints | Wrong ranking | A/B click and no-result rates | Not necessarily; try query expansion and synonym lists first |
| 3 | Duplicate detection when asking | Fewer repeat questions | Already exists as term overlap (`SimilarContent.php`) | Public plus own company | Overlap score is explainable | None | Misses paraphrase | Guidance only, never a gate (existing rule) | No; improve with embeddings only if measured misses justify |
| 4 | Business profile help | Draft description, categories, services | The owner's own entries | Own data only | Suggest, owner edits; show source fields | Low | Generic or false claims in a public profile | Owner approves; never auto-publish | Marginal; templates may do. AI gives tailored drafts |
| 5 | Auto-categorisation and topic tagging | Cleaner topics and directory categories | Titles and bodies | Content already visible to moderators | Show suggested tags with confidence | Low | Wrong tag; bias to common categories | Moderator accepts | A classifier may do; AI helpful for long tail |
| 6 | Onboarding and next-best-action | Suggests the next step (register company, add seat, open Finance) | Journey stage, platform use, company profile | Aggregate first, own company second | Rule-based reason shown ("because you have no invoices") | Low | Nagging, wrong stage | User can dismiss; no pushing paid features | No. Rules first (the journey config already encodes stages); AI is not needed |
| 7 | Support triage and drafting | Faster contact-form replies; routes to the right platform | Contact messages, FAQs | Contains personal data; redact before model | Draft shown to staff with sources | Low | Wrong answer sent | Staff sends; no auto-reply | Partly; classification yes, replies draft-only |
| 8 | Moderation assist (verify queue, spam, abuse) | Faster review of solutions | Pending items | Content visible to moderators already | Reasons listed | Low | False positives | Moderator decides (existing "nobody approves their own work") | Partly; heuristics for spam first |
| 9 | Dot.Brain insight for operators | Where members get stuck (aggregate friction) | UX counters (R-12) | Counts only, no text | Show the metric | Low | Over-reading small samples | Owner reviews | Mostly no; analytics suffice at this scale |

Not recommended now: an open-ended "business AI assistant" over member company data (high privacy risk, no evaluation set, no revenue case), automated posting of AI-written answers, AI credit metering before a feature exists.

Order of work: (a) AI principles page and vendor/DPIA entries; (b) evaluation set of 100 real questions with known correct answers; (c) Ask the library behind a flag for signed-in users; (d) measure helpfulness and error rate before widening.

## 6. Scores

### Business strategy and product positioning: 5.5 / 10

Reasoning: clear, honest journey narrative and strong governance culture (+); coherent feature organisation by business need; a real integration spine; a considered commercial model with owner-approved pricing. Held down by missing evidence of demand, three overlapping positioning statements, a hidden price, human-gated tool access, an empty marketplace and a South Africa-only reality presented as a platform.
Evidence: `PRODUCT.md`, `welcome.blade.php`, `about.blade.php`, `features.blade.php`, `config/licensing.php`, `R59_PHASE0_VERDICT.md`, `R65_BRAND_STRATEGY.md`, live pages.
Missing evidence: member and company counts, activation and retention, paid seats, revenue, reference customers, competitor win/loss, platform usage.
For 9 to 10: one adopted positioning line with proof; public pricing and working self-serve purchase; metrics showing a dense segment (chosen city or trade); three to five reference customers; platform portfolio tiered by usage; a stated market scope with legal footing; independent customer research confirming the value proposition.

### AI and automation readiness: 2.5 / 10

Reasoning: deliberate, principled absence of AI (+, "a person is in charge"), guidance-only similarity, structured content with references and verification that suits retrieval; but no policy, no evaluation set, no vendor or privacy assessment, no inference path on the current host, no product feature.
Evidence: `SimilarContent.php`, `about.blade.php`, `VENDOR_REGISTER.md`, `README.md`, `EXECUTION_LOG.md`.
Missing evidence: AI policy, provider terms, evaluation results, cost model, user research on desired AI help.
For 9 to 10: published AI principles; legal review of cross-border processing; one or two shipped features with measured accuracy and helpfulness, citations, kill switch, spend caps and a human review loop; evaluation suite run in CI; monitoring of failure reports.

## 7. Investor and enterprise readiness checklist

| Item | Exists (path or URL) | Missing / action |
|---|---|---|
| Product description | `PRODUCT.md`, live `/about`, `/features`, `/business-tools` | Single positioning line; investor one-pager |
| Traction metrics | None | Metrics sheet (INF-INV-001) |
| Customer references and testimonials | None (`PRODUCT.md`) | Three permissioned references |
| Business plan | `~/Dot/business-plan/DOT-ECOSYSTEM-BUSINESS-PLAN.md` (ecosystem; NV content read) | InfoDot-specific unit economics |
| Pricing | `config/licensing.php`; `R60_MONETISATION_BRIEF.md` | Public `/pricing` (404 live) |
| Security programme | `docs/programme/SECURITY_ASSESSMENT.md`, `R18`, `R19`, `R72_FINAL_REPORT.md`; live CSP, HSTS, security headers (V, curl) | External penetration test; HSTS max-age is 15,552,000 s (about 6 months), no preload (V) |
| Vulnerability disclosure | live `/security`, `/.well-known/security.txt` | Triage SLA published (the page describes expectations; metrics NV) |
| Audit evidence | `docs/programme/enterprise/{BASELINE,FINDINGS,SCORECARD}.md`, `evidence/2026-10-30-ops-checks.md`, `R72_*` | Refresh scores after R-79 |
| Policies | `docs/programme/enterprise/policies/{CHANGE_AND_ACCESS,INCIDENT_RESPONSE,RECOVERY_DRILL,RISK_REGISTER,VENDOR_REGISTER}.md` | Publish summaries; AI and acceptable-use policy |
| Backups and restore | `docs/programme/BACKUPS.md`, `runbooks/mysql-restore-drill.md`, `.github/workflows/backups.yml` | Evidence of a completed drill with RTO and RPO (INF-INV-002) |
| Uptime and status | live `/status` (self-set), `.github/workflows/uptime.yml`, `host-health.yml` | External probes and 90-day history; incident log |
| SLA | None | Write tiered SLA (free vs paid) |
| DPA / operator agreement | `docs/programme/legal/host-agreement-*.md`, `privacy-policy-additions.md` (drafts) | Customer DPA; lawyer review |
| Sub-processor list | `VENDOR_REGISTER.md` (draft, owner cells unknown) | Public list with locations |
| Privacy | live `/policy`, `/cookies`, `POPIA_READINESS.md`, `POPIA_INVENTORY.md` | Information Officer registration, export and erase in all apps |
| Terms | live `/terms` | Add licence, SLA and AUP references |
| Accessibility | `docs/programme/r49/ACCESSIBILITY_SCAN.md` | Public statement (INF-INV-010) |
| Architecture and runbooks | `docs/infodot-architecture-guidelines.md`, `docs/programme/RUNBOOK.md`, `runbooks/` | Scale-out plan, key-person plan (INF-INV-004) |
| Testing | `tests/{Feature,Unit,Browser,Js}`, `phpunit.xml`, `coverage-floor.txt`, `phpstan.neon` | Current pass count and coverage figure (NV) |
| IP and licence | `LICENSE` (MIT), `README.md` | Decision and entity statement (INF-INV-005) |
| Cap table, entity, contracts, insurance | None in repo | Owner/legal pack (NV) |
| Data room index | None | Create `docs/diligence/INDEX.md` listing the above |

## 8. Transformation roadmap (strategy skeleton)

**Immediate (0 to 30 days)**
- One positioning line and one pricing page (INF-STR-001, 002).
- Metrics sheet from production (INF-INV-001).
- Run and record the restore drill (INF-INV-002).
- Fix README, `CLAUDE.md` and licence statement (INF-INV-005, 006).
- Publish AI principles, an accessibility statement and a corrected status disclaimer.

**Short (1 to 3 months)**
- Entitlement table before sign-up; seat add and reduce in Finance (INF-STR-002, 005).
- Choose a launch segment; reach directory and library density there (INF-STR-004).
- Draft SLA, DPA, sub-processor list; lawyer review (INF-INV-003, 009).
- External uptime probes and public history (INF-INV-007).
- Legal opinion on Earn escrow and partner scheme (INF-STR-008).
- AI evaluation set and policy (INF-AI-002).

**Medium (3 to 9 months)**
- Ask the library with citations behind a flag; measure (INF-AI-001).
- Three reference customers and case studies; "why InfoDot" page.
- External penetration test (INF-INV-008).
- Portfolio tiering and sunset decisions (INF-STR-007).
- Infrastructure move plan: queue worker, second operator, monitoring (INF-INV-004).

**Long (9 to 24 months)**
- Decide on expansion beyond South Africa with currency, tax and data-protection footing (INF-STR-006).
- Marketplace and partner network once liquidity exists.
- SOC 2 Type 1 or equivalent if a customer requires it.
- Additional AI features only if the first shows measured value.

## 9. Method limits

I did not read each platform's code or any production data, did not verify what is switched on in production (licences, gigs, partners, verification), did not run tests, and could not read Sage, Brabys, SBP, SEDA's own site or Stack Exchange. Competitor prices are as served to me on 2026-12-05 and are regional. Microsoft figures come from a search summary, not the official page. Owner-memory facts (for example the 2027-11-27 domain renewal) are marked NV where not seen in the repository.
