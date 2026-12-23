---
key: email-marketing-popia-compliant
title: Email marketing that follows POPIA and the CPA opt-out rules, with SPF, DKIM and DMARC set up
topics: Customers and sales | Legal and compliance
tags: email marketing, popia, section 69, consent, opt-out, newsletter, spf, dkim, dmarc, deliverability, opt-out registry
duration: 2
duration_type: weeks
evidence: Based on the text of POPIA (Government Gazette 37067) section 69 and the definition of consent, the Information Regulator's Guidance Note on Direct Marketing (3 December 2024), the text of Consumer Protection Act section 11, government statements on the National Consumer Commission Opt-Out Registry (October 2026), and Google and Microsoft sender documentation, all opened on 2 December 2026. The text of ECTA section 45 could not be read (the official Act is a scanned image), so it is not relied on. Whether a small business that only emails its own opted-in list must register on the Opt-Out Registry could not be confirmed and should be checked with the National Consumer Commission.
---
Email still works for small businesses because you own the list and you do not depend on an algorithm. In South Africa it is also regulated. This entry shows how to build a list lawfully, keep proof of consent, honour opt-outs, send on a simple schedule, read your results sensibly, and set up the technical records (SPF, DKIM and DMARC) that help your mail reach the inbox.

It is for owners who send newsletters, promotions or product updates to customers and prospects. You will end with a consent form, a sending routine, a suppression list and authenticated sending.

## The problem
Owners often buy or copy lists, email everyone in their phone, or add anyone who once enquired. That is unlawful in most cases and it damages deliverability. POPIA section 69 prohibits processing personal information for direct marketing by any form of electronic communication, including SMS or e-mail, unless the person consented or is a customer who meets three conditions. Separately, email that is not authenticated or that draws spam complaints lands in junk or is rejected.

## Who this is for
Any business that emails marketing messages to individuals or to other businesses. POPIA protects "its" as well as "his" or "her" in section 69, so the rules apply to company contacts too. The statute's wording extends to a juristic person.

## Step 1: Understand the three legal routes
Route one is consent. POPIA defines consent as a voluntary, specific and informed expression of will. The Information Regulator's guidance says silence cannot mean consent, and that the responsible party bears the burden of proving consent. Route two is the existing customer exception in section 69(3), which has three conditions that must all be met: you obtained their contact details in the context of a sale of a product or service; you market only your own similar products or services; and they were given a reasonable opportunity to object, without charge and without unnecessary formality, when you collected the details and on every marketing message. The Regulator's example is that shoes and belts are similar to clothing but funeral insurance is not. Route three does not exist: you cannot email a stranger "to introduce yourself". For a person who is neither a customer nor has consented, the first message must be a request for consent, and you may make that request only once, and not at all to a person who already withheld consent.

## Step 2: Build a consent form people can see and understand
The Regulator says consent should be requested in writing using Form 4, or a form substantially similar. Form 4 is on the Information Regulator's website under POPIA forms. A website sign-up can use an electronic version if it contains what Form 4 requires: the goods or services you will market, the channel (email), and a clear choice to give or refuse consent. Practical rules for your sign-up form:

- An unticked box, with wording such as "Yes, email me news and offers from [business name] about [what you will send]".
- Your business name and contact details on the form.
- A link to your privacy notice.
- No bundling: consent to marketing must not be a condition of buying, unless marketing is truly part of the service.
- A separate opt-in per channel. Email consent is not consent to WhatsApp or SMS.

## Step 3: Keep consent records
Because you must be able to prove consent, store for every subscriber: the email address, the date and time, the form or page wording they saw (keep a copy of each version), how it was captured (web form, in store, WhatsApp) and, where possible, the IP address or a confirmation click. A double opt-in, where the subscriber clicks a confirmation link in an email you send, is a strong record, though it is not required by the guidance. Keep these records for as long as you email the person. Keep them in a spreadsheet or in your email tool, and limit who can open them. See InfoDot's entry on POPIA for small businesses for how to protect the data.

## Step 4: Make every email carry the required details and a working opt-out
POPIA section 69(4) says every direct marketing communication must contain the identity of the sender, or of the person on whose behalf it is sent, and an address or other contact details to which the recipient can send a request that the communications stop. In practice: your business name, a physical or postal address, a visible unsubscribe link in the footer, and a reply-to address that a person reads. Process unsubscribes immediately and never charge for them. The Regulator says you must keep a database of people who withheld consent or objected, so keep a suppression list and check every new import against it.

## Step 5: Check the national opt-out rules
Section 11 of the Consumer Protection Act gives every person the right to demand that you stop direct marketing and to pre-emptively block it. It requires anyone conducting direct marketing to have procedures to receive such demands, forbids further marketing to anyone who demanded it or registered a block, and says no one may be charged a fee for doing so. The National Consumer Commission has launched a National Opt-Out Registry. According to the October 2026 government statements, registration for direct marketers opened on 15 September 2026 and runs until December 2026; a cleansing phase runs from December 2026 to April 2027 and carries no fee for direct marketers; consumers can register blocks from May 2027; and direct marketers must cleanse their lists monthly before campaigns. The statements say the registry covers calls, SMS and e-mail. They do not say whether every small business sending only to its own consented list must register. Check the National Consumer Commission's website, thencc.gov.za, before relying on either answer, and see its guidelines, which at the time of publication were reported as draft.

The Information Regulator's guidance also says you cannot email someone just because they have not registered a block: you still need consent or the customer exception under POPIA.

## Step 6: Choose a simple cadence
Start with one email every two to four weeks, always the same type of content: useful tips for customers, new stock or service news, or a seasonal offer. Tell people at sign-up how often to expect email, then keep to it. Mail only those who are active: for example, those who clicked or bought recently, and run a re-engagement email to the rest before removing them. Send at the same time each month so that you can compare results. If complaints or unsubscribes rise after a change, go back to what you did before.

## Step 7: Authenticate your domain with SPF, DKIM and DMARC
SPF is a DNS record listing which servers may send mail for your domain. Google's guide shows a record for Google Workspace as "v=spf1 include:_spf.google.com ~all" and notes it can take up to 48 hours to work; if you send through an email marketing tool, use the record that tool gives you, and list every service that sends for you. DKIM signs your mail; your provider gives you a public key to publish as a TXT record, and Google recommends 2048 bit keys where supported. DMARC tells receiving servers what to do with mail that fails SPF or DKIM. Google advises turning on SPF and DKIM first and waiting about 48 hours, then publishing a TXT record at _dmarc.yourdomain with a policy of none, a reporting address, and tightening over time to quarantine or reject once reports show only your legitimate mail. Send test emails to a Gmail address and check the message headers for "pass".

Why this matters: Google's sender guidelines require all senders to set up SPF or DKIM, use TLS, and keep the spam rate in Postmaster Tools below 0.3%, and recommend aiming for 0.10%. Senders of more than 5,000 messages a day to Gmail need SPF, DKIM, DMARC and one-click unsubscribe. Microsoft applies similar rules to high-volume senders to Outlook.com addresses, with non-compliant mail sent to Junk. A small business is far below these volumes, but the same records improve your inbox placement and stop others spoofing your name.

## Step 8: Measure what is reliable
Open rates are unreliable. Apple Mail Privacy Protection preloads tracking images, so opens are reported even when the email was not read; one email platform's documentation says clicks, purchases, bounces and unsubscribes are stronger measures. Track click rate, bounce rate, unsubscribe rate, spam complaints, and replies or sales that came from the email, month by month. Remove addresses that bounce.

## Common mistakes and when to get help
Common mistakes: buying a list; using a customer's email you collected for an invoice to send unrelated promotions; pre-ticked boxes; a missing unsubscribe link; ignoring replies that say "stop"; and sending marketing from a webmail address instead of your own domain, where you cannot set up SPF, DKIM and DMARC. 

If the Information Regulator or a customer complains, or you are unsure whether your list is lawful, speak to a registered professional or contact the Information Regulator. This is general information; for your specific situation consult a registered professional.

## Sources and further reading
Protection of Personal Information Act 4 of 2013 (section 69 and definition of consent): Government Gazette 37067: https://www.gov.za/sites/default/files/gcis_document/201409/3706726-11act4of2013protectionofpersonalinforcorrect.pdf (26 November 2013).
Guidance Note on Direct Marketing in terms of POPIA: Information Regulator: https://inforegulator.org.za/?p=7427 (3 December 2024).
Consumer Protection Act 68 of 2008 (section 11): gov.za: https://www.gov.za/sites/default/files/gcis_document/201409/321864670.pdf (undated).
National Consumer Commission launches National Opt-Out Registry: gov.za: https://www.gov.za/news/media-statements/national-consumer-commission-launches-national-opt-out-registry-07-oct-2026 (7 October 2026).
New national registry gives consumers power to block unwanted marketing: SAnews: https://www.sanews.gov.za/node/84802 (October 2026).
Email sender guidelines: Google: https://support.google.com/a/answer/81126 (undated).
Set up SPF: Google Workspace Admin: https://knowledge.workspace.google.com/admin/security/set-up-spf (undated).
Set up DKIM: Google Workspace Admin: https://knowledge.workspace.google.com/admin/security/set-up-dkim (undated).
Set up DMARC: Google Workspace Admin: https://knowledge.workspace.google.com/admin/security/set-up-dmarc (undated).
Outlook requirements for high-volume senders: Microsoft Tech Community: https://techcommunity.microsoft.com/blog/microsoftdefenderforoffice365blog/strengthening-email-ecosystem-outlooks-new-requirements-for-high%E2%80%91volume-senders/4399730 (2025).
Apple Mail Privacy Protection FAQ (vendor documentation): Mailchimp: https://mailchimp.com/help/apple-privacy-faq/ (undated).
Last reviewed: 2026-12-02.
