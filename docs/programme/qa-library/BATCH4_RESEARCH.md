# Public questions library: batch 4 research log (people and staff)

Brief: `~/Dot/briefs/INFODOT_PUBLIC_QA_LIBRARY.md`. Batch 4, researched on 2026-12-13 by five research passes (hiring, pay and employer duties, managing day to day, leave and ending employment, other help and safety). Same method as the pilot (`PILOT_RESEARCH.md`). South African labour law read in the Act (amended text on Acts Online, Parliament's copy of amending Acts) or the department's own page; the 2025 Code of Good Practice: Dismissal read from the gazette scan. 128 cited links, all HTTP 200 on 2026-12-13. 39 answers marked for a specialist, 34 labelled South Africa. The minimum wage figure (R30,23 an hour from 1 March 2026) was checked on the Department of Employment and Labour's statement.

## Flagged for the owner or a specialist

- Live solution `leave-and-working-hours-bcea`: overtime cap, sick pay withholding wording, birth of a child under family responsibility leave, small-employer exemption, parental leave sharing.
- Live solution `fair-discipline-and-dismissal-procedure`: says it does not cover retrenchment; the 2025 Code now does.
- Parental leave follows the Constitutional Court's interim order of 3 October 2025 (Van Wyk).

# Writer d1 log: hiring and starting someone (batch 4)

General notes for all ten entries:
- nibusinessinfo.co.uk returns 403 to the WebFetch tool but 200 to a normal browser request (curl with a browser user agent). Every nibusinessinfo page cited was read via curl and checked 200.
- ccma.org.za and smelaboursupport.org.za returned 403 to every request, so neither is cited.
- The Code of Good Practice: Dismissal gazette PDF (GG 53294) is a scanned image. I OCR'd it locally (macOS Vision) and read the probation items 14 to 18, the small-business paragraph and the notice page directly. The notice says the Code takes effect on its date of publication (4 September 2025) and repeals Schedule 8 and the 1999 operational requirements code. This agrees with the hiring-your-first-employee and fair-discipline-and-dismissal-procedure solutions (no contradiction found).
- No minimum wage figure is given in any entry; each points to labour.gov.za or the hiring solution.
- No commercial job boards, salary figures or survey numbers are named.
- The word "freelancer" is avoided (it contains "free").
- specialist_review rule used: yes for any entry that states a legal duty or names a law (Q1, Q2, Q4, Q5, Q6, Q7, Q9, Q10); no for Q3 and Q8, which make no legal claims. Q3 is jurisdiction South Africa but practical, so it has no closing disclaimer line, following the existing SA entries with specialist_review no (for example qa-batch2 how-to-handle-cash-safely-in-a-small-shop).
- Solutions linked but only skimmed or not read in full: coida-and-workplace-safety-basics, popia-for-small-businesses, writing-sops-that-get-used. The entries only point to them and repeat none of their detail.
- Every file passed `php artisan knowledge:questions --dry` in a scratch folder with the 136 written questions (146 parse and check).

### when-to-hire-your-first-employee
Demand evidence: https://web.uri.edu/risbdc/when-to-hire-your-first-employee-a-guide-for-rhode-island-small-business-owners/ (a Small Business Development Center, SBA co-funded, publishes a dedicated guide on this exact question; search results show many similar guides). No forum thread found.
Sources checked: https://www.nibusinessinfo.co.uk/content/recruiting-new-staff-and-other-alternatives 200 | https://business.gov.au/people/employees/workforce-planning 200 | https://web.uri.edu/risbdc/when-to-hire-your-first-employee-a-guide-for-rhode-island-small-business-owners/ 200 | https://www.sba.gov/business-guide/manage-your-business/hire-manage-employees 200
Dropped: none
Notes: General, specialist_review yes (names SA employer duties). The SA duties are only named and the hiring-your-first-employee solution is linked. The catering example is made up and uses no statistics.

### how-to-write-a-job-advert
Demand evidence: https://www.acas.org.uk/recruitment/how-to-advertise-a-job and https://www.nibusinessinfo.co.uk/content/advertise-job-vacancy (official advice services keep dedicated guides). No direct question thread found.
Sources checked: https://www.acas.org.uk/recruitment/how-to-advertise-a-job 200 | https://www.acas.org.uk/job-description-templates 200 | https://business.gov.au/people/employees/interview-and-recruit-employees 200 | https://www.nibusinessinfo.co.uk/content/advertise-job-vacancy 200 | https://api.acts.co.za/employment-equity-act-1998/6__prohibition_of_unfair_discrimination.php 200 | https://api.acts.co.za/employment-equity-act-1998/9__applicants.php 200
Dropped: none
Notes: General with one sentence on SA's Employment Equity Act ss 6 and 9 (read from the Acts Online text: s9 says "employee" includes an applicant for ss 6 to 8). specialist_review yes for consistency with the interview entry.

### where-to-find-staff-in-south-africa
Demand evidence: no direct evidence found. The closest is https://www.dailymaverick.co.za/article/2025-03-19-haibo-why-is-hiring-still-so-hard/ (on SMEs struggling to hire), but it is a job board's sponsored piece, so it is not cited.
Sources checked: https://www.gov.za/news/media-statements/employment-and-labour-urges-employers-use-public-employment-services-unit 200 | https://essa.labour.gov.za 200 | https://www.sayouth.mobi 200 | https://www.yes4youth.co.za 200 | https://business.gov.au/people/employees/interview-and-recruit-employees 200
Dropped: none cited and dropped; job-board vendor pages (Pnet, Payoneer, staffing directories) not used.
Notes: The ESSA statement is from May 2023 (North West PES unit), so the answer says "a 2023 statement" and "at the time of writing" for the site; essa.labour.gov.za loads but only shows a redirect page to the application, so I could not see the employer screens. The department's own wording leans on no-cost language; none of it is used. SA Youth's site shows Harambee in the footer and a "Partner with us" link that I did not open; the answer says only that the site has such a link. YES fees for small businesses are not stated (the site says the fee depends on company size, amounts not shown). specialist_review no (practical, not legal).

### how-to-interview-someone-for-a-job
Demand evidence: https://www.acas.org.uk/recruitment/interviewing-job-applicants (official guidance page on this question). No direct question thread found.
Sources checked: https://www.acas.org.uk/recruitment/interviewing-job-applicants 200 | https://business.gov.au/people/employees/interview-and-recruit-employees 200 | https://api.acts.co.za/employment-equity-act-1998/6__prohibition_of_unfair_discrimination.php 200 | https://api.acts.co.za/employment-equity-act-1998/9__applicants.php 200
Dropped: https://www.acas.org.uk/recruitment/choosing-who-to-interview (loads 200 but nothing from it was used)
Notes: General, specialist_review yes because it names discrimination grounds from EEA s6 (pregnancy, marital status, family responsibility, age, disability, religion, HIV status are all in s6(1)). The 1 to 5 score sheet follows business.gov.au's shortlisting matrix. "Paid or reasonable work test" is general practice, not from a source.

### how-to-check-references-before-hiring
Demand evidence: https://www.nibusinessinfo.co.uk/content/pre-employment-checks-checking-references (official guide); search results show many employer guides on reference questions. No forum thread found.
Sources checked: https://www.nibusinessinfo.co.uk/content/pre-employment-checks-checking-references 200 | https://www.acas.org.uk/recruitment/offering-someone-a-job 200 | https://www.acas.org.uk/reference-request-letter-template 200 | https://business.gov.au/people/employees/interview-and-recruit-employees 200
Dropped: none
Notes: General, specialist_review yes (POPIA). POPIA is named in one sentence and the popia-for-small-businesses solution linked; no POPIA sections cited (I could not reach the section text on Acts Online). UK points left out: right-to-work checks and the FCA/PRA reference duty. The advice to phone the business's main number is common practice, not from a source.

### what-should-an-employment-contract-include
Demand evidence: https://wageindicator.org/en-za/work-in-south-africa/labour-law/contracts-and-dismissals/ (SA worker and employer information site with a section on written particulars).
Sources checked: https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_29__written_particulars_of_employment 200 | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_37__notice_of_termination_of_employment 200 | https://www.labour.gov.za 200
Dropped: none
Notes: specialist_review yes. All 16 items of s29(1) and ss(2) to (4) are taken from the Acts Online text. Notice periods are from s37(1), including farm and domestic workers (four weeks after six months) and the collective agreement exception in s37(2). The fewer-than-five-employees exemption mentioned in the hiring-your-first-employee solution is NOT repeated: I could not find it in s29 itself (it comes from elsewhere and I did not verify it). The solution may be right, but its claim was not checked here. No minimum wage figure is given.

### probation-for-new-employees-south-africa
Demand evidence: https://wageindicator.org/en-za/work-in-south-africa/labour-law/contracts-and-dismissals/ (has a "Probation Period" section). Search results show many SA pages answering "how long can probation be" (labourguide, recruitment sites; these return 403 or are commercial, so not cited).
Sources checked: https://www.gov.za/sites/default/files/gcis_document/202509/53294gen3470.pdf 200 (OCR read: items 14 to 18, small businesses paragraph, notice page) | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_37__notice_of_termination_of_employment 200
Dropped: CCMA probation info sheet (ccma.org.za 403); labourguide.co.za (403); https://www.rsm.global/southafrica/insights/legal-insights/axe-falls-differently-decoding-new-era-fair-dismissals-south-africa (200 and consistent, but removed because the gazette text itself was read)
Notes: specialist_review yes. The answer says "published on 4 September 2025"; the gazette notice says the Code takes effect on its date of publication. No maximum probation length is given because the Code sets none. "Every two to four weeks" for check-ins is a practical suggestion, not from the Code.

### how-to-help-a-new-employee-settle-in
Demand evidence: https://www.acas.org.uk/inductions/planning-an-induction-programme (official guide on this exact topic). No direct question thread found.
Sources checked: https://www.acas.org.uk/inductions/planning-an-induction-programme 200 | https://www.acas.org.uk/template-checklist-for-induction-of-new-staff 200 | https://www.nibusinessinfo.co.uk/content/preparing-induction 200 | https://business.gov.au/people/employees/onboard-new-employees 200
Dropped: none
Notes: General. UK items (P45, National Insurance) are replaced with "payroll details". The coida-and-workplace-safety-basics solution is linked for SA safety duties.

### hiring-family-or-friends
Demand evidence: https://www.nibusinessinfo.co.uk/content/employing-family-members (official guide with several sub-pages); search results show recurring articles from small business support bodies (SCORE) and community threads (Indie Hackers). Both return 403, so neither is cited.
Sources checked: https://www.nibusinessinfo.co.uk/content/employing-family-members 200 | https://www.nibusinessinfo.co.uk/content/what-consider-employing-family-members 200 | https://www.nibusinessinfo.co.uk/content/minimising-risks-employing-family-members 200 | https://www.nibusinessinfo.co.uk/content/preventing-communication-breakdowns-family-employees 200
Dropped: none
Notes: General. The NI "84% of small businesses" figure and Gusto's survey percentages are left out. The source's HMRC point is generalised to "tax authorities". SA duties are named in one sentence with the hiring solution linked; specialist_review yes.

### hiring-someone-with-no-experience-and-training-them
Demand evidence: no direct evidence found from an official or community source. Search results show recurring employer articles (ADP, Snagajob, SEEK) on hiring candidates without experience, but they are vendors, so not cited.
Sources checked: https://www.nibusinessinfo.co.uk/content/develop-staff-training-plan 200 | https://www.nibusinessinfo.co.uk/content/training-methods-fit-your-business 200 | https://www.nibusinessinfo.co.uk/content/reduce-staff-turnover-developing-employee-skills 200 | https://www.acas.org.uk/inductions/planning-an-induction-programme 200
Dropped: none
Notes: General. The SA schemes (ETI, YES, SETA learnerships) are only named, with the government-incentives-and-employment-subsidies solution linked. specialist_review yes (minimum wage point). The minimum wage sentence tells readers to check the minimum pay rules for trainees and learners in their country; I did not re-read the National Minimum Wage Act's treatment of learnerships, so no SA-specific claim is made.

# Log d2: pay and employer duties (batch 4)

All URLs below returned HTTP 200 after redirects on 2026-12-13 (curl -L, browser user agent for labour.gov.za). Every URL in a file's Sources was read for the point used, with WebFetch or by extracting the page text, except where a line says otherwise. Demand-evidence links (legit.ng, both Sage community threads, the Sage blog, mjkinc, Nedbank, smesouthafrica, businesspartners) were only status-checked and seen in search results; they are not cited in the answers. Statute sections are from the consolidated text on api.acts.co.za.

General notes for the owner:
- Earnings threshold mismatch: the Department's own media statement (labour.gov.za, "sets a new threshold") gives R269 900.90 a year from 1 May 2026. The gazette as reported by Sage, CMS and DLA Piper gives R269 600.90. The two existing solutions say R269,600 (hiring-your-first-employee) and R269,600.90 (leave-and-working-hours-bcea). I left the figure out of every answer and pointed readers to the Department. The Department page looks like it has a typo.
- Solution leave-and-working-hours-bcea, Step 3, is out of date: it says overtime is capped at "three hours a day or ten hours a week". BCEA section 10(1) as amended in 2002 caps overtime at ten hours a week only, and section 10(1A) says an overtime agreement may not allow more than 12 hours' work in a day. The solution's sourced PDF is the 1997 text.
- Solution leave-and-working-hours-bcea, Step 8, calls the under-five-employees relaxation something "not to rely on". The current consolidated text of BCEA section 28(2) does excuse employers with fewer than five employees from sections 29(1)(n) to (p), 30, 31 and 33. hiring-your-first-employee states this correctly. My payslip answer says so and recommends payslips anyway.
- Government UIF service page (unemployment benefits) says apply within six months; the Act (section 17(2), as amended in 2016) says 12 months. I used the Act.
- A 2027 minimum wage adjustment notice is on labour.gov.za (invitation for representations by 11 January 2027), but the PDF could not be read here, so the answers only say the rate is usually adjusted each March.

### what-is-the-national-minimum-wage-south-africa
Demand evidence: https://www.vukuzenzele.gov.za/how-understand-impact-national-minimum-wage (government newspaper explainer, March 2026, on who the minimum wage applies to and what counts)
Sources checked: https://www.labour.gov.za/Media-Desk/Media-Statements/Pages/Minister-of-Employment-and-Labour,-Meth-increases-the-statutory-National-Minimum-Wage-to-R30,23-per-hour.aspx 200 (R30,23 from 1 March 2026, exclusions, volunteers, cannot be varied, unilateral change is unfair labour practice) | https://www.gov.za/sites/default/files/gcis_document/202602/54075rg11941gon7083.pdf 200 (gazette; content confirmed through search, PDF not machine-readable here) | https://api.acts.co.za/national-minimum-wage-act-2018/n1401_2__application_for_exemp.php 200 (exemption application, affordability, consultation)
Dropped: https://www.labour.gov.za/national-minimum-wage (401) | NMW Act PDF on labour.gov.za (link serves a logo file)
Notes: Rate confirmed on the Department's own page. Weekly figure R1 360,35 is my arithmetic (45 x R30,23), matching what search showed for the Department's flyer. specialist_review yes: employment law.

### how-to-register-as-an-employer-for-uif-and-paye
Demand evidence: https://www.gov.za/services/services-residents/world-work/uif/register-uif (government service page for this task); https://communityhub.sage.com/za/sage-vip-payroll-hr/f/general-discussion/191356/uif-declarations (payroll forum thread on UIF declarations)
Sources checked: https://www.sars.gov.za/types-of-tax/pay-as-you-earn/registering/ 200 (21 business days, eFiling, EMP101e, RAV01) | https://www.sars.gov.za/types-of-tax/unemployment-insurance-fund/ 200 (1% + 1%, R17 712 ceiling from 1 June 2021, under 24 hours excluded, SARS vs UI Commissioner) | https://www.sars.gov.za/types-of-tax/skills-development-levy/ 200 (1%, R500 000) | https://api.acts.co.za/unemployment-insurance-act-2001/56__information_to_be_supplied_by_employer.php 200 (declare names, ID numbers, pay; before the seventh of each month) | https://www.gov.za/services/services-residents/world-work/uif/register-uif 200 | https://www.gov.za/news/media-statements/minister-nomakhosazana-meth-corrects-misinformation-regarding-uif-online 200 (employer functions on legacy portal, migration to UIF Online scheduled by August 2026)
Notes: I did not name uFiling or UIF Online as the employer channel because I could not confirm whether the August 2026 migration happened. COIDA deadline left unstated (I did not verify it myself; the hiring solution gives seven days). Linked the payroll solution and did not repeat EMP201/EMP501 detail. specialist_review yes: tax and employment law.

### how-to-make-a-payslip-and-what-it-must-show
Demand evidence: https://www.legit.ng/world/1738929-south-africa-sets-what-information-employer-give-worker-payday/ (news piece on what a South African payslip must show)
Sources checked: https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_33__information_about_remuneration 200 | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_28__application_of_this_chapter.php 200 (under 24 hours a month excluded; s33 does not apply to employers with fewer than five employees) | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_34__deductions_and_other_acts_concerning_remuneration 200 | https://www.sars.gov.za/types-of-tax/unemployment-insurance-fund/ 200
Dropped: https://www.news24.com/drum/Newsletter/how-to-understand-your-payslip-20210217 (404)
Notes: The line that an emailed or printed payslip works is my practical reading; section 33 only says "in writing" and sets where and when it is given. Record-keeping periods left general (BCEA three years, SARS five years per the existing solutions, not re-read by me). specialist_review yes.

### how-to-work-out-overtime-pay
Demand evidence: https://www.sage.com/en-za/blog/overtime-commission-and-bonuses-what-you-need-to-know/ (payroll provider explainer answering this question; used for demand only)
Sources checked: https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_10__overtime 200 (10 hours a week, 12 hours a day, 1.5x, time-off options, lapse after one year) | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_35__calculation_of_remuneration_and_wages.php 200 (monthly = 4 1/3 x weekly; deemed 45 hours) | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_9__ordinary_hours_of_work.php 200 | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_6__application_of_this_chapter.php 200 | https://www.labour.gov.za/Media-Desk/Media-Statements/Pages/Department-of-Employment-and-Labour-sets-a-new-threshold-in-the-protection-of-employees-.aspx 200
Notes: Example arithmetic checked: R7 000 x 3 / 13 = R1 615,38; / 45 = R35,90; x 1,5 = R53,85; x 6 = R323,08. Threshold figure left out (see general notes). Also see the out-of-date "three hours a day" in the leave solution. specialist_review yes.

### what-to-pay-staff-for-public-holidays-and-sundays
Demand evidence: https://communityhub.sage.com/za/sage-vip-payroll-hr/f/general-discussion/266444/public-holidays/640212 (payroll forum thread on public holiday pay)
Sources checked: https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_16__pay_for_work_on_sundays 200 | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_18__public_holidays 200 | https://www.labour.gov.za/Media-Desk/Media-Statements/Pages/Department-of-Employment-and-Labour-sets-a-new-threshold-in-the-protection-of-employees-.aspx 200 (s9 to s16 and s18(3) excluded above threshold) | https://www.gov.za/about-sa/public-holidays 200 (12 holidays, Sunday to Monday rule; the 2026 list also shows an extra declared day, "10 August: Public holiday", which supports the line about extra holidays)
Dropped: labourguide.co.za section 18 guide (403)
Notes: The sentence that a monthly-paid employee who works a public holiday gets at least one extra day's wage on top of salary is my reading of s18(2)(b) (double the day's wage, with the normal day already in the salary); it matches the press commentary I saw. Please have the specialist confirm. Example arithmetic: R35,90 x 2 x 5 = R358,97; normal 9-hour day R323,08. specialist_review yes.

### how-much-to-pay-my-first-employee
Demand evidence: https://smesouthafrica.co.za/tips-for-hiring-your-first-employee (SME support site on hiring a first employee, including affordability); https://www.businesspartners.co.za/your-first-hire-matters-more-than-you-think-heres-how-to-get-it-right/
Sources checked: labour.gov.za minimum wage statement (above) 200 | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_29__written_particulars_of_employment 200 (particulars incl. council or sectoral determination) | https://www.sars.gov.za/types-of-tax/unemployment-insurance-fund/ 200 | https://www.sars.gov.za/types-of-tax/skills-development-levy/ 200 | https://api.acts.co.za/employment-equity-act-1998/6__prohibition_of_unfair_discrimination.php 200 (s6(4) equal pay for work of equal value)
Dropped: Stats SA QES (https://www.statssa.gov.za/?page_id=1854&PPN=P0277 and the December 2025 PDF load, but I could not read them, so no salary figures or references used); smesouthafrica hr-faqs page (404)
Notes: No salary or market rate quoted, as the brief requires. I removed a line saying the law expects written particulars to name a council or sectoral determination, because section 28(2) excuses employers with fewer than five employees from s29(1)(n). Example: 30,23 x 40 x 13/3 = R5 239,87, so "about R5 240"; R5 800 is the made-up business's offer. COIDA assessment mentioned without a figure. specialist_review yes (minimum wage, equal pay).

### do-i-have-to-pay-a-bonus-or-13th-cheque
Demand evidence: https://www.ewn.co.za/2026/12/09/year-end-bonus-what-are-your-rights (December 2026 radio interview on exactly this question, with a labour lawyer)
Sources checked: labour.gov.za minimum wage statement 200 (bonuses do not count) | https://api.acts.co.za/labour-relations-act-1995/186__meaning_of_dismissal_and_unfair_labour_practice.php 200 (s186(2)(a) benefits) | BCEA s29 200 | https://www.sars.gov.za/types-of-tax/pay-as-you-earn/ 200 (PAYE on remuneration) | SARS SDL 200 (SDL includes bonuses) | EWN 200 (no statutory right; contract, collective agreement or policy; CCMA after internal grievance)
Dropped: Cliffe Dekker Hofmeyr 2020 alert (403), Polity (403), GoLegal (403), IOL Labour Court 13th cheque story (403). I did not mention the 2026 Labour Court case because I could not open a report of it.
Notes: "You cannot simply stop it" for a contractual 13th cheque is general contract law, not a statute I read; press coverage reports a 2026 Labour Court ruling to that effect, but I could not open it. The private security sectoral determination has an annual bonus clause (seen in the acts.co.za index), which supports "a sectoral determination may set one"; not cited separately. Whether a bonus is a "benefit" under s186(2)(a) is a contested legal point; the answer says only that disputes about benefits can be unfair labour practices. specialist_review yes.

### how-to-pay-part-time-and-casual-staff
Demand evidence: https://mjkinc.co.za/employment-contracts/part-time-and-casual-work (law firm page answering this question)
Sources checked: https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_9a__daily_wage_payment.php 200 (four-hour rule below threshold) | BCEA s6 200, https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_19__application_of_this_chapter.php 200, BCEA s28 200, https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_36__application_of_this_chapter.php 200 (under 24 hours excluded from chapters 2, 3, 4, 5) | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_20__annual_leave.php 200 (1 hour per 17 hours by agreement) | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_32__payment_of_remuneration 200 | https://api.acts.co.za/labour-relations-act-1995/198c__part-time_employment_of_.php 200 (equal treatment and its exclusions) | https://api.acts.co.za/unemployment-insurance-act-2001/3__application_of_this_act.php 200 | labour.gov.za minimum wage statement 200
Notes: Open legal point for the specialist: section 9A (four-hour minimum) sits in BCEA Chapter Two, and section 6(1)(c) excludes people working under 24 hours a month from that chapter, so it is unclear whether the four-hour rule covers them. The answer says this is not settled and recommends paying four hours. Read employee-or-independent-contractor before linking; the answer is consistent with its section 200A presumption. s36 (termination chapter) was checked but not listed in Sources to keep the list short. The minimum wage applies regardless of the 24-hour line (the Department says it covers all workers). specialist_review yes.

### how-uif-works-when-an-employee-leaves-is-ill-or-pregnant
Demand evidence: https://www.gov.za/services/services-residents/world-work/uif/uif-unemployment-benefits and https://www.gov.za/services/services-residents/world-work/uif/illness-benefits-uif (government service pages for these claims)
Sources checked: UI Act sections 12, 13, 16, 17, 20, 22, 24, 25 on api.acts.co.za, all 200 (benefit types; 1 day per 4 days, max 365 in four years; unemployment more than 14 days, work-seeker, apply within 12 months; illness 7 days or more, apply within 6 months; maternity up to 17,32 weeks, 13 weeks' employment, apply within 12 months of birth, total not more than normal pay) | gov.za UIF unemployment and illness pages 200 (resignation not covered; illness only when pay is below normal) | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_42__certificate_of_service.php 200
Dropped: the UIF online service as a channel to name (no current source); Western Cape claiming UIF page (200 but looks dated, e.g. cheque payments and an illness waiting period that conflicts with the Act); UI Amendment Act 2016 PDF (not readable here)
Notes: Benefit percentages left out; the leave solution gives 66% for maternity from the 2016 Amendment Act, which I could not read. The parental leave sentence relies on the leave solution's report of Van Wyk v Minister of Employment and Labour [2025] ZACC 20; I did not open the judgment, so please check it. UIF form names (UI-19 and others) not named because I could not confirm current versions. Another batch 4 writer has maternity-and-parental-leave-rights-south-africa; the editor may want to link them. specialist_review yes.

### can-i-deduct-money-from-wages-for-losses-or-damage
Demand evidence: https://personal.nedbank.co.za/learn/blog/can-your-employer-deduct-money-from-your-salary.html (bank explainer answering this question)
Sources checked: BCEA s34 200 (written consent for specified debt; loss or damage conditions; one-quarter limit; no repayment of pay except overpayment errors) | https://api.acts.co.za/basic-conditions-of-employment-act-1997/bcoe97_33a__prohibited_conduct.php 200 | https://www.labour.gov.za/DocumentCenter/Pages/Basic-Guide-to-Deductions-(Wholesale-and-Retail).aspx 200 (same conditions, worker agrees in writing, 25% cap)
Notes: Read fair-discipline-and-dismissal-procedure before linking; consistent. The Department's guide speaks of a quarter of "pay" in one place and of "net pay" in another; the Act says "remuneration in money". I used the Act's wording. "Each month" for the cap is my practical reading of the Act's limit, which applies per pay. The court route for an employee who refuses is stated only in general terms. specialist_review yes.

# Batch 4, writer d3: managing people day to day (10 questions)

General note: every "Sources checked" URL returned 200 and its content was read (WebFetch, or curl plus text extraction where WebFetch was refused or could not parse the file); nibusinessinfo.co.uk returned 403 to WebFetch but 200 to curl, and I read it through curl. The 2025 Code of Good Practice: Dismissal PDF is a scanned image with no text layer; I rendered its pages to images and read items 6 to 13 directly. ccma.org.za (403), fairwork.gov.au (connection refused), score.org (403), labourguide.co.za (403) and hbr.org (paywalled beyond the intro) could not be used as sources.

### how-to-tell-an-employee-their-work-is-not-good-enough
Demand evidence: https://www.acas.org.uk/capability-procedures (Acas page "Problems with an employee's performance", written for this question); Fair Work Australia also has a page titled "My employee isn't doing their job properly" (seen in search results, site refused connection, not used)
Sources checked: https://www.acas.org.uk/sites/default/files/2024-10/challenging-conversations-and-how-to-manage-them.docx 200 (read via textutil) | https://www.acas.org.uk/capability-procedures 200 | https://business.qld.gov.au/running-business/employing/high-performing-workplaces/staff-performance 200 | https://www.business.govt.nz/people-and-leave/resolving-employment-challenges/managing-employee-performance 200
Dropped: https://www.fairwork.gov.au/workplace-problems/common-workplace-problems/my-employee-isnt-doing-their-job-properly (connection refused)
Notes: General, specialist no: the answer covers the informal conversation only and points to the SA solution fair-discipline-and-dismissal-procedure for the formal route. No legal rule stated.

### how-to-set-clear-expectations-for-staff
Demand evidence: https://www.business.govt.nz/people-and-leave/resolving-employment-challenges (government page with the section "Set clear expectations for your employees")
Sources checked: https://business.qld.gov.au/running-business/employing/high-performing-workplaces/staff-performance 200 | https://www.business.govt.nz/people-and-leave/resolving-employment-challenges/managing-employee-performance 200 | https://www.business.govt.nz/people-and-leave/leadership-and-culture/communicating-and-giving-feedback 200 | https://www.business.govt.nz/people-and-leave/resolving-employment-challenges 200
Notes: General. Kept apart from how-to-set-customer-service-standards-for-staff (batch 3), which is in related:.

### what-to-do-about-an-employee-who-is-always-late
Demand evidence: search results show recurring SA articles on employee late-coming, e.g. https://labourguide.co.za/?p=3222 ("Are you Responsible for Your Employee Late-Coming?"; site refused automated access, seen in search results only); Acas's challenging-conversations guide uses persistent lateness as its first scenario
Sources checked: https://seifsa.co.za/wp-content/uploads/2025/09/Code-of-Good-Practice-Dismissal.pdf 200 (items 6, 8, 11, 13 read from rendered page images) | https://admin.labour.gov.za/DocumentCenter/Acts/Basic%20Conditions%20of%20Employment/Act%20-%20Basic%20Conditions%20of%20Employment.pdf 200 (section 34 read) | https://www.acas.org.uk/sites/default/files/2024-10/challenging-conversations-and-how-to-manage-them.docx 200
Dropped: labourguide.co.za (403)
Notes: South Africa, specialist yes (discipline). No statement on "no work, no pay" or deducting pay for minutes late: I only state that section 34 bars fines from wages, and tell the reader to take advice on any pay question for time not worked. The point that a health cause is handled as incapacity rather than misconduct relies on the existing solution's reading of item 21 (I did not render that page). The line that a genuine transport problem does not automatically excuse lateness is management guidance, not a legal statement; the specialist may want to review it. Consistent with fair-discipline-and-dismissal-procedure.

### how-to-deal-with-conflict-between-staff
Demand evidence: https://www.business.qld.gov.au/running-business/employing/high-performing-workplaces/conflict (government page "Managing conflict in the workplace")
Sources checked: https://www.business.qld.gov.au/running-business/employing/high-performing-workplaces/conflict 200 | https://www.acas.org.uk/mediation 200 | https://www.acas.org.uk/sites/default/files/2024-10/challenging-conversations-and-how-to-manage-them.docx 200
Notes: General, specialist no. Harassment, discrimination and threats go through the grievance procedure and the law of the reader's country; I do not claim mediation is unsuitable for them, because Acas lists bullying and harassment among the problems mediation can help with. Acas is quoted only for its statement that mediation is generally not used for pay, dismissal or conduct issues. No SA law stated.

### how-to-keep-good-staff-from-leaving
Demand evidence: https://www.business.qld.gov.au/running-business/employing/high-performing-workplaces/staff-satisfaction (government page "Staff satisfaction, engagement and retention"); search results are full of "how to retain employees" guides for small businesses
Sources checked: https://www.business.qld.gov.au/running-business/employing/high-performing-workplaces/staff-satisfaction 200 | https://www.business.govt.nz/people-and-leave/upskilling-employees 200 | https://www.business.govt.nz/people-and-leave/having-a-fair-workplace 200
Notes: General. No turnover statistics or replacement-cost figures (the ones in search results came from vendors). Market pay: the answer says how to find it, with no figures.

### how-to-hand-over-work-when-you-are-used-to-doing-everything
Demand evidence: https://www.nibusinessinfo.co.uk/content/delegation-skills-business-owners-and-directors (government business page that opens with exactly this situation: hard if you are used to doing most tasks yourself)
Sources checked: https://www.nibusinessinfo.co.uk/content/delegation-skills-business-owners-and-directors 200 (curl and text extraction; WebFetch was refused) | https://www.business.govt.nz/people-and-leave/leadership-and-culture/communicating-and-giving-feedback 200 | https://www.business.govt.nz/strategy-and-performance/governance/laying-the-groundwork-for-good-governance/delegating-to-trusted-employees 200
Dropped: SCORE delegation articles (403); HBR delegation article (paywalled after the intro)
Notes: General. Linked writing-sops-that-get-used rather than repeating SOP method.

### how-to-run-a-short-staff-meeting-worth-the-time
Demand evidence: no single question page found; many search results are guides titled "how to run an effective staff meeting" (Microsoft, Indeed, SHRM), which shows a recurring search pattern
Sources checked: https://www.daera-ni.gov.uk/articles/meeting-etiquette-digital-services-division 200 | https://www.business.govt.nz/people-and-leave/leadership-and-culture/communicating-and-giving-feedback 200
Dropped: SCORE meeting articles (403); 18f.gsa.gov (host not found); HBR agenda article (paywalled); gov.uk "good meeting etiquette" PDF (unreadable, publisher not stated)
Notes: General. The DAERA page is internal guidance for a Northern Ireland government department, not small-business guidance, so the answer says so. The "15 to 30 minutes" suggestion for a weekly small-business check-in is my own practical suggestion, not from a source. The owner may want to strengthen sources here.

### what-to-say-when-an-employee-asks-for-an-increase
Demand evidence: https://au.employer.seek.com/hiring-advice/article/what-to-do-when-an-employee-asks-for-a-pay-rise ("What to do when an employee asks for a pay rise", employer advice page; reached via redirects from insightsresources.seek.com.au)
Sources checked: https://www.acas.org.uk/pay-rises/asking-for-and-awarding-pay-rises 200 | https://au.employer.seek.com/hiring-advice/article/what-to-do-when-an-employee-asks-for-a-pay-rise 200 | https://www.business.qld.gov.au/running-business/employing/high-performing-workplaces/staff-satisfaction 200
Notes: General, specialist no. The answer tells the reader to check the contract, any industry agreement and minimum wage rules, but states no country's rule. I left out the SA minimum wage figure (R30.23 an hour from 1 March 2026 per SAnews, https://www.sanews.gov.za/south-africa/national-minimum-wage-rise-r3023-hour-march, curl 200, not read in full) because I could not confirm it on the Department of Employment and Labour's own page. No UK rules (such as the one-month written confirmation) are carried over. SEEK is a recruitment advertiser, but the cited page sells nothing related to its advice; the owner may prefer to drop it.

### what-to-do-if-you-suspect-an-employee-is-stealing
Demand evidence: search results show recurring SA material on theft by employees and CCMA cases, e.g. https://labourguide.co.za/?p=2810 ("Practical guidelines to employers when presenting theft cases before the CCMA"; 403 to automated access, seen in search results only)
Sources checked: https://seifsa.co.za/wp-content/uploads/2025/09/Code-of-Good-Practice-Dismissal.pdf 200 (items 7, 9, 10, 11, 13 read from rendered page images) | https://www.gov.za/sites/default/files/gcis_document/201409/act66-1995labourrelations.pdf 200 (sections 186(2)(b) and 192 read in the text) | https://admin.labour.gov.za/DocumentCenter/Acts/Basic%20Conditions%20of%20Employment/Act%20-%20Basic%20Conditions%20of%20Employment.pdf 200 (section 34(1) and (2) read)
Dropped: ccma.org.za (403); labourguide.co.za (403)
Notes: South Africa, specialist yes. I did not state that a precautionary suspension must be on full pay (could not read a source); the answer says only that an unfair suspension is an unfair labour practice (LRA s186(2)(b)) and to take advice before suspending. No statements on searches, polygraphs, criminal charges or the standard of proof beyond s192 (the employer must prove a dismissal fair). "Do not search belongings or phones without advice" is a caution, not a legal statement. The gov.za LRA copy still contains the old Schedule 8, so I cited it only for ss186 and 192. Another batch 4 writer has can-i-suspend-an-employee-during-an-investigation and can-i-deduct-money-from-wages-for-losses-or-damage; the editor may want to link them.

### how-to-manage-staff-who-work-from-home
Demand evidence: https://www.acas.org.uk/managing-staff-who-work-from-home (Acas guidance "Managing employees who work from home")
Sources checked: https://www.acas.org.uk/managing-staff-who-work-from-home 200 | https://www.acas.org.uk/managing-staff-who-work-from-home/keeping-in-touch 200 | https://www.acas.org.uk/managing-staff-who-work-from-home/monitoring-performance 200 | https://www.acas.org.uk/managing-staff-who-work-from-home/expenses-and-equipment 200
Dropped: https://www.acas.org.uk/working-from-home and https://www.acas.org.uk/hybrid-working (200, but both land on the employee-facing "Requesting home or hybrid working" page, which does not support the answer)
Notes: General, specialist no. The answer text states no POPIA rule; popia-for-small-businesses is linked in solutions: for the data-protection side (I read it: it confirms POPIA covers staff files). Monitoring, contract changes, home safety and expense tax are described as country-specific; no UK rule is stated as universal.

# Batch 4 log, writer d4 (leave, discipline and ending employment)

General notes for the owner
- labour.gov.za BCEA PDF (admin.labour.gov.za) is the ORIGINAL 1997 text. Its section 37(1) still says "four weeks" for the first tier; the current tiers (six months) come from the Basic Conditions of Employment Amendment Act 11 of 2002, which I cite alongside it. Its section 27(2)(a) still lists "birth of a child"; that was repealed by the Labour Laws Amendment Act 10 of 2018 (section 4). Its section 41(2) is also the pre-2002 wording.
- The 2025 Code of Good Practice: Dismissal (GG 53294, notice 3470, 4 Sept 2025) is a scanned PDF; I read the page images directly. Its cover notice confirms it repeals Schedule 8 AND the 1999 Code of Good Practice on Dismissal based on Operational Requirements; retrenchment is now items 22 to 24 and Annexure A of the 2025 Code. It contains no item on precautionary suspension (only footnote 2 listing suspension among graduated measures).
- The gov.za LRA PDF (201409/act66-1995labourrelations.pdf) is a consolidation from around 2002 (has s189A and con-arb s191(5A)) but predates Act 6 of 2014. I checked s191(12) against Act 6 of 2014 on parliament.gov.za.
- ccma.org.za refused automated access (403 to curl, TLS error to WebFetch); not retried. No CCMA rule details (forms, con-arb objection, representation, online referral) are stated in any answer.
- concourt.org.za case pages (Van Wyk, Long v SAB) returned 404; saflii.org 403.
- labour.gov.za basic-guide-to-sick-leave and basic-guide-to-maternity-leave returned 200 to curl but 404 to WebFetch (soft 404). Not used.

Errors found in existing solution leave-and-working-hours-bcea (stage-3):
1. Step 6 says pay may be withheld if the employee is absent "twice in an eight-week period". Section 23(1) says "on more than two occasions during an eight-week period".
2. Step 6 lists "when their child is born" as a family responsibility leave event. Section 27(2)(a) was repealed by Labour Laws Amendment Act 10 of 2018, s4 (gov.za PDF 42062gon1305act10of2018.pdf). The Department's own basic guide page also still lists birth, so it is out of date too.
3. Step 7 describes the Van Wyk interim arrangement as "all parents share four months and ten days of leave in whatever split they agree". The order is more specific: a single parent or the only employed parent gets four months; two employed parents share four months and ten days in aggregate, inclusive of the birth mother's pre-birth leave and six weeks after birth; each parent's leave must be one unbroken stretch; if they cannot agree, near-equal split, completed within four months of the birth.
4. Its sources cite the 1997 BCEA PDF for notice periods without the 2002 amendment (fair-discipline-and-dismissal-procedure has the same issue; its figures are correct, the cited source is not).
fair-discipline-and-dismissal-procedure: no other errors found. Note it says it does not cover retrenchments; the 2025 Code now covers retrenchment too.

### how-much-sick-leave-and-when-to-ask-for-a-doctors-note
Demand evidence: https://www.ewn.co.za/2026/07/31/can-your-employer-challenge-your-sick-note-here-s-what-the-law-says (EWN, July 2026, news explainer on whether employers can challenge sick notes; shows recurring public interest)
Sources checked: https://admin.labour.gov.za/DocumentCenter/Acts/Basic%20Conditions%20of%20Employment/Act%20-%20Basic%20Conditions%20of%20Employment.pdf 200 (ss 22, 23, 24, 40 read in the text; unchanged by later amendments as far as checked)
Dropped: https://www.labour.gov.za/basic-guide-to-sick-leave (soft 404)
Notes: specialist_review yes (employment law). Left out the s22(6) reduced-pay-by-agreement option to keep it short. Whether an employer policy can require a certificate for every absence is contested; answer says take advice rather than stating a rule.

### when-does-an-employee-get-family-responsibility-leave
Demand evidence: https://www.recruitmymom.co.za/faq/what-family-responsibility-leave-south-africa (RecruitMyMom FAQ entry; body checked, mentions family responsibility leave 8 times) | https://www.ecr.co.za/lifestyle/family/why-your-family-responsibility-leave-might-be-declined (ECR, explainer on refused requests) 200
Sources checked: BCEA PDF above 200 (s27 text) | https://www.labour.gov.za/documentcenter/pages/basic-guide-to-family-responsibility-leave.aspx 200 (content confirmed: four months, four days a week, three days, proof, lapse; still lists birth) | https://www.gov.za/sites/default/files/gcis_document/201811/42062gon1305act10of2018.pdf 200 (s4 repeals s27(2)(a))
Notes: answer states that birth is no longer an FRL event and flags that the Department guide still lists it. Commencement date of Act 10 of 2018 not stated (sources disagree; law firms say 1 January 2020). Note the Van Wyk interim order deletes s25A (the old 10-day parental leave).

### maternity-and-parental-leave-rights-south-africa
Demand evidence: https://www.gov.za/services/uif/maternity-benefits-uif (government service page for maternity benefit claims) 200
Sources checked: https://businesstech.co.za/news/wp-content/uploads/2025/10/Judgment-for-Issuance-CCT-309-23-CCT-308-23-Werner-van-Wyk-Others-v-Minister-for-Employment-and-Labour.pdf 200 (full judgment; order paras 1 to 7 read, including the interim reading-in of ss 25, 25B, 25C and deletion of 25A) | https://cge.org.za/wp-content/uploads/2026/05/Summary-Van-Wyk-v-Minister-of-Employment-and-Labour-Constitutional-Court.docx 200 (Commission for Gender Equality summary; confirms remedy and sharing) | https://www.gov.za/services/uif/maternity-benefits-uif 200 (does not mention the judgment) | BCEA PDF 200 (footnote on LRA s187(1)(e))
Dropped: concourt.org.za case page (404); https://www.labour.gov.za/basic-guide-to-maternity-leave (soft 404)
Notes: The only full copy of the judgment I could load is hosted by BusinessTech (a news site); the owner may prefer to replace it with a concourt.org.za or saflii link checked by hand. The CGE summary says "four months" without the ten days; the figure in the answer comes from the order text. The interim reading-in covers only the BCEA; s25(7) leaves benefits to the UIF Act, and I found no Department or UIF notice on how the non-birth parent's UIF claim is processed, so the answer points to the UIF and labour centres and gives no benefit percentage. The answer tells the reader to confirm the current leave rules (not only pay) with the Department or an adviser, because the four months and ten days figure is confirmed only from a news-hosted copy of the order, not an official page that loaded. The adoption age cap (declared invalid in para 3 but the interim s25B(1) text still says "below the age of two") is not discussed.

### how-to-give-an-employee-a-written-warning
Demand evidence: https://www.Standardbank.co.za/static_file/South%20Africa/Business/Bizconnect/Help%20me%20manage%20my%20business/PDF/Discipline_and_termination_procedure.pdf (Standard Bank BizConnect small business guide on discipline, including warnings) 200. Forum or FAQ pages found (labourguide.co.za warnings page, Farmer's Weekly "Frequently asked questions about warnings to staff" on magzter) returned 403 and were not used.
Sources checked: https://seifsa.co.za/wp-content/uploads/2025/09/Code-of-Good-Practice-Dismissal.pdf 200 (items 6, 8, 13; footnote 2) | https://www.gov.za/sites/default/files/gcis_document/201409/act66-1995labourrelations.pdf 200 (s186(2)(b), s191(1)(b)(ii))
Notes: The law sets no warning format, number of warnings or validity period; the answer says so and leaves validity to the employer's own code. The "six months" in the bakery example is framed as the owner's own code.

### how-to-run-a-disciplinary-hearing-in-a-small-business
Demand evidence: https://www.farmersweekly.co.za/farm-basics/how-to-business/postpone-disciplinary-hearing/ (Farmer's Weekly how-to for farm employers on when to postpone a disciplinary hearing; shows employers need help with hearings, but it is about postponement, not the whole process) 200. smesouthafrica.co.za "HR 101: Disciplinary Hearings" returned 403.
Sources checked: Code PDF 200 (items 3, 8, 9, 11(1) to 11(7)) | LRA PDF 200 (s192)
Notes: No fixed notice period is stated (the "48 hours" seen in commentary is not in the Code). Owner-as-chair is not prohibited by the Code; answer recommends someone else where possible.

### can-i-suspend-an-employee-during-an-investigation
Demand evidence: https://www.lawforall.co.za/free-legal-advice/work/suspension-from-work (Law for All advice page aimed at business owners and employees on suspension) 200
Sources checked: LRA PDF 200 (s186(2)(b), s191(1)(b)(ii), s194(4)) | Code PDF 200 (footnote 2 only) | https://www.ensafrica.com/news/detail/1025/precautionary-suspension-do-employees-have-th 200 (ENSafrica, 26 Feb 2019, summary of Long v SAB)
Dropped: concourt.org.za Long v SAB page (404); saflii ZACC/2019/7 (403); Cliffe Dekker Hofmeyr alert (403)
Notes: Long v SAB is cited only through a law-firm summary because no court page loaded; the answer names it as "according to a summary by ENSafrica". The 2025 Code has no suspension item. I removed a claim that unpaid suspension needs agreement or a code provision (only seen in secondary sources); the answer just says take advice.

### how-to-retrench-staff-when-the-business-cannot-afford-them
Demand evidence: https://businesstech.co.za/news/business/786209/retrenchment-notices-in-south-africa-what-employers-should-know/ (BusinessTech explainer for employers on retrenchment notices) 200. smesouthafrica.co.za "Section 189 Retrenchment Guidelines for SMEs" returned 403.
Sources checked: LRA PDF 200 (s189(1) to (7), s191) | https://www.parliament.gov.za/storage/app/media/Acts/2014/Act_6_of_2014_Labour_Relations_Amendment_Act.pdf 200 (s35 substitutes s191(12): arbitration or Labour Court where employer has fewer than ten employees, among other cases) | Code PDF 200 (items 22 to 24, Annexure A) | BCEA PDF 200 (s41; s41(2) as amended by Act 11 of 2002 keeps one week per completed year)
Notes: No solution linked (fair-discipline-and-dismissal-procedure excludes retrenchment). related: how-to-cut-costs-without-hurting-the-business | warning-signs-a-business-is-in-financial-trouble. The alternatives listed (short time, unpaid leave by agreement, other work) are general examples, not from the Code. s189A (large-scale) not discussed; the Code notes the 60-day minimum applies only where s189A applies.

### what-happens-if-an-employee-takes-me-to-the-ccma
Demand evidence: https://www.gov.za/services/employee-rights-labor-relations/refer-dispute-ccma (government service page on referring disputes to the CCMA) 200
Sources checked: LRA PDF 200 (ss 135(2) and (5), 138(1), (2), (5), (6), (7), 142A, 143(1), 191, 192, 193, 194) | gov.za refer-dispute page 200 | Code PDF 200
Dropped: https://www.ccma.org.za (403, TLS error); named in the text as the place to check forms and procedure, not listed as a source.
Notes: No CCMA rule details given (con-arb objection, representation at conciliation, forms, online referral). Section 138(4) on representation in the gov.za copy may differ from CCMA rules, so not used.

### what-to-pay-when-an-employee-resigns-or-is-dismissed
Demand evidence: https://dailynews.co.za/news/opinion/2026-02-02-what-your-employer-legally-owes-you-when-you-resign (Daily News, Feb 2026, "What your employer legally owes you when you resign") 200
Sources checked: BCEA PDF 200 (ss 20(5), 32(3), 34, 37(3) to (5), 38, 40, 41, 42) | https://www.gov.za/sites/default/files/gcis_document/201409/a11-02.pdf 200 (s8 substitutes s37(1): six months tiers; farm and domestic workers after six months)
Notes: Tax on severance not stated (no SARS page fetched); the answer says check with SARS or a payroll provider. UI-19 not mentioned (could not verify the requirement on an official page); answer says ask a labour centre about UIF paperwork. PAYE and UIF on final pay are stated generally and pointed to the employer-payroll-taxes solution; no SARS page fetched for this.

### employee-resigned-without-working-their-notice
Demand evidence: https://communityhub.sage.com/za/sage-payroll-professional/f/general-discussion/261945/how-do-i-process-notice-period-not-served-on-payroll (Sage South Africa payroll community thread, "How do I process notice period not served on Payroll") 200
Sources checked: BCEA PDF 200 (ss 32(3), 34, 37(3), 37(4), 40, 42) | a11-02.pdf 200 (s37(1))
Notes: I did not state that an employer cannot compel the employee to work the notice (not sourced); answer says it is rarely worth trying. Whether a contract clause allowing deduction of unserved notice is enough under s34 is unsettled; answer says take advice. The civil claim for damages is presented as a possibility only. I dropped a statement that an unserved resignation still ends employment because it was only supported by secondary sources.

# Writer d5 log: other ways of getting help, safety and staff information

Link checks: curl with redirects followed, browser user agent, 2026-12-13. PDFs and pages were read in text (pypdf or HTML stripped); scanned PDFs were read as page images.

### freelancer-or-employee-which-should-i-use
Demand evidence: https://www.businesspartners.co.za/4-tips-for-working-with-freelancers-as-an-sme/ (Business Partners Limited guidance for SMEs deciding to work with freelancers; the employee-or-contractor choice recurs across SA small-business advice sites)
Sources checked: https://www.gov.za/sites/default/files/gcis_document/201409/act66-1995labourrelations.pdf 200 (s200A read: seven factors, 40 hours a month over three months, threshold exclusion) | https://www.gov.za/sites/default/files/gcis_document/201409/294450.pdf 200 | https://www.sars.gov.za/lapd-intr-in-2012-17-employees-tax-independent-contractors 200 (serves the IN17 Issue 5 PDF, 5 March 2019)
Dropped: https://smesouthafrica.co.za/full-time-versus-contract-employees-way-go/ (404, was going to be demand evidence)
Notes: Kept short and linked employee-or-independent-contractor and hiring-your-first-employee. Earnings threshold figure left out on purpose (the solution itself flags the 2026 figure as unconfirmed); reader is pointed to the Department. Note the gov.za LRA copy is consolidated to about 2002: it has s200A but not the 2014 amendments. specialist_review yes: employment and tax law.

### what-to-put-in-an-agreement-with-a-freelancer
Demand evidence: https://www.genieai.co/en-za/template/independent-contractor-agreement (a South African contractor-agreement template page; template sellers target this exact need. Not cited in the answer because it sells templates)
Sources checked: https://www.acts.co.za/copyright-act-1978/21_ownership_of_copyright 200 (s21(1)(c) commissioned photos, portraits, films, sound recordings; s21(1)(d) work made in the course of employment; subject to contrary agreement) | https://www.acts.co.za/copyright-act-1978/22_assignment_and_licences_in_respect_of_copyright 200 (s22(3) assignment must be in writing signed by the assignor) | https://www.gov.za/sites/default/files/gcis_document/201409/3706726-11act4of2013popi.pdf 200 (s21 written operator contract, immediate breach notice) | https://www.labour.gov.za/DocumentCenter/Publications/Compensation%20for%20Occupational%20Injuries%20and%20Diseases/COIDA_SERVICE_BOOK_VERSION_23.pdf 200 (section 89 Letter of Good Standing) | https://www.gov.za/sites/default/files/gcis_document/201409/294450.pdf 200
Dropped: none
Notes: Deliberately does not repeat the clause list in employee-or-independent-contractor Step 5; adds copyright assignment, the POPIA operator clause and the COIDA letter. Software was left out of the examples because the Act defines the author of a computer program differently (the person who controlled its making); the specialist may want to add a line on it. The gov.za Copyright Act PDF is the 1978 original without s21(1)(d), so the consolidated Acts Online pages are cited instead. specialist_review yes: contract, copyright and POPIA points.

### how-to-take-on-an-intern-or-learner
Demand evidence: https://www.gov.za/faq/government-services/how-do-i-register-learnership-if-unemployed (government FAQ on learnerships, learner side) | https://www.boti.co.za/?p=5209 ("How to Host a Learnership at Your Company", employer side; a training provider, not cited in the answer)
Sources checked: https://www.gov.za/sites/default/files/gcis_document/201409/a97-98.pdf 200 (ss16 to 18 read) | https://www.gov.za/sites/default/files/gcis_document/201811/42060gon1303act9of2018.pdf 200 (s3(2) volunteers, "worker" definition, s4 and Schedule 2 learnership allowances) | https://www.gov.za/news/media-statements/minister-nomakhosazana-meth-increases-statutory-national-minimum-wage-r3023 200 (R30,23 per ordinary hour, binding from 1 March 2026; learnership rates to be published on the department's website) | https://careerhelp.org.za/content/seta 200 (DHET Career Development Services; 21 SETAs, SETA functions incl. registering learnership agreements and grants) | https://www.yes4youth.co.za/small-businesses-and-ngos 200 (host must be a registered EME or QSE; support non-financial; youth sponsored for one year; host pays if it absorbs) | https://www.sars.gov.za/businesses-and-employers/skills-development-levy/ 200 (R500 000 over the next 12 months, 1%)
Dropped: https://www.dhet.gov.za/SitePages/SETAs.aspx (404) | https://www.gov.za/services/services-residents/education/learnerships (404) | https://www.westerncape.gov.za/apprenticeship-for-employers/faqs (404)
Notes: The gov.za Skills Development Act PDF is the 1998 original; the 2008 amendments changed some wording (for example the training provider's accreditation body), so the answer keeps to the stable core (three-party agreement, SETA registration, employment contract, limits on early termination). Learnership allowance figures in Schedule 2 of the NMW Act date from 2018 and are adjusted; left out, reader pointed to the department. YES level uplift left vague on purpose (the solution flags it as unconfirmed; the YES homepage says "one or two levels" but conditions apply). The unpaid-intern point is a legal judgement for the specialist: NMW Act excludes only volunteers who receive no pay and are not entitled to any. specialist_review yes.

### can-i-use-a-labour-broker-or-temp-agency
Demand evidence: https://www.bizcommunity.com/Article/196/548/130766.html ("CCMA rules on interpretation of deeming provision in Labour Relations Act"; the three-month deeming rule is a long-running employer question covered repeatedly in business media) | https://werksmans.com/labour-brokers-some-certainty-at-last/page/7 (law firm series on labour brokers)
Sources checked: https://www.parliament.gov.za/storage/app/media/Acts/2014/Act_6_of_2014_Labour_Relations_Amendment_Act.pdf 200 (s37 amendments to s198; s38 inserting 198A(1) to (9) and 198B read in English text) | https://www.gov.za/sites/default/files/gcis_document/201409/act66-1995labourrelations.pdf 200 (s198(1), (2), (4) read; this copy predates 2014) | https://www.labour.gov.za/DocumentCenter/Publications/Compensation%20for%20Occupational%20Injuries%20and%20Diseases/COIDA_SERVICE_BOOK_VERSION_23.pdf 200 (person provided by a labour broker is the broker's employee; not in client's Return of Earnings) | https://www.gov.za/sites/default/files/gcis_document/201409/act85of1993.pdf 200 (s9)
Dropped: https://www.gov.za/sites/default/files/gcis_document/201409/37921act6of2014labourrelationsamendmentact.pdf (404) | https://www.cliffedekkerhofmeyr.com/... 2018 Constitutional Court commentary (403 to automated checks) | https://www.saflii.org/za/cases/ZACC/2018/22.html (403 to automated checks; not used)
Notes: Kept to the statutory wording of s198A(3)(b) ("deemed to be the employee of that client ... employed on an indefinite basis"). Deliberately did not describe the 2018 Constitutional Court (Assign Services v NUMSA) "sole employer" outcome or s198(4A) to (4F), because commencement of part of s37 could not be confirmed on an official page; the specialist may want to add the ConCourt point. Earnings threshold figure left out. The answer asks for the agency's "company details" rather than its registration, for the same reason. specialist_review yes.

### health-and-safety-rules-for-a-small-workplace
Demand evidence: https://smesouthafrica.co.za/legal-requirements-for-health-and-safety-in-the-workplace (SME South Africa article on the legal safety requirements for small businesses; the question recurs on SA small-business sites)
Sources checked: https://www.gov.za/sites/default/files/gcis_document/201409/act85of1993.pdf 200 (ss8, 9, 13, 14 read; 1993 text) | https://www.labour.gov.za/DocumentCenter/Publications/Compensation%20for%20Occupational%20Injuries%20and%20Diseases/COIDA_SERVICE_BOOK_VERSION_23.pdf 200
Dropped: none
Notes: Short on purpose; size thresholds (first aid box above 5, first aider above 10, representatives above 20) are left to coida-and-workplace-safety-basics and not repeated. The gov.za OHSA copy is the 1993 gazette text; later amendments may change wording slightly, so the specialist should confirm against a consolidated copy. Did not mention the OHS Amendment Bill (status unconfirmed). specialist_review yes.

### how-to-train-staff-with-a-small-budget
Demand evidence: https://www.findmyshift.com/blog/easy-and-affordable-ways-to-train-your-staff ("How to upskill employees on a budget"; the low-budget training question is widely written for, with several similar guides in search results)
Sources checked: https://www.business.gov.au/people/managing-and-developing-staff/staff-development-and-training 200 (mentoring, coaching, shadowing, individual development plans) | https://www.business.qld.gov.au/running-business/employing/staff-development/training/internal 200 (training costs incl. wages and replacement; outsource formal training; mentoring, coaching and shadowing; training in the business plan and budget) | https://careerhelp.org.za/content/seta 200
Dropped: https://www.acas.org.uk/training-staff (404) | https://business.gov.au/people/training-and-development (404) | https://www.td.org/newsletters/the-buzz/effective-training-on-a-budget (429) | https://www.startuploans.co.uk/... (403)
Notes: Labelled General. The only South African point (SETA, Skills Development Levy) is marked as applying in South Africa. Left out the 70/20/10 rule of thumb on purpose (not evidence-based). Avoided the "little or no cost" wording from the Australian page because of the no-price-talk rule. The question itself keeps the owner's wording ("very little money for training"). specialist_review no.

### how-to-write-staff-rules-or-a-code-of-conduct
Demand evidence: https://citizen.co.za/disciplinary-codes-procedures-and-guidelines (The Citizen piece on disciplinary codes for employers) | Labour Guide runs recurring articles on writing a disciplinary code (https://labourguide.co.za/misconduct/the-disciplinary-code-decoded, 403 to automated checks, seen in search results only)
Sources checked: https://www.gov.za/sites/default/files/gcis_document/202509/53294gen3470.pdf 200 (official gazette copy, a low-quality scan of Notice 3470; its pages line up with the SEIFSA copy but are hard to read) | https://seifsa.co.za/wp-content/uploads/2025/09/Code-of-Good-Practice-Dismissal.pdf 200 (clearer scan of the same Gazette 53294 notice, read page by page as images: items 3, 6(1) to (7) with footnote 3, 8, 9, 10; both are cited) | https://www.gov.za/sites/default/files/gcis_document/201409/act85of1993.pdf 200 (s14(c))
Dropped: https://www.acas.org.uk/disciplinary-procedure-step-by-step/step-1-disciplinary-rules (404)
Notes: Does not repeat fair-discipline-and-dismissal-procedure Step 1 (8 to 12 rules, signed sheet); this answer covers how to structure and write the code. Note the Code page header still reads "Schedule 8" though it is the 2025 Code published as General Notice 3470. specialist_review yes: employment law.

### protecting-business-information-when-staff-leave
Demand evidence: https://lexisnexis.co.za/lexis-digest/legal/are-agreements-in-restraint-of-trade-enforceable ("Are agreements in restraint of trade enforceable?"; the question recurs in SA legal media and in many court cases brought by small employers)
Sources checked: https://www.saflii.org/za/cases/ZASCA/2006/135.html (returns 403 to curl and WebFetch because of bot protection, but loads normally in a browser; read in the built-in browser: paras 10, 14, 16, 18, 20, 21) | https://www.acts.co.za/copyright-act-1978/21_ownership_of_copyright 200 (s21(1)(d)) | https://www.gov.za/sites/default/files/gcis_document/201409/3706726-11act4of2013popi.pdf 200 (ss19, 22)
Dropped: https://lawlibrary.org.za/akn/za/judgment/zasca/2006/135/eng@2006-11-30 (403) | https://lawlibrary.org.za/akn/za/judgment/zasca/1984/116/eng@1984-09-26 (403; Magna Alloys, described via Reddy para 10 instead)
Notes: Restraint law is from the common law as stated in Reddy v Siemens (2007 (2) SA 486 (SCA)), which follows Magna Alloys (1984) and Basson v Chilwan (1993). Reddy para 13 and 14 record an unresolved constitutional argument about where the onus lies; the answer states the Magna Alloys rule as the court described it. The owner may prefer a link that does not block automated checks; SAFLII is the standard public source. Did not cover which forum (Labour Court or High Court) hears restraint disputes. specialist_review yes.

### can-i-check-a-job-applicants-criminal-record-or-credit
Demand evidence: https://www.recruitmymom.co.za/blog/being-right-side-popia-criminal-credit-and-background-checks (recruitment-agency article answering this question; not cited, it is a service seller) | Labour Guide article "Is a clear criminal history an inherent requirement of the job?" (seen in search results; 403 to automated checks)
Sources checked: https://www.gov.za/sites/default/files/gcis_document/201409/3706726-11act4of2013popi.pdf 200 (ss10, 21, 26(b), 27(1), 33(1) and (2) read) | https://www.acts.co.za/national-credit/r489_18__maintenance_and_retention_of_consumer_credit_information_by_credit_bureaux 200 (reg 18(4)(c) employment in a position requiring honesty in dealing with cash or finances, substituted by GN R.202 of 13 March 2015; 18(4)(g) verifying qualifications and employment; 18(5) prior consent) | https://www.ncr.org.za/documents/Circulars/Circular-04-of-2019.pdf 200 (reg 19(12); bureau must require written consent and a job description showing cash or finance duties) | https://www.saps.gov.za/services/applying_clearence_certificate.php 200 (PCC for emigration, travel or employment abroad; fingerprints taken by SAPS)
Dropped: https://www.ncr.org.za/documents/pages/Regulations/National%20Credit%20Regulations%202006.pdf (500 server error)
Notes: Did not cite the Employment Equity Act or any code on whether a criminal record may be held against an applicant (could not confirm an official text that day); step 6 is framed as good practice only. The SAPS page does not describe checks for local employment, so the answer says only what SAPS says. The 2015 regulation substitution should be confirmed against the gazette by the specialist; Acts Online is a reproduction. specialist_review yes.

### looking-after-staff-personal-information
Demand evidence: https://www.bizcommunity.com/Article/196/662/207391.html ("What employers need to know about PoPIA"; employee data under POPIA is a recurring employer question in SA business media and law-firm FAQs)
Sources checked: https://www.gov.za/sites/default/files/gcis_document/201409/3706726-11act4of2013popi.pdf 200 (ss11, 14, 19, 21, 23, 26, 32(1)(f) and 32(2) read) | https://www.gov.za/sites/default/files/gcis_document/201409/a75-97.pdf 200 (s29(4) three years after termination; s31 records three years from last entry)
Dropped: https://eservices.inforegulator.org.za/officers/default.aspx (200, but not needed once the answer pointed to the POPIA solution for Information Officer registration)
Notes: Kept short of the popia-for-small-businesses programme and linked it. Did not mention reported 2026 health-information regulations (could not find them on the Information Regulator's own site). Tax-record keeping periods left to the accountant rather than stated. specialist_review yes.

