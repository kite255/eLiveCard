<?php

namespace App\Filament\Support;

use App\Models\Event;
use App\Services\ScheduledEventSmsService;
use App\Services\ScheduledSmsTestService;
use App\Support\SmsSegmentEstimate;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

final class ScheduledSmsTestFields
{
    public static function make(Event $event): Section
    {
        return Section::make('Test SMS')
            ->description('Optional. Uses sample guest details and non-working invitation links. No campaign recipient will be updated.')
            ->collapsed()
            ->schema([
                TextInput::make('test_phone')->label('Test mobile number')
                    ->tel()->maxLength(25)->live(onBlur: true)->dehydrated(false),
                Placeholder::make('test_preview')->label('Test message preview')
                    ->content(function (Get $get) use ($event): string {
                        abort_unless(config('scheduled_sms.enabled', false) && auth()->user(), 403);
                        app(ScheduledEventSmsService::class)->authorize(auth()->user(), $event);
                        if (blank($get('message'))) {
                            return 'Enter the message above.';
                        }
                        $body = app(ScheduledSmsTestService::class)->preview($event, (string) $get('message'), (string) $get('test_phone'));
                        return $body."\n\nEstimated segments: ".SmsSegmentEstimate::count($body);
                    }),
                Checkbox::make('test_confirmed')
                    ->label('Send a test to this number; normal SMS charges may apply.')
                    ->live()->dehydrated(false),
                Actions::make([
                    Actions\Action::make('sendTestSms')
                        ->label('Send Test SMS')->icon('heroicon-o-paper-airplane')
                        ->disabled(fn (Get $get): bool => blank($get('test_phone')) || blank($get('message')) || ! $get('test_confirmed'))
                        ->action(function (Get $get, Set $set) use ($event): void {
                            abort_unless(auth()->user(), 403);
                            try {
                                $status = app(ScheduledSmsTestService::class)->send(
                                    auth()->user(), $event, (string) $get('message'),
                                    (string) $get('test_phone'), (bool) $get('test_confirmed'),
                                );
                                $set('test_confirmed', false);
                                $notification = Notification::make()->title(match ($status) {
                                    'submitted' => 'Test SMS submitted',
                                    'logged' => 'Test SMS logged only',
                                    default => 'Test SMS requires review',
                                })->body(match ($status) {
                                    'submitted' => 'Accepted by the provider. Delivery is not confirmed.',
                                    'logged' => 'The log driver is active. No real SMS was sent.',
                                    default => 'Submission could not be confirmed. Check audit history before retrying.',
                                });
                                ($status === 'review_required' ? $notification->warning() : $notification->success())->send();
                            } catch (ValidationException $exception) {
                                Notification::make()->warning()->title('Test SMS not sent')
                                    ->body($exception->validator->errors()->first())->send();
                            }
                        }),
                ]),
            ]);
    }
}
