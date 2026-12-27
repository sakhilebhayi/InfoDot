# Skills to business: research tracker

Owner brief, 2026-12-26. Someone who already has a skill gets the business around it. The pilot was five trades, to agree the shape. Ten construction trades followed, then ten electrical and technical ones.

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

Status on 27 December 2026. Nothing here is published. Templates load into the review queue, and guides and questions go live only through the official account.

| Industry | Business | Processes | Questions | Status |
|---|---|---|---|---|
| Electrical, cooling and gas | Electrical contracting | 2, of 10 steps each | 4 | Written, fact-checked |
| Networks and information technology | Network installation | 2, of 10 steps each | 4 | Written, fact-checked |
| Security systems | CCTV and access control | 2, of 10 steps each | 4 | Written, fact-checked |
| Motor vehicles | Motor workshop | 2, of 10 steps each | 4 | Written, fact-checked |
| Furniture and making | Furniture making | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Plumbing | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Small building work | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Roofing | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Waterproofing | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Painting | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Tiling and flooring | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Ceilings and drywall | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Paving and landscaping | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Welding, gates and steelwork | 2, of 10 steps each | 4 | Written, fact-checked |
| Building and construction | Aluminium and glass | 2, of 10 steps each | 4 | Written, fact-checked |
| Electrical, cooling and gas | Solar and inverter installation | 2, of 10 steps each | 4 | Written, fact-checked |
| Electrical, cooling and gas | Generator installation, service and repair | 2, of 10 steps each | 4 | Written, fact-checked |
| Electrical, cooling and gas | Air conditioning and refrigeration | 2, of 10 steps each | 4 | Written, fact-checked |
| Electrical, cooling and gas | Appliance repairs | 2, of 10 steps each | 4 | Written, fact-checked |
| Electrical, cooling and gas | Electric motor and pump repairs | 2, of 10 steps each | 4 | Written, fact-checked |
| Electrical, cooling and gas | Automation and control | 2, of 10 steps each | 4 | Written, fact-checked |
| Electrical, cooling and gas | Gas installation | 2, of 10 steps each | 4 | Written, fact-checked |
| Networks and information technology | Phone and computer repairs | 2, of 10 steps each | 4 | Written, fact-checked |
| Networks and information technology | Fibre installation | 2, of 10 steps each | 4 | Written, fact-checked |
| Security systems | Electric fences and gate motors | 2, of 10 steps each | 4 | Written, fact-checked |

## Before publishing

Guides and questions are published by name: the library workflow's `publish` and `questions-publish` modes need their keys in `only` (guides since #736). Never type `all` while trade guides or answers wait for their readers, because it publishes every file, read or not. Processes are published one at a time from the review queue.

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
| All ten construction trades | Construction health and safety practitioner | Work at height, the 7-day notice, digging, hot work, and what applies to someone who works alone |
| All ten construction trades | Registered asbestos contractor or approved inspection authority | Every line on asbestos, including our reading that nothing may be fitted onto it |
| All ten construction trades | The Cape and Boland building councils, or a labour adviser | Who must register, wages and levies |
| All ten construction trades | Attorney | Deposits, guarantees and the answers on disputes |
| Plumbing | Licensed plumber, PIRB or IOPSA | Certificates, geysers and who counts as a trained plumber |
| Plumbing | Water officials of Cape Town, eThekwini and Johannesburg | What the guide says about their by-laws |
| Small building work | Construction attorney | The answer on building under another builder's NHBRC registration |
| Small building work, roofing, welding and steelwork | Structural engineer | Cracks, wall removal, trusses, heavier tiles, balustrades, stairs and carports |
| Roofing, waterproofing | Insurance broker or financial services adviser | Storm damage claims, torch-on work and water damage |
| Painting, tiling and flooring | Occupational hygienist or approved inspection authority | Lead, silica dust and noise |
| Painting | Sectional title specialist or managing agent | The answer on painting a complex |
| Ceilings and drywall | Fire engineer or building control officer | The section on fire and the answer on signing off |
| Paving and landscaping | Civil engineer; registered pest control operator | Retaining walls, stormwater and sunken paving; paid spraying |
| Welding and steelwork | Welding inspector or pressure equipment inspection authority; the metal industries council (MEIBC); PSIRA | Refused work and welder tests; who must register and pay; gates and access control |
| Aluminium and glass | Competent person in glazing (SAGGA or AAAMSA) | Safety glass, thickness and certificates |
| Each construction trade | Someone who does that work | Example prices, speeds, quantities and the order of the steps |
| Solar, generators | Master installation electrician with solar and generator work, or the Department of Employment and Labour | Who may do, control and sign the work, and where a generator ends and the installation begins |
| Solar | Registered asbestos contractor; construction health and safety practitioner | The answer on asbestos roofs; roof work |
| Solar, generators, air conditioning, motors | Attorney | Warranties, performance promises, spoiled stock and repairs that fail again |
| Generators, air conditioning, appliances, motors, automation, phones | The electrical (NBCEI) and metal industries (MEIBC) bargaining councils, or a labour adviser | Which council covers the workers, in each province |
| Air conditioning, appliances | SARACCA or a registered refrigeration practitioner | Categories, fees, certificates and work on household fridges |
| Air conditioning | Insurance broker | Cover for a customer's stock and goods |
| Appliances, phones | Attorney; police second-hand goods officer | Uncollected goods, used parts, stolen phones and who registers as a dealer |
| Motors | Certified repairer of explosion-protected equipment; experienced rewinder | The answer on explosion-protected motors; rewind or replace, and test records |
| Automation | ECSA or a registered control engineer; machine safety specialist; copyright attorney | Who must register; safety changes and remote access; who owns a program |
| Gas | SAQCC Gas or LPGSA, with a commercial gas installer; municipal fire officer | Categories, helpers, the appliance list, tenants and restaurants; cylinder limits |
| Phones | Fire service or battery specialist; information privacy adviser | Damaged batteries; customers' data |
| Fibre | ICASA or a telecoms attorney; construction attorney; construction health and safety practitioner; the civil engineering council (BCCEI) | Licence and wayleave; late payment and damage claims; trenches and poles; wages |
| Electric fences and gate motors | Registered electric fence system installer; PSIRA; attorney | Certificates and other people's fences; whether fences and gate motors need PSIRA registration; injuries from a gate |
| Each electrical and technical trade | Someone who does that work | Example prices, speeds, quantities and the order of the steps |

## Dates to watch

| When | What |
|---|---|
| After December 2026 | Registration period for direct marketers ends (every guide) |
| 30 December 2026 | Last enrolment for the older plumber certificate, SAQA 91782 |
| 4 January 2027 | SABS store reopens: remove the closing dates in the aluminium guide and its starting process, and in the solar guide |
| 11 January 2027 | Cape building council reopens: ask for the wage table from 1 November 2026 |
| 28 February 2027 | Electrical bargaining council wages |
| 1 March 2027 | National minimum wage usually changes |
| 31 March 2027 | PSIRA fees (cameras, electric fences); ICASA fees (networks, fibre); Cape furniture agreement (last full pay week) |
| May 2027 | Furniture council wages and levies |
| 9 May 2027 | SAQA recognition of PIRB |
| About 17 May 2027 | Metal industries council: administration, dispute, pension and provident agreements |
| 30 June 2027 | KwaZulu-Natal furniture agreement |
| 30 June 2027 | Metal industries council main agreement |
| 1 July 2027 | Cape Town water tariffs |
| 1 July 2027 | Johannesburg Roads Agency wayleave fees |
| 31 August 2027 | Motor industry wages |
| 1 September 2027 | Civil engineering council (BCCEI) wages |
| 1 November 2027 | Cape building council wages |
| 31 December 2027 | Registration of the electrician and cabler qualifications |
| 31 December 2027 | Registration of the bricklayer and welder qualifications |
| 31 December 2027 | Registration of the solar technician, diesel mechanic, air conditioning mechanic, motor winding, automation and phone and computer qualifications: check each guide |
| 30 April 2028 | Furniture Bargaining Council agreement |
| 30 June 2028 | Registration of the ceiling and waterproofing certificates |
| 31 August 2028 | Motor industry main agreement |
| 31 August 2028 | Civil engineering council (BCCEI) agreements |
| 31 October 2028 | Cape building council agreement |
| 31 December 2028 | Boland building council agreement |
| 28 February 2029 | Electrical bargaining council main agreement |
| 13 March 2029 | Last day to apply for ECSA registration under the March 2026 rules |
| Every 31 December | Plumbers' registration in eThekwini |
| Any time | Changes to the Pressure Equipment Regulations for plumbers, new lead and chemical regulations, the start of the housing Act (Act 25 of 2024), water restrictions |
| Any time | Changeover date for the 2026 electrical standard, final Construction Regulations, asking prices, funders' limits |
| Any time | Eskom's fee waiver, municipal solar rules after NERSA's of 27 November 2026, SARACCA's fee and form, a start date for section 28 of the Climate Change Act, ECSA's enforcement rules, the second-hand goods bill, ICASA's deployment rules, a new edition of the gas or fence standard |
