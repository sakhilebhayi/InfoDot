# Data capture Phase 5: values already on record (report and proposal)

Brief `INFODOT_INTELLIGENT_DATA_CAPTURE.md`, Phase 5: "Identify existing records that may contain inconsistent information. Report the findings and propose safe corrections. Do not mass-modify existing production data without approval."

The brief's other phases so far:
- **Phase 1, the audit:** done (#438).
- **Phases 2 to 4** were delivered across four builds (#438, #440, #496, #497):
  - the standards;
  - the shared reader in `app/Support/Capture/`;
  - every InfoDot form.

  Since then, every new value is read into its standard form when it is typed. This phase is about values typed before that.

## 1. What this PR adds

`php artisan capture:stored-report`, a read-only command. It reads every stored value of the kinds the forms now standardise, using the same reader, and counts each one in one of four groups:

- **Standard:** already in the standard form.
- **Would tidy:** the reader turns it into the standard form without guessing. Examples:
  - `northwind.co.za` becomes `https://northwind.co.za`;
  - `@northwind` becomes the Instagram profile link;
  - `ZA` becomes `South Africa`;
  - `kzn` becomes `KwaZulu-Natal`;
  - `0825550101` becomes `+27 82 555 0101`.
- **Ask the person:** the reader cannot tell what was meant (`not a website`, an unknown country). Only the business can answer.
- **Empty.**

It writes nothing. It prints counts, and with `--ids` the ids of the records to tidy or ask about. It never prints a stored value, so its output can be shared. `--json` gives the same in machine-readable form. Tested in `tests/Feature/Capture/StoredValuesReportTest.php`, including that the database is unchanged afterwards and that no value appears in the output.

Fields covered:

| Table | Fields |
|---|---|
| `team_profiles` | website, contact phone (read in the business's country), registration country, billing country, registration number, VAT number, the 7 social links |
| `business_verifications` | website, registration country, phone (decrypted only in memory, never printed) |
| `business_locations` | country, province, postal code |
| `bookings` | customer phone |
| `seminar_seller_profiles` | VAT number |
| `verified_identities` | registration country, flagged as an identity match field |

## 2. Running it on live (the owner's step)

I do not read the live database. Run it on the host, then paste or send the table:

```bash
php artisan capture:stored-report
```

It is safe to run at any time. It reads in batches and holds no locks beyond ordinary reads.

## 3. Proposed corrections (not built; each needs the owner's yes)

| Group | Proposal | Why it is safe or not |
|---|---|---|
| Would tidy: business profiles and locations | A second command, `capture:stored-tidy --field=<name>`. It is a dry run by default and changes records only with `--apply`. It runs one field at a time, after a verified backup. For each record changed, it writes the old value to `capture_records` (the table the forms already use to keep what a person typed), so every change can be traced and undone. | Only exact readings are applied. A value the reader is unsure of is never "tidy". The business sees the tidied value on its profile, the same as if it had saved the form again. |
| Would tidy: verification applications | Leave them as submitted. | An application is a record of what was claimed at the time. The reviewer already sees the standard form when reading it. |
| Would tidy: bookings' customer phones | Leave them. | They belong to the customer, not the business, and bookings are pruned on their retention schedule anyway. |
| Would tidy: seminar seller VAT numbers | Apply with the profiles, if the count is small. | Used on commission invoices, so a standard form helps. |
| Ask the person | Nothing changes. On the business's next visit to its profile, the field shows "We could not read this. Please check it." The value stays saveable unchanged (the "as given before" rule from the second build). | Never invent a value. |
| Identity match: `verified_identities.registration_country` | A separate decision. Some identities hold `ZA` and newer ones `South Africa`, so two records of the same country do not match on country. Normalising them changes which businesses the duplicate and impersonation checks compare. | The impersonation check is a safety control: change it only knowingly, with a before and after comparison of matches. |

## 4. What needs the owner

1. Run the report on live and share the table.
2. Approve or refuse building `capture:stored-tidy` as described, and which fields it may touch.
3. Decide the identity country normalisation separately, after the report shows how many identities are affected.
4. Still open from the third build: structured location and service areas on the profile. It needs new columns, so it is the owner's decision.

Phase 6 (a browser pass over the improved forms) and Phase 7 (the standards written up for the other platforms) follow.
