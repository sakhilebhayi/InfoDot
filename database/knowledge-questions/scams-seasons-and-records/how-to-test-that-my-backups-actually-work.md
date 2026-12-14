---
key: how-to-test-that-my-backups-actually-work
question: How do I test that my business backups actually work?
topics: Technology and tools | Running the business
audience: running
level: beginner
jurisdiction: General
specialist_review: no
processes: backing-up-business-data | keeping-the-business-running-through-a-power-cut-or-outage
platforms: Dot.Sheet | Dot.Tasks
solutions: business-continuity-basics | small-business-cybersecurity-baseline
related: how-to-protect-my-business-from-ransomware | should-i-move-my-business-files-to-the-cloud | how-to-back-up-my-business-information | how-to-get-help-with-computers-and-it-without-an-it-person
---
You already back up your business files, or someone does it for you, but you have never tried to get anything back from the backup and you are not sure it would work on the day you need it.

## Answer
In short
Test a backup by restoring from it: get a single file back regularly, and now and then restore a whole folder or device onto another machine. Check that what comes back is complete, opens properly and is recent enough, and time how long it takes. Write down each test and its result, so you can see that the backups are working and who is checking them.

A backup can fail without anyone noticing. It may have stopped running months ago, skipped a folder, saved files that will not open, or need a password nobody remembers. The UK National Cyber Security Centre says you need to know how to restore a backup and to check that it contains all your important data. The United States cybersecurity agency CISA recommends scheduled recovery tests that show you can restore data both in full and in part.

Two plain checks help you judge a test. First, decide how much recent work you could afford to lose. If the newest file in the backup is two weeks old, you would redo two weeks of invoices and orders. CISA also suggests being able to go back to your data as it was at least seven days earlier, in case a problem is noticed late. Second, decide how long you could manage without your systems. If restoring takes a full day, you need to know that before an emergency, not during one.

New Zealand's Ministry of Education, in its backup guidance for schools, gives a practical pattern for drives and similar offline backups: restore a single file weekly and the full drive every two months. For online storage, it suggests asking the people who use the files to check regularly that they can open earlier versions. It also recommends a simple testing plan, which can be a spreadsheet, showing what is backed up, where, who is responsible, how often it is tested, the date of the last test, the type of test and the result.

What to do
1. List each backup you have: what it covers, where it is kept and who is responsible for it.
2. Agree how often each is tested, for example a single file every week or month and a full restore every few months, and set reminders, for example in Dot.Tasks.
3. For a single-file test, pick a file you changed recently, restore it to a different folder, open it and check the date and contents.
4. For a full test, restore a whole folder or device onto another computer or a spare drive, never over the working copy, and time how long it takes.
5. Check online services too: make sure you can open an earlier version of a document and export your data from your accounting or sales system.
6. Record each test in a log, for example in Dot.Sheet: date, backup tested, what was restored, how long it took, the result, and who did it.
7. When a test fails, fix the cause straight away and test again, and note the fix in the log.

For a business that is already established
If an IT provider manages your backups, put the testing schedule in your agreement and ask them to show you a successful restore at each test, not only a report that the backup ran.

Mistakes to avoid
- Treating a "backup completed" message as proof the backup can be restored.
- Restoring a test over the working copy and overwriting current files.
- Only ever testing one small file and never a full restore.
- Keeping the restore steps and passwords only in one person's head.

Next step
Today, restore one invoice or document you changed this week from your backup into a new folder, open it, and write down the date and result as the first line of your backup test log.

## Sources
UK National Cyber Security Centre, Small organisations guide: backing up your data: https://www.ncsc.gov.uk/collection/small-organisations-guide-to-cyber-security/backing-up-your-data
CISA, Back up business data: https://www.cisa.gov/back-business-data
New Zealand Ministry of Education, Testing and recovering your backups: https://www.education.govt.nz/suppliers-and-providers/administration/digital-technology/testing-and-recovering-your-backups
Last reviewed: 2026-12-13
