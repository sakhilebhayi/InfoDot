# Skills to business: research tracker

Owner brief, 2026-12-26. Someone who already has a skill gets the business around it. This is the pilot: five trades, to agree the shape before more are written.

## What each trade gets

| Part | Where it is |
|---|---|
| A full guide, with the rules, prices, five levels and sources | `database/knowledge/trades/` |
| A process for starting the business, up to the first paying customers | `database/processes/industry_trade_*.php`, `starting-...` |
| A process for running one job after another, from enquiry to repeat work | same file, `running-...` |
| Questions with answers | `database/knowledge-questions/trades/` |
| An entry in the skills catalogue: what the person can do, the equipment and the problems they solve | `database/skills/catalogue.php` |

All of it belongs to the official InfoDot account.

## How it fits what InfoDot already has

- The industry of each process is set in `database/processes/trade_areas.php`. The process library lists trades by industry in their own section, which shows only once one is published.
- Trade processes have no journey level and are not in `config/departments.php`, so they are never suggested to a business in another field. Once a business adopts one, starting goes to
  the leadership department and running to operations (`IndustryLibrary::departmentOf()`).
- Registering, tax, hiring, stock, complaints and similar work stay in the general processes. The trades link to them.
- The five levels in a guide are reached by readiness, such as "every job has a signed quote". No turnover figure decides a level. Steps carry the usual Essential, Structured and Advanced marks.
- `SkillCatalogue::find()` turns "I know how to install CCTV cameras" into a business, and `/skills` ("What do you know how to do?") is the page that uses it. A business appears there only once
  its starting process is published and its guide is public (`SkillFinder`). Creative businesses are found by the title of their process and the tags of their guide.

## Rules for writing

- Every requirement is under one label: required by law, professional registration, recommended, optional or good practice.
- Restricted work starts with the person's own registration. Without it, the route is work under someone who is registered, or getting qualified. The content never explains how to do restricted work.
- Prices are published South African ones with their source and date. Otherwise the method is given, with an example marked as an example.
- One writer drafts, and a second reader opens every source, redoes the sums and corrects. What cannot be settled is said in the text, with whom to ask.

## Tracker

Status on 26 December 2026. Nothing here is published. Templates load into the review queue, and guides and questions go live only through the official account.

| Industry | Business | Processes | Questions | Status |
|---|---|---|---|---|
| Electrical | Electrical contracting | 2, of 10 steps each | 4 | Written, fact-checked |
| Networks and information technology | Network installation | 2, of 10 steps each | 4 | Written, fact-checked |
| Security systems | CCTV and access control | 2, of 10 steps each | 4 | Written, fact-checked |
| Motor vehicles | Motor workshop | 2, of 10 steps each | 4 | Written, fact-checked |
| Furniture and making | Furniture making | 2, of 10 steps each | 4 | Written, fact-checked |

## Before publishing

Every reader also reads that trade's entry in `database/skills/catalogue.php`: the skills page shows its registration notice, the work it lists and the problems.

| Business | Who should read it | What |
|---|---|---|
| Electrical contracting | Master installation electrician | The rules in the guide, steps 2, 6 and 7 of running jobs, the answer on certifying other people's work |
| Electrical contracting | Attorney | The answer on holding back a certificate |
| Electrical contracting | The electrical bargaining council | The answer on employing an assistant |
| Network installation | Attorney | The answer on switching off a network |
| Network installation | Working cabler, and a safety practitioner | Both processes; heights and building sites |
| CCTV and access control | Attorney | The answer on burglary and the contract section |
| CCTV and access control | PSIRA or a registered installer | Which course an installer needs, registering in your own name, returns |
| Motor workshop | Attorney | Keeping a car until the bill is paid, storage, and the two warranty rules on parts |
| Motor workshop | Motor industry bargaining council (MIBCO) | What a workshop registers for and pays, with and without staff |
| Motor workshop | SAQCC Gas or the Department of Employment and Labour, and a pressure equipment inspector | Air-conditioning work; compressor tanks |
| Furniture making | Labour or bargaining council practitioner | What an owner with no staff must register for and pay |
| Furniture making | Consumer attorney, and a safety practitioner | Deposits and cancelled orders; dust, noise and spraying |

## Dates to watch

| When | What |
|---|---|
| After December 2026 | Registration period for direct marketers ends (every guide) |
| 28 February 2027 | Electrical bargaining council wages |
| 1 March 2027 | National minimum wage usually changes |
| 31 March 2027 | PSIRA fees; ICASA fees; Cape furniture agreement (last full pay week) |
| May 2027 | Furniture council wages and levies |
| 30 June 2027 | KwaZulu-Natal furniture agreement |
| 31 August 2027 | Motor industry wages |
| 31 December 2027 | Registration of the electrician and cabler qualifications |
| 30 April 2028 | Furniture Bargaining Council agreement |
| 31 August 2028 | Motor industry main agreement |
| Any time | Changeover date for the 2026 electrical standard, final Construction Regulations, asking prices, funders' limits |
