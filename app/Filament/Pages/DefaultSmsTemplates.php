<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\MessageTemplate;
use App\Support\DefaultSmsTemplates as Defaults;
use App\Support\EliveMessagePlaceholders;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class DefaultSmsTemplates extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static ?string $navigationGroup = 'System Management';
    protected static string $view = 'filament.pages.default-sms-templates';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(collect(Defaults::ORIGINALS)->map(fn ($message, $type) => Defaults::global($type))->all());
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema(
            collect(Defaults::ORIGINALS)->map(function ($original, $type) {
                return Section::make(str($type)->headline()->toString())->schema([
                    Textarea::make($type)->label('Message')->required()->rows(8)->maxLength(2000)->live(onBlur: true)
                        ->helperText(EliveMessagePlaceholders::helperText())
                        ->rules([function () use ($type) {
                            return function ($attribute, $value, $fail) use ($type) {
                                preg_match_all('/#[A-Z_]+#/', $value, $matches);
                                if (array_diff($matches[0], EliveMessagePlaceholders::keys())) {
                                    $fail('Unknown message placeholder.');
                                }
                                $required = match ($type) {
                                    'invitation', 'attending_reminder', 'event_day_reminder' => ['#SERIAL_NUMBER#', '#PRIVATE_INVITATION_URL#'],
                                    'rsvp_pending_reminder' => ['#RSVP_URL#'],
                                    default => [],
                                };
                                foreach ($required as $token) {
                                    if (! str_contains($value, $token)) {
                                        $fail('Required placeholder: '.$token);
                                    }
                                }
                            };
                        }]),
                    Placeholder::make($type.'_preview')->label('Sample SMS preview')
                        ->content(fn (\Filament\Forms\Get $get) => new \Illuminate\Support\HtmlString(nl2br(e(\App\Support\SmsPreview::render((string) $get($type)))))),
                    Placeholder::make($type.'_length')->label('Estimated SMS usage')
                        ->content(fn (\Filament\Forms\Get $get) => \App\Support\SmsPreview::summary((string) $get($type))),
                    Actions::make([
                        Action::make('reset_'.$type)->label('Reset to original')->requiresConfirmation()
                            ->action(fn (\Filament\Forms\Set $set) => $set($type, $original)),
                    ]),
                ])->collapsible();
            })->values()->all()
        );
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();

        DB::transaction(function () use ($data) {
            foreach (Defaults::ORIGINALS as $type => $original) {
                $old = Defaults::global($type);
                if ($old === $data[$type]) {
                    continue;
                }
                $template = MessageTemplate::query()->sms()->active()->ofType($type)
                    ->whereNull('event_id')->latest('updated_at')->orderByDesc('id')->first();
                $template ??= new MessageTemplate([
                    'event_id' => null, 'channel' => 'sms', 'type' => $type,
                    'name' => str($type)->headline()->toString(), 'status' => 'active',
                ]);
                $template->content = $data[$type];
                $template->save();
                AuditLog::record('sms.default_template_updated', $template,
                    oldValues: ['content' => $old], newValues: ['content' => $data[$type]]);
            }
        });
        Notification::make()->title('Default SMS templates saved')->success()->send();
    }
}
