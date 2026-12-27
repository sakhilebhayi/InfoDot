# Data capture standard for every Dot platform

Brief `INFODOT_INTELLIGENT_DATA_CAPTURE.md`, Phase 7: "Document the reusable standards so that they can later be applied to Dot.Finance, Dot.HR, Dot.Files, Dot.Analytics and every other Dot platform. Do not start implementing improvements on the other platforms yet."

This is what InfoDot built and checked in Phases 1 to 6. Each later platform should follow it as written, and only change it here, so that a phone number, website or VAT number behaves the same on every platform. Nothing on another platform changes with this document.

## 1. The rules

1. **Read what people mean.** A field takes the forms people actually type (`@handle`, `site.co.za`, `082 555 0101`, `kzn`, `R 1 200,50`) and stores one standard form. The person is never asked to know a format.
2. **Never invent a value.** If the reader cannot tell what was meant, the value is refused with a message that says what to type. Nothing is guessed, filled in or "corrected" without the person seeing it.
3. **Keep what was typed.**
   - A refused value stays in the field exactly as typed.
   - A value that was tidied is shown in its tidied form before saving: the hint under the field says "We will save this as ...".
   - When the stored form differs from what was typed, the typed text is kept beside it in `capture_records`.
4. **The server decides.** The page previews, the server reads and validates. No page script ever saves anything the server did not read.
5. **A correct format is not verified.** Passing a format check is level 1 only (section 5). No form, badge or status calls a value "verified" because it has the right shape.
6. **Values on record are respected.** A value saved before the check can be kept unchanged on a later save, but a new value must pass. Existing records are changed only with the owner's approval (Phase 5).
7. **Plain language.** Hints and messages say what to type, with an example, in sentence case, without dashes. They never blame the person.

## 2. The kinds

| Kind | Accepts | Stores | Refuses with |
|---|---|---|---|
| `web` | `site.co.za`, `www.site.co.za`, a full link | `https://` and the host in lower case | "Type the address as you know it, for example yourbusiness.co.za." |
| `social:<platform>` (linkedin, facebook, instagram, x, youtube, tiktok, whatsapp) | A handle with or without `@`, a link with or without `https://`; WhatsApp a phone number | The platform's profile link | The right form for that platform. A link to another platform names the right box. |
| `phone[:CC]` | Local or international, any spacing | International form with spaces (`+27 82 555 0101`), read in the business's country when no `+` is typed | A message naming the country it was read in |
| `country` | A name or code, chosen from a list | The country's name (`South Africa`) | "Choose the country from the list." |
| `registration[:CC]` | With or without spaces and slashes | The canonical form (`2019/123456/07` in South Africa) | The shape for that country, from its registry |
| `vat[:CC]` | With or without spaces | Digits (`4123456789` in South Africa) | The shape for that country, from its tax authority |
| `money` | `1200`, `1 200,50`, `R1,200.50` | Two decimals with a point (`1200.50`) | "That does not look like an amount. Type it in rand, for example 1250 or 1250.50." |
| `province[:CC]` | A name or short form (`kzn`, `WC`) | The province's full name in South Africa; otherwise as typed | Not refused; offered as a list |
| `postcode[:CC]` | With or without spaces | Four digits in South Africa; otherwise as typed | "A South African postal code is four digits, for example 2196." |

Email keeps Laravel's own rule plus the reserved-domain check (`DeliverableEmailDomain`). Names and long text are trimmed, with the length enforced on both the page and the server.

Phone numbers and the country list come from `giggsey/libphonenumber-for-php` and `giggsey/locale`, approved by the owner on 2026-12-07. Each platform that adopts the `phone` or `country` kinds needs the same approval.

## 3. The pieces, and where they live in InfoDot

| Piece | InfoDot | What it does |
|---|---|---|
| Readers | `app/Support/Capture/` (`WebAddress`, `SocialProfile`, `Phone`, `Country`, `Identifier`, `Money`, `Place`) | Plain PHP. Each one takes what was typed and returns a `Captured`: the typed text, the standard value or a message, and how to show it. No database or framework state. |
| Entry point | `Capture::read($request, [field => kind])` | Replaces each readable field in the request with its standard form before validation, so the rules and the save see the standard form. |
| Rules | `Capture::rule($kind, $max, $onRecord)`, `Capture::phone()`, `Capture::country()` and `app/Rules/Readable`, `PhoneNumber`, `CountryName`, `SocialProfileLink`, `WebAddressLink` | Refuse what could not be read, with the reader's message. `$onRecord` lets a value saved before the check be kept. |
| Trace | `capture_records` table and `CaptureRecord::keep($form, $team, $user, $captured)` | Written on a successful save, only for fields whose stored form differs from what was typed. Append-only. |
| Preview | `POST /capture/preview` and `resources/js/capture.js` | Fields with `data-capture="<kind>"` show "We will save this as ..." while typing. Read-only, rate limited, and only calls the readers. |
| Hint line | `resources/views/partials/capture-hint.blade.php` | One line under the field, linked with `aria-describedby`: the hint, or after a refusal the reason in its place. |
| Stored values report | `php artisan capture:stored-report` (Phase 5) | Read-only counts of stored values that are standard, would be tidied, or need the person. Never prints a value. |

## 4. Field markup

Every captured field:

- uses the keyboard that fits: `type="tel"` for phones, `inputmode="url"` for web addresses and social links, `inputmode="numeric"` for postal codes and South African VAT numbers, `inputmode="decimal"` for money;
- turns off what gets in the way: `autocapitalize="none"` and `spellcheck="false"` for addresses and handles, `autocomplete="off"` for registration and tax numbers;
- sets the right `autocomplete` (`url`, `tel`, `country-name`, `postal-code`, `address-level1`);
- has a visible label, the hint line linked by `aria-describedby`, and `aria-invalid="true"` after a refusal, with the reason under the field and not only in a banner.

**When several forms on one page share field names** (one per location, one per attendee), each form carries a hidden marker (`location_form`, `refund_form`) with the row's id. Only the form that was sent gets back the typed values, the invalid marker and the reason. A refused edit inside a closed panel reopens it. This came out of the Phase 6 browser check.

**When a save is refused because of another field,** the tidied fields come back in their standard form. The reader notes in the session what was first typed for each tidied field, for that page. If the next save of that page sends back exactly the tidied form, the trace records the original typing. The note lasts one save, and a successful save clears it.

## 5. Verification levels

The brief's five levels stay separate, and capture only ever reaches level 1.

| Level | Meaning | Where it lives |
|---|---|---|
| 1 Input validation | The value has the right shape | This standard |
| 2 Data consistency | Values agree across the business's records | Not built |
| 3 Technical verification | The site, email, phone or profile answers | Email confirmation codes only; website reachability left out (owner, 2026-12-07) |
| 4 Authoritative verification | Confirmed by a registry or document | InfoDot's business verification review |
| 5 Ownership verification | The person is authorised to act for the business | InfoDot's business verification and identity protection |

A valid website does not prove the business owns it. A valid registration number does not prove the person owns the company. A social link does not prove the business controls the profile. No platform shows a "verified" status based on capture.

## 6. Rolling it out to another platform

Not started; the owner decides when, one platform at a time.

1. **Inventory first.** List every field of these kinds on the platform, the way `FIELD_INVENTORY.md` did for InfoDot. A first text search of the views found few such fields. For example, Dot.Finance has 3 money fields, Dot.Forms 4 web addresses, Dot.Assets 3 web addresses, Dot.Emall 2 money fields, and Dot.HR and Dot.Mines one phone each. Most platforms build fields through components or nested names that a text search misses, so each inventory must read the forms themselves.
2. **Decide how the code is shared.** Either:
   - copy `app/Support/Capture`, the rules, the partial and the script, and keep the copies in step by hand; or
   - move them into one shared Composer package that every platform installs.

   The package is cleaner, but it is a new dependency on every platform and a release step for every change. It is the owner's decision.
3. **Ask before adding the phone library** on that platform.
4. **Build per form,** with feature tests (what was typed, what was stored, what was refused, nothing invented), then a browser pass like Phase 6.
5. **Report existing values first.** Run a stored-values report like Phase 5 before any correction, and correct nothing without approval.

Platform-specific notes:
- **Dot.Finance:** money and VAT on invoices. Finance always deploys last.
- **Dot.HR:** phone numbers and ID numbers. ID numbers are personal information: format only, never printed in reports.
- **Dot.Forms:** forms that businesses build for their customers. It could offer these kinds as field types, but that is a product decision.

## 7. What changed with this document

- The reader now keeps what was first typed across a refused save (section 4). Test: `NumbersAndPlacesTest::test_what_was_first_typed_is_kept_when_a_save_is_refused_for_another_field`.
- Phases 1 to 7 of the brief are complete on InfoDot. Still open with the owner:
  - the stored-values report on live and any corrections (#516);
  - the identity country decision;
  - structured profile location;
  - when to start on the other platforms.
