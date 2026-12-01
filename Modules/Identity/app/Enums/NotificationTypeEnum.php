<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum NotificationTypeEnum: string
{
    case INFO = 'info';
    case SUCCESS = 'success';
    case WARNING = 'warning';
    case ERROR = 'error';

    public function label(): string
    {
        return match ($this) {
            self::INFO => __('Info'),
            self::SUCCESS => __('Success'),
            self::WARNING => __('Warning'),
            self::ERROR => __('Error'),
        };
    }
}
