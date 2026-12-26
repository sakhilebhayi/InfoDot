# R9: the whole-business test

26 December 2026. One business at each of the five sizes, used by the people in it. The checks are automatic and stay in the test suite:
`tests/Feature/Departments/WholeBusinessTest.php`. They ran on test data with every InfoDot switch on. Nothing live was touched.

## What was walked through

| Person | One person | 1 to 10 | 11 to 50 | 51 to 250 | Over 250 |
|---|---|---|---|---|---|
| Owner | Yes | Yes | Yes | Yes | Yes |
| Administrator (opening departments only) | Yes | Yes | Yes | Yes | Yes |
| Manager | Yes | Yes | Yes | Yes | Yes |
| Member | Yes | Yes | Yes | Yes | Yes |
| Bookkeeper from outside, in two businesses | Yes | Yes | Yes | Yes | Yes |
| Owner of another business | Yes | Yes | Yes | Yes | Yes |

A business of one person who invites a bookkeeper is tested as such: "one person" counts employees, not people with access.

## What works

1. The number of departments fits the size: 5, 6, 7, 11 and 13 that stand on their own. Every one opens, and one that is off does not.
2. Work goes from start to end: a manager writes a process, the owner finds it under Decisions and approves it, the manager starts it, a member does a
   step but cannot do the approval step, and the owner signs off.
3. A private Finance department is closed to a manager and a member who are not in it, on the page, in lists and by address.
4. The bookkeeper sees the books of each business and not the private plans of either, and nothing crosses from one business to the other. When they are
   removed from one, they lose it at once and keep the other.
5. The homepage, the list of departments and Decisions need at most two more database queries at 400 employees than for one person.

## What was found

**InfoDot has no role for a bookkeeper from outside.** The safe way inside InfoDot is to make them a member and put them in the Finance department.
On Dot.Finance's main branch today that gives them reading only, and the owner cannot raise it there. The other way, making them a manager in InfoDot,
lets them keep the books but also lets them write and start the business's processes everywhere.

Dot.Finance pull request 120 (open) solves it: an owner may then make an ordinary member a bookkeeper or accountant in Dot.Finance alone. No new InfoDot role
is needed. Until it is live, do not advise businesses to add an outside bookkeeper as a manager.

## What this does not cover

- **Other platforms.** The same people were not walked through Dot.Finance, Dot.HR or the rest. That needs pull requests Dot.Finance 120 and Dot.HR 111 first,
  and a test business on the live platforms.
- **Joined departments (R6) and industry packs (R8).** They are in their own pull requests with their own tests. Add them here once merged.
- **A real person at a screen or with a screen reader.** These checks use the pages' addresses and answers, not the browser.
- **Amount of data.** 400 employees sets the number of departments. It does not fill the business with 400 accounts and years of work.
