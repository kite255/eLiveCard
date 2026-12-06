<?php

namespace App\Services;

use App\Models\Invitee;
use Illuminate\Database\Eloquent\Builder;

final class InviteeTableSearch
{
    public function apply(Builder $query, string $search): Builder
    {
        $search = trim(preg_replace('/\s+/', ' ', $search) ?? '');

        if ($search === '') {
            return $query;
        }

        $lowerSearch = mb_strtolower($search);
        $likeSearch = '%'.$this->escapeLikeValue($lowerSearch).'%';

        $phoneDigits = preg_replace('/\D+/', '', $search) ?? '';
        $phoneCandidates = $this->phoneSearchCandidates($phoneDigits);

        $serialCompact = strtoupper(
            preg_replace('/[^A-Za-z0-9]+/', '', $search) ?? ''
        );
        $serialCandidates = $this->serialSearchCandidates($serialCompact);

        $statusCandidates = $this->statusSearchCandidates($lowerSearch);

        return $query->where(function (Builder $query) use (
            $likeSearch,
            $phoneCandidates,
            $serialCandidates,
            $statusCandidates,
        ): void {
            $query
                ->whereRaw("LOWER(COALESCE(name, '')) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereRaw("LOWER(COALESCE(email, '')) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereRaw("LOWER(COALESCE(category, '')) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereRaw("LOWER(COALESCE(table_number, '')) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereRaw("LOWER(COALESCE(short_code, '')) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereHas('cardType', function (Builder $cardTypeQuery) use ($likeSearch): void {
                    $cardTypeQuery->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$likeSearch]);
                });

            foreach ($phoneCandidates as $phoneCandidate) {
                $query->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ? ESCAPE '!'", ['%'.$phoneCandidate.'%']);
            }

            foreach ($serialCandidates as $serialCandidate) {
                $query->orWhere('serial_number', 'like', '%'.$serialCandidate.'%');
            }

            foreach ($statusCandidates as $column => $values) {
                if (! empty($values)) {
                    $query->orWhereIn($column, $values);
                }
            }
        });
    }

    protected function escapeLikeValue(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    protected function phoneSearchCandidates(string $digits): array
    {
        if ($digits === '') {
            return [];
        }

        $candidates = [$digits];

        if (str_starts_with($digits, '00')) {
            $candidates[] = substr($digits, 2);
        }

        if (str_starts_with($digits, '0') && strlen($digits) >= 10) {
            $local = substr($digits, 1);
            $candidates[] = $local;
            $candidates[] = '255'.$local;
        }

        if (strlen($digits) === 9 && preg_match('/^[67]/', $digits)) {
            $candidates[] = '255'.$digits;
            $candidates[] = '0'.$digits;
        }

        if (str_starts_with($digits, '255') && strlen($digits) >= 12) {
            $local = substr($digits, 3);
            $candidates[] = $local;
            $candidates[] = '0'.$local;
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    protected function serialSearchCandidates(string $serialCompact): array
    {
        if ($serialCompact === '') {
            return [];
        }

        $candidates = [$serialCompact];

        if (preg_match('/^\d{6}$/', $serialCompact)) {
            $candidates[] = 'ELV-'.$serialCompact;
            $candidates[] = 'ELV'.$serialCompact;
        }

        if (preg_match('/^ELV(\d{6})$/', $serialCompact, $matches)) {
            $candidates[] = $matches[1];
            $candidates[] = 'ELV-'.$matches[1];
        }

        return array_values(array_unique($candidates));
    }

    protected function statusSearchCandidates(string $search): array
    {
        $search = str_replace(['-', '_'], ' ', $search);

        $matches = [
            'rsvp_status' => [],
            'card_status' => [],
            'sms_status' => [],
            'whatsapp_status' => [],
        ];

        $map = [
            'pending' => [
                'rsvp_status' => [Invitee::RSVP_PENDING],
                'card_status' => [Invitee::CARD_STATUS_PENDING],
                'sms_status' => [Invitee::SMS_STATUS_PENDING],
                'whatsapp_status' => ['sending'],
            ],
            'attending' => [
                'rsvp_status' => [Invitee::RSVP_ATTENDING],
            ],
            'not attending' => [
                'rsvp_status' => [Invitee::RSVP_NOT_ATTENDING],
            ],
            'maybe' => [
                'rsvp_status' => [Invitee::RSVP_MAYBE],
            ],
            'active' => [
                'card_status' => [Invitee::CARD_STATUS_ACTIVE],
            ],
            'cancelled' => [
                'card_status' => [Invitee::CARD_STATUS_CANCELLED],
            ],
            'canceled' => [
                'card_status' => [Invitee::CARD_STATUS_CANCELLED],
            ],
            'blocked' => [
                'card_status' => [Invitee::CARD_STATUS_BLOCKED],
            ],
            'used' => [
                'card_status' => [Invitee::CARD_STATUS_USED],
            ],
            'not sent' => [
                'sms_status' => [Invitee::SMS_STATUS_NOT_SENT],
                'whatsapp_status' => ['not_sent'],
            ],
            'sent' => [
                'sms_status' => [Invitee::SMS_STATUS_SENT],
                'whatsapp_status' => ['sent'],
            ],
            'delivered' => [
                'sms_status' => [Invitee::SMS_STATUS_DELIVERED],
                'whatsapp_status' => ['delivered'],
            ],
            'read' => [
                'whatsapp_status' => ['read'],
            ],
            'failed' => [
                'sms_status' => [Invitee::SMS_STATUS_FAILED],
                'whatsapp_status' => ['failed'],
            ],
            'sending' => [
                'whatsapp_status' => ['sending'],
            ],
            'submitted' => [
                'whatsapp_status' => ['submitted'],
            ],
        ];

        foreach ($map as $keyword => $groups) {
            if ($search !== $keyword) {
                continue;
            }

            foreach ($groups as $column => $values) {
                $matches[$column] = array_merge($matches[$column], $values);
            }
        }

        foreach ($matches as $column => $values) {
            $matches[$column] = array_values(array_unique($values));
        }

        return $matches;
    }
}
