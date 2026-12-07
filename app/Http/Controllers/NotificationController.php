<?php

namespace App\Http\Controllers;

use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The bell: reminders sent to you, newest first.
 */
class NotificationController extends Controller
{
    public function index(): View
    {
        $me = CurrentUser::get();

        return view('notifications.index', [
            'notifications' => $me->notifications()->paginate(30),
            'unread' => $me->unreadNotifications()->count(),
        ]);
    }

    /**
     * Marks one as read and goes to what it is about.
     */
    public function open(string $notification): RedirectResponse
    {
        $found = CurrentUser::get()->notifications()->findOrFail($notification);
        $found->markAsRead();

        $url = (string) ($found->data['url'] ?? '');

        return str_starts_with($url, '/') && ! str_starts_with($url, '//')
            ? redirect($url)
            : redirect()->route('notifications.index');
    }

    public function readAll(): RedirectResponse
    {
        CurrentUser::get()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('notifications.index')->with('status', 'All marked as read.');
    }
}
