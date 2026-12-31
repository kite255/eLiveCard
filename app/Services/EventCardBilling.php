<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventCardOrder;
use App\Models\EventCardPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class EventCardBilling
{
    public static function canManage(?User $actor): bool
    {
        return (bool) ($actor?->is_active && $actor->isSuperAdmin());
    }

    public static function amounts(array $data): array
    {
        $v = Validator::make($data, [
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'pricing_mode' => ['required', 'in:per_card,package'],
            'unit_price' => ['required_if:pricing_mode,per_card', 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'package_price' => ['required_if:pricing_mode,package', 'nullable', 'integer', 'min:0', 'max:1000000000000'],
            'discount' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
        ])->validate();

        $quantity = (int) $v['quantity'];
        $perCard = $v['pricing_mode'] === 'per_card';
        $unit = $perCard ? (int) $v['unit_price'] : 0;
        $package = $perCard ? 0 : (int) $v['package_price'];
        $gross = $perCard ? $quantity * $unit : $package;
        $discount = (int) ($v['discount'] ?? 0);
        if ($gross > 1000000000000 || $discount > $gross) {
            throw ValidationException::withMessages(['discount' => 'The order total exceeds the supported limit or the discount exceeds the order amount.']);
        }

        return [
            'quantity' => $quantity, 'pricing_mode' => $v['pricing_mode'], 'unit_price' => $unit,
            'package_price' => $package, 'discount' => $discount, 'agreed_amount' => $gross - $discount,
        ];
    }

    public function saveOrder(User $actor, Event $event, array $data, bool $creating = false): EventCardOrder
    {
        $this->authorize($actor);
        $values = self::amounts($data);

        return DB::transaction(function () use ($actor, $event, $values, $creating): EventCardOrder {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $order = EventCardOrder::query()->where('event_id', $event->id)->lockForUpdate()->first();
            if ($creating && $order) {
                throw ValidationException::withMessages(['event_id' => 'This event already has a card order.']);
            }

            $before = $order?->only(array_keys($values));
            if (! $order) {
                $order = EventCardOrder::create($values + ['event_id' => $event->id, 'created_by' => $actor->id]);
            } elseif ($before !== $values) {
                $order->update($values);
            }

            if ($before !== $values) {
                DB::table('event_card_order_changes')->insert([
                    'event_card_order_id' => $order->id, 'actor_id' => $actor->id,
                    'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
                    'after' => json_encode($values, JSON_THROW_ON_ERROR), 'created_at' => now(),
                ]);
            }

            return $order;
        });
    }

    public static function canRecordPayment(?User $actor, EventCardOrder $order): bool
    {
        if (self::canManage($actor)) {
            return true;
        }

        return config('restricted_staff.enabled') && $actor !== null
            && app(ScopedFeaturePermissionService::class)->allows($actor, 'event', (int) $order->event_id, 'billing.payments.record');
    }

    public function recordPayment(User $actor, EventCardOrder $order, array $data): EventCardPayment
    {
        abort_unless(self::canRecordPayment($actor->fresh(), $order), 403);
        $v = Validator::make($data, [
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'method' => ['required', 'in:cash,mobile_money,bank,other'],
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:150'],
            'request_key' => ['required', 'uuid'],
        ])->validate();

        return DB::transaction(function () use ($actor, $order, $v): EventCardPayment {
            $currentActor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $order = EventCardOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless(self::canRecordPayment($currentActor, $order), 403);
            $existing = EventCardPayment::query()->where('request_key', $v['request_key'])->first();
            if ($existing) {
                abort_unless((int) $existing->event_card_order_id === (int) $order->id
                    && $existing->amount === (int) $v['amount']
                    && $existing->method === $v['method']
                    && $existing->payment_date->toDateString() === $v['payment_date']
                    && $existing->reference === ($v['reference'] ?? null), 409);

                return $existing;
            }

            return $order->payments()->create($v + ['recorded_by' => $actor->id]);
        });
    }

    private function authorize(User $actor): void
    {
        abort_unless(self::canManage($actor->fresh()), 403);
    }
}
