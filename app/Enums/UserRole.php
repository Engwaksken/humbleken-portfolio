<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * What a user may do. Everyone except customers can open the admin panel.
 */
enum UserRole: string implements HasColor, HasLabel
{
    /** Everything, including settings, backups and users. */
    case Administrator = 'administrator';

    /** Articles, projects and services. */
    case Editor = 'editor';

    /** Enquiries, appointment requests and support tickets. */
    case Support = 'support';

    /** Their own account on the website and mobile app only. */
    case Customer = 'customer';

    public function isStaff(): bool
    {
        return $this !== self::Customer;
    }

    public function canManageContent(): bool
    {
        return in_array($this, [self::Administrator, self::Editor], true);
    }

    public function canManageRequests(): bool
    {
        return in_array($this, [self::Administrator, self::Support], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator',
            self::Editor => 'Editor',
            self::Support => 'Support',
            self::Customer => 'Customer',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Administrator => 'danger',
            self::Editor => 'info',
            self::Support => 'warning',
            self::Customer => 'gray',
        };
    }
}
