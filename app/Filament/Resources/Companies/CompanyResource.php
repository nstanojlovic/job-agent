<?php

namespace App\Filament\Resources\Companies;

use App\Enums\CareersBoard;
use App\Enums\CompanyType;
use App\Enums\OutreachStatus;
use App\Enums\RemotePolicy;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\JobListings\JobListingResource;
use App\Models\Company;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * iGaming and affiliate companies to approach directly, with or without an
 * opening. Companies with a careers board are checked by jobs:fetch every
 * morning, so "Open roles" shows whether to apply or send a speculative email.
 */
class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $navigationLabel = 'Companies';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 2;

    /** Follow-ups that are due today or overdue. */
    public static function getNavigationBadge(): ?string
    {
        $count = Company::followUpDue()->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Follow-ups due';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                SelectColumn::make('outreach_status')
                    ->label('Outreach')
                    ->options(OutreachStatus::class)
                    ->selectablePlaceholder(false),
                TextColumn::make('name')
                    ->label('Company')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (Company $record): ?string => $record->headquarters),
                TextColumn::make('type')
                    ->badge()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('remote_policy')
                    ->label('Remote')
                    ->badge()
                    ->toggleable(),
                TextColumn::make('board_open_jobs')
                    ->label('Open roles')
                    ->state(fn (Company $record): ?string => self::openRolesLabel($record))
                    ->badge()
                    ->color(fn (Company $record): string => self::openRolesColor($record))
                    ->tooltip(fn (Company $record): ?string => $record->board_error
                        ?? ($record->board_checked_at ? 'Checked '.$record->board_checked_at->diffForHumans() : null))
                    ->sortable(),
                TextColumn::make('careers_url')
                    ->label('Careers')
                    ->formatStateUsing(fn (): string => 'Open')
                    ->url(fn (Company $record): ?string => $record->careers_url ?: $record->website, shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->iconPosition('after')
                    ->color('primary')
                    ->placeholder('—'),
                TextColumn::make('contact_email')
                    ->label('Email')
                    ->copyable()
                    ->placeholder('Find one')
                    ->toggleable(),
                TextColumn::make('follow_up_on')
                    ->label('Follow up')
                    ->date('Y-m-d')
                    ->sortable()
                    ->placeholder('')
                    ->color(fn (?CarbonInterface $state): ?string => $state && $state->lte(today()) ? 'danger' : null)
                    ->toggleable(),
                TextColumn::make('notes')
                    ->state(fn (Company $record): ?string => $record->notes ?: $record->about)
                    ->wrap()
                    ->lineClamp(2)
                    ->tooltip(fn (Company $record): ?string => $record->notes ?: $record->about)
                    ->color('gray')
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->options(CompanyType::class)->multiple(),
                SelectFilter::make('remote_policy')->label('Remote')->options(RemotePolicy::class)->multiple(),
                SelectFilter::make('headquarters')
                    ->options(fn (): array => Company::query()
                        ->whereNotNull('headquarters')
                        ->distinct()
                        ->orderBy('headquarters')
                        ->pluck('headquarters', 'headquarters')
                        ->all())
                    ->multiple(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    self::statusAction('markEmailed', 'Mark emailed', OutreachStatus::Emailed, Heroicon::OutlinedPaperAirplane, 'primary'),
                    self::statusAction('markSkipped', 'Skip', OutreachStatus::Skipped, Heroicon::OutlinedForward, 'gray'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('skip')
                        ->label('Skip')
                        ->icon(Heroicon::OutlinedForward)
                        ->action(fn (Collection $records) => $records->each->update(['outreach_status' => OutreachStatus::Skipped])),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Company')
                    ->columnSpan(2)
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->hiddenLabel()->columnSpanFull()->weight('bold')->size('lg'),
                        TextEntry::make('type')->badge()->placeholder('—'),
                        TextEntry::make('headquarters')->label('HQ')->placeholder('—'),
                        TextEntry::make('remote_policy')->label('Remote')->badge(),
                        TextEntry::make('website')
                            ->url(fn (Company $record): ?string => $record->website, shouldOpenInNewTab: true)
                            ->placeholder('—'),
                        TextEntry::make('careers_url')
                            ->label('Careers page')
                            ->url(fn (Company $record): ?string => $record->careers_url, shouldOpenInNewTab: true)
                            ->limit(50)
                            ->placeholder('—'),
                        TextEntry::make('linkedin_url')
                            ->label('LinkedIn')
                            ->url(fn (Company $record): ?string => $record->linkedin_url, shouldOpenInNewTab: true)
                            ->limit(40)
                            ->placeholder('—'),
                        TextEntry::make('contact_email')->label('Email')->copyable()->placeholder('No email yet. Use Edit to add one.'),
                        TextEntry::make('about')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('notes')->label('My notes')->placeholder('—')->columnSpanFull(),
                    ]),
                Section::make('Outreach')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('outreach_status')->label('Status')->badge(),
                        TextEntry::make('contacted_on')->label('Emailed')->date('Y-m-d')->placeholder('—'),
                        TextEntry::make('follow_up_on')
                            ->label('Follow up on')
                            ->date('Y-m-d')
                            ->placeholder('—')
                            ->color(fn (?CarbonInterface $state): ?string => $state && $state->lte(today()) ? 'danger' : null),
                        TextEntry::make('board_open_jobs')
                            ->label('Open roles on their board')
                            ->state(fn (Company $record): ?string => self::openRolesLabel($record))
                            ->badge()
                            ->color(fn (Company $record): string => self::openRolesColor($record))
                            ->helperText(fn (Company $record): ?string => $record->board_error
                                ?? ($record->board_checked_at ? 'Checked '.$record->board_checked_at->diffForHumans().'. Relevant ones are in Jobs.' : null))
                            ->url(fn (Company $record): ?string => $record->board_open_jobs
                                ? JobListingResource::getUrl('index', ['search' => $record->name, 'tab' => 'all'])
                                : null),
                    ]),
                Section::make('Email draft')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('outreach_subject')->label('Subject')->copyable()->placeholder('—'),
                        TextEntry::make('outreach_email')
                            ->hiddenLabel()
                            ->placeholder('Use "Draft email" above to write one.')
                            ->copyable()
                            ->extraAttributes(['style' => 'white-space: pre-line']),
                    ]),
            ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Company')
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('name')->required()->unique(ignoreRecord: true)->maxLength(255),
                        Select::make('type')->options(CompanyType::class),
                        TextInput::make('headquarters')->label('HQ')->placeholder('Malta')->maxLength(255),
                        Select::make('remote_policy')->label('Remote')->options(RemotePolicy::class)->default(RemotePolicy::Unknown)->required(),
                        TextInput::make('website')->url()->maxLength(1024),
                        TextInput::make('careers_url')->label('Careers page')->url()->maxLength(1024),
                        TextInput::make('linkedin_url')->label('LinkedIn')->url()->maxLength(1024),
                        TextInput::make('contact_email')
                            ->label('Email')
                            ->email()
                            ->helperText('A careers@ or jobs@ address, or the hiring contact they publish.')
                            ->maxLength(255),
                        Select::make('careers_board')
                            ->label('Careers board')
                            ->options(CareersBoard::class)
                            ->live()
                            ->helperText('If their jobs are on one of these, new openings are picked up every morning.'),
                        TextInput::make('careers_board_slug')
                            ->label('Board slug')
                            ->requiredWith('careers_board')
                            ->helperText(function (Get $get): ?string {
                                $board = $get('careers_board');
                                $board = $board instanceof CareersBoard ? $board : CareersBoard::tryFrom((string) $board);

                                return $board ? 'From the board URL: '.$board->slugHint() : null;
                            })
                            ->maxLength(255),
                        Textarea::make('about')
                            ->helperText('What they do: brands, products, markets. Used for the email draft.')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Outreach')
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        Select::make('outreach_status')->label('Status')->options(OutreachStatus::class)->default(OutreachStatus::NotContacted)->required(),
                        DatePicker::make('contacted_on')->label('Emailed on'),
                        DatePicker::make('follow_up_on')->label('Follow up on'),
                        Textarea::make('notes')
                            ->label('My notes')
                            ->helperText('Who to address, people I know there, anything the email should mention.')
                            ->rows(3)
                            ->columnSpanFull(),
                        TextInput::make('outreach_subject')->label('Email subject')->maxLength(255)->columnSpanFull(),
                        Textarea::make('outreach_email')->label('Email draft')->rows(12)->columnSpanFull(),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'create' => CreateCompany::route('/create'),
            'view' => ViewCompany::route('/{record}'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }

    public static function openRolesLabel(Company $record): ?string
    {
        return match (true) {
            $record->board_error !== null => 'Board error',
            $record->board_open_jobs === null => null,
            $record->board_open_jobs === 0 => 'None',
            default => (string) $record->board_open_jobs,
        };
    }

    public static function openRolesColor(Company $record): string
    {
        return match (true) {
            $record->board_error !== null => 'danger',
            (bool) $record->board_open_jobs => 'success',
            default => 'gray',
        };
    }

    private static function statusAction(string $name, string $label, OutreachStatus $status, Heroicon $icon, string $color): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->hidden(fn (Company $record): bool => $record->outreach_status === $status)
            ->action(fn (Company $record) => $record->update(['outreach_status' => $status]));
    }
}
