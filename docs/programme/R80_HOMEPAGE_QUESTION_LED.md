# R-80: the question-led homepage

Owner brief, 2026-12-05: "InfoDot homepage redesign: emotional connection, problem-driven messaging and conversion optimisation". The
brief asked for a hero that opens on a question, shown as slides for different kinds of visitor, and a page that reads as one
conversation. During the work the owner added two instructions that shape the result:

1. Remove anything that sounds machine-written from the wording. Three copy directions were shown; the owner asked for a mix and
   approved the mixed copy.
2. "Sell a dream, then provide a solution using InfoDot and the ecosystem."

This replaces the R-73 seven-step story and the R-75 add-on lines on the homepage. The earlier rule that the hero heading is never
rewritten is lifted by this brief: the owner's proposition ("A better and connected way to build business.") now sits at the turn of
the story.

## The story, in page order

| # | Section | Heading | What it is built from |
|---|---|---|---|
| 1 | Hero | "How's business going? Really." and four more questions | Five slides; the sentence saying what InfoDot is and the two buttons stay still |
| 2 | Dream | "Picture what it's all for." | Four dream lines |
| 3 | Day | "Most days look more like this." | One day by the clock; examples, not claims |
| 4 | Turn | "What if you didn't have to work it all out alone?" | The owner's proposition, on the promise band |
| 5 | Solution | "Here's how InfoDot and the Dot platforms get you there." | Each dream line answered by the directory, Dot.Finance, Dot.Tasks/Projects/HR, and the knowledge search and library |
| 6 | Ecosystem | "One connected ecosystem. Different tools for the different things your business needs." | The journey tabs from `BusinessTools::journey()`, unchanged |
| 7 | Who | "Is this for a business like mine?" | Four rows, each a real public page |
| 8 | Steps | "What happens when I join?" | Five steps; the only thing said about cost is that the account is free |
| 9 | Trust | "Can I trust it?" | The existing four facts and links |
| 10 | Close | "That business you've been dreaming about? Let's give it somewhere to grow." | Returns to the opening question |

Removed from the homepage: the old hero (search, library card, three picture scenes), the ambition and reality sections, the support
list, the ordinary week, "check InfoDot first", the access section and the knowledge chain.

The aim stays, before Trust, with new wording the owner chose on 2026-12-06: "One million businesses is where we're headed. We start
with yours." The same partial is used on Business Tools, so both pages changed together.

## Owner's choices, 2026-12-06

After seeing three more emotional directions in the browser, the owner chose the one about who the business is for, and asked for the
extras that make joining easier:

- Hero questions 2 to 5: "Who are you building this for?", "Remember the day you decided to start?", "Who gets the first call when it
  goes well?", "What will your name be on in five years?". The first question is unchanged.
- The dream lines are about what the business is for (a mother telling people what you do, school fees, a first salary, something that
  lasts). The solution section answers each one, and the close opens with "They believed in it before it made sense."
- "Try it before you join" sits after the turn: the idea finder (only while it is open), the answer search and the directory.
- Under the hero buttons: "Free. No card. Start with one question." The close answers three doubts (registered company, who sees a
  question, only wanting answers).
- On a phone a join bar stays at the bottom between the hero and the close. Signed-in people never see it.
- A founder's note was previewed with blanks. It is not on the page; it goes in once the owner has written it.

## Frustration questions, 2026-12-06

The owner asked for frustrations an owner recognises, each answered by a live platform. They sit between the opening question and the
four about what the business is for, and each is answered again by name under "The things in your way":

| Question | What answers it |
|---|---|
| Rent is due Friday. Why has the client who owes you gone quiet? | Dot.Finance |
| Three days, no customers. How long can you keep the doors open? | The business page, bookings and its insights |
| You shook hands and did the job. Now they say they never agreed? | Dot.Engage |
| Your supplier let you down. Now your customer thinks it was you? | Dot.Pulse |
| They paid the deposit two weeks ago. Where is their order? | Dot.Forms |
| Doors open at 8. It's 7:40 and you're the only one here? | Dot.HR |
| You paid for a poster. The event is tomorrow. Where is it? | Dot.Design |
| 2am, wide awake, doing the sums again. Who do you talk to? | Questions and answers |
| When did you last take a day off without the phone ringing? | Dot.Tasks and Dot.Files |

The owner then asked for the earning programmes as answers too. Three questions for the visitor who has no business yet follow the nine,
each asked only while its Earn feature is open, and answered under "If you need a way to earn":

| Question | What answers it |
|---|---|
| The salary runs out before the month does. What could you start? | The idea finder, and the business packs |
| Everyone calls you for advice. When did anyone pay for it? | Sell what you know |
| You've said 'one day' for years. When is day one? | The 30-day challenge, and copy a business that works |

Two of these are said only while true. Until paid seminars are switched on, the advice question ends "When will you teach it to a room?"
and its answer says charging is not open yet. The sentence about copying a business appears only once a business has published its model.

That group ends with the Earn page's own caution: taking part is free, and nothing promises income.

A frustration slide shows a "What helps" panel in place of a photograph. A question about a platform is asked only while that platform
is live, so the hero has up to 17 questions and the events run to `hero_cta_q17`. The dots share the width of the text column; on a
phone the pause button sits on its own line above them and they run nine to a row.

## Rules the page keeps

- A platform is named only while `BusinessTools::shown()` says it is live and public, and its words come from the platform catalogue.
- The idea finder is mentioned only while its feature is open.
- No testimonials, counts of customers, results or prices. The page says the account is free and nothing else about cost.
- Copy has no "it isn't X, it's Y" contrasts, no dashes and no "guarantee". `HomepageStoryTest` guards the wording and the order.

## Design

Inside The Yard. The hero is a graphite gate with the question in white at display size and the turn of the first question in stencil
gold; the photograph bleeds off the right edge and is drawn across when the question changes. Sections alternate concrete and
graphite. Rules are in area colours along the top edge of a row, never down a side. Motion goes through `arrive()`/`arriveEach()`
(R-68); the hero shows itself finished if its opening stalls; reduced motion stops the slides changing by themselves.

The photographs are the existing place photographs. Pictures of real business owners need photographs from the owner, or licensed
ones the owner approves.

## Measuring it

- Sign-ups still carry `?from=hero|close|start` and are counted in the Growth Centre.
- New: `POST /home/track/{event}` adds one to a daily count in `homepage_events`. Events: the hero button and which question was
  showing (`hero_cta_q1`..`q5`), `hero_explore`, each section reached (`reach_*`), `close_cta`, `close_explore`. Nothing about the
  visitor is stored, no cookie is set, and crawlers are not counted. The Growth Centre funnel tab shows the totals.
- Registration, business set-up and platform opening were already counted by the onboarding funnel.

## Checked

Desktop 1440 and phone 375, light and dark: no sideways overflow, no broken images, buttons at least 44px on a phone, the slides
change by timer, dot and swipe, the pause button works, the Impeccable detector reports nothing on the rendered page.

## Before going live

- Run the new migration (`homepage_events`).
- Deploy is the owner's call; nothing in this change deploys itself.
