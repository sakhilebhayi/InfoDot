<?php

/* Batch 4, set D: upgraded versions of google-business-setup and translator-transcriber. Drafted for review before publishing. */
return [
    'google-business-setup' => [
        'title' => 'Google Business Profile setup for local trades',
        'offer' => 'You set up and tidy a Google Business Profile and an InfoDot business page for a local trade, such as a plumber, electrician, mechanic or salon, in the owner\'s name, so nearby customers can find and call them.',
        'steps' => trim(<<<'T'
Step 1: Understand the job: A Google Business Profile is the listing that shows on Google Search and Google Maps. Google says adding or claiming one costs nothing. You are paid for your time, not for the listing. The profile always belongs to the business owner. You are done when you can explain this in two sentences. See InfoDot's solution: Google Business Profile setup.
Step 2: Learn the rules first: Read Google's guidelines page (link in sources). Key rules: use the real name on the signage with no keywords or phone numbers, no virtual offices or P.O. boxes, one profile per business, and a business that travels to customers is a service-area business and can hide its address. You are done when you can name four things Google does not allow.
Step 3: Practise on your own phone: Search a business you know on Google Maps. Open the listing and look at the photos, hours, services and reviews. Write down five things that are missing or wrong on three local trades. You are done when you have three short notes with the missing items.
Step 4: Make an example: Set up a profile for yourself or a willing family business, with the owner's permission. Follow business.google.com/add. You are done when you have screenshots of a finished profile to show prospects.
Step 5: Ask the owner what they have: Meet the owner. Check Google Maps for an existing listing. If one exists and is unverified, use Claim this business. If it is already verified by someone else, the owner must request ownership. You are done when you know if you are creating or claiming.
Step 6: Create it on the owner's Google account: The owner signs in with their own account. Enter the exact trading name, one or two specific categories, phone, hours and service area. Hide the address if customers do not visit. You are done when every field matches the owner's signage and van.
Step 7: Verify: Google decides which method the owner gets: phone or text code, email, video call, or a postcard with a 5 digit code. Postcards usually arrive within 14 days and the code expires after 30 days. Do not edit the name, address or category while waiting. You are done when the Get verified button disappears.
Step 8: Keep the owner as owner: In Business Profile settings choose People and access. Add yourself as Manager only if the owner agrees. Managers cannot add or remove users. Say plainly that the owner can remove you at any time. You are done when the owner is Owner and you can see your own role on screen.
Step 9: Add photos and services: Take real, well lit photos of the work, van and owner. Files must be JPG or PNG, 10 KB to 5 MB. Photos only show after verification and can take 24 to 48 hours. Use Edit services to add services, with no prices or phone numbers in service names. You are done when 8 or more photos are live.
Step 10: Add an InfoDot business page: Help the owner create their InfoDot business page with the same name, area, hours and phone as Google. Matching details across places help customers trust the listing. You are done when both pages show the same details.
Step 11: Set up honest reviews: In the profile, get the review link and QR code. Show the owner how to ask every customer, never only happy ones, and never to pay or reward for a review. You are done when the owner has the link saved on their phone and a printed QR code.
Step 12: Invoice and hand over: Send an invoice for your time using your price method. Give the owner a one page checklist of what to update (hours, holiday hours, photos). You are done when you are paid and the owner has logged in alone.
Step 13: Find your next trade: Ask your first owner for two referrals. Repeat steps 5 to 12. You are done when you have helped three owners.
T),
        'who_buys' => trim(<<<'T'
Plumbers, electricians, mechanics, builders, painters, gardeners and salons who get work from word of mouth and are hard to find online.
Trades with a Google listing that is wrong or unclaimed: the wrong phone number or old hours.
Small caterers, cleaners and mobile mechanics that travel to customers and can use the service-area option.
Find them on community Facebook groups, at hardware shops and taxi ranks, and by searching Google Maps for trades with few photos or no reviews.
T),
        'price_note' => trim(<<<'T'
Price your time, not the listing. Method: hours the job takes (meeting, setup, photos, waiting for verification, handover) times your hourly rate, plus any real costs such as printing a QR code card, then round to a clean number.
Worked example (example only, use your own hours and costs): 3 hours at an example R150 an hour is R450. Add R30 for printing the QR card. Quote R480.
Check three local people who offer similar help, or ask three owners what they would pay, before you set your price.
Never promise a ranking or a number of calls. Google says it ranks on relevance, distance and prominence and you cannot pay for a better local ranking.
T),
        'needs' => trim(<<<'T'
A smartphone with a camera and data.
A Google account you control for your own practice profile. The client's profile is always created on the client's own Google account.
The owner present for verification, because the code goes to their phone, email or business address.
Printing for a QR code card (example only: a few rands at a print shop).
An InfoDot account to help create the owner's business page.
T),
        'first_customer' => trim(<<<'T'
Message or say: "Hi, I searched for [trade] in [suburb] and your business did not show properly on Google Maps. I can set up your free Google listing in your own name this week. I charge [your price] for my time. Can I show you my example on my phone?"
Find three prospects: one trade you already know, one referred by a friend, and one found by searching Google Maps in your suburb.
Offer: a short call, a look at their current listing, and the setup done in one visit.
T),
        'templates' => trim(<<<'T'
Setup checklist: trading name as on signage, one or two categories, phone, hours, service area or address, services, photos, website or InfoDot page link.
Owner permission note: "I, [name], own [business] and ask [your name] to help me set up and manage my Google Business Profile. I stay the Owner of the profile."
Photo list: owner at work, van or shop front, finished jobs, tools, team.
Review ask message: "Thank you for choosing us. If you are happy to, please leave an honest review: [link]."
Invoice with hours, price and what was done.
T),
        'legal_tax' => trim(<<<'T'
There is no licence to set up listings. The business you help may need its own registrations.
The profile belongs to the business owner. Keep them as Owner under People and access. Google says Owners can add and remove users and delete the profile.
Fake reviews are not allowed. Google's policy says reviews must reflect a real experience, and bans paying for reviews or offering discounts or free goods for them. Never write reviews for a client.
The Consumer Protection Act, section 41, says a supplier must not make a false, misleading or deceptive representation in marketing. Section 29 bans misleading marketing of goods or services. See InfoDot's solution: The Consumer Protection Act for sellers.
The Advertising Regulatory Board code (Section II, v2025.1, clause 10.1) says advertisements must not use a testimonial or endorsement unless it is genuine and based on that person's own experience. I could not confirm who the code binds, so check on arb.org.za.
Customers' names and numbers are personal information. If the owner keeps them, see InfoDot's solution: POPIA for small businesses.
Register with SARS for income tax once your taxable income is above the threshold. SARS gives R99 000 for those under 65 for the 2027 year of assessment. VAT registration is compulsory at R2.3 million in taxable supplies and voluntary from R120 000 (as at SARS, effective 1 April 2026, re-check). See InfoDot's solution: SARS compliance for small businesses.
T),
        'first_1000' => trim(<<<'T'
Example only, using the R480 example quote:
Week 1: build your example profile and screenshots.
Week 2: visit five trades and book two setups.
Week 3: do both setups for R960.
Week 4: ask each owner for two referrals and book one more setup, or add a small extra such as a photo shoot, to reach R1 000.
The plan is a target. Change the numbers to your own price.
T),
        'sources' => trim(<<<'T'
Guidelines for representing your business on Google: Google Business Profile Help: https://support.google.com/business/answer/3038177: undated
Create or claim your Business Profile: Google Business Profile Help: https://support.google.com/business/answer/2911778: undated
Verify your business profile: Google Business Profile Help: https://support.google.com/business/answer/7107242: undated
Add, edit or remove users on your profile: Google Business Profile Help: https://support.google.com/business/answer/3403100: undated
Add photos and videos to your profile: Google Business Profile Help: https://support.google.com/business/answer/6103862: undated
Manage your services on your Business Profile: Google Business Profile Help: https://support.google.com/business/answer/9455399: undated
Get more reviews: Google Business Profile Help: https://support.google.com/business/answer/3474122: undated
Prohibited and restricted content (fake engagement, incentivised reviews): Google Maps contributed content policy: https://support.google.com/contributionpolicy/answer/7400114: undated
Consumer Protection Act 68 of 2008 (sections 29 and 41): Government of South Africa: https://www.gov.za/sites/default/files/gcis_document/201409/321864670.pdf: undated
Code of Advertising Practice Section II General Principles v2025.1 (clause 10 Testimonials): Advertising Regulatory Board: https://www.arb.org.za/assets/section-ii-general-principles-v2025.1.pdf: version 2025.1
Protection of Personal Information Act 4 of 2013: Government of South Africa: https://www.gov.za/documents/protection-personal-information-act: undated
Value-added tax: SARS: https://www.sars.gov.za/types-of-tax/value-added-tax/: read December 2026
Personal income tax: SARS: https://www.sars.gov.za/types-of-tax/personal-income-tax/: read December 2026
Last reviewed: 2026-12-02.
T),
        'starts_with' => 'phone', 'budget' => 0, 'hours' => 6, 'place' => 'local',
        'skills' => ['social', 'selling', 'admin'], 'enjoys' => ['people', 'helping'],
        'tools' => ['forms', 'files'],
    ],
    'translator-transcriber' => [
        'title' => 'Translator and transcriber',
        'offer' => 'You translate everyday documents between English and a language you know well, or type out recordings, for NGOs, churches, community papers, municipalities and small businesses, and you leave sworn and court translation to those who are admitted to do it.',
        'steps' => trim(<<<'T'
Step 1: Choose your language pair and service: Pick one pair you read and write at a high level, for example English and isiZulu, and one service: translation or transcription. You are done when you can write the pair and the service on one line.
Step 2: Test yourself: Translate a 300 word everyday text, or transcribe 5 minutes of audio. Wait a day, then check it. Ask a second fluent reader to mark errors. You are done when a second reader says they would use it.
Step 3: Check the law on language practitioners: The South African Language Practitioners' Council Act 8 of 2014 started on 29 August 2025. A copy of section 39(4) makes it an offence to do the professional work of a language practitioner without a valid accreditation or registration certificate. Email the Council and ask if your work needs it and if registration is open. Do not take paid work until you have a written answer. You are done when you hold that answer.
Step 4: Keep clear of sworn work: Under High Court Rule 59 a sworn translator is admitted and enrolled by a High Court division, after competency is certified by an examination, and takes an oath. Rule 60 says a foreign language document in court must come with a translation certified by a sworn translator. Do not offer certified, sworn, court or legal translations. Refer those clients to a sworn translator. You are done when your price list says so.
Step 5: Decide on SATI: SATI accreditation is voluntary and open to members of at least three months. The page lists R1 160 per language combination (undated, may change). Fees and a practice test are optional costs, not a start requirement. You are done when you have decided yes, later or no.
Step 6: Set up tools: Use your phone or laptop and headphones. Several free options exist: OmegaT for translation memory, oTranscribe for typing from audio in the browser (audio stays on your computer), Audacity for slowing or cleaning audio. Check each one's licence, and that your client files stay on your device. You are done when you have done one practice job in each tool you choose.
Step 7: Learn to count and time: For text, use the word count in your word processor and count the source text, not your translation. For audio, note the length in minutes. Time yourself on a practice job. You are done when you know your own words per hour or work minutes per audio minute.
Step 8: Set your rate: Use the method in the price note. Add a minimum fee for short jobs. Do not use machine translation output as a finished job, because it can contain mistakes you must find and fix. You are done when you have a one page rate sheet.
Step 9: Build three samples: Translate a public notice or your own sample text, with permission, and show it next to the source. Never use a client's private text. You are done when you have three samples.
Step 10: Find the first three clients: Offer help to a church, an NGO or community paper, and a small business or municipality office that needs local language notices. Use the script in first customer. You are done when you have sent 10 messages.
Step 11: Agree terms in writing: Use the simple agreement in templates: scope, word or minute count, price, deadline, number of revisions, confidentiality and payment terms. Take a part deposit on larger jobs. You are done when the client replies yes.
Step 12: Deliver and invoice: Send the work on time, with a short note listing any unclear words. Invoice after delivery. Delete the client's files when they confirm the work, unless the law needs you to keep them. You are done when you are paid.
Step 13: Keep going: Ask for a short testimonial you can show only with permission. Keep a glossary per client. You are done when you have a repeat client.
T),
        'who_buys' => trim(<<<'T'
NGOs and community groups that need notices, newsletters and forms in local languages.
Churches and community newspapers that need announcements and short articles translated.
Municipality offices and ward committees that need local language notices.
Small businesses that want price lists, signs, menus and social posts in a second language.
Researchers, journalists and small organisations that have interview recordings to type out.
Find them through your own community, church notice boards, local Facebook groups and the InfoDot gig board.
T),
        'price_note' => trim(<<<'T'
Pick a rate from your own time. Translation method: your target rate per hour divided by the words you translate and check in an hour. Example only: R120 an hour and 250 words an hour gives R0.48 a word, so quote R0.50. A 1 000 word job is R500.
Transcription method: minutes of work per audio minute, times your hourly rate. Example only: 4 minutes of work per audio minute at R90 an hour is R6 per audio minute, so a 30 minute recording is R180.
Add a minimum fee, extra for poor audio or many speakers, and extra for rush jobs.
Check the rates offered by two or three other freelancers in your language before you set yours. I did not find official published rates, so use your own costs and checks.
T),
        'needs' => trim(<<<'T'
Strong reading and writing in English and one other language.
A phone for short jobs and a laptop for long ones.
Headphones for transcription.
Free software such as OmegaT, oTranscribe or Audacity (check each one's licence and where your files go).
A second reader who can proof your work.
A bank account or payment method for invoices.
T),
        'first_customer' => trim(<<<'T'
Message: "Hi, I translate between English and [language]. I can translate your [notice, newsletter or price list] by [date]. My rate is [R per word], with one round of corrections included. Can I send you a short sample of my work?"
Where to find the first three: your church or community group, a local newspaper or ward committee, and a small shop near you with English-only signs.
Offer: translate one short page at your normal rate, or a small sample with their permission.
T),
        'templates' => trim(<<<'T'
Quote: client, language pair, word count or audio minutes, price, deadline, number of revisions.
Simple agreement: scope, price, deposit, deadline, revisions, confidentiality, "no sworn or court translation", payment terms.
Client glossary: names, terms and spellings to keep the same.
Transcription format: speaker names, time stamps every minute, text, unclear parts marked.
Rate sheet: per word and per audio minute, minimum fee, rush surcharge.
T),
        'legal_tax' => trim(<<<'T'
Confirm with the South African Language Practitioners' Council whether your work needs accreditation or registration before taking paid work (see step 3). The Act came into force on 29 August 2025.
Sworn translation: High Court Rule 59 covers admission and enrolment of sworn translators and Rule 60 their certified translations. This pack does not cover it. If the client needs one, refer them to a sworn translator.
SATI accreditation is voluntary and is not the same as being a sworn translator.
Recordings and documents often hold personal information. Under POPIA keep them private, use them only for the job, and delete them when done. See InfoDot's solution: POPIA for small businesses.
PanSALB is the Pan South African Language Board, set up by Act 59 of 1995 to support multilingualism. It is not a licence you need.
Register with SARS for income tax once your taxable income is above the threshold. SARS gives R99 000 for those under 65 for the 2027 year of assessment. VAT registration is compulsory at R2.3 million in taxable supplies and voluntary from R120 000 (as at SARS, effective 1 April 2026, re-check).
T),
        'first_1000' => trim(<<<'T'
Example only, at R0.50 a word or R6 per audio minute:
Week 1: set up your tools, do your test job and write your rate sheet.
Week 2: send 10 messages and win one small job, for example 600 words, R300.
Week 3: finish it, invoice, then win a second job of 800 words, R400.
Week 4: deliver and add 50 audio minutes of transcription at R6, R300. Total R1 000.
This is a target plan, not a promise. Change the numbers to your own rates.
T),
        'sources' => trim(<<<'T'
SATI accreditation: South African Translators' Institute: https://www.translators.org.za/accreditation/: undated
Uniform Rules of Court (Rules 59 and 60): Department of Justice and Constitutional Development: https://www.justice.gov.za/legislation/rules/Uniform-Rules-of-Court-GG999-GNR48-19650112-SAFLII.pdf: last checked 30 May 2025
South African Language Practitioners' Council Act 8 of 2014: Government of South Africa: https://www.gov.za/documents/south-african-language-practitioners-council-act: commencement 29 August 2025
South African Language Practitioners' Council Act 8 of 2014 (text, section 39): University of Laval, Africa legal texts: https://axl.cefan.ulaval.ca/afrique/afriquesud-loi-2014.htm: undated
Language Practitioners' Council Act now in force: Acts Online: https://acts.co.za/news/blog/2025/08/language-practitioners-council-act-commencement: 29 August 2025
Pan South African Language Board Act 59 of 1995: Government of South Africa: https://www.gov.za/documents/pan-south-african-language-board-act: commencement 4 October 1995
Protection of Personal Information Act 4 of 2013: Government of South Africa: https://www.gov.za/documents/protection-personal-information-act: undated
oTranscribe: oTranscribe: https://otranscribe.com/: undated
Audacity: Audacity Team: https://www.audacityteam.org/about/: undated
OmegaT: OmegaT: https://omegat.org/: undated
Value-added tax: SARS: https://www.sars.gov.za/types-of-tax/value-added-tax/: read December 2026
Personal income tax: SARS: https://www.sars.gov.za/types-of-tax/personal-income-tax/: read December 2026
Last reviewed: 2026-12-02.
T),
        'starts_with' => 'skill', 'budget' => 0, 'hours' => 6, 'place' => 'online',
        'skills' => ['languages', 'writing'], 'enjoys' => ['helping', 'organising'],
        'tools' => ['press', 'forms'],
    ],
];
