# Local browser acceptance

Use the dedicated temporary SQLite database only. The fixture script refuses production environments, non-SQLite connections, any database path other than `/tmp/edlink-curriculum-browser.sqlite`, and an already populated database. It does not overwrite an existing school.

## Reproduce the initial fixture

Set these variables separately in the terminal session used for the test instance:

```sh
export APP_ENV=testing
export APP_CONFIG_CACHE=/tmp/edlink-curriculum-config.php
export DB_CONNECTION=sqlite
export DB_DATABASE=/tmp/edlink-curriculum-browser.sqlite
export DB_URL=
export CACHE_STORE=array
export SESSION_DRIVER=file
export SESSION_COOKIE=edlink_curriculum_test
export SESSION_SECURE_COOKIE=false
export MAIL_MAILER=array
export APP_URL=http://127.0.0.1:8094
```

Use a new empty temporary database file; do not delete or reuse a populated database to reset a test without reviewing it first. Then run:

```sh
php artisan migrate --force
php tests/Support/CurriculumBrowserFixture.php
php -S 127.0.0.1:8094 -t public
```

The script creates a test school, S1–S6 learners, cohort bindings, subject offerings and teacher assignments. It does not load fictional official syllabus records or official grading thresholds. Synthetic test assessments must be clearly labelled as test fixtures. Official content can be loaded only from reviewed packs.

School: `CBC-TEST`. Accounts: `admin@curriculum.test`, `reviewer@curriculum.test`, `teacher@curriculum.test`, `student@curriculum.test`, `parent@curriculum.test`. Test-only password: `CurriculumTest2026!`. Student/parent accounts are linked only to the S3 test learner.

## Observed browser checks

| Check | Result |
|---|---|
| Administrator and reviewer authentication | Passed |
| Curriculum navigation and grading configuration | Passed |
| Reviewed S3 Mathematics outcome import | Passed; four outcome records with source links |
| Curriculum designer within existing Exam Setup | Passed |
| S3 frozen roster and partial marking | Passed; 2.75/4 rubric, 2.5/3 outcome score |
| Feedback, generic skills and values | Passed |
| Submit assessment | Passed |
| Independent moderation | Passed; 3.25/4, reason retained, revision 2 |
| Independent approval and publication | Passed |
| Learner report selector | Initial 404 fixed; repeated browser check passed |
| Competency descriptor and no ranking | Passed on S3 report |
| Leadership report draft | Passed |
| Independent leadership publication | Service verified; browser step pending |
| PDF layout | Generated through application service, rendered and visually checked |
| Teacher role, parent/student role and S1/S2/S4/S5/S6 complete browser paths | Pending; browser automation connection interrupted |

## Remaining acceptance scenarios

1. Teacher signs in, sees assigned classes/subjects, creates an assessment and records missing vs assessed-zero values.
2. Each S1–S6 learner report renders against its own curriculum and subject choices. S5–S6 must show construct results without lower-secondary percentage grades.
3. Independent reviewer corrects partial marks, sees the revision history, returns incomplete work, approves complete evidence and publishes it.
4. Parent/student account sees only the linked S3 learner and published evidence; direct foreign-school URLs and draft reports are denied.
5. Final-term annual report has an explicit formative evidence manifest, summative examination, /20 + /80 trace, exact A*–G grade policy, and leadership review.
6. Annual decimal gaps and incomplete construct/LO/checklist records display review/incomplete statuses, never a fabricated grade or zero.
7. New report publication retains earlier downloadable versions, including frozen attendance, projects and verified result records.
8. Revised project checklist is available to the S3 2026/S4 2027 cohort; S4 2026 requires its 2025 checklist.

## 4 November verification pass

A fresh dedicated database migrated successfully. The initial fixture was expanded by `CurriculumSchoolSimulation.php` to 240 fictional learners (40 per senior). Run that script only after the initial fixture; it refuses populated assessment records and never resets existing data. Headteacher, HOD and class-teacher test accounts use `head_teacher@curriculum.test`, `head_of_department@curriculum.test` and `class_teacher@curriculum.test` with the initial fixture password. This is synthetic workflow data, not an official content pack or a real cohort configuration.

Actual browser observations: subject-teacher sign-in, S1–S6 assignment dashboard and permitted curriculum navigation passed. The browser host was unavailable; native Chrome subsequently returned `cgWindowNotFound`, and Firefox initialization timed out. Remaining role/senior/mobile browser scenarios are still pending. Seven-role HTTP/service access tests passed separately and must not be relabelled browser acceptance. See `qa/verification-2026-11-04.md`.
