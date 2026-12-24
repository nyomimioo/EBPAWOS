@extends('layouts.app')

@section('title', $dashboard['title'].' | EBPAWOS')
@section('page-heading', $dashboard['title'])
@section('page-description', $dashboard['description'])

@section('content')
    @php
        $monthlyMaximum = max((int) collect($monthlyTrend)->max('total'), 1);
        $statusMaximum = max((int) collect($statusBreakdown)->max('total'), 1);
    @endphp

    <div class="space-y-5">
        <section class="flex flex-col justify-between gap-4 rounded-xl border border-blue-100 bg-gradient-to-r from-blue-50 via-white to-white px-5 py-4 shadow-sm sm:flex-row sm:items-center">
            <div>
                <p class="inline-flex rounded-full bg-blue-100 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-[0.16em] text-blue-800">
                    {{ $selectedRole->role_name }}
                </p>
                <h2 class="mt-1 text-xl font-bold text-[#142D4E]">
                    {{ $dashboard['title'] }}
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $dashboard['description'] }}
                </p>
            </div>

            <div class="flex shrink-0 flex-wrap items-center justify-end gap-2">
                <div class="rounded-lg border border-blue-100 bg-white/80 px-3 py-2">
                    <p class="text-[9px] font-semibold uppercase tracking-wider text-slate-500">Today</p>
                    <p class="mt-0.5 text-xs font-semibold text-[#142D4E]">{{ now()->format('d M Y') }}</p>
                </div>
                @if ($canSubmitRequest)
                    <a href="{{ route('requests.create') }}"
                       class="inline-flex items-center rounded-lg bg-[#285CA3] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#142D4E] focus:outline-none focus:ring-2 focus:ring-[#285CA3] focus:ring-offset-2">
                        Start a request
                    </a>
                @endif
                @if($canRegisterEmployees)
                    <a href="{{ route('employee-registrations.create') }}"
                       class="inline-flex items-center rounded-lg bg-[#285CA3] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#142D4E]">
                        Register Employee
                    </a>
                @endif
                @if($canReviewEmployeeRegistrations)
                    <a href="{{ route('employee-registrations.review') }}"
                       class="inline-flex items-center rounded-lg bg-[#285CA3] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#142D4E]">
                        Review Registrations
                    </a>
                @endif
                @if($selectedRole->role_name === 'Department Manager' && auth()->user()->hasPermission('officer-acting-assignments.manage'))
                    <a href="{{ route('department-hr-work-allocations.primary') }}"
                       class="inline-flex items-center rounded-lg border border-[#285CA3] px-4 py-2.5 text-sm font-semibold text-[#285CA3] transition hover:bg-blue-50">
                        Primary Officer Assignments
                    </a>
                @endif
            </div>
        </section>

        @if(!in_array($selectedRole->role_name, ['Department Manager', 'HR Officer'], true))
            @php
                $dashboardActiveFilters = array_filter([
                    !empty($filters['date_from']) ? 'From: '.$filters['date_from'] : null,
                    !empty($filters['date_to']) ? 'To: '.$filters['date_to'] : null,
                    !empty($filters['department_id'])
                        ? 'Department: '.($filterOptions['departments']->firstWhere('id', (int) $filters['department_id'])?->department_name ?? '')
                        : null,
                    !empty($filters['request_type_id'])
                        ? 'Request type: '.($filterOptions['requestTypes']->firstWhere('id', (int) $filters['request_type_id'])?->type_name ?? '')
                        : null,
                    !empty($filters['status_id'])
                        ? 'Status: '.($filterOptions['statuses']->firstWhere('id', (int) $filters['status_id'])?->label ?? '')
                        : null,
                ]);
            @endphp

            <x-filters.form action="{{ route('dashboard') }}" class="space-y-3">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-[#142D4E]">Dashboard filters</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Filters narrow the data already authorized for your selected role.</p>
                    </div>
                    <x-filters.reset
                        href="{{ route('dashboard') }}"
                        :active="count($dashboardActiveFilters) > 0">Clear filters</x-filters.reset>
                </div>

                <div class="flex flex-col gap-3 lg:flex-row lg:flex-wrap">
                    <x-filters.date-range
                        :from="$filters['date_from'] ?? ''"
                        :to="$filters['date_to'] ?? ''" />

                    @if ($filterOptions['showDepartment'])
                        <x-filters.select
                            name="department_id"
                            label="Authorized Department"
                            all-label="All Authorized Departments"
                            option-label="department_name"
                            :options="$filterOptions['departments']"
                            :value="$filters['department_id'] ?? ''" />
                    @endif

                    @if ($filterOptions['requestTypes']->isNotEmpty())
                        <x-filters.select
                            name="request_type_id"
                            label="Request Type"
                            all-label="All Authorized Types"
                            option-label="type_name"
                            :options="$filterOptions['requestTypes']"
                            :value="$filters['request_type_id'] ?? ''" />
                    @endif

                    @if ($filterOptions['statuses']->isNotEmpty())
                        <x-filters.select
                            name="status_id"
                            label="Request Status"
                            all-label="All Authorized Statuses"
                            :options="$filterOptions['statuses']"
                            :value="$filters['status_id'] ?? ''" />
                    @endif
                    <x-filters.apply>Apply Filters</x-filters.apply>
                </div>
                <x-filters.active :filters="$dashboardActiveFilters" />
            </x-filters.form>
        @endif

        <section aria-label="Dashboard summary">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($cards as $card)
                    <article class="rounded-xl border border-slate-200 border-t-4 border-t-[#285CA3] bg-white px-4 py-3 shadow-sm">
                        <p class="text-xs font-medium text-slate-500">{{ $card['label'] }}</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-[#142D4E]">{{ number_format($card['value']) }}</p>
                        <p class="mt-1 text-[11px] text-slate-400">{{ $card['description'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        @if ($showSystemData)
            <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="mb-3">
                        <h3 class="text-sm font-bold text-[#142D4E]">Workflow publication status</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Published workflows and version lifecycle.</p>
                    </div>
                    <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="rounded-lg bg-[#F5F7FA] p-3">
                            <dt class="text-xs text-slate-500">Published workflows</dt>
                            <dd class="mt-1 text-lg font-bold text-[#142D4E]">{{ number_format($workflowSummary['published_workflows']) }}</dd>
                        </div>
                        <div class="rounded-lg bg-[#F5F7FA] p-3">
                            <dt class="text-xs text-slate-500">Draft versions</dt>
                            <dd class="mt-1 text-lg font-bold text-[#142D4E]">{{ number_format($workflowSummary['draft_versions']) }}</dd>
                        </div>
                        <div class="rounded-lg bg-[#F5F7FA] p-3">
                            <dt class="text-xs text-slate-500">Superseded versions</dt>
                            <dd class="mt-1 text-lg font-bold text-[#142D4E]">{{ number_format($workflowSummary['superseded_versions']) }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="mb-3">
                        <h3 class="text-sm font-bold text-[#142D4E]">Department Manager assignments</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Current active primary and Acting assignments.</p>
                    </div>
                    <dl class="grid grid-cols-2 gap-3">
                        <div class="rounded-lg bg-[#F5F7FA] p-3">
                            <dt class="text-xs text-slate-500">Primary</dt>
                            <dd class="mt-1 text-lg font-bold text-[#142D4E]">{{ number_format($managerAssignmentSummary['primary']) }}</dd>
                        </div>
                        <div class="rounded-lg bg-[#F5F7FA] p-3">
                            <dt class="text-xs text-slate-500">Acting</dt>
                            <dd class="mt-1 text-lg font-bold text-[#142D4E]">{{ number_format($managerAssignmentSummary['acting']) }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-[#142D4E]">System activity overview</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Audit events in the selected period.</p>
                    </div>
                    <p class="text-xl font-bold tabular-nums text-[#142D4E]">{{ number_format($systemActivity['events_in_period']) }}</p>
                </div>
            </section>
        @endif

        @if ($showRequestData)
            <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="mb-4">
                        <h3 class="text-sm font-bold text-[#142D4E]">Monthly request trend</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Submitted requests within your authorized scope.</p>
                    </div>
                    @forelse ($monthlyTrend as $point)
                        <div class="mb-3 grid grid-cols-[4.5rem_1fr_2rem] items-center gap-3 last:mb-0">
                            <span class="text-xs font-medium text-slate-500">{{ $point['period'] }}</span>
                            <div class="h-2.5 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-[#285CA3]" style="width: {{ max(3, (int) round($point['total'] / $monthlyMaximum * 100)) }}%"></div>
                            </div>
                            <span class="text-right text-xs font-semibold tabular-nums text-[#142D4E]">{{ $point['total'] }}</span>
                        </div>
                    @empty
                        <p class="rounded-lg bg-[#F5F7FA] px-3 py-5 text-center text-xs text-slate-500">No submitted requests in this period.</p>
                    @endforelse
                </section>

                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="mb-4">
                        <h3 class="text-sm font-bold text-[#142D4E]">Request status overview</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Counts reflect the current role and filter scope.</p>
                    </div>
                    @forelse ($statusBreakdown as $status)
                        <div class="mb-3 grid grid-cols-[minmax(7rem,1fr)_2fr_2rem] items-center gap-3 last:mb-0">
                            <span class="truncate text-xs font-medium text-slate-600">{{ $status['label'] }}</span>
                            <div class="h-2.5 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-[#8BAAD2]" style="width: {{ max(3, (int) round($status['total'] / $statusMaximum * 100)) }}%"></div>
                            </div>
                            <span class="text-right text-xs font-semibold tabular-nums text-[#142D4E]">{{ $status['total'] }}</span>
                        </div>
                    @empty
                        <p class="rounded-lg bg-[#F5F7FA] px-3 py-5 text-center text-xs text-slate-500">No requests match these filters.</p>
                    @endforelse
                </section>
            </div>

            @if ($requestTypeBreakdown !== [])
                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="mb-3">
                        <h3 class="text-sm font-bold text-[#142D4E]">Request categories</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Request types represented in your scoped data.</p>
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($requestTypeBreakdown as $type)
                            <div class="flex items-center justify-between gap-3 rounded-lg bg-[#F5F7FA] px-3 py-2.5">
                                <span class="truncate text-xs font-medium text-slate-600">{{ $type['label'] }}</span>
                                <span class="text-sm font-bold tabular-nums text-[#142D4E]">{{ number_format($type['total']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        @endif

        @if ($showOnboarding)
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="mb-3">
                    <h3 class="text-sm font-bold text-[#142D4E]">Employee onboarding overview</h3>
                    <p class="mt-0.5 text-xs text-slate-500">Employees and invitations within your HR responsibility scope.</p>
                </div>
                <dl class="grid grid-cols-2 gap-3 lg:grid-cols-5">
                    @foreach ([
                        'Employees' => 'total_employees',
                        'Active accounts' => 'active_accounts',
                        'Pending activation' => 'pending_activation',
                        'Invitations sent' => 'invitations_sent',
                        'Pending invitations' => 'pending_invitations',
                    ] as $label => $key)
                        <div class="rounded-lg bg-[#F5F7FA] p-3">
                            <dt class="text-xs text-slate-500">{{ $label }}</dt>
                            <dd class="mt-1 text-lg font-bold text-[#142D4E]">{{ number_format($onboarding[$key] ?? 0) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        @if ($showActingAssignments)
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="mb-3">
                    <h3 class="text-sm font-bold text-[#142D4E]">Acting Manager status</h3>
                    <p class="mt-0.5 text-xs text-slate-500">Current delegation associated with your account.</p>
                </div>
                @forelse ($actingAssignments as $assignment)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 py-3 first:border-t-0">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">{{ $assignment['status'] }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">{{ $assignment['department'] }}</p>
                        </div>
                        <p class="text-xs text-slate-500">
                            {{ $assignment['starts_at']?->format('d M Y') }} – {{ $assignment['ends_at']?->format('d M Y') }}
                        </p>
                    </div>
                @empty
                    <p class="rounded-lg bg-[#F5F7FA] px-3 py-4 text-xs text-slate-500">No current Acting Manager delegation is associated with your account.</p>
                @endforelse
            </section>
        @endif

        <div class="grid grid-cols-1 gap-4 {{ $showTaskData && $showNotifications ? 'xl:grid-cols-2' : '' }}">
            @if ($showTaskData)
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
                        <div>
                            <h3 class="text-sm font-bold text-[#142D4E]">Current approval tasks</h3>
                            <p class="mt-0.5 text-xs text-slate-500">Only tasks currently eligible for your selected role.</p>
                        </div>
                        @can('approvals.view')
                            <a href="{{ route('tasks.index') }}" class="shrink-0 text-xs font-semibold text-[#285CA3] hover:text-[#142D4E]">View tasks</a>
                        @endcan
                    </div>
                    @forelse ($recentTasks as $task)
                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 last:border-b-0">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-800">
                                    @can('approvals.view')
                                        <a href="{{ route('tasks.show', $task->id) }}" class="hover:text-[#285CA3]">{{ $task->task_title ?: $task->request?->title ?: 'Approval task' }}</a>
                                    @else
                                        {{ $task->task_title ?: $task->request?->title ?: 'Approval task' }}
                                    @endcan
                                </p>
                                <p class="mt-0.5 truncate text-xs text-slate-500">
                                    {{ $task->request?->reference_number ?: 'Request' }}
                                    @if ($task->request?->requestType)
                                        <span class="mx-1">·</span>{{ $task->request->requestType->type_name }}
                                    @endif
                                </p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-xs font-medium text-[#285CA3]">{{ $task->status?->label ?? 'Pending' }}</p>
                                <p class="mt-0.5 text-[10px] text-slate-400">
                                    {{ $task->due_date?->format('d M Y') ?: 'No due date' }}
                                </p>
                            </div>
                        </div>
                    @empty
                        <p class="px-4 py-6 text-center text-xs text-slate-500">No current approval tasks match these filters.</p>
                    @endforelse
                </section>
            @endif

            @if ($showNotifications)
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
                        <div>
                            <h3 class="text-sm font-bold text-[#142D4E]">My notifications</h3>
                            <p class="mt-0.5 text-xs text-slate-500">Notifications sent to your account.</p>
                        </div>
                        @can('notifications.view')
                            <a href="{{ route('notifications.index') }}" class="shrink-0 text-xs font-semibold text-[#285CA3] hover:text-[#142D4E]">View all</a>
                        @endcan
                    </div>
                    @forelse ($notifications as $notification)
                        <div class="border-b border-slate-100 px-4 py-3 last:border-b-0">
                            <div class="flex items-center justify-between gap-3">
                                <p class="text-sm font-semibold text-slate-800">{{ $notification->title }}</p>
                                @if (! $notification->read_at)
                                    <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-semibold text-[#285CA3]">New</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-slate-500">{{ $notification->message }}</p>
                            <p class="mt-1 text-[10px] text-slate-400">{{ $notification->created_at?->format('d M Y, h:i A') }}</p>
                        </div>
                    @empty
                        <p class="px-4 py-6 text-center text-xs text-slate-500">You have no notifications.</p>
                    @endforelse
                </section>
            @endif
        </div>

        @if ($showRequestData)
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-4 py-3">
                    <h3 class="text-sm font-bold text-[#142D4E]">Recent requests</h3>
                    <p class="mt-0.5 text-xs text-slate-500">Request records in your selected-role scope.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-left">
                        <thead class="bg-[#F5F7FA]">
                            <tr class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">
                                <th class="px-4 py-2.5">Reference</th>
                                <th class="px-4 py-2.5">Request</th>
                                <th class="px-4 py-2.5">Type</th>
                                <th class="px-4 py-2.5">Status</th>
                                <th class="px-4 py-2.5">Submitted</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($recentRequests as $requestItem)
                                <tr class="text-xs text-slate-600">
                                    <td class="whitespace-nowrap px-4 py-3 font-medium text-[#142D4E]">{{ $requestItem->reference_number ?: '—' }}</td>
                                    <td class="min-w-48 px-4 py-3 font-medium text-slate-800">
                                        @can('requests.view')
                                            <a href="{{ route('requests.show', $requestItem->id) }}" class="hover:text-[#285CA3]">{{ $requestItem->title }}</a>
                                        @else
                                            {{ $requestItem->title }}
                                        @endcan
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $requestItem->requestType?->type_name ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $requestItem->status?->label ?? 'Unknown' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $requestItem->submitted_at?->format('d M Y') ?? 'Draft' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-xs text-slate-500">No requests match these filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
                <div>
                    <h3 class="text-sm font-bold text-[#142D4E]">{{ $dashboard['activityTitle'] }}</h3>
                    <p class="mt-0.5 text-xs text-slate-500">Recent activity visible to your selected role.</p>
                </div>
                <span class="rounded-md bg-[#F5F7FA] px-2 py-1 text-[10px] font-medium text-slate-500">{{ $recentActivities->count() }} records</span>
            </div>
            @forelse ($recentActivities as $activity)
                <div class="flex gap-3 border-b border-slate-100 px-4 py-3 last:border-b-0">
                    <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#E8EFF8] text-[#285CA3]">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-slate-800">{{ \Illuminate\Support\Str::headline($activity->event_type) }}</p>
                        <p class="description-clamp mt-0.5 text-xs text-slate-500"
                           title="{{ $activity->description ?: 'No additional description.' }}">{{ $activity->description ?: 'No additional description.' }}</p>
                        <p class="mt-1 text-[10px] text-slate-400">
                            {{ $activity->performed_by_name ?: 'System' }}
                            <span class="mx-1">·</span>
                            {{ $activity->created_at?->format('d M Y, h:i A') ?? 'Date unavailable' }}
                            @if ($showRequestData && isset($activity->workflowInstance?->request_id) && auth()->user()->hasPermission('requests.view'))
                                <span class="mx-1">·</span>
                                <a href="{{ route('requests.show', $activity->workflowInstance->request_id) }}" class="font-semibold text-[#285CA3] hover:text-[#142D4E]">View request</a>
                            @endif
                        </p>
                    </div>
                </div>
            @empty
                <p class="px-5 py-7 text-center text-xs text-slate-500">No recent activity in this period.</p>
            @endforelse
        </section>
    </div>
@endsection
