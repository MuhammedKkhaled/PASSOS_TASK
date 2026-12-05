<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/**
 * Per-reading ingestion outcome. Returned in responses only, never stored.
 */
enum IngestStatus: string
{
    use EnumValues;

    case Accepted = 'accepted';
    case Duplicate = 'duplicate';
    case Invalid = 'invalid';
}
