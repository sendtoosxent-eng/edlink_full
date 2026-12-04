<?php

return [
    'frameworks' => [
        'uce_cbc' => ['label' => 'Uganda O-Level competency-based curriculum', 'stage' => 'lower_secondary', 'seniors' => [1, 2, 3, 4],
            'kinds' => ['observation', 'aoi', 'ca', 'internal_exam', 'annual_exam', 'project', 'integrated_project'],
            'source' => 'https://ereg.uneb.ac.ug/files/CASubmissionCircular.pdf',
            'official_grades' => ['A' => 'Exceptional', 'B' => 'Outstanding', 'C' => 'Satisfactory', 'D' => 'Basic', 'E' => 'Elementary'],
            'cycle_weights' => ['ca' => 20, 'end_of_cycle' => 80]],
        'uace_aligned' => ['label' => 'Uganda aligned A-Level curriculum', 'stage' => 'advanced_level', 'seniors' => [5, 6],
            'kinds' => ['observation', 'aoi', 'ca', 'annual_exam', 'project'],
            'source' => 'https://ncdc.go.ug/2026/07/27/ncdc-releases-assessment-guidelines-to-support-effective-implementation-of-the-advanced-secondary-curriculum/',
            // No UCE percentage boundaries or weighting is copied into the A-Level framework.
            'official_grades' => ['A' => 'Issued letter A', 'B' => 'Issued letter B', 'C' => 'Issued letter C', 'D' => 'Issued letter D', 'E' => 'Issued letter E'],
            'cycle_weights' => null],
        'legacy_olevel' => ['label' => 'Legacy Uganda O-Level', 'stage' => 'lower_secondary', 'seniors' => [1, 2, 3, 4],
            'kinds' => ['internal_exam', 'annual_exam'], 'source' => 'https://uneb.ac.ug/', 'official_grades' => [], 'cycle_weights' => null],
        'legacy_alevel' => ['label' => 'Legacy Uganda A-Level', 'stage' => 'advanced_level', 'seniors' => [5, 6],
            'kinds' => ['internal_exam', 'annual_exam'], 'source' => 'https://uneb.ac.ug/', 'official_grades' => [], 'cycle_weights' => null],
    ],
    'sources' => [
        ['issuer' => 'NCDC', 'title' => '2022 end-of-year reporting guidance CD/ADM/25/37', 'url' => 'https://ncdc.go.ug/wp-content/uploads/2024/02/NCDC-Guidance_on_End_of_Year_Report_card-S1-S2-2022.pdf'],
        ['issuer' => 'NCDC', 'title' => 'Published term and annual school report template (2022)', 'url' => 'https://www.ncdc.go.ug/wp-content/uploads/2024/02/NCDC-Sample_Term_Three_Report_Card-2022.pdf'],
        ['issuer' => 'UNEB', 'title' => '2026 S3/S4 continuous assessment circular', 'url' => 'https://ereg.uneb.ac.ug/files/CASubmissionCircular.pdf'],
        ['issuer' => 'UNEB', 'title' => '8 October 2026 circular: candidates with partial CA scores', 'url' => 'https://ereg.uneb.ac.ug/files/CircularonCandidateswithPartialCAscores.pdf'],
        ['issuer' => 'UNEB', 'title' => '2026–2027 project theme and cohort applicability', 'url' => 'https://ereg.uneb.ac.ug/files/projecttheme.pdf'],
        ['issuer' => 'UNEB', 'title' => 'Revised project observation checklist 2026–2027', 'url' => 'https://ereg.uneb.ac.ug/files/REVISEDPROJECTOBSERVATIONCHECKLIST2026-20272511.pdf'],
        ['issuer' => 'UNEB', 'title' => 'Official subject-checklist resource library', 'url' => 'https://ereg.uneb.ac.ug/index.php'],
        ['issuer' => 'NCDC', 'title' => 'Advanced secondary assessment framework, July 2026', 'url' => 'https://ncdc.go.ug/wp-content/uploads/2026/07/ASSESSMENT-FRAMEWORK-FOR-ADVANCED-SECONDARY-CURRICULUM-2026_Web-file.pdf'],
        ['issuer' => 'NCDC', 'title' => 'Advanced secondary Physics assessment guidelines, July 2026', 'url' => 'https://ncdc.go.ug/wp-content/uploads/2026/07/Physics-Assessment-Guidelines_Final-edit-15.04.2026_Web-file.pdf'],
    ],
];
