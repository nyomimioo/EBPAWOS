 @extends('layouts.app')

 @section('title', 'Dashboard | EBPAWOS')
 @section('page-heading', 'Dashboard')
 @section('page-description', 'Organization overview and workflow operations.')

 @section('content')

 <div class="space-y-4">

     {{-- Welcome --}}
     <section class="flex flex-col justify-between gap-3 rounded-xl border border-slate-200 bg-white px-5 py-3 shadow-sm sm:flex-row sm:items-center">
         <div>
             <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">
                 System Administration
             </p>

             <h2 class="mt-1 text-lg font-bold text-[#142D4E]">
                 Welcome back, {{ $user->name }}
             </h2>

             <p class="mt-0.5 text-xs text-slate-500">
                 Manage your organization and monitor business workflows.
             </p>
         </div>

         <div class="shrink-0 rounded-lg bg-[#F5F7FA] px-3 py-2">
             <p class="text-[9px] font-semibold uppercase tracking-wider text-slate-500">
                 Today
             </p>
             <p class="mt-0.5 text-xs font-semibold text-[#142D4E]">
                 {{ now()->format('d M Y') }}
             </p>
         </div>
     </section>

     {{-- Organization Overview --}}
     <section>
         <div class="mb-2">
             <h3 class="text-sm font-bold text-[#142D4E]">
                 Organization Overview
             </h3>
             <p class="mt-0.5 text-[11px] text-slate-500">
                 Key operational statistics.
             </p>
         </div>

         @php
         $cards = [
         [
         'label' => 'Total Employees',
         'value' => $metrics['total_employees'],
         'description' => 'Registered employees',
         'icon' => 'users',
         ],
         [
         'label' => 'Active Employees',
         'value' => $metrics['active_employees'],
         'description' => 'Active accounts',
         'icon' => 'user-check',
         ],
         [
         'label' => 'Departments',
         'value' => $metrics['total_departments'],
         'description' => 'Organization units',
         'icon' => 'building',
         ],
         [
         'label' => 'Active Workflows',
         'value' => $metrics['active_workflows'],
         'description' => 'Published workflows',
         'icon' => 'workflow',
         ],
         [
         'label' => 'Pending Requests',
         'value' => $metrics['pending_requests'],
         'description' => 'Awaiting processing',
         'icon' => 'requests',
         ],
         ];
         @endphp

         <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">

             @foreach ($cards as $card)
             <article class="flex min-h-[82px] items-center gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2.5 shadow-sm transition hover:border-blue-200 hover:shadow-md">

                 {{-- Icon --}}
                 <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#E8EFF8] text-[#285CA3]">

                     @if ($card['icon'] === 'users')
                     <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                         <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2m16 0v-2a4 4 0 00-3-3.87M14 3.13a4 4 0 010 7.75M14 7a4 4 0 11-8 0 4 4 0 018 0z" />
                     </svg>

                     @elseif ($card['icon'] === 'user-check')
                     <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                         <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2m8-14a4 4 0 11-8 0 4 4 0 018 0zm5 5l2 2 4-4" />
                     </svg>

                     @elseif ($card['icon'] === 'building')
                     <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                         <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 21h18M5 21V7l8-4v18m6 0V11l-6-4M9 9v.01M9 12v.01M9 15v.01M9 18v.01M15 13v.01M15 16v.01M15 19v.01" />
                     </svg>

                     @elseif ($card['icon'] === 'workflow')
                     <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                         <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 4h4v4H6zM14 16h4v4h-4zM8 8v4a2 2 0 002 2h4m-2-2l2 2-2 2" />
                     </svg>

                     @else
                     <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                         <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01" />
                     </svg>
                     @endif

                 </div>

                 {{-- Metric --}}
                 <div class="min-w-0 flex-1">
                     <p class="truncate text-[11px] font-medium leading-tight text-slate-500">
                         {{ $card['label'] }}
                     </p>

                     <p class="mt-1 text-xl font-bold leading-none tabular-nums text-[#142D4E]">
                         {{ number_format($card['value']) }}
                     </p>

                     <p class="mt-1 truncate text-[10px] leading-tight text-slate-400">
                         {{ $card['description'] }}
                     </p>
                 </div>

             </article>
             @endforeach

         </div>
     </section>

     {{-- Recent Activity --}}
     <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">

         <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
             <div>
                 <h3 class="text-sm font-bold text-[#142D4E]">
                     Recent Activity
                 </h3>
                 <p class="mt-0.5 text-[11px] text-slate-500">
                     Latest recorded workflow events.
                 </p>
             </div>

             <span class="rounded-md bg-[#F5F7FA] px-2 py-1 text-[10px] font-medium text-slate-500">
                 {{ $recentActivities->count() }} Records
             </span>
         </div>

         @forelse ($recentActivities as $activity)
         <div class="flex gap-3 border-b border-slate-100 px-4 py-3 last:border-b-0">

             <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#E8EFF8] text-[#285CA3]">
                 <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                     <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                 </svg>
             </div>

             <div class="min-w-0 flex-1">
                 <p class="text-xs font-semibold text-slate-800">
                     {{ \Illuminate\Support\Str::headline($activity->event_type) }}
                 </p>

                 <p class="mt-0.5 break-words text-xs text-slate-500">
                     {{ $activity->description ?: 'No additional description.' }}
                 </p>

                 <p class="mt-1 text-[10px] text-slate-400">
                     {{ $activity->performed_by_name ?: 'System' }}
                     <span class="mx-1">·</span>
                     {{ $activity->created_at
                            ? \Illuminate\Support\Carbon::parse($activity->created_at)->format('d M Y, h:i A')
                            : 'Date unavailable' }}
                 </p>
             </div>

         </div>

         @empty
         <div class="px-5 py-7 text-center">
             <div class="mx-auto flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                 <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                     <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                 </svg>
             </div>

             <p class="mt-2 text-xs font-medium text-slate-600">
                 No recent activities
             </p>

             <p class="mt-1 text-[10px] text-slate-400">
                 Workflow events will appear here when recorded.
             </p>
         </div>
         @endforelse

     </section>

 </div>

 @endsection