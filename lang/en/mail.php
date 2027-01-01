<?php

// Mail the app sends. Keep en and ar key-for-key; ServerCopyTest checks.

return [
    'invitation' => [
        'subject' => 'Set your QResto password',
        'greeting' => 'Hi :name,',
        'added' => ':inviter added you to tonight\'s shift.',
        'action' => 'Set your password',
        'expires' => 'This link works once and expires in :hours hours.',
    ],
];
