# Guided process journey brief: check against what is live

Brief: `~/Dot/briefs/INFODOT_GUIDED_PROCESS_JOURNEY.md` (received 2026-12-09). Checked on 2026-12-11 against `main`. The brief asked for an audit before any build; most of what it describes was built in the business journey brief's Phase C (C1 to C5, live since 2026-12-10, desk switched on). This note checks each acceptance criterion (brief section 13) against the code and the tests, and lists what is not done.

## Acceptance criteria

| Criterion | Where it is | Evidence |
|---|---|---|
| Processes reached from the business workspace | Journey desk on `/home` (`JourneyDesk`, switch `journey_desk`, on) | `JourneyDeskTest::the_desk_shows_the_current_level_and_the_answers`, `home_shows_the_journey_and_one_next_step` |
| Progressive development levels | Six levels (Foundations, Setting up, Running, Team, Performance, Growth) in three stages; every one of the 112 library templates has one level | `JourneyLevelsTest::every_library_template_has_exactly_one_known_level…` |
| Each process has practical steps | 17-field processes with steps, completion criteria, tools and sources (journey brief, Phase B) | `ProcessShapeTest`, the batch tests |
| Mark steps complete and revisit them | Step actions on the desk and the run page | `JourneyDeskTest::an_owner_starts_a_process_from_the_desk_and_ticks_the_step_up_next`, `StepStatesTest::reopening_a_set_aside_step_brings_it_back` |
| Progress independent per registered business | Everything belongs to the company (`team_id`), not the person | `BusinessProcessTest::nobody_outside_the_business_sees_anything`; **new:** `JourneyDeskTest::a_person_with_two_businesses_has_two_separate_journeys` |
| Irrelevant steps do not block | "Not for us" on a whole process (with a reason), "set aside" on a step (with a reason), the staff level hidden for a business that employs nobody | `JourneySetupTest`, `StepStatesTest::a_manager_sets_a_step_aside…` |
| Platforms linked from the steps | Register of checked deep links (`PlatformActions`, `PLATFORM_ACTIONS.md`): Docs, Files, Forms, HR, Projects, Sheet, Tasks. A company without the platform is sent to its catalogue page | `PlatformActionsTest` |
| Return from a platform and carry on | The desk and the run page show where the person stopped; opening a link ticks nothing | `JourneyTest::opening_a_page_completes_nothing` |
| Automatic completion only on reliable evidence | Signed work updates from Tasks, Files, HR, Forms and Finance (`/api/connect/v1/work-updates`, `StepWork`); "done" (by a person) and "verified" (by a platform) are told apart; sign-off by the owner where a step needs it | `StepWorkTest`, `HrStepWorkTest`, `FinanceStepWorkTest`, `StepStatesTest::done_and_verified_are_told_apart…` |
| "I'm stuck" from the exact step | Button on each step opens the ask form filled from the process and step; public by default without the company's name (owner decision 2026-12-09) | `StuckQuestionsTest::the_ask_form_starts_from_the_step…` |
| Questions keep their context and lead back | `questions.process_run_step_id`; the question page links back to the step for the company's own people | `StuckQuestionsTest::the_question_remembers_the_step_and_links_back_for_the_company_only` |
| Completed processes become the business's procedures | The company's process is its own copy of the template, versioned; an approved version never changes; a template change never touches the copy | `BusinessProcessTest::an_approved_version_never_changes…`, `ProcessTemplateTest::using_a_template_makes_a_draft_the_business_owns…` |
| Existing functionality intact | Full suite on every build | CI |

## The brief's test scenarios (section 12, Phase 7)

| Scenario | Test |
|---|---|
| A person with only an idea | `JourneyPersonasTest::a_first_time_entrepreneur_gets_startup_guidance_not_operations` |
| A newly established business | `a_new_business_owner_is_told_to_make_the_page_ready` |
| A sole proprietor | `JourneySetupTest::employing_nobody_hides_the_staff_level…`, `JourneyTest::a_solo_owner_finishes_operations…` |
| A business with its first customers | `an_operating_business_skips_startup_planning_and_sees_its_enquiries` |
| A small business with employees | `JourneyDeskTest::a_manager_start_goes_to_the_owner_for_approval`, `StepStatesTest` sign-off |
| A growing business with departments | Not tested as a scenario of its own (see gaps) |
| An established business | `an_established_business_is_not_pointed_at_startup_lessons_first` |
| A business that has done many foundations | `JourneySetupTest::the_owner_answers_a_level_and_the_current_level_moves_on` ("in place" counts as done) |
| Several active platforms / none | `JourneyTest::tools_stage_follows_a_platform_actually_held`, `PlatformActionsTest` (catalogue link when not held) |
| Stuck, asks a question | `StuckQuestionsTest` |
| One person, several companies | **new:** `JourneyDeskTest::a_person_with_two_businesses_has_two_separate_journeys` |

## Not done

1. **Dot.Finance links from a step.** Finance's pages exist (new invoice, quote, bill, contact), but a sign-in from InfoDot opens the person's personal ledger, not the company's: Finance's `EcosystemAuthController` never sets the ledger context. Still true on Finance `main` today. A step such as "create your first invoice" therefore cannot link into Finance for the company yet. Finance's work updates (verification) do work. Fixing it is a Finance change (choose the company's ledger from the company named in the launch), then one register entry in InfoDot.
2. **Departments.** There is no department structure in InfoDot, so "a business with several departments" has no separate behaviour to test; the Team level covers roles, delegation and approvals.
3. **Communication platform link.** The brief's table names "a live communication platform". None is in the action register; Dot.Engage was not checked for a GET page to deep-link.

## Conclusion

The brief is delivered apart from the Finance links. Recommendation: mark the brief done, with the Finance link carried as its own small piece of work (a Dot.Finance change first, Finance deploys last).
