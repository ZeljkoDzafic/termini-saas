<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\BookingLinks\Tables;

use App\Domain\BookingChannels\BookingLinkService;
use App\Domain\BookingChannels\BookingQrRenderer;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\BookingLink;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class BookingLinksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['location', 'service'])->withCount('appointments'))
            ->columns([
                TextColumn::make('label')->label(PracticeLang::t('growth.links.fields.label'))->searchable()->weight('medium')
                    ->description(fn (BookingLink $r): string => ($r->location->name ?? '').($r->service !== null ? ' · '.$r->service->name : '')),
                TextColumn::make('code')->label(PracticeLang::t('growth.links.fields.short_url'))
                    ->formatStateUsing(fn (BookingLink $r): string => BookingLinkService::shortUrl($r))->copyable()->copyableState(fn (BookingLink $r): string => BookingLinkService::shortUrl($r)),
                TextColumn::make('utm_source')->label(PracticeLang::t('growth.links.fields.utm_source'))->placeholder('—')->toggleable(),
                TextColumn::make('click_count')->label(PracticeLang::t('growth.links.fields.clicks'))->sortable(),
                TextColumn::make('appointments_count')->label(PracticeLang::t('growth.links.fields.bookings'))->sortable(),
                TextColumn::make('last_clicked_at')->label(PracticeLang::t('growth.links.fields.last_click'))->dateTime('d.m.Y. H:i')->placeholder('—')->toggleable(),
                IconColumn::make('active')->label(PracticeLang::t('growth.links.fields.active'))->boolean(),
            ])
            ->recordActions([
                self::qr(),
                EditAction::make(),
            ]);
    }

    public static function qr(): Action
    {
        return Action::make('qr')
            ->label(PracticeLang::t('growth.links.actions.qr'))
            ->icon('heroicon-o-qr-code')
            ->color('gray')
            ->modalHeading(PracticeLang::t('growth.links.qr.heading'))
            ->modalDescription(PracticeLang::t('growth.links.qr.hint'))
            ->modalSubmitActionLabel(PracticeLang::t('growth.links.actions.qr_download'))
            ->modalCancelActionLabel(PracticeLang::t('growth.links.actions.qr_close'))
            ->modalContent(fn (BookingLink $record) => view('filament.practice.booking-link-qr', [
                'url' => BookingLinkService::shortUrl($record),
                'svg' => app(BookingQrRenderer::class)->svg(BookingLinkService::shortUrl($record)),
            ]))
            ->action(function (BookingLink $record): StreamedResponse {
                $svg = app(BookingQrRenderer::class)->svg(BookingLinkService::shortUrl($record), xmlHeader: true) ?? '';

                return response()->streamDownload(function () use ($svg): void {
                    echo $svg;
                }, 'qr-'.$record->code.'.svg', ['Content-Type' => 'image/svg+xml']);
            });
    }
}
