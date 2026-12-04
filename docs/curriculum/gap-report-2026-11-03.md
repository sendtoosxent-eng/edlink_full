# Secondary curriculum audit — 3 November 2026

Scope: local working tree before this implementation pass. No production migration, seeding, deployment or data changes are authorized or performed. Existing uncommitted security and curriculum changes are retained.

## Findings against the approved requirements

| # | Requirement | Before this pass | Required work / acceptance condition |
|---|---|---|---|
| 1 | Distinct versioned policies | Partial: profile JSON and assessment snapshots; a single internal percentage calculation | Separate classroom, term, annual, UCE recording, aligned A-Level and legacy policy identities; immutable references and effective dates |
| 2 | Published annual A*–G template | Missing | Import exact published intervals/descriptors with document hash/page; do not reuse as UNEB boundaries; unresolved decimal gaps require review |
| 3 | Learning outcome achievement | Missing: text mapping only | Record outcome achievement separately from percentages; calculate competency mean with complete inputs and evidence; distinguish syllabus topic identifiers from report identifiers |
| 4 | Traceable CA | Missing: equal means of percentages under school weights | Explicit source records, required input manifest, school year/term, moderation history, missing-data status, approved method, raw precision and rounding provenance; never infer UNEB submission formula |
| 5 | Exam and grading integration | Partial: links plus guard rejecting conventional exams for CBC classes | Context-aware exam entry; question criterion allocation and partial marks; revision history, moderation, approval and publication; immutable old reports |
| 6 | UNEB-style paper structure | Partial: scenario/prompt and rubric PDFs | Verified subject-specific structural references and section/choice rules. Actual UNEB sample files must be inspected before claiming matching formats |
| 7 | Checklists and projects | Partial: generic projects with four phases | Revised subject checklists, official indicators and tick rules, 2026–2027 project theme/checklist, source-specific readiness and transfer evidence |
| 8 | NCDC reports | Partial: assessment percentages, feedback, outcomes and attendance | Actual competency achievement, formative/summative separation, skills/values, leadership comments, project records, no ranking; annual report is distinct from term report |
| 9 | Official subject content | Missing: school-authored CSV import only | Retain official files/hashes; explicit subject/version/page metadata; reviewed content imports, never generated syllabus text |
| 10 | Aligned S5–S6 | Partial: construct engine exists but is not called from marking/publishing/reports | Wire construct snapshots and subject aggregation; enforce verified subject constructs and bands; do not copy UCE school bands into A-Level |
| 11 | Automated coverage | Nine tests, 44 assertions | Boundaries/decimals/missing inputs, moderation and concurrency, transfers, switching, history, report policy selection and tenant isolation |
| 12 | Browser tests S1–S6 | No evidence | Isolated local test database, representative users, real clicks/marking/review/report downloads; do not use production records |

## Verified official references

- NCDC, **Guidance on Reporting Learner Achievement in End of Year Assessment**, CD/ADM/25/37, 7 November 2022: https://ncdc.go.ug/wp-content/uploads/2024/02/NCDC-Guidance_on_End_of_Year_Report_card-S1-S2-2022.pdf . This circular was addressed to schools using the lower-secondary curriculum; confirm later revisions/applicability before representing it as a 2026 national mandate.
- NCDC, **Sample Term Three Report Card (2022)**, PDF pp. 5–7: https://www.ncdc.go.ug/wp-content/uploads/2024/02/NCDC-Sample_Term_Three_Report_Card-2022.pdf . Defines competency score as the mean of learning-outcome scores; report identifiers 1–3; school annual formative 20 plus school examination 80; A*–G; no ranking.
- NCDC, **Geography syllabus**, PDF pp. 121–122: https://www.ncdc.go.ug/wp-content/uploads/2024/02/Georgraphy-Syllabus.pdf . Topic judgements use 0–3; based on observation, conversation and products. Older syllabus text differs from the later report template. Keep these policy contexts independent.
- UNEB, **CA circular**, EA/GEN/61, 24 February 2026: https://ereg.uneb.ac.ug/files/CASubmissionCircular.pdf . Revised observation checklists; S3/S4 subject achievement, AoI and project records; transfer and prior-S3 submission requirements. It does not specify a complete universal numeric CA formula.
- UNEB, **Revised Project Observation Checklist 2026–2027**: https://ereg.uneb.ac.ug/files/REVISEDPROJECTOBSERVATIONCHECKLIST2026-20272511.pdf . Must inspect all indicator/scoring instructions before automating project scoring.
- NCDC, **Assessment Framework for Advanced Secondary Curriculum (2026)**, ISBN 978-9970-494-50-7, pp. 17–18, tables 5–6: https://ncdc.go.ug/wp-content/uploads/2026/07/ASSESSMENT-FRAMEWORK-FOR-ADVANCED-SECONDARY-CURRICULUM-2026_Web-file.pdf . Construct weights 1–5; subject grade from mean construct weights. Framework contains conflicting example maxima and overlapping optimised ranges: subject-specific approved tables take precedence; conflicts must be surfaced, not silently corrected.
- NCDC July 27 release: https://ncdc.go.ug/2026/07/27/ncdc-releases-assessment-guidelines-to-support-effective-implementation-of-the-advanced-secondary-curriculum/ . Announcement is not a replacement for subject assessment guidelines.

## Confirmation register

1. Published whole-number annual intervals (80–89 etc.) do not unambiguously grade 89.5. Retain the decimal, flag for review, and require an explicitly approved rounding policy rather than invent cutoffs.
2. Term report intervals 1.5–2.49 and 2.5–3.0 leave decimals between 2.49 and 2.5 and below 0.9 uncovered. No silent rounding or zero-to-Basic conversion.
3. A-Level subject averages have gaps between printed intervals (e.g. 4.5–4.6). Keep review-required status; do not claim final national UACE rules.
4. Do not infer a universal UNEB CA formula from the school's annual 20/80 template or from the national UCE 20/80 split. AOI-to-formative conversion, observation aggregation, required terms and submission rounding require the applicable source.
5. Distinguish a verified school transfer record from confirmation that UNEB actually received CA. Edlink cannot establish external submission from a mark alone.
6. Official subject files may contain copyright notices. Retain references and reviewed assessment configuration; do not publish copies or bulk syllabus text as user-facing sample questions.

## Priority order

A. Source archive and immutable policy catalogue; exact annual and classroom/term rules; tests.
B. Outcome evidence and trace calculations; moderation and publication safeguards; policy-aware reports.
C. Exam/grading entry integration; construct marking; question integrity; revised-checklist/readiness tools.
D. Subject-by-subject verified content and paper structure; isolated browser acceptance run.

Implementation progress and outstanding items are recorded in `implementation-status.md`; this audit remains the baseline.
