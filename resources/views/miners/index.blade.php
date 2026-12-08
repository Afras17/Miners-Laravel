<x-layouts::app :title="__('Miners')">
    <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8">
        <header class="flex flex-col gap-1">
            <span class="mm-eyebrow">{{ __('Fleet') }}</span>
            <flux:heading size="xl" level="1" class="!text-[28px] !font-semibold">{{ __('Miners') }}</flux:heading>
            <flux:text>{{ __('Add your mining machines and choose the pool each one mines on.') }}</flux:text>
        </header>

        @if (session('status'))
            <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
        @endif

        <section class="mm-card p-6" aria-labelledby="add-miner-heading">
            <div class="mb-5 flex items-start gap-3">
                <div class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-line bg-surface-raised">
                    <flux:icon.plus variant="mini" class="text-zinc-500 dark:text-zinc-400" />
                </div>
                <div>
                    <flux:heading size="lg" level="2" id="add-miner-heading">{{ __('Add a miner') }}</flux:heading>
                    <flux:text class="text-[13px]">{{ __('Pool URLs use stratum+tcp:// or stratum+ssl:// with a host and port.') }}</flux:text>
                </div>
            </div>

            <form method="POST" action="{{ route('miners.store') }}" class="grid gap-4 md:grid-cols-2">
                <input type="hidden" name="_form" value="store">
                @csrf
                <flux:input name="name" :label="__('Name')" :value="old('name')" maxlength="100" required />
                <flux:input name="ip_address" :label="__('IP address')" :value="old('ip_address')" maxlength="45" placeholder="192.168.1.50" required class:input="font-mono" />
                <flux:input name="pool_url" :label="__('Pool URL')" :value="old('_form') === 'store' ? old('pool_url') : ''" maxlength="255" placeholder="stratum+tcp://pool.example.com:3333" required class:input="font-mono" />
                <flux:input name="worker" :label="__('Worker name')" :value="old('worker')" maxlength="100" placeholder="account.rig01" required class:input="font-mono" />
                <div class="flex justify-end border-t border-line pt-4 md:col-span-2">
                    <flux:button type="submit" variant="primary" icon="plus">{{ __('Add miner') }}</flux:button>
                </div>
            </form>
        </section>

        <section class="mm-card overflow-hidden" aria-labelledby="your-miners-heading">
            <div class="flex items-center justify-between border-b border-line px-5 py-4">
                <flux:heading size="lg" level="2" id="your-miners-heading">{{ __('Your miners') }}</flux:heading>
                @if (! $miners->isEmpty())
                    <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $miners->total() }} {{ __('total') }}</span>
                @endif
            </div>

            @if ($miners->isEmpty())
                <div class="flex flex-col items-center gap-3 px-6 py-14 text-center">
                    <div class="flex size-10 items-center justify-center rounded-lg border border-line bg-surface-raised">
                        <flux:icon.server-stack variant="mini" class="text-zinc-400" />
                    </div>
                    <div>
                        <flux:heading>{{ __('No miners yet') }}</flux:heading>
                        <flux:text class="mt-1 text-[13px]">{{ __('No miners yet. Add your first one above.') }}</flux:text>
                    </div>
                </div>
            @else
                <div class="overflow-x-auto px-5">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column><span class="mm-eyebrow">{{ __('Name') }}</span></flux:table.column>
                            <flux:table.column><span class="mm-eyebrow">{{ __('Transport') }}</span></flux:table.column>
                            <flux:table.column><span class="mm-eyebrow">{{ __('IP address') }}</span></flux:table.column>
                            <flux:table.column><span class="mm-eyebrow">{{ __('Worker') }}</span></flux:table.column>
                            <flux:table.column><span class="mm-eyebrow">{{ __('Pool URL') }}</span></flux:table.column>
                            <flux:table.column><span class="mm-eyebrow">{{ __('Change pool') }}</span></flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($miners as $miner)
                                @php($isTls = str_starts_with($miner->pool_url, 'stratum+ssl://'))
                                <flux:table.row>
                                    <flux:table.cell class="font-medium !text-zinc-900 dark:!text-zinc-100">{{ $miner->name }}</flux:table.cell>
                                    <flux:table.cell>
                                        @if ($isTls)
                                            <span class="mm-pill bg-emerald-500/10 text-emerald-700 dark:text-emerald-400" title="{{ __('Encrypted pool connection') }}">{{ __('TLS') }}</span>
                                        @else
                                            <span class="mm-pill bg-zinc-500/10 text-zinc-600 dark:text-zinc-300" title="{{ __('Unencrypted pool connection') }}">{{ __('TCP') }}</span>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell class="font-mono text-xs">{{ $miner->ip_address }}</flux:table.cell>
                                    <flux:table.cell class="font-mono text-xs">{{ $miner->worker }}</flux:table.cell>
                                    <flux:table.cell class="max-w-64 truncate font-mono text-xs">{{ $miner->pool_url }}</flux:table.cell>
                                    <flux:table.cell>
                                        @php($poolError = $errors->getBag('pool-'.$miner->id)->first('pool_url'))
                                        <form method="POST" action="{{ route('miners.pool.update', $miner) }}" class="flex items-center gap-2">
                                            @csrf
                                            @method('PATCH')
                                            {{-- Plain input: flux:input would also turn red on the "Add a miner" form's pool_url error. --}}
                                            <input type="text" name="pool_url" value="{{ $poolError ? old('pool_url') : $miner->pool_url }}" maxlength="255" required
                                                aria-label="{{ __('New pool URL for :name', ['name' => $miner->name]) }}"
                                                @if ($poolError) aria-invalid="true" aria-describedby="pool-error-{{ $miner->id }}" @endif
                                                class="mm-input w-64 {{ $poolError ? '!border-red-500' : '' }}">
                                            <flux:button type="submit" size="sm">{{ __('Save') }}</flux:button>
                                        </form>
                                        @if ($poolError)
                                            <flux:text id="pool-error-{{ $miner->id }}" class="mt-1.5 text-xs !text-red-600 dark:!text-red-400">{{ $poolError }}</flux:text>
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                @if ($miners->hasPages())
                    <div class="border-t border-line px-5 py-3">{{ $miners->links() }}</div>
                @endif
            @endif
        </section>
    </div>
</x-layouts::app>
