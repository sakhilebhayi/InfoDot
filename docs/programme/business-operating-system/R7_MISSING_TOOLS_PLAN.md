# R7: short plans for the missing tools

26 December 2026. A plan, not a build. Read from InfoDot and Dot.Finance on their main branches. Each tool is its own release with its own go.

## 1. Purchase requests, orders and receiving

**Home: Dot.Finance.** It already owns suppliers, supplier bills, approval rules with amount limits, and payments. An order kept anywhere else would be a
second version of the same purchase.

**What exists:** `ApprovalPolicy` (who approves what, over which amount), bills with their own numbers, supplier reference and lines, duplicate checks, and
the work contract that lets an InfoDot step ask for a bill. **What does not:** no request, no order, no record of what arrived, and no way to compare a bill
with an order.

| Part | What it does |
|---|---|
| A. Request | Someone asks for goods or a service: what, how many, expected cost, why, and by when. It follows the business's approval rule for its amount |
| B. Order | An approved request becomes a numbered order to one supplier, sent as a PDF. An order can be closed or cancelled with a reason, never quietly edited after it is sent |
| C. Receiving | What arrived, how many, by whom and when. Part deliveries are allowed |
| D. Matching | A bill opened from an order starts with its lines. Differences in quantity or price are shown to whoever approves the bill |

Rules: nothing is posted to the ledger before the bill, so orders change no figures in the books. The person who asks does not approve their own request
unless the rule already allows it. New approval subject `purchase`. Built A and B, then C and D, switched off.

**InfoDot's side:** a step can ask for a purchase request, as it asks for a bill today. The contract is written down in Dot.Finance first.

**Before it starts:** Dot.Finance pull request 120 (roles) should land first, because it decides who may raise a request. Dot.Finance deploys last.

## 2. A sales pipeline

**The choice is the owner's. Recommendation: InfoDot, on top of the enquiry inbox.**

| | InfoDot enquiry inbox | Dot.Engage | Dot.Finance |
|---|---|---|---|
| Already there | Enquiries, who has it, follow-up date with a reminder, internal notes, and since R6 the quote process | Agreements, signing, meetings | Customers and quotes |
| Missing | Stages, expected value, a lead added by hand, won or lost with the reason | Everything before an agreement: no customers and no leads | Anything before a quote |
| Main risk | A person who phoned has no InfoDot account, so a lead needs its own contact details and privacy rules | Leads would be copied from InfoDot, so two versions | Salespeople would need access to the books |

Shape: stages New, Contacted, Quoted, Won, Lost on enquiries of the sales kinds; expected value and expected month; a lead added by hand with a name and one
way to reach them; a list by stage that works on a phone. The customer is created in Dot.Finance only when a quote is needed. Private to the people who handle
enquiries, as the inbox is today. Contact details of leads are personal information: a purpose, a time after which they are removed, and an entry in the data
inventory are part of the first pull request.

## 3. Customer support requests

**The owner chose the enquiry inbox on 27 December 2026. Built, behind the switch "Customer support requests", in development.** A separate desk would have
repeated the category, person responsible, statuses and follow-up reminders the inbox already has. InfoDot's own help desk (`App\Services\Support`) is something else.

| Part | How it works |
|---|---|
| What counts | Enquiries sent as "Help with something you bought". Whoever handles another enquiry can make it a support request |
| Priority | High, normal or low, set by whoever handles it. The change is kept in the conversation as an event |
| Answer by | Hours for each priority, set by the owner or an administrator. None is suggested, and with none set nothing is ever late. The clock starts at the first unanswered message and stops at a reply, or when it is resolved or closed. An internal note is not a reply |
| Weekends | The business chooses whether Saturdays and Sundays count, in its own time zone. Nights and public holidays always count |
| Late | Worked out when a page is read, so no new scheduled job. A count and a list in the inbox, and first on the workspace's waiting customers. Members see only the ones given to them. No reminder is sent when a request becomes late |
| The question | When it is marked resolved, the customer gets a notice and is asked on the conversation's page. An email goes too, unless one about the same conversation went in the last few minutes, as with a reply just before. "Not yet" needs a few words, which become their next message and open the request again |
| Private | The customer never sees the priority, the answer-by time or who handles it |

The same change shows inbox times in local time. They were the server's time, two hours early in South Africa.

## 4. Stock

**Last, and not decided here.** Stock needs receiving first. The only stock record today is in Dot.Emall and is tied to products sold there. A stock item needs
one owner before anything is built, because its value ends up in the books. A plan follows once orders and receiving are in use.

## 5. Order

1. Support requests in the inbox: the smallest, and it needs no other platform.
2. The pipeline in the inbox: it shares the same screens.
3. Purchase requests and orders in Dot.Finance, then receiving and matching.
4. Stock.
