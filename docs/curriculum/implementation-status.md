# Implementation status

This is a local implementation in progress, not a claim of UNEB certification or production readiness. See `gap-report-2026-11-03.md` for the baseline and confirmation register.

## Implemented in this pass

- Immutable curriculum policy contexts: classroom topic judgement; NCDC lower-secondary term report; NCDC annual school report; issued UCE record verification; aligned A-Level constructs; legacy snapshots.
- Source registry retaining document URLs, dates where known, versions, relevant pages and SHA-256 hashes. Original PDFs and public subject-checklist archives are retained under `sources/`. ZIP archives are ignored by the repository's existing global ZIP rule; use the source manifest to retrieve and validate them on another workstation.
- Exact published eight-level school annual bands and descriptors. Uncovered decimal intervals are explicitly review-required; no UNEB thresholds are invented. School annual reports require the third term.
- Outcome scores stored independently of examination percentage marks; competency means and achievement descriptors derived from complete mapped learning-outcome scores. Missing is not zero. Classroom topic judgement identifiers 0–3 remain a separate context from report identifiers 1–3.
- Traceable school-approved CA methods (mean percentages or combined raw marks), explicit required evidence IDs, academic year/learner/subject/tenant validation, record revisions, rounding choice, and source/approval reference. These are school calculation methods, **not a purported UNEB submission algorithm**.
- Annual formative /20 plus school examination /80 calculation runs, with both source traces retained.
- Immutable assessment structures, criterion-to-question mapping, partial marks, explicit optional-question selection, independent moderation, stale-revision checks, revision history, review, approval and publication snapshots.
- Curriculum engine embedded inside Exam Setup and Grading Scales, while traditional workflows and historical exam snapshots remain available.
- Aligned A-Level construct entry, frozen construct bands, construct results in publication snapshots, independent subject weight aggregation across explicitly selected papers and missing-construct checks. NCDC Physics theory paper structure is verified separately (seven items, four sections, prescribed choices and 160 minutes).
- Official checklist recording with true/false/not-assessed states and observed counts; independent approval. Reviewed Mathematics S3 Term 1 2026 pack and revised 2026–2027 project phase templates. 130 official subject PDF entries are inventoried; unreviewed subjects are not presented as loaded verified templates.
- Local readiness checks for missing offered-subject observation records, published AoI, applicable project phases and independently verified prior-S3 references. External UNEB receipt is never inferred from local completion.
- Transfer/prior-school evidence records with independent verification, keeping school record provenance separate from UNEB submission references.
- Report evidence includes competency/outcome achievement, skills, values, feedback, attendance, checklist counts, annual breakdown and leadership remarks. Independent report publication freezes term evidence, attendance, project evidence and verified official-result records; historical report versions can be downloaded explicitly. CBC ranking is disabled.

## Still requires work or confirmation

1. Authoritative numeric UNEB CA aggregation/submission rules by subject, cohort and school year. Observation indicator counts must not be converted to percentages without that rule.
2. School adoption/effectivity of the 2022 NCDC report template for each current cohort; any later circular replacing it; approved treatment of decimal interval gaps.
3. Full semantic review and loading of the remaining subject checklists/syllabuses and A-Level subject scoring tables. Archive inventory is not equivalent to a reviewed content pack.
4. UNEB lower-secondary sample-paper download retrieval. The official main website timed out; the alternate www hostname failed certificate validation. No certificate bypass was used. The NCDC Physics structure does not substitute for this UNEB source requirement.
5. Resolve contradictory examples and time/range inconsistencies in the July 2026 advanced framework and subject guidelines. Physics practical overview duration differs from its sample paper; it is not auto-loaded as a verified timed template.
6. Full S1–S6, teacher, administrator and portal browser acceptance remains incomplete. Firefox automation lost its window (`cgWindowNotFound`), the browser host is unavailable, and a Chrome fallback took several minutes. Do not treat the remaining role/grade matrix as passed.
7. No production deployment, production migration, production seeding, data replacement or national-system submission has been performed.

## Verification observed so far

- Completed academic regression run: 62 tests, 240 assertions passed. The report-selector regression passed separately (1 test, 3 assertions). A final run including the latest readiness regression is in progress.
- Browser test database: `/tmp/edlink-curriculum-browser.sqlite`; localhost port 8094. Separate from the workspace database.
- Browser verified: administrator login; curriculum navigation; grading setup; source-verified Mathematics outcome import; curriculum designer embedded in Exam Setup; S3 learner roster selection; save 2.75/4 partial marks and 2.5/3 outcome score with skills/values/feedback; successful submission for independent review.
- Browser verified after that: independent reviewer login; read revision 1; moderate 2.75 to 3.25 with a reason; observe revision 2; approve; publish; select S3 report; verify 3.25/4 raw marks, 2.5/3 Outstanding competency, skills, values and feedback; save leadership remarks for independent publication.
- Browser testing exposed a 404 caused by the workspace student selector omitting `school_id`. The query was corrected; the exact selector path passed both a regression test and the repeated browser check.
- The synthetic S1–S6 assessment fixtures were subsequently marked, approved and published through the application services in the temporary database. This verifies service behavior, not the remaining browser matrix.
- A separate test administrator published the leadership report through the service. The generated S3 PDF was rendered and visually inspected: no clipped tables or overlapping text; school notice, competency evidence, skills/values, leadership comments and attendance are visible. This is a synthetic test artifact, not a real learner record.
- Teacher and portal browser logins, all six grade-specific browser workflows and full subject-by-subject paper/checklist acceptance remain pending.

## Verification pass — 4 November 2026

See `qa/verification-2026-11-04.md` for current evidence, source discrepancies, content coverage and release blockers. Four further Mathematics packs, seven-role automated acceptance, a 240-learner service simulation, export safeguards and published-mark protection were added. Full subject-content completion and browser acceptance remain unfinished; deployment remains on hold.
