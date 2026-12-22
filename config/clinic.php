<?php

return [
    // Only these HRIS accounts (users.id in the HRIS database) can log in to the Clinic system.
    // The ID is used instead of the username so access stays the same if a username is changed.
    'allowed_user_ids' => [
        1,   // superadmin (Administrator)
        523, // mfdemegillo (Maclaine Mia Yonnick Demegillo)
        290, // jmestorninos (Joanna Carla Estorninos)
        675, // mjmapayag (Mustafa Mapayag)
        574, // rukadalim (Rohayna Kadalim)
    ],

    // Divisions come from the HRIS divisions table. Use this to show a short code
    // on the dashboard instead of the long HRIS office name: 'HRIS office' => 'shown as'
    'division_aliases' => [
        'PROV. DOH OFFICE' => 'PDOHO',
    ],

    // Age groups used by the charts: [min, max], inclusive
    'age_groups' => [
        '18-29' => [18, 29],
        '30-39' => [30, 39],
        '40-49' => [40, 49],
        '50-60' => [50, 60],
        '60 up' => [61, 150],
    ],

    // Blood pressure baseline (mmHg) set by the clinic nurse: a reading at or below
    // this is accepted as the result; a reading above it needs another reading.
    // Keep in step with BP_BASELINE in the frontend RecordFormDialog.vue.
    'bp_baseline' => [
        'systolic' => 140,
        'diastolic' => 90,
    ],

    // Laboratory limits (SI units) from the Annual Medical Exam sheet
    'lab' => [
        'hba1c_max' => 6.5,        // above this counts as diabetes mellitus
        'cholesterol_max' => 5.2,  // at or above this counts as high
        'triglyceride_max' => 1.7, // at or above this counts as high
        'hdl_min' => 1.55,         // at or below this counts as low
        'ldl_max' => 2.6,          // at or above this counts as high
    ],
];
