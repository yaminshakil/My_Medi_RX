<?php

/*
|--------------------------------------------------------------------------
| What makes a prescription worth a second look
|--------------------------------------------------------------------------
*/

return [
    // Medicines that are often misused, matched against the generic name.
    'controlled' => [
        'alprazolam', 'bromazepam', 'buprenorphine', 'clobazam', 'clonazepam', 'codeine', 'diazepam', 'fentanyl', 'ketamine',
        'lorazepam', 'methadone', 'midazolam', 'morphine', 'nalbuphine', 'oxycodone', 'pethidine', 'phenobarbital',
        'phenobarbitone', 'pseudoephedrine', 'tapentadol', 'tramadol', 'zolpidem',
    ],

    // One patient, the same controlled medicine, more than one doctor within this many days.
    'repeat_days' => 14,

    // Prescriptions by one doctor in one day.
    'daily_limit' => 80,

    // Medicines on one prescription.
    'medicine_limit' => 10,

    // How far back an automatic check looks.
    'scan_days' => 30,
];
