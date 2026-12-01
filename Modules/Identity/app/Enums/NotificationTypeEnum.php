<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

enum NotificationTypeEnum: string
{
    case DATABASE_CREATED = 'database_created';
    case DATABASE_FAILED = 'database_failed';
    case SCHEMA_CHANGED = 'schema_changed';
    case BACKUP_COMPLETED = 'backup_completed';

    public function label(): string
    {
        return match ($this) {
            self::DATABASE_CREATED => __('Database created'),
            self::DATABASE_FAILED => __('Database failed'),
            self::SCHEMA_CHANGED => __('Schema changed'),
            self::BACKUP_COMPLETED => __('Backup completed'),
        };
    }
}
