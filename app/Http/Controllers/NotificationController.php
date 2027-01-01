<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The list behind the topbar bell. Every staff member reads only their own
 * notifications; nothing here takes a capability beyond being signed in.
 */
class NotificationController extends Controller
{
    private const LIMIT = 20;

    /**
     * Where a tap should take you, by notification type.
     *
     * @var array<string, string>
     */
    private const URLS = [
        'integration_failing' => '/app/system',
        'order_voided' => '/app/orders',
        'staff_account_locked' => '/manager/overview',
        'payment_disputed' => '/app/reports',
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $items = $user->notifications()
            ->latest()
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (DatabaseNotification $notification): array => $this->present($notification))
            ->values()
            ->all();

        return response()->json([
            'notifications' => $items,
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $this->user($request)
            ->notifications()
            ->whereKey($notification)
            ->firstOrFail()
            ->markAsRead();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    /**
     * @return array{id: string, type: string, title: string, message: string, url: string|null, read: bool, created_at: string|null}
     */
    private function present(DatabaseNotification $notification): array
    {
        /** @var array<string, mixed> $data */
        $data = (array) $notification->data;
        $type = (string) ($data['type'] ?? 'notice');

        return [
            'id' => (string) $notification->id,
            'type' => $type,
            'title' => isset(self::URLS[$type])
                ? __("staff.bell.titles.{$type}")
                : (string) ($data['title'] ?? __('staff.bell.titles.notice')),
            'message' => $this->message($type, $data),
            'url' => self::URLS[$type] ?? null,
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }

    /**
     * Worded when it is read, in the reader's language, from the facts the
     * notification stored. A type this does not know keeps its stored text.
     *
     * @param  array<string, mixed>  $data
     */
    private function message(string $type, array $data): string
    {
        $fact = fn (string $key): string => (string) ($data[$key] ?? '');

        return match ($type) {
            'integration_failing' => $fact('health') === 'unknown'
                ? __('staff.bell.messages.integration_silent', ['name' => $fact('name')])
                : __('staff.bell.messages.integration_failing', [
                    'name' => $fact('name'),
                    'detail' => $data['detail'] ?? __('staff.bell.messages.no_detail'),
                ]),
            'order_voided' => __('staff.bell.messages.order_voided', ['code' => $fact('order_code')]),
            'staff_account_locked' => __('staff.bell.messages.staff_account_locked', ['name' => $fact('user_name')]),
            'payment_disputed' => __('staff.bell.messages.payment_disputed', [
                'code' => $fact('order_code'),
                'reason' => str_replace('_', ' ', $fact('reason')),
            ]),
            default => $fact('message'),
        };
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
