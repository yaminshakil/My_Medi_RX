<?php

return [

    'document_types' => [
        'medical_license'           => 'Medical License',
        'health_authority_approval' => 'Health Authority Approval',
        'registration_certificate'  => 'Registration Certificate',
        'trade_license'             => 'Trade License',
        'fire_safety_certificate'   => 'Fire Safety Certificate',
        'other'                     => 'Other',
    ],

    // An administrator cannot approve a hospital before these are approved.
    'required_document_types' => ['medical_license', 'health_authority_approval'],

];
