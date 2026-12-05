<?php

declare(strict_types=1);

namespace App\Contracts\Ai;

interface SpeechToText
{
    public function transcribe(string $audioPath): string;
}
