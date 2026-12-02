---
key: accepting-card-and-online-payments
title: Accepting card and online payments in South Africa: providers, fees, settlement and chargebacks
topics: Technology and tools | Money and cash flow
tags: card payments, payment gateway, merchant account, card machine, PCI DSS, chargebacks, settlement, PayFast, Yoco, SARB, PASA
duration: 1
duration_type: weeks
evidence: Based on the pages and help articles of Yoco, PayFast and Standard Bank Merchant Solutions, the PCI Security Standards Council small merchant guidance, and the SARB page on the payment system management body (PSMB) transition, all read on 2 December 2026. Fee figures are examples as read on that date and change often.
---
This entry helps a South African small business choose a way to accept card, instant EFT and other online payments, and set it up without being caught out by fees, held funds or chargebacks. You will finish with a short list of providers to compare, a fee comparison checklist, and a routine for handling disputes.

Providers named here are examples taken from their own published pages. None is recommended over another. Always check the provider's current pricing page and merchant agreement before you sign.

## The problem
Customers expect to pay by card or online. But the headline rate on a provider's website is only part of the cost. Rentals, minimum monthly fees, payout fees, long settlement holds and chargebacks can change which option is cheapest. A small business that does not understand these can lose money on each sale, or find a provider holding its funds.

## Who this is for
Owners of shops, service businesses, online stores and event or booking businesses who currently take cash or EFT only, or who want to change provider. If you are building an online shop, you will also need the software side; see InfoDot's entry on choosing business software.

## Step 1: Understand the three ways to take payments
Card machine (point of sale): you receive a device that takes card payments in person. Your cost includes a percentage per transaction and sometimes a monthly device rental or minimum fee.
Payment gateway or payment service provider: an online checkout (for a website, invoice link or app) that processes cards and other methods and pays out to your bank account. PayFast, for example, lists card payments, instant EFT, wallets and buy now pay later methods on one fee page.
Bank merchant account: the bank itself acts as your acquirer. Standard Bank's 2026 merchant pricing brochure shows a monthly minimum merchant fee and monthly terminal rental alongside commission, and says commission fees are negotiable and depend on each client's profile. It also states its 2026 fees are inclusive of VAT, so check whether quotes include VAT.

## Step 2: Know who regulates payment providers
The South African Reserve Bank (SARB) oversees the national payment system. According to the SARB page on the PSMB transition, the Payments Association of South Africa (PASA) had its recognition as the payment system management body withdrawn, and licensing, authorisation and registration of payment institutions moved to the SARB, with the transition dates running from 11 August to 2 September 2026. The SARB page says existing registrations of third-party payment providers remain valid until it publishes its Authorisation Framework. The page does not mention payment gateways separately.
What this means for you: ask any provider whether it is a licensed or registered payment institution, a bank, or working through a bank, and who the acquiring bank is. Keep the answer in writing. You can ask the SARB National Payment System Department if you want to check.

## Step 3: Gather what you need to apply
Expect to supply proof of identity, proof of address and proof of your bank account, as FICA requires. PayFast's FAQ lists these and says accepted account types are Company, Sole Trader and Non-Profit, and each must be verified before you can accept payments. Have ready: your ID, company registration documents if applicable, a recent bank statement or bank letter, your website address and a description of what you sell. If you change your bank details later, many providers pause payouts until they verify them again.

## Step 4: Compare the full cost, not just the percentage
Use the same checklist for each provider:
1. Percentage per transaction for local debit, local credit and international cards.
2. Fixed fee per transaction, if any. PayFast's page, for example, shows rates such as 3.2% plus R2.00 for cards and 2% with a R2.00 minimum for instant EFT, excluding VAT.
3. Monthly plan or rental. Yoco's pricing page shows plans at R0, R249 and R499 a month, with lower percentages on higher plans and higher monthly sales, and says online payments cost 0.5% more than card machine rates.
4. Payout fees. PayFast lists R8.70 excluding VAT for a payout and 0.8% (minimum R14.00) for an immediate payout. Yoco offers standard, weekly, fast and instant payouts.
5. Refund fees, for example R2.00 excluding VAT per refund at PayFast.
6. Minimum monthly fee, set-up fee, early-exit or device removal fee, and contract length.
7. Whether prices include or exclude VAT.
Then work out your real cost on a typical month. Multiply your expected sales by the percentage, add fixed fees and rentals, and divide by sales. Re-check after three months.

## Step 5: Check settlement times and holds
Settlement is how long until the money reaches your bank account. Yoco's help centre says standard payouts reconcile at midnight and arrive after 1 to 2 business days depending on your bank, that Sundays and public holidays are not banking days, and that payouts may be paused for up to seven working days during a security review. PayFast's FAQ mentions a 48-hour withholding period on the available balance and that a balance may be retained to reduce fraud risk. Ask each provider:
- How many days until funds reach my bank?
- When can you hold funds, for how long, and why?
- Is there a reserve or rolling hold, and how is it released?
Build the delay into your cash flow forecast.

## Step 6: Understand PCI DSS in plain terms
PCI DSS is the card industry's security standard. The PCI Security Standards Council says it covers anyone who stores, processes or transmits cardholder data, regardless of size or transaction volume, and that each payment brand decides whether a small merchant must prove compliance, so ask your acquirer or provider. Practical rules for a small business:
- Use a provider's hosted checkout or card machine so card numbers never touch your own website or notebook.
- Never write down or store card numbers, expiry dates or security codes.
- Use strong, unique passwords and two-step login on your provider dashboard.
- Ask your provider which Self-Assessment Questionnaire applies to you and whether they supply it.
Also review InfoDot's entry on small business cybersecurity.

## Step 7: Prepare for chargebacks
A chargeback is when a customer's bank reverses a card payment. Yoco's chargeback page describes the usual path: the acquiring bank notifies the provider, you are emailed the claim and have 3 working days to send documents, the bank decides, and resolution typically takes 30 to 90 days. If the chargeback is accepted you are liable for the claim and associated fees, and the page warns that chargebacks could lead to account termination. Yoco's page says goods not delivered can be disputed for up to 540 days. PayFast's terms allow it to recover chargebacks from your proceeds or bank account and to hold funds until the card scheme dispute window closes.
Reduce risk by keeping invoices, signed proof of delivery, signed acknowledgment that a service is complete, refund records and all customer messages. Describe your business clearly on the card statement. Refund quickly when a customer is right.

## Step 8: Test, go live and reconcile
1. Do a small live transaction and a refund on yourself.
2. Confirm the amount, fees and expected payout date in the dashboard.
3. Each week, match the provider's settlement report to your bank statement and your sales records.
4. Record fees as an expense in your books. See InfoDot's entry on separating business and personal money.

## Common mistakes and when to get help
- Comparing only the headline percentage.
- Signing a long contract with a rental and early-exit fee before testing.
- Forgetting that fees may exclude VAT.
- Expecting same-day money and running short on cash.
- Storing card details yourself.
- Ignoring chargeback emails, which have short deadlines.
Escalate unresolved problems with a provider through its complaints process, and ask your bank for help if it is the acquirer. For a registered payment institution, the SARB is the regulator. This is general information; for your specific situation consult a registered professional.

## Sources and further reading
Pricing: Yoco: https://www.yoco.com/za/pricing/ (undated, read 2 December 2026).
Yoco Payouts, guidelines, schedule, reports: Yoco Help Centre: https://support.yoco.help/en/articles/109595-yoco-payouts-guidelines-schedule-reports (undated).
Yoco Chargebacks and Disputes: Yoco: https://www.yoco.com/za/articles/chargebacks/ (undated).
Our fees: PayFast: https://payfast.io/fees/ (undated, read 2 December 2026).
General Terms and Conditions: PayFast: https://payfast.io/legal/general-terms-conditions/ (undated).
Merchant FAQs: PayFast: https://payfast.io/faq/merchant-faqs/ (undated).
Merchant Solutions 2026 pricing: Standard Bank: https://www.standardbank.co.za/static_file/South%20Africa/PDF/Business%20Pricing/2026/Merchant%20Solutions%20Pricing%20brochure%202026.pdf (effective 1 January 2026).
PCI DSS guidance for small merchants: PCI Security Standards Council: https://www.pcisecuritystandards.org/merchants/ (undated).
PSMB transition: South African Reserve Bank: https://www.resbank.co.za/en/home/what-we-do/payments-and-settlements/psmb (2026).
Last reviewed: 2026-12-02.
