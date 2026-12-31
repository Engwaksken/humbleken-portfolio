<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;

/**
 * Collects a table row's (or page header's) actions in one menu behind three vertical dots,
 * so every admin screen looks the same however many actions it has.
 */
class RowActions
{
    /**
     * @param  array<Action|ActionGroup>  $actions
     * @return array<ActionGroup>
     */
    public static function make(array $actions, string $label = 'Actions'): array
    {
        return [
            ActionGroup::make($actions)
                ->label($label)
                ->tooltip($label)
                ->icon(Heroicon::EllipsisVertical)
                ->iconButton()
                ->color('gray')
                ->dropdownPlacement('bottom-end'),
        ];
    }
}
