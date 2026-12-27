# InfoDot Business Guide: Phase 1 audit and plan

Brief: `~/Dot/briefs/INFODOT_BUSINESS_GUIDE.md` (owner, 2026-12-23). Audit of `main` on 2026-12-23, read-only. Nothing is built yet.

## 1. What already exists

| Need in the brief | What InfoDot has today | State |
|---|---|---|
| A chat assistant | Nothing on the signed-in pages. The nearest thing is "Ask about your business" (`BusinessAskController`, `business/ask`), a page that sends a question to Dot.Brains. | Behind the `brains_ask` switch and the Brains pilot list: shown to nobody. |
| Dot.Brains | Client in `app/Services/Brains` (tokens, knowledge push, erase). Brains itself is a Python service in `~/Dot/Dot.Brains` with `/v1/ask`, prepared actions with approval, feedback, knowledge upsert, per-business isolation. | Switched off. No server. Its own status file (2026-12-12): tested with a mock model only, never a real one. |
| Verified knowledge: platforms | `config/ecosystem.php` (27 platforms, live or not, URL), `database/data/platform_catalogue.php` (name, tagline, capabilities, connections), `config/business_tools.php` (the everyday problem each one solves), `platform_features` (each feature available or in development). | Good, and already the source for the public Business Tools page. |
| Verified knowledge: processes | `process_templates` (112), adopted `business_processes`, runs, steps that open a Dot platform or a template, the business journey (Start, Manage, Grow; six levels). | Good. Public process pages (#675). |
| Verified knowledge: interface | No catalogue of pages. 197 signed-in GET routes, named, but nothing says what each page is for or how to reach it from the menus. | Gap: the main thing Phase 1 must build. |
| Support knowledge | Help centre (`/help`, 16 step-by-step articles in `database/data/help_articles.php`, with search); support enquiries with a staff desk (`/support`, admin `SupportDeskController`); 1,486 public business questions and answers. | Good base; the help articles are few. |
| Context | Current business (`ActingCompany`, `current_team_id`), role per business, stage and level from the journey, outstanding steps and runs, enabled platforms, notifications. | Available server-side; nothing sends it to an assistant yet. |
| Actions | Process steps already open the right platform with the business loaded; Brains has a prepare, approve, execute model, built and tested but not live. | Phase 5 rides on these. |

## 2. The main decision: what answers the questions in the first version

Brains cannot answer anyone today, so the first version needs its own engine. Three ways:

| Option | How it works | For | Against |
|---|---|---|---|
| **A. Grounded guide without a language model (recommended)** | The question is matched against InfoDot's own knowledge: a new page catalogue, the help articles, the 112 processes, the platform catalogue and availability for this business, the question library. The answer is assembled from what matched, with links, and says plainly when nothing matched (then offers support). | Cannot invent a page or a feature. No running cost, no personal data leaves InfoDot, fast on the shared host, testable. The same knowledge later feeds Brains, so nothing is thrown away. | Understands wording less well than a model: it works from keywords and synonyms, so some questions will miss. Every miss is recorded, which is what Phase 6 needs anyway. |
| B. Wait for Dot.Brains | Build only the interface now; answers come when Brains has a server. | One engine from the start. | Nothing useful for users until a server exists, and that date is not set. |
| C. An outside model now (for example Anthropic's API) | InfoDot sends the question and the matched knowledge to an outside model. | Best understanding of wording soon. | Business data leaves InfoDot for an outside provider (POPIA, disclosure), a running cost per question, and Brains' own rule keeps outside providers off by default. |

With A, Brains becomes the engine in Phase 4 behind the same window: the guide asks Brains when it serves the business, and keeps answering from InfoDot's knowledge when it does not.

## 3. Proposed phases

| Phase | What ships | Notes |
|---|---|---|
| **G1** | Page catalogue (each signed-in page: what it is for, how to reach it, who can use it, which feature switch it depends on), checked by a test against the real routes so a renamed or removed page fails CI. Help articles extended where questions show gaps. | The "verified knowledge base" of the brief. No interface yet. |
| **G2** | The guide window: a button on every signed-in page, opening a panel with a greeting, a few suggestions for this page and business, and answers with links. Knows the current page, the current business and which platforms it can use. Answers only from G1, the help articles, processes and platforms. "I could not find that" leads to the help centre or a support enquiry. | Phase 1 of the brief. Designed in the Yard language through the design skills. |
| **G3** | Process guidance: from the business's stage, level and adopted processes, "what should I do next", the steps of a process, its templates and the platform for each step. | Phase 2 of the brief, built on the journey that is already live. |
| **G4** | Platform discovery: "which tool for this problem", only platforms that are live, with the reason; for a platform the business cannot open yet, how to get it. | Phase 3. |
| **G5** | Dot.Brains as the engine when it serves the business (server, models and pilot list needed); falls back to G2-G4 otherwise. | Phase 4. Needs the Brains server. |
| **G6** | Actions through what exists (start a process, open a template with the business loaded, create a task through Brains' prepare and approve), each confirmed by the person and reported only after the platform confirms. | Phase 5. |
| **G7** | Friction report in the Growth Centre: questions with no answer, pages where people ask most, grouped, no names. | Phase 6. |

## 4. Rules the build keeps

- The guide never names a page, button, process, template or platform that is not in the catalogue, the registry or the database, and says "in development" for a feature that is not available.
- It shows only what the person may open in the current business; the server builds every answer from the person's own permissions.
- It never says something was done unless the platform answered that it was.
- Questions are kept to improve InfoDot only as stated in the Privacy Policy (wording for the owner, as with the digest), without the person's name in any report.
- No new price talk and no "free" (NoFreeWordingTest).

## 5. Decisions for the owner

1. **Engine for the first version:** A, a grounded guide without a language model, Brains later (recommended); B, wait for Brains; or C, an outside model now.
2. **Keeping questions:** keep each question with the page it was asked on, and remove the link to the person after 30 days, for the friction report (recommended); or keep nothing.
3. **Start:** G1 and G2 together as the first build.

## 6. Owner decisions (2026-12-23)

1. Engine: **A**, a grounded guide that answers from InfoDot's own knowledge, with Dot.Brains taking over in G5.
2. Questions: **kept** with the page they were asked on; the link to the person removed after 30 days; Privacy Policy line for the owner's approval.
