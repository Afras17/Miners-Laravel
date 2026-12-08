<x-layouts::app :title="__('Miners')">
    <div class="flex w-full flex-1 flex-col gap-8">
        <div>
            <flux:heading size="xl" level="1">{{ __('Miners') }}</flux:heading>
            <flux:subheading>{{ __('Add your mining machines and choose the pool each one mines on.') }}</flux:subheading>
        </div>

        @if (session('status'))
            <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
        @endif

        <section class="rounded-xl border border-neutral-200 p-6 dark:border-neutral-700">
            <flux:heading size="lg" level="2" class="mb-4">{{ __('Add a miner') }}</flux:heading>

            <form method="POST" action="{{ route('miners.store') }}" class="grid gap-4 md:grid-cols-2">
                <input type="hidden" name="_form" value="store">
                @csrf
                <flux:input name="name" :label="__('Name')" :value="old('name')" maxlength="100" required />
                <flux:input name="ip_address" :label="__('IP address')" :value="old('ip_address')" maxlength="45" placeholder="192.168.1.50" required />
                <flux:input name="pool_url" :label="__('Pool URL')" :value="old('_form') === 'store' ? old('pool_url') : ''" maxlength="255" placeholder="stratum+tcp://pool.example.com:3333" required />
                <flux:input name="worker" :label="__('Worker name')" :value="old('worker')" maxlength="100" placeholder="account.rig01" required />
                <div class="md:col-span-2">
                    <flux:button type="submit" variant="primary">{{ __('Add miner') }}</flux:button>
                </div>
            </form>
        </section>

        <section>
            <flux:heading size="lg" level="2" class="mb-4">{{ __('Your miners') }}</flux:heading>

            @if ($miners->isEmpty())
                <flux:text>{{ __('No miners yet. Add your first one above.') }}</flux:text>
            @else
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Name') }}</flux:table.column>
                        <flux:table.column>{{ __('IP address') }}</flux:table.column>
                        <flux:table.column>{{ __('Worker') }}</flux:table.column>
                        <flux:table.column>{{ __('Pool URL') }}</flux:table.column>
                        <flux:table.column>{{ __('Change pool') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($miners as $miner)
                            <flux:table.row>
                                <flux:table.cell>{{ $miner->name }}</flux:table.cell>
                                <flux:table.cell>{{ $miner->ip_address }}</flux:table.cell>
                                <flux:table.cell>{{ $miner->worker }}</flux:table.cell>
                                <flux:table.cell>{{ $miner->pool_url }}</flux:table.cell>
                                <flux:table.cell>
                                    @php($poolError = $errors->getBag('pool-'.$miner->id)->first('pool_url'))
                                    <form method="POST" action="{{ route('miners.pool.update', $miner) }}" class="flex items-center gap-2">
                                        @csrf
                                        @method('PATCH')
                                        {{-- Plain input: flux:input would also turn red on the "Add a miner" form's pool_url error. --}}
                                        <input type="text" name="pool_url" value="{{ $poolError ? old('pool_url') : $miner->pool_url }}" maxlength="255" required
                                            aria-label="{{ __('New pool URL for :name', ['name' => $miner->name]) }}"
                                            @if ($poolError) aria-invalid="true" @endif
                                            class="h-8 w-64 rounded-md border px-2 text-sm bg-white dark:bg-white/10 {{ $poolError ? 'border-red-500' : 'border-zinc-200 dark:border-white/10' }}">
                                        <flux:button type="submit" size="sm">{{ __('Save') }}</flux:button>
                                    </form>
                                    @if ($poolError)
                                        <flux:text class="mt-1 text-sm !text-red-500">{{ $poolError }}</flux:text>
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>

                <div class="mt-4">{{ $miners->links() }}</div>
            @endif
        </section>
    </div>
</x-layouts::app>
