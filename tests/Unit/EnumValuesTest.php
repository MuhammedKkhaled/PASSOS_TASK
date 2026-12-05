<?php

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Enums\PaginationType;

it('lists backing values in declaration order', function (): void {
    expect(AlertStatus::values())->toBe(['pending', 'delivered', 'failed'])
        ->and(AlertType::values())->toBe(['temperature_high', 'device_silent'])
        ->and(PaginationType::values())->toBe(['cursor', 'offset']);
});
