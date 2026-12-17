<?php

return [
    'required' => 'The :attribute field is required.',
    'unique'   => 'The :attribute has already been taken.',
    'email'    => 'The :attribute must be a valid email address.',

    // Password strength (Password::defaults() in AppServiceProvider).
    'password' => [
        'letters'       => 'Your password must include at least one letter.',
        'mixed'         => 'Your password must include both uppercase and lowercase letters.',
        'numbers'       => 'Your password must include at least one number.',
        'symbols'       => 'Your password must include at least one symbol, such as ! @ # $ %.',
        'uncompromised' => 'This password has appeared in a known data breach. Please choose a different one.',
    ],

    'custom' => [
        'password' => [
            'min' => 'Your password must be at least :min characters long.',
        ],
        'text' => [
            'unique' => 'This instruction already exists.',
        ],
    ],

    'attributes' => [
        'text' => 'Instruction',
    ],
];
