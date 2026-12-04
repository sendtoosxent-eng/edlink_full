# School user acceptance script

Status: **not signed off**. Automated tests and fictional service simulation do not constitute school-user acceptance. Use the isolated fictional school only. Record tester, date, senior level, browser/device, result and evidence for every scenario. Do not record real learner information in this checklist.

## Preparation

An administrator confirms the selected school, academic year, term and class. Curriculum versions must match the actual entry cohort and the school’s approved reporting policy. Confirm which subject packs are reviewed; synthetic fixtures must never be described as official assessment examples.

Use one representative subject per S1–S6 class for workflow acceptance, then review every offered subject for content acceptance. A workflow pass for Mathematics does not approve another subject’s syllabus or scoring table. S5–S6 must use approved advanced subject constructs, not lower-secondary percentage bands.

## Tasks by role

| Role | Task | Expected result | Observed / tester evidence |
|---|---|---|---|
| Administrator | Select the school, year, term, curriculum and class; verify subject and learner allocations | Correct cohort, offered subjects and eligible learners; another school’s records absent | Pending |
| Administrator | Import the same reviewed subject pack twice | Outcomes appear once with correct senior, term, topic and source | Pending |
| Subject teacher | Open Assessment designer, choose outcomes, explain the task and marking criteria | Understandable form; no need to enter database IDs | Pending |
| Subject teacher | Select a class or subject outside their assignment | Access denied and no foreign roster/evidence exposed | Pending |
| Student | Open a draft task and upload a fictional work file | Own rostered task only; upload stays private | Pending |
| Subject teacher | Mark rubric criteria with partial credit and enter outcome achievement separately | Partial marks retained; outcome achievement not inferred from exam percentage | Pending |
| Subject teacher | Leave one learner unmarked; try to submit | Helpful missing-work message; missing is not silently zero | Pending |
| Subject teacher | Record assessed zero with meaningful feedback | Zero is retained as an assessed mark | Pending |
| Subject teacher | Correct the incomplete work and submit | Assessment enters independent review | Pending |
| HOD / moderator | Inspect evidence, correct partial marks and give a reason | Previous marks, reviewer and reason remain visible; revision increases | Pending |
| HOD / moderator | Open two sessions and submit an outdated moderation revision | Stale edit rejected; latest revision preserved | Pending |
| Headteacher | Approve another teacher’s submitted assessment | Authorized independent approval succeeds | Pending |
| Creator / marker | Attempt to approve their own assessment | Rejected | Pending |
| Headteacher | Publish approved results | Parents/students see published results only | Pending |
| Class teacher | Review competencies, attendance, skills, values and feedback; prepare leadership comments | Complete understandable learner report; no CBC ranking | Pending |
| Independent publisher | Publish a leadership report prepared by another officer | Report author cannot publish their own draft; frozen report version retained | Pending |
| Parent | View linked child’s report and download it | Own linked learner only; school-progress notice clear; readable PDF | Pending |
| Student / parent | Change learner/report/evidence identifiers to an unlinked learner or another school | Access denied; no data disclosure | Pending |
| Administrator | Publish a corrected assessment/report as a new version | Previous published report remains downloadable and unchanged | Pending |

## Assessment cases

| Case | Expected result | Observed / evidence |
|---|---|---|
| NCDC annual sample Mathematics: 19/20 + 75/80 | 94, A* under the adopted school template | Pending browser check |
| NCDC source Biology row: 10/20 + 9/80 | Arithmetic 19, G; source’s printed 29 documented as inconsistent | Pending browser check |
| Missing formative or examination component | Incomplete, with the missing component identified | Pending |
| Score between printed grade intervals | Review required until an approved treatment is documented | Pending |
| AoI/CA with unequal raw maxima | Selected approved aggregation method and evidence manifest remain visible | Pending |
| S3 project planning / implementation | Correct cohort checklist; SC/GS or phase counts preserved; N/A distinct from not observed | Pending |
| S4 project reporting / dissemination | Correct cohort/version; dissemination timing explicitly confirmed with the school/authority | Pending |
| A-Level required construct missing | Incomplete; no O-Level grade substitution | Pending |
| A-Level construct falls outside reviewed bands | Review required; no guessed rounding | Pending |
| Issued UNEB result transcribed by an officer | Separate record, absent from verified results until independent verification | Pending |
| National-record preparation | Local completeness and unresolved inputs visible; no false statement of AMIS/UNEB acceptance | Pending |

## Device and load checks

Repeat the teacher marking, moderator review and parent-report tasks on a narrow mobile viewport and an actual phone. Check labels, keyboard types, focus, validation visibility, horizontal scrolling, upload progress and readable report tables. Test slow connections without duplicate marking or publication.

Repeat with realistic per-class and school-wide volumes in the intended production database engine. Record time and database queries for assessment creation, roster loading, marking, report viewing, CSV export and batch PDFs. Run simultaneous authorized users and a restore rehearsal. The local 240-learner sequential fixture is only an initial smoke test.

## Acceptance record

- School / fictional pilot identifier:
- Curriculum/cohort and subjects reviewed:
- Source versions and policy approvals:
- Administrator:
- Headteacher:
- HOD / moderator:
- Subject teacher:
- Class teacher:
- Student / parent representatives:
- Devices / browsers:
- Blocking defects:
- Exceptions explicitly accepted, by whom and why:
- Approval decision / date:

Keep this record pending until the actual testers perform the tasks. Deployment approval is a separate explicit user decision.
