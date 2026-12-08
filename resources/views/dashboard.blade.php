@php
    /*
     * Read only overview of the signed in user's own data. Every query is
     * scoped to the current user: miners through the relation, audit rows by
     * user_id, and miner names only from the user's own miners.
     */
    $user = auth()->user();
    $minerCount = $user->miners()->count();
    $poolChangeCount = \App\Models\AuditLog::query()->where('user_id', $user->id)->count();
    $recentChanges = \App\Models\AuditLog::query()
        ->where('user_id', $user->id)
        ->latest('created_at')
        ->latest('id')
        ->limit(5)
        ->get();
    $minerNames = $user->miners()
        ->whereIn('id', $recentChanges->pluck('miner_id'))
        ->pluck('name', 'id');
    $lastChange = $recentChanges->first();
@endphp

<x-layouts::app :title="__('Dashboard')">
    <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <span class="mm-eyebrow">{{ __('Overview') }}</span>
                <flux:heading size="xl" level="1" class="!text-[28px] !font-semibold">{{ __('Welcome back, :name', ['name' => $user->name]) }}</flux:heading>
                <flux:text>{{ __('A quick look at your machines and the latest pool changes.') }}</flux:text>
            </div>
            <flux:button variant="primary" icon="plus" :href="route('miners.index')">{{ __('Add a miner') }}</flux:button>
        </header>

        <section aria-label="{{ __('Summary') }}" class="grid gap-4 sm:grid-cols-3">
            <div class="mm-card mm-card-hover p-5" data-test="stat-miners">
                <div class="flex items-center justify-between">
                    <span class="mm-eyebrow">{{ __('Miners') }}</span>
                    <flux:icon.server-stack variant="micro" class="text-zinc-400" />
                </div>
                <p class="mt-3 font-mono text-3xl font-semibold tracking-tight">{{ $minerCount }}</p>
                <flux:text class="mt-1 text-[13px]">{{ $minerCount === 1 ? __('Machine registered') : __('Machines registered') }}</flux:text>
            </div>

            <div class="mm-card mm-card-hover p-5" data-test="stat-pool-changes">
                <div class="flex items-center justify-between">
                    <span class="mm-eyebrow">{{ __('Pool changes') }}</span>
                    <flux:icon.arrows-right-left variant="micro" class="text-zinc-400" />
                </div>
                <p class="mt-3 font-mono text-3xl font-semibold tracking-tight">{{ $poolChangeCount }}</p>
                <flux:text class="mt-1 text-[13px]">{{ __('Recorded in your audit log') }}</flux:text>
            </div>

            <div class="mm-card mm-card-hover p-5" data-test="stat-last-change">
                <div class="flex items-center justify-between">
                    <span class="mm-eyebrow">{{ __('Last change') }}</span>
                    <flux:icon.clock variant="micro" class="text-zinc-400" />
                </div>
                @if ($lastChange)
                    <p class="mt-3 text-xl font-semibold tracking-tight">{{ $lastChange->created_at->diffForHumans() }}</p>
                    <flux:text class="mt-1 truncate text-[13px]">{{ $minerNames[$lastChange->miner_id] ?? __('Removed miner') }}</flux:text>
                @else
                    <p class="mt-3 text-xl font-semibold tracking-tight text-zinc-400">{{ __('None yet') }}</p>
                    <flux:text class="mt-1 text-[13px]">{{ __('Change a pool to see it here') }}</flux:text>
                @endif
            </div>
        </section>

        <section class="mm-card overflow-hidden" aria-labelledby="recent-changes-heading">
            <div class="flex items-center justify-between border-b border-line px-5 py-4">
                <flux:heading level="2" id="recent-changes-heading">{{ __('Recent pool changes') }}</flux:heading>
                <flux:link :href="route('miners.index')" class="text-[13px]" variant="subtle">{{ __('Manage miners') }}</flux:link>
            </div>

            @if ($recentChanges->isEmpty())
                <div class="flex flex-col items-center gap-3 px-6 py-14 text-center">
                    <div class="flex size-10 items-center justify-center rounded-lg border border-line bg-surface-raised">
                        <flux:icon.arrows-right-left variant="mini" class="text-zinc-400" />
                    </div>
                    <div>
                        <flux:heading>{{ __('No pool changes yet') }}</flux:heading>
                        <flux:text class="mt-1 text-[13px]">{{ __('When you point a miner at a new pool, it shows up here.') }}</flux:text>
                    </div>
                </div>
            @else
                <ul class="divide-y divide-line" role="list">
                    @foreach ($recentChanges as $change)
                        <li class="flex flex-col gap-2 px-5 py-4 transition-colors hover:bg-surface-raised/60 sm:flex-row sm:items-center sm:gap-6">
                            <div class="w-40 shrink-0">
                                <p class="truncate text-sm font-medium">{{ $minerNames[$change->miner_id] ?? __('Removed miner') }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                    <time datetime="{{ $change->created_at->toIso8601String() }}">{{ $change->created_at->diffForHumans() }}</time>
                                </p>
                            </div>
                            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2 font-mono text-xs">
                                <span class="max-w-full truncate rounded-md border border-line px-2 py-1 text-zinc-500 line-through decoration-zinc-400/60 dark:text-zinc-400">{{ $change->old_value }}</span>
                                <flux:icon.arrow-right variant="micro" class="text-zinc-400" aria-hidden="true" />
                                <span class="sr-only">{{ __('changed to') }}</span>
                                <span class="max-w-full truncate rounded-md border border-accent/30 bg-accent/10 px-2 py-1 text-accent-content">{{ $change->new_value }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts::app>
