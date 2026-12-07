<?php
declare(strict_types=1);

// No network transport in the framework foundation.
return [
    'default' => 'array',
    'mailers' => ['array' => ['transport' => 'array']],
    'from' => ['address' => 'preview@example.invalid', 'name' => 'DCC-TMSite Preview'],
];
