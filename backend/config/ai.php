<?php

declare(strict_types=1);

return [
    'daily_proposal_limit' => (int) env('AI_DAILY_PROPOSAL_LIMIT', 50),
    'proposal_minutes' => (int) env('AI_PROPOSAL_MINUTES', 15),
    'model' => env('AI_MODEL'),
];
