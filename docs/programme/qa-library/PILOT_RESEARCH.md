# Public questions library: pilot research log

Brief: `~/Dot/briefs/INFODOT_PUBLIC_QA_LIBRARY.md` (owner, 2026-12-13). Pilot: 36 questions for people starting a business, researched on 2026-12-13 by four research passes (ideas and viability, planning and money, registering in South Africa, first customers).

Method: each question needed evidence that people ask it (or is marked as a core question with no direct evidence found); answers are original and written from official sources first (CIPC, SARS, SEDFA, the Competition Commission, national and municipal government), then established foreign government guidance (sba.gov, business.gov.au, Business Queensland, nibusinessinfo) for general practice only. Every cited link was fetched and returned HTTP 200 on 2026-12-13 (85 links, re-checked after writing). Fees and thresholds appear only where confirmed on the official page that day, marked "at the time of writing". Sixteen answers are marked for a specialist to check; fifteen are labelled South Africa.

Per question: the demand evidence, the sources checked and any dropped, and notes for the owner.

# Log a1: business ideas and viability (starting). Written 2026-12-13.
General note: searches for Reddit and forum threads on these questions surfaced no actual threads (only articles about them), so demand evidence below is official or business-support guidance pages written for exactly these questions. All "200" results below are from a final re-check of the exact cited URLs with curl -sL; each page's content was also read with a fetch.

### how-to-come-up-with-a-business-idea
Demand evidence: https://www.business.qld.gov.au/starting-business/starting-buying/planning/explore-research-idea (government page written to answer where ideas come from and how to explore one); no forum thread found
Sources checked: https://www.business.qld.gov.au/starting-business/starting-buying/planning/explore-research-idea 200
Dropped: https://www.sedfa.org.za/ (loads 200, but the answer did not end up using it); https://www.gov.uk/set-up-business/check-your-business-idea (200, but the page is about legal structure, not checking an idea)
Notes: General answer; the source mainly backs the "look at your situation / check who has tried it" points. The rest is standard practice in plain words. Links the pyramid-scheme solution because recruitment schemes are often sold to people looking for ideas. The answer makes no claim about their legality; the linked solution covers that. The QLD page says it was last reviewed in October 2022.

### how-to-know-if-a-business-idea-is-viable
Demand evidence: https://www.business.qld.gov.au/starting-business/starting-buying/planning/explore-research-idea (government viability-review questions: is there a market, cost to start, time and resources)
Sources checked: https://www.sba.gov/business-guide/plan-your-business/calculate-your-startup-costs 200 | https://www.sba.gov/business-guide/plan-your-business/market-research-competitive-analysis 200 | https://www.business.qld.gov.au/starting-business/starting-buying/planning/explore-research-idea 200
Notes: Acts as the overview checklist; Q3, Q4 and Q5 hold the detail. The 300 and 40 bottles in the example are made up for illustration, not statistics. Links break-even and one-page plan solutions instead of repeating them.

### how-to-research-your-market-before-starting
Demand evidence: https://www.sba.gov/business-guide/plan-your-business/market-research-competitive-analysis (official guide page on this exact question)
Sources checked: https://www.sba.gov/business-guide/plan-your-business/market-research-competitive-analysis 200 | https://www.business.qld.gov.au/running-business/marketing-sales/market-customer-research/plan-conduct 200
Dropped: https://www.statssa.gov.za (returns 200, but the site sits behind a bot wall and no content could be read, so it is not cited. Statistics South Africa is named in the text as a data source, without a link and without any figures.)
Notes: No figures used.

### how-to-find-competitors-and-what-they-charge
Demand evidence: https://www.business.qld.gov.au/starting-business/starting-buying/planning/explore-research-idea (government advice to collect competitor price lists and buy from them)
Sources checked: https://www.sba.gov/business-guide/plan-your-business/market-research-competitive-analysis 200 | https://www.business.qld.gov.au/starting-business/starting-buying/planning/explore-research-idea 200 | https://www.business.qld.gov.au/running-business/marketing-sales/market-customer-research/plan-conduct 200 | https://www.compcom.co.za/cartels/ 200
Notes: specialist_review yes only because of the one competition-law paragraph: the Competition Commission page defines cartels as competitors agreeing to fix prices or divide markets and says the Competition Act s4(1)(b) prohibits it. The answer stays General: the SA rule is labelled as South African, and other countries are said to have similar rules. The owner could remove that paragraph and set specialist_review to no.

### how-to-test-a-business-idea-before-spending-money
Demand evidence: https://www.business.qld.gov.au/starting-business/starting-buying/planning/explore-research-idea (government page on testing demand cheaply before starting)
Sources checked: https://www.business.qld.gov.au/starting-business/starting-buying/planning/explore-research-idea 200 | https://www.sba.gov/business-guide/plan-your-business/market-research-competitive-analysis 200
Notes: The "money is the strongest proof" and pre-order advice is standard practice; no source states it in those exact terms. The car-wash example says the trader has the site owner's permission. A real trader might also need municipal permission, which the answer does not cover.

### how-to-start-a-business-with-very-little-money
Demand evidence: https://www.sba.gov/business-guide/plan-your-business/fund-your-business (official page on self-funding / bootstrapping); no direct SA forum evidence found
Sources checked: https://www.sba.gov/business-guide/plan-your-business/fund-your-business 200 | https://www.sba.gov/business-guide/plan-your-business/calculate-your-startup-costs 200
Notes: The "about ten percent" contingency is credited to the SBA, which says "say 10%". Its 401(k) and SBA loan content was not carried over. No SA funding programmes are listed: the answer links funding-for-south-african-small-businesses instead, plus the pyramid-scheme solution for "joining fee" warnings. The text avoids the word "free" and every word containing it.

### starting-a-business-while-employed-south-africa
Demand evidence: https://businesstech.co.za/news/business/551318/middle-class-south-africans-are-turning-to-side-hustles-heres-what-the-law-says/ (SA coverage of employees asking whether side hustles are allowed)
Sources checked: https://businesstech.co.za/news/business/551318/middle-class-south-africans-are-turning-to-side-hustles-heres-what-the-law-says/ 200 | https://businesstech.co.za/news/business-opinion/556734/what-the-law-says-about-moonlighting-in-south-africa/ 200 | https://werksmans.com/the-downside-to-a-side-hustle-moonlighting-conflicts-of-interest-and-the-law/ 200 | https://www.sars.gov.za/types-of-tax/provisional-tax/ 200 | https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/social-media-influencers-and-content-creators/ 200
Dropped: https://www.sars.gov.za/individuals/income/ (200, but it covers several salaries and pensions, not business income); polity.org.za moonlighting article (403); cliffedekkerhofmeyr.com side hustles alert (403); saflii.org Vilakazi judgment and lawlibrary.org.za restraint judgment (403 to automated fetch, not verified); mondaq article (redirects to legal500, not fetched)
Notes: specialist_review yes (employment law and tax).
- Moonlighting law: the case law is unsettled. The January 2022 BusinessTech piece (Cliffe Dekker Hofmeyr commentary) reports a Labour Appeal Court view that moonlighting is prohibited only where a known rule says so. The later cases point the other way: the LAC dried-meat case (BusinessTech 556734, Webber Wentzel) and Vilakazi v CCMA (Labour Court, 2023; Werksmans) stress a duty to disclose even with no written rule. The answer therefore tells every reader to disclose in writing before starting, with no exception for businesses they judge to be non-competing, and does not state a firm legal rule. A labour lawyer should confirm the wording.
- Restraint of trade: described only in plain terms (what the clause usually does), with advice to read it and get advice. No legal test for enforceability is stated, because no source on it loaded.
- Tax: the answer states that business income goes on the ITR12 with salary and usually means registering for provisional tax in two instalments (SARS influencer page: "you will need to register for provisional tax", IRP6 by 31 Aug and end Feb), and that records are kept for at least five years. No SARS thresholds are given: the R30 000 exclusion on the provisional tax page does not apply to people with business income, so it is left out.

### starting-a-business-alone-or-with-a-partner
Demand evidence: no direct evidence found (searches returned many articles on going into business with a friend, mostly from sites that sell services, but no official FAQ). Included as a core starting-stage question.
Sources checked: https://www.sba.gov/business-guide/launch-your-business/choose-business-structure 200
Dropped: https://www.gov.uk/set-up-business-partnership (200, but it is UK law and does not mention partnership agreements); nerdwallet.com friend article (200; commercial site, not cited)
Notes: specialist_review yes because of the paragraph on legal structure and personal liability. The SBA page backs the point that general partnerships carry unlimited personal liability and that a written partnership agreement is widely recommended. These are US rules, so the answer says only "in some structures" and "check the options in your country". The answer is thin on sources (one), because the core advice is judgement and practice, not facts. Links the founders' agreement, legal structure and partnership processes.

### how-to-turn-a-skill-or-hobby-into-a-business
Demand evidence: https://www.uschamber.com/co/start/startup/turn-your-hobby-into-small-business (business body article on this exact question); no forum thread found
Sources checked: https://www.uschamber.com/co/start/startup/turn-your-hobby-into-small-business 200 | https://www.business.qld.gov.au/starting-business/starting-buying/planning/explore-research-idea 200
Notes: The US Chamber article's "16% more likely" statistic was not used. The tax line is kept general ("in most countries ... check your tax authority's rules") so SA rules are not presented as universal. Shopify, Oberlo and Payhip pages were found but not used, because they sell the tools they recommend.

# Log a2: planning and money for a new business (audience: starting)

All link checks: curl -sL with a browser user agent on 2026-12-13, HTTP status after redirects, plus a content read (WebFetch, or local PDF text extraction for the SARS guide and NCR release). The sba.gov business-guide URLs now redirect to https://www.sba.gov/counseling/plan-your-business/ (one page with anchors), so that final URL is the one cited.

### how-do-i-write-a-business-plan
Demand evidence: https://www.gov.uk/write-business-plan 200 (government guide built for this exact question); https://www.standardbank.co.za/southafrica/business/bizconnect/business-resources/business-planner/step-16 200 (SA bank's step-by-step business planner aimed at starting owners)
Sources checked: https://www.sba.gov/counseling/plan-your-business/ 200 (traditional vs lean one-page plan) | https://www.gov.uk/write-business-plan 200 (what a plan is for and covers) | https://business.gov.au/planning/business-plans/develop-your-business-plan 200 (finances: money you have, need, expect to earn; review regularly)
Dropped: https://www.score.org/resource/business-plan-template-startup-business (403 to automated fetch)
Notes: Kept brief and linked one-page-business-plan, which covers the nine blocks and monthly review in depth. No figures used. Did not repeat the solution's study statistics.

### what-do-i-need-in-place-before-i-start-a-business
Demand evidence: https://www.gov.za/faq/finance-business/where-do-i-get-assistance-establish-small-business 200 (SA government FAQ: "Where do I get assistance to establish a small business?"); https://business.gov.au/planning/new-businesses/are-you-ready-to-start-a-business 200 (government readiness checklist for the same question)
Sources checked: https://business.gov.au/planning/new-businesses/are-you-ready-to-start-a-business 200 (savings or other income; stable salary may take time; skills list) | https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/ 200 (sole proprietor taxed on profits in individual capacity; companies register with CIPC and for income tax) | https://www.bizportal.gov.za/ 200 (CIPC BizPortal: company registration with tax registration and business bank account) | https://www.sedfa.org.za 200 (merged agency offering business support)
Dropped: https://www.seda.org.za (no response; Seda now part of SEDFA) | https://www.dsbd.gov.za (500) | https://www.cipc.co.za/companies/ (404)
Notes: specialist_review yes because it touches registration and licences. SEDFA is now cited in the answer as a source of coaching and support. Fully named on its own site as Small Enterprise Development and Finance Agency (the existing funding solution writes Small Enterprise Development Finance Agency). Left out BizPortal fees on purpose (they change). Linked register-your-business-properly for the full registration chain rather than repeating it. The gov.za FAQ is used only as demand evidence: it still names SEDA and sefa, which merged into SEDFA on 1 October 2024 (per sedfa.org.za).

### how-much-money-do-i-need-to-start-my-business
Demand evidence: https://smesouthafrica.co.za/how-to-calculate-your-start-up-costs-before-applying-for-funding/ 200 (SA small-business site article on this exact question)
Sources checked: https://www.sba.gov/counseling/plan-your-business/ 200 (one-time vs monthly costs; cushion of about 10%) | https://business.gov.au/planning/new-businesses/calculate-the-start-up-costs-of-your-business 200 (definition; "cover 6 months or more" of running costs) | https://business.gov.au/planning/new-businesses/are-you-ready-to-start-a-business 200
Notes: The six-month and 10% figures are attributed to the agency that suggests them, not stated as rules. The R12 000 / R3 000 / R26 400 amounts are only in the Example, made up for illustration (owner to confirm this reading of "never invented"). Did not use the R200 or R125 figures that appeared in search summaries.

### how-do-i-make-a-budget-for-a-new-business
Demand evidence: https://business.gov.au/finance/financial-tools-and-templates/create-a-budget 200 (government page built for this question, with template). No forum thread found.
Sources checked: https://business.gov.au/finance/financial-tools-and-templates/create-a-budget 200 (fixed and variable costs, income estimate, compare actuals monthly, mid-year review) | https://business.gov.au/guide/guide-to-managing-cash-flow 200 (budget plans future costs; compare estimated with actual) | https://www.sba.gov/counseling/plan-your-business/ 200
Notes: Linked rolling-cash-flow-forecast for the cash side; did not repeat it.

### where-can-i-get-money-to-start-a-business-in-south-africa
Demand evidence: https://www.gov.za/faq/finance-business/where-do-i-get-assistance-establish-small-business 200 (SA government FAQ on help and finance for a new small business); https://www.standardbank.co.za/southafrica/business/bizconnect/business-resources/business-planner/step-16 200 (bank planner step on start-up funding options)
Sources checked: https://www.sedfa.org.za 200 (formed 1 Oct 2024 from sefa, Seda and CBDA; loans and business support) | https://www.nefcorp.co.za/products-services/funding-criteria/ 200 (criteria incl. 50.1% black ownership) | https://www.ncr.org.za/documents/Media%20Release%20-%20Fake%20CPs%20and%20Upfront%20Payment.pdf 200 (NCR April 2020: upfront payment for a loan is unlawful under the NCA; scammers use real lenders' details) | https://www.sba.gov/counseling/plan-your-business/ 200 (general funding types)
Dropped: https://www.sedfa.org.za/products-and-services/ (404) | https://www.entrepreneur.com/en-za/finance/seed-capital-funding-for-south-african-start-up-businesses/327560 (404) | gov.za FAQ removed from Sources because it still lists SEDA and sefa as separate agencies (kept as demand evidence)
Notes: specialist_review yes as instructed. Named only SEDFA and NEF (both fetched); no programme names, amounts or windows. Added the disclaimer line because the answer cites the National Credit Act. "National Empowerment Fund" is a proper name; it trips a banned-word lint for "empower", which I could not avoid without dropping the funder.

### how-do-i-price-my-product-or-service-when-starting
Demand evidence: https://www.startupgrind.com/forum/founder-networking-16179/topic/how-should-a-small-startup-price-its-first-service-package-1241/ 200 (founder forum thread asking how to price a first service package)
Sources checked: https://business.gov.au/products-and-services/choose-a-pricing-strategy 200 (cost-plus, going rate, value; price must cover costs; hourly rate for services; review yearly) | https://www.sba.gov/counseling/plan-your-business/ 200 (break-even formula)
Dropped: https://community.hubspot.com/t/service-pricing/141012 (403)
Notes: Kept short and linked pricing-products-and-services and break-even-and-margins. No VAT content (covered by the solution).

### how-much-should-i-pay-myself-from-my-business
Demand evidence: https://taxfaculty.ac.za/faq/general_faqs/solution/1370 200 (SA tax-education FAQ: a sole proprietor asking about paying himself a salary); https://www.cnbc.com/2022/10/20/how-much-small-business-owners-should-pay-themselves.html 200 (fetched: press article on owners who underpay or do not pay themselves, and how to set take-home pay)
Sources checked: https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/ 200 (sole proprietor taxed on profits in individual capacity) | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200 (Tax Guide for Small Businesses 2025/2026: sole proprietor receives the entire profit and pays tax on it personally; company pays its own tax and withholds dividends tax on dividends; employers deduct PAYE from remuneration) | https://www.sars.gov.za/types-of-tax/pay-as-you-earn/ 200 (employers deduct employees' tax from remuneration) | https://business.gov.au/planning/new-businesses/are-you-ready-to-start-a-business 200 (stable salary may take time; savings)
Notes: specialist_review yes. The statement that drawings are not a separate salary for tax rests on SARS saying the sole proprietor is taxed on the whole profit; the explicit "drawings are not remuneration" wording comes from the Tax Faculty FAQ (not SARS, based on the 2020 tax year), which I used only as demand evidence. Did not say how directors' salaries are taxed in detail or give the dividends tax rate; the answer sends company owners to an accountant. Example rand amounts are illustrative only.

### how-do-i-keep-my-personal-and-business-money-apart
Demand evidence: https://www.taxtim.com/za/answers/are-south-african-bank-expenses-a-legitimate-business-expense/ 200 (SA sole proprietor asking about running the business through a separate account); https://www.justmoney.co.za/articles/does-your-business-need-a-business-bank-account 200 (fetched: SA article titled "Does your business need a business bank account?")
Sources checked: https://www.sars.gov.za/client-segments/record-keeping/ 200 (orderly, safe records; five years from submission in most cases; longer in audits or disputes) | https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/ 200 | https://www.bizportal.gov.za/ 200 (business bank account during registration)
Notes: specialist_review yes (tax record keeping). Linked separate-business-and-personal-money; kept to the short version. Avoided foreign rules (SBA's "limited liability protection" claim and Australia's "companies must have a separate account" are not used).

### how-do-i-set-goals-for-my-first-year-in-business
Demand evidence: no direct evidence found. Included as a core question for this stage.
Sources checked: https://business.gov.au/guide/growing 200 (SMART goals; actions, people and resources per goal) | https://business.gov.au/guide/guide-to-managing-cash-flow 200 (check results against goals set at the start of the year) | https://business.gov.au/finance/financial-tools-and-templates/create-a-budget 200 (set clear goals before budgeting)
Dropped: https://www.score.org/resource/blog-post/how-set-smart-goals-your-small-business (403) | https://www.bankrate.com/small-business/successful-small-business-milestones (405)
Notes: Example goal numbers (40 customers, 60 clients, month six, month eight) are illustrative only.

### General notes for this batch
Solutions were read read-only from the InfoDot worktree (database/knowledge/) to avoid repeating them; nothing there was changed.
The SARS small-business tax guide PDF and the NCR release were read by extracting their text locally with macOS PDFKit.
Helper files (lint script, PDF text extractor, extracted text) were kept in the session scratchpad outside qa-pilot and removed at the end.

### how-to-register-a-company-in-south-africa
Demand evidence: https://www.cipc.co.za/?page_id=4160 (CIPC keeps a standing FAQ on company registration through e-Services, proof of identity and foreign directors); https://www.bizportal.gov.za/ (government registration portal built around this question)
Sources checked: https://www.cipc.co.za/ 200 | https://www.cipc.co.za/?page_id=1148 200 | https://www.cipc.co.za/?page_id=4160 200 | https://www.cipc.co.za/?page_id=16055 200 | https://www.bizportal.gov.za/ 200 | https://www.sars.gov.za/small-business-leaflet-english-2026_updated-2-april-2026 200
Dropped: https://www.bizportal.gov.za/files/company_reg_guide.pdf (200 but image-only PDF, could not read; third-party summaries say it dates from 2021)
Notes: Fees R125 / R175 (BizPortal) and R50 name reservation confirmed on cipc.co.za and bizportal.gov.za on 2026-12-13, stated "at the time of writing". BizPortal's "register in 1 day" claim left out (marketing banner, not a service standard). Beneficial ownership 10 business days confirmed on CIPC BO page; the "more than 5%" threshold was NOT confirmed on a CIPC page, so left out. specialist_review yes: company law.

### sole-proprietor-or-private-company
Demand evidence: https://personal.nedbank.co.za/learn/blog/sole-proprietorships-close-corporations-and-partnerships.html (bank learning article answering "which small-business structure suits you best"); SARS publishes dedicated sole proprietorship and private company pages for the same choice. No Reddit or forum thread surfaced in search.
Sources checked: https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/sole-proprietorship/ 200 | https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/private-companies/ 200 | https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/ 200 | https://www.sars.gov.za/small-business-leaflet-english-2026_updated-2-april-2026 200 | https://www.cipc.co.za/?page_id=1148 200
Dropped: none
Notes: No tax rates stated. SARS sources disagree: the 2026 leaflet says companies pay a flat 28%, while the existing InfoDot SARS solution says 27%. Rather than pick one, the answer tells the reader to have a practitioner compare. The SARS structure pages are dated 2021 but describe liability in general terms. "Personal surety" point is general knowledge, not sourced. specialist_review yes: legal and tax.

### documents-needed-to-start-a-business-in-south-africa
Demand evidence: https://www.standardbank.co.za/southafrica/business/products-and-services/bank-with-us/business-bank-accounts/frequently-asked-questions (bank FAQ on which documents new businesses need); no direct forum evidence found.
Sources checked: https://www.sars.gov.za/small-business-leaflet-english-2026_updated-2-april-2026 200 | https://www.cipc.co.za/?page_id=4160 200 | https://www.cipc.co.za/?page_id=16055 200 | https://www.absa.co.za/business/bank-my-business/business-evolve-accounts/bizstart-account 200 | https://source.acts.co.za/businesses-act-1991/schedule_1_businesses_in_respect_of_which_a_licence_is_required.php 200 | https://www.capetown.gov.za/Work%20and%20business/Doing-business-in-the-City/Register-your-business-premises/Home-based-business 200
Dropped: none
Notes: "Some municipalities ask for proof of tax compliance and an owner's letter" relies on the existing InfoDot spaza solution (City of Ekurhuleni list, read 2026-12-02), not re-read by me. Possible overlap with another writer's entry what-do-i-need-in-place-before-i-start-a-business; the owner may want to merge or cross-link. specialist_review yes: legal and licensing.

### how-to-open-a-business-bank-account
Demand evidence: https://www.standardbank.co.za/southafrica/business/products-and-services/bank-with-us/business-bank-accounts/frequently-asked-questions (FAQ on documents, proof of address, CIPC papers); https://personal.nedbank.co.za/learn/blog/getting-a-business-account-for-your-business.html (bank article answering "do you need a business bank account")
Sources checked: https://www.standardbank.co.za/southafrica/business/products-and-services/ways-to-bank/know-your-customer/kyc-required-documents 200 | https://www.standardbank.co.za/southafrica/business/products-and-services/bank-with-us/business-bank-accounts/frequently-asked-questions 200 | https://www.absa.co.za/business/bank-my-business/business-evolve-accounts/bizstart-account 200 | https://personal.nedbank.co.za/learn/blog/getting-a-business-account-for-your-business.html 200 | https://www.bizportal.gov.za/ 200
Dropped: https://www.online.fnb.co.za/business-banking/cipc+bee/cipc.html (200 but no document list on the page)
Notes: Bank pages used only for what documents they ask for, each named as that bank's list. No bank fees stated. FICA not named because no FIC source was read. The Nedbank article mentions "CK2", which is an old close corporation form, so only its director-ID point is used. specialist_review no: banking practice, not law. Disclaimer not added because the subject is not legal, tax, accounting or employment.

### do-i-need-to-register-my-business-with-sars
Demand evidence: https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/ (SARS small business pages and leaflet answer "when do you register for tax"); no forum thread surfaced in search.
Sources checked: https://www.sars.gov.za/small-business-leaflet-english-2026_updated-2-april-2026 200 | https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/registering/ 200 | https://www.sars.gov.za/types-of-tax/value-added-tax/register-for-vat/ 200 | https://www.sars.gov.za/types-of-tax/turnover-tax/ 200 | https://www.sars.gov.za/types-of-tax/pay-as-you-earn/registering/ 200
Dropped: https://www.gov.za/services/services-residents/world-work/tax/register-taxpayer (200 but outdated: says individuals must register in person at a branch, which conflicts with SARS's 2026 leaflet on eFiling and MobiApp registration)
Notes: No deadline is given for a sole proprietor's income tax registration. Sources conflict: gov.za says 60 days from first income, the existing InfoDot solution says 21 business days, and no SARS page I read states either. Needs a specialist to confirm. VAT R2.3 million and 21 business days confirmed on the SARS Register for VAT page (updated 08/10/2026), stated "at the time of writing". SARS notes the voluntary registration regulation has not yet been updated, so the R120 000 voluntary figure is left out. The employer 21 business days and its exception were confirmed on the SARS PAYE registering page. specialist_review yes: tax.

### do-i-need-a-licence-or-permit-before-trading
Demand evidence: https://www.capetown.gov.za/Media-and-news/Running%20a%20business%20from%20home%20%E2%80%93%20the%20City%20advises%20how (City answering residents about what needs approval); no forum thread found.
Sources checked: https://source.acts.co.za/businesses-act-1991/schedule_1_businesses_in_respect_of_which_a_licence_is_required.php 200 | https://www.capetown.gov.za/Work%20and%20business/Doing-business-in-the-City/Register-your-business-premises/Home-based-business 200 | https://pmg.org.za/bill/1299/ 200
Dropped: https://www.gov.za/sites/default/files/gcis_document/201505/act-71-1991.pdf (200 but scanned PDF, could not read to confirm content) | https://www.saflii.org/za/legis/consol_act/ba1991138/ (403) | https://lawlibrary.org.za/akn/za/act/1991/71/eng@1998-01-16 (403) | https://www.gov.za/documents/businesses-act (404)
Notes: The Act's text comes from acts.co.za, a commercial legal publisher, because the official copies could not be read. The owner may prefer to swap in a gov.za or SAFLII link after checking it by hand. Business Licensing Bill: PMG lists only a draft (26 Sep 2025, no events). News reports conflict on a May 2026 withdrawal and revision, so the answer only says it "had not become law" at the time of writing. Needs a specialist to confirm. The Cape Town page says businesses occupying a physical space "require a business licence", which is broader than Schedule 1; I followed the Act and told readers to ask their municipality. Regulated trades (liquor, financial advice, lending, building) are named as examples without detail. specialist_review yes: licences.

### how-to-choose-and-reserve-a-business-name
Demand evidence: https://www.cipc.co.za/?page_id=10102 (CIPC's dedicated name-reservation page and step-by-step guide); no forum thread found.
Sources checked: https://www.cipc.co.za/?page_id=10102 200 | https://www.cipc.co.za/ 200 | https://www.cipc.co.za/?page_id=149 200 | https://www.sars.gov.za/small-business-leaflet-english-2026_updated-2-april-2026 200 | https://www.bizportal.gov.za/ 200
Dropped: none
Notes: R50 per application, 1 to 4 names, 6 months, CoR9.4 confirmation, and the R30 extension of 60 business days in the final month were all confirmed on CIPC on 2026-12-13 and stated "at the time of writing" where they are fees. CIPC calls its trade mark search a no-charge search; that wording was not used because of the wording rule. I could not confirm on a CIPC page that "a company name gives no proprietary rights", so it is worded as a general point with a link to the protect-your-brand solution. The "Zanelocks" example name is made up. specialist_review yes: company and trade mark law.

### records-a-new-business-should-keep-from-day-one
Demand evidence: https://www.sars.gov.za/faq/faq-for-how-long-am-i-expected-to-keep-the-supporting-documents/ (SARS FAQ on how long to keep documents)
Sources checked: https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/record-keeping/ 200 | https://www.sars.gov.za/faq/faq-for-how-long-am-i-expected-to-keep-the-supporting-documents/ 200 | https://www.sars.gov.za/faq/faq-what-records-should-be-kept-by-a-micro-business-registered-for-turnover-tax/ 200 | https://www.sars.gov.za/small-business-leaflet-english-2026_updated-2-april-2026 200
Dropped: none
Notes: Kept short and linked to the two existing record-keeping solutions. Employment-record retention periods are left out because they were not verified on a Labour source. Possible overlap with another writer's entry how-do-i-keep-my-personal-and-business-money-apart. specialist_review yes: tax and accounting.

### can-i-run-a-business-from-home
Demand evidence: https://www.capetown.gov.za/Media-and-news/Running%20a%20business%20from%20home%20%E2%80%93%20the%20City%20advises%20how (City release written in answer to residents asking this question)
Sources checked: https://www.capetown.gov.za/Work%20and%20business/Doing-business-in-the-City/Register-your-business-premises/Home-based-business 200 | https://www.capetown.gov.za/Media-and-news/Running%20a%20business%20from%20home%20%E2%80%93%20the%20City%20advises%20how 200 | https://source.acts.co.za/businesses-act-1991/schedule_1_businesses_in_respect_of_which_a_licence_is_required.php 200
Dropped: none
Notes: The only municipal evidence is from Cape Town, so it is framed as an example and readers are sent to their own municipality. The lease, body corporate, homeowners' association and insurance points are general good practice and are not sourced. Home office tax is left to the business-tax-deductions solution. specialist_review yes: zoning and licensing law.

# Log a4: first customers and getting going (audience: starting)

### how-do-i-find-my-first-customers
Demand evidence: https://www.uschamber.com/co/good-company/ask-the-board/find-your-first-startup-customers (US Chamber of Commerce "Ask the Board" column put this exact question to an MIT entrepreneurship lecturer)
Sources checked: https://www.uschamber.com/co/good-company/ask-the-board/find-your-first-startup-customers 200 | https://www.sba.gov/business-guide/plan-your-business/market-research-competitive-analysis 200 | https://paulgraham.com/ds.html 200
Dropped: https://www.score.org/attract-your-first-customers/ (403 to automated fetch, could not confirm content) | https://www.indiehackers.com/post/how-did-you-get-your-first-customers-without-spending-much-c5a2a86d56 (403, not used as evidence)
Notes: Kept short and linked the existing solution finding-your-first-customers, as the brief asks; did not repeat its eight steps or its WhatsApp usage figure. Example is made up, no figures.

### how-to-market-a-new-business-on-a-small-budget
Demand evidence: https://www.sba.gov/blog/2019/2019-07/how-get-most-your-marketing-budget/ (SBA blog post answering how a small business should spend a limited marketing budget; agency content on the question, not a direct asker)
Sources checked: https://business.gov.au/marketing-and-advertising/marketing 200 | https://business.gov.au/marketing-and-advertising/identify-your-target-market 200 | https://business.gov.au/planning/business-plans/develop-your-marketing-plan 200 | https://business.gov.au/online-and-digital/online-reviews 200 | https://support.google.com/business/answer/3038063 200
Dropped: https://www.score.org/resource/article/how-market-your-small-business-a-shoestring-budget (403) | https://www.nibusinessinfo.co.uk/content/low-cost-marketing (404) | https://business.gov.au/marketing (redirects to hub, replaced by subpages) | SBA blog figures on spend as a percentage of revenue (third-party numbers, left out)
Notes: General answer. Mentions the SA consent rules only by pointing to the existing POPIA email-marketing solution. The "four to six weeks" review interval is a practical suggestion, not from a source.

### do-i-need-a-website-for-my-new-business
Demand evidence: https://business.gov.au/online-and-digital/business-website/set-up-a-business-website (government business guide built around whether and how a small business should set up a website; agency guide, not a direct asker)
Sources checked: https://business.gov.au/online-and-digital/business-website/set-up-a-business-website 200 | https://business.gov.au/online-and-digital/business-website/register-a-domain-name 200 | https://www.zadna.org.za/faq/ 200 (redirects to zadna.org.za/faq) | https://support.google.com/business/answer/3038063 200
Dropped: https://business.gov.au/online/websites (404) | https://www.nibusinessinfo.co.uk/content/does-your-business-need-website (404)
Notes: No website costs given (they vary widely). The examples of which businesses gain more or less from a website are reasoned guidance, not from a source.

### how-to-use-social-media-to-get-first-customers
Demand evidence: https://business.gov.au/online-and-digital/social-media-for-business (government business guide answering how a small business should use social media to attract customers; agency guide, not a direct asker)
Sources checked: https://business.gov.au/online-and-digital/social-media-for-business 200 | https://business.gov.au/online-and-digital/measure-your-digital-performance 200 | https://business.gov.au/online-and-digital/online-reviews 200
Dropped: https://business.gov.au/online/social-media (404) | per-platform age and gender claims on the business.gov.au page (Australian audience data, left out)
Notes: No platform usage statistics given. "Three posts a week" is given as an example routine, not a sourced benchmark. Links the WhatsApp Business solution for moving conversations to chat.

### how-to-build-a-brand-for-a-new-small-business
Demand evidence: https://business.gov.au/planning/protect-your-brand-idea-or-creation/difference-between-a-business-name-and-a-trade-mark (government guide written for owners "starting out" asking how to protect and build their business brand; agency guide, not a direct asker)
Sources checked: https://business.gov.au/planning/business-plans/develop-your-marketing-plan 200 | https://business.gov.au/marketing-and-advertising/marketing 200 | https://business.gov.au/planning/protect-your-brand-idea-or-creation/difference-between-a-business-name-and-a-trade-mark 200 | https://www.gov.za/services/services-organisations/intellectual-property/register-trade-mark 200
Dropped: https://business.gov.au/marketing/branding (404) | https://www.nibusinessinfo.co.uk/content/branding (404) | https://www.cipc.co.za/?page_id=4118 (loads, but the text I could extract did not show the "no proprietary rights" statement the existing solution quotes, so not cited here)
Notes: General answer with one clearly labelled South African point (company registration and trade mark registration are separate CIPC processes; gov.za says a trade mark is registered to prevent competitors using it). Trade mark detail left to the existing solution protect-your-brand-trademark-and-domain. The Australian page is cited only for the general name versus trade mark distinction, not for SA law. specialist_review no because no legal steps are given; the owner may prefer yes because of the trade mark paragraph.

### what-insurance-does-a-new-small-business-need-south-africa
Demand evidence: https://www.businessday.co.za/companies/2026-09-25-what-insurance-does-a-small-business-actually-need-in-south-africa/ (Business Day article whose headline is this question; page loads 200; I saw only its search summary, so nothing from it is used in the answer)
Sources checked: https://www.sanews.gov.za/south-africa/smmes-urged-prioritise-non-life-insurance-products-services 200 | https://www.gov.za/services/compensation-fund/register-compensation-fund 200 | https://www.fsca.co.za/Entity-Persons-Search?iframe_target=financial-services-providers 200 | https://nfosa.co.za/nfo-divisions/non-life-insurance/ 200 | https://nfosa.co.za/about-us/ 200 | https://www.faisombud.co.za/about-us/mandate/ 200 | https://www.sba.gov/business-guide/launch-your-business/get-business-insurance 200 (serves the SBA "Launch your business" page, which includes the insurance section)
Dropped: https://www.fsca.co.za/Fais/Search_FSP.htm (404) | https://www.fsca.co.za/FAQs/ (loads but its complaint text still names the old Ombudsman for Banking Services, so not cited) | https://www.osti.co.za (503; replaced by the NFO) | https://www.labour.gov.za/compensation-for-occupational-injuries-and-diseases-act and other labour.gov.za COIDA guesses (404) | SAIA percentages in the SAnews article (2021 figures, left out)
Notes: specialist_review yes (insurance is a regulated financial product; COIDA is employment law). No premiums or rand amounts. The NFO's pages differ on whether the insurer's own complaints process must be used first (the division page says must, the About page says advised), so the answer just says "complain to the insurer first". The underinsurance point ("can reduce what you are paid") is general practice also covered in the existing solution; not re-sourced here. The SAnews article is dated 14 October 2021; the list of covers is still general and accurate, but the owner may prefer a newer source. Kept brief and linked business-insurance-for-small-firms and coida-and-workplace-safety-basics.

### how-to-find-a-reliable-supplier-when-starting-out
Demand evidence: https://business.gov.au/people/suppliers (government business guide answering how to find and choose reliable suppliers; agency guide, not a direct asker)
Sources checked: https://business.gov.au/people/suppliers 200 (redirected from /products-and-services/suppliers) | https://www.sars.gov.za/individuals/manage-your-tax-compliance-status/how-to-verify-tax-compliance-status/ 200
Dropped: https://www.nibusinessinfo.co.uk/content/choose-right-supplier (404) | Australian register checks (ABN, PPSR) from the business.gov.au page (not relevant in SA, left out)
Notes: General answer with one labelled SA point (CIPC registration check, SARS tax compliance PIN), detail left to the existing solution managing-suppliers-and-purchasing. The bank-details warning is general fraud-prevention practice (InfoDot also has the process preventing-fraud-and-checking-payment-details); not separately sourced.

### how-to-write-a-quote-for-my-first-customer
Demand evidence: https://www.business.gov.au/legal/contracts-and-tenders/prepare-quotes (government guide answering how to prepare a quote; Business Queensland and nibusinessinfo also have dedicated pages; agency guides, not direct askers)
Sources checked: https://www.business.gov.au/legal/contracts-and-tenders/prepare-quotes 200 | https://www.business.qld.gov.au/running-business/marketing-sales/sales/preparing-quote/include 200 | https://nibusinessinfo.co.uk/content/prepare-written-quotation 200 | https://www.nibusinessinfo.co.uk/content/difference-between-quotation-and-estimate 200
Dropped: https://business.govt.nz/risks-and-operations/tradies/how-to-prepare-a-quote (404) | https://www.nibusinessinfo.co.uk/content/quotes-and-estimates (404)
Notes: General answer, specialist_review no. The Australian and Queensland pages say an accepted quote becomes (part of) a legally binding contract; that is their law, so the answer softens it to "usually forms part of the agreement between you, so treat it as a promise". VAT is mentioned only as "show it clearly and state whether the total includes it"; no SA VAT rule is stated (SA VAT quoting rules are in the existing VAT solution). Dot.Finance is mentioned only as a place to draw up the quote, as listed in the brief.

### how-do-i-know-if-my-new-business-is-on-track
Demand evidence: no direct evidence found (core question for this stage; the business.gov.au goal-setting guide and the SBA finance guide address it indirectly)
Sources checked: https://business.gov.au/planning/business-plans/set-goals-for-your-business 200 | https://business.gov.au/finance/cash-flow/improve-your-cash-flow 200 | https://business.gov.au/online-and-digital/measure-your-digital-performance 200 | https://www.sba.gov/business-guide/manage-your-business/manage-your-finances 200 (serves the SBA "Manage your business" page with the finances section) | https://www.sedfa.org.za/ 200
Dropped: https://business.gov.au/finance/financial-performance (404) | https://business.gov.au/finance/cash-flow (hub page with no body text, replaced by the improve-your-cash-flow subpage) | https://www.nibusinessinfo.co.uk/content/key-performance-indicators (404) | https://www.seda.org.za (does not load; SEDA is now SEDFA, gov.za pages still point to the old site)
Notes: Deliberately gives no benchmarks (no source offers universal early-stage figures). The six dashboard numbers and "three to six months" target window are practical suggestions, not sourced figures. SEDFA's coaching and mentoring is taken from its own home page.

