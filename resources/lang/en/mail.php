<?php

return [
    'hello' => 'Hello :name,',
    'bye' => 'Regards,',
    'link' => 'If the button does not work, copy this address into your browser:',
    'confirm' => [
        'subject' => 'Confirm your address for :app',
        'text' => 'You asked for an account at :app. Confirm that this address is yours.',
        'button' => 'Confirm address',
        'after' => 'The link works for :hours hour. If you did not ask for this, do nothing. No account is made without you.|The link works for :hours hours. If you did not ask for this, do nothing. No account is made without you.',
    ],
    'known' => [
        'subject' => 'You already have an account at :app',
        'text' => 'Somebody asked for a new account at :app with your address. You already have one, so nothing was changed.',
        'button' => 'Sign in',
        'after' => 'Forgot your password? You can set a new one on the sign-in page. If it was not you, do nothing.',
    ],
    'still' => [
        'subject' => 'Your request at :app',
        'text' => 'Your request for an account at :app is here already. An administrator will look at it, and then you get the answer by e-mail.',
    ],
    'yes' => [
        'subject' => 'Your account at :app is ready',
        'text' => 'An administrator said yes. Sign in with your username :name and the password you chose.',
        'button' => 'Sign in',
    ],
    'no' => [
        'subject' => 'Your request at :app',
        'text' => 'An administrator looked at your request for an account at :app and did not accept it.',
        'why' => 'The reason: :reason',
    ],
    'tell' => [
        'subject' => 'Somebody waits for an account at :app',
        'text' => 'People who wait for your answer: :count (:who).',
        'button' => 'Look at the requests',
    ],
    'rights' => 'All rights reserved.',
];
