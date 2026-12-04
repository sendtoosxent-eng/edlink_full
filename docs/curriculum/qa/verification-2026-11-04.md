# Curriculum verification report — 4 November 2026

Release decision: **HOLD — verification and subject-content completion are not complete.**

No commit, deployment, production migration, production seeding or national-system submission was performed. Work used the local repository, in-memory test databases and `/tmp/edlink-curriculum-browser.sqlite`. This report distinguishes automated application checks, source review, service simulation and actual browser acceptance.

## Delivered in this verification pass

- Reviewed all 16 pages of the four remaining Mathematics observation PDFs in the archived official UNEB sciences pack: S3 Terms 2 and 3, S4 Terms 1 and 2. Retained extracted PDFs, archive member names, SHA-256 hashes, document versions, review dates and the applicability circular reference. Unknown publication/effective dates remain null.
- Added four operational checklist templates: matrices (55 indicators), quadratic equations (45), linear programming (60), and lines/planes in three dimensions (55). SC and GS counts stay separate at each of five performance levels. No conversion from indicator counts to percentages is supplied.
- Expanded reviewed learning-outcome imports to all five Mathematics term packs: 13 outcomes total, including nine new outcomes. Imports retain the matching senior/term/topic, competency, generic skill and source URL, and are repeatable without duplicate rows. EDL codes are internal identifiers, not official syllabus codes.
- Added an official NCDC resource discovery index with 39 distinct PDF URLs from the assessment and lower-secondary catalogue pages inspected. These are explicitly **discovered, not semantically reviewed or loaded**. This is not a comprehensive S1–S6 content catalogue.
- Replaced manual project learner-ID input with named learner checkboxes. Hid generated rubric keys from teacher entry and displayed question outcomes/criteria using readable descriptions rather than internal IDs. Added guidance appropriate to teachers rather than asking them to configure curriculum versions. Added a reviewed-pack selector and explicit warning that checklist outcomes do not constitute the full syllabus.
- Rejected NaN/infinite outcome scores at the marking boundary.
- Protected published score models against subsequent updates and deletion. Corrections require a new assessment version. Raw database writes can bypass model guards; database access and operational backup controls remain necessary.
- Removed per-learner SQL lookups from assessment CSV export; restricted exported scores to the frozen roster. Added regression coverage for formula escaping and one learner lookup query.
- Added a guarded fictional school simulation with 240 learners (40 per senior level), seven school-role account types and six service-published assessments. Synthetic tasks and construct bands are explicitly identified as test content.

## Official sources and findings

Authoritative source discovery:

- [NCDC July 2026 assessment-guidelines release](https://ncdc.go.ug/2026/07/27/ncdc-releases-assessment-guidelines-to-support-effective-implementation-of-the-advanced-secondary-curriculum/).
- [NCDC advanced assessment resource category](https://ncdc.go.ug/book-category/assessment/).
- [NCDC lower-secondary syllabus category](https://ncdc.go.ug/book-category/o-level-curriculum-revised-competency-based/).
- [UNEB public resources](https://ereg.uneb.ac.ug/index.php).
- [UNEB 24 February 2026 CA circular](https://ereg.uneb.ac.ug/files/CASubmissionCircular.pdf).
- [NCDC sample report](https://www.ncdc.go.ug/wp-content/uploads/2024/02/NCDC-Sample_Term_Three_Report_Card-2022.pdf), PDF pages 5–7.

The NCDC sample specifies outcome-score means for competency reporting, separate /20 formative and /80 examination contributions, A*–G annual school grades and no learner ranking. These school reporting policies remain separate from issued UNEB results. The UNEB checklist instructions require observed-indicator counts for SC and GS, with N/A for unassessed levels; they do not supply a universal numeric CA submission algorithm.

**New source discrepancy:** the NCDC sample report page 6 prints Biology formative 10, examination 09 and total 29. Arithmetic gives 19. The application retains 19 and grade G; 11 other sample subject rows reproduce their printed totals and grades. Obtain clarification before presenting the erroneous row as a normative numerical example. The tests explicitly preserve this discrepancy rather than changing addition to reproduce it.

The sciences archive and NCDC sample report were freshly downloaded from the official URLs on 4 November; both hashes still match the retained copies. All 18 locally registered source hashes were checked successfully. A checksum proves file identity, not current applicability or educational correctness.

## Test evidence

| Check | Observed result |
|---|---|
| **Final consolidated curriculum suite** | **69 passed, 303 assertions; JUnit and JSON archived alongside this report** |
| Blade compilation | Passed (`view:cache` in testing environment) |
| Existing policy suite | 23 passed, 78 assertions |
| Curriculum suite after Mathematics imports / numerical and export checks | 49 passed, 227 assertions |
| Seven-role HTTP/service access matrix | 7 passed, 25 assertions |
| Curriculum suite after published-mark preservation | 57 passed, 255 assertions |
| Policy suite including 12 source example cases | 35 passed, 126 assertions; Biology expected arithmetic corrected and discrepancy documented |
| Fresh isolated SQLite migration | All migrations completed successfully |
| Local fictional service simulation | 240 learners, six published assessments, 45.147 seconds for fixture expansion and assessment cycle |
| Source identity checks | 18/18 registered source hashes and 130/130 archived subject PDF hashes matched |
| PHP syntax / formatting | 37 curriculum PHP files linted without errors; scoped Pint check passed |
| Final full application suite | 482 tests: 467 passed, 15 failed, 3,432 assertions; 649.640 seconds |
| Committed-code comparison | All eight failing cases also fail on HEAD in a separate temporary checkout (six general cases + two mobile cases) |
| CSV export query check | One learner lookup query, roster-only export, formula prefixes escaped |

Final consolidated curriculum results are archived in `curriculum-test-results.json` and `curriculum-junit.xml`; the final full application run is in `application-junit.xml` and `/tmp/edlink-qa-application-final.log`. Do not add overlapping run counts together. Fifteen failures in the full suite include the eight cases separately reproduced on baseline plus seven additional cases. The baseline comparison only establishes that those eight focused failures predate this curriculum work; it does not establish the status of the other seven.

The initial full run exceeded PHP's 128 MB CLI memory limit during MIME detection. A later 512 MB run overlapped a transient incomplete configuration edit and is invalid as release evidence. The syntax issue was immediately fixed; subsequent targeted suites and the final 512 MB full application run completed.

## Seven-role acceptance

Automated HTTP/service checks passed for administrator, headteacher, head of department, subject teacher, class teacher, student and parent. They verify curriculum entry, published report access and expected approval rights. Parent/student paper and export access is denied. Existing curriculum tests cover foreign-school access, scoped teachers, private evidence, self-approval rejection, stale moderation revisions, draft visibility and historic report snapshots.

Actual browser checks observed in this pass:

- Fictional subject teacher login passed on localhost.
- Teacher dashboard displayed assigned Mathematics classes S1–S6.
- Curriculum navigation opened successfully and showed the permitted sections.
- In the isolated SQLite fixture, the application-level learner-to-parent cycle passed: fictional learner evidence upload, teacher marking, independent moderation, headteacher approval/publication, separate leadership report publication, linked parent report/evidence access, and local national-readiness assessment. Readiness correctly returned incomplete because Mathematics observation evidence and approved project checklist evidence were missing. No external UNEB/AMIS submission was attempted.
- Full assessment creation/marking/review/publication/parent viewing across all seven roles and six seniors: **not completed**.
- Mobile visual acceptance: **not completed**.

The browser access host was unavailable. Native Chrome initially worked, then returned `cgWindowNotFound`; Firefox initialization timed out. These are concrete environment blockers, not passing acceptance results. Earlier browser results remain documented in `../browser-acceptance.md`; they are not evidence that this pass completed the remaining matrix.

## Simulation scope and performance limits

`tests/Support/CurriculumBrowserFixture.php` creates the guarded six-learner initial fixture. `tests/Support/CurriculumSchoolSimulation.php` expands it once, refusing an already expanded or populated assessment fixture. It uses a transaction, never overwrites an existing real school, and requires testing + SQLite + the exact temporary database path. It creates named headteacher/HOD/class-teacher accounts, retains linked fictional student/parent accounts, marks 40 learners per class, moderates the first learner independently, and obtains headteacher approval and publication for every assessment.

The 45-second result is a local sequential service smoke test, not a production capacity benchmark. It does not measure concurrent school activity, MySQL/MariaDB locking, network latency, PDF batch throughput or mobile devices. The initial fixture shares broad artificial curriculum profiles across senior levels; it is not a real cohort rollout template. The synthetic A-Level constructs demonstrate workflow and missing-construct behavior, not verified subject grading tables. No completed AMIS-ready national record or UNEB receipt is claimed.

## Security and migration findings

- Application-level school isolation and role checks have automated coverage; this is not a full penetration test.
- Evidence uses the private local disk and authenticated download checks with school/learner ownership, published visibility rules, path prefix validation, traversal rejection and private/no-store headers.
- Approval requires a different authorized officer from the creator/marker; report publication independently checks its author. Moderation retains revision history and reasons. School policy currently permits reviewers with approval rights to approve their own moderation of another teacher's work; a mandated third-person separation would require an explicit school policy change.
- Published marks and report/evidence snapshots are preserved by workflow/model checks. Query-builder SQL and privileged database administrators can bypass Eloquent guards. Backups and restricted operational access remain required.
- Audit events exist for marking, moderation, assessment transitions, checklist approval, reporting and calculations. Audit logs are application records, not externally immutable/WORM records.
- Fresh SQLite migration passed. Production-equivalent MySQL/MariaDB rehearsal, upgrade from a representative existing-school dataset, grading-snapshot backfill timing and rollback/restore rehearsal remain pending. Curriculum migrations create/drop tables; rollback is not a substitute for preserving academic history.
- Legacy snapshot backfill performs per-exam class/grade lookups; measure its runtime before a large deployment.
- Existing HOD rights derive from the school's designation permissions. A department-specific subject boundary is not demonstrated by these tests; verify intended school scope before rollout.

## Unresolved requirements / release blockers

1. Full reviewed S1–S6 subject learning outcomes, syllabus mappings, rubrics and A-Level construct tables are **not complete**. Five Mathematics checklist packs and the previously reviewed Physics paper structure do not satisfy all-subject coverage. Most of the 130 archived subject checklist entries still require semantic review. S1–S2 outcome packs and complete S5–S6 content remain outstanding.
2. Authoritative UNEB CA/AoI aggregation, mandatory inputs, rounding and export schema by subject/cohort/year are unresolved. School-approved calculations are not national submission rules. Do not invent AMIS equivalence or receipt status.
3. Confirm current cohort adoption/effectivity of the 2022 school reporting template and any superseding circular.
4. Resolve decimal gaps in published school and advanced grade intervals through an authoritative or explicitly adopted policy. Current behavior remains review-required.
5. Resolve advanced-framework/subject guideline inconsistencies, including practical-paper timing and scoring examples. Do not load conflicting tables as verified rules.
6. Confirm dissemination scheduling: the reviewed UNEB project checklist leaves its dissemination period/submission cells blank. Treat local scheduling as a school decision requiring confirmation, not a verified national deadline. Retrieve/review applicable UNEB sample papers before claiming national-paper format acceptance.
7. Complete all role/senior/browser/mobile acceptance, including actual learner evidence uploads, parent report viewing, corrections and historical downloads.
8. Complete a production-equivalent migration/restore and concurrency/performance rehearsal.
9. Resolve or formally triage full application regression failures; obtain real school-user acceptance. Agent tests are not human school sign-off.

## Recommended deployment sequence — only after explicit approval

1. Complete and independently review subject packs; retain page-level source evidence, version/effectivity decisions and unresolved-rule register.
2. Finish browser/mobile role matrix and a pilot with Ugandan teachers, class teachers and school leaders; capture their acceptance and support issues.
3. Resolve regressions and run a stable-tree full suite with sufficient CLI memory; archive machine-readable results.
4. On an isolated staging copy, rehearse the exact production database/version upgrade, backfill, private evidence storage, queue/mail configuration, backups and tested restoration. Do not import fictional fixtures into production.
5. Review deployment diff and migration plan with the user. Obtain explicit approval for committing and separately for production changes.
6. After approval, deploy in a maintenance window with a verified backup and rollback/restore plan; migrate once, smoke-test each authorized role, and monitor logs and report consistency.

No production action is authorized by this recommendation.

## Existing and newly observed application failures

An isolated archive of commit `9fb0745` was tested without changing the working tree. A temporary Pest runner remapped application/test classes and `APP_BASE_PATH` to that archive while reusing the installed vendor dependencies. The focused 81-test regression group returned 73 passed and 8 failed on both the working tree and baseline. Those eight are demonstrated pre-existing failures under this environment. The final 482-test full application run reported 15 failures; the other seven have not been independently baselined, so their relationship to current changes is undetermined. All failures remain unresolved.

| Area | Failing behavior |
|---|---|
| Attendance | Re-saving daily attendance produces no expected record in the fixture |
| Demo login | Landing page omits configured demo-role links in two tests |
| Graduation | Same-class continuation between Terms 1 and 2 does not meet the test expectation |
| Landing editor | Published reviewer content is absent from the landing page |
| Mobile receipts | Unauthorized receipt test expects 404 and receives 403 |
| Mobile teacher analytics | Unpublished assigned mark average is 0 instead of 75 |
| Attendance notifications | Expected parent daily-attendance notifications are absent |
| Additional full-suite failures | Seven: two school import cases, privacy page link, parent conduct visibility, assigned-teacher student record access, terms page link, and timetable page rendering. These were not separately baselined. |

Do not relax authorization or alter academic rules merely to make these tests green. Review the intended existing behavior and date-sensitive fixtures before fixing them.
