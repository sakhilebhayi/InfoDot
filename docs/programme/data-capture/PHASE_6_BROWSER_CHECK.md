# Data capture Phase 6: the improved forms checked in a browser

Brief `INFODOT_INTELLIGENT_DATA_CAPTURE.md`, Phase 6: "Test and verify". Every form the four builds (#438, #440, #496, #497) improved was opened in a real browser on a local copy. It used a scratch database, a local test owner and a local test business. Production was not touched, and nothing was sent.

## 1. How it was checked

For each form:
- the input type and keyboard a phone would show;
- autocomplete;
- the label;
- the hint linked to the field.

Then the values people actually type were entered and the form was saved. After each save, the page was checked for:
- what came back;
- whether the field was marked invalid;
- where the reason appeared;
- what the database held.

The fixed location error was also checked at phone width (375 px) in dark colours.

## 2. Results

| Form | Field | Keyboard and hint | Typed and saved | Result |
|---|---|---|---|---|
| Business profile | Website | Web keyboard, hint linked | `northwind.co.za` saved as `https://northwind.co.za` | Pass |
| Business profile | Business phone | Phone keypad, hint linked | `082 555 0101` saved as `+27 82 555 0101` | Pass |
| Business profile | Social links (7) | Web keyboard, hint linked | `@northwind` saved as the Instagram profile link; `not a link at all !!` refused with the reason beside the field, the typed text kept | Pass |
| Business profile | Registration number | Hint linked | `2019 / 123456 / 07` saved as `2019/123456/07` | Pass |
| Business profile | VAT number | Hint linked | `4123456789` kept | Pass |
| Business profile | Country of registration, billing country | Country list | Saved as the country's name | Pass |
| Business profile | Locations | Postal code number pad, province list | `kzn` read as `KwaZulu-Natal`. A refused postal code showed only in the banner at the top: the field was not marked and had no message next to it, and a refused edit of an existing location lost what was typed. | **Fixed** (3.1) |
| Set up your company | Read my website | Had no web keyboard, and no hint or error linked to the field | | **Fixed** (3.2) |
| Set up your company | Website (details found) | Web keyboard, hint linked | | Pass |
| Business verification | Website, phone, registration number, country | Right keyboards, hints linked | | Pass |
| Booking a business | Phone | Phone keypad, read in the business's country | | Pass (markup and tests; booking is off on the test business) |
| Seminar form | Price | Decimal keypad, hint linked | | Pass |
| Seminar payouts | VAT number | Number pad, hint linked | | Pass (markup and tests) |
| Seminar page (host) | Refund amount | Decimal keypad. A refused amount was not kept, the field was not marked, and the reason showed only at the top of the page. | | **Fixed** (3.3) |

## 3. Fixes in this PR

1. **Locations.** Every location form on the profile shares the same field names, so each form now says which one it is (`location_form`). Only the form that was sent gets back:
   - what was typed;
   - the field marked invalid;
   - the reason under the field.

   A refused edit of an existing location opens again with the message in view. The other forms keep what is on record. Also replaced an em dash in the location summary line.
2. **Read my website** (onboarding):
   - web keyboard, no automatic capitals and no spell check;
   - the shared hint line under the field, which shows the reason when the address is refused;
   - the field marked invalid on a refusal.
3. **Refund amount** (seminar host). Same approach as the locations (`refund_form`), for both kinds of refusal: an amount that cannot be read, and an amount larger than what is left to refund.

Tests:
- `NumbersAndPlacesTest::test_a_refused_location_comes_back_as_typed_in_its_own_form_with_the_reason_beside_the_field`;
- `SeminarRefundsAndTaxTest::test_a_refused_refund_comes_back_as_typed_beside_that_attendee_only`.

## 4. Found, not fixed here

- **The trace after a refused save.** When a profile save is refused because of one field, the other fields come back already tidied (for example `https://northwind.co.za`). The second save then records nothing for them in `capture_records`, so the original typing is not traced. What is saved is still right. Keeping the original would mean carrying it across the refused save. That is a small change to the shared reader, best done with the Phase 7 standards.
- **A console error on every page change.** Chrome reports a cancelled page transition ("Transition was aborted because of invalid state"). It comes from the site-wide page transition, not from any form, and nothing visible breaks. It is outside this brief.

## 5. Not covered

- The booking page and seminar payouts were not opened as live pages, because neither feature is set up on the test business. Their markup and server checks are covered by the feature tests.
- Real phones were not used. The keyboards are inferred from `type` and `inputmode`, which phones follow.
