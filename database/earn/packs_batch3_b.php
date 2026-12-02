<?php

/* Batch 3 (b): three business packs drafted by the library account; reviewed before publishing. Same rules as the earlier packs. Last reviewed 2026-12-02. */
return [
    'import-for-resale-trader' => [
        'title' => 'Import small quantities to resell',
        'offer' => <<<'T'
You test demand with a small local order, then bring in a small, safe, unregulated product line from a foreign supplier and resell it to people you can reach.
T,
        'steps' => <<<'T'
Step 1: Read the warning first: Importing has fixed costs and legal rules that do not shrink with a small order. Customs duty, import VAT, a clearing agent and bank charges all add to the supplier price (see the worked example in What people charge). So you first test demand with local stock. You are done when you accept that you may sell local stock first and import only after it sells.
Step 2: Pick a safe product: Choose something small, light, new, non-electric, non-food, not branded by someone else, and not a medicine, cosmetic, toy, battery or plug-in item. Examples: plain stationery, kitchen tools, simple fabric items. You are done when your product is not on the "avoid" list in Legal and tax below.
Step 3: Test demand with local stock: Buy 10 to 20 units of a similar item from a local wholesaler, importer or market and sell them in 2 weeks, using the message in Your first customer. Keep each receipt. You are done when you sold at least 10 units to people who are not family and you know what they said and paid.
Step 4: Register your business: See InfoDot's solution: Register your business properly. You need a registered business before SARS will register you as an importer. Check on sars.gov.za what applies to a sole proprietor, a close corporation or a company. You are done when you have your registration papers and your own bank account (see InfoDot's solution: Separate business and personal money).
Step 5: Register for income tax: Register with SARS on eFiling. See InfoDot's solution: SARS compliance for small businesses. You are done when you have your tax number and can log in to eFiling.
Step 6: Register as an importer with SARS Customs: On sarsefiling.co.za, link your organisation profile to your individual profile, assign the customs registration rights and roles, capture the application and submit it. SARS lists documents such as proof of address, certified ID, company papers, SARS letters and proof of bank details. You must be over 18 with a SA address. You are done when SARS sends you an importer registration and customs client number. If you hit a problem, call the SARS Contact Centre on 0800 00 7277.
Step 7: Find the tariff heading and duty rate: Every product has a tariff heading that fixes the duty rate. Ask a licensed clearing agent or search the Tariff Book on sars.gov.za. If it is unclear, SARS can give a written tariff determination. You are done when you have the heading and duty rate in writing.
Step 8: Check restrictions: Open the SARS Consolidated List of Prohibited and Restricted Imports and Exports (Excel file on the SARS prohibited goods page) and search your tariff heading. Check nrcs.org.za for compulsory specifications. You are done when you know your product is not prohibited, needs no permit, and is not under NRCS control, or you have chosen another product.
Step 9: Work out your landed cost: Add supplier price, freight, insurance, duty, import VAT, clearing agent, local transport and bank and exchange costs. Divide by units. Use the worked example in What people charge. You are done when you know the cost of one unit delivered to you and a selling price with at least 30% margin (see InfoDot's solution: Break-even and margins).
Step 10: Choose a clearing agent and get one written quote: Ask 3 licensed clearing agents or freight forwarders for a written all-in quote, listing agent fee, port or terminal charges, transport and storage. See InfoDot's solution: Importing for resale. You are done when you have 3 quotes and have picked one. Give the agent written authority.
Step 11: Place a very small first order: Order only what you could lose without hardship. Pay by bank transfer through your bank's international payments desk against a pro forma invoice. Ask for photos of your exact units first. See InfoDot's solution: Selling in foreign currency and FX risk. You are done when the goods are paid and booked with your agent.
Step 12: Sell and set up how you get paid: Take orders by WhatsApp, post photos, quote delivered prices. See InfoDot's solution: Finding your first customers and Accepting card and online payments. You are done when the first customer has paid.
Step 13: Handle returns and complaints properly: Under the Consumer Protection Act a buyer may return faulty goods within six months and you must repair, replace or refund at their choice. As the importer you share the liability. Keep your supplier's contact. See InfoDot's solution: The Consumer Protection Act for sellers. You are done when you have a one-page returns note.
Step 14: Record every shipment: Keep the invoice, transport papers, customs declaration and payment proof in one folder per shipment. See InfoDot's solution: Business tax deductions and record keeping. You are done when you can show every rand for one shipment.
Step 15: Reorder carefully: Reorder only items that sold within about 4 weeks, using your real landed cost. You are done when your second order rests on real sales.
T,
        'who_buys' => <<<'T'
Friends, neighbours and colleagues who want a plain, useful product at a fair price.
Small shops, market traders and hair or beauty salons who buy small lots of non-regulated items to resell.
Customers in local Facebook community groups and WhatsApp groups where members already sell and buy.
Schools, churches and clubs buying in bulk for events.
T,
        'price_note' => <<<'T'
Use landed cost plus margin, then compare with 3 local sellers of a similar item. Worked example, example only, use your own costs: 40 units at R30 each from the supplier is R1 200. Freight R400. Customs value R1 600. Duty at an example 10% is R160. Import VAT: (R1 600 + 10% of R1 600 + R160 duty) x 15% = R288. Clearing agent R600. Local transport R150. Bank and exchange costs R100. Total landed cost R2 898, which is R72.45 a unit. If you sell at R120 a unit, profit is R47.55 a unit, or R1 902 on all 40 units, before your time and returns. Real duty rates and fees depend on the product and the quote you get. Check the SARS Tariff Book and your agent's written quote.
T,
        'needs' => <<<'T'
A phone with a camera and WhatsApp.
A registered business with a bank account (see InfoDot's solution: Register your business properly).
SARS eFiling access and importer registration (the process is on sars.gov.za).
A small first order budget (example only, R500 to R2 000). Important: fixed costs such as the agent fee may be more than R2 000 on their own, so test with local stock first. Only import when you have proof of demand and a written all-in quote you can afford.
A folder (paper or Dot.Files) for supplier invoices and customs documents.
T,
        'first_customer' => <<<'T'
Say or send: "I am selling [item] at R[price] each. It is [colour, size, use]. Delivery in [area]. Want one?"
Offer: a small first lot at a fair price, and say plainly when the goods arrive.
Prospects: 3 people you know who have asked for this item, 1 local WhatsApp or Facebook community group you belong to, and 1 small shop or salon owner who would buy 5 or more.
For imported stock, do not take payment for goods you do not have yet unless you tell the buyer the date and offer a refund if you cannot deliver (Consumer Protection Act, delivery section).
T,
        'templates' => <<<'T'
Landed cost sheet: supplier price, freight, insurance, customs value, duty, import VAT, agent fee, transport, bank costs, total, per unit, selling price, margin.
Supplier checklist: name, address, reviews or references, photos of your exact item, price in rand and in foreign currency, shipping terms, lead time, payment terms, returns.
Clearing agent authority letter: what the agent may do, which shipment, the fee, who pays storage if goods are held.
Returns note: one page, six-month rule for faulty goods, how to contact you.
Order tracker: date, customer, item, paid or not, delivered or not.
T,
        'legal_tax' => <<<'T'
SARS income tax: register for income tax as soon as your business has any income. SARS customs: register as an importer on eFiling first. See InfoDot's solution: SARS compliance for small businesses.
VAT: compulsory when taxable supplies pass R2.3 million in 12 months, voluntary from R120 000 (as administratively applied from 2026-04-01 per SARS, as at December 2026, re-check). See InfoDot's solution: VAT for small businesses in practice.
Importer registration and customs client number: issued by SARS Customs. Bring ID, proof of address, company papers, SARS letters and proof of bank details. You are done when SARS confirms your registration.
Duties and import VAT: paid at clearance. SARS publishes the VAT formula on its Duties and Taxes for Importers page. Duty depends on the tariff heading and country of origin.
Prohibited and restricted goods: some goods may never enter, some need a permit or letter from another body. SARS publishes a Consolidated List by tariff heading. Used or second-hand goods need an ITAC permit per InfoDot's solution: Importing for resale.
NRCS compulsory specifications and Letters of Authority apply to categories such as electrical and electronic goods. Confirm on nrcs.org.za before ordering anything that plugs in or has a battery. We could not open the NRCS pages for this pack, so confirm the process and labelling rules there.
Counterfeit goods: importing, holding or selling counterfeits is prohibited under the Counterfeit Goods Act. Never buy branded copies.
BEGINNERS SHOULD AVOID: electronics and chargers, batteries, anything that plugs in, cosmetics, food, supplements, medicines, children's toys and products, used goods, branded copies, tyres, chemicals, alcohol, tobacco, weapons.
Foreign payments go through an Authorised Dealer (your bank) and need the supplier's invoice and transport documents. See InfoDot's solution: Importing for resale.
Consumer Protection Act applies to you as the seller and importer: six-month faulty goods right, delivery, plain-language terms. See InfoDot's solution: The Consumer Protection Act for sellers.
Insurance: see InfoDot's solution: Business insurance for small firms. Cost not verified.
We could not confirm the current rules on low-value consignments and parcels for small imports. Do not plan your first order around any threshold. Ask your agent or SARS for the current rule in writing.
T,
        'first_1000' => <<<'T'
Labelled example only, use your own prices.
Weeks 1 and 2: buy 20 units of a local item at an example R50 each (R1 000) and sell at an example R90. Profit is R40 a unit.
Weeks 2 to 4: selling all 20 gives R800 profit. Sell 5 more units from a second small local lot to reach R1 000 profit (25 units x R40).
Week 5 onward: use real sales and a written agent quote to decide on a first import. With the landed cost example in What people charge, profit is R47.55 a unit, so 22 units sold gives R1 046 profit.
These are plans with arithmetic, not predictions. If units do not sell, stop and learn why before ordering more.
T,
        'sources' => <<<'T'
What is an importer?: SARS: https://www.sars.gov.za/customs-and-excise/registration-licensing-and-accreditation/importers/: undated
Duties and Taxes for Importers: SARS: https://www.sars.gov.za/customs-and-excise/duties-and-taxes/duties-and-taxes-for-importers/: undated
Prohibited, restricted and counterfeit goods: SARS: https://www.sars.gov.za/customs-and-excise/prohibited-restricted-and-counterfeit-goods/: updated 6 November 2026
Changes to customs import system: SARS: https://www.sars.gov.za/media-release/changes-to-customs-import-system/: 8 August 2024
Value-Added Tax: SARS: https://www.sars.gov.za/types-of-tax/value-added-tax/: read 2 December 2026
Consumer Protection Act 68 of 2008: Government of South Africa: https://www.gov.za/sites/default/files/gcis_document/201409/321864670.pdf: undated
Import Control: ITAC: https://itac.org.za/import-control/: undated
Currency and Exchanges Manual for Authorised Dealers: South African Reserve Bank: https://www.resbank.co.za/content/dam/sarb/what-we-do/financial-surveillance/financial-surveillance-documents/2026/Currency%20and%20Exchanges%20Manual%20for%20Authorised%20Dealers.pdf: 2026-10-08
Last reviewed: 2026-12-02.
T,
        'starts_with' => 'phone', 'budget' => 2000, 'hours' => 6, 'place' => 'both',
        'skills' => ['selling', 'numbers', 'organising'], 'enjoys' => ['selling', 'organising'],
        'tools' => ['sheet', 'files', 'tasks'],
    ],

    'handyman-and-small-contractor' => [
        'title' => 'Handyman and small repairs contractor',
        'offer' => <<<'T'
You do safe, non-regulated home and small-business jobs such as painting, tiling, patching, shelves, fitting and general repairs for households and shops near you, quoted in writing and paid by deposit and invoice.
T,
        'steps' => <<<'T'
Step 1: Know what you must never do: Do NOT do electrical work, plumbing work or gas work. Electrical installation work needs a registered person who signs a certificate of compliance. Plumbing needs a registered plumber (the PIRB registers plumbers). Gas installations need a registered gas installer and a certificate of conformity. If a customer asks, say "I do not do that, you need a registered electrician, plumber or gas installer." You are done when you can say that sentence without feeling bad.
Step 2: Also never touch structure or height: No load-bearing walls, no roof work, no building extensions, no demolition, no excavation, no asbestos. If a job involves these, decline. You are done when you have a written list of "jobs I do" and "jobs I decline" (see Templates).
Step 3: Pick your 3 jobs: Choose three from painting, tiling, wall patching, shelves and curtain rails, door and handle fitting, caulking, furniture assembly, small garden gates, cleaning of gutters from the ground. Practise on your own home or a family member's. You are done when you have finished two practice jobs you are proud of and photographed them.
Step 4: Get basic tools and safety gear: Ladder in good condition, drill, spirit level, tape measure, brushes and rollers, dust sheets, mask, safety glasses, gloves, a first aid kit. Buy only what your first jobs need (example only, R500 to R2 000). You are done when you have everything on your list and a tool you can carry in one trip.
Step 5: Register your business: See InfoDot's solution: Register your business properly. You can start as a sole trader. You are done when you have a business name, a bank account (see InfoDot's solution: Separate business and personal money) and a plan for SARS (see Legal and tax).
Step 6: Set your price: Use time and materials. Choose an hourly rate that covers your tools, travel and the days with no work. Add materials at cost plus a small handling fee. Use the worked example in What people charge. See InfoDot's solution: Pricing products and services. You are done when you can give a quote for a small job in 5 minutes.
Step 7: Make your quote: A written quote must show the job, what is not included, price for labour, price for materials, start date and how long, deposit, and how you will be paid. If you repair or work on a customer's property, the Consumer Protection Act needs your estimate to be authorised before you charge. You are done when the customer replies "Yes" or signs.
Step 8: Ask for a deposit: Ask for the cost of materials upfront, and the balance on finishing. The CPA lets you ask for a reasonable deposit. Buy the materials with the deposit and keep the receipts. You are done when the deposit is in your account before you buy materials.
Step 9: Work safely: Wear your mask and glasses, use the ladder on firm flat ground, keep it only to heights where a fall would not badly hurt you, clear dust and offcuts every day, and photograph before and after. See InfoDot's solution: Small contractor, CIDB and safety. You are done when you finish a job without injury or damage.
Step 10: Get your first three jobs from people near you: Tell neighbours, post in your local WhatsApp and Facebook community groups, and ask your church or club. Use the script in Your first customer. See InfoDot's solution: Finding your first customers. You are done when three people have said yes.
Step 11: Invoice and get paid: Send your invoice the day you finish, with your bank details and a due date of 7 days. Keep copies. See InfoDot's solution: Getting paid on time. You are done when the money is in your account.
Step 12: Ask for a photo and a referral: After payment, ask the customer for a short review and a name of one person who may need help. Add your best 6 photos to a Google Business Profile (see InfoDot's solution: Google Business Profile setup). You are done when you have 3 reviews.
Step 13: Insure yourself: Public liability insurance covers damage to someone else's property or injury caused by your work. Get quotes from 3 insurers or a broker. See InfoDot's solution: Business insurance for small firms. You are done when you have a policy or have decided how long you will wait.
Step 14: If you take on a helper: Register as an employer with the Compensation Fund (COIDA) and keep the letter of good standing. Pay at least the national minimum wage, R30.23 an hour as at March 2026 per the Minister's statement. See InfoDot's solution: COIDA and workplace safety basics and InfoDot's solution: Hiring your first employee. You are done when the helper has a written agreement.
Step 15: Keep going: Do a repeat visit or a small maintenance plan for the same customers. See InfoDot's solution: Keeping the customers you have. You are done when 1 in 3 customers has booked again.
T,
        'who_buys' => <<<'T'
Homeowners and tenants who want small jobs done and cannot find someone they trust.
Landlords and letting agents who need repainting and small fixes between tenants.
Small shops and offices who need shelves, signage fitting, patching and painting.
Neighbours and community groups on WhatsApp and Facebook.
Older people who need help with small jobs around the house.
T,
        'price_note' => <<<'T'
Price by time and materials. Worked example, example only, use your own costs and local prices: you decide an hourly rate of R150 (compare with 3 local handymen first). Job: paint one small bedroom. Labour 6 hours x R150 = R900. Paint and supplies at cost R450. Handling fee 10% on materials = R45. Quote R1 395. Deposit R495 for materials, balance R900 on finishing. Check local prices by asking 3 local handymen for quotes on the same job and by looking at what building suppliers charge for the materials.
T,
        'needs' => <<<'T'
A phone for photos and WhatsApp.
Basic hand and power tools for your chosen jobs (example only, R500 to R2 000).
Safety gear: mask, glasses, gloves, first aid kit.
A ladder in good condition.
A way to carry your tools to jobs.
T,
        'first_customer' => <<<'T'
Say or send: "Hi, I do small jobs at home: painting, patching, shelves and tiling. I can come this week and quote you in writing. What needs doing?"
Offer: a small first job at a fair price with the deposit and written quote.
Prospects: 3 neighbours or relatives who have said something needs fixing, 1 local community group, 1 landlord or letting agent.
Show 2 practice photos. Do not claim you are registered for electrical, plumbing or gas work.
T,
        'templates' => <<<'T'
Jobs I do and jobs I decline: one page, shown to customers.
Quote: job description, what is not included, labour price, materials price, handling fee, total, start date, deposit, how to pay, sign here.
Simple agreement: scope, price, deposit, balance, who buys materials, access, cancellation, defects (I will fix faults at my cost for 30 days, example), your contact.
Daily safety checklist: ladder, mask, glasses, gloves, dust sheets, bin bag, first aid, phone.
Invoice: job, date, amounts, bank details, due date.
T,
        'legal_tax' => <<<'T'
SARS income tax: register with SARS once you earn; see InfoDot's solution: SARS compliance for small businesses. VAT is compulsory when your taxable supplies pass R2.3 million in 12 months and voluntary from R120 000 (as administratively applied from 2026-04-01 per SARS, as at December 2026, re-check).
Electrical: a certificate of compliance can only be issued by a registered person under the Electrical Installation Regulations. Do not do this work.
Plumbing: use a registered plumber. PIRB registration is how plumbers are registered; ask to see the certificate. Do not do this work.
Gas: installations need a certificate of conformity from a registered gas practitioner under the Pressure Equipment Regulations. Do not do this work.
CIDB: only needed for public-sector and larger work. See InfoDot's solution: Small contractor, CIDB and safety. Private household jobs generally do not need it.
COIDA: register with the Compensation Fund if you employ helpers. See InfoDot's solution: COIDA and workplace safety basics.
Consumer Protection Act: written estimate before charging for work on a customer's property (section 15), reasonable deposit and cancellation charge (section 17), plain language. See InfoDot's solution: The Consumer Protection Act for sellers.
Building work and municipal approval: alterations to structure, extensions and plumbing or drainage changes may need approval from the municipality. Decline these jobs and ask your municipality if unsure.
Public liability insurance is not required by law for this pack but is wise; cost not verified.
Employing helpers: BCEA, UIF and minimum wage rules apply. See InfoDot's solution: Hiring your first employee.
T,
        'first_1000' => <<<'T'
Labelled example only, use your own prices.
Week 1: practise jobs and photos, and send the script to 10 people.
Week 2: Job A, hang shelves and a curtain rail, 3 hours x R150 = R450 labour.
Week 3: Job B, patch and paint a small wall, 4 hours x R150 = R600 labour.
Total R1 050 labour, before materials (paid from the deposit) and your costs. This is a plan with arithmetic, not a prediction.
T,
        'sources' => <<<'T'
Register with the Compensation Fund: gov.za: https://www.gov.za/services/compensation-fund/register-compensation-fund: undated
Electrical Installation Regulations, 2009 (regulations 7 and 9 on certificates of compliance): Acts Online: http://www.acts.co.za/occupational-health-/ei2009_regs_electrical_installation: undated
Certificate of conformity for gas installations (Pressure Equipment Regulations, 2009): Acts Online: https://source.acts.co.za/occupational-health-and-safety-act-1993/per_nr734_annexure_1_certificate_of_conformity_for_gas_installations.php: undated
Gas installations, what homeowners need to know: Private Property: https://www.privateproperty.co.za/advice/property/articles/regulations-about-gas-installations-home-owners-should-know/509: undated
How to find a professional plumber: Home-Dzine: https://home-dzine.co.za/diy/repair-iopsa.htm: undated
Value-Added Tax: SARS: https://www.sars.gov.za/types-of-tax/value-added-tax/: read 2 December 2026
National Minimum Wage increase to R30.23 per hour: Government of South Africa: https://www.gov.za/news/media-statements/minister-nomakhosazana-meth-increases-statutory-national-minimum-wage-r3023: 2026
Consumer Protection Act 68 of 2008: Government of South Africa: https://www.gov.za/sites/default/files/gcis_document/201409/321864670.pdf: undated
Last reviewed: 2026-12-02.
T,
        'starts_with' => 'skill', 'budget' => 2000, 'hours' => 10, 'place' => 'local',
        'skills' => ['organising', 'selling'], 'enjoys' => ['helping', 'people'],
        'tools' => ['forms', 'finance', 'tasks'],
    ],

    'whatsapp-shop' => [
        'title' => 'WhatsApp shop with a catalogue',
        'offer' => <<<'T'
You sell products from a local supplier to people you can reach, using the WhatsApp Business app with a catalogue, quick replies and labels to take and track orders.
T,
        'steps' => <<<'T'
Step 1: Choose what to sell: Pick something small, legal and in demand near you, such as snacks, household items, accessories or stationery. Check the WhatsApp Business Messaging Policy: it restricts goods such as firearms, drugs, alcohol, tobacco, medical products and adult products on WhatsApp. You are done when your product is not on that list.
Step 2: Find a supplier: Ask 3 local wholesalers, makers or importers for a written price list and ask if they will deliver or let you pay after you sell. See InfoDot's solution: Managing suppliers and purchasing. You are done when you have a written price and one supplier who agrees in writing to the terms.
Step 3: Set your price: Cost plus margin, compared with 3 local sellers. See InfoDot's solution: Pricing products and services and the worked example in What people charge. You are done when each item has a selling price in rands.
Step 4: Download WhatsApp Business: Install it from the app store, register your business number, and keep your personal WhatsApp on another number if you can. The WhatsApp Business app is meant for small businesses on one device. You are done when your business name shows at the top of chats.
Step 5: Fill the business profile: Add logo, description, opening hours, and website or Facebook page if you have one. WhatsApp calls this your virtual storefront. You are done when the profile shows your hours and what you sell.
Step 6: Build the catalogue: Add each item with clear photos, a name, a price in rands and a short description. Group similar items into collections. You can share one item or the whole catalogue as a link. You are done when you have at least 6 items and have sent the link to your own phone.
Step 7: Set labels and quick replies: Make labels such as New enquiry, Quote sent, Awaiting payment, Paid, Delivered. Make 5 quick replies: price list, how to pay, delivery times, returns, thank you. You are done when you can filter by "Awaiting payment".
Step 8: Set greeting and away messages: The greeting welcomes new customers. The away message replies outside opening hours and says when you are back. You are done when a test message from another phone gets the greeting.
Step 9: Decide how you get paid: Use bank EFT or a payment link. See InfoDot's solution: Accepting card and online payments. Options include PayFast, Yoco, Paystack, SnapScan or your bank. Check each one's fees, how long payouts take, whether you must verify your business, and what happens with chargebacks. Never release goods on a screenshot only: check the money in your own bank app. You are done when you can accept payment in one tap.
Step 10: Get your first customers: Send the catalogue link to 20 people who may want it, by one message each, and post in your community groups with their rules. See InfoDot's solution: Finding your first customers. You are done when you have 3 enquiries.
Step 11: Take your first order: Confirm item, price, delivery cost, address and date in the chat. Apply the label. Ask for payment before ordering stock from your supplier. You are done when the first customer has paid.
Step 12: Deliver: Options are collection, a local courier, a pick-up point or a taxi parcel. Tell the customer the date. Keep proof of delivery. Under the CPA you must deliver at the agreed time and place, or the customer may cancel without penalty. You are done when the customer confirms receipt.
Step 13: Track every order: Use the tracker in Templates, a spreadsheet (Dot.Sheet) or Dot.Tasks. You are done when you can see who paid, who got goods and who you must chase.
Step 14: Build a consent list: Ask customers "May we send you offers on WhatsApp? Reply YES. Reply STOP any time." Save the reply with the date. Only message people who said yes. You are done when you have 10 yes replies.
Step 15: Grow carefully: Add items, ask for reviews, and send a monthly offer to people who opted in. See InfoDot's solution: Using WhatsApp Business for customer service and sales. You are done when a customer orders for the second time.
T,
        'who_buys' => <<<'T'
Friends, neighbours, colleagues and church or club members.
Members of local community groups on WhatsApp and Facebook.
Parents at your child's school and workplace colleagues.
Small shops and offices buying for their own use.
T,
        'price_note' => <<<'T'
Price is cost plus margin, checked against 3 local sellers. Worked example, example only, use your own costs: you buy a set of 3 storage containers at R90. Delivery to the customer costs you R20. Payment fee about R3 (check your provider). Total cost R113. You want R40 margin, so you sell at R153 and round to R150. Profit about R37 a set. Check local prices by messaging 3 sellers in your area and looking at their catalogues.
T,
        'needs' => <<<'T'
A smartphone with data and the WhatsApp Business app.
A number customers can reach during your hours.
A supplier who gives written prices and is willing to deliver or let you pay after you sell.
A clear photo spot (daylight and a plain wall).
A bank account and a payment method.
Example only, budget R0 to R500 for a sample and data.
T,
        'first_customer' => <<<'T'
Say or send: "Hi, I now sell [product]. Here is my catalogue: [link]. Delivery in [area] on [days]. Want to see it?"
Offer: free delivery on a first order in your area only if you can afford it, or a small first-order discount you worked out.
Prospects: 5 friends, 5 neighbours, and 1 community group, one message each.
Do not add people to groups or lists without asking. Do not buy contact lists.
T,
        'templates' => <<<'T'
Price list: item, cost, selling price, margin, stock source.
Quick replies: how to order, how to pay, delivery times, returns, thank you.
Order tracker: date, customer, item, price, paid, delivered, notes.
Returns note: six months for faulty goods, how to contact you.
Opt-in line: "May we send you offers on WhatsApp? Reply YES. Reply STOP any time."
T,
        'legal_tax' => <<<'T'
SARS income tax: register with SARS once you earn; see InfoDot's solution: SARS compliance for small businesses. VAT is compulsory when your taxable supplies pass R2.3 million in 12 months and voluntary from R120 000 (as administratively applied from 2026-04-01 per SARS, as at December 2026, re-check).
Business registration: see InfoDot's solution: Register your business properly. Your goods may need a licence or compliance step of their own (food needs compliance, see InfoDot's solution: Food business compliance (R638)).
WhatsApp Business Messaging Policy: you may only message people who gave you their number and opted in. You are responsible for your opt-in method and must honour block and opt-out requests. Restricted categories include firearms, drugs, alcohol and tobacco, medical products and adult products. Commerce features must follow the Meta Commerce Policy. WhatsApp does not process or fulfil your sales; you are responsible for your transactions, including sales terms and taxes.
POPIA: consent for electronic direct marketing; customers' details only for the purpose you told them. See InfoDot's solution: POPIA for small businesses.
Consumer Protection Act: delivery at the agreed time, six-month faulty goods right, correct prices and honest advertising. See InfoDot's solution: The Consumer Protection Act for sellers and InfoDot's solution: Selling online legally in South Africa.
Payments: see InfoDot's solution: Accepting card and online payments. No licence is needed to receive an EFT, but never hold other people's money.
Insurance: see InfoDot's solution: Business insurance for small firms. Cost not verified.
T,
        'first_1000' => <<<'T'
Labelled example only, use your own prices.
Using What people charge example, profit is about R37 a set.
Week 1: set up, 6 items, 20 messages.
Week 2: 5 sets sold, profit about R185.
Week 3: 8 sets sold, profit about R296.
Week 4: 10 sets sold, profit about R370. Total about R851.
Add 4 more sets in week 5 for about R148 to pass R1 000 profit. This is a plan with arithmetic, not a prediction.
T,
        'sources' => <<<'T'
WhatsApp Business app features: WhatsApp Business: https://whatsappbusiness.com/products/business-app-features/: undated
WhatsApp Business Messaging Policy: WhatsApp Business: https://whatsappbusiness.com/policy/: undated
How to use broadcast lists: WhatsApp Help Center: https://faq.whatsapp.com/iphone/23782313: undated
Guidance Note on Direct Marketing in terms of POPIA: Information Regulator: https://inforegulator.org.za/?p=7427: 3 December 2024
Consumer Protection Act 68 of 2008: Government of South Africa: https://www.gov.za/sites/default/files/gcis_document/201409/321864670.pdf: undated
Fees: PayFast: https://payfast.io/fees/: undated
Pricing: Yoco: https://www.yoco.com/za/pricing/: undated
Value-Added Tax: SARS: https://www.sars.gov.za/types-of-tax/value-added-tax/: read 2 December 2026
Last reviewed: 2026-12-02.
T,
        'starts_with' => 'phone', 'budget' => 500, 'hours' => 6, 'place' => 'both',
        'skills' => ['selling', 'social', 'organising'], 'enjoys' => ['selling', 'people'],
        'tools' => ['sheet', 'tasks', 'forms'],
    ],
];
