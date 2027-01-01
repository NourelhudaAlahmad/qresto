<?php

// Mail the app sends. Keep en and ar key-for-key; ServerCopyTest checks.

return [
    'invitation' => [
        'subject' => 'عيّن كلمة مرورك في QResto',
        'greeting' => 'مرحباً :name،',
        'added' => 'أضافك :inviter إلى وردية الليلة.',
        'action' => 'تعيين كلمة المرور',
        'expires' => 'يعمل هذا الرابط مرة واحدة وتنتهي صلاحيته بعد :hours ساعة.',
    ],
];
