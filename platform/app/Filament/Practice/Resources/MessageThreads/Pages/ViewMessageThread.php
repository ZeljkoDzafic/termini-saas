<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\MessageThreads\Pages;

use App\Domain\Messaging\MessageThreadService;
use App\Filament\Practice\Resources\MessageThreads\MessageThreadResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\MessageTemplate;
use App\Models\MessageThread;
use App\Models\Organization;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use InvalidArgumentException;

class ViewMessageThread extends ViewRecord
{
    protected static string $resource = MessageThreadResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Otvaranje razgovora oznacava dolazne poruke procitanim.
        $thread = $this->getRecord();

        if ($thread instanceof MessageThread) {
            app(MessageThreadService::class)->markRead($thread);
        }
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(fn (MessageThread $record): string => $record->subject ?? PracticeLang::t('growth.messaging.label'))->schema([
                View::make('filament.practice.message-thread')->viewData(fn (MessageThread $record): array => ['messages' => $record->messages()->get()]),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')
                ->label(PracticeLang::t('growth.messaging.reply'))
                ->icon('heroicon-o-paper-airplane')
                ->authorize('view')
                ->schema([
                    Select::make('template')->label(PracticeLang::t('growth.messaging.template'))->live()
                        ->options(fn (): array => MessageTemplate::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $template = $state !== null ? MessageTemplate::query()->find($state) : null;

                            if ($template instanceof MessageTemplate) {
                                $name = Organization::query()->find($template->organization_id);
                                $set('body', str_replace(':practice', trim((string) ($name->public_name ?? '')), $template->body));
                            }
                        }),
                    Textarea::make('body')->label(PracticeLang::t('growth.messaging.body'))->required()->rows(5)->maxLength(MessageThreadService::MAX_LENGTH),
                ])
                ->action(function (array $data): void {
                    $thread = $this->getRecord();

                    if (! $thread instanceof MessageThread) {
                        return;
                    }

                    try {
                        $message = app(MessageThreadService::class)->staffReply($thread, is_string($data['body'] ?? null) ? $data['body'] : '', auth()->id() !== null ? (string) auth()->id() : null);
                    } catch (InvalidArgumentException) {
                        return;
                    }

                    $notification = Notification::make()->title(PracticeLang::t($message->notified ? 'growth.messaging.sent_notice' : 'growth.messaging.saved_not_delivered'));
                    ($message->notified ? $notification->success() : $notification->warning())->send();
                }),
            Action::make('close')
                ->label(PracticeLang::t('growth.messaging.close'))
                ->icon('heroicon-o-check')
                ->color('gray')
                ->authorize('update')
                ->visible(fn (): bool => $this->getRecord() instanceof MessageThread && $this->getRecord()->isOpen())
                ->action(function (): void {
                    $thread = $this->getRecord();

                    if ($thread instanceof MessageThread) {
                        app(MessageThreadService::class)->close($thread);
                    }
                }),
        ];
    }
}
