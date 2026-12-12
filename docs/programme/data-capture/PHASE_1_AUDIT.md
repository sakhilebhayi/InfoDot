# Intelligent data capture: Phase 1 audit

Owner brief: `~/Dot/briefs/INFODOT_INTELLIGENT_DATA_CAPTURE.md` (received 2026-12-07). This is Phase 1, discover and audit. Nothing in the application was changed. The field-by-field table is in `FIELD_INVENTORY.md`.

Audited on 2026-12-07 against `main` at `fdb5de3e`.

## 1. What was looked at

| Measure | Count |
|---|---|
| Blade views in the application | 376 |
| Views that hold at least one form control | 146 |
| Form controls (hidden inputs, buttons and the CSRF token left out) | 542 |
| Validation rule lines found in `app/` | 590, in 131 files |

How each control was tied to its server rule:

- A script read every control out of `resources/views`, found the form it sits in, resolved the form's route to its controller and looked for a rule with the same field name. That matched 308 controls.
- The other 234 were traced by reading the code: form requests, services, Livewire components, Fortify and Jetstream actions, and partials whose form tag is in another view.
- One row (the three branding images) was corrected by hand.

## 2. Limits of this audit

These are stated so the table is not read as more than it is.

- It reads the code. No form was filled in by a person or a browser, so behaviour that only shows at run time is not covered.
- The production database was not read. What is already stored (how many phone numbers, countries or links are in an inconsistent form) is Phase 5 and needs the owner's approval before any query against production.
- About 60 of the 308 script matches were made by field name alone, where exactly one file in the application has a rule for that name. A wrong pairing is possible there. Every row in the structured kinds (links, web addresses, phones, countries, identifiers, money, email) was read by eye.
- "No label tied to the field was found" (78 rows) means the script found no `<label for>` or `aria-label`. Some of those controls are labelled by a wrapping label or a Jetstream label component the script does not follow. They need a look in the browser in Phase 4, and are not counted as defects here.
- "Required on the server, not marked in the page" (42 rows) is a mechanical comparison and includes controls where the browser cannot send an empty value. It is a list to check, not a list of faults.
- API endpoints that take input without a Blade form are outside this table. They are listed in section 6 as work still to do in this phase.

## 3. What the 542 controls are

| Kind of information | Controls |
|---|---|
| Long text | 93 |
| Choice from a list | 85 |
| Short text | 70 |
| Tick box or switch | 64 |
| Name or title | 43 |
| Number | 33 |
| One of a few (radio) | 27 |
| File | 23 |
| Search | 16 |
| Date | 15 |
| Email | 12 |
| Place or address | 11 |
| Password | 10 |
| Time | 9 |
| Money | 7 |
| Official identifier (registration, VAT) | 5 |
| Web address | 5 |
| Country | 4 |
| Phone | 3 |
| Social profile | 2 (five link slots each) |
| Other (read-only displays, a one-time code, a trap for scripts, one loop that draws website, email and phone) | 5 |

The structured kinds, where a person can enter the right thing in the wrong shape, are a small part of the whole: about 55 controls. That is where the brief's examples sit and where the data feeds verification.

## 4. Server-side state

| State | Controls | Meaning |
|---|---|---|
| Rule found | 487 | A validation rule, or a hand-written check, applies |
| Not sent | 16 | The control never reaches the server (a copy box, a client-side filter, the seminar room chat) |
| Read from the address bar | 14 | A filter or search read from the query string without a rule |
| Depends | 14 | A shared component; the rule belongs to whichever form uses it |
| No rule | 11 | Sent and used with no rule |

The 11 with no rule are low risk on what was read: eight are yes/no flags read with `$request->boolean()`, two are invite-link numbers clamped in the model (`TeamInviteLink.php:49-51`), and one is the author's note on a proposed improvement, stored after a trim and a cut to 2000 characters (`ImprovementService.php:210`). They still belong under one rule set.

22 of the 487 are checked by hand-written code (`mb_strlen`, `in_array`) in a service or component, not by a validation rule. They work, and they are the reason the same kind of field behaves differently from page to page.

## 5. Findings, most important first

### F1. Social links refuse what people type (the brief's own example)

`BusinessProfileController.php:205` and `Onboarding/BusinessController.php:206` both use `links.* => ['nullable', 'url:http,https', 'max:255']`. The inputs are `type="url"`. So `@mybusiness`, `mybusiness` and `instagram.com/mybusiness` are all refused, in the browser first and then on the server.

- The slots are LinkedIn, Facebook, Instagram, X and YouTube (`TeamProfile::LINK_KEYS`). There is no TikTok or WhatsApp slot.
- Nothing checks that the Instagram slot holds an Instagram address. A Facebook link saved under Instagram passes.
- Tracking parameters are stored as typed.

### F2. Phone numbers are free text

Three fields: business phone on the profile and onboarding (`contact_phone`), the verification form (`phone`) and the public booking form (`phone`). All three are `['nullable', 'string', 'max:40']`. There is no country, no format and no check that the text is a number. "call me" would be saved. The profile field is even drawn as `type="text"`, so a phone keypad does not open on a phone.

### F3. Countries are typed by hand

Four fields (`country`, `billing_country`, and `registration_country` twice) are text boxes with `max:60`. The verification form pre-fills the words "South Africa". "SA", "South Africa" and "RSA" would be stored as three different countries. Registration and VAT rules cannot follow the country until the country is a known value.

### F4. Web addresses: two forms, two behaviours

- The profile form's website box is `type="url"` with the placeholder `https://`, and the rule is `url:http,https`. `mybusiness.co.za` is refused.
- Onboarding has two website boxes. The first ("read my website", `onboarding/business.blade.php:40`) takes a bare domain such as `yourcompany.co.za` and passes it to the website reader with the rule `required|string|max:255`. The second, on the create form (line 95), is `type="text"` and is validated with `url:http,https`, so the same bare domain the first box accepted is refused there unless the reader filled it in with the scheme.
- The gig hand-in link and the seminar meeting link require `https` only. That is a deliberate safety rule and should stay.

### F5. Registration and VAT numbers: one kind of data, three rules

- Profile: `registration_number` is any text up to 60; `vat_number` is letters, digits, spaces, dots and hyphens up to 30.
- Verification: `registration_number` is any text up to 60, required for a registered company.
- Seminar payouts: `vat_number` must match the South African pattern `^4\d{9}$`.

A South African company registration number has a known shape (`YYYY/NNNNNN/NN`). Nothing checks it, and this is the field verification reads.

### F6. Email: the delivery check is applied in some places only

`DeliverableEmailDomain` (it refuses reserved domains such as example, test, invalid and localhost; it does not check that a domain can receive mail) runs on registration, profile email change, team invitations, the contact form and the business contact email on the profile. It does not run on the public booking form (`BookingPublicController.php:153`), on onboarding's `contact_email`, or on adding a team member directly. The public booking form is where a mistyped address costs the business a customer.

Sign-in validates the email as `required|string` only (Fortify's own request). That is normal for a login box and not a defect.

### F7. Industry is a list in one place and free text in another

Onboarding offers `industry` as a list from `config('industries')`. The profile edit form offers `industry` and `category` as free-text boxes (`business/edit.blade.php:135-136`), with rule `string|max:80`. A business can pick "Retail" at set-up and later type anything. The directory has its own categories table (`business_categories`) chosen with tick boxes. That makes three ways of saying what a business does.

### F8. Places are free text

`location` ("Town or city, province"), `regions` (service areas) and `province` are text boxes. The directory filters on `location` and `region` as text. A business that types "Jozi" is not found under "Johannesburg". The location partial (`_location-fields.blade.php`) already has separate street, town, province, postal code and country boxes with the right autofill hints, which is a good base.

### F9. Amounts typed as free text

Seminar ticket price and refund amount are `type="text"` and checked with a pattern on the server. The booking fee and the service price note are free text on purpose ("shows exactly as written") and should stay that way. The gig price is a proper number field with limits.

### F10. Page and server disagree on what is required

15 controls are marked required in the page while the server treats them as optional (for example the reported person's name on the report form). 42 are required on the server with no mark in the page. Either way the person learns the rule only after sending the form.

### F11. Weaker rules than the page suggests

- Comment body: `required|max:5000` with no `string` rule (`Livewire/Comments.php:34`).
- Onboarding document upload has no file-type rule (`Onboarding/BusinessController.php:120`); type handling is inside the extractor and was not traced.
- Attachment captions on live components are cut to 497 characters without a rule, while plain forms use `max:500`.
- Gig dispute share: the rule is `numeric|min:0`; the upper limit is enforced later in `GigBoard::decideDispute`.
- Searches on the homepage, the packs page, solutions and help have no length limit on the server. The queries are bound, so this is a tidiness and load matter, not an injection risk.
- Bundle price allows `min:1` and plan price `min:0` for the same kind of amount. This may be intended (a free plan).

### F12. No shared home for any of this

There is one custom rule class (`app/Rules/DeliverableEmailDomain.php`) and one input helper (`app/Support/Input.php`). Each controller writes its own rule for a phone, a country or a link. There is a set of form components (`resources/views/components/form/`), built in the R-64 programme, but only eight views use them; five of the twelve components are used by no view at all. Most forms are hand-written `<input class="ix-input">` rows.

### What is already right

- Registration and email change already verify the address by a sent link, so ownership of an account email is proven, not assumed.
- Business verification already separates "claimed" from "verified" and proves an official email by a code.
- Dates use `type="date"`, times use `type="time"`, and time zones are validated against the real list.
- The location partial uses the correct browser autofill hints.
- Validation errors return with the person's input kept (`old()` is used throughout the forms read).

## 6. Still to do in Phase 1

- API endpoints that take input without a Blade form (`routes/api.php`): list them and their rules.
- A browser pass over the 78 "no label found" rows, to separate real gaps from script blind spots.
- Livewire components with public properties that no visible control binds to.

## 7. Proposed standard (Phase 2), for the owner's approval

Nothing below is built. Each kind of information gets one definition used everywhere it appears: one normaliser, one rule, one field component, one error message.

| Kind | Accepts | Stores | Shows | Rule |
|---|---|---|---|---|
| Social profile | A handle, with or without `@`; a link with or without `https://` | The canonical profile link, plus what was typed | The handle, linked | Handle pattern and host for that platform. A link for another platform is refused with a message naming the right box. |
| Web address | `site.co.za`, `www.site.co.za`, a full link | `https://` form, host in lower case | Host without the scheme | Structure. Reachability is a separate, optional note and never a verification status. |
| Email | An address; surrounding spaces removed | As typed, domain in lower case | As stored | Format and a domain that takes mail, on every form. A likely typo (`gmial.com`) is offered as a suggestion, never applied. |
| Phone | Local or international, any spacing | International form (`+27821234567`) and the country | National form for the country | A valid number for the chosen country. |
| Country | Chosen from a searchable list | Two-letter code | Country name | In the list. |
| Place | Town, province, postal code as separate boxes; free typing always allowed | As typed, trimmed; province from a list for South Africa | As stored | Lengths. |
| Registration and tax numbers | With or without spaces and slashes | Canonical form, plus what was typed | Canonical form | Pattern for the chosen country where one is known; otherwise length only. Passing the pattern is level 1 only. |
| Money | Digits with a comma or point | Minor units and the currency | Formatted for the currency | Range, two decimals. |
| Text, names, long text | Any | Trimmed, spaces collapsed, capitals untouched | As stored | Length, shown in the page as well as enforced on the server. |

Where it would live, following what the project already has:

- `app/Support/Capture/` for the normalisers (plain PHP, no framework state), one class per kind.
- `app/Rules/` for the matching validation rules, next to `DeliverableEmailDomain`.
- `resources/views/components/form/` for the field components, extending the R-64 set instead of adding a second set.
- One small script for the in-page hint ("We will save this as instagram.com/mybusiness"), with the server as the authority. The page never decides alone.

Verification levels (brief section 7) stay separate from all of this. A normalised and valid value is level 1. The existing verification workflow keeps the higher levels, and no new "verified" label is added by this work.

## 8. Decisions needed from the owner before Phase 3

1. **Phone numbers.** A correct check for every country needs Google's phone number library in its PHP form (`giggsey/libphonenumber-for-php`). It is a new dependency, which the project rules reserve for the owner. Without it, only South African numbers can be checked properly and other countries get a length check.
2. **Countries.** PHP's own `intl` data can supply the country list with no new package. CI and the host must have the `intl` extension; the local machine does. The alternative is a fixed list kept in `config/`.
3. **Social platforms.** Keep the five slots, or add TikTok and WhatsApp. Adding slots changes the public business page.
4. **Address autocomplete.** The brief allows it where a reliable provider exists. Every provider is a paid outside service that receives what the person types. The proposal is to build structured manual entry now and leave autocomplete out until a provider is chosen.
5. **What was typed.** The brief asks that the original entry be kept beside the normalised one. That needs somewhere to store it. The proposal is one new table of capture records (field, typed value, stored value, who, when), written only when the two differ, so no existing column changes.
6. **Website reachability.** Checking that a site answers means the server calls an address a user supplied. That needs guarding against internal addresses and a time limit. The onboarding website reader already fetches addresses people supply; its guards were not read in this audit. The proposal is to leave reachability out of the first build.
7. **Industry.** Whether the profile's free-text `industry` and `category` boxes become the same list onboarding uses. Existing free-text values would need mapping, which is Phase 5 and needs approval.

## 9. Decisions taken

Owner, 2026-12-07 ("Yes, go with those"):

- **4. Address autocomplete:** structured manual entry now; no outside provider until one is chosen.
- **5. What was typed:** one new table of capture records, written only when the typed and stored values differ. No existing column changes.
- **6. Website reachability:** left out of the first build.

Owner, 2026-12-07 (second round):

- **1. Phone numbers:** add `giggsey/libphonenumber-for-php`.
- **2. Countries:** PHP's built-in list. In the build the list comes from `giggsey/locale`, which the phone library brings with it, because it is the same published country data and does not depend on the host having the `intl` extension, which could not be confirmed without touching the host.
- **3. Social platforms:** add TikTok and WhatsApp.
- **7. Industry:** the profile uses the list; values on record are kept until the person changes them.

First build, which needs none of the open decisions: social profile links in the five existing slots, web addresses, the reserved-domain email check on the forms that lack it, and the capture records.

## 10. First build (2026-12-07)

Built on the branch `data-capture/phase-1-inventory`, not merged or deployed:

- `app/Support/Capture/`: `SocialProfile` and `WebAddress` read what was typed into one standard form or return a message; `Capture` applies them to a request before validation. The rules `SocialProfileLink` and `WebAddressLink` refuse a value that could not be read, with that message.
- Used by the business profile, company set-up and verification forms. The website reader in company set-up now uses the same reader, so a link found on a site and one a person types end in one form.
- `capture_records` keeps what was typed beside what was stored, only when they differ.
- `POST /capture/preview` (signed in, rate limited) tells the page what a field will be saved as when the person leaves it. The page holds no rules of its own.
- The reserved-domain email check now runs on company set-up's business email and on an address typed into the public booking form (the person's own account address is not judged).

Limits: a link is read, never opened, so nothing here says a profile exists or who controls it. Existing stored links are untouched; a link is put in standard form the next time its profile is saved.

## 11. Second build (2026-12-07)

Built on the branch `data-capture/phones-countries-slots`:

- **Countries** (`Country`): one list, picked from a `select` on the business profile (billing and registration country), each location, and the verification application. The stored form stays the English name (`South Africa`), not a two-letter code as section 7 proposed. Reason: these columns already hold names, identity matching hashes the registration number with the country name (`IdentityNormalizer::registrationHash`), and Connect sends the name to other platforms. A code or a common short form (`ZA`, `RSA`, `UK`) is read into the name. `SA` is read as Saudi Arabia, which is its code.
- **Phones** (`Phone`): stored in international form (`+27 82 000 0000`) on the business profile, company set-up, the verification application and the public booking form. A number without a country code is read in the country the business is registered or billed in, else South Africa, and the field says so.
- **TikTok and WhatsApp** join the five link slots. WhatsApp takes a number or a wa.me link and is stored as `https://wa.me/<number>`. A group invite link is refused.
- **Industry and category** on the profile are lists. Industry uses the labels of the company set-up list (`config/industries.php`). Category uses the active directory categories, because the set-up list has no categories and the directory already has a category list.
- **Values on record** that a list or check does not know (a typed country, a phone such as "ask for Thabo", a free-text industry) stay selectable and can be saved unchanged, so no profile is blocked and no stored value is changed. They cannot be newly entered. A verification application is a new record and gets no such exemption.

Found and left alone: identity matching compares the country as text, so a verification stored as `ZA` before this build and one stored as `South Africa` after it do not match on country. Normalising the stored identities is a production data change and needs approval (Phase 5).

Limits: a valid phone number fits its country's numbering; nothing here says the number is in service or who answers it.

## 12. Third build (2026-12-11)

Built on the branch `data-capture/identifiers-money-places`. Every new kind goes through `Capture::resolve`, so the save, the rule (`Readable`) and the page's preview say the same thing.

- **Registration numbers** (`Identifier::registration`): a South African company number is written `2019/123456/07` (a close corporation's keeps `CK` in front) however it was typed: spaces, hyphens or no separators. It is **required** to have that shape only on a verification application in the "Registered company" category with South Africa as the country. On the business profile and in company set-up it is only tidied, because those forms do not say whether the business is a company, a trust, a partnership or an NPO, and those have other kinds of number. Another country's number keeps its own form; only the spacing changes.
- **VAT numbers** (`Identifier::vat`): ten digits starting with 4 in South Africa, wherever the registration country is South Africa (the shape is the same for every kind of entity), and on seminar seller details. Elsewhere, only the spacing changes.
- **Amounts** (`Money`): seminar ticket price and refund amount accept `R1 250`, `1250,50`, `1,250.50` and the like, and are stored as `1250.50`. An amount whose separator could mean thousands or cents (`1,250` or `1.250` on its own) is **asked about**, never guessed. The booking fee and the service price note stay free text, as before. The gig dispute share is now limited to the gig price on the form.
- **Places** (`Place`): on a business location in South Africa, a province's short form (`kzn`, `WC`, `north-west`) is saved as its full name, and the field suggests the nine provinces while still taking any text; a name the list does not know is kept as typed. A South African postal code must be four digits. Other countries' provinces and codes are kept as typed.
- **Dates:** the admin growth target date must be a calendar date within ten years. The appointment day read from the address bar was already safe: `LocalDate::parse` drops anything that is not a date.
- **Found while doing this:** a refund amount the server refused was never shown on the seminar page. It now shows at the top of the page.
- Matching is unaffected: every comparison of registration numbers (identity protection, duplicate companies, the verification snapshot) strips everything but letters and digits first.

Values on record keep the rule of the earlier builds: one that the new checks do not accept can be saved unchanged, but not newly entered. Nothing stored is rewritten until its form is saved again; normalising stored values is a production data change and needs approval (Phase 5).

Limits: a well-formed registration or VAT number says nothing about whether it is registered or belongs to the business that typed it. That stays the verification workflow's job.

Still to do in the brief: the profile's single "Location" and "Service areas" boxes (structured places would need new columns: a decision for the owner), files, the remaining forms, the API endpoint list, and the browser pass on the 78 "no label found" rows.

## 13. The rest of Phase 1, and the remaining forms (2026-12-11)

**API endpoints that take input** (`routes/api.php`, 12 that accept a body). Every one proves the caller before reading anything: the platform's shared secret (`PlatformSecret::proves`) for the Connect API, ecosystem redeem and the resource registry; a signed, timestamped body for the Finance callbacks (ticket, gig escrow and platform subscription events); LiveKit's signed token carrying the body's hash for the seminar room webhook. Each then checks the shape of what it was sent by hand (types, uuids, list lengths, allowed values) and answers 422 or 400 on anything else; ecosystem redeem and the resource registry use Laravel rules. One gap was found and closed: the room webhook turned the room name and the person's identity into text without checking they were text, so a signed body of the wrong shape caused an error instead of being ignored.

**File uploads.** Every upload's type is decided by reading the file's content, never its name: `AttachmentService` (questions, answers, enquiries, reports, appeals, verification evidence), `TeamMediaService` (business pictures and brochures), `SupportAttachments` (contact and support desk) and the company set-up document reader (PDF or plain text only). Every form that takes several files limits how many. Nothing needed changing; the onboarding finding in F11 is closed, the type check is in the reader.

**The 78 "no label found" rows.** A script mistake: it read `<x-jet-input-error for=…>` as a field, and it did not follow `<x-jet-label for=…>`. Rechecked with that fixed, no field in a page lacks a label. The four form components that take their label where they are used, and the country list partial, are labelled by the page that includes them.

**Required on one side only (F10).** Of the 15 fields marked required in the page and optional on the server, every one is either conditional on the server on purpose (a confirmation needed only for one action, the report form that is also used for the whole seminar) or was matched to the wrong rule by the script (the provider name, the restore reason). Of the 42 required on the server and not marked in the page, the lists always send a value, so only the boxes matter. Now marked required: the company set-up document, the three booking settings numbers, the ask box, the answer, a revised improvement's text and reason, and the bulk invitation list. The working hours rows stay optional; an empty row is skipped.

**F11.** The comment rule now says the body is text. Searches on help, the packs page, solutions and the search box in the top bar are cut to 200 characters before they are searched or sent to another platform (the public homepage's search box posts to solutions). The gig dispute share is capped on the form (third build). The caption cut at 497 characters is deliberate: it leaves room for the ellipsis inside the 500 that forms allow.

**Livewire values a browser could change.** A browser can set any public property of a Livewire component. Models are protected by Livewire itself. Three plain values that point at something were not: the solution on the confirmations and improvements panels, and the platform on a platform link. Changing them only reached what the person could open from another page, but they are now locked. The rest are a component's own working state (a search box, a panel being open, the bulk invitation form).

Phase 1 is complete with this section. What is left in the brief is the owner's decision on structured places in the profile (Location and Service areas), and Phase 5, normalising stored values, which changes production data and needs approval.
