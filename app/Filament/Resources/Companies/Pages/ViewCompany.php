<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Enums\OutreachStatus;
use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use App\Services\OutreachWriter;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ViewCompany extends ViewRecord
{
    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('careers')
                ->label('Careers page')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->visible(fn (Company $record) => filled($record->careers_url ?: $record->website))
                ->url(fn (Company $record) => $record->careers_url ?: $record->website, shouldOpenInNewTab: true),

            Action::make('draftEmail')
                ->label(fn (Company $record) => $record->outreach_email ? 'Redraft email' : 'Draft email')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->requiresConfirmation(fn (Company $record) => filled($record->outreach_email))
                ->modalDescription('This replaces the current draft.')
                ->action(function (Company $record) {
                    try {
                        app(OutreachWriter::class)->write($record);
                        Notification::make()->title('Email drafted')->success()->send();
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->title('Claude request failed')->body($e->getMessage())->danger()->send();
                    }
                }),

            // Opens the draft in my own mail app. Sending stays manual, one company at a time.
            Action::make('openInMail')
                ->label('Open in mail app')
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('gray')
                ->visible(fn (Company $record) => filled($record->contact_email) && filled($record->outreach_email))
                ->url(fn (Company $record) => $record->mailtoUrl()),

            ActionGroup::make([
                $this->statusAction('markEmailed', 'Mark emailed', OutreachStatus::Emailed, Heroicon::OutlinedPaperAirplane),
                $this->statusAction('markFollowedUp', 'Mark followed up', OutreachStatus::FollowedUp, Heroicon::OutlinedArrowPath)
                    ->after(fn (Company $record) => $record->update(['follow_up_on' => today()->addDays(Company::FOLLOW_UP_AFTER_DAYS)])),
                $this->statusAction('markReplied', 'They replied', OutreachStatus::Replied, Heroicon::OutlinedChatBubbleLeftRight),
                $this->statusAction('markNotNow', 'Not hiring now', OutreachStatus::NotNow, Heroicon::OutlinedClock),
                $this->statusAction('markSkipped', 'Skip', OutreachStatus::Skipped, Heroicon::OutlinedForward),
            ])
                ->label('Status')
                ->icon(Heroicon::OutlinedFlag)
                ->button()
                ->color('gray'),

            EditAction::make(),
        ];
    }

    private function statusAction(string $name, string $label, OutreachStatus $status, Heroicon $icon): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->hidden(fn (Company $record): bool => $record->outreach_status === $status)
            ->action(fn (Company $record) => $record->update(['outreach_status' => $status]));
    }
}
