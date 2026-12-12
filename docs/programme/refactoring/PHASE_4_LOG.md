# InfoDot refactoring, Phase 4 log

Phase 4 follows the plan in `PHASE_3_CLOSE_OUT.md`, section F, approved by the owner on 2026-12-12. The rules are the same as in Phases 2 and 3: tests first, behaviour unchanged, one PR per step.

## 4a: the four feature switches onto InfoDotFeature

`InfoDotFeature` (2a) reads one of InfoDot's own feature switches once per request. A missing row counts as closed. Four switches written alongside 2a still carried their own copy of that reader. They now extend it and keep only what is their own.

| File | Lines | Now |
|---|---|---|
| `Journey/GoalsFeature` | 36 → 20 | `KEY = 'journey_goals'`; `available()` also needs the journey desk open |
| `Journey/InsightsFeature` | 36 → 20 | `KEY = 'journey_insights'`; the same desk condition |
| `Journey/RecommendationsFeature` | 36 → 20 | `KEY = 'journey_recommendations'`; the same desk condition |
| `Commercial/BillingPageFeature` | 36 → 15 | `KEY = 'billing_page'` |

The constants stay public and keep their values. `PLATFORM` is now inherited as `infodot`, and every caller reads the same names.

**Tests first.** `Refactoring/Phase4aFeatureSwitchesTest` (8 tests) was committed on its own (`83064063`) and passed on the unchanged code. For each switch it checks:
- the platform and key;
- a missing row is closed;
- each of the four states, of which only `available` opens;
- for the three journey switches, closed while the journey desk is in development or missing;
- the row is read once per instance, a missing row included.

**Checks:**
- full suite: 4,492 passed;
- PHPStan: clean;
- Pint: clean;
- repeated 8-line blocks: 33 → 31.
