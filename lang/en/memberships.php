<?php

use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;

return [
    'audiences' => [
        Audience::Adult->value => 'Adults',
        Audience::Child->value => 'Children',
        Audience::All->value => 'Everyone',
    ],
    'plan_kinds' => [
        PlanKind::Recurring->value => 'Recurring subscription',
        PlanKind::Fixed->value => 'Fixed-duration subscription',
        PlanKind::StampCard->value => 'Stamp card',
    ],
];
