@extends('layouts.app')

@section('title', 'Reminders')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Reminders <x-icon name="bell" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Dates coming up that are yours to act on. Mentions are on the <a href="{{ route('dashboard') }}#mentions">home page</a>.</p>
        </div>
        @if ($unread > 0)
            <div class="page-head-actions">
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="btn">Mark all as read</button>
                </form>
            </div>
        @endif
    </div>

    @if ($notifications->isEmpty())
        <div class="empty-state">
            <x-icon name="bell" :size="28" />
            <p><strong>No reminders.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <tbody>
                    @foreach ($notifications as $notification)
                        <tr>
                            <td>
                                <a href="{{ route('notifications.open', $notification->id) }}">
                                    @if ($notification->read_at === null)<strong>{{ $notification->data['title'] ?? 'Reminder' }}</strong>@else{{ $notification->data['title'] ?? 'Reminder' }}@endif
                                </a>
                                @if (! empty($notification->data['detail']))<br><small class="muted">{{ $notification->data['detail'] }}</small>@endif
                            </td>
                            <td class="nowrap muted small">
                                @if ($notification->read_at === null)<span class="pill status-open">New</span>@endif
                                {{ $notification->created_at->diffForHumans() }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $notifications->links() }}
    @endif
@endsection
