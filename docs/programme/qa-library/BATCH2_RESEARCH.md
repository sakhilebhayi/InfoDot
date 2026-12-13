# Public questions library: batch 2 research log (money and cash flow)

Brief: `~/Dot/briefs/INFODOT_PUBLIC_QA_LIBRARY.md`. Batch 2, researched on 2026-12-13 by five research passes (cash flow, books and reports, pricing and profit, tax in South Africa, borrowing and decisions), for businesses already trading. Same method as the pilot (`PILOT_RESEARCH.md`): official sources first, every South African tax figure confirmed on sars.gov.za that day or left out, every cited link fetched (101 links, all HTTP 200 on 2026-12-13, re-checked after writing). 26 answers are marked for a specialist to check; 24 are labelled South Africa.

The logs below are the research passes' own notes. Two passes wrote into each other's log file, so a block may sit under another pass's heading; the question key in each block is what counts.

## Existing solutions flagged for a specialist

- business-tax-deductions-and-record-keeping: travel cost scale offered to sole proprietors (sources say actual costs only; unconfirmed on SARS); bond interest rule stated without SARS's employee framing.
- sars-compliance-for-small-businesses: turnover tax list of replaced taxes omits VAT.
- provisional-tax-step-by-step: step 2 says register; SARS now says add it to the eFiling profile.
- company-annual-returns-and-beneficial-ownership: audited statements with the return (CIPC FAQ: only companies that must be audited).
- separate-business-and-personal-money and business-tax-deductions-and-record-keeping: "whichever is later" against SARS's "whichever occurs first".
- invoice-finance-and-factoring: NCR registration threshold against the NCR release that everyone giving credit registers.

# Batch 2, agent b1 (cash flow) log, 2026-12-13

General: link checks were done with WebFetch and curl (browser user agent), HTTP 200 after redirects, and the content was read for what each entry uses it for. No South African government source exists for most of these general cash-flow practices, so the answers lean on business.gov.au, SBA, IFRS, BDC (Canada), the US Chamber and the JPMorgan Chase Institute. Only the deposit entry depends on SA law (Consumer Protection Act). No SA tax figures are stated anywhere.

Dropped across the batch (blocked or missing): score.org reserve article (403, Cloudflare), nibusinessinfo.co.uk seasonal and diversification guides (403), iod.com managing creditors (403), investor.gov beginners' guide (404), british-business-bank.co.uk cash flow and seasonality guides (403, Cloudflare), saflii.org CPA s17 (403), gov.za CPA PDF first looked unreadable to WebFetch, but extracting it locally with PDFKit worked and section 17 was confirmed in it, so it is cited, HBR "dangers of depending on a single customer" (200 but paywalled, only intro readable), Small Business Commissioner (UK) "six ways to diversify" (200 but does not discuss single-customer reliance). Vendor pages (Jobber, Gusto, FreshBooks, Simply Business, Shopify) were used only as demand evidence where fetchable, never as sources.

### why-is-my-business-profitable-but-short-of-cash
Demand evidence: https://www.bdc.ca/en/articles-tools/entrepreneur-toolkit/templates-business-guides/glossary/statement-of-changes-in-financial-position (business-support glossary answers "profit does not guarantee cash"); search results show many recurring "profitable but no cash" articles and a Jobber community thread "Why do profitable service businesses still struggle with cash flow" (thread itself returned 403 to fetch, so not counted as checked)
Sources checked: https://www.bdc.ca/en/articles-tools/entrepreneur-toolkit/templates-business-guides/glossary/statement-of-changes-in-financial-position 200 (profitable but short if customers pay late) | https://www.sba.gov/business-guide/manage-your-business/manage-your-finances 200 (accrual: sale recorded when made, not when paid) | https://business.gov.au/finance/cash-flow/improve-your-cash-flow 200 (unsold stock ties up cash; collect faster) | https://business.gov.au/finance/financial-trouble/warning-signs-your-business-is-in-financial-trouble 200 (customers paying late leaves you short) | https://www.ifrs.org/issued-standards/list-of-standards/ias-7-statement-of-cash-flows/ 200 (borrowings in financing; capital assets in investing) | https://online.hbs.edu/blog/post/how-to-prepare-a-cash-flow-statement 200 (depreciation added back; receivables, inventory, payables adjustments)
Dropped: british-business-bank.co.uk "What is cash flow" (403)
Notes: specialist_review yes because it explains accounting treatment (accrual, depreciation, loan capital, drawings). Answers briefly and links rolling-cash-flow-forecast and getting-paid-on-time, which cover the method in depth. VAT is mentioned only as "not yours to spend", no rates. Rand figures are made-up example amounts.

### how-to-read-a-cash-flow-statement
Demand evidence: https://www.bdc.ca/en/articles-tools/entrepreneur-toolkit/templates-business-guides/glossary/statement-of-changes-in-financial-position (BDC glossary entry with a four-step "how to read it"); search for "how to read a cash flow statement" returns SCORE, SBA Ascent and HBS Online beginner guides on exactly this question
Sources checked: https://www.ifrs.org/issued-standards/list-of-standards/ias-7-statement-of-cash-flows/ 200 (operating, investing, financing definitions) | https://www.bdc.ca/en/articles-tools/entrepreneur-toolkit/templates-business-guides/glossary/statement-of-changes-in-financial-position 200 (sections and reading steps) | https://online.hbs.edu/blog/post/how-to-prepare-a-cash-flow-statement 200 (indirect method, net change meaning) | https://business.gov.au/finance/cash-flow/set-up-a-cash-flow-statement 200 (opening and closing balance)
Dropped: investor.gov beginners' guide (404)
Notes: specialist_review set to yes because it describes accounting-standard classification (IAS 7); worth an accountant's glance. Dividend classification differs between standards, so it is left out. The bakery example arithmetic: 180 000 less 90 000 receivables less 30 000 stock = 60 000 operating cash (depreciation ignored for simplicity).

### how-much-cash-reserve-should-a-business-keep
Demand evidence: https://www.uschamber.com/co/run/finance/cash-on-hand-considerations-for-businesses (US Chamber article answering "How much cash do you need on hand?"); SCORE publishes an article titled "How Much Cash Should a Small Business Keep in Reserve?" (seen in search, 403 on fetch)
Sources checked: https://www.uschamber.com/co/run/finance/cash-on-hand-considerations-for-businesses 200 (three to six months rule of thumb; separate savings account; arrange funding before you need it) | https://www.jpmorganchase.com/institute/all-topics/business-growth-and-entrepreneurship/report-cash-flows-balances-and-buffer-days 200 (median 27 buffer days, 25th percentile 13, restaurants 16, real estate 47; 2016, US) | https://business.gov.au/guide/guide-to-managing-cash-flow 200 | https://business.gov.au/finance/financial-tools-and-templates/create-a-budget 200 (saving for emergencies)
Dropped: score.org reserve article (403)
Notes: business-continuity-basics was first linked but removed, as it does not cover cash reserves. The three-to-six-months figure is attributed as American guidance and a rule of thumb; the JPMorgan figures are attributed as a US study and match the numbers in the rolling-cash-flow-forecast solution (27 and 13 days). No SA data found.

### what-to-do-when-you-cannot-pay-a-supplier-on-time
Demand evidence: https://business.gov.au/finance/financial-trouble/manage-being-in-debt (government page answering how to deal with creditors when you cannot pay); https://www.uschamber.com/co/run/business-financing/how-to-negotiate-payment-terms-with-vendors (covers reaching out before payments are overdue)
Sources checked: https://business.gov.au/finance/financial-trouble/manage-being-in-debt 200 (speak to creditors early; ask for extension, partial payment, payment plan; record conversations; prioritise debts with a budget) | https://business.gov.au/finance/financial-trouble/warning-signs-your-business-is-in-financial-trouble 200 (struggling to pay suppliers is a warning sign; get advice early) | https://www.uschamber.com/co/run/business-financing/how-to-negotiate-payment-terms-with-vendors 200 (reach out early; check contract for late fees)
Dropped: iod.com managing creditors (403)
Notes: Kept General; Australian helplines and "hardship provisions" left out. SA-specific debt routes (SARS payment arrangements, business rescue, directors' duties) are left to the linked solution business-credit-and-debt-options rather than repeated. The advice to put wages and tax first is practical guidance, not a legal ranking of creditors.

### how-to-get-a-business-through-a-slow-season
Demand evidence: https://www.bdc.ca/en/articles-tools/money-finance/manage-finances/seasonal-business-cash-flow (business-support article on this exact problem); nibusinessinfo.co.uk has "Top tips on managing seasonal business cashflow" (seen in search, 403 on fetch)
Sources checked: https://business.gov.au/finance/cash-flow/improve-your-cash-flow 200 (plan ahead for predictable quiet periods; match rosters to peaks; inventory) | https://business.gov.au/guide/guide-to-managing-cash-flow 200 (update cash flow statement to spot seasonal trends) | https://www.bdc.ca/en/articles-tools/money-finance/manage-finances/seasonal-business-cash-flow 200 (reserve; repayments matched to revenue cycle; do not prepay before low season; longer supplier terms) | https://www.bdc.ca/en/articles-tools/money-finance/manage-finances/5-tips-manage-cash-flow 200 (cash flow projection for seasonal businesses)
Dropped: nibusinessinfo.co.uk seasonal guides (403), british-business-bank.co.uk seasonality guide (403)
Also cited: https://www.uschamber.com/co/run/finance/cash-on-hand-considerations-for-businesses 200 (arrange credit before you need it)
Notes: Steps 7 and 8 (off-season income, using quiet weeks for maintenance and planning) are practical advice; the source that said this (nibusinessinfo) could not be fetched, so they are not attributed. BDC is a lender, so it is cited only for planning practice, not for taking credit.

### should-i-offer-a-discount-for-early-payment
Demand evidence: https://uschamber.com/co/run/finance/early-payment-discounts-pros-and-cons (200, US Chamber article titled "Should You Give a Discount for Early Payment?")
Sources checked: https://www.bdc.ca/en/articles-tools/money-finance/manage-finances/early-payment-discount-big-returns-business 200 (2/10 net 30 is about 37% a year, 1% about 18%; offering it is costly unless cash is tight or your financing cost is higher) | https://www.bdc.ca/en/articles-tools/money-finance/manage-finances/seasonal-business-cash-flow 200 (ask clients to pay sooner before offering a discount) | https://www.bdc.ca/en/articles-tools/money-finance/manage-finances/5-tips-manage-cash-flow 200 (example 2% within 10 days) | https://business.gov.au/finance/cash-flow/improve-your-cash-flow 200 (discounts listed as one way to encourage early payment)
Also cited: https://www.uschamber.com/co/run/finance/early-payment-discounts-pros-and-cons 200 (margin erosion, admin burden, customers may pay late again if discounts stop)
Notes: The 37% and 18% figures are attributed to BDC. A claim that customers take the discount and still pay late was removed because no fetched source supported it. The VAT treatment of a settlement discount in SA was not confirmed on sars.gov.za, so the answer only tells VAT-registered readers to check with their accountant. Jurisdiction General.

### how-to-ask-customers-for-a-deposit
Demand evidence: https://getjobber.com/academy/how-to-ask-for-deposit/ (fetched; a page dedicated to how to ask clients politely for deposits, showing the question is common among service businesses)
Sources checked: https://thencc.org.za/wp-content/uploads/2020/11/Consumer-Protection-Act.pdf 200 (section 17(1) to (5): right to cancel bookings; reasonable deposit and reasonable cancellation charge; reasonableness factors; no fee on death or hospitalisation; excludes special-order goods; s1 definition of special-order goods) | https://thencc.org.za/other-regulators/ 200 (NCC may not deal with juristic persons with turnover of R2 million or more) | https://business.gov.au/finance/cash-flow/improve-your-cash-flow 200 (deposits for special orders) | https://business.gov.au/guide/guide-to-managing-cash-flow 200 (payment terms, upfront payment)
Also checked: https://www.gov.za/sites/default/files/gcis_document/201409/321864670.pdf 200 (text extracted locally; section 17 "reasonable deposit" wording confirmed)
Dropped: saflii s17 (403)
Notes: jurisdiction South Africa, specialist_review yes (CPA). No deposit percentage is given: no official source sets one, and vendor blogs suggest ranges that should not be presented as a rule. VAT treatment of deposits is not stated; readers are told to ask their accountant. Section 16/ECTA cooling-off for online sales is not covered here; the linked consumer-protection-act-for-sellers solution covers it.

### how-to-negotiate-longer-payment-terms-with-suppliers
Demand evidence: https://www.uschamber.com/co/run/business-financing/how-to-negotiate-payment-terms-with-vendors (US Chamber article answering this question)
Sources checked: https://business.gov.au/guide/guide-to-managing-cash-flow 200 (negotiate supplier terms; 60 days instead of 30 keeps cash longer) | https://business.gov.au/finance/cash-flow/improve-your-cash-flow 200 (negotiate better terms with suppliers) | https://www.uschamber.com/co/run/business-financing/how-to-negotiate-payment-terms-with-vendors 200 (ask when not urgent; ask for 60, settle at 45; offer something; research other suppliers) | https://www.bdc.ca/en/articles-tools/money-finance/manage-finances/5-tips-manage-cash-flow 200 (match customer terms to supplier terms)
Notes: Kept short and linked managing-suppliers-and-purchasing, whose Step 5 covers the same ground; this entry does not contradict it.

### how-risky-is-depending-on-one-big-customer
Demand evidence: https://www.bdc.ca/globalassets/digizuite/10407-diversification_financial_performance.pdf (business-support study on single-client reliance); HBR article "The Dangers of Becoming Too Dependent on a Single Customer" (Graham Kenny, 6 November 2023) exists (200) but is paywalled, so used as demand evidence only
Sources checked: https://www.bdc.ca/globalassets/digizuite/10407-diversification_financial_performance.pdf 200 (survey of nearly 1 000 Alberta businesses, March 2015; almost 4 in 10 rely heavily on a single major client; diversification correlates with financial success; stress test "what if you lost your biggest client") | https://www.bdc.ca/en/articles-tools/entrepreneur-toolkit/templates-business-guides/glossary/diversification 200 (diversified firms have more stable revenue) | https://business.gov.au/finance/financial-trouble/warning-signs-your-business-is-in-financial-trouble 200 (losing major customers is a warning sign)
Dropped: HBR (paywalled), Small Business Commissioner UK six ways (does not discuss single customers), nibusinessinfo diversify page (403)
Notes: The BDC figure is scoped in the answer to Alberta, 2015, and described as one survey. No source gives a "safe" percentage per customer, so none is stated. No SA data found.

### how-to-plan-for-big-once-a-year-costs
Demand evidence: no direct evidence found from an official FAQ; vendor and publication pages on "sinking funds" for business annual costs (Simply Business, Due.com) appear in search, but the Simply Business page did not load. Written because it is a core cash-planning question for running businesses.
Sources checked: https://business.gov.au/guide/guide-to-managing-cash-flow 200 (list annual and recurring due dates; reminders or scheduled payments; separate bank account; set money aside regularly for tax) | https://business.gov.au/finance/financial-tools-and-templates/create-a-budget 200 (fixed costs such as insurance; yearly budget and reviews) | https://business.gov.au/finance/cash-flow/improve-your-cash-flow 200 (payment plans for larger costs)
Also cited: https://www.cipc.co.za/?page_id=4160 200 (companies and CCs must file annual returns every year; fee depends on turnover; late filing penalties) | https://www.sars.gov.za/types-of-tax/provisional-tax/ 200 (at least two provisional payments during the year, optional third)
Notes: specialist_review yes because it now states SA tax and CIPC obligations (checked on cipc.co.za and sars.gov.za today, no dates or amounts given). The reader is told to check official sites each year; linked processes include running-the-yearly-compliance-calendar. Rand amounts are made-up example figures; arithmetic checked (R18 000 / 12 = R1 500; R6 000 / 4 = R1 500, then R6 000 / 12 = R500).

### Revisions after review
Q1 example timing aligned (60 days, about two months); drawings explained and limited to drawings and dividends. Q2 example corrected (slow payments explain the gap; the loan paid for the oven); paragraphs merged. Q4 now names Australian Government guidance instead of 'several countries'. Linked solutions were read for conflicts: business-insurance-for-small-firms, consumer-protection-act-for-sellers (s17 consistent), contracts-and-recovering-unpaid-debts, inventory-control-for-small-retail, break-even-and-margins and keeping-the-customers-you-have: no contradictions found.

# Batch 2 log, b2 (books and financial reports), 2026-12-13

All links were checked with curl (following redirects, HTTP 200) on 2026-12-13, and the content was read with WebFetch or by extracting the PDF text. PDFs (SARS guide, IN47, Companies Act, Companies Regulations) were downloaded and their text read directly.
Dropped across the batch: ato.gov.au "When to do record keeping and reporting tasks" (403), business.vic.gov.au basic bookkeeping principles (403), score.org articles (403), irba.co.za (403). Vendor pages (Xero, Sage, FreshBooks, QuickBooks) were not used because they sell the thing they recommend.

### what-bookkeeping-does-a-small-business-need
Demand evidence: no direct evidence found. The question is a core topic in official small-business guidance (https://www.sba.gov/business-guide/manage-your-business/manage-your-finances and https://www.smallbusiness.wa.gov.au/finance/financial-processes-procedures both open with "what records/bookkeeping you need").
Sources checked: https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200 | https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/record-keeping/ 200 | https://www.justice.gov.za/legislation/acts/2008-071.pdf 200 | https://www.sba.gov/business-guide/manage-your-business/manage-your-finances 200
Notes: The SARS guide (2025/2026) states "Every business must prepare a set of financial statements (income statement and a statement of assets and liabilities)". The answer gives the five-year rule only in general terms. Checked against the raw text of the SARS record keeping page: for a person not required to file, it says "Five years or until the audit is concluded, whichever occurs first", and for an objection or appeal, "Five years or until the disputed assessment or decision becomes final, whichever occurs first". The existing solutions separate-business-and-personal-money and business-tax-deductions-and-record-keeping say "whichever is later" for objections and appeals. SARS's wording looks odd (it may be a SARS drafting slip; section 32 of the Tax Administration Act should decide), so the answer avoids the detail. A specialist should check both the solutions and the SARS page. specialist_review yes (SARS record duties).

### cash-basis-or-accrual-accounting
Demand evidence: https://www.sba.gov/business-guide/manage-your-business/manage-your-finances (the official guide sets out "choose an accounting method: accrual or cash" as a standard owner decision); https://www.gov.uk/simpler-income-tax-cash-basis (a government page built around the same choice).
Sources checked: SARS Tax Guide for Small Businesses 2025/2026 PDF 200 (gross income "received by or accrued to"; VAT invoice basis; payments basis needs written SARS permission and is open only to certain vendors) | https://www.justice.gov.za/legislation/acts/2008-071-reg.pdf 200 (reg 27 standards table) | https://openstax.org/books/principles-financial-accounting/pages/4-1-explain-the-concepts-and-guidelines-affecting-adjusting-entries 200 | SBA 200 | gov.uk cash basis 200
Notes: The answer refers to "the reporting standards the regulations name" and does not list IFRS, IFRS for SMEs and SA GAAP by name, because whether SA GAAP is still usable was not checked. The answer does not give the VAT payments-basis turnover limit (the SARS guide shows R2,5 million for natural persons and partnerships; left out because it may change). The UK rule is cited only as an example of a different country. The line "income can be taxable once you are entitled to it" is a plain-language reading of "accrued"; a specialist should check it. specialist_review yes.

### how-to-read-an-income-statement
Demand evidence: https://www.business.qld.gov.au/running-business/finance/essentials/statements (a government guide explaining the profit and loss statement to owners).
Sources checked: https://www.business.qld.gov.au/running-business/finance/essentials/statements 200 | https://openstax.org/books/principles-financial-accounting/pages/2-1-describe-the-income-statement-statement-of-owners-equity-balance-sheet-and-statement-of-cash-flows-and-how-they-interrelate 200 | https://openstax.org/books/principles-financial-accounting/pages/4-1-explain-the-concepts-and-guidelines-affecting-adjusting-entries 200 | https://www.business.qld.gov.au/running-business/finance/improve-performance/ratios 200
Notes: General, no SA rules. specialist_review set to yes to match the batch's sibling how-to-read-a-cash-flow-statement, because it explains accounting concepts. Kept apart from the batch's what-is-a-good-gross-profit-margin and how-to-read-a-cash-flow-statement entries (it mentions gross margin only briefly and does not give benchmarks).

### how-to-read-a-balance-sheet
Demand evidence: https://www.business.qld.gov.au/running-business/finance/essentials/statements (a government guide explaining the balance sheet to owners).
Sources checked: business.qld statements 200 | OpenStax 2.1 200 | https://openstax.org/books/principles-financial-accounting/pages/11-3-explain-and-apply-depreciation-methods-to-allocate-capitalized-costs 200 | business.qld ratios 200
Notes: General. specialist_review yes, for the same reason as the income statement entry. The example figures are made up and are not statistics.

### do-i-need-an-accountant-or-a-bookkeeper
Demand evidence: https://www.sba.gov/business-guide/manage-your-business/manage-your-finances (the official guide has a section on choosing between an accountant, a bookkeeper or an online service). The search also surfaced many "do I need an accountant" articles, all from vendors and not cited.
Sources checked: https://www.sars.gov.za/tax-practitioners/ 200 (must register with an RCB and with SARS to provide tax services; there is a SARS lookup) | https://www.justice.gov.za/legislation/acts/2008-071-reg.pdf 200 (reg 26(1)(d) independent accounting professional; reg 29(4) who may review; 29(5) the reviewer is not the preparer) | https://www.justice.gov.za/legislation/acts/2008-071.pdf 200 (s90(2)(a) auditor must be a registered auditor) | https://www.cipc.co.za/?page_id=4160 200 | SBA 200
Notes: No fees are given. The answer makes no claims about professional titles (CA, SAIPA and so on) beyond the regulations. The s90 point applies to companies that must be audited (Chapter 3); a specialist should confirm the plain wording. specialist_review yes.

### how-often-should-i-do-my-books
Demand evidence: https://albertgoodman.co.uk/insights/how-often-should-i-do-my-bookkeeping (an accountancy firm page titled with this exact question). Used as evidence only, not as a source.
Sources checked: SARS Tax Guide for Small Businesses 2025/2026 PDF 200 (EMP201 within seven days after month end; VAT categories A/B two-monthly for turnover under R30 million, set by the Commissioner; provisional tax first payment within six months and second at year-end) | SARS record keeping 200 | https://www.smallbusiness.wa.gov.au/finance/financial-processes-procedures 200 (review statements at least monthly)
Dropped: ATO "When to do record keeping and reporting tasks" (403).
Notes: The R30 million VAT category line is given "at the time of writing" from the SARS 2025/2026 guide. The daily, weekly and monthly routine is general good practice, not law. specialist_review yes (tax deadlines).

### how-to-reconcile-a-bank-statement
Demand evidence: no direct evidence found from a non-vendor source (the search results were almost all software vendors). This is a core question at this stage.
Sources checked: https://openstax.org/books/principles-financial-accounting/pages/8-6-define-the-purpose-of-a-bank-reconciliation-and-prepare-a-bank-reconciliation-and-its-associated-journal-entries 200 (timing items on the bank side, unrecorded fees, interest and NSF on the book side, book items recorded in the books) | SBA 200 (lists bank reconciliation as a core finance task)
Notes: "At least monthly" is presented as practice, not a legal rule. The example arithmetic was checked: books 18 400 less 250 = 18 150; bank 17 150 plus 1 500 = 18 650; a 500 duplicate payment explains the rest. Linked to separate-business-and-personal-money, which covers the monthly reconcile step, and does not repeat it.

### what-is-depreciation
Demand evidence: no direct evidence found from a non-vendor FAQ. It is a core concept that comes up when owners read their statements (business.qld's financial statements page explains depreciation for owners).
Sources checked: SARS Tax Guide for Small Businesses 2025/2026 PDF 200 (s11(e) allowance; "Small items costing less than R7 000 may be written off in full in the year of assessment of acquisition"; recoupment under s8(4)(a)) | https://www.sars.gov.za/wp-content/uploads/Legal/Notes/LAPD-IntR-IN-2012-47-Wear-And-Tear-Depreciation-Allowance.pdf 200 (IN47 Issue 5, 9 Feb 2021) | OpenStax 11.3 200
Notes: R7 000 is confirmed in the SARS 2025/2026 guide and is given "at the time of writing". Write-off periods are not repeated; the answer links business-tax-deductions-and-record-keeping, which lists them. Accounting depreciation and tax wear and tear are kept apart. specialist_review yes.

### which-numbers-should-i-check-every-month
Demand evidence: https://www.business.qld.gov.au/running-business/finance/essentials/track-performance (a government guide on which measures to track).
Sources checked: business.qld track-performance 200 | business.qld ratios 200 | business.qld statements 200 | smallbusiness.wa.gov.au 200
Notes: Written for an established business (level experienced), around monthly management accounts, so it does not repeat the published starting-stage question how-do-i-know-if-my-new-business-is-on-track. The list of ten numbers is a suggestion, not a standard. Business Queensland does not set a review frequency; the "at least monthly" comes from the WA Small Business Development Corporation page.

### does-my-company-need-audited-financial-statements
Demand evidence: https://www.accountingacademy.co.za/faq/general_faqs/solution/253 (a South African FAQ: "What Public Interest Score determines whether an audit or independent review is required?"). Also NCOP written question 718 (2026) to the Minister of Trade, Industry and Competition on the score thresholds: https://static.pmg.org.za/RCW718-2026-06-26.pdf (hosted by PMG).
Sources checked: https://www.cipc.co.za/?page_id=4160 200 (the FAQ "When must a company file audited financial statements, reviewed financial statements or a financial supplement": audit triggers, ISRE 2400 review, s30(2A), CoR30.2 FAS) | https://www.justice.gov.za/legislation/acts/2008-071-reg.pdf 200 (regs 26(1)(e), 26(2), 27, 28, 29; Juta consolidation hosted by DoJ, downloaded 29 May 2025) | https://www.justice.gov.za/legislation/acts/2008-071.pdf 200 (s30(1) six months; s30(2A) exemption does not apply where the regulations require an audit, nor against another law or an agreement)
Dropped: consultancy and blog pages on the score (clearcomply, serr, datatracks, rsm, bdo helpdesk); they disagree on the cut-offs and are not official.
Notes: Figures (350, 100 internally compiled, R5 million fiduciary assets, 1 point per R1 million or part) are from the regulations as consolidated to May 2025. The Minister's reply to NCOP question 718 (file dated 26 June 2026) says the score has not been reviewed since 2011, that a review is under way as part of the Companies Amendment Act process, and that no date can be given. A search on 2026-12-13 found no published draft. The answer gives the thresholds "at the time of writing", says government has told Parliament a review is under way with no date, and cites the Minister's reply (an official reply, hosted by PMG, 200). The owner may prefer to drop that source line if only government hosts are wanted. Owner should know: if amended regulations are published, this entry must be updated. The batch-1 solution company-annual-returns-and-beneficial-ownership says "you must file audited financial statements or a FAS with the annual return", which is looser than CIPC's detailed FAQ: only companies that must be audited file audited AFS with the return, and others may file audited or reviewed AFS or the FAS after it. Close corporations are mentioned only briefly. specialist_review yes.

# Batch 2, b3: pricing and profit (10 entries), 2026-12-13

All cited source links checked on 2026-12-13 with curl (browser user agent, redirects followed): every cited link returned 200. WebFetch got 403 on nibusinessinfo, so its text was read from the curl copy. Pages that failed even with curl (Business Victoria pricing guide 403, NSW Small Business Commissioner 'ease the squeeze' page no response, Start Up Loans pricing article 403) are not cited. Each claim attributed to a cited source was then grepped in the saved raw HTML; one attribution in when-to-stop-selling-a-product (customers leaving if a range shrinks) was not in OpenStax and was reworded so it is no longer attributed.

Short names used below:
QLD-PRICING = https://www.business.qld.gov.au/running-business/marketing-sales/marketing/strategy-planning/pricing-products-services
QLD-RATIOS = https://www.business.qld.gov.au/running-business/finance/improve-performance/ratios
QLD-PROFIT = https://www.business.qld.gov.au/running-business/finance/improve-performance/profit
QLD-COSTS = https://www.business.qld.gov.au/running-business/finance/improve-performance/costs
BGA-PRICING = https://business.gov.au/products-and-services/choose-a-pricing-strategy
BGA-QUOTES = https://www.business.gov.au/legal/contracts-and-tenders/prepare-quotes
NI-RAISE = https://www.nibusinessinfo.co.uk/content/raising-or-lowering-prices
NI-FIXVAR = https://www.nibusinessinfo.co.uk/content/covering-fixed-and-variable-costs
NI-COSTPLUS = https://www.nibusinessinfo.co.uk/content/cost-plus-versus-value-based-pricing
NI-TACTICS = https://www.nibusinessinfo.co.uk/content/different-types-pricing-tactics
NI-VALUE = https://www.nibusinessinfo.co.uk/content/difference-between-cost-and-value
OPENSTAX-10.4 = https://openstax.org/books/principles-managerial-accounting/pages/10-4-evaluate-and-determine-whether-to-keep-or-discontinue-a-segment-or-product
HBS-MARGINS = https://online.hbs.edu/blog/post/margin-ratios
CPA-S14 = https://www.acts.co.za/consumer-protection/14_expiry_and_renewal_of_fixed_term_agreements

### how-do-i-know-if-my-prices-are-too-low
Demand evidence: QLD-PRICING (government guide with a section on reviewing prices and on what happens when prices are much lower than competitors'). Inc "6 clues your pricing may be too low" turned up in search but returned 403, so it is not used.
Sources checked: QLD-PRICING 200 | BGA-PRICING 200 | QLD-RATIOS 200
Dropped: https://www.inc.com/david-finkel/6-clues-your-pricing-may-be-too-low.html (403, and only a magazine column)
Notes: No figures. The warning signs list is general practice, built on the cost floor in the linked solutions; only the "underselling" and "customers may question your quality" points are attributed (QLD-PRICING). The example is made up and labelled.

### how-to-raise-prices-without-losing-customers
Demand evidence: NI-RAISE (government advice page on exactly this). The Product Hunt thread "In 22 years I've never raised prices on existing customers" and the SCORE "delicate art of raising prices" page came up in search but returned 403.
Sources checked: NI-RAISE 200 | QLD-PRICING 200 | BGA-PRICING 200 | QLD-PROFIT 200
Dropped: https://www.score.org/blog/delicate-art-raising-prices (403) | https://www.producthunt.com/p/general/in-22-years-i-ve-never-raised-prices-on-existing-customers-have-you (403)
Notes: Kept short and consistent with Step 8 of pricing-products-and-services (notice, plain wording, grandfathering, tiers); the new material is the "how many sales can I lose" check, testing on one line or new customers first, and updating every price list. NI-RAISE also suggests hidden increases (shrinking the product); deliberately NOT recommended, it contradicts the solution's honesty line and is listed as a mistake. Consumer Protection Act s23 (cannot charge a consumer more than the displayed price) was considered and left out to keep the entry General; owner may want an SA note added.

### how-to-tell-which-products-make-money
Demand evidence: QLD-PROFIT (government guide advising owners to find and remove unprofitable products); no direct forum evidence fetched.
Sources checked: OPENSTAX-10.4 200 | QLD-PROFIT 200 | NI-FIXVAR 200
Notes: Contribution-margin method and the shared-cost allocation trap come from OPENSTAX-10.4 (SnowBucks example). Example made up and labelled.

### what-is-a-good-gross-profit-margin
Demand evidence: QLD-RATIOS (government ratios page explains gross profit margin and what to aim for); HBS-MARGINS.
Sources checked: QLD-RATIOS 200 | HBS-MARGINS 200 | QLD-PROFIT 200
Notes: The only figures are QLD-RATIOS's own examples ("professional services might have 80% or higher, manufacturing or construction between 45% and 60%"), attributed and described as rough examples for that (Australian) market, not targets. No South African benchmark found from an official source, so none given; the answer points the reader to an accountant or industry body. Example amounts made up and labelled.

### how-to-cut-costs-without-hurting-the-business
Demand evidence: QLD-COSTS (government page "Manage and reduce your business costs"); no direct forum evidence fetched.
Sources checked: QLD-COSTS 200 | QLD-PROFIT 200
Notes: QLD-COSTS gives an Australian figure (an employee costs 1.25 to 1.4 times salary); left out because it is not SA-specific. The supplier detail is left to managing-suppliers-and-purchasing.

### should-i-compete-on-price
Demand evidence: https://community.shopify.com/t/how-to-stay-competitive-in-the-market-without-compromising-my-price-too-much/406541 (200; a seller asking how to compete without cutting prices)
Sources checked: QLD-PRICING 200 | NI-RAISE 200 | BGA-PRICING 200 | NI-TACTICS 200
Notes: "Economy pricing relies on lower production costs than competitors; sales must be high" (QLD-PRICING); "rare for the decision to be made based solely on the price" and low price/poor quality perception (NI-RAISE); "don't just compare price" (BGA-PRICING); discount risk (NI-TACTICS). Price-war research (HBR) not used, paywalled.

### charge-by-the-hour-or-by-the-job
Demand evidence: https://blog.freelancersunion.org/2014/05/13/hourly-rate-or-project-fee-what-makes-freelancers-more-money/ (200; says hourly vs per-project "has long been a topic of debate for freelancers")
Sources checked: QLD-PRICING 200 | NI-COSTPLUS 200 | BGA-QUOTES 200
Notes: Hourly vs project-based definitions and the "easy to overestimate working days and hours" warning are from QLD-PRICING; the IT technician example is from NI-COSTPLUS. Plumber example amounts made up and labelled. Freelancers Union is used for demand only, not cited.

### how-to-price-when-supplier-costs-keep-rising
Demand evidence: QLD-PROFIT (government page says knowing where costs are rising is "essential"); no direct forum evidence fetched.
Sources checked: BGA-PRICING 200 | QLD-PROFIT 200 | QLD-COSTS 200 | BGA-QUOTES 200
Notes: "Review prices at least once a year, or whenever your costs or market conditions change" (BGA-PRICING); quote expiry date (BGA-QUOTES). The materials price-adjustment clause for longer jobs is general practice, not from a cited source; with consumers, the owner may want a lawyer to confirm how such a clause sits with the Consumer Protection Act's unfair-terms rules. The "10% rise" in step 2 is a what-if for the reader, not a statistic.

### how-to-set-a-monthly-retainer-or-subscription-price
Demand evidence: no direct evidence found from a credible source that loaded (search shows many vendor guides on retainer pricing, e.g. Hostinger and HoneyBook, which sell the thing they recommend; QuickBooks guide timed out).
Sources checked: QLD-PRICING 200 | CPA-S14 200 | NI-VALUE 200
Notes: WEAKEST ENTRY FOR SOURCING. No government or university source on setting retainer or subscription fees was found; the method is built from the hourly cost floor in pricing-products-and-services, a defined scope, and general practice (unused hours, extra-work rate, payment in advance). specialist_review: yes because it states South African consumer law: CPA s14 lets a consumer cancel a fixed-term agreement on 20 business days' notice, subject to a reasonable cancellation penalty, and does not apply between juristic persons (all read from the Act text). The maximum fixed term is set by regulation (s14(4)); not fetched, so no figure (commonly quoted 24 months) is given. Kept jurisdiction General, with the SA rule framed as an example and "rules differ by country"; "juristic persons" explained in plain words; the standard disclaimer line added at the end because it states SA law.

### when-to-stop-selling-a-product
Demand evidence: OPENSTAX-10.4 (textbook section devoted to the keep-or-discontinue decision); QLD-PROFIT ("Remove unprofitable products and services"). No direct forum evidence fetched.
Sources checked: OPENSTAX-10.4 200 | QLD-PROFIT 200
Notes: Allocated common fixed costs, avoidable fixed costs and complementary-product effects are from OPENSTAX-10.4. "Honour open quotes, guarantees and service commitments" is general good practice; no legal claim made.

### General notes for the owner
- No solution found to be wrong. Supplier quote advice aligned with managing-suppliers-and-purchasing Step 3 (at least three quotes on the same specification).
- The folder also holds do-i-have-to-register-for-vat.md from another writer; not mine, not touched.

# Batch 2, b4: South African tax for a trading small business (written 2026-12-13)

All SARS pages and PDFs below were fetched on 2026-12-13 (curl, HTTP 200 after redirects) and read for the point they are cited for. PDFs were read as extracted text.

General notes for the owner
- VAT and turnover tax thresholds (R2.3 million compulsory and turnover tax limit, R120 000 voluntary, from 1 April 2026): SARS's Budget 2026 FAQ still says the VAT amendments "have not yet been promulgated" while SARS administers them. The entries word this as "SARS is administering" / "at the time of writing" and do not claim promulgation.
- Interest rate on late tax (10.25% per SARS Budget 2026 FAQ) left out because it moves.
- Existing solutions, possible problems found:
  - business-tax-deductions-and-record-keeping, Step 3: offers "SARS's cost scale or actual costs" for a vehicle. The Tax Faculty FAQs (1366, 1712) say a sole proprietor cannot use the cost scale and must use actual costs apportioned by logbook. The solution does flag the uncertainty, but it should probably say this plainly. Step 2: states bond interest is no longer deductible without saying SARS frames this for persons in employment (IN 28 is limited to employees and office holders).
  - provisional-tax-step-by-step, Step 2: says "Register for provisional tax on eFiling". SARS's provisional tax page (updated 21/08/2026) now says there is no longer a registration or deregistration process; the taxpayer requests and submits the IRP6. The same page still also says "add provisional tax to your profile", so SARS itself is inconsistent; the solution could be reworded.
  - sars-compliance-for-small-businesses, Step 2: says turnover tax replaces income tax, provisional tax, CGT and dividends tax. SARS's turnover tax page (updated 09/12/2026) now lists VAT as well, while noting a business may remain VAT registered. Its Step 4 text also uses long dashes and bold, which the question rules forbid (fine for solutions if their rules differ, but worth knowing). Its SBC list omits the "not a holding company" style shareholding condition; not wrong in substance.
- No figure was invented. Example amounts in the Example paragraphs are made up for illustration and labelled as an example.

### do-i-have-to-register-for-vat
Demand evidence: https://www.sars.gov.za/faq/what-is-the-new-threshold-for-vat-registration/ (SARS FAQ page answering exactly this; also the VAT threshold FAQs in SARS's Budget 2026 FAQ)
Sources checked: https://www.sars.gov.za/types-of-tax/value-added-tax/register-for-vat/ 200 | https://www.sars.gov.za/types-of-tax/value-added-tax/ 200 | https://www.sars.gov.za/about/sars-tax-and-customs-system/budget/budget-2026-frequently-asked-questions/ 200 | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200
Notes: R2.3 million, R120 000, 21 business days, 15% and the exempt/zero-rated examples confirmed on the SARS pages above today. Voluntary registration has extra conditions (R4 200 a month average etc. on the Register page); left as "subject to conditions". Promulgation caveat as above. specialist_review yes: tax.

### what-is-turnover-tax-and-should-i-use-it
Demand evidence: https://www.sars.gov.za/about/sars-tax-and-customs-system/budget/budget-2026-frequently-asked-questions/ (SARS FAQ entries "What is Turnover Tax in simple terms?", "Who qualifies for Turnover Tax?")
Sources checked: https://www.sars.gov.za/types-of-tax/turnover-tax/ 200 | https://www.sars.gov.za/about/sars-tax-and-customs-system/budget/budget-2026-frequently-asked-questions/ 200 | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200
Notes: Rate table, R2.3 million limit, effective 1 April 2026, replacement list (now including VAT), record-keeping list, exclusions (20% professional services, PSPs, labour brokers, 20% investment income, non-natural-person shareholders, previously deregistered) and timing (two months for new businesses, before new tax year for existing) all from SARS today. The 0% band is described as "0%" rather than with the word SARS uses. Example (R900 000 turnover gives R3 000) computed from SARS's table. The comparison of turnover tax with income tax is left to a practitioner; no break-even figure given. specialist_review yes: tax.

### how-is-a-sole-proprietor-taxed
Demand evidence: https://mybroadband.co.za/forum/threads/sars-tax-return-question.891448/ (forum thread where a self-employed person asks how their income is taxed; reply explains two provisional returns plus ITR12)
Sources checked: https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200 | https://www.sars.gov.za/tax-rates/income-tax/rates-of-tax-for-individuals/ 200 | https://www.sars.gov.za/types-of-tax/provisional-tax/ 200 | https://www.sars.gov.za/types-of-tax/personal-income-tax/filing-season/ 200
Notes: 18% to 45% table and R99 000 threshold (under 65, 2027 tax year) from SARS rates page today. Filing deadline for provisional taxpayers (22 January 2027, 2026 filing season) from SARS Tax Season page. Read the published "how much should I pay myself" and "sole proprietor or private company" questions; this entry does not repeat them and is consistent with both (drawings not deductible, profit is taxed). specialist_review yes: tax.

### do-i-need-to-pay-provisional-tax
Demand evidence: https://www.sars.gov.za/about/sars-tax-and-customs-system/budget/budget-2026-frequently-asked-questions/ (SARS FAQ entry on who is a provisional taxpayer and the payment dates)
Sources checked: https://www.sars.gov.za/types-of-tax/provisional-tax/ 200 | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200
Notes: Kept short and linked provisional-tax-step-by-step for estimates and penalties. The R30 000 exclusion is stated as SARS frames it (no business income; interest, foreign dividends, rent, unregistered-employer pay), not as a business-profit threshold. Dates given as rules (last business day of August and February), not computed dates. SARS's page says both that there is no longer a registration process and that you add provisional tax to your eFiling profile; the entry uses the common ground (add it to your profile if missing, then request the IRP6), so it does not contradict the solution or the live SARS registration question. Deemed nil estimate if final return not in within four months: SARS provisional page. specialist_review yes: tax.

### can-i-claim-my-home-office-as-a-business-expense
Demand evidence: https://www.sars.gov.za/types-of-tax/personal-income-tax/filing-season/home-office-expenses/ (SARS Q&A page "When will I be able to claim home office expenses?" with a list of public FAQs under it)
Sources checked: https://www.sars.gov.za/types-of-tax/personal-income-tax/filing-season/home-office-expenses/ 200 | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200 | https://www.sars.gov.za/wp-content/uploads/Legal/Notes/LAPD-IntR-IN-2012-28-Home-Office-Expenses-Deductions.pdf 200
Notes: SARS's page and IN 28 are written for persons in employment or holding an office. The entry separates: sole proprietor (section 23(b) tests: specifically equipped, regularly and exclusively used) and an owner paid a salary by their own company (employee tests, more than 50% of duties at home). The bond-interest rule is reported as SARS frames it, for people in employment, and the reader is sent to a practitioner. The R2 million primary residence exclusion figure was left out. Small items under R7 000 written off in full: Gen09. Owner should get a practitioner to confirm whether bond interest is deductible for a self-employed person; I could not confirm that from a SARS page today. specialist_review yes: tax.

### how-to-claim-business-use-of-a-car
Demand evidence: https://taxfaculty.ac.za/faq/general_faqs/solution/1366 (a real question put to The Tax Faculty by a sole proprietor about claiming vehicle travel expenses); also https://taxfaculty.ac.za/faq/general_faqs/solution/1712
Sources checked: https://www.sars.gov.za/types-of-tax/personal-income-tax/travel-e-log-book/ 200 | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200 | https://taxfaculty.ac.za/faq/general_faqs/solution/1366 200 | https://taxfaculty.ac.za/faq/general_faqs/solution/1712 200
Notes: SARS's logbook page is written for travel-allowance recipients; the logbook content rules are applied to business use generally. The rule that a sole proprietor must use actual costs (sections 11(a), 11(d), 11(e), 24J, private part removed under 23(g)) and cannot use the cost scale comes from The Tax Faculty (a tax education body), whose answers are dated to the 2020 and 2021 tax years. No SARS page confirming this for sole proprietors was found today: worth the specialist's check. VAT input tax on motor cars denied: Gen09. The company-car sentence is deliberately general (no fringe benefit mechanics, which I did not confirm on a SARS page today). specialist_review yes: tax.

### what-happens-if-i-file-a-tax-return-late
Demand evidence: https://www.sars.gov.za/faq/why-have-i-been-charged-an-administrative-penalty/ (SARS FAQ "Why have I been charged an Administrative Penalty?")
Sources checked: https://www.sars.gov.za/individuals/what-if-i-do-not-agree/request-for-remission-of-administrative-non-compliance-penalty/ 200 | https://www.sars.gov.za/faq/why-have-i-been-charged-an-administrative-penalty/ 200 | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200 | https://www.sars.gov.za/about/sars-tax-and-customs-system/budget/budget-2026-frequently-asked-questions/ 200 | https://www.sars.gov.za/businesses-and-employers/manage-your-tax-compliance-status/ 200 | https://www.sars.gov.za/targeting-tax-crime/scams-and-phishing/ 200
Notes: R250 to R16 000 a month (stated for income tax returns only, as SARS ties it to income tax returns), up to 35 months, company final demand plus 21 business days, remission conditions, deferred arrangement, agent appointment (employer): SARS remission page. 10% late payment penalty stated only for VAT (Gen09) and provisional tax (SARS Budget 2026 FAQ); not extended to PAYE or other taxes. Interest rate left out. specialist_review yes: tax.

### how-to-respond-to-a-sars-verification-or-audit-letter
Demand evidence: https://www.sars.gov.za/individuals/what-if-i-do-not-agree/being-audited-or-selected-for-verification/ (SARS Q&A page built around "What must I do if I am selected for verification?" and "What steps should I take if I am selected for an audit?")
Sources checked: https://www.sars.gov.za/individuals/what-if-i-do-not-agree/being-audited-or-selected-for-verification/ 200 | https://www.sars.gov.za/individuals/what-if-i-do-not-agree/objections/ 200 | https://www.sars.gov.za/targeting-tax-crime/scams-and-phishing/ 200 | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200
Dropped: https://www.sars.gov.za/individuals/what-if-i-do-not-agree/request-for-correction/ (404); https://www.sars.gov.za/legal-counsel/voluntary-disclosure-programme/ (redirected to an unrelated news item, not used)
Notes: 21 business days verification target, file formats and limits, 30 business days to 12 months audit, at least 21 business days to answer audit findings, 200% understatement penalty: SARS audit page (last updated 24/01/2024, so slightly older). 80 business days objection: SARS objections page. Consistent with business-tax-deductions-and-record-keeping Step 7. specialist_review yes: tax.

### what-is-a-tax-compliance-status-pin
Demand evidence: https://www.sars.gov.za/businesses-and-employers/manage-your-tax-compliance-status/ (SARS page with a public FAQ list on TCS and the PIN)
Sources checked: https://www.sars.gov.za/businesses-and-employers/manage-your-tax-compliance-status/ 200 | https://www.sars.gov.za/individuals/manage-your-tax-compliance-status/how-to-request-your-tax-compliance-status/ 200 | https://www.sars.gov.za/individuals/manage-your-tax-compliance-status/how-to-verify-tax-compliance-status/ 200
Dropped: https://www.sars.gov.za/tax-compliance-status/ (resolves to a 2021 news item, not the TCS page)
Notes: No PIN validity period stated, because no SARS page read today gives one. Good Standing replaces Tender (SARS). The list of who asks for it (government, large customers, funders) is general; SARS says "any third party (an organisation or government)". Linked solutions sars-compliance-for-small-businesses and selling-to-government. specialist_review yes: tax compliance.

### how-do-company-owners-take-dividends
Demand evidence: https://www.sars.gov.za/faq/faq-who-is-liable-for-the-dividends-tax/ (SARS FAQ "Who is liable for the Dividends Tax?")
Sources checked: https://www.sars.gov.za/types-of-tax/dividends-tax/ 200 | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/DT-GEN-01-G03-A-Quick-Guide-to-Dividends-Tax-External-Guide.pdf 200 | https://www.sars.gov.za/wp-content/uploads/Ops/Guides/Legal-Pub-Guide-Gen09-Tax-Guide-for-Small-Businesses.pdf 200 | https://www.gov.za/documents/companies-act 200 (Act PDF linked from it, https://www.gov.za/sites/default/files/gcis_document/201409/321214210.pdf, 200; sections 4, 46 and 77(3)(e)(vi) read)
Dropped: https://www.acts.co.za/companies-act-2008/46_distributions_must_be_authorised_by_board (200 and correct, but replaced by the official gov.za copy)
Notes: 20% rate, withholding by the company, payment with DTR01/DTR02 by the last day of the following month: SARS dividends tax page. Local dividends generally exempt from normal tax for shareholders: Gen09 (comparison table). The gov.za PDF is the Act as originally published (2008); the Companies Amendment Acts of 2024 were not checked against sections 4 and 46, so the specialist should confirm the current wording. Turnover tax and dividends: SARS's quick guide (Revision 2, older) shows a capped exemption for shareholders of a registered micro business; the entry says "limited exemption" without a figure. Low or no interest shareholder loans as deemed dividends: quick guide (section 64E(4)). Salary versus dividend comparison left to an accountant, consistent with the published "how much should I pay myself" question. specialist_review yes: tax and company law.

Checker: all 10 b4 files pass `php artisan knowledge:questions --dry` when run on a folder holding only them. Run on the shared entries folder, the checker fails on warning-signs-a-business-is-in-financial-trouble.md ("free"), which is not a b4 file and was not touched.

### should-i-take-a-business-loan
Demand evidence: no direct evidence found that loads (an Inc. article and several US bank guides built around this question appeared in search results, but inc.com returns 403 to automated checks). Written as a core question for a trading business.
Sources checked: https://www.sba.gov/business-guide/plan-your-business/fund-your-business 200 | https://www.ncr.org.za/documents/Media%20Release%20-%20Fake%20CPs%20and%20Upfront%20Payment.pdf 200 | https://ncr.org.za/documents/pages/Brochures/brochure5.pdf 200 | https://www.standardbank.co.za/southafrica/business/bizconnect/help-me-grow-my-business/articles/how-to-prepare-your-application-to-get-a-business-loan 200
Notes: No interest rates or fees given. Marked South Africa and specialist_review yes because it relies on the NCA's ban on upfront loan fees (NCR media release, April 2020). The upfront-fee rule comes from an NCR release aimed at consumers; the business-credit and invoice-finance solutions note that many company loans (juristic persons above the R1 000 000 threshold, or agreements of R250 000 and more) fall outside the NCA, so whether the statutory ban covers every business loan is uncertain. The answer presents it as the NCR's statement and as a scam sign. Possibly outdated solution: invoice-finance-and-factoring says a lender must register with the NCR once it has 100 agreements or a loan book above R500 000; the NCR release read today says everyone giving credit must be registered. Worth an owner or specialist check of the current registration rule.

### what-do-banks-look-at-before-lending
Demand evidence: https://knowledge.finfind.co.za/what-banks-look-for (SA SMME finance-readiness site answering exactly this question)
Sources checked: https://www.standardbank.co.za/southafrica/business/bizconnect/help-me-grow-my-business/articles/how-to-prepare-your-application-to-get-a-business-loan 200 | https://www.sedfa.org.za 200 | https://www.experian.co.za/business/better-decisions-with-data/verification-services/business-credit-reports 200 | https://www.sars.gov.za/individuals/manage-your-tax-compliance-status/ 200
Dropped: https://www.banking.org.za/wp-content/uploads/2019/04/Hurdles-in-SME-Financing-Final-Report.pdf (loads, but text could not be extracted here to confirm the decline reasons, so not cited); Finfind used as demand only (it is a funding-matching service).
Notes: Personal credit report access and cost not stated (not verified). SARS TCS page used is under the "individuals" path but describes TCS generally.

### what-documents-do-i-need-for-a-business-loan
Demand evidence: https://www.standardbank.co.za/southafrica/business/bizconnect/help-me-grow-my-business/articles/how-to-prepare-your-application-to-get-a-business-loan (bank guide and loan checklist written for this question)
Sources checked: https://www.sedfa.org.za 200 | https://www.standardbank.co.za/southafrica/business/bizconnect/help-me-grow-my-business/articles/how-to-prepare-your-application-to-get-a-business-loan 200 | https://www.sars.gov.za/individuals/manage-your-tax-compliance-status/ 200 | https://pmg.org.za/committee-meeting/35348/ 200
Dropped: https://www.nefcorp.co.za/products-services/funding-criteria/ (200, but lists assessment criteria, not documents, so it did not support the claim)
Notes: Bank statement months differ by lender (SEDFA 3 to 6, Standard Bank 6); the answer says so instead of giving one number. SEDFA still says "tax clearance certificate"; the answer explains SARS now uses Tax Compliance Status PINs. Overlaps a sibling entry what-is-a-tax-compliance-status-pin written by another agent; consider linking it in related.

### should-i-lease-or-buy-equipment
Demand evidence: https://business.gov.au/finance/leasing-or-buying-vehicles-and-equipment (government page answering this question; banks in NZ and AU publish the same guide)
Sources checked: https://business.gov.au/finance/leasing-or-buying-vehicles-and-equipment 200 | https://www.anz.co.nz/business/bizhub/money-management-for-business/financing-your-business/own-or-lease-equipment/ 200
Notes: Kept General. South African tax treatment (wear-and-tear allowances, section 12E for small business corporations, lease versus instalment sale, VAT) deliberately left to the accountant: only seen in search summaries, not confirmed on SARS pages today. Owner may want an SA-specific follow-up question on this.

### how-to-use-an-overdraft-or-business-credit-card-safely
Demand evidence: no direct evidence found that loads (NAB's overdraft guide and several "overdraft tips" pages appeared in search results; NAB returns 403 to automated checks). Written as a core question for a trading business.
Sources checked: https://www.standardbank.co.za/southafrica/business/products-and-services/borrow-for-your-needs/business-loans/business-overdraft 200 | https://business.nedbank.co.za/small-business/payments/card-solutions/small-business-credit-card.html 200 | https://ncr.org.za/documents/pages/Brochures/brochure5.pdf 200
Dropped: https://businesswales.gov.wales/businessfinance/node/17 (403)
Notes: Fee figures (Standard Bank R69 monthly, 1.26% initiation) left out on purpose; they change. Nedbank "up to 55 days" and "5% minimum" are as read on 2026-12-13. Kept General because no SA law is relied on, but both product examples are SA banks. Links invoice-finance-and-factoring (step 7 points slow-payer gaps to it) and business-credit-and-debt-options.

### warning-signs-a-business-is-in-financial-trouble
Demand evidence: https://business.gov.au/finance/financial-trouble/warning-signs-your-business-is-in-financial-trouble (government page titled with this question)
Sources checked: https://business.gov.au/finance/financial-trouble/warning-signs-your-business-is-in-financial-trouble 200 | https://www.gov.uk/guidance/director-information-hub-signs-of-company-distress 200 | https://www.acts.co.za/Companies_Act_2008/128_application_and_definitions_applicable_to_chapter 200 | https://www.acts.co.za/Companies_Act_2008/22_reckless_trading_prohibited 200 | https://www.sars.gov.za/guide-to-deferral-of-payment-arrangements-on-efiling/ 200 | https://ncr.org.za/documents/pages/Brochures/brochure5.pdf 200
Notes: specialist_review yes (Companies Act s128 six-month test and s22 reckless trading). Consistent with business-credit-and-debt-options. ASIC and business.govt.nz pages seen only in search, not cited.

### should-i-reinvest-profit-or-take-it-out
Demand evidence: https://www.maya.ph/business/stories/should-you-reinvest-profits-or-pay-yourself-a-guide-for-small-business-owners (article titled with this question; Gusto and ANZ publish similar)  [weak: a Philippine fintech blog, status-checked 200 only; no SA official FAQ found]
Sources checked: https://www.sars.gov.za/types-of-tax/dividends-tax/ 200 (rate 20% for dividends paid on or after 22 February 2017; page updated 19/08/2026) | https://www.acts.co.za/companies-act-2008/46_distributions_must_be_authorised_by_board 200 | https://www.acts.co.za/companies-act-2008/4_solvency_and_liquidity_test 200 | https://www.anz.com.au/business/business-hub/running-business/run/business-owners-pay-themselves/ 200
Notes: specialist_review yes (dividends tax, Companies Act s46 and s4). Deliberately does not cover how a sole proprietor's drawings are taxed or shareholder loan accounts (not verified here); the published question how-much-should-i-pay-myself-from-my-business covers personal pay. Could link it in related.

### how-to-protect-my-business-from-payment-fraud
Demand evidence: https://www.standardbank.co.za/southafrica/business/bizconnect/help-me-manage-my-business/guides/It-takes-a-phone-call-to-avoid-this-scam (SA bank guide on changed-bank-details fraud aimed at businesses)
Sources checked: https://www.standardbank.co.za/southafrica/business/bizconnect/help-me-manage-my-business/guides/It-takes-a-phone-call-to-avoid-this-scam 200 | https://www.sabric.co.za/how-to-stay-safe/ 200 | https://personal.nedbank.co.za/home/fraud-awareness/schemes-and-scams.html 200
Dropped: SABRIC Annual Crime Statistics 2025 PDF (200, but text could not be extracted here, so no loss figures used)
Notes: No statistics given. Short by design: links small-business-cybersecurity-baseline for the full security side.

### how-to-handle-cash-safely-in-a-small-shop
Demand evidence: https://www.saps.gov.za/alert/carrycash_safely.php (SAPS page with a section of tips for cash-based small businesses)
Sources checked: https://www.saps.gov.za/alert/carrycash_safely.php 200 | https://www.resbank.co.za/en/home/what-we-do/banknotes-and-coin/Use-of-banknotes 200
Dropped: https://afs.ucdavis.edu/finance/controls-accountability/int-controls/practices/cash (403); vendor POS guides (sell the product)
Notes: The till routine (float, daily cash-up, two-person count) is standard practice with no official SA source cited. The SAPS site's TLS chain fails in some fetch tools (WebFetch) but curl returns 200. The SARB page names "look, feel and tilt" but does not explain each check.

### how-to-work-out-what-my-business-is-worth
Demand evidence: https://business.gov.au/finance/funding/value-your-business (government page on this question)
Sources checked: https://business.gov.au/finance/funding/value-your-business 200 | https://www.commbank.com.au/business/articles/how-to-value-a-business.html 200
Dropped: https://www.score.org/resource/business-valuation (403 to the fetch tool)
Notes: No industry multiples given (they vary and would be invented). Example figures (R200 000 profit, 25% return) are a made-up worked example. No SA-specific source found; General.

