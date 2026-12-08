
@extends('admin.layout')

@section('title', 'Activity Logs')
@section('breadcrumb', 'Activity Logs')

@section('content')

<section class="va-page-heading">

    <span class="va-eyebrow">WORKSPACE SECURITY</span>

    <h1>Activity logs.</h1>

    <p>Monitor sensitive administrator management operations.</p>

</section>

<section class="va-panel">

    <div class="va-panel-heading">
        <div>
            <h2>Recent activity</h2>
            <p>Recorded team management and permission changes.</p>
        </div>
        <i data-lucide="history"></i>
    </div>

    <div class="va-team-table-wrap">

        <table class="va-team-table">

            <thead>
                <tr>
                    <th>Administrator</th>
                    <th>Action</th>
                    <th>Target</th>
                    <th>IP address</th>
                    <th>Date</th>
                </tr>
            </thead>

            <tbody>

                @forelse($logs as $log)

                    <tr>

                        <td>
                            {{ $log->actor?->name ?? 'Unavailable' }}
                        </td>

                        <td>
                            <strong>
                                {{ \Illuminate\Support\Str::headline($log->action) }}
                            </strong>

                            <small>{{ $log->description }}</small>
                        </td>

                        <td>
                            {{ $log->target?->name ?? ($log->metadata['email'] ?? '—') }}
                        </td>

                        <td>{{ $log->ip_address ?? '—' }}</td>

                        <td>
                            {{ $log->created_at->format('d M Y, H:i') }}
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="5">No activity recorded yet.</td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    <div class="va-team-pagination">
        {{ $logs->links() }}
    </div>

</section>

@endsection
