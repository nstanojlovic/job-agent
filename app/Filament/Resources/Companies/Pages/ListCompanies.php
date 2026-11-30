<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Enums\OutreachStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCompanies extends ListRecords
{
    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add company'),
        ];
    }

    public function getTabs(): array
    {
        $count = fn (array $statuses): int => Company::whereIn('outreach_status', $statuses)->count();

        return [
            'hiring' => Tab::make('Hiring now')
                ->badge(Company::where('board_open_jobs', '>', 0)->count() ?: null)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('board_open_jobs', '>', 0)),
            'to_contact' => Tab::make('To contact')
                ->badge($count([OutreachStatus::NotContacted]) ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('outreach_status', OutreachStatus::NotContacted)),
            'follow_up' => Tab::make('Follow up')
                ->badge(Company::followUpDue()->count() ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->followUpDue()),
            'waiting' => Tab::make('Waiting')
                ->badge($count(OutreachStatus::waiting()) ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('outreach_status', OutreachStatus::waiting())),
            'talking' => Tab::make('Replied')
                ->badge($count([OutreachStatus::Replied, OutreachStatus::Interview]) ?: null)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('outreach_status', [OutreachStatus::Replied, OutreachStatus::Interview])),
            'closed' => Tab::make('Not now / skipped')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('outreach_status', [OutreachStatus::NotNow, OutreachStatus::Skipped])),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'to_contact';
    }
}
